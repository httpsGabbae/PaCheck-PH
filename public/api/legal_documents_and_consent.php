<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

ensure_legal_compliance_tables_and_seed_versions($database_connection);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $active_versions = get_active_published_legal_versions($database_connection);
    $published_terms = $active_versions['terms'];
    $published_privacy = $active_versions['privacy'];
    $include_full_content = (string)($_GET['include_content'] ?? '0') === '1';

    $format_doc = static function (?array $doc, string $url) use ($include_full_content): ?array {
        if (!$doc) {
            return null;
        }
        $payload = [
            'id' => (int)$doc['id'],
            'version' => (string)$doc['version'],
            'title' => (string)$doc['title'],
            'summary_of_changes' => (string)$doc['summary_of_changes'],
            'effective_at' => (string)$doc['effective_at'],
            'published_at' => (string)$doc['published_at'],
            'status' => (string)$doc['status'],
            'requires_reacceptance' => (int)$doc['requires_reacceptance'] === 1,
            'url' => $url,
        ];
        if ($include_full_content) {
            $payload['content_html'] = (string)$doc['content_html'];
        }
        return $payload;
    };

    $response = [
        'published_terms' => $format_doc($published_terms, '/terms'),
        'published_privacy' => $format_doc($published_privacy, '/privacy'),
        'cookie_policy_url' => '/cookie-policy',
        'optional_consent_definitions' => array_values(get_pacheck_optional_consent_definitions()),
    ];

    $resolved_user_id = resolve_authenticated_user_id_from_session_or_bearer($database_connection);
    if ($resolved_user_id !== null && $resolved_user_id > 0) {
        $viewer_query = $database_connection->prepare('SELECT user_id, is_admin, is_account_suspended FROM user_accounts WHERE user_id = :uid');
        $viewer_query->execute([':uid' => $resolved_user_id]);
        $viewer = $viewer_query->fetch();
        if ($viewer && (int)$viewer['is_account_suspended'] === 0) {
            $response['user_legal_compliance'] = build_user_legal_compliance_snapshot(
                $database_connection,
                (int)$viewer['user_id'],
                (int)$viewer['is_admin'] === 1
            );
        }
    }

    send_json_response($response);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response(['error' => 'Use GET or POST for legal documents and consent management.'], 405);
}

$current_user = require_authenticated_user($database_connection);
require_valid_csrf_and_origin_for_post(true, true);
$current_user_id = (int)$current_user['user_id'];
$is_admin = (int)$current_user['is_admin'] === 1;
$request_data = read_json_request_body();
$action = trim((string)($request_data['action'] ?? ''));
$current_manila_time = date('Y-m-d H:i:s');
$client_platform = (($GLOBALS['pcph_request_auth_mode'] ?? '') === 'bearer') ? 'android_mobile' : 'web';

if ($action === 'accept_updated_legal') {
    $resolved_acceptance = validate_and_resolve_legal_acceptance_payload($database_connection, $request_data);
    $agreement_id = record_user_legal_agreement(
        $database_connection,
        $current_user_id,
        $resolved_acceptance['terms_version_id'],
        $resolved_acceptance['privacy_version_id'],
        'reacceptance_modal',
        $client_platform,
        $current_manila_time
    );

    if (isset($request_data['optional_consents']) && is_array($request_data['optional_consents'])) {
        if (array_key_exists('coarse_heat_presence', $request_data['optional_consents'])) {
            $heat_status = ($request_data['optional_consents']['coarse_heat_presence'] === true) ? 'granted' : 'withdrawn';
            record_user_optional_consent_change(
                $database_connection,
                $current_user_id,
                'coarse_heat_presence',
                $heat_status,
                $resolved_acceptance['privacy_version'],
                $current_manila_time
            );
        }
    }

    send_json_response([
        'status' => 'accepted',
        'agreement_id' => $agreement_id,
        'legal_compliance' => build_user_legal_compliance_snapshot($database_connection, $current_user_id, $is_admin),
        'message' => 'Updated Terms and Conditions and Privacy Policy recorded.',
    ]);
}

if ($action === 'update_consent') {
    $consent_type = trim((string)($request_data['consent_type'] ?? ''));
    $definitions = get_pacheck_optional_consent_definitions();
    if (!isset($definitions[$consent_type])) {
        send_json_response(['error' => 'Unsupported optional consent type.'], 422);
    }

    $want_granted = ($request_data['consent_granted'] ?? false) === true;
    $new_status = $want_granted ? 'granted' : 'withdrawn';
    $active_versions = get_active_published_legal_versions($database_connection);
    $privacy_version_label = (string)($active_versions['privacy']['version'] ?? '1.0.0');

    $recorded = record_user_optional_consent_change(
        $database_connection,
        $current_user_id,
        $consent_type,
        $new_status,
        $privacy_version_label,
        $current_manila_time
    );

    send_json_response([
        'status' => 'updated',
        'consent_record' => $recorded,
        'legal_compliance' => build_user_legal_compliance_snapshot($database_connection, $current_user_id, $is_admin),
        'message' => $want_granted
            ? 'Optional consent granted and recorded.'
            : 'Optional consent withdrawn and recorded.',
    ]);
}

send_json_response(['error' => 'Unknown legal/consent action.'], 422);
