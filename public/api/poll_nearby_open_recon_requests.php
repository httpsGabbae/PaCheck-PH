<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response(['error' => 'Use POST to poll nearby open checks.'], 405);
}

$current_user = require_authenticated_user($database_connection);
require_valid_csrf_and_origin_for_post(true, true);
run_lightweight_expiry_maintenance($database_connection, $blurred_videos_directory);

$request_data = read_json_request_body();
$is_scout_on_duty = !empty($request_data['is_scout_on_duty']);
$is_admin_user = (int)$current_user['is_admin'] === 1;
$scout_latitude = isset($request_data['scout_latitude']) && is_numeric($request_data['scout_latitude'])
    ? (float)$request_data['scout_latitude']
    : null;
$scout_longitude = isset($request_data['scout_longitude']) && is_numeric($request_data['scout_longitude'])
    ? (float)$request_data['scout_longitude']
    : null;
$has_valid_gps = $scout_latitude !== null
    && $scout_longitude !== null
    && $scout_latitude >= -90
    && $scout_latitude <= 90
    && $scout_longitude >= -180
    && $scout_longitude <= 180;
$scout_user_id = (int)$current_user['user_id'];
$current_manila_time = date('Y-m-d H:i:s');

if (!$is_scout_on_duty) {
    $active_assignment_count_query = $database_connection->prepare("
        SELECT COUNT(*)
        FROM recon_requests
        WHERE claimed_by_scout_id = :scout_user_id
          AND request_status IN ('claimed', 'processing_video')
    ");
    $active_assignment_count_query->execute([':scout_user_id' => $scout_user_id]);
    $active_assignment_count = (int)$active_assignment_count_query->fetchColumn();

    if ($active_assignment_count > 0) {
        run_lightweight_expiry_maintenance($database_connection, $blurred_videos_directory, true);
        $active_assignment_count_query->execute([':scout_user_id' => $scout_user_id]);
        $active_assignment_count = (int)$active_assignment_count_query->fetchColumn();
    }

    if ($active_assignment_count > 0) {
        send_json_response([
            'error' => 'Finish uploading or safely withdraw your active claimed check before switching back to Requester Mode.',
        ], 409);
    }

    $turn_off_duty_query = $database_connection->prepare('UPDATE user_accounts SET is_scout_on_duty = 0 WHERE user_id = :user_id');
    $turn_off_duty_query->execute([':user_id' => $scout_user_id]);
    send_json_response([
        'is_scout_on_duty' => false,
        'is_national_admin_radar' => $is_admin_user,
        'nearby_open_requests' => [],
    ]);
}

if (!$is_admin_user && !$has_valid_gps) {
    send_json_response(['error' => 'Share valid GPS coordinates to go On Duty as a scout.'], 422);
}

if ($has_valid_gps) {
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
} else {
    $update_admin_duty = $database_connection->prepare('UPDATE user_accounts SET is_scout_on_duty = 1 WHERE user_id = :user_id');
    $update_admin_duty->execute([':user_id' => $scout_user_id]);
}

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

$scout_ip_address = get_client_ip_address();
$scout_device_hash = (string)($current_user['device_fingerprint_hash'] ?? '');
$is_local_dev = is_local_development_environment();
$mutually_blocked_user_ids = load_mutually_blocked_user_ids($database_connection, $scout_user_id);

$nearby_open_requests = [];
$own_nearby_request_count = 0;
foreach ($open_requests_query->fetchAll() as $open_row) {
    if (in_array((int)$open_row['requester_user_id'], $mutually_blocked_user_ids, true)) {
        continue;
    }
    $distance_meters = $has_valid_gps
        ? calculate_distance_in_meters(
            (float)$scout_latitude,
            (float)$scout_longitude,
            (float)$open_row['latitude'],
            (float)$open_row['longitude']
        )
        : 0.0;

    // Admins have national location visibility across the Philippines for testing; regular scouts stay within their chosen radius.
    if (!$is_admin_user) {
        $preferred_radius_meters = (float)max(200, min(1000, (int)($current_user['preferred_scout_radius_meters'] ?? 500)));
        if ($distance_meters > $preferred_radius_meters) {
            continue;
        }
    }

    if ((int)$open_row['requester_user_id'] === $scout_user_id) {
        $own_nearby_request_count++;
        continue;
    }

    // shortcut: relax IP and device fingerprint collision checks strictly when PCPH_APP_ENV=local (and for admin national testing); enforce strictly in production.
    if (!$is_admin_user && !$is_local_dev && $scout_ip_address !== '' && $scout_ip_address === (string)$open_row['requester_ip_address']) {
        continue;
    }
    if (!$is_admin_user && !$is_local_dev && $scout_device_hash !== '' && $scout_device_hash === (string)$open_row['requester_device_hash']) {
        continue;
    }

    if (!$is_admin_user) {
        $pair_count_query->execute([
            ':requester_user_id' => (int)$open_row['requester_user_id'],
            ':scout_user_id' => $scout_user_id,
            ':today_start_time' => $today_start_time,
        ]);
        if ((int)$pair_count_query->fetchColumn() >= 2) {
            continue;
        }
    }

    $nearby_open_requests[] = [
        'recon_request_id' => (int)$open_row['recon_request_id'],
        'point_of_interest_id' => (int)$open_row['point_of_interest_id'],
        'location_name' => $open_row['location_name'],
        'district_label' => $open_row['district_label'],
        'exterior_vantage_note' => $open_row['exterior_vantage_note'],
        'latitude' => (float)$open_row['latitude'],
        'longitude' => (float)$open_row['longitude'],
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
    'is_national_admin_radar' => $is_admin_user,
    'nearby_open_requests' => $nearby_open_requests,
    'own_nearby_request_count' => $own_nearby_request_count,
]);
