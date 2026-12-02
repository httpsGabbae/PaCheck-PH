<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response(['error' => 'Use POST to start a live recording session.'], 405);
}

$current_user = require_authenticated_user($database_connection);
require_valid_csrf_and_origin_for_post(true, true);
run_lightweight_expiry_maintenance($database_connection, $blurred_videos_directory);

$request_data = read_json_request_body();
$recon_request_id = (int)($request_data['recon_request_id'] ?? 0);
$scout_user_id = (int)$current_user['user_id'];
$current_manila_time = date('Y-m-d H:i:s');

$recording_session_token = bin2hex(random_bytes(16));
$recording_token_expires_at = date('Y-m-d H:i:s', time() + 60);

$issue_token_query = $database_connection->prepare("
    UPDATE recon_requests
    SET recording_session_token = :session_token,
        recording_token_expires_at = :token_expires_at
    WHERE recon_request_id = :recon_request_id
      AND claimed_by_scout_id = :scout_user_id
      AND request_status = 'claimed'
      AND claim_expires_at > :current_time
");
$issue_token_query->execute([
    ':session_token' => $recording_session_token,
    ':token_expires_at' => $recording_token_expires_at,
    ':recon_request_id' => $recon_request_id,
    ':scout_user_id' => $scout_user_id,
    ':current_time' => $current_manila_time,
]);

if ($issue_token_query->rowCount() !== 1) {
    send_json_response(['error' => 'Active claimed check not found or claim timer expired.'], 409);
}

send_json_response([
    'recording_session_token' => $recording_session_token,
    'recording_token_expires_at' => $recording_token_expires_at,
]);
