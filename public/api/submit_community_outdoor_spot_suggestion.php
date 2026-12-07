<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response(['error' => 'Use POST to suggest an approved public outdoor spot.'], 405);
}

$current_user = require_authenticated_user($database_connection);
require_valid_csrf_and_origin_for_post(true, true);
enforce_sqlite_rate_limit(
    $database_connection,
    'spot_suggestion_user:' . (int)$current_user['user_id'],
    5,
    3600,
    'Too many spot suggestions submitted recently. Please wait before suggesting another.'
);
$request_data = read_json_request_body();

$location_name = trim((string)($request_data['location_name'] ?? ''));
$district_label = trim((string)($request_data['district_label'] ?? ''));
$exterior_vantage_note = trim((string)($request_data['exterior_vantage_note'] ?? ''));
$latitude = isset($request_data['latitude']) ? (float)$request_data['latitude'] : null;
$longitude = isset($request_data['longitude']) ? (float)$request_data['longitude'] : null;

if (mb_strlen($location_name) < 4 || mb_strlen($district_label) < 2 || mb_strlen($exterior_vantage_note) < 10) {
    send_json_response(['error' => 'Provide spot name, town/district, and a clear outdoor sidewalk filming note.'], 422);
}

if ($latitude === null || $longitude === null) {
    send_json_response(['error' => 'Tap the map first so the suggested spot has exact coordinates.'], 422);
}

$pin_validation = reverse_geocode_and_validate_philippines_pin($latitude, $longitude, $database_connection);
if (empty($pin_validation['allowed'])) {
    $error_status = !empty($pin_validation['service_unavailable']) ? 503 : 403;
    send_json_response(['error' => (string)($pin_validation['error'] ?? 'That location cannot be suggested.')], $error_status);
}

$note_safety_error = validate_requester_note_safety($location_name . ' ' . $exterior_vantage_note, 320);
if ($note_safety_error !== null) {
    send_json_response(['error' => $note_safety_error], 422);
}

$insert_suggestion_query = $database_connection->prepare("
    INSERT INTO community_spot_suggestions
        (submitted_by_user_id, location_name, district_label, exterior_vantage_note, latitude, longitude, suggestion_status, created_at)
    VALUES
        (:user_id, :location_name, :district_label, :exterior_vantage_note, :latitude, :longitude, 'pending', :created_at)
");
$insert_suggestion_query->execute([
    ':user_id' => (int)$current_user['user_id'],
    ':location_name' => mb_substr($location_name, 0, 118),
    ':district_label' => mb_substr($district_label, 0, 58),
    ':exterior_vantage_note' => mb_substr($exterior_vantage_note, 0, 198),
    ':latitude' => round($latitude, 6),
    ':longitude' => round($longitude, 6),
    ':created_at' => date('Y-m-d H:i:s'),
]);

send_json_response([
    'status' => 'pending',
    'suggestion_id' => (int)$database_connection->lastInsertId(),
    'message' => 'Outdoor spot suggestion sent for admin approval.',
], 201);
