<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

run_lightweight_expiry_maintenance($database_connection, $blurred_videos_directory);

$safety_status = [
    'is_typhoon_pause_enabled' => get_safety_setting_value($database_connection, 'is_typhoon_pause_enabled', '0') === '1',
    'is_curfew_active' => is_currently_inside_curfew($database_connection),
    'curfew_start_hour' => (int)get_safety_setting_value($database_connection, 'curfew_start_hour', '22'),
    'curfew_end_hour' => (int)get_safety_setting_value($database_connection, 'curfew_end_hour', '5'),
    'server_manila_time' => date('Y-m-d H:i:s'),
];

$voucher_catalog_query = $database_connection->query("
    SELECT reward_label, point_cost, COUNT(*) AS available_code_count
    FROM reward_voucher_inventory
    WHERE claimed_by_scout_id IS NULL
    GROUP BY reward_label, point_cost
    ORDER BY point_cost ASC, reward_label ASC
");
$available_egc_catalog = $voucher_catalog_query->fetchAll();

$csrf_token = get_or_create_session_csrf_token();
$session_user_id = $_SESSION['authenticated_user_id'] ?? null;
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

if ($session_user_id === null) {
    send_json_response([
        'authenticated' => false,
        'csrf_token' => $csrf_token,
        'safety_status' => $safety_status,
        'available_egc_catalog' => $available_egc_catalog,
    ]);
}

$current_user = require_authenticated_user($database_connection);
$current_user_id = (int)$current_user['user_id'];

$requester_history_query = $database_connection->prepare("
    SELECT r.recon_request_id, r.point_of_interest_id, p.location_name, p.district_label,
           r.recon_tag, r.requester_note, r.scout_quick_verdict, r.request_status, r.ai_match_status, r.ai_match_score,
           r.ai_match_summary, r.created_at, r.request_expires_at, r.submitted_at,
           r.video_expires_at,
           CASE WHEN r.blurred_video_filename IS NOT NULL AND r.video_expires_at > :current_time THEN 1 ELSE 0 END AS has_playable_video
    FROM recon_requests r
    JOIN approved_points_of_interest p ON p.point_of_interest_id = r.point_of_interest_id
    WHERE r.requester_user_id = :user_id
    ORDER BY r.recon_request_id DESC
    LIMIT 20
");
$requester_history_query->execute([
    ':current_time' => date('Y-m-d H:i:s'),
    ':user_id' => $current_user_id,
]);
$requester_requests = $requester_history_query->fetchAll();

$scout_active_and_recent_query = $database_connection->prepare("
    SELECT r.recon_request_id, r.point_of_interest_id, p.location_name, p.exterior_vantage_note,
           p.latitude, p.longitude, p.allowed_radius_meters,
           r.recon_tag, r.requester_note, r.scout_quick_verdict, r.request_status, r.ai_match_status, r.ai_match_score,
           r.scout_reward_points, r.claim_expires_at, r.submitted_at
    FROM recon_requests r
    JOIN approved_points_of_interest p ON p.point_of_interest_id = r.point_of_interest_id
    WHERE r.claimed_by_scout_id = :user_id
    ORDER BY r.recon_request_id DESC
    LIMIT 15
");
$scout_active_and_recent_query->execute([':user_id' => $current_user_id]);
$scout_assignments = $scout_active_and_recent_query->fetchAll();

$redemptions_query = $database_connection->prepare("
    SELECT rr.redemption_id, rr.redemption_type, rr.reward_label, rr.point_cost,
           rr.recipient_mobile_number, rr.fulfillment_status, rr.external_fulfillment_reference,
           rr.created_at, rr.fulfilled_at, vi.voucher_code
    FROM reward_redemption_requests rr
    LEFT JOIN reward_voucher_inventory vi ON vi.voucher_inventory_id = rr.voucher_inventory_id
    WHERE rr.scout_user_id = :user_id
    ORDER BY rr.redemption_id DESC
    LIMIT 20
");
$redemptions_query->execute([':user_id' => $current_user_id]);
$reward_redemptions = $redemptions_query->fetchAll();

$ledger_history_query = $database_connection->prepare("
    SELECT ledger_entry_id, bucket_type, entry_type, amount_delta,
           related_recon_request_id, external_payment_reference, created_at
    FROM account_activity_ledger
    WHERE user_id = :user_id
    ORDER BY ledger_entry_id DESC
    LIMIT 30
");
$ledger_history_query->execute([':user_id' => $current_user_id]);
$account_ledger_entries = $ledger_history_query->fetchAll();

$topup_history_query = $database_connection->prepare("
    SELECT topup_id, bundle_label, pass_count, amount_php, gcash_reference_number, topup_status, created_at, reviewed_at
    FROM manual_pass_bundle_topups
    WHERE user_id = :user_id
    ORDER BY topup_id DESC
    LIMIT 15
");
$topup_history_query->execute([':user_id' => $current_user_id]);
$pass_topup_requests = $topup_history_query->fetchAll();

$admin_queues = null;
if ((int)$current_user['is_admin'] === 1) {
    $disputed_clips_query = $database_connection->query("
        SELECT r.recon_request_id, p.location_name, r.recon_tag, r.dispute_reason,
               r.ai_match_status, r.ai_match_score, r.submitted_at,
               req.display_name AS requester_name, sc.display_name AS scout_name
        FROM recon_requests r
        JOIN approved_points_of_interest p ON p.point_of_interest_id = r.point_of_interest_id
        JOIN user_accounts req ON req.user_id = r.requester_user_id
        LEFT JOIN user_accounts sc ON sc.user_id = r.claimed_by_scout_id
        WHERE r.request_status = 'disputed'
        ORDER BY r.recon_request_id ASC
    ");
    $pending_load_query = $database_connection->query("
        SELECT rr.redemption_id, u.display_name AS scout_name, rr.reward_label,
               rr.point_cost, rr.recipient_mobile_number, rr.created_at
        FROM reward_redemption_requests rr
        JOIN user_accounts u ON u.user_id = rr.scout_user_id
        WHERE rr.fulfillment_status = 'pending'
        ORDER BY rr.redemption_id ASC
    ");
    $pending_topups_query = $database_connection->query("
        SELECT t.topup_id, u.display_name AS requester_name, u.mobile_number,
               t.bundle_label, t.pass_count, t.amount_php, t.gcash_reference_number, t.created_at
        FROM manual_pass_bundle_topups t
        JOIN user_accounts u ON u.user_id = t.user_id
        WHERE t.topup_status = 'pending'
        ORDER BY t.topup_id ASC
    ");
    $pending_suggestions_query = $database_connection->query("
        SELECT s.suggestion_id, u.display_name AS submitted_by_name,
               s.location_name, s.district_label, s.exterior_vantage_note,
               s.latitude, s.longitude, s.created_at
        FROM community_spot_suggestions s
        JOIN user_accounts u ON u.user_id = s.submitted_by_user_id
        WHERE s.suggestion_status = 'pending'
        ORDER BY s.suggestion_id ASC
    ");
    $admin_queues = [
        'disputed_clips' => $disputed_clips_query->fetchAll(),
        'pending_load_redemptions' => $pending_load_query->fetchAll(),
        'pending_pass_topups' => $pending_topups_query->fetchAll(),
        'pending_spot_suggestions' => $pending_suggestions_query->fetchAll(),
    ];
}

send_json_response([
    'authenticated' => true,
    'csrf_token' => $csrf_token,
    'user' => [
        'user_id' => $current_user_id,
        'mobile_number' => $current_user['mobile_number'],
        'display_name' => $current_user['display_name'],
        'check_pass_balance' => (int)$current_user['check_pass_balance'],
        'earned_reward_points' => (int)$current_user['earned_reward_points'],
        'scout_approved_streak_count' => (int)$current_user['scout_approved_streak_count'],
        'total_approved_clips' => (int)$current_user['total_approved_clips'],
        'is_scout_on_duty' => (int)$current_user['is_scout_on_duty'] === 1,
        'share_coarse_heat_presence' => (int)($current_user['share_coarse_heat_presence'] ?? 1) === 1,
        'is_admin' => (int)$current_user['is_admin'] === 1,
        'created_at' => $current_user['created_at'],
    ],
    'safety_status' => $safety_status,
    'available_egc_catalog' => $available_egc_catalog,
    'requester_requests' => $requester_requests,
    'scout_assignments' => $scout_assignments,
    'reward_redemptions' => $reward_redemptions,
    'pass_topup_requests' => $pass_topup_requests,
    'account_ledger_entries' => $account_ledger_entries,
    'admin_queues' => $admin_queues,
]);
