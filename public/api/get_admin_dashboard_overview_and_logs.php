<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    send_json_response(['error' => 'Use GET to load admin dashboard metrics.'], 405);
}

$current_user = require_authenticated_user($database_connection);
if ((int)$current_user['is_admin'] !== 1) {
    send_json_response(['error' => 'Admin access required.'], 403);
}

ensure_system_error_logs_table_exists($database_connection);
ensure_extended_platform_tables_and_columns($database_connection);
run_lightweight_expiry_maintenance($database_connection, $blurred_videos_directory);

$current_manila_time = date('Y-m-d H:i:s');
$twenty_four_hours_ago = date('Y-m-d H:i:s', time() - 86400);

// 1. User & Scout metrics
$user_summary = $database_connection->query("
    SELECT
        COUNT(*) AS total_users,
        SUM(CASE WHEN is_scout_on_duty = 1 THEN 1 ELSE 0 END) AS active_scouts_on_duty,
        SUM(CASE WHEN is_account_suspended = 1 THEN 1 ELSE 0 END) AS suspended_users,
        SUM(CASE WHEN is_admin = 1 THEN 1 ELSE 0 END) AS admin_users,
        COALESCE(SUM(check_pass_balance), 0) AS total_passes_in_circulation,
        COALESCE(SUM(earned_reward_points), 0) AS total_reward_points_in_circulation
    FROM user_accounts
")->fetch() ?: [];

// 2. Recon Request metrics & status counts
$request_summary = $database_connection->query("
    SELECT
        COUNT(*) AS total_requests,
        SUM(CASE WHEN request_status = 'open' THEN 1 ELSE 0 END) AS open_requests,
        SUM(CASE WHEN request_status = 'claimed' OR request_status = 'processing_video' THEN 1 ELSE 0 END) AS in_progress_requests,
        SUM(CASE WHEN request_status = 'submitted' THEN 1 ELSE 0 END) AS submitted_requests,
        SUM(CASE WHEN request_status = 'approved' THEN 1 ELSE 0 END) AS approved_requests,
        SUM(CASE WHEN request_status = 'disputed' THEN 1 ELSE 0 END) AS disputed_requests,
        SUM(CASE WHEN request_status = 'cancelled_unsafe' AND COALESCE(withdrawal_reason, '') != 'requester_cancelled' THEN 1 ELSE 0 END) AS unsafe_cancelled_requests,
        SUM(CASE WHEN request_status = 'expired' THEN 1 ELSE 0 END) AS expired_requests
    FROM recon_requests
")->fetch() ?: [];

$approved_count = (int)($request_summary['approved_requests'] ?? 0);
$resolved_denominator = $approved_count
    + (int)($request_summary['disputed_requests'] ?? 0)
    + (int)($request_summary['unsafe_cancelled_requests'] ?? 0)
    + (int)($request_summary['expired_requests'] ?? 0);
$approval_rate_percent = $resolved_denominator > 0
    ? (int)round(($approved_count / $resolved_denominator) * 100)
    : 100;

// 3. Economy, Vouchers & Pending Queue counts
$topup_summary = $database_connection->query("
    SELECT
        COALESCE(SUM(CASE WHEN topup_status = 'approved' THEN amount_php ELSE 0 END), 0) AS approved_php_revenue,
        SUM(CASE WHEN topup_status = 'pending' THEN 1 ELSE 0 END) AS pending_topup_count
    FROM manual_pass_bundle_topups
")->fetch() ?: [];

$voucher_summary = $database_connection->query("
    SELECT
        SUM(CASE WHEN claimed_by_scout_id IS NULL THEN 1 ELSE 0 END) AS available_voucher_count,
        SUM(CASE WHEN claimed_by_scout_id IS NOT NULL THEN 1 ELSE 0 END) AS claimed_voucher_count
    FROM reward_voucher_inventory
")->fetch() ?: [];

$pending_spot_suggestion_count = (int)$database_connection->query("
    SELECT COUNT(*) FROM community_spot_suggestions WHERE suggestion_status = 'pending'
")->fetchColumn();

$pending_load_redemption_count = (int)$database_connection->query("
    SELECT COUNT(*) FROM reward_redemption_requests
    WHERE redemption_type = 'prepaid_mobile_load' AND fulfillment_status = 'pending'
")->fetchColumn();

$pending_beta_access_request_count = (int)$database_connection->query("
    SELECT COUNT(*) FROM beta_access_requests
    WHERE request_status = 'pending'
")->fetchColumn();

$beta_access_requests_list = $database_connection->query("
    SELECT request_id, requester_name, mobile_number, email_address, request_note,
           request_status, apk_token_expires_at, apk_download_count, admin_note,
           created_at, reviewed_at
    FROM beta_access_requests
    ORDER BY
        CASE request_status WHEN 'pending' THEN 0 WHEN 'approved' THEN 1 ELSE 2 END ASC,
        request_id DESC
    LIMIT 60
")->fetchAll();

$beta_apk_config = get_beta_access_and_apk_config($database_connection);

// 4. POIs & Gemini/Mapbox Restricted Zones summary
$poi_summary = $database_connection->query("
    SELECT
        SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) AS active_poi_count,
        SUM(CASE WHEN guard_cancellation_count > 0 THEN 1 ELSE 0 END) AS guard_flagged_poi_count
    FROM approved_points_of_interest
")->fetch() ?: [];

$ai_zone_summary = $database_connection->query("
    SELECT
        SUM(CASE WHEN zone_kind = 'restricted' THEN 1 ELSE 0 END) AS restricted_count,
        SUM(CASE WHEN zone_kind = 'private' THEN 1 ELSE 0 END) AS private_count,
        SUM(CASE WHEN zone_kind = 'public' THEN 1 ELSE 0 END) AS public_count
    FROM ai_restricted_area_cache
")->fetch() ?: [];

// 5. System Error & Event Log summary
$log_summary_query = $database_connection->prepare("
    SELECT
        COUNT(*) AS total_logs_count,
        SUM(CASE WHEN severity = 'error' AND created_at >= :since_time THEN 1 ELSE 0 END) AS error_logs_24h,
        SUM(CASE WHEN severity = 'warning' AND created_at >= :since_time THEN 1 ELSE 0 END) AS warning_logs_24h
    FROM system_error_and_event_logs
");
$log_summary_query->execute([':since_time' => $twenty_four_hours_ago]);
$log_summary = $log_summary_query->fetch() ?: [];

$sqlite_file_size_kb = file_exists($sqlite_database_path)
    ? (int)round(filesize($sqlite_database_path) / 1024)
    : 0;

// 6. Last 7 days daily request chart series
$daily_rows_by_date = [];
$seven_days_ago_date = date('Y-m-d', strtotime('-6 days'));
$daily_series_query = $database_connection->prepare("
    SELECT
        substr(created_at, 1, 10) AS request_date,
        COUNT(*) AS total_count,
        SUM(CASE WHEN request_status = 'approved' THEN 1 ELSE 0 END) AS approved_count,
        SUM(CASE WHEN request_status = 'disputed' OR (request_status = 'cancelled_unsafe' AND COALESCE(withdrawal_reason, '') != 'requester_cancelled') THEN 1 ELSE 0 END) AS flagged_count
    FROM recon_requests
    WHERE substr(created_at, 1, 10) >= :start_date
    GROUP BY substr(created_at, 1, 10)
");
$daily_series_query->execute([':start_date' => $seven_days_ago_date]);
foreach ($daily_series_query->fetchAll() as $day_row) {
    $daily_rows_by_date[(string)$day_row['request_date']] = $day_row;
}

$daily_request_series = [];
for ($day_offset = 6; $day_offset >= 0; $day_offset--) {
    $target_timestamp = strtotime("-{$day_offset} days");
    $iso_date = date('Y-m-d', $target_timestamp);
    $matched = $daily_rows_by_date[$iso_date] ?? null;
    $daily_request_series[] = [
        'iso_date' => $iso_date,
        'date_label' => date('M j', $target_timestamp),
        'total_count' => (int)($matched['total_count'] ?? 0),
        'approved_count' => (int)($matched['approved_count'] ?? 0),
        'flagged_count' => (int)($matched['flagged_count'] ?? 0),
    ];
}

// 7. Request tag distribution
$tag_rows = $database_connection->query("
    SELECT recon_tag, COUNT(*) AS tag_count
    FROM recon_requests
    GROUP BY recon_tag
    ORDER BY tag_count DESC
")->fetchAll();
$tag_count_map = [];
foreach ($tag_rows as $row) {
    $tag_count_map[(string)$row['recon_tag']] = (int)$row['tag_count'];
}
$known_tags = [
    ['tag_key' => 'street_flood_level', 'tag_label' => 'Street flood level'],
    ['tag_key' => 'queue_length', 'tag_label' => 'Commuter queue'],
    ['tag_key' => 'road_traffic', 'tag_label' => 'Road traffic'],
    ['tag_key' => 'crowd_density', 'tag_label' => 'Crowd density'],
    ['tag_key' => 'store_open_status', 'tag_label' => 'Open status'],
    ['tag_key' => 'weather_power', 'tag_label' => 'Weather & power'],
];
$request_tag_breakdown = [];
foreach ($known_tags as $tag_def) {
    $request_tag_breakdown[] = [
        'tag_key' => $tag_def['tag_key'],
        'tag_label' => $tag_def['tag_label'],
        'count' => $tag_count_map[$tag_def['tag_key']] ?? 0,
    ];
}

// 8. Actionable Reports & Moderation Queues
$disputed_clips = $database_connection->query("
    SELECT r.recon_request_id, r.recon_tag, r.dispute_reason, r.ai_match_status, r.ai_match_summary,
           r.submitted_at, p.location_name,
           req.display_name AS requester_name,
           scout.display_name AS scout_name
    FROM recon_requests r
    JOIN approved_points_of_interest p ON p.point_of_interest_id = r.point_of_interest_id
    JOIN user_accounts req ON req.user_id = r.requester_user_id
    LEFT JOIN user_accounts scout ON scout.user_id = r.claimed_by_scout_id
    WHERE r.request_status = 'disputed'
    ORDER BY r.submitted_at DESC
    LIMIT 40
")->fetchAll();

$unsafe_cancelled_reports = $database_connection->query("
    SELECT r.recon_request_id, r.recon_tag, r.dispute_reason, r.withdrawal_reason, r.resolved_at, r.created_at,
           p.location_name, p.district_label,
           scout.display_name AS scout_name
    FROM recon_requests r
    JOIN approved_points_of_interest p ON p.point_of_interest_id = r.point_of_interest_id
    LEFT JOIN user_accounts scout ON scout.user_id = r.claimed_by_scout_id
    WHERE r.request_status = 'cancelled_unsafe'
      AND COALESCE(r.withdrawal_reason, '') != 'requester_cancelled'
    ORDER BY COALESCE(r.resolved_at, r.created_at) DESC
    LIMIT 30
")->fetchAll();

$pending_pass_topups = $database_connection->query("
    SELECT t.topup_id, u.display_name AS requester_name, u.mobile_number,
           t.bundle_label, t.pass_count, t.amount_php, t.gcash_reference_number, t.created_at
    FROM manual_pass_bundle_topups t
    JOIN user_accounts u ON u.user_id = t.user_id
    WHERE t.topup_status = 'pending'
    ORDER BY t.created_at ASC
")->fetchAll();

$pending_spot_suggestions = $database_connection->query("
    SELECT s.suggestion_id, u.display_name AS submitted_by_name, s.location_name,
           s.district_label, s.exterior_vantage_note, s.latitude, s.longitude, s.created_at
    FROM community_spot_suggestions s
    JOIN user_accounts u ON u.user_id = s.submitted_by_user_id
    WHERE s.suggestion_status = 'pending'
    ORDER BY s.created_at ASC
")->fetchAll();

$pending_load_redemptions = $database_connection->query("
    SELECT rr.redemption_id, u.display_name AS scout_name, rr.reward_label,
           rr.point_cost, rr.recipient_mobile_number, rr.created_at
    FROM reward_redemption_requests rr
    JOIN user_accounts u ON u.user_id = rr.scout_user_id
    WHERE rr.redemption_type = 'prepaid_mobile_load' AND rr.fulfillment_status = 'pending'
    ORDER BY rr.created_at ASC
")->fetchAll();

// 9. Recent System Error & Event Logs
$recent_system_logs = $database_connection->query("
    SELECT l.log_id, l.severity, l.source_component, l.event_summary, l.detail_context,
           l.actor_user_id, l.client_ip_address, l.created_at,
           u.display_name AS actor_display_name, u.mobile_number AS actor_credential
    FROM system_error_and_event_logs l
    LEFT JOIN user_accounts u ON u.user_id = l.actor_user_id
    ORDER BY l.log_id DESC
    LIMIT 150
")->fetchAll();

// 10. Users Directory
$users_directory = $database_connection->query("
    SELECT user_id, mobile_number, display_name, check_pass_balance, earned_reward_points,
           total_approved_clips, dispute_count_last_30_days, is_scout_on_duty,
           is_account_suspended, is_admin, created_at
    FROM user_accounts
    ORDER BY is_admin DESC, user_id DESC
    LIMIT 200
")->fetchAll();

// 11. Points of Interest & AI Restricted Zones
$points_of_interest_directory = $database_connection->query("
    SELECT point_of_interest_id, location_name, district_label, latitude, longitude,
           allowed_radius_meters, guard_cancellation_count, is_active
    FROM approved_points_of_interest
    ORDER BY is_active DESC, guard_cancellation_count DESC, location_name ASC
    LIMIT 150
")->fetchAll();

$ai_restricted_zones = $database_connection->query("
    SELECT coordinate_cell_key, zone_kind, zone_label, district_label, reason_text,
           latitude, longitude, verified_by, cached_at
    FROM ai_restricted_area_cache
    ORDER BY cached_at DESC
    LIMIT 100
")->fetchAll();

// 12. Coverage Gap Analytics, Transaction Reconciliation, Appeals & Live Operations Overview
ensure_extended_platform_tables_and_columns($database_connection);

$coverage_gap_analytics = $database_connection->query("
    SELECT p.point_of_interest_id, p.location_name, p.district_label, p.latitude, p.longitude,
           COUNT(r.recon_request_id) AS total_requests_30d,
           SUM(CASE WHEN r.request_status = 'expired' THEN 1 ELSE 0 END) AS expired_requests_30d,
           SUM(CASE WHEN r.request_status IN ('submitted', 'approved') THEN 1 ELSE 0 END) AS fulfilled_requests_30d,
           MAX(r.submitted_at) AS last_fulfilled_at
    FROM approved_points_of_interest p
    LEFT JOIN recon_requests r
      ON r.point_of_interest_id = p.point_of_interest_id
     AND r.created_at >= datetime('now', '+8 hours', '-30 days')
    WHERE p.is_active = 1
    GROUP BY p.point_of_interest_id
    HAVING total_requests_30d > 0
    ORDER BY expired_requests_30d DESC, fulfilled_requests_30d ASC, total_requests_30d DESC
    LIMIT 20
")->fetchAll();

$reconciliation_rows = $database_connection->query("
    SELECT u.user_id, u.display_name, u.check_pass_balance, u.earned_reward_points,
           COALESCE(SUM(CASE WHEN l.bucket_type = 'check_pass' THEN l.amount_delta ELSE 0 END), 0) AS ledger_pass_sum,
           COALESCE(SUM(CASE WHEN l.bucket_type = 'scout_reward_points' THEN l.amount_delta ELSE 0 END), 0) AS ledger_points_sum
    FROM user_accounts u
    LEFT JOIN account_activity_ledger l ON l.user_id = u.user_id
    WHERE u.is_account_suspended = 0
    GROUP BY u.user_id
")->fetchAll();
$reconciliation_mismatches = [];
foreach ($reconciliation_rows as $recon_row) {
    $pass_diff = (int)$recon_row['check_pass_balance'] - (int)$recon_row['ledger_pass_sum'];
    $points_diff = (int)$recon_row['earned_reward_points'] - (int)$recon_row['ledger_points_sum'];
    if ($pass_diff !== 0 || $points_diff !== 0) {
        $reconciliation_mismatches[] = [
            'user_id' => (int)$recon_row['user_id'],
            'display_name' => (string)$recon_row['display_name'],
            'pass_balance_delta' => $pass_diff,
            'points_balance_delta' => $points_diff,
        ];
    }
}

$pending_restricted_area_appeals = $database_connection->query("
    SELECT a.appeal_id, a.latitude, a.longitude, a.location_label, a.current_classification,
           a.requester_explanation, a.appeal_status, a.created_at, u.display_name AS submitted_by_name
    FROM restricted_area_appeals a
    JOIN user_accounts u ON u.user_id = a.submitted_by_user_id
    WHERE a.appeal_status = 'pending'
    ORDER BY a.created_at ASC
    LIMIT 40
")->fetchAll();

$flagged_community_updates = $database_connection->query("
    SELECT c.update_id, c.location_name, c.district_label, c.update_category, c.summary_note,
           c.report_count, c.moderation_status, c.created_at, u.display_name AS author_name
    FROM community_street_updates c
    JOIN user_accounts u ON u.user_id = c.author_user_id
    WHERE c.moderation_status IN ('active', 'flagged') AND c.report_count > 0
    ORDER BY c.report_count DESC, c.created_at DESC
    LIMIT 30
")->fetchAll();

$active_ops_requests = $database_connection->query("
    SELECT r.recon_request_id, r.request_status, r.recon_tag, r.created_at, r.request_expires_at,
           p.location_name, p.district_label, p.latitude, p.longitude
    FROM recon_requests r
    JOIN approved_points_of_interest p ON p.point_of_interest_id = r.point_of_interest_id
    WHERE r.request_status IN ('open', 'claimed', 'processing_video', 'disputed')
    ORDER BY r.recon_request_id DESC
    LIMIT 60
")->fetchAll();

$online_scouts_for_ops = $database_connection->prepare("
    SELECT user_id, last_known_latitude, last_known_longitude
    FROM user_accounts
    WHERE is_scout_on_duty = 1 AND is_account_suspended = 0
      AND last_known_latitude IS NOT NULL AND last_known_longitude IS NOT NULL
      AND last_location_updated_at >= :cutoff
");
$online_scouts_for_ops->execute([':cutoff' => date('Y-m-d H:i:s', time() - 900)]);
$coarse_ops_scout_zones = build_k_anonymous_scout_heat_zones($online_scouts_for_ops->fetchAll(), 1);

$safety_status = [
    'is_typhoon_pause_enabled' => get_safety_setting_value($database_connection, 'is_typhoon_pause_enabled', '0') === '1',
    'curfew_start_hour' => (int)get_safety_setting_value($database_connection, 'curfew_start_hour', '22'),
    'curfew_end_hour' => (int)get_safety_setting_value($database_connection, 'curfew_end_hour', '5'),
    'is_curfew_active' => is_currently_inside_curfew($database_connection),
    'max_passes_per_account' => (int)get_safety_setting_value($database_connection, 'max_passes_per_account', '20'),
];

send_json_response([
    'generated_at' => $current_manila_time,
    'overview_metrics' => [
        'total_users' => (int)($user_summary['total_users'] ?? 0),
        'active_scouts_on_duty' => (int)($user_summary['active_scouts_on_duty'] ?? 0),
        'suspended_users' => (int)($user_summary['suspended_users'] ?? 0),
        'admin_users' => (int)($user_summary['admin_users'] ?? 0),
        'total_requests' => (int)($request_summary['total_requests'] ?? 0),
        'open_requests' => (int)($request_summary['open_requests'] ?? 0),
        'in_progress_requests' => (int)($request_summary['in_progress_requests'] ?? 0),
        'submitted_requests' => (int)($request_summary['submitted_requests'] ?? 0),
        'approved_requests' => $approved_count,
        'disputed_requests' => (int)($request_summary['disputed_requests'] ?? 0),
        'unsafe_cancelled_requests' => (int)($request_summary['unsafe_cancelled_requests'] ?? 0),
        'expired_requests' => (int)($request_summary['expired_requests'] ?? 0),
        'approval_rate_percent' => $approval_rate_percent,
        'approved_topup_php_revenue' => (int)($topup_summary['approved_php_revenue'] ?? 0),
        'pending_topup_count' => (int)($topup_summary['pending_topup_count'] ?? 0),
        'pending_spot_suggestion_count' => $pending_spot_suggestion_count,
        'pending_load_redemption_count' => $pending_load_redemption_count,
        'pending_beta_access_request_count' => $pending_beta_access_request_count,
        'total_passes_in_circulation' => (int)($user_summary['total_passes_in_circulation'] ?? 0),
        'total_reward_points_in_circulation' => (int)($user_summary['total_reward_points_in_circulation'] ?? 0),
        'available_voucher_count' => (int)($voucher_summary['available_voucher_count'] ?? 0),
        'claimed_voucher_count' => (int)($voucher_summary['claimed_voucher_count'] ?? 0),
        'active_poi_count' => (int)($poi_summary['active_poi_count'] ?? 0),
        'guard_flagged_poi_count' => (int)($poi_summary['guard_flagged_poi_count'] ?? 0),
        'ai_restricted_zone_count' => (int)($ai_zone_summary['restricted_count'] ?? 0),
        'ai_private_zone_count' => (int)($ai_zone_summary['private_count'] ?? 0),
        'ai_public_zone_count' => (int)($ai_zone_summary['public_count'] ?? 0),
        'error_logs_24h' => (int)($log_summary['error_logs_24h'] ?? 0),
        'warning_logs_24h' => (int)($log_summary['warning_logs_24h'] ?? 0),
        'total_logs_count' => (int)($log_summary['total_logs_count'] ?? 0),
        'sqlite_file_size_kb' => $sqlite_file_size_kb,
    ],
    'daily_request_series' => $daily_request_series,
    'request_tag_breakdown' => $request_tag_breakdown,
    'reports_and_queues' => [
        'disputed_clips' => $disputed_clips,
        'unsafe_cancelled_reports' => $unsafe_cancelled_reports,
        'pending_pass_topups' => $pending_pass_topups,
        'pending_spot_suggestions' => $pending_spot_suggestions,
        'pending_load_redemptions' => $pending_load_redemptions,
        'pending_restricted_area_appeals' => $pending_restricted_area_appeals,
        'flagged_community_updates' => $flagged_community_updates,
        'beta_access_requests' => $beta_access_requests_list,
    ],
    'beta_apk_config' => [
        'is_invite_only_beta_enabled' => $beta_apk_config['is_invite_only_beta_enabled'],
        'beta_contact_email' => $beta_apk_config['beta_contact_email'],
        'apk_download_url' => $beta_apk_config['apk_download_url'],
        'apk_version_label' => $beta_apk_config['apk_version_label'],
        'apk_sha256_checksum' => $beta_apk_config['apk_sha256_checksum'],
        'local_apk_exists' => $beta_apk_config['local_apk_exists'],
        'local_apk_size_mb' => $beta_apk_config['local_apk_size_mb'],
        'apk_available' => $beta_apk_config['apk_available'],
    ],
    'coverage_gap_analytics' => $coverage_gap_analytics,
    'transaction_reconciliation' => [
        'checked_accounts' => count($reconciliation_rows),
        'mismatched_account_count' => count($reconciliation_mismatches),
        'mismatches' => array_slice($reconciliation_mismatches, 0, 25),
    ],
    'live_operations_overview' => [
        'active_requests' => $active_ops_requests,
        'coarse_active_scout_zones' => $coarse_ops_scout_zones,
    ],
    'legal_compliance_overview' => build_admin_legal_compliance_overview($database_connection),
    'recent_system_logs' => $recent_system_logs,
    'users_directory' => $users_directory,
    'points_of_interest_directory' => $points_of_interest_directory,
    'ai_restricted_zones' => $ai_restricted_zones,
    'safety_status' => $safety_status,
]);
