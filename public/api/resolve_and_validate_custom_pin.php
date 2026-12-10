<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response(['error' => 'Use POST to verify a custom map pin.'], 405);
}

$current_user = require_authenticated_user($database_connection);
require_valid_csrf_and_origin_for_post(true, true);

$client_ip_address = get_client_ip_address();
enforce_sqlite_rate_limit(
    $database_connection,
    'pin_check_user:' . (int)$current_user['user_id'],
    30,
    300,
    'Too many map pin checks. Please pause a moment before checking another pin.'
);
enforce_sqlite_rate_limit(
    $database_connection,
    'pin_check_ip:' . $client_ip_address,
    60,
    300,
    'Too many map pin checks from this network. Please retry shortly.'
);

$request_data = read_json_request_body();
$latitude = isset($request_data['latitude']) ? (float)$request_data['latitude'] : null;
$longitude = isset($request_data['longitude']) ? (float)$request_data['longitude'] : null;

if ($latitude === null || $longitude === null) {
    send_json_response(['error' => 'Provide latitude and longitude coordinates.'], 422);
}

$validation = reverse_geocode_and_validate_philippines_pin($latitude, $longitude, $database_connection);
if (empty($validation['allowed'])) {
    if (!empty($validation['service_unavailable'])) {
        send_json_response([
            'allowed' => false,
            'error' => (string)($validation['error'] ?? 'Location safety verifier is temporarily unavailable.'),
            'verified_by' => 'service_unavailable',
        ], 503);
    }
    send_json_response([
        'allowed' => false,
        'error' => (string)($validation['error'] ?? 'Location is not allowed.'),
        'restricted_zone_kind' => $validation['restricted_zone_kind'] ?? 'restricted',
        'restricted_zone_label' => $validation['restricted_zone_label'] ?? null,
        'restricted_zone_bounds' => $validation['restricted_zone_bounds'] ?? null,
        'verified_by' => $validation['verified_by'] ?? 'restricted_guard',
    ], 403);
}

// Check for a fresh approved clip (<15 min) within 45 meters so viewers can pay 1 pass to unlock it immediately.
$fresh_sighting = null;
$current_viewer_id = (int)$current_user['user_id'];
$current_viewer_is_admin = (int)$current_user['is_admin'] === 1;
$mutually_blocked_ids = load_mutually_blocked_user_ids($database_connection, $current_viewer_id);
$unlocked_clip_id_lookup = load_unlocked_clip_id_lookup_for_user($database_connection, $current_viewer_id);
$current_manila_time = date('Y-m-d H:i:s');
$fresh_cutoff_time = date('Y-m-d H:i:s', time() - FRESH_CLIP_UNLOCK_WINDOW_SECONDS);
$recent_spot_clips_query = $database_connection->prepare("
    SELECT r.recon_request_id, r.requester_user_id, r.claimed_by_scout_id,
           r.recon_tag, r.scout_quick_verdict, r.submitted_at, r.ai_match_status,
           r.blurred_video_filename, r.video_expires_at,
           p.location_name, p.latitude, p.longitude
    FROM recon_requests r
    JOIN approved_points_of_interest p ON p.point_of_interest_id = r.point_of_interest_id
    WHERE r.request_status = 'approved'
      AND r.submitted_at >= :fresh_cutoff
      AND r.blurred_video_filename IS NOT NULL
      AND r.video_expires_at > :current_time
    ORDER BY r.recon_request_id DESC
    LIMIT 25
");
$recent_spot_clips_query->execute([
    ':fresh_cutoff' => $fresh_cutoff_time,
    ':current_time' => $current_manila_time,
]);
foreach ($recent_spot_clips_query->fetchAll() as $recent_row) {
    $scout_id = isset($recent_row['claimed_by_scout_id']) ? (int)$recent_row['claimed_by_scout_id'] : 0;
    if ($scout_id > 0 && in_array($scout_id, $mutually_blocked_ids, true)) {
        continue;
    }
    $spot_distance_meters = calculate_distance_in_meters(
        $latitude,
        $longitude,
        (float)$recent_row['latitude'],
        (float)$recent_row['longitude']
    );
    if ($spot_distance_meters <= 45.0) {
        $clip_request_id = (int)$recent_row['recon_request_id'];
        $submitted_at = (string)$recent_row['submitted_at'];
        $submitted_epoch = strtotime($submitted_at) ?: time();
        $minutes_ago = max(1, (int)round((time() - $submitted_epoch) / 60));
        $is_owner_or_scout_or_admin = $current_viewer_is_admin
            || (int)$recent_row['requester_user_id'] === $current_viewer_id
            || ($scout_id > 0 && $scout_id === $current_viewer_id);
        $already_unlocked = !empty($unlocked_clip_id_lookup[$clip_request_id]);
        $can_watch_video = $is_owner_or_scout_or_admin || $already_unlocked;
        $can_unlock_for_pass = !$can_watch_video;
        $is_verdict_locked = !$can_watch_video;

        $fresh_sighting = [
            'recon_request_id' => $clip_request_id,
            'location_name' => (string)$recent_row['location_name'],
            'recon_tag' => (string)$recent_row['recon_tag'],
            'scout_quick_verdict' => $is_verdict_locked
                ? 'Unlock clip to view'
                : (string)($recent_row['scout_quick_verdict'] ?? 'Clip verified'),
            'is_verdict_locked' => $is_verdict_locked,
            'submitted_at' => $submitted_at,
            'minutes_ago' => $minutes_ago,
            'can_watch_video' => $can_watch_video,
            'already_unlocked' => $already_unlocked,
            'can_unlock_for_pass' => $can_unlock_for_pass,
            'unlock_pass_cost' => 1,
            'ai_match_status' => $recent_row['ai_match_status'],
        ];
        break;
    }
}

$nearby_alternative_spots = find_nearby_alternative_public_spots($database_connection, $latitude, $longitude);

send_json_response([
    'allowed' => true,
    'latitude' => round($latitude, 6),
    'longitude' => round($longitude, 6),
    'location_name' => $validation['location_name'],
    'district_label' => $validation['district_label'],
    'exterior_vantage_note' => $validation['exterior_vantage_note'],
    'verified_by' => $validation['verified_by'] ?? 'verified',
    'ai_reason' => $validation['ai_reason'] ?? '',
    'fresh_sighting' => $fresh_sighting,
    'nearby_alternative_spots' => $nearby_alternative_spots,
]);
