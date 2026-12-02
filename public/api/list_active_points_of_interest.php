<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

$api_keys_config = load_external_api_keys_config();
$public_mapbox_token = (string)($api_keys_config['mapbox_public_token'] ?? '');
$current_session_user_id = isset($_SESSION['authenticated_user_id']) ? (int)$_SESSION['authenticated_user_id'] : 0;

// Unauthenticated landing visitors receive only the public browser map token—never open requests, notes, or scout counts.
if ($current_session_user_id <= 0) {
    send_json_response([
        'points_of_interest' => [],
        'restricted_zones' => [],
        'mapbox_access_token' => $public_mapbox_token,
    ]);
}

run_lightweight_expiry_maintenance($database_connection, $blurred_videos_directory);

$locations_query = $database_connection->query("
    SELECT point_of_interest_id, location_name, district_label, exterior_vantage_note,
           latitude, longitude, allowed_radius_meters, guard_cancellation_count
    FROM approved_points_of_interest
    WHERE is_active = 1
    ORDER BY district_label ASC, location_name ASC
");
$approved_locations = $locations_query->fetchAll();

// Only count scouts who checked in within the last 5 minutes; never expose their coordinates.
$active_cutoff_time = date('Y-m-d H:i:s', time() - 300);
$online_scouts_query = $database_connection->prepare("
    SELECT last_known_latitude, last_known_longitude
    FROM user_accounts
    WHERE is_scout_on_duty = 1
      AND is_account_suspended = 0
      AND last_known_latitude IS NOT NULL
      AND last_known_longitude IS NOT NULL
      AND last_location_updated_at >= :active_cutoff_time
");
$online_scouts_query->execute([':active_cutoff_time' => $active_cutoff_time]);
$online_scouts = $online_scouts_query->fetchAll();

$current_session_user_id = isset($_SESSION['authenticated_user_id']) ? (int)$_SESSION['authenticated_user_id'] : 0;

$open_tasks_query = $database_connection->prepare("
    SELECT recon_request_id, requester_user_id, point_of_interest_id, recon_tag, requester_note, scout_reward_points, request_expires_at
    FROM recon_requests
    WHERE request_status = 'open' AND request_expires_at > :current_time
    ORDER BY recon_request_id ASC
");
$open_tasks_query->execute([':current_time' => date('Y-m-d H:i:s')]);
$open_tasks_by_location = [];
foreach ($open_tasks_query->fetchAll() as $task_row) {
    $poi_key = (int)$task_row['point_of_interest_id'];
    $open_tasks_by_location[$poi_key][] = [
        'recon_request_id' => (int)$task_row['recon_request_id'],
        'recon_tag' => $task_row['recon_tag'],
        'requester_note' => $task_row['requester_note'],
        'scout_reward_points' => (int)$task_row['scout_reward_points'],
        'request_expires_at' => $task_row['request_expires_at'],
        'is_own_request' => $current_session_user_id > 0 && (int)$task_row['requester_user_id'] === $current_session_user_id,
    ];
}

$recent_sightings_cutoff = date('Y-m-d H:i:s', time() - 3600);
$recent_sightings_query = $database_connection->prepare("
    SELECT point_of_interest_id, recon_tag, scout_quick_verdict, submitted_at
    FROM recon_requests
    WHERE request_status IN ('submitted', 'approved')
      AND submitted_at >= :cutoff_time
      AND scout_quick_verdict IS NOT NULL
    ORDER BY recon_request_id DESC
");
$recent_sightings_query->execute([':cutoff_time' => $recent_sightings_cutoff]);
$latest_sighting_by_location = [];
foreach ($recent_sightings_query->fetchAll() as $sighting_row) {
    $poi_key = (int)$sighting_row['point_of_interest_id'];
    if (!isset($latest_sighting_by_location[$poi_key])) {
        $latest_sighting_by_location[$poi_key] = [
            'recon_tag' => $sighting_row['recon_tag'],
            'scout_quick_verdict' => $sighting_row['scout_quick_verdict'],
            'submitted_at' => $sighting_row['submitted_at'],
        ];
    }
}

$enriched_locations = [];
foreach ($approved_locations as $location_row) {
    $nearby_scout_count = 0;
    foreach ($online_scouts as $scout_position) {
        $distance_meters = calculate_distance_in_meters(
            (float)$location_row['latitude'],
            (float)$location_row['longitude'],
            (float)$scout_position['last_known_latitude'],
            (float)$scout_position['last_known_longitude']
        );
        if ($distance_meters <= 300.0) {
            $nearby_scout_count++;
        }
    }

    $location_id = (int)$location_row['point_of_interest_id'];
    $spot_open_tasks = $open_tasks_by_location[$location_id] ?? [];
    $enriched_locations[] = [
        'point_of_interest_id' => $location_id,
        'location_name' => $location_row['location_name'],
        'district_label' => $location_row['district_label'],
        'exterior_vantage_note' => $location_row['exterior_vantage_note'],
        'latitude' => (float)$location_row['latitude'],
        'longitude' => (float)$location_row['longitude'],
        'allowed_radius_meters' => (int)$location_row['allowed_radius_meters'],
        'nearby_scout_count' => $nearby_scout_count,
        'open_request_count' => count($spot_open_tasks),
        'open_requests' => $spot_open_tasks,
        'latest_sighting' => $latest_sighting_by_location[$location_id] ?? null,
        'guard_cancellation_count' => (int)$location_row['guard_cancellation_count'],
    ];
}

$combined_restricted_zones = array_merge(
    get_known_restricted_zone_boxes(),
    list_cached_ai_restricted_zone_boxes($database_connection)
);

send_json_response([
    'points_of_interest' => $enriched_locations,
    'restricted_zones' => $combined_restricted_zones,
    'mapbox_access_token' => $public_mapbox_token,
]);
