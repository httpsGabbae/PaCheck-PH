<?php
declare(strict_types=1);

const PCPH_API_VERSION = '1.1';

function ensure_extended_platform_tables_and_columns(PDO $database_connection): void
{
    static $has_checked_extended_schema = false;
    if ($has_checked_extended_schema) {
        return;
    }

    $user_columns = array_column($database_connection->query('PRAGMA table_info(user_accounts)')->fetchAll(), 'name');
    if (!in_array('preferred_scout_radius_meters', $user_columns, true)) {
        $database_connection->exec('ALTER TABLE user_accounts ADD COLUMN preferred_scout_radius_meters INTEGER NOT NULL DEFAULT 500');
    }

    $request_columns = array_column($database_connection->query('PRAGMA table_info(recon_requests)')->fetchAll(), 'name');
    if (!in_array('withdrawal_reason', $request_columns, true)) {
        $database_connection->exec('ALTER TABLE recon_requests ADD COLUMN withdrawal_reason TEXT NULL');
    }
    if (!in_array('parent_request_id', $request_columns, true)) {
        $database_connection->exec('ALTER TABLE recon_requests ADD COLUMN parent_request_id INTEGER NULL');
    }
    if (!in_array('recording_distance_meters', $request_columns, true)) {
        $database_connection->exec('ALTER TABLE recon_requests ADD COLUMN recording_distance_meters INTEGER NULL');
    }

    $database_connection->exec("
        CREATE TABLE IF NOT EXISTS saved_user_locations (
            saved_location_id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            label TEXT NOT NULL,
            district_label TEXT NOT NULL DEFAULT 'Philippines',
            latitude REAL NOT NULL,
            longitude REAL NOT NULL,
            point_of_interest_id INTEGER NULL,
            created_at TEXT NOT NULL,
            FOREIGN KEY (user_id) REFERENCES user_accounts(user_id)
        );
        CREATE INDEX IF NOT EXISTS index_saved_locations_user ON saved_user_locations (user_id, saved_location_id DESC);

        CREATE TABLE IF NOT EXISTS temporary_clip_share_links (
            share_link_id INTEGER PRIMARY KEY AUTOINCREMENT,
            share_token_hash TEXT NOT NULL UNIQUE,
            recon_request_id INTEGER NOT NULL,
            created_by_user_id INTEGER NOT NULL,
            expires_at TEXT NOT NULL,
            revoked_at TEXT NULL,
            created_at TEXT NOT NULL,
            FOREIGN KEY (recon_request_id) REFERENCES recon_requests(recon_request_id),
            FOREIGN KEY (created_by_user_id) REFERENCES user_accounts(user_id)
        );
        CREATE INDEX IF NOT EXISTS index_share_links_request ON temporary_clip_share_links (recon_request_id, expires_at);

        CREATE TABLE IF NOT EXISTS restricted_area_appeals (
            appeal_id INTEGER PRIMARY KEY AUTOINCREMENT,
            submitted_by_user_id INTEGER NOT NULL,
            latitude REAL NOT NULL,
            longitude REAL NOT NULL,
            location_label TEXT NOT NULL,
            current_classification TEXT NOT NULL CHECK (current_classification IN ('restricted', 'private', 'uncertain')),
            requester_explanation TEXT NOT NULL,
            appeal_status TEXT NOT NULL DEFAULT 'pending' CHECK (appeal_status IN ('pending', 'approved_public', 'confirmed_restricted', 'confirmed_private')),
            reviewed_by_admin_id INTEGER NULL,
            admin_resolution_note TEXT NULL,
            created_at TEXT NOT NULL,
            reviewed_at TEXT NULL,
            FOREIGN KEY (submitted_by_user_id) REFERENCES user_accounts(user_id)
        );
        CREATE INDEX IF NOT EXISTS index_appeals_status_created ON restricted_area_appeals (appeal_status, created_at DESC);

        CREATE TABLE IF NOT EXISTS community_street_updates (
            update_id INTEGER PRIMARY KEY AUTOINCREMENT,
            author_user_id INTEGER NOT NULL,
            point_of_interest_id INTEGER NULL,
            location_name TEXT NOT NULL,
            district_label TEXT NOT NULL DEFAULT 'Philippines',
            latitude REAL NOT NULL,
            longitude REAL NOT NULL,
            update_category TEXT NOT NULL CHECK (update_category IN (
                'blocked_sidewalk',
                'missing_ramp',
                'pedestrian_crossing',
                'flooding_alert',
                'roadwork_obstacle',
                'crowd_update'
            )),
            summary_note TEXT NOT NULL,
            report_count INTEGER NOT NULL DEFAULT 0,
            moderation_status TEXT NOT NULL DEFAULT 'active' CHECK (moderation_status IN ('active', 'flagged', 'removed')),
            expires_at TEXT NOT NULL,
            created_at TEXT NOT NULL,
            FOREIGN KEY (author_user_id) REFERENCES user_accounts(user_id)
        );
        CREATE INDEX IF NOT EXISTS index_community_updates_active ON community_street_updates (moderation_status, expires_at DESC);

        CREATE TABLE IF NOT EXISTS community_street_update_reports (
            update_id INTEGER NOT NULL,
            reporter_user_id INTEGER NOT NULL,
            created_at TEXT NOT NULL,
            PRIMARY KEY (update_id, reporter_user_id),
            FOREIGN KEY (update_id) REFERENCES community_street_updates(update_id),
            FOREIGN KEY (reporter_user_id) REFERENCES user_accounts(user_id)
        );

        CREATE TABLE IF NOT EXISTS weather_context_cache (
            grid_cell_key TEXT PRIMARY KEY,
            temperature_c REAL NOT NULL,
            precipitation_mm REAL NOT NULL,
            weather_code INTEGER NOT NULL,
            weather_label TEXT NOT NULL,
            wind_kph REAL NOT NULL,
            fetched_at TEXT NOT NULL
        );
    ");

    $has_checked_extended_schema = true;
}

function get_authoritative_prepaid_load_catalog(): array
{
    return [
        [
            'reward_label' => 'Globe/Smart/DITO 50 PHP Load',
            'point_cost' => 50,
            'redemption_type' => 'prepaid_mobile_load',
        ],
        [
            'reward_label' => 'Globe/Smart/DITO 100 PHP Load',
            'point_cost' => 100,
            'redemption_type' => 'prepaid_mobile_load',
        ],
    ];
}

function get_supported_prepaid_load_point_cost_map(): array
{
    $cost_map = [
        'Globe / TM 30 PHP Load' => 30,
        'Smart / TNT 30 PHP Load' => 30,
        'DITO 30 PHP Load' => 30,
        'Globe / TM 50 PHP Load' => 50,
        'Smart / TNT 50 PHP Load' => 50,
    ];
    foreach (get_authoritative_prepaid_load_catalog() as $catalog_item) {
        $cost_map[(string)$catalog_item['reward_label']] = (int)$catalog_item['point_cost'];
    }
    return $cost_map;
}

function build_request_lifecycle_timeline(array $recon_row): array
{
    $timeline = [];
    if (!empty($recon_row['created_at'])) {
        $timeline[] = [
            'stage' => 'submitted',
            'label' => 'Request submitted',
            'timestamp' => (string)$recon_row['created_at'],
        ];
    }

    $status = (string)($recon_row['request_status'] ?? 'open');
    if ($status === 'open') {
        $timeline[] = [
            'stage' => 'awaiting_scout',
            'label' => 'Awaiting nearby Scout',
            'timestamp' => (string)($recon_row['created_at'] ?? ''),
        ];
    }

    if (!empty($recon_row['claimed_at'])) {
        $timeline[] = [
            'stage' => 'scout_accepted',
            'label' => 'Scout accepted',
            'timestamp' => (string)$recon_row['claimed_at'],
        ];
    }

    if (!empty($recon_row['processing_started_at']) && $status === 'processing_video') {
        $timeline[] = [
            'stage' => 'video_processing',
            'label' => 'Privacy blurring & verification',
            'timestamp' => (string)$recon_row['processing_started_at'],
        ];
    }

    if (!empty($recon_row['submitted_at'])) {
        $timeline[] = [
            'stage' => 'ready_for_viewing',
            'label' => 'Blurred clip ready for viewing',
            'timestamp' => (string)$recon_row['submitted_at'],
        ];
    }

    $resolved_at = (string)($recon_row['resolved_at'] ?? '');
    if ($status === 'approved') {
        $timeline[] = [
            'stage' => 'completed',
            'label' => 'Completed & Scout rewarded',
            'timestamp' => $resolved_at !== '' ? $resolved_at : (string)($recon_row['submitted_at'] ?? ''),
        ];
    } elseif ($status === 'disputed') {
        $reason = (string)($recon_row['dispute_reason'] ?? 'under_review');
        $timeline[] = [
            'stage' => 'disputed',
            'label' => "Reported for review ({$reason})",
            'timestamp' => $resolved_at !== '' ? $resolved_at : (string)($recon_row['submitted_at'] ?? ''),
        ];
    } elseif ($status === 'cancelled_unsafe') {
        $withdrawal_reason = (string)($recon_row['withdrawal_reason'] ?? 'safety_withdrawal');
        $timeline[] = [
            'stage' => 'cancelled',
            'label' => $withdrawal_reason === 'requester_cancelled'
                ? 'Cancelled by requester (pass refunded)'
                : "Scout safe withdrawal ({$withdrawal_reason}, pass refunded)",
            'timestamp' => $resolved_at,
        ];
    } elseif ($status === 'expired') {
        $timeline[] = [
            'stage' => 'expired',
            'label' => 'Expired (Check Pass refunded)',
            'timestamp' => $resolved_at !== '' ? $resolved_at : (string)($recon_row['request_expires_at'] ?? ''),
        ];
    }

    return $timeline;
}

function compute_clip_freshness_metadata(array $recon_row): array
{
    $submitted_at = (string)($recon_row['submitted_at'] ?? '');
    $video_expires_at = (string)($recon_row['video_expires_at'] ?? '');
    $recording_distance = isset($recon_row['recording_distance_meters']) && $recon_row['recording_distance_meters'] !== null
        ? (int)$recon_row['recording_distance_meters']
        : null;

    if ($submitted_at === '') {
        return [
            'minutes_since_recorded' => null,
            'freshness_label' => 'No clip yet',
            'freshness_tier' => 'none',
            'recording_distance_meters' => $recording_distance,
            'location_verification_state' => 'pending',
        ];
    }

    $submitted_epoch = strtotime($submitted_at) ?: time();
    $minutes_ago = max(0, (int)floor((time() - $submitted_epoch) / 60));
    $is_expired = $video_expires_at !== '' && $video_expires_at <= date('Y-m-d H:i:s');

    if ($is_expired) {
        $tier = 'expired';
        $label = 'Expired (>24h)';
    } elseif ($minutes_ago <= 15) {
        $tier = 'fresh';
        $label = $minutes_ago <= 1 ? 'Fresh • just recorded' : "Fresh • {$minutes_ago}m ago";
    } elseif ($minutes_ago <= 60) {
        $tier = 'recent';
        $label = "Recent • {$minutes_ago}m ago";
    } elseif ($minutes_ago <= 360) {
        $hours_ago = max(1, (int)floor($minutes_ago / 60));
        $tier = 'aging';
        $label = "Older • {$hours_ago}h ago";
    } else {
        $hours_ago = max(1, (int)floor($minutes_ago / 60));
        $tier = 'historical';
        $label = "Historical • {$hours_ago}h ago (not live)";
    }

    $location_state = 'gps_verified';
    if ($recording_distance !== null && $recording_distance > 120) {
        $location_state = 'gps_edge_distance';
    }

    return [
        'minutes_since_recorded' => $minutes_ago,
        'freshness_label' => $label,
        'freshness_tier' => $tier,
        'recording_distance_meters' => $recording_distance,
        'location_verification_state' => $location_state,
    ];
}

function build_scout_reputation_and_badges(PDO $database_connection, array $user_row): array
{
    $user_id = (int)$user_row['user_id'];
    $approved_clips = (int)($user_row['total_approved_clips'] ?? 0);
    $streak_count = (int)($user_row['scout_approved_streak_count'] ?? 0);
    $is_mobile_verified = !empty($user_row['mobile_verified_at']);

    // Count only confirmed disputes (never penalize legitimate safety withdrawals).
    $disputes_query = $database_connection->prepare("
        SELECT COUNT(*) FROM recon_requests
        WHERE claimed_by_scout_id = :scout_id AND request_status = 'disputed'
    ");
    $disputes_query->execute([':scout_id' => $user_id]);
    $disputed_count = (int)$disputes_query->fetchColumn();

    $today_start = date('Y-m-d 00:00:00');
    $today_activity_query = $database_connection->prepare("
        SELECT COUNT(*) FROM recon_requests
        WHERE claimed_by_scout_id = :scout_id
          AND request_status IN ('submitted', 'approved')
          AND submitted_at >= :today_start
    ");
    $today_activity_query->execute([':scout_id' => $user_id, ':today_start' => $today_start]);
    $clips_completed_today = (int)$today_activity_query->fetchColumn();

    $total_evaluated = $approved_clips + $disputed_count;
    $reliability_percent = $total_evaluated > 0
        ? (int)round(($approved_clips / $total_evaluated) * 100)
        : 100;

    $tier_label = 'New Scout';
    if ($approved_clips >= 25 && $reliability_percent >= 92) {
        $tier_label = 'Trusted Community Scout';
    } elseif ($approved_clips >= 5 && $reliability_percent >= 85) {
        $tier_label = 'Reliable Street Scout';
    } elseif ($approved_clips >= 1) {
        $tier_label = 'Active Scout';
    }

    $badges = [];
    if ($is_mobile_verified) {
        $badges[] = 'Verified Mobile Scout';
    }
    if ($approved_clips >= 1) {
        $badges[] = 'First Street Check';
    }
    if ($streak_count >= 3) {
        $badges[] = '3x Quality Streak';
    }
    if ($approved_clips >= 10 && $reliability_percent >= 90) {
        $badges[] = 'High Accuracy Scout';
    }

    return [
        'tier_label' => $tier_label,
        'reliability_percent' => $reliability_percent,
        'total_approved_clips' => $approved_clips,
        'approved_streak_count' => $streak_count,
        'clips_completed_today' => $clips_completed_today,
        'is_mobile_verified' => $is_mobile_verified,
        'badges' => $badges,
    ];
}

function find_nearby_alternative_public_spots(
    PDO $database_connection,
    float $latitude,
    float $longitude,
    int $exclude_poi_id = 0
): array {
    $active_cutoff = date('Y-m-d H:i:s', time() - 300);
    $online_scouts = $database_connection->prepare("
        SELECT last_known_latitude, last_known_longitude
        FROM user_accounts
        WHERE is_scout_on_duty = 1
          AND is_account_suspended = 0
          AND last_known_latitude IS NOT NULL
          AND last_known_longitude IS NOT NULL
          AND last_location_updated_at >= :cutoff
    ");
    $online_scouts->execute([':cutoff' => $active_cutoff]);
    $scout_rows = $online_scouts->fetchAll();
    if (empty($scout_rows)) {
        return [];
    }

    $pois = $database_connection->query("
        SELECT point_of_interest_id, location_name, district_label, latitude, longitude
        FROM approved_points_of_interest
        WHERE is_active = 1
    ")->fetchAll();

    $alternatives = [];
    foreach ($pois as $poi_row) {
        $poi_id = (int)$poi_row['point_of_interest_id'];
        if ($poi_id === $exclude_poi_id) {
            continue;
        }
        $distance_from_requested = calculate_distance_in_meters(
            $latitude,
            $longitude,
            (float)$poi_row['latitude'],
            (float)$poi_row['longitude']
        );
        if ($distance_from_requested < 60.0 || $distance_from_requested > 3000.0) {
            continue;
        }

        $nearby_scout_count = 0;
        foreach ($scout_rows as $scout) {
            $scout_distance = calculate_distance_in_meters(
                (float)$poi_row['latitude'],
                (float)$poi_row['longitude'],
                (float)$scout['last_known_latitude'],
                (float)$scout['last_known_longitude']
            );
            if ($scout_distance <= 500.0) {
                $nearby_scout_count++;
            }
        }
        if ($nearby_scout_count > 0) {
            $alternatives[] = [
                'point_of_interest_id' => $poi_id,
                'location_name' => (string)$poi_row['location_name'],
                'district_label' => (string)$poi_row['district_label'],
                'latitude' => (float)$poi_row['latitude'],
                'longitude' => (float)$poi_row['longitude'],
                'distance_from_requested_meters' => (int)round($distance_from_requested),
                'nearby_scout_count' => $nearby_scout_count,
                'notice' => 'Alternative nearby public spot (not the exact requested pin).',
            ];
        }
    }

    usort($alternatives, static function (array $first, array $second): int {
        return $first['distance_from_requested_meters'] <=> $second['distance_from_requested_meters'];
    });
    return array_slice($alternatives, 0, 3);
}
