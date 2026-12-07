<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    send_json_response(['error' => 'Use GET to retrieve street coverage, trends, or street comparison.'], 405);
}

$current_user = require_authenticated_user($database_connection);
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}
ensure_extended_platform_tables_and_columns($database_connection);

$now_epoch = time();
$one_hour_ago = date('Y-m-d H:i:s', $now_epoch - 3600);
$twenty_four_hours_ago = date('Y-m-d H:i:s', $now_epoch - 86400);
$seven_days_ago = date('Y-m-d H:i:s', $now_epoch - (7 * 86400));

// 1. Aggregated Street Coverage Heatmap (no individual Scout trails exposed)
$coverage_query = $database_connection->prepare("
    SELECT p.point_of_interest_id, p.location_name, p.district_label, p.latitude, p.longitude,
           COUNT(r.recon_request_id) AS successful_checks_7d,
           MAX(r.submitted_at) AS last_successful_check_at
    FROM approved_points_of_interest p
    LEFT JOIN recon_requests r
      ON r.point_of_interest_id = p.point_of_interest_id
     AND r.request_status IN ('submitted', 'approved')
     AND r.submitted_at >= :seven_days_ago
    WHERE p.is_active = 1
    GROUP BY p.point_of_interest_id
    ORDER BY successful_checks_7d DESC, p.location_name ASC
    LIMIT 120
");
$coverage_query->execute([':seven_days_ago' => $seven_days_ago]);

$coverage_heatmap = [];
foreach ($coverage_query->fetchAll() as $row) {
    $last_check = (string)($row['last_successful_check_at'] ?? '');
    if ($last_check === '') {
        $coverage_tier = 'uncovered';
    } elseif ($last_check >= $one_hour_ago) {
        $coverage_tier = 'recent';
    } elseif ($last_check >= $twenty_four_hours_ago) {
        $coverage_tier = 'aging';
    } else {
        $coverage_tier = 'historical';
    }
    $coverage_heatmap[] = [
        'point_of_interest_id' => (int)$row['point_of_interest_id'],
        'location_name' => (string)$row['location_name'],
        'district_label' => (string)$row['district_label'],
        'latitude' => (float)$row['latitude'],
        'longitude' => (float)$row['longitude'],
        'successful_checks_7d' => (int)$row['successful_checks_7d'],
        'last_successful_check_at' => $last_check !== '' ? $last_check : null,
        'coverage_tier' => $coverage_tier,
    ];
}

// 2. Aggregated 7-Day Street Condition Trends (from real verified Scout verdicts + community observations)
$verdict_trends_query = $database_connection->prepare("
    SELECT p.point_of_interest_id, p.location_name, p.district_label,
           r.recon_tag, r.scout_quick_verdict, COUNT(*) AS observation_count,
           MAX(r.submitted_at) AS latest_observed_at
    FROM recon_requests r
    JOIN approved_points_of_interest p ON p.point_of_interest_id = r.point_of_interest_id
    WHERE r.request_status IN ('submitted', 'approved')
      AND r.scout_quick_verdict IS NOT NULL
      AND r.submitted_at >= :seven_days_ago
    GROUP BY p.point_of_interest_id, r.recon_tag, r.scout_quick_verdict
    ORDER BY observation_count DESC, latest_observed_at DESC
    LIMIT 30
");
$verdict_trends_query->execute([':seven_days_ago' => $seven_days_ago]);
$street_condition_trends = array_map(static function (array $row): array {
    $count = (int)$row['observation_count'];
    return [
        'point_of_interest_id' => (int)$row['point_of_interest_id'],
        'location_name' => (string)$row['location_name'],
        'district_label' => (string)$row['district_label'],
        'recon_tag' => (string)$row['recon_tag'],
        'observed_verdict' => (string)$row['scout_quick_verdict'],
        'observation_count_7d' => $count,
        'confidence_label' => $count >= 3 ? 'recurring_pattern' : 'limited_observations',
        'latest_observed_at' => (string)$row['latest_observed_at'],
    ];
}, $verdict_trends_query->fetchAll());

// 3. Optional Street Comparison Mode (?compare_poi_ids=id1,id2)
$comparison = null;
$raw_compare = trim((string)($_GET['compare_poi_ids'] ?? ''));
if ($raw_compare !== '') {
    $compare_ids = array_values(array_unique(array_filter(array_map('intval', explode(',', $raw_compare)), static fn (int $id): bool => $id > 0)));
    if (count($compare_ids) === 2) {
        $spot_comparisons = [];
        $poi_lookup = $database_connection->prepare("
            SELECT point_of_interest_id, location_name, district_label, latitude, longitude
            FROM approved_points_of_interest
            WHERE point_of_interest_id = :poi_id AND is_active = 1
        ");
        $latest_clip_lookup = $database_connection->prepare("
            SELECT recon_request_id, recon_tag, scout_quick_verdict, submitted_at, video_expires_at,
                   recording_distance_meters, ai_match_status
            FROM recon_requests
            WHERE point_of_interest_id = :poi_id
              AND request_status IN ('submitted', 'approved')
            ORDER BY recon_request_id DESC
            LIMIT 1
        ");
        $count_7d_lookup = $database_connection->prepare("
            SELECT COUNT(*) FROM recon_requests
            WHERE point_of_interest_id = :poi_id
              AND request_status IN ('submitted', 'approved')
              AND submitted_at >= :seven_days_ago
        ");

        foreach ($compare_ids as $poi_id) {
            $poi_lookup->execute([':poi_id' => $poi_id]);
            $poi_row = $poi_lookup->fetch();
            if (!$poi_row) {
                continue;
            }
            $latest_clip_lookup->execute([':poi_id' => $poi_id]);
            $latest_clip = $latest_clip_lookup->fetch();
            $count_7d_lookup->execute([':poi_id' => $poi_id, ':seven_days_ago' => $seven_days_ago]);
            $checks_7d = (int)$count_7d_lookup->fetchColumn();

            $freshness = is_array($latest_clip)
                ? compute_clip_freshness_metadata($latest_clip)
                : compute_clip_freshness_metadata([]);

            $spot_comparisons[] = [
                'point_of_interest_id' => $poi_id,
                'location_name' => (string)$poi_row['location_name'],
                'district_label' => (string)$poi_row['district_label'],
                'has_recent_clip' => is_array($latest_clip),
                'latest_recon_tag' => is_array($latest_clip) ? (string)$latest_clip['recon_tag'] : null,
                'latest_verdict' => is_array($latest_clip) ? (string)($latest_clip['scout_quick_verdict'] ?? '') : null,
                'recorded_at' => is_array($latest_clip) ? (string)$latest_clip['submitted_at'] : null,
                'freshness' => $freshness,
                'successful_checks_7d' => $checks_7d,
            ];
        }

        if (count($spot_comparisons) === 2) {
            $comparison = [
                'spots' => $spot_comparisons,
                'simultaneous_disclaimer' => 'Clips for each location were recorded independently at their listed timestamps and do not represent simultaneous live video.',
            ];
        }
    }
}

send_json_response([
    'generated_at' => date('Y-m-d H:i:s'),
    'coverage_heatmap' => $coverage_heatmap,
    'street_condition_trends' => $street_condition_trends,
    'comparison' => $comparison,
]);
