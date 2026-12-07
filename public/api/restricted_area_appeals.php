<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

$current_user = require_authenticated_user($database_connection);
ensure_extended_platform_tables_and_columns($database_connection);
$current_user_id = (int)$current_user['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $query = $database_connection->prepare("
        SELECT appeal_id, latitude, longitude, location_label, current_classification,
               requester_explanation, appeal_status, admin_resolution_note, created_at, reviewed_at
        FROM restricted_area_appeals
        WHERE submitted_by_user_id = :user_id
        ORDER BY appeal_id DESC
        LIMIT 25
    ");
    $query->execute([':user_id' => $current_user_id]);
    send_json_response([
        'appeals' => $query->fetchAll(),
        'classification_notice' => 'Automated area checks are safety estimates, not legal ownership determinations. Admin review resolves appeals.',
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response(['error' => 'Use GET or POST for restricted-area appeals.'], 405);
}

require_valid_csrf_and_origin_for_post(true, true);
enforce_sqlite_rate_limit(
    $database_connection,
    'restricted_appeal_user:' . $current_user_id,
    5,
    3600,
    'Too many area classification appeals submitted recently. Please wait before submitting another.'
);

$request_data = read_json_request_body();
$latitude = isset($request_data['latitude']) && is_numeric($request_data['latitude']) ? (float)$request_data['latitude'] : null;
$longitude = isset($request_data['longitude']) && is_numeric($request_data['longitude']) ? (float)$request_data['longitude'] : null;
$location_label = trim((string)($request_data['location_label'] ?? ''));
$current_classification = trim((string)($request_data['current_classification'] ?? 'uncertain'));
$explanation = trim((string)($request_data['requester_explanation'] ?? ''));

if ($latitude === null || $longitude === null || $latitude < 4.4 || $latitude > 21.4 || $longitude < 116.0 || $longitude > 127.5) {
    send_json_response(['error' => 'Provide valid Philippine coordinates for the area appeal.'], 422);
}
if (!in_array($current_classification, ['restricted', 'private', 'uncertain'], true)) {
    $current_classification = 'uncertain';
}
if (mb_strlen($location_label) < 2 || mb_strlen($explanation) < 10 || mb_strlen($explanation) > 260) {
    send_json_response(['error' => 'Provide a location label and a brief explanation (10–260 characters) of why this is a public street.'], 422);
}

$note_safety_error = validate_requester_note_safety($location_label . ' ' . $explanation, 380);
if ($note_safety_error !== null) {
    send_json_response(['error' => $note_safety_error], 422);
}

$database_connection->prepare("
    INSERT INTO restricted_area_appeals
        (submitted_by_user_id, latitude, longitude, location_label, current_classification, requester_explanation, appeal_status, created_at)
    VALUES
        (:user_id, :latitude, :longitude, :location_label, :classification, :explanation, 'pending', :created_at)
")->execute([
    ':user_id' => $current_user_id,
    ':latitude' => round($latitude, 6),
    ':longitude' => round($longitude, 6),
    ':location_label' => mb_substr($location_label, 0, 100),
    ':classification' => $current_classification,
    ':explanation' => mb_substr($explanation, 0, 260),
    ':created_at' => date('Y-m-d H:i:s'),
]);

$appeal_id = (int)$database_connection->lastInsertId();
record_system_error_or_event_log(
    $database_connection,
    'info',
    'geofence_appeal',
    "Restricted-area appeal #{$appeal_id} submitted ({$current_classification})",
    mb_substr($location_label, 0, 100),
    $current_user_id
);

send_json_response([
    'status' => 'pending',
    'appeal_id' => $appeal_id,
    'message' => 'Area appeal queued for human admin verification. The restriction remains active until reviewed.',
], 201);
