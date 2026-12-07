<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

$recon_request_id = (int)($_GET['recon_request_id'] ?? 0);
$raw_share_token = trim((string)($_GET['share_token'] ?? ''));
if ($recon_request_id <= 0) {
    send_json_response(['error' => 'Missing check ID.'], 422);
}

$authorized_via_share_token = false;
$current_user = null;
if ($raw_share_token !== '' && preg_match('/^[a-f0-9]{48}$/i', $raw_share_token)) {
    ensure_extended_platform_tables_and_columns($database_connection);
    $share_lookup = $database_connection->prepare("
        SELECT l.share_link_id
        FROM temporary_clip_share_links l
        JOIN user_accounts creator ON creator.user_id = l.created_by_user_id
        JOIN recon_requests r ON r.recon_request_id = l.recon_request_id
        LEFT JOIN user_accounts scout ON scout.user_id = r.claimed_by_scout_id
        WHERE l.share_token_hash = :token_hash
          AND l.recon_request_id = :recon_request_id
          AND l.revoked_at IS NULL
          AND l.expires_at > :current_time
          AND r.request_status IN ('submitted', 'approved')
          AND creator.is_account_suspended = 0
          AND (scout.user_id IS NULL OR scout.is_account_suspended = 0)
        LIMIT 1
    ");
    $share_lookup->execute([
        ':token_hash' => hash('sha256', $raw_share_token),
        ':recon_request_id' => $recon_request_id,
        ':current_time' => date('Y-m-d H:i:s'),
    ]);
    $authorized_via_share_token = (bool)$share_lookup->fetch();
}

if (!$authorized_via_share_token) {
    $current_user = require_authenticated_user($database_connection);
}
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}
run_lightweight_expiry_maintenance($database_connection, $blurred_videos_directory);

$video_lookup_query = $database_connection->prepare("
    SELECT recon_request_id, requester_user_id, claimed_by_scout_id, request_status,
           blurred_video_filename, video_expires_at
    FROM recon_requests
    WHERE recon_request_id = :recon_request_id
");
$video_lookup_query->execute([':recon_request_id' => $recon_request_id]);
$recon_record = $video_lookup_query->fetch();

if (!$recon_record || empty($recon_record['blurred_video_filename'])) {
    send_json_response(['error' => 'Clip not found or already deleted after 24 hours.'], 404);
}

if (!$authorized_via_share_token) {
    $current_user_id = (int)$current_user['user_id'];
    $is_admin_user = (int)$current_user['is_admin'] === 1;
    $is_authorized_viewer = $is_admin_user
        || (int)$recon_record['requester_user_id'] === $current_user_id
        || (int)$recon_record['claimed_by_scout_id'] === $current_user_id;

    if (!$is_authorized_viewer) {
        send_json_response(['error' => 'You are not allowed to view this clip.'], 403);
    }

    $scout_contributor_id = isset($recon_record['claimed_by_scout_id']) ? (int)$recon_record['claimed_by_scout_id'] : 0;
    if (!$is_admin_user && $scout_contributor_id > 0 && $scout_contributor_id !== $current_user_id) {
        $blocked_ids = load_blocked_user_ids_for_viewer($database_connection, $current_user_id);
        if (in_array($scout_contributor_id, $blocked_ids, true)) {
            send_json_response(['error' => 'This clip is hidden because you blocked this contributor.'], 403);
        }
    }
}

if ((string)$recon_record['video_expires_at'] <= date('Y-m-d H:i:s')) {
    send_json_response(['error' => 'This clip has expired under the 24-hour privacy rule.'], 410);
}

$safe_filename = basename((string)$recon_record['blurred_video_filename']);
$video_file_path = $blurred_videos_directory . '/' . $safe_filename;
if (!is_file($video_file_path)) {
    send_json_response(['error' => 'Clip file has already been deleted.'], 404);
}

$total_file_size = filesize($video_file_path);
if ($total_file_size === false || $total_file_size <= 0) {
    send_json_response(['error' => 'Clip file is unreadable.'], 500);
}

header('Content-Type: video/mp4');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Accept-Ranges: bytes');
header('X-Content-Type-Options: nosniff');

$range_start = 0;
$range_end = $total_file_size - 1;

if (isset($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d+)-(\d*)/', (string)$_SERVER['HTTP_RANGE'], $range_matches)) {
    $range_start = (int)$range_matches[1];
    if ($range_matches[2] !== '') {
        $range_end = min($range_end, (int)$range_matches[2]);
    }
    if ($range_start > $range_end || $range_start >= $total_file_size) {
        http_response_code(416);
        header("Content-Range: bytes */{$total_file_size}");
        exit;
    }
    http_response_code(206);
    header("Content-Range: bytes {$range_start}-{$range_end}/{$total_file_size}");
}

$bytes_to_stream = ($range_end - $range_start) + 1;
header('Content-Length: ' . $bytes_to_stream);

$file_handle = fopen($video_file_path, 'rb');
if ($file_handle === false) {
    exit;
}

fseek($file_handle, $range_start);
$remaining_bytes = $bytes_to_stream;
while ($remaining_bytes > 0 && !feof($file_handle)) {
    $chunk_size = min(8192, $remaining_bytes);
    $buffer = fread($file_handle, $chunk_size);
    if ($buffer === false) {
        break;
    }
    echo $buffer;
    $remaining_bytes -= strlen($buffer);
}
fclose($file_handle);
exit;
