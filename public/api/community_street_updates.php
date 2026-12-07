<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

$current_user = require_authenticated_user($database_connection);
ensure_extended_platform_tables_and_columns($database_connection);
$current_user_id = (int)$current_user['user_id'];

$allowed_categories = [
    'blocked_sidewalk' => 'Blocked sidewalk (accessibility)',
    'missing_ramp' => 'Missing or blocked ramp (accessibility)',
    'pedestrian_crossing' => 'Pedestrian crossing condition (accessibility)',
    'flooding_alert' => 'Street flooding observation',
    'roadwork_obstacle' => 'Roadwork or street obstacle',
    'crowd_update' => 'General public street update',
];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $blocked_ids = load_mutually_blocked_user_ids($database_connection, $current_user_id);
    $query = $database_connection->prepare("
        SELECT c.update_id, c.author_user_id, c.point_of_interest_id, c.location_name,
               c.district_label, c.latitude, c.longitude, c.update_category, c.summary_note,
               c.report_count, c.expires_at, c.created_at, u.display_name AS author_display_name
        FROM community_street_updates c
        JOIN user_accounts u ON u.user_id = c.author_user_id
        WHERE c.moderation_status = 'active'
          AND c.expires_at > :current_time
          AND u.is_account_suspended = 0
        ORDER BY c.update_id DESC
        LIMIT 40
    ");
    $query->execute([':current_time' => date('Y-m-d H:i:s')]);
    $updates = [];
    foreach ($query->fetchAll() as $row) {
        if (in_array((int)$row['author_user_id'], $blocked_ids, true)) {
            continue;
        }
        $category = (string)$row['update_category'];
        $is_accessibility = in_array($category, ['blocked_sidewalk', 'missing_ramp', 'pedestrian_crossing'], true);
        $updates[] = [
            'update_id' => (int)$row['update_id'],
            'author_user_id' => (int)$row['author_user_id'],
            'author_display_name' => (string)$row['author_display_name'],
            'point_of_interest_id' => $row['point_of_interest_id'] !== null ? (int)$row['point_of_interest_id'] : null,
            'location_name' => (string)$row['location_name'],
            'district_label' => (string)$row['district_label'],
            'latitude' => (float)$row['latitude'],
            'longitude' => (float)$row['longitude'],
            'update_category' => $category,
            'category_label' => $allowed_categories[$category] ?? $category,
            'is_accessibility_observation' => $is_accessibility,
            'is_verified_scout_video' => false,
            'summary_note' => (string)$row['summary_note'],
            'created_at' => (string)$row['created_at'],
            'expires_at' => (string)$row['expires_at'],
        ];
    }

    send_json_response([
        'community_updates' => $updates,
        'feed_disclaimer' => 'Community observations and accessibility notes are user-submitted and separate from verified Scout video clips. Accessibility notes are informal street observations, not official certifications.',
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response(['error' => 'Use GET or POST for community street updates.'], 405);
}

require_valid_csrf_and_origin_for_post(true, true);
$request_data = read_json_request_body();
$action = trim((string)($request_data['action'] ?? 'create'));

if ($action === 'report') {
    $update_id = (int)($request_data['update_id'] ?? 0);
    if ($update_id <= 0) {
        send_json_response(['error' => 'Provide a valid update_id to report.'], 422);
    }
    enforce_sqlite_rate_limit(
        $database_connection,
        'report_community_update:' . $current_user_id,
        10,
        600,
        'Too many reports submitted in a short window.'
    );

    $existing_update_query = $database_connection->prepare("
        SELECT update_id FROM community_street_updates
        WHERE update_id = :id AND moderation_status != 'removed'
    ");
    $existing_update_query->execute([':id' => $update_id]);
    if (!$existing_update_query->fetch()) {
        send_json_response(['error' => 'Community observation not found or already removed.'], 404);
    }

    $dedupe_insert = $database_connection->prepare("
        INSERT OR IGNORE INTO community_street_update_reports (update_id, reporter_user_id, created_at)
        VALUES (:id, :reporter_id, :created_at)
    ");
    $dedupe_insert->execute([
        ':id' => $update_id,
        ':reporter_id' => $current_user_id,
        ':created_at' => date('Y-m-d H:i:s'),
    ]);

    if ($dedupe_insert->rowCount() === 1) {
        $database_connection->prepare("
            UPDATE community_street_updates
            SET report_count = report_count + 1,
                moderation_status = CASE WHEN report_count + 1 >= 3 THEN 'flagged' ELSE moderation_status END
            WHERE update_id = :id AND moderation_status != 'removed'
        ")->execute([':id' => $update_id]);

        record_system_error_or_event_log(
            $database_connection,
            'warning',
            'community_updates',
            "Community street update #{$update_id} reported for moderation review",
            '',
            $current_user_id
        );
    }

    send_json_response([
        'status' => 'reported',
        'already_reported' => $dedupe_insert->rowCount() === 0,
        'message' => $dedupe_insert->rowCount() === 0
            ? 'You already reported this observation.'
            : 'Observation flagged for moderation review.',
    ]);
}

if ($action === 'create') {
    enforce_sqlite_rate_limit(
        $database_connection,
        'create_community_update:' . $current_user_id,
        6,
        3600,
        'You can post up to 6 community street observations per hour.'
    );

    $category = trim((string)($request_data['update_category'] ?? ''));
    $location_name = trim((string)($request_data['location_name'] ?? ''));
    $district_label = trim((string)($request_data['district_label'] ?? 'Philippines'));
    $summary_note = trim((string)($request_data['summary_note'] ?? ''));
    $latitude = isset($request_data['latitude']) && is_numeric($request_data['latitude']) ? (float)$request_data['latitude'] : null;
    $longitude = isset($request_data['longitude']) && is_numeric($request_data['longitude']) ? (float)$request_data['longitude'] : null;
    $point_of_interest_id = isset($request_data['point_of_interest_id']) && (int)$request_data['point_of_interest_id'] > 0
        ? (int)$request_data['point_of_interest_id']
        : null;

    if (!array_key_exists($category, $allowed_categories)) {
        send_json_response(['error' => 'Choose a valid street or accessibility observation category.'], 422);
    }
    if (mb_strlen($location_name) < 3 || mb_strlen($summary_note) < 8 || mb_strlen($summary_note) > 160) {
        send_json_response(['error' => 'Provide a spot name and clear street observation (8–160 characters).'], 422);
    }
    if ($latitude === null || $longitude === null || $latitude < 4.4 || $latitude > 21.4 || $longitude < 116.0 || $longitude > 127.5) {
        send_json_response(['error' => 'Provide valid Philippine coordinates for this observation.'], 422);
    }

    $note_safety_error = validate_requester_note_safety($location_name . ' ' . $summary_note, 260);
    if ($note_safety_error !== null) {
        send_json_response(['error' => $note_safety_error], 422);
    }

    $created_at = date('Y-m-d H:i:s');
    $expires_at = date('Y-m-d H:i:s', time() + (12 * 3600));
    $database_connection->prepare("
        INSERT INTO community_street_updates
            (author_user_id, point_of_interest_id, location_name, district_label, latitude, longitude, update_category, summary_note, moderation_status, expires_at, created_at)
        VALUES
            (:author_id, :poi_id, :location_name, :district_label, :latitude, :longitude, :category, :summary_note, 'active', :expires_at, :created_at)
    ")->execute([
        ':author_id' => $current_user_id,
        ':poi_id' => $point_of_interest_id,
        ':location_name' => mb_substr($location_name, 0, 90),
        ':district_label' => mb_substr($district_label ?: 'Philippines', 0, 60),
        ':latitude' => round($latitude, 6),
        ':longitude' => round($longitude, 6),
        ':category' => $category,
        ':summary_note' => mb_substr($summary_note, 0, 160),
        ':expires_at' => $expires_at,
        ':created_at' => $created_at,
    ]);

    send_json_response([
        'status' => 'created',
        'update_id' => (int)$database_connection->lastInsertId(),
        'expires_at' => $expires_at,
        'message' => 'Community street observation posted (auto-expires after 12 hours).',
    ], 201);
}

send_json_response(['error' => 'Unknown community update action.'], 422);
