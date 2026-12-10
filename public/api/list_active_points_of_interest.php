<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

$api_keys_config = load_external_api_keys_config();
$public_mapbox_token = (string)($api_keys_config['mapbox_public_token'] ?? '');
$current_session_user_id = (int)(resolve_authenticated_user_id_from_session_or_bearer($database_connection) ?? 0);

// Release PHP session file lock immediately so parallel GET polls execute concurrently.
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

if (($GLOBALS['pcph_request_auth_mode'] ?? '') === 'bearer_invalid') {
    send_json_response(['error' => 'Access token expired or invalid. Refresh your session to continue.'], 401);
}

// Unauthenticated landing visitors receive public map token + strictly anonymized recent sightings metadata only
// (never open requests, requester notes, user IDs, video URLs, or Scout counts).
if ($current_session_user_id <= 0) {
    $current_manila_time = date('Y-m-d H:i:s');
    $guest_cutoff_time = date('Y-m-d H:i:s', time() - 86400);
    $guest_sightings_query = $database_connection->prepare("
        SELECT r.recon_request_id, r.recon_tag, r.scout_quick_verdict, r.submitted_at, r.video_expires_at,
               p.location_name, p.district_label, p.latitude, p.longitude
        FROM recon_requests r
        JOIN approved_points_of_interest p ON p.point_of_interest_id = r.point_of_interest_id
        WHERE r.request_status = 'approved'
          AND r.submitted_at >= :guest_cutoff_time
          AND (r.video_expires_at IS NULL OR r.video_expires_at > :current_time)
          AND p.is_active = 1
        ORDER BY r.recon_request_id DESC
        LIMIT 12
    ");
    $guest_sightings_query->execute([
        ':guest_cutoff_time' => $guest_cutoff_time,
        ':current_time' => $current_manila_time,
    ]);

    $guest_live_sightings = [];
    $seen_poi_names = [];
    foreach ($guest_sightings_query->fetchAll() as $sighting_row) {
        $spot_name_key = (string)$sighting_row['location_name'];
        if (isset($seen_poi_names[$spot_name_key])) {
            continue;
        }
        $seen_poi_names[$spot_name_key] = true;
        $submitted_epoch = strtotime((string)$sighting_row['submitted_at']) ?: time();
        $minutes_ago = max(1, (int)round((time() - $submitted_epoch) / 60));
        $is_fresh_guest_clip = is_recon_clip_within_fresh_unlock_window((string)$sighting_row['submitted_at']);
        $guest_live_sightings[] = [
            'sighting_id' => (int)$sighting_row['recon_request_id'],
            'location_name' => $spot_name_key,
            'district_label' => (string)$sighting_row['district_label'],
            // Round guest coordinates to 3 decimals (~110m) for RA 10173 spatial minimization.
            'approx_latitude' => round((float)$sighting_row['latitude'], 3),
            'approx_longitude' => round((float)$sighting_row['longitude'], 3),
            'recon_tag' => (string)$sighting_row['recon_tag'],
            'scout_quick_verdict' => $is_fresh_guest_clip ? 'Fresh clip available' : 'Street checked',
            'submitted_at' => (string)$sighting_row['submitted_at'],
            'minutes_ago' => $minutes_ago,
            'expires_at' => (string)($sighting_row['video_expires_at'] ?? date('Y-m-d H:i:s', $submitted_epoch + 86400)),
        ];
    }

    send_json_response([
        'points_of_interest' => [],
        'restricted_zones' => [],
        'guest_live_sightings' => $guest_live_sightings,
        'active_scout_heat_zones' => [],
        'mapbox_access_token' => $public_mapbox_token,
    ]);
}

$current_authenticated_user = require_authenticated_user($database_connection);
$current_user_is_admin = (int)$current_authenticated_user['is_admin'] === 1;
ensure_heat_presence_column_exists($database_connection);
run_lightweight_expiry_maintenance($database_connection, $blurred_videos_directory);

$locations_query = $database_connection->query("
    SELECT point_of_interest_id, location_name, district_label, exterior_vantage_note,
           latitude, longitude, allowed_radius_meters, guard_cancellation_count
    FROM approved_points_of_interest
    WHERE is_active = 1
    ORDER BY district_label ASC, location_name ASC
");
$approved_locations = $locations_query->fetchAll();

// Only count scouts who checked in recently; never expose individual coordinates.
$active_cutoff_time = date('Y-m-d H:i:s', time() - 300);
$heat_zone_cutoff_time = date('Y-m-d H:i:s', time() - 900);
$online_scouts_query = $database_connection->prepare("
    SELECT user_id, last_known_latitude, last_known_longitude, last_location_updated_at, share_coarse_heat_presence
    FROM user_accounts
    WHERE is_scout_on_duty = 1
      AND is_account_suspended = 0
      AND last_known_latitude IS NOT NULL
      AND last_known_longitude IS NOT NULL
      AND last_location_updated_at >= :heat_zone_cutoff_time
");
$online_scouts_query->execute([':heat_zone_cutoff_time' => $heat_zone_cutoff_time]);
$all_recent_scouts = $online_scouts_query->fetchAll();

$online_scouts = [];
$heat_zone_opted_in_scouts = [];
foreach ($all_recent_scouts as $scout_row) {
    if ((string)$scout_row['last_location_updated_at'] >= $active_cutoff_time) {
        $online_scouts[] = $scout_row;
    }
    if ((int)($scout_row['share_coarse_heat_presence'] ?? 1) === 1) {
        $heat_zone_opted_in_scouts[] = $scout_row;
    }
}
$active_scout_heat_zones = build_k_anonymous_scout_heat_zones($heat_zone_opted_in_scouts, 3);

$mutually_blocked_user_ids = load_mutually_blocked_user_ids($database_connection, $current_session_user_id);

$open_tasks_query = $database_connection->prepare("
    SELECT recon_request_id, requester_user_id, point_of_interest_id, recon_tag, requester_note, scout_reward_points, request_expires_at
    FROM recon_requests
    WHERE request_status = 'open' AND request_expires_at > :current_time
    ORDER BY recon_request_id ASC
");
$open_tasks_query->execute([':current_time' => date('Y-m-d H:i:s')]);
$open_tasks_by_location = [];
foreach ($open_tasks_query->fetchAll() as $task_row) {
    if (in_array((int)$task_row['requester_user_id'], $mutually_blocked_user_ids, true)) {
        continue;
    }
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

$unlocked_clip_id_lookup = load_unlocked_clip_id_lookup_for_user($database_connection, $current_session_user_id);
$current_manila_time = date('Y-m-d H:i:s');
$recent_sightings_cutoff = date('Y-m-d H:i:s', time() - 3600);
$recent_sightings_query = $database_connection->prepare("
    SELECT recon_request_id, point_of_interest_id, requester_user_id, claimed_by_scout_id,
           recon_tag, scout_quick_verdict, ai_match_status, submitted_at,
           blurred_video_filename, video_expires_at
    FROM recon_requests
    WHERE request_status = 'approved'
      AND submitted_at >= :cutoff_time
    ORDER BY recon_request_id DESC
");
$recent_sightings_query->execute([':cutoff_time' => $recent_sightings_cutoff]);
$latest_sighting_by_location = [];
foreach ($recent_sightings_query->fetchAll() as $sighting_row) {
    $scout_id = isset($sighting_row['claimed_by_scout_id']) ? (int)$sighting_row['claimed_by_scout_id'] : 0;
    if ($scout_id > 0 && in_array($scout_id, $mutually_blocked_user_ids, true)) {
        continue;
    }
    $poi_key = (int)$sighting_row['point_of_interest_id'];
    if (!isset($latest_sighting_by_location[$poi_key])) {
        $clip_request_id = (int)$sighting_row['recon_request_id'];
        $submitted_at = (string)$sighting_row['submitted_at'];
        $submitted_epoch = strtotime($submitted_at) ?: time();
        $minutes_ago = max(1, (int)round((time() - $submitted_epoch) / 60));
        $has_playable_video = !empty($sighting_row['blurred_video_filename'])
            && !empty($sighting_row['video_expires_at'])
            && (string)$sighting_row['video_expires_at'] > $current_manila_time;
        $is_fresh_clip = $has_playable_video && is_recon_clip_within_fresh_unlock_window($submitted_at);
        $is_owner_or_scout_or_admin = $current_user_is_admin
            || (int)$sighting_row['requester_user_id'] === $current_session_user_id
            || ($scout_id > 0 && $scout_id === $current_session_user_id);
        $already_unlocked = !empty($unlocked_clip_id_lookup[$clip_request_id]);
        $can_watch_video = $has_playable_video && ($is_owner_or_scout_or_admin || $already_unlocked);
        $can_unlock_for_pass = !$can_watch_video && $is_fresh_clip;
        $is_verdict_locked = !$can_watch_video;

        $latest_sighting_by_location[$poi_key] = [
            'recon_request_id' => $clip_request_id,
            'recon_tag' => $sighting_row['recon_tag'],
            'scout_quick_verdict' => $is_verdict_locked
                ? 'Unlock clip to view'
                : (string)($sighting_row['scout_quick_verdict'] ?? 'Clip verified'),
            'is_verdict_locked' => $is_verdict_locked,
            'submitted_at' => $submitted_at,
            'minutes_ago' => $minutes_ago,
            'is_fresh_clip' => $is_fresh_clip,
            'can_watch_video' => $can_watch_video,
            'already_unlocked' => $already_unlocked,
            'can_unlock_for_pass' => $can_unlock_for_pass,
            'unlock_pass_cost' => 1,
            'ai_match_status' => $sighting_row['ai_match_status'],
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

// Only send tight preset diplomatic/presidential boxes; real vector polygons handle schools, hospitals, bases, and residential areas without overlapping squares.
$combined_restricted_zones = get_known_restricted_zone_boxes();

send_json_response([
    'points_of_interest' => $enriched_locations,
    'restricted_zones' => $combined_restricted_zones,
    'guest_live_sightings' => [],
    'active_scout_heat_zones' => $active_scout_heat_zones,
    'mapbox_access_token' => $public_mapbox_token,
]);
