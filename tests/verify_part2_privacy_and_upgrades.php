<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/shared/connect_database_and_load_current_user.php';
require_once dirname(__DIR__) . '/public/api/convert_scout_points_to_check_passes.php';
require_once dirname(__DIR__) . '/public/api/get_shared_sighting_preview.php';

function assert_upgrade_check(bool $condition, string $label): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}

// 1. Privacy-safe Active Scout Heat Zones (strict RA 10173 k >= 3 k-anonymity in ~1 km grid cells)
$two_scouts_only = [
    ['user_id' => 1, 'last_known_latitude' => 14.5547, 'last_known_longitude' => 121.0244],
    ['user_id' => 2, 'last_known_latitude' => 14.5561, 'last_known_longitude' => 121.0279],
    // Duplicate ping from user 2 must NOT inflate distinct count to 3!
    ['user_id' => 2, 'last_known_latitude' => 14.5562, 'last_known_longitude' => 121.0280],
];
assert_upgrade_check(
    count(build_k_anonymous_scout_heat_zones($two_scouts_only, 3)) === 0,
    'Heat zones strictly suppress cells with < 3 distinct Scouts (duplicate pings ignored)'
);

$three_distinct_scouts = [
    ['user_id' => 1, 'last_known_latitude' => 14.5512, 'last_known_longitude' => 121.0211],
    ['user_id' => 2, 'last_known_latitude' => 14.5547, 'last_known_longitude' => 121.0244],
    ['user_id' => 3, 'last_known_latitude' => 14.5588, 'last_known_longitude' => 121.0291],
    // Solo Scout in a separate neighborhood must still be suppressed
    ['user_id' => 4, 'last_known_latitude' => 14.6510, 'last_known_longitude' => 121.0490],
];
$emitted_cells = build_k_anonymous_scout_heat_zones($three_distinct_scouts, 3);
assert_upgrade_check(
    count($emitted_cells) === 1 &&
        $emitted_cells[0]['center_latitude'] === 14.555 &&
        $emitted_cells[0]['center_longitude'] === 121.025 &&
        $emitted_cells[0]['radius_meters'] === 650 &&
        $emitted_cells[0]['activity_level'] === 'active' &&
        !isset($emitted_cells[0]['user_id']),
    'Heat zones emit coarse ~1 km cell center only when >= 3 distinct Scouts are present (solo Scout suppressed)'
);

// 2. Closed-loop Scout Points -> Check Passes self-conversion + daily cap in isolated in-memory SQLite DB
$memory_pdo = new PDO('sqlite::memory:');
$memory_pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$memory_pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$memory_pdo->exec("
    CREATE TABLE user_accounts (
        user_id INTEGER PRIMARY KEY AUTOINCREMENT,
        mobile_number TEXT NOT NULL UNIQUE,
        display_name TEXT NOT NULL,
        check_pass_balance INTEGER NOT NULL DEFAULT 0,
        earned_reward_points INTEGER NOT NULL DEFAULT 0,
        is_admin INTEGER NOT NULL DEFAULT 0
    );
    CREATE TABLE approved_points_of_interest (
        point_of_interest_id INTEGER PRIMARY KEY AUTOINCREMENT,
        location_name TEXT NOT NULL,
        district_label TEXT NOT NULL,
        latitude REAL NOT NULL,
        longitude REAL NOT NULL,
        is_active INTEGER NOT NULL DEFAULT 1
    );
    CREATE TABLE recon_requests (
        recon_request_id INTEGER PRIMARY KEY AUTOINCREMENT,
        requester_user_id INTEGER NOT NULL,
        claimed_by_scout_id INTEGER NULL,
        point_of_interest_id INTEGER NOT NULL,
        recon_tag TEXT NOT NULL,
        requester_note TEXT NULL,
        scout_quick_verdict TEXT NULL,
        request_status TEXT NOT NULL,
        blurred_video_filename TEXT NULL,
        submitted_at TEXT NULL,
        video_expires_at TEXT NULL
    );
    CREATE TABLE account_activity_ledger (
        ledger_entry_id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL,
        bucket_type TEXT NOT NULL CHECK (bucket_type IN ('check_pass', 'scout_reward_points')),
        entry_type TEXT NOT NULL CHECK (entry_type IN ('pass_purchase', 'beta_grant', 'request_hold', 'request_refund', 'scout_clip_reward', 'scout_streak_bonus', 'voucher_redemption', 'redemption_refund')),
        amount_delta INTEGER NOT NULL,
        related_recon_request_id INTEGER NULL,
        external_payment_reference TEXT NULL,
        created_at TEXT NOT NULL
    );
");
$memory_pdo->exec("INSERT INTO user_accounts (mobile_number, display_name, check_pass_balance, earned_reward_points) VALUES ('09170001111', 'Test Scout', 1, 130)");

$conv_ok = convert_scout_points_to_passes_atomic($memory_pdo, 1, 2, 20);
assert_upgrade_check(
    !empty($conv_ok['ok']) &&
        $conv_ok['payload']['passes_added'] === 2 &&
        $conv_ok['payload']['points_spent'] === 50 &&
        $conv_ok['payload']['check_pass_balance'] === 3 &&
        $conv_ok['payload']['earned_reward_points'] === 80,
    'Closed-loop conversion atomically deducts 50 pts and credits 2 Check Passes (25 pts/pass)'
);

$conv_second = convert_scout_points_to_passes_atomic($memory_pdo, 1, 2, 20);
assert_upgrade_check(
    !empty($conv_second['ok']) && $conv_second['payload']['check_pass_balance'] === 5 && $conv_second['payload']['earned_reward_points'] === 30,
    'Second conversion brings daily converted passes to 4/4'
);

$conv_over_daily_cap = convert_scout_points_to_passes_atomic($memory_pdo, 1, 1, 20);
assert_upgrade_check(
    empty($conv_over_daily_cap['ok']) && $conv_over_daily_cap['http_status'] === 429,
    'Exceeding daily self-conversion cap (4 passes/day) is rejected with 429'
);

$memory_pdo->exec("INSERT INTO user_accounts (mobile_number, display_name, check_pass_balance, earned_reward_points) VALUES ('09170002222', 'Low Pts', 0, 20)");
$conv_low_pts = convert_scout_points_to_passes_atomic($memory_pdo, 2, 1, 20);
assert_upgrade_check(
    empty($conv_low_pts['ok']) && $conv_low_pts['http_status'] === 402,
    'Insufficient Scout Points (<25) is rejected cleanly with 402'
);

// 3. Shareable 24-hour sighting link preview (strict RA 10173 metadata-only + 410 Gone after 24h)
$memory_pdo->exec("INSERT INTO approved_points_of_interest (location_name, district_label, latitude, longitude) VALUES ('Ayala Triangle Walkway', 'Makati', 14.5568, 121.0235)");
$now_str = date('Y-m-d H:i:s');
$future_24h = date('Y-m-d H:i:s', time() + 82000);
$past_25h = date('Y-m-d H:i:s', time() - 90000);
$past_1h = date('Y-m-d H:i:s', time() - 3600);

$memory_pdo->prepare("
    INSERT INTO recon_requests (requester_user_id, point_of_interest_id, recon_tag, requester_note, scout_quick_verdict, request_status, blurred_video_filename, submitted_at, video_expires_at)
    VALUES
      (1, 1, 'queue_length', 'Secret private note must never leak', 'Short (<10)', 'approved', 'clip_1.mp4', :now_str, :future_24h),
      (1, 1, 'street_flood_level', NULL, 'Dry', 'approved', 'clip_2.mp4', :past_25h, :past_1h)
")->execute([
    ':now_str' => $now_str,
    ':future_24h' => $future_24h,
    ':past_25h' => $past_25h,
    ':past_1h' => $past_1h,
]);

$guest_share = build_shared_sighting_preview_result($memory_pdo, 1, 0, false);
assert_upgrade_check(
    $guest_share['http_status'] === 200 &&
        $guest_share['payload']['location_name'] === 'Ayala Triangle Walkway' &&
        $guest_share['payload']['requires_sign_in_for_video'] === true &&
        $guest_share['payload']['can_watch_video'] === false &&
        $guest_share['payload']['is_verdict_locked'] === true &&
        $guest_share['payload']['scout_quick_verdict'] !== 'Short (<10)' &&
        $guest_share['payload']['can_unlock_for_pass'] === true &&
        !isset($guest_share['payload']['requester_note']) &&
        !isset($guest_share['payload']['blurred_video_filename']),
    'Guest 24h share preview returns anonymized locked metadata only (no free verdict, no requester note, no raw video access)'
);

$owner_share = build_shared_sighting_preview_result($memory_pdo, 1, 1, false);
assert_upgrade_check(
    $owner_share['http_status'] === 200 && $owner_share['payload']['can_watch_video'] === true,
    'Authenticated requester can watch their own blurred clip from the 24h link'
);

$expired_share = build_shared_sighting_preview_result($memory_pdo, 2, 0, false);
assert_upgrade_check(
    $expired_share['http_status'] === 410,
    'Expired (>24h) sighting link returns HTTP 410 Gone'
);

echo "ALL PART 2 PRIVACY AND UPGRADE CHECKS PASSED.\n";
