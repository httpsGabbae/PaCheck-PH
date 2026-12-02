<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response(['error' => 'Use POST to create a live check request.'], 405);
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
$point_of_interest_id = (int)($request_data['point_of_interest_id'] ?? 0);
$custom_latitude = isset($request_data['custom_latitude']) ? (float)$request_data['custom_latitude'] : null;
$custom_longitude = isset($request_data['custom_longitude']) ? (float)$request_data['custom_longitude'] : null;
$recon_tag = trim((string)($request_data['recon_tag'] ?? ''));
$requester_note = trim((string)($request_data['requester_note'] ?? ''));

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

$approved_location = null;
if ($point_of_interest_id > 0) {
    $location_lookup_query = $database_connection->prepare("
        SELECT point_of_interest_id, location_name
        FROM approved_points_of_interest
        WHERE point_of_interest_id = :point_of_interest_id AND is_active = 1
    ");
    $location_lookup_query->execute([':point_of_interest_id' => $point_of_interest_id]);
    $approved_location = $location_lookup_query->fetch();
} elseif ($custom_latitude !== null && $custom_longitude !== null) {
    $pin_check = reverse_geocode_and_validate_philippines_pin($custom_latitude, $custom_longitude, $database_connection);
    if (empty($pin_check['allowed'])) {
        $error_status = !empty($pin_check['service_unavailable']) ? 503 : 403;
        send_json_response(['error' => (string)($pin_check['error'] ?? 'Location is not allowed.')], $error_status);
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
        $unique_name = (string)($pin_check['persisted_location_name'] ?? $pin_check['location_name']);
        $persisted_district = (string)($pin_check['persisted_district_label'] ?? $pin_check['district_label']);
        $name_exists_query = $database_connection->prepare('SELECT point_of_interest_id FROM approved_points_of_interest WHERE location_name = :name');
        $name_exists_query->execute([':name' => $unique_name]);
        if ($name_exists_query->fetch()) {
            $unique_name = mb_substr($unique_name, 0, 95) . sprintf(' (%.4f, %.4f)', $custom_latitude, $custom_longitude);
        }

        $insert_custom_spot = $database_connection->prepare("
            INSERT INTO approved_points_of_interest
                (location_name, district_label, exterior_vantage_note, latitude, longitude, allowed_radius_meters, is_active)
            VALUES
                (:location_name, :district_label, :exterior_vantage_note, :latitude, :longitude, 300, 1)
        ");
        $insert_custom_spot->execute([
            ':location_name' => $unique_name,
            ':district_label' => $persisted_district,
            ':exterior_vantage_note' => (string)$pin_check['exterior_vantage_note'],
            ':latitude' => round($custom_latitude, 6),
            ':longitude' => round($custom_longitude, 6),
        ]);
        $point_of_interest_id = (int)$database_connection->lastInsertId();
        $approved_location = [
            'point_of_interest_id' => $point_of_interest_id,
            'location_name' => $unique_name,
        ];
    }
}

if (!$approved_location) {
    send_json_response(['error' => 'Tap any public road or landmark on the map first.'], 422);
}

$current_manila_time = date('Y-m-d H:i:s');
$request_expires_at = date('Y-m-d H:i:s', time() + 900);
$requester_user_id = (int)$current_user['user_id'];

$database_connection->exec('BEGIN IMMEDIATE');
try {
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

    $insert_request_query = $database_connection->prepare("
        INSERT INTO recon_requests
            (requester_user_id, point_of_interest_id, recon_tag, requester_note, request_status, pass_cost_count, scout_reward_points, created_at, request_expires_at)
        VALUES
            (:requester_user_id, :point_of_interest_id, :recon_tag, :requester_note, 'open', 1, 15, :created_at, :request_expires_at)
    ");
    $insert_request_query->execute([
        ':requester_user_id' => $requester_user_id,
        ':point_of_interest_id' => $point_of_interest_id,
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

send_json_response([
    'status' => 'open',
    'recon_request_id' => $created_recon_request_id,
    'point_of_interest_id' => $point_of_interest_id,
    'location_name' => $approved_location['location_name'],
    'recon_tag' => $recon_tag,
    'requester_note' => $requester_note !== '' ? $requester_note : null,
    'request_expires_at' => $request_expires_at,
], 201);
