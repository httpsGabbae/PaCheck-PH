<?php
declare(strict_types=1);

const PCPH_API_VERSION = '1.1';
const FRESH_CLIP_UNLOCK_WINDOW_SECONDS = 900;

function ensure_recon_clip_unlocks_table_exists(PDO $database_connection): void
{
    static $initialized_connection_ids = [];
    $connection_object_id = spl_object_id($database_connection);
    if (!empty($initialized_connection_ids[$connection_object_id])) {
        return;
    }

    $database_connection->exec("
        CREATE TABLE IF NOT EXISTS recon_clip_unlocks (
            recon_request_id INTEGER NOT NULL,
            buyer_user_id INTEGER NOT NULL,
            scout_user_id INTEGER NOT NULL,
            pass_cost_count INTEGER NOT NULL DEFAULT 1,
            scout_reward_points INTEGER NOT NULL DEFAULT 15,
            created_at TEXT NOT NULL,
            PRIMARY KEY (recon_request_id, buyer_user_id),
            FOREIGN KEY (recon_request_id) REFERENCES recon_requests(recon_request_id),
            FOREIGN KEY (buyer_user_id) REFERENCES user_accounts(user_id),
            FOREIGN KEY (scout_user_id) REFERENCES user_accounts(user_id)
        );
        CREATE INDEX IF NOT EXISTS index_clip_unlocks_buyer ON recon_clip_unlocks (buyer_user_id, created_at DESC);
        CREATE INDEX IF NOT EXISTS index_clip_unlocks_scout ON recon_clip_unlocks (scout_user_id, created_at DESC);
    ");
    $initialized_connection_ids[$connection_object_id] = true;
}

function has_user_unlocked_recon_clip(
    PDO $database_connection,
    int $recon_request_id,
    int $viewer_user_id
): bool {
    if ($recon_request_id <= 0 || $viewer_user_id <= 0) {
        return false;
    }
    ensure_recon_clip_unlocks_table_exists($database_connection);
    $unlock_lookup_query = $database_connection->prepare("
        SELECT 1
        FROM recon_clip_unlocks
        WHERE recon_request_id = :recon_request_id
          AND buyer_user_id = :buyer_user_id
        LIMIT 1
    ");
    $unlock_lookup_query->execute([
        ':recon_request_id' => $recon_request_id,
        ':buyer_user_id' => $viewer_user_id,
    ]);
    return (bool)$unlock_lookup_query->fetchColumn();
}

function load_unlocked_clip_id_lookup_for_user(PDO $database_connection, int $viewer_user_id): array
{
    if ($viewer_user_id <= 0) {
        return [];
    }
    ensure_recon_clip_unlocks_table_exists($database_connection);
    $unlocked_ids_query = $database_connection->prepare("
        SELECT recon_request_id
        FROM recon_clip_unlocks
        WHERE buyer_user_id = :buyer_user_id
    ");
    $unlocked_ids_query->execute([':buyer_user_id' => $viewer_user_id]);
    $unlocked_clip_lookup = [];
    foreach ($unlocked_ids_query->fetchAll(PDO::FETCH_COLUMN) as $unlocked_request_id) {
        $unlocked_clip_lookup[(int)$unlocked_request_id] = true;
    }
    return $unlocked_clip_lookup;
}

function is_recon_clip_within_fresh_unlock_window(string $submitted_at_timestamp, ?int $reference_epoch = null): bool
{
    if ($submitted_at_timestamp === '') {
        return false;
    }
    $submitted_epoch = strtotime($submitted_at_timestamp);
    if ($submitted_epoch === false) {
        return false;
    }
    $now_epoch = $reference_epoch ?? time();
    return ($now_epoch - $submitted_epoch) <= FRESH_CLIP_UNLOCK_WINDOW_SECONDS;
}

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

        CREATE TABLE IF NOT EXISTS beta_access_requests (
            request_id INTEGER PRIMARY KEY AUTOINCREMENT,
            requester_name TEXT NOT NULL,
            mobile_number TEXT NOT NULL,
            email_address TEXT NOT NULL,
            request_note TEXT NULL,
            privacy_consent_accepted INTEGER NOT NULL DEFAULT 1,
            request_status TEXT NOT NULL DEFAULT 'pending' CHECK (request_status IN ('pending', 'approved', 'rejected', 'revoked')),
            apk_download_token_hash TEXT NULL UNIQUE,
            apk_token_expires_at TEXT NULL,
            apk_download_count INTEGER NOT NULL DEFAULT 0,
            reviewed_by_admin_id INTEGER NULL,
            admin_note TEXT NULL,
            client_ip_address TEXT NULL,
            created_at TEXT NOT NULL,
            reviewed_at TEXT NULL
        );
        CREATE INDEX IF NOT EXISTS index_beta_access_status_created ON beta_access_requests (request_status, created_at DESC);
        CREATE INDEX IF NOT EXISTS index_beta_access_mobile_status ON beta_access_requests (mobile_number, request_status);
    ");

    ensure_recon_clip_unlocks_table_exists($database_connection);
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

function is_invite_only_beta_gate_enabled(PDO $database_connection): bool
{
    $explicit_setting = get_safety_setting_value($database_connection, 'is_invite_only_beta_enabled', '');
    if ($explicit_setting === '1') {
        return true;
    }
    if ($explicit_setting === '0') {
        return false;
    }

    $env_override = strtolower(trim((string)(getenv('PCPH_INVITE_ONLY_BETA') ?: '')));
    if (in_array($env_override, ['1', 'true', 'yes', 'on'], true)) {
        return true;
    }
    if (in_array($env_override, ['0', 'false', 'no', 'off'], true)) {
        return false;
    }

    return !is_local_development_environment();
}

function is_safe_https_apk_download_url(string $candidate_url): bool
{
    $trimmed_url = trim($candidate_url);
    if ($trimmed_url === '' || strlen($trimmed_url) > 500) {
        return false;
    }
    if (filter_var($trimmed_url, FILTER_VALIDATE_URL) === false) {
        return false;
    }
    $parsed_parts = parse_url($trimmed_url);
    $scheme = strtolower((string)($parsed_parts['scheme'] ?? ''));
    $host = trim((string)($parsed_parts['host'] ?? ''));
    return $scheme === 'https' && $host !== '';
}

function get_beta_access_and_apk_config(PDO $database_connection): array
{
    $saved_apk_url = trim(get_safety_setting_value($database_connection, 'beta_apk_download_url', ''));
    if ($saved_apk_url === '') {
        $saved_apk_url = trim((string)(getenv('PCPH_ANDROID_APK_DOWNLOAD_URL') ?: ''));
    }
    $verified_apk_url = is_safe_https_apk_download_url($saved_apk_url) ? $saved_apk_url : '';

    $apk_version_label = trim(get_safety_setting_value($database_connection, 'beta_apk_version_label', ''));
    if ($apk_version_label === '') {
        $apk_version_label = trim((string)(getenv('PCPH_ANDROID_APK_VERSION') ?: '1.0.0-beta'));
    }

    $apk_sha256_checksum = trim(get_safety_setting_value($database_connection, 'beta_apk_sha256_checksum', ''));
    if ($apk_sha256_checksum === '') {
        $apk_sha256_checksum = trim((string)(getenv('PCPH_ANDROID_APK_SHA256') ?: ''));
    }

    $contact_email = trim(get_safety_setting_value($database_connection, 'beta_contact_email', ''));
    if ($contact_email === '') {
        $contact_email = trim((string)(getenv('PCPH_BETA_CONTACT_EMAIL') ?: 'support@pacheck.ph'));
    }

    $local_apk_file_path = dirname(__DIR__) . '/private_storage/beta_apk/pacheck-ph-beta.apk';
    $local_apk_exists = is_file($local_apk_file_path) && is_readable($local_apk_file_path) && (int)filesize($local_apk_file_path) > 0;
    $local_apk_size_mb = $local_apk_exists ? round(((float)filesize($local_apk_file_path)) / 1048576.0, 2) : 0.0;

    return [
        'is_invite_only_beta_enabled' => is_invite_only_beta_gate_enabled($database_connection),
        'beta_contact_email' => $contact_email,
        'apk_download_url' => $verified_apk_url,
        'apk_version_label' => $apk_version_label,
        'apk_sha256_checksum' => $apk_sha256_checksum,
        'local_apk_file_path' => $local_apk_file_path,
        'local_apk_exists' => $local_apk_exists,
        'local_apk_size_mb' => $local_apk_size_mb,
        'apk_available' => $local_apk_exists || $verified_apk_url !== '',
    ];
}

function is_mobile_number_approved_for_beta_access(PDO $database_connection, string $mobile_number): bool
{
    ensure_extended_platform_tables_and_columns($database_connection);
    $approval_query = $database_connection->prepare("
        SELECT request_id
        FROM beta_access_requests
        WHERE mobile_number = :mobile_number AND request_status = 'approved'
        LIMIT 1
    ");
    $approval_query->execute([':mobile_number' => $mobile_number]);
    return (bool)$approval_query->fetch();
}
