<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response(['error' => 'Use POST to claim an open check.'], 405);
}

$current_user = require_authenticated_user($database_connection);
require_valid_csrf_and_origin_for_post(true, true);
run_lightweight_expiry_maintenance($database_connection, $blurred_videos_directory);

if (get_safety_setting_value($database_connection, 'is_typhoon_pause_enabled', '0') === '1') {
    send_json_response(['error' => 'Live checks are paused during a weather or typhoon warning for scout safety.'], 503);
}

if (is_currently_inside_curfew($database_connection)) {
    $curfew_start = get_safety_setting_value($database_connection, 'curfew_start_hour', '22');
    $curfew_end = get_safety_setting_value($database_connection, 'curfew_end_hour', '5');
    send_json_response([
        'error' => "Live checks are closed during safety curfew hours ({$curfew_start}:00 to {$curfew_end}:00 PHT).",
    ], 403);
}

$request_data = read_json_request_body();
$recon_request_id = (int)($request_data['recon_request_id'] ?? 0);
$scout_latitude = isset($request_data['scout_latitude']) && is_numeric($request_data['scout_latitude'])
    ? (float)$request_data['scout_latitude']
    : null;
$scout_longitude = isset($request_data['scout_longitude']) && is_numeric($request_data['scout_longitude'])
    ? (float)$request_data['scout_longitude']
    : null;
$gps_accuracy_meters = (int)($request_data['gps_accuracy_meters'] ?? 999);
$scout_user_id = (int)$current_user['user_id'];
$is_admin_user = (int)$current_user['is_admin'] === 1;

if (!$is_admin_user && (int)$current_user['is_scout_on_duty'] !== 1) {
    send_json_response([
        'error' => 'Switch to Scout Mode (On Duty) before claiming a street check.',
    ], 409);
}

if ($recon_request_id <= 0 || (!$is_admin_user && ($scout_latitude === null || $scout_longitude === null))) {
    send_json_response(['error' => 'Missing check ID or live GPS coordinates.'], 422);
}

$scout_ip_address = get_client_ip_address();
$is_local_dev = is_local_development_environment();
// shortcut: allow up to 500m desktop Wi-Fi geolocation accuracy strictly when PCPH_APP_ENV=local; enforce 100m GPS accuracy in production.
$max_allowed_gps_accuracy_meters = $is_local_dev ? 500 : 100;
if (!$is_admin_user && $gps_accuracy_meters > $max_allowed_gps_accuracy_meters) {
    $accuracy_hint = $is_local_dev
        ? ' Your laptop GPS is ±' . $gps_accuracy_meters . 'm — open "Simulate GPS on localhost" in the Earn tab to test claiming.'
        : '';
    send_json_response([
        'error' => "GPS accuracy must be {$max_allowed_gps_accuracy_meters} meters or better before claiming.{$accuracy_hint}",
    ], 422);
}

$lookup_query = $database_connection->prepare("
    SELECT r.recon_request_id, r.requester_user_id, r.parent_request_id, r.request_status, r.request_expires_at,
           p.location_name, p.exterior_vantage_note, p.latitude, p.longitude, p.allowed_radius_meters,
           req.last_ip_address AS requester_ip_address,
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
$mutually_blocked_user_ids = load_mutually_blocked_user_ids($database_connection, $scout_user_id);
if (in_array((int)$target_request['requester_user_id'], $mutually_blocked_user_ids, true)) {
    send_json_response(['error' => 'You cannot claim requests from a blocked account.'], 403);
}
if (!empty($target_request['parent_request_id']) && !$is_admin_user) {
    $parent_scout_check = $database_connection->prepare('SELECT claimed_by_scout_id FROM recon_requests WHERE recon_request_id = :parent_id');
    $parent_scout_check->execute([':parent_id' => (int)$target_request['parent_request_id']]);
    if ((int)$parent_scout_check->fetchColumn() === $scout_user_id) {
        send_json_response(['error' => 'An independent Scout must record this second viewing angle.'], 403);
    }
}

$scout_device_hash = (string)($current_user['device_fingerprint_hash'] ?? '');
// Anti-collusion checks: relaxed strictly in PCPH_APP_ENV=local or for Admin national testing; strictly enforced for regular users in production.
if (!$is_admin_user && !$is_local_dev && $scout_ip_address !== '' && $scout_ip_address === (string)$target_request['requester_ip_address']) {
    send_json_response(['error' => 'Requests from the same network cannot be claimed by this account.'], 403);
}
if (!$is_admin_user && !$is_local_dev && $scout_device_hash !== '' && $scout_device_hash === (string)$target_request['requester_device_hash']) {
    send_json_response(['error' => 'Requests from the same device cannot be self-claimed.'], 403);
}

if (!$is_admin_user) {
    $pair_count_query = $database_connection->prepare("
        SELECT COUNT(*) FROM recon_requests
        WHERE requester_user_id = :requester_user_id
          AND claimed_by_scout_id = :scout_user_id
          AND created_at >= :today_start_time
    ");
    $pair_count_query->execute([
        ':requester_user_id' => (int)$target_request['requester_user_id'],
        ':scout_user_id' => $scout_user_id,
        ':today_start_time' => date('Y-m-d 00:00:00'),
    ]);
    $daily_pair_cap = $is_local_dev ? 10 : 2;
    if ((int)$pair_count_query->fetchColumn() >= $daily_pair_cap) {
        send_json_response(['error' => 'Daily pair limit reached for claiming checks from the same requester.'], 403);
    }
}

// Admins hold national location testing privileges across the Philippines and bypass radius/GPS distance gates.
if ($is_admin_user) {
    if ($scout_latitude === null || $scout_longitude === null) {
        $scout_latitude = (float)$target_request['latitude'];
        $scout_longitude = (float)$target_request['longitude'];
        $gps_accuracy_meters = 10;
    }
} else {
    $distance_meters = calculate_distance_in_meters(
        (float)$scout_latitude,
        (float)$scout_longitude,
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
}

$current_manila_time = date('Y-m-d H:i:s');
$claim_expires_at = date('Y-m-d H:i:s', time() + 300);

$database_connection->exec('BEGIN IMMEDIATE');
try {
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
        $database_connection->exec('ROLLBACK');
        send_json_response(['error' => 'Another nearby scout just claimed this check, or it expired.'], 409);
    }
    $database_connection->exec('COMMIT');
} catch (Throwable $claim_error) {
    $database_connection->exec('ROLLBACK');
    send_json_response(['error' => 'Could not claim this check right now.'], 500);
}

send_json_response([
    'status' => 'claimed',
    'recon_request_id' => $recon_request_id,
    'location_name' => $target_request['location_name'],
    'exterior_vantage_note' => $target_request['exterior_vantage_note'],
    'claim_expires_at' => $claim_expires_at,
]);
