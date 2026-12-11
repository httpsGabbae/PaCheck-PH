<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response(['error' => 'Use POST to create a live check request.'], 405);
}

$current_user = require_authenticated_user($database_connection);
require_valid_csrf_and_origin_for_post(true, true);
enforce_sqlite_rate_limit(
    $database_connection,
    'create_request_user:' . (int)$current_user['user_id'],
    12,
    300,
    'Too many live check requests in a short period. Wait a moment before sending another.'
);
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

if ((int)$current_user['is_admin'] !== 1 && (int)$current_user['is_scout_on_duty'] === 1) {
    send_json_response([
        'error' => 'You are currently in Scout Mode. Switch back to Requester Mode before sending a new street check.',
    ], 409);
}

$request_data = read_json_request_body();
$point_of_interest_id = (int)($request_data['point_of_interest_id'] ?? 0);
$parent_request_id = isset($request_data['parent_request_id']) && (int)$request_data['parent_request_id'] > 0
    ? (int)$request_data['parent_request_id']
    : null;
$custom_latitude = isset($request_data['custom_latitude']) ? (float)$request_data['custom_latitude'] : null;
$custom_longitude = isset($request_data['custom_longitude']) ? (float)$request_data['custom_longitude'] : null;
$recon_tag = trim((string)($request_data['recon_tag'] ?? ''));
$requester_note = trim((string)($request_data['requester_note'] ?? ''));

if ($parent_request_id !== null) {
    $parent_lookup = $database_connection->prepare("
        SELECT recon_request_id, point_of_interest_id, recon_tag
        FROM recon_requests
        WHERE recon_request_id = :parent_id AND requester_user_id = :requester_id
    ");
    $parent_lookup->execute([
        ':parent_id' => $parent_request_id,
        ':requester_id' => (int)$current_user['user_id'],
    ]);
    $parent_row = $parent_lookup->fetch();
    if (!$parent_row) {
        send_json_response(['error' => 'Original check request not found for requesting an additional viewing angle.'], 404);
    }
    $point_of_interest_id = (int)$parent_row['point_of_interest_id'];
    if ($recon_tag === '') {
        $recon_tag = (string)$parent_row['recon_tag'];
    }
}

$allowed_recon_tags = [
    'queue_length',
    'street_flood_level',
    'store_open_status',
    'crowd_density',
    'road_traffic',
    'weather_power',
];
if (!in_array($recon_tag, $allowed_recon_tags, true)) {
    send_json_response(['error' => 'Choose a valid check category.'], 422);
}

$note_safety_error = validate_requester_note_safety($requester_note);
if ($note_safety_error !== null) {
    send_json_response(['error' => $note_safety_error], 422);
}

// Verify pass balance before invoking external geocoding/AI APIs or inserting custom spots.
if ((int)$current_user['check_pass_balance'] < 1) {
    send_json_response(['error' => 'You have 0 Check Passes left. Ask an admin for beta passes or top up a bundle.'], 402);
}

$approved_location = null;
$pending_custom_spot_to_insert = null;
if ($point_of_interest_id > 0) {
    $location_lookup_query = $database_connection->prepare("
        SELECT point_of_interest_id, location_name, latitude, longitude
        FROM approved_points_of_interest
        WHERE point_of_interest_id = :point_of_interest_id AND is_active = 1
    ");
    $location_lookup_query->execute([':point_of_interest_id' => $point_of_interest_id]);
    $approved_location = $location_lookup_query->fetch();
    if ($approved_location) {
        // Re-verify saved spots so previously leaked restricted or private coordinates cannot be requested again.
        $saved_spot_check = reverse_geocode_and_validate_philippines_pin(
            (float)$approved_location['latitude'],
            (float)$approved_location['longitude'],
            $database_connection
        );
        if (empty($saved_spot_check['allowed'])) {
            $error_status = !empty($saved_spot_check['service_unavailable']) ? 503 : 403;
            send_json_response([
                'error' => (string)($saved_spot_check['error'] ?? 'This location is not allowed for requests.'),
            ], $error_status);
        }
    }
} elseif ($custom_latitude !== null && $custom_longitude !== null) {
    $pin_check = reverse_geocode_and_validate_philippines_pin($custom_latitude, $custom_longitude, $database_connection);
    if (empty($pin_check['allowed'])) {
        $error_status = !empty($pin_check['service_unavailable']) ? 503 : 403;
        send_json_response(['error' => (string)($pin_check['error'] ?? 'Location is not allowed.')], $error_status);
    }

    // Block creating a new custom pin over a spot that was paused for Scout safety (is_active = 0) within 45 meters.
    $paused_spots = $database_connection->query("
        SELECT point_of_interest_id, location_name, latitude, longitude
        FROM approved_points_of_interest
        WHERE is_active = 0
    ")->fetchAll();
    foreach ($paused_spots as $paused_spot) {
        $paused_distance = calculate_distance_in_meters(
            $custom_latitude,
            $custom_longitude,
            (float)$paused_spot['latitude'],
            (float)$paused_spot['longitude']
        );
        if ($paused_distance <= 45.0) {
            send_json_response([
                'error' => 'This spot is temporarily paused for Scout safety. Please choose a nearby public street.',
            ], 403);
        }
    }

    // Reuse an existing public spot if within 45 meters so duplicate pins do not clutter the map.
    $existing_spots = $database_connection->query("
        SELECT point_of_interest_id, location_name, latitude, longitude
        FROM approved_points_of_interest
        WHERE is_active = 1
    ")->fetchAll();
    foreach ($existing_spots as $candidate_spot) {
        $distance = calculate_distance_in_meters(
            $custom_latitude,
            $custom_longitude,
            (float)$candidate_spot['latitude'],
            (float)$candidate_spot['longitude']
        );
        if ($distance <= 45.0) {
            $approved_location = $candidate_spot;
            $point_of_interest_id = (int)$candidate_spot['point_of_interest_id'];
            break;
        }
    }

    if (!$approved_location) {
        $pending_custom_spot_to_insert = [
            'location_name' => (string)($pin_check['persisted_location_name'] ?? $pin_check['location_name']),
            'district_label' => (string)($pin_check['persisted_district_label'] ?? $pin_check['district_label']),
            'exterior_vantage_note' => (string)$pin_check['exterior_vantage_note'],
            'latitude' => round($custom_latitude, 6),
            'longitude' => round($custom_longitude, 6),
        ];
    }
}

if (!$approved_location && $pending_custom_spot_to_insert === null) {
    send_json_response(['error' => 'Tap any public road or landmark on the map first.'], 422);
}

$current_manila_time = date('Y-m-d H:i:s');
$request_expires_at = date('Y-m-d H:i:s', time() + 900);
$duplicate_window_cutoff = date('Y-m-d H:i:s', time() - 15);
$requester_user_id = (int)$current_user['user_id'];

$database_connection->exec('BEGIN IMMEDIATE');
try {
    // Prevent accidental double-tap Check Pass deductions for the same spot and tag within 15 seconds (unless requesting an explicit second viewing angle).
    if ($point_of_interest_id > 0 && $parent_request_id === null) {
        $duplicate_check_query = $database_connection->prepare("
            SELECT recon_request_id, request_expires_at
            FROM recon_requests
            WHERE requester_user_id = :requester_user_id
              AND point_of_interest_id = :point_of_interest_id
              AND recon_tag = :recon_tag
              AND request_status = 'open'
              AND created_at >= :duplicate_cutoff
            ORDER BY recon_request_id DESC
            LIMIT 1
        ");
        $duplicate_check_query->execute([
            ':requester_user_id' => $requester_user_id,
            ':point_of_interest_id' => $point_of_interest_id,
            ':recon_tag' => $recon_tag,
            ':duplicate_cutoff' => $duplicate_window_cutoff,
        ]);
        $recent_duplicate = $duplicate_check_query->fetch();
        if ($recent_duplicate) {
            $database_connection->exec('ROLLBACK');
            send_json_response([
                'status' => 'open',
                'deduplicated' => true,
                'recon_request_id' => (int)$recent_duplicate['recon_request_id'],
                'point_of_interest_id' => $point_of_interest_id,
                'location_name' => $approved_location['location_name'],
                'recon_tag' => $recon_tag,
                'requester_note' => $requester_note !== '' ? $requester_note : null,
                'request_expires_at' => (string)$recent_duplicate['request_expires_at'],
            ], 200);
        }
    }

    $deduct_pass_query = $database_connection->prepare("
        UPDATE user_accounts
        SET check_pass_balance = check_pass_balance - 1
        WHERE user_id = :requester_user_id AND check_pass_balance >= 1
    ");
    $deduct_pass_query->execute([':requester_user_id' => $requester_user_id]);

    if ($deduct_pass_query->rowCount() !== 1) {
        $database_connection->exec('ROLLBACK');
        send_json_response(['error' => 'You have 0 Check Passes left. Ask an admin for beta passes or top up a bundle.'], 402);
    }

    if ($pending_custom_spot_to_insert !== null) {
        $unique_name = $pending_custom_spot_to_insert['location_name'];
        $name_exists_query = $database_connection->prepare('SELECT point_of_interest_id FROM approved_points_of_interest WHERE location_name = :name');
        $name_exists_query->execute([':name' => $unique_name]);
        if ($name_exists_query->fetch()) {
            $unique_name = mb_substr($unique_name, 0, 95) . sprintf(
                ' (%.4f, %.4f)',
                $pending_custom_spot_to_insert['latitude'],
                $pending_custom_spot_to_insert['longitude']
            );
        }

        $insert_custom_spot = $database_connection->prepare("
            INSERT INTO approved_points_of_interest
                (location_name, district_label, exterior_vantage_note, latitude, longitude, allowed_radius_meters, is_active)
            VALUES
                (:location_name, :district_label, :exterior_vantage_note, :latitude, :longitude, 300, 1)
        ");
        $insert_custom_spot->execute([
            ':location_name' => $unique_name,
            ':district_label' => $pending_custom_spot_to_insert['district_label'],
            ':exterior_vantage_note' => $pending_custom_spot_to_insert['exterior_vantage_note'],
            ':latitude' => $pending_custom_spot_to_insert['latitude'],
            ':longitude' => $pending_custom_spot_to_insert['longitude'],
        ]);
        $point_of_interest_id = (int)$database_connection->lastInsertId();
        $approved_location = [
            'point_of_interest_id' => $point_of_interest_id,
            'location_name' => $unique_name,
            'latitude' => $pending_custom_spot_to_insert['latitude'],
            'longitude' => $pending_custom_spot_to_insert['longitude'],
        ];
    }

    $insert_request_query = $database_connection->prepare("
        INSERT INTO recon_requests
            (requester_user_id, point_of_interest_id, parent_request_id, recon_tag, requester_note, request_status, pass_cost_count, scout_reward_points, created_at, request_expires_at)
        VALUES
            (:requester_user_id, :point_of_interest_id, :parent_request_id, :recon_tag, :requester_note, 'open', 1, 15, :created_at, :request_expires_at)
    ");
    $insert_request_query->execute([
        ':requester_user_id' => $requester_user_id,
        ':point_of_interest_id' => $point_of_interest_id,
        ':parent_request_id' => $parent_request_id,
        ':recon_tag' => $recon_tag,
        ':requester_note' => $requester_note !== '' ? $requester_note : null,
        ':created_at' => $current_manila_time,
        ':request_expires_at' => $request_expires_at,
    ]);

    $created_recon_request_id = (int)$database_connection->lastInsertId();

    $insert_hold_ledger = $database_connection->prepare("
        INSERT INTO account_activity_ledger
            (user_id, bucket_type, entry_type, amount_delta, related_recon_request_id, created_at)
        VALUES
            (:user_id, 'check_pass', 'request_hold', -1, :recon_request_id, :created_at)
    ");
    $insert_hold_ledger->execute([
        ':user_id' => $requester_user_id,
        ':recon_request_id' => $created_recon_request_id,
        ':created_at' => $current_manila_time,
    ]);

    $database_connection->exec('COMMIT');
} catch (Throwable $database_error) {
    $database_connection->exec('ROLLBACK');
    send_json_response(['error' => 'Could not create the live check request.'], 500);
}

if (isset($approved_location['latitude'], $approved_location['longitude'])) {
    dispatch_fcm_nearby_scout_alerts(
        $database_connection,
        $requester_user_id,
        $created_recon_request_id,
        (string)$approved_location['location_name'],
        (float)$approved_location['latitude'],
        (float)$approved_location['longitude']
    );
}

send_json_response([
    'status' => 'open',
    'recon_request_id' => $created_recon_request_id,
    'parent_request_id' => $parent_request_id,
    'point_of_interest_id' => $point_of_interest_id,
    'location_name' => $approved_location['location_name'],
    'recon_tag' => $recon_tag,
    'requester_note' => $requester_note !== '' ? $requester_note : null,
    'request_expires_at' => $request_expires_at,
], 201);
