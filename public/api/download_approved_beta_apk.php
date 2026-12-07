<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    send_json_response(['error' => 'Use GET to download the approved beta Android APK.'], 405);
}

ensure_extended_platform_tables_and_columns($database_connection);

$raw_invite_token = trim((string)($_GET['token'] ?? ''));
$is_json_check = strtolower(trim((string)($_GET['format'] ?? ''))) === 'json';
$current_manila_time = date('Y-m-d H:i:s');

$authorized_mode = '';
$approved_request_id = 0;

if ($raw_invite_token !== '') {
    if (!preg_match('/^[a-fA-F0-9]{32,128}$/', $raw_invite_token)) {
        send_json_response(['error' => 'Invalid beta APK download link. Ask the developer for a fresh link.'], 403);
    }
    $token_hash = hash('sha256', $raw_invite_token);
    $token_query = $database_connection->prepare("
        SELECT request_id, requester_name, request_status, apk_token_expires_at
        FROM beta_access_requests
        WHERE apk_download_token_hash = :token_hash
        LIMIT 1
    ");
    $token_query->execute([':token_hash' => $token_hash]);
    $matched_request = $token_query->fetch();
    if (
        !$matched_request
        || (string)$matched_request['request_status'] !== 'approved'
        || empty($matched_request['apk_token_expires_at'])
        || (string)$matched_request['apk_token_expires_at'] <= $current_manila_time
    ) {
        send_json_response([
            'error' => 'This beta APK link has expired or been revoked. Request a new link from the developer.',
        ], 403);
    }
    $authorized_mode = 'invite_token';
    $approved_request_id = (int)$matched_request['request_id'];
} else {
    $resolved_user_id = resolve_authenticated_user_id_from_session_or_bearer($database_connection);
    if ($resolved_user_id === null) {
        send_json_response([
            'error' => 'Beta approval or sign-in is required before downloading the Android APK.',
        ], 403);
    }
    $user_query = $database_connection->prepare('SELECT user_id, is_account_suspended FROM user_accounts WHERE user_id = :user_id LIMIT 1');
    $user_query->execute([':user_id' => $resolved_user_id]);
    $user_row = $user_query->fetch();
    if (!$user_row || (int)$user_row['is_account_suspended'] === 1) {
        send_json_response(['error' => 'Your account is not eligible to download the Android APK.'], 403);
    }
    $authorized_mode = 'signed_in_user';
}

$beta_config = get_beta_access_and_apk_config($database_connection);
if (!$beta_config['apk_available']) {
    send_json_response([
        'error' => "The Android beta APK is being prepared by the developer. Contact {$beta_config['beta_contact_email']} if you need the latest build.",
    ], 503);
}

if ($authorized_mode === 'invite_token' && $approved_request_id > 0 && !$is_json_check) {
    $database_connection->prepare('UPDATE beta_access_requests SET apk_download_count = apk_download_count + 1 WHERE request_id = :id')
        ->execute([':id' => $approved_request_id]);
}

if ($is_json_check) {
    send_json_response([
        'authorized' => true,
        'authorized_mode' => $authorized_mode,
        'apk_version_label' => $beta_config['apk_version_label'],
        'apk_sha256_checksum' => $beta_config['apk_sha256_checksum'],
        'delivery_mode' => $beta_config['local_apk_exists'] ? 'local_private_file' : 'https_redirect',
    ]);
}

record_system_error_or_event_log(
    $database_connection,
    'info',
    'beta_apk_download',
    "Approved Android beta APK downloaded ({$authorized_mode})",
    $approved_request_id > 0 ? "request_id={$approved_request_id}" : null
);

header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, no-cache, must-revalidate');
header('Referrer-Policy: no-referrer');

if ($beta_config['local_apk_exists']) {
    $apk_file_path = (string)$beta_config['local_apk_file_path'];
    $safe_version_slug = preg_replace('/[^a-zA-Z0-9._-]/', '-', (string)$beta_config['apk_version_label']);
    $download_filename = 'PaCheck-PH-' . ($safe_version_slug !== '' ? $safe_version_slug : 'beta') . '.apk';

    header('Content-Type: application/vnd.android.package-archive');
    header('Content-Disposition: attachment; filename="' . $download_filename . '"');
    header('Content-Length: ' . (string)filesize($apk_file_path));
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    readfile($apk_file_path);
    exit;
}

header('Location: ' . (string)$beta_config['apk_download_url'], true, 302);
exit;
