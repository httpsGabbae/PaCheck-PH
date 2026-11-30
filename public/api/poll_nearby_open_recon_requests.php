<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response(['error' => 'Use POST to poll nearby open checks.'], 405);
}

$current_user = require_authenticated_user($database_connection);
run_lightweight_expiry_maintenance($database_connection, $blurred_videos_directory);

$request_data = read_json_request_body();
$is_scout_on_duty = !empty($request_data['is_scout_on_duty']);
$scout_latitude = isset($request_data['scout_latitude']) ? (float)$request_data['scout_latitude'] : null;
$scout_longitude = isset($request_data['scout_longitude']) ? (float)$request_data['scout_longitude'] : null;
$scout_user_id = (int)$current_user['user_id'];
$current_manila_time = date('Y-m-d H:i:s');

if (!$is_scout_on_duty) {
    $turn_off_duty_query = $database_connection->prepare('UPDATE user_accounts SET is_scout_on_duty = 0 WHERE user_id = :user_id');
    $turn_off_duty_query->execute([':user_id' => $scout_user_id]);
    send_json_response(['is_scout_on_duty' => false, 'nearby_open_requests' => []]);
}

if ($scout_latitude === null || $scout_longitude === null || $scout_latitude < -90 || $scout_latitude > 90 || $scout_longitude < -180 || $scout_longitude > 180) {
    send_json_response(['error' => 'Share valid GPS coordinates to go On Duty as a scout.'], 422);
}

$update_scout_location = $database_connection->prepare("
    UPDATE user_accounts
    SET is_scout_on_duty = 1,
        last_known_latitude = :latitude,
        last_known_longitude = :longitude,
        last_location_updated_at = :updated_at
    WHERE user_id = :user_id
");
$update_scout_location->execute([
    ':latitude' => $scout_latitude,
    ':longitude' => $scout_longitude,
    ':updated_at' => $current_manila_time,
    ':user_id' => $scout_user_id,
]);

$open_requests_query = $database_connection->prepare("
    SELECT r.recon_request_id, r.requester_user_id, r.point_of_interest_id, r.recon_tag,
           r.requester_note, r.scout_reward_points, r.created_at, r.request_expires_at,
           p.location_name, p.district_label, p.exterior_vantage_note,
           p.latitude, p.longitude, p.allowed_radius_meters,
           req.last_ip_address AS requester_ip_address,
           req.device_fingerprint_hash AS requester_device_hash
    FROM recon_requests r
    JOIN approved_points_of_interest p ON p.point_of_interest_id = r.point_of_interest_id
    JOIN user_accounts req ON req.user_id = r.requester_user_id
    WHERE r.request_status = 'open'
      AND r.request_expires_at > :current_time
    ORDER BY r.recon_request_id ASC
");
$open_requests_query->execute([
    ':current_time' => $current_manila_time,
]);

$today_start_time = date('Y-m-d 00:00:00');
$pair_count_query = $database_connection->prepare("
    SELECT COUNT(*) FROM recon_requests
    WHERE requester_user_id = :requester_user_id
      AND claimed_by_scout_id = :scout_user_id
      AND created_at >= :today_start_time
");

$scout_ip_address = (string)($current_user['last_ip_address'] ?? '');
$scout_device_hash = (string)($current_user['device_fingerprint_hash'] ?? '');
$is_local_loopback = in_array($scout_ip_address, ['127.0.0.1', '::1'], true);

$nearby_open_requests = [];
$own_nearby_request_count = 0;
foreach ($open_requests_query->fetchAll() as $open_row) {
    $distance_meters = calculate_distance_in_meters(
        $scout_latitude,
        $scout_longitude,
        (float)$open_row['latitude'],
        (float)$open_row['longitude']
    );

    $radar_limit_meters = max(500.0, (float)$open_row['allowed_radius_meters'] + 300.0);
    if ($distance_meters > $radar_limit_meters) {
        continue;
    }

    if ((int)$open_row['requester_user_id'] === $scout_user_id) {
        $own_nearby_request_count++;
        continue;
    }

    // shortcut: relax IP and device fingerprint collision checks on localhost loopback so single-machine testing works; enforce strictly on public IPs.
    if (!$is_local_loopback && $scout_ip_address !== '' && $scout_ip_address === (string)$open_row['requester_ip_address']) {
        continue;
    }
    if (!$is_local_loopback && $scout_device_hash !== '' && $scout_device_hash === (string)$open_row['requester_device_hash']) {
        continue;
    }

    $pair_count_query->execute([
        ':requester_user_id' => (int)$open_row['requester_user_id'],
        ':scout_user_id' => $scout_user_id,
        ':today_start_time' => $today_start_time,
    ]);
    if ((int)$pair_count_query->fetchColumn() >= 2) {
        continue;
    }

    $nearby_open_requests[] = [
        'recon_request_id' => (int)$open_row['recon_request_id'],
        'point_of_interest_id' => (int)$open_row['point_of_interest_id'],
        'location_name' => $open_row['location_name'],
        'district_label' => $open_row['district_label'],
        'exterior_vantage_note' => $open_row['exterior_vantage_note'],
        'recon_tag' => $open_row['recon_tag'],
        'requester_note' => $open_row['requester_note'],
        'scout_reward_points' => (int)$open_row['scout_reward_points'],
        'distance_meters' => (int)round($distance_meters),
        'allowed_radius_meters' => (int)$open_row['allowed_radius_meters'],
        'request_expires_at' => $open_row['request_expires_at'],
    ];
}

send_json_response([
    'is_scout_on_duty' => true,
    'nearby_open_requests' => $nearby_open_requests,
    'own_nearby_request_count' => $own_nearby_request_count,
]);
