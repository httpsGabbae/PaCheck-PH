<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

$current_user = require_authenticated_user($database_connection);
ensure_extended_platform_tables_and_columns($database_connection);
$current_user_id = (int)$current_user['user_id'];

$list_saved_locations = static function (PDO $db, int $uid): array {
    $query = $db->prepare("
        SELECT saved_location_id, label, district_label, latitude, longitude, point_of_interest_id, created_at
        FROM saved_user_locations
        WHERE user_id = :user_id
        ORDER BY saved_location_id DESC
        LIMIT 25
    ");
    $query->execute([':user_id' => $uid]);
    return array_map(static function (array $row): array {
        return [
            'saved_location_id' => (int)$row['saved_location_id'],
            'label' => (string)$row['label'],
            'district_label' => (string)$row['district_label'],
            'latitude' => (float)$row['latitude'],
            'longitude' => (float)$row['longitude'],
            'point_of_interest_id' => $row['point_of_interest_id'] !== null ? (int)$row['point_of_interest_id'] : null,
            'created_at' => (string)$row['created_at'],
        ];
    }, $query->fetchAll());
};

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    send_json_response(['saved_locations' => $list_saved_locations($database_connection, $current_user_id)]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response(['error' => 'Use GET or POST to manage saved locations.'], 405);
}

require_valid_csrf_and_origin_for_post(true, true);
$request_data = read_json_request_body();
$action = trim((string)($request_data['action'] ?? 'save'));

if ($action === 'delete') {
    $saved_location_id = (int)($request_data['saved_location_id'] ?? 0);
    if ($saved_location_id <= 0) {
        send_json_response(['error' => 'Provide a valid saved location ID to remove.'], 422);
    }
    $database_connection->prepare('DELETE FROM saved_user_locations WHERE saved_location_id = :id AND user_id = :user_id')
        ->execute([':id' => $saved_location_id, ':user_id' => $current_user_id]);
    send_json_response([
        'status' => 'deleted',
        'saved_locations' => $list_saved_locations($database_connection, $current_user_id),
        'message' => 'Saved location removed.',
    ]);
}

if ($action === 'save') {
    $label = trim((string)($request_data['label'] ?? ''));
    $district_label = trim((string)($request_data['district_label'] ?? 'Philippines'));
    $latitude = isset($request_data['latitude']) && is_numeric($request_data['latitude']) ? (float)$request_data['latitude'] : null;
    $longitude = isset($request_data['longitude']) && is_numeric($request_data['longitude']) ? (float)$request_data['longitude'] : null;
    $point_of_interest_id = isset($request_data['point_of_interest_id']) && (int)$request_data['point_of_interest_id'] > 0
        ? (int)$request_data['point_of_interest_id']
        : null;

    if (
        mb_strlen($label) < 2 || mb_strlen($label) > 80
        || $latitude === null || $longitude === null
        || !is_finite($latitude) || !is_finite($longitude)
        || $latitude < 4.4 || $latitude > 21.5
        || $longitude < 116.0 || $longitude > 127.6
    ) {
        send_json_response(['error' => 'Provide a spot label (2–80 chars) and valid Philippine coordinates.'], 422);
    }

    $count_query = $database_connection->prepare('SELECT COUNT(*) FROM saved_user_locations WHERE user_id = :user_id');
    $count_query->execute([':user_id' => $current_user_id]);
    if ((int)$count_query->fetchColumn() >= 25) {
        send_json_response(['error' => 'You can save up to 25 favorite locations. Remove one first.'], 422);
    }

    $database_connection->prepare("
        INSERT INTO saved_user_locations
            (user_id, label, district_label, latitude, longitude, point_of_interest_id, created_at)
        VALUES
            (:user_id, :label, :district_label, :latitude, :longitude, :poi_id, :created_at)
    ")->execute([
        ':user_id' => $current_user_id,
        ':label' => mb_substr($label, 0, 80),
        ':district_label' => mb_substr($district_label ?: 'Philippines', 0, 60),
        ':latitude' => round($latitude, 6),
        ':longitude' => round($longitude, 6),
        ':poi_id' => $point_of_interest_id,
        ':created_at' => date('Y-m-d H:i:s'),
    ]);

    send_json_response([
        'status' => 'saved',
        'saved_location_id' => (int)$database_connection->lastInsertId(),
        'saved_locations' => $list_saved_locations($database_connection, $current_user_id),
        'message' => 'Spot saved to your favorites.',
    ], 201);
}

send_json_response(['error' => 'Unknown saved location action.'], 422);
