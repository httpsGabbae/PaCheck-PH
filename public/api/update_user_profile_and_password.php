<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response(['error' => 'Use POST to update your profile or password.'], 405);
}

$current_user = require_authenticated_user($database_connection);
require_valid_csrf_and_origin_for_post(true, true);
$current_user_id = (int)$current_user['user_id'];
$request_data = read_json_request_body();
$update_action = trim((string)($request_data['action'] ?? ''));

if ($update_action === 'update_display_name') {
    $new_display_name = trim((string)($request_data['display_name'] ?? ''));
    if (mb_strlen($new_display_name) < 2 || mb_strlen($new_display_name) > 60) {
        send_json_response(['error' => 'Display name must be between 2 and 60 characters.'], 422);
    }

    $update_name_query = $database_connection->prepare('UPDATE user_accounts SET display_name = :display_name WHERE user_id = :user_id');
    $update_name_query->execute([
        ':display_name' => $new_display_name,
        ':user_id' => $current_user_id,
    ]);

    send_json_response([
        'status' => 'updated',
        'display_name' => $new_display_name,
        'message' => 'Profile name updated.',
    ]);
}

if ($update_action === 'change_password') {
    $current_password = (string)($request_data['current_password'] ?? '');
    $new_password = (string)($request_data['new_password'] ?? '');

    if (strlen($new_password) < 6 || strlen($new_password) > 72) {
        send_json_response(['error' => 'New password must be between 6 and 72 characters long.'], 422);
    }

    $hash_lookup = $database_connection->prepare('SELECT password_hash FROM user_accounts WHERE user_id = :user_id');
    $hash_lookup->execute([':user_id' => $current_user_id]);
    $stored_hash = (string)$hash_lookup->fetchColumn();

    if (!password_verify($current_password, $stored_hash)) {
        send_json_response(['error' => 'Current password is incorrect.'], 401);
    }

    $update_password_query = $database_connection->prepare('UPDATE user_accounts SET password_hash = :new_hash WHERE user_id = :user_id');
    $update_password_query->execute([
        ':new_hash' => password_hash($new_password, PASSWORD_DEFAULT),
        ':user_id' => $current_user_id,
    ]);

    $keep_current_mobile_token_id = (($GLOBALS['pcph_request_auth_mode'] ?? '') === 'bearer')
        ? (int)($GLOBALS['pcph_active_mobile_token_id'] ?? 0)
        : null;
    revoke_all_mobile_auth_tokens_for_user(
        $database_connection,
        $current_user_id,
        ($keep_current_mobile_token_id !== null && $keep_current_mobile_token_id > 0) ? $keep_current_mobile_token_id : null
    );

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
    send_json_response([
        'status' => 'password_updated',
        'message' => 'Password changed successfully.',
    ]);
}

if ($update_action === 'update_heat_presence_preference') {
    ensure_heat_presence_column_exists($database_connection);
    $share_presence_flag = !empty($request_data['share_coarse_heat_presence']) ? 1 : 0;
    $active_legal = get_active_published_legal_versions($database_connection);
    $privacy_version_label = (string)($active_legal['privacy']['version'] ?? '1.0.0');
    record_user_optional_consent_change(
        $database_connection,
        $current_user_id,
        'coarse_heat_presence',
        $share_presence_flag === 1 ? 'granted' : 'withdrawn',
        $privacy_version_label,
        date('Y-m-d H:i:s')
    );

    send_json_response([
        'status' => 'updated',
        'share_coarse_heat_presence' => $share_presence_flag === 1,
        'message' => $share_presence_flag === 1
            ? 'Coarse ~1 km Scout Heat Zone presence enabled.'
            : 'Coarse Scout Heat Zone presence paused.',
    ]);
}

if ($update_action === 'update_scout_radius') {
    ensure_extended_platform_tables_and_columns($database_connection);
    $requested_radius = (int)($request_data['preferred_scout_radius_meters'] ?? 500);
    if (!in_array($requested_radius, [200, 500, 1000], true)) {
        send_json_response(['error' => 'Choose a preferred Scout radius of 200m, 500m, or 1000m (1 km).'], 422);
    }
    $database_connection->prepare('UPDATE user_accounts SET preferred_scout_radius_meters = :radius WHERE user_id = :user_id')
        ->execute([
            ':radius' => $requested_radius,
            ':user_id' => $current_user_id,
        ]);

    send_json_response([
        'status' => 'updated',
        'preferred_scout_radius_meters' => $requested_radius,
        'message' => "Scout radar radius set to {$requested_radius} meters.",
    ]);
}

send_json_response(['error' => 'Unknown profile action.'], 422);
