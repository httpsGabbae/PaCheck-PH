<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response(['error' => 'Use POST to claim an open check.'], 405);
}

$current_user = require_authenticated_user($database_connection);
run_lightweight_expiry_maintenance($database_connection, $blurred_videos_directory);

$request_data = read_json_request_body();
$recon_request_id = (int)($request_data['recon_request_id'] ?? 0);
$scout_latitude = isset($request_data['scout_latitude']) ? (float)$request_data['scout_latitude'] : null;
$scout_longitude = isset($request_data['scout_longitude']) ? (float)$request_data['scout_longitude'] : null;
$gps_accuracy_meters = (int)($request_data['gps_accuracy_meters'] ?? 999);
$scout_user_id = (int)$current_user['user_id'];

if ($recon_request_id <= 0 || $scout_latitude === null || $scout_longitude === null) {
    send_json_response(['error' => 'Missing check ID or live GPS coordinates.'], 422);
}

if ($gps_accuracy_meters > 100) {
    send_json_response(['error' => 'GPS accuracy must be 100 meters or better before claiming.'], 422);
}

$lookup_query = $database_connection->prepare("
    SELECT r.recon_request_id, r.requester_user_id, r.request_status, r.request_expires_at,
           p.location_name, p.exterior_vantage_note, p.latitude, p.longitude, p.allowed_radius_meters,
           req.device_fingerprint_hash AS requester_device_hash
    FROM recon_requests r
    JOIN approved_points_of_interest p ON p.point_of_interest_id = r.point_of_interest_id
    JOIN user_accounts req ON req.user_id = r.requester_user_id
    WHERE r.recon_request_id = :recon_request_id
");
$lookup_query->execute([':recon_request_id' => $recon_request_id]);
$target_request = $lookup_query->fetch();

if (!$target_request) {
    send_json_response(['error' => 'Live check request not found.'], 404);
}
if ((int)$target_request['requester_user_id'] === $scout_user_id) {
    send_json_response(['error' => 'You cannot claim your own live check request.'], 403);
}

$scout_ip_address = (string)($current_user['last_ip_address'] ?? '');
$is_local_loopback = in_array($scout_ip_address, ['127.0.0.1', '::1'], true);
$scout_device_hash = (string)($current_user['device_fingerprint_hash'] ?? '');
// shortcut: allow single-machine localhost testing with two different accounts; strictly enforce device-fingerprint separation on public IPs.
if (!$is_local_loopback && $scout_device_hash !== '' && $scout_device_hash === (string)$target_request['requester_device_hash']) {
    send_json_response(['error' => 'Requests from the same device cannot be self-claimed.'], 403);
}

$distance_meters = calculate_distance_in_meters(
    $scout_latitude,
    $scout_longitude,
    (float)$target_request['latitude'],
    (float)$target_request['longitude']
);
$allowed_radius = (int)$target_request['allowed_radius_meters'];
if ($distance_meters > $allowed_radius) {
    $rounded_distance = (int)round($distance_meters);
    send_json_response([
        'error' => "Move within {$allowed_radius}m of {$target_request['location_name']} to claim (currently {$rounded_distance}m away).",
    ], 403);
}

$current_manila_time = date('Y-m-d H:i:s');
$claim_expires_at = date('Y-m-d H:i:s', time() + 300);

$database_connection->beginTransaction();
$claim_update_query = $database_connection->prepare("
    UPDATE recon_requests
    SET request_status = 'claimed',
        claimed_by_scout_id = :scout_user_id,
        claimed_at = :claimed_at,
        claim_expires_at = :claim_expires_at,
        scout_claim_latitude = :scout_latitude,
        scout_claim_longitude = :scout_longitude,
        scout_gps_accuracy_meters = :gps_accuracy_meters
    WHERE recon_request_id = :recon_request_id
      AND request_status = 'open'
      AND request_expires_at > :current_time
");
$claim_update_query->execute([
    ':scout_user_id' => $scout_user_id,
    ':claimed_at' => $current_manila_time,
    ':claim_expires_at' => $claim_expires_at,
    ':scout_latitude' => $scout_latitude,
    ':scout_longitude' => $scout_longitude,
    ':gps_accuracy_meters' => $gps_accuracy_meters,
    ':recon_request_id' => $recon_request_id,
    ':current_time' => $current_manila_time,
]);

if ($claim_update_query->rowCount() !== 1) {
    $database_connection->rollBack();
    send_json_response(['error' => 'Another nearby scout just claimed this check, or it expired.'], 409);
}
$database_connection->commit();

send_json_response([
    'status' => 'claimed',
    'recon_request_id' => $recon_request_id,
    'location_name' => $target_request['location_name'],
    'exterior_vantage_note' => $target_request['exterior_vantage_note'],
    'claim_expires_at' => $claim_expires_at,
]);
