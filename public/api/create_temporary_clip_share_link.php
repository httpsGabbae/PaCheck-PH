<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response(['error' => 'Use POST to create or revoke a temporary private clip share link.'], 405);
}

$current_user = require_authenticated_user($database_connection);
require_valid_csrf_and_origin_for_post(true, true);
ensure_extended_platform_tables_and_columns($database_connection);

$request_data = read_json_request_body();
$recon_request_id = (int)($request_data['recon_request_id'] ?? 0);
$action = trim((string)($request_data['action'] ?? 'create'));
$requested_minutes = max(10, min(120, (int)($request_data['expires_in_minutes'] ?? 60)));
$current_user_id = (int)$current_user['user_id'];

if ($recon_request_id <= 0) {
    send_json_response(['error' => 'Specify a valid check request ID.'], 422);
}

$clip_query = $database_connection->prepare("
    SELECT recon_request_id, requester_user_id, request_status, blurred_video_filename, video_expires_at
    FROM recon_requests
    WHERE recon_request_id = :recon_request_id
");
$clip_query->execute([':recon_request_id' => $recon_request_id]);
$clip_row = $clip_query->fetch();

if (!$clip_row || (int)$clip_row['requester_user_id'] !== $current_user_id) {
    send_json_response(['error' => 'Only the original requester can share or revoke links for this clip.'], 403);
}

if ($action === 'revoke') {
    $database_connection->prepare("
        UPDATE temporary_clip_share_links
        SET revoked_at = :revoked_at
        WHERE recon_request_id = :recon_request_id
          AND created_by_user_id = :user_id
          AND revoked_at IS NULL
    ")->execute([
        ':revoked_at' => date('Y-m-d H:i:s'),
        ':recon_request_id' => $recon_request_id,
        ':user_id' => $current_user_id,
    ]);
    send_json_response([
        'status' => 'revoked',
        'message' => 'All active private share links for this clip have been revoked.',
    ]);
}

if (!in_array((string)$clip_row['request_status'], ['submitted', 'approved'], true)) {
    send_json_response(['error' => 'Only active verified clips can be shared via temporary links.'], 409);
}

$current_manila_time = date('Y-m-d H:i:s');
if (empty($clip_row['blurred_video_filename']) || (string)$clip_row['video_expires_at'] <= $current_manila_time) {
    send_json_response(['error' => 'This clip is no longer available or has expired after 24 hours.'], 410);
}

$video_expiry_epoch = strtotime((string)$clip_row['video_expires_at']) ?: (time() + 3600);
$share_expiry_epoch = min($video_expiry_epoch, time() + ($requested_minutes * 60));
$share_expires_at = date('Y-m-d H:i:s', $share_expiry_epoch);

$raw_share_token = bin2hex(random_bytes(24));
$database_connection->prepare("
    INSERT INTO temporary_clip_share_links
        (share_token_hash, recon_request_id, created_by_user_id, expires_at, created_at)
    VALUES
        (:token_hash, :recon_request_id, :user_id, :expires_at, :created_at)
")->execute([
    ':token_hash' => hash('sha256', $raw_share_token),
    ':recon_request_id' => $recon_request_id,
    ':user_id' => $current_user_id,
    ':expires_at' => $share_expires_at,
    ':created_at' => $current_manila_time,
]);

$scheme = is_https_request() ? 'https' : 'http';
$host = trim((string)($_SERVER['HTTP_HOST'] ?? 'pacheck.ph'));
$share_stream_path = "/api/stream_blurred_recon_video.php?recon_request_id={$recon_request_id}&share_token={$raw_share_token}";

send_json_response([
    'status' => 'created',
    'recon_request_id' => $recon_request_id,
    'share_token' => $raw_share_token,
    'share_stream_path' => $share_stream_path,
    'share_url' => "{$scheme}://{$host}{$share_stream_path}",
    'expires_at' => $share_expires_at,
    'message' => 'Temporary private clip link created (auto-expires and respects 24-hour clip deletion).',
], 201);
