<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    send_json_response(['error' => 'Use GET to inspect system health.'], 405);
}

$database_ok = false;
$active_open_requests = 0;
$expired_videos_pending = 0;
try {
    $database_ok = (int)$database_connection->query('SELECT 1')->fetchColumn() === 1;
    $active_open_requests = (int)$database_connection->query("
        SELECT COUNT(*) FROM recon_requests WHERE request_status IN ('open', 'claimed', 'processing_video')
    ")->fetchColumn();
    $expired_videos_pending = (int)$database_connection->prepare("
        SELECT COUNT(*) FROM recon_requests WHERE blurred_video_filename IS NOT NULL AND video_expires_at <= :now
    ")->execute([':now' => date('Y-m-d H:i:s')]) ? (int)$database_connection->query("
        SELECT COUNT(*) FROM recon_requests WHERE blurred_video_filename IS NOT NULL AND video_expires_at <= '" . date('Y-m-d H:i:s') . "'
    ")->fetchColumn() : 0;
} catch (Throwable $db_health_error) {
    $database_ok = false;
}

$resolved_user_id = resolve_authenticated_user_id_from_session_or_bearer($database_connection);
$is_admin_viewer = false;
if ($resolved_user_id !== null && $resolved_user_id > 0) {
    $admin_check = $database_connection->prepare('SELECT is_admin, is_account_suspended FROM user_accounts WHERE user_id = :uid');
    $admin_check->execute([':uid' => $resolved_user_id]);
    $viewer_row = $admin_check->fetch();
    $is_admin_viewer = $viewer_row && (int)$viewer_row['is_admin'] === 1 && (int)$viewer_row['is_account_suspended'] === 0;
}

$payload = [
    'status' => $database_ok ? 'ok' : 'degraded',
    'api_version' => PCPH_API_VERSION,
    'database_ok' => $database_ok,
    'server_manila_time' => date('Y-m-d H:i:s'),
];

if ($is_admin_viewer) {
    $db_size_bytes = is_file($sqlite_database_path) ? (int)filesize($sqlite_database_path) : 0;
    $storage_free_bytes = (int)(@disk_free_space($private_storage_directory) ?: 0);
    $blurred_files = glob($blurred_videos_directory . '/*.mp4') ?: [];
    $payload['admin_diagnostics'] = [
        'database_size_bytes' => $db_size_bytes,
        'storage_free_bytes' => $storage_free_bytes,
        'active_blurred_video_files' => count($blurred_files),
        'expired_videos_pending_cleanup' => $expired_videos_pending,
        'active_in_flight_requests' => $active_open_requests,
        'php_version' => PHP_VERSION,
    ];
}

send_json_response($payload, $database_ok ? 200 : 503);
