<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/shared/connect_database_and_load_current_user.php';
require_once dirname(__DIR__) . '/public/api/unlock_fresh_recon_clip.php';
require_once dirname(__DIR__) . '/public/api/stream_blurred_recon_video.php';
require_once dirname(__DIR__) . '/public/api/get_shared_sighting_preview.php';

function assert_clip_unlock_check(bool $condition, string $label): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}

$memory_pdo = new PDO('sqlite::memory:');
$memory_pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$memory_pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$memory_pdo->exec('PRAGMA foreign_keys = ON;');

$memory_pdo->exec("
    CREATE TABLE user_accounts (
        user_id INTEGER PRIMARY KEY AUTOINCREMENT,
        mobile_number TEXT NOT NULL UNIQUE,
        display_name TEXT NOT NULL,
        check_pass_balance INTEGER NOT NULL DEFAULT 0,
        earned_reward_points INTEGER NOT NULL DEFAULT 0,
        scout_approved_streak_count INTEGER NOT NULL DEFAULT 0,
        total_approved_clips INTEGER NOT NULL DEFAULT 0,
        device_fingerprint_hash TEXT NULL,
        is_account_suspended INTEGER NOT NULL DEFAULT 0,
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
        ai_match_summary TEXT NULL,
        scout_reward_points INTEGER NOT NULL DEFAULT 15,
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
    CREATE TABLE blocked_contributors (
        blocker_user_id INTEGER NOT NULL,
        blocked_user_id INTEGER NOT NULL,
        reason_note TEXT NULL,
        created_at TEXT NOT NULL,
        PRIMARY KEY (blocker_user_id, blocked_user_id)
    );
");

// Users:
// 1 = Person A (original requester)
// 2 = Scout A (filmed the clip, device_fp = 'scout_device_abc')
// 3 = Person B (paid buyer with 3 passes, different device)
// 4 = Person C (new buyer with 2 passes, different device)
// 5 = Colluding alt account (same device as Scout A)
// 6 = Broke buyer (0 passes)
$memory_pdo->exec("
    INSERT INTO user_accounts (mobile_number, display_name, check_pass_balance, earned_reward_points, scout_approved_streak_count, total_approved_clips, device_fingerprint_hash)
    VALUES
      ('09170000001', 'Person A Requester', 4, 0, 0, 0, 'device_person_a'),
      ('09170000002', 'Scout A Filmer', 1, 15, 1, 1, 'device_scout_a'),
      ('09170000003', 'Person B Buyer', 3, 0, 0, 0, 'device_person_b'),
      ('09170000004', 'Person C Late Buyer', 2, 0, 0, 0, 'device_person_c'),
      ('09170000005', 'Same Device Alt', 5, 0, 0, 0, 'device_scout_a'),
      ('09170000006', 'Zero Pass Buyer', 0, 0, 0, 0, 'device_person_zero');
");

$memory_pdo->exec("
    INSERT INTO approved_points_of_interest (location_name, district_label, latitude, longitude)
    VALUES ('Mahabang Parang Road', 'Binangonan', 14.4648, 121.1929);
");

$three_minutes_ago = date('Y-m-d H:i:s', time() - 180);
$sixteen_minutes_ago = date('Y-m-d H:i:s', time() - 960);
$future_24h = date('Y-m-d H:i:s', time() + 82000);

// Clip 1: Pending ('submitted') clip -> NOT unlockable until approved
// Clip 2: Fresh ('approved', 3m ago) -> unlockable for 1 pass
// Clip 3: Stale ('approved', 16m ago) -> unlock window expired for new buyers
$insert_clips_query = $memory_pdo->prepare("
    INSERT INTO recon_requests
        (requester_user_id, claimed_by_scout_id, point_of_interest_id, recon_tag, scout_quick_verdict, ai_match_summary, scout_reward_points, request_status, blurred_video_filename, submitted_at, video_expires_at)
    VALUES
        (1, 2, 1, 'store_open_status', 'Open', 'AI verified exterior', 15, 'submitted', 'clip_pending.mp4', :three_min_ago, :future_24h),
        (1, 2, 1, 'store_open_status', 'Open', 'AI verified exterior', 15, 'approved', 'clip_fresh.mp4', :three_min_ago, :future_24h),
        (1, 2, 1, 'store_open_status', 'Open', 'AI verified exterior', 15, 'approved', 'clip_stale.mp4', :sixteen_min_ago, :future_24h)
");
$insert_clips_query->execute([
    ':three_min_ago' => $three_minutes_ago,
    ':sixteen_min_ago' => $sixteen_minutes_ago,
    ':future_24h' => $future_24h,
]);

// 1. Pending clip cannot be unlocked by Person B or previewed via shared link
$pending_unlock = unlock_fresh_recon_clip_atomic($memory_pdo, 3, 1, false);
assert_clip_unlock_check(
    empty($pending_unlock['ok']) && $pending_unlock['http_status'] === 409,
    'Pending (unapproved) clip cannot be unlocked by Person B (409)'
);
$pending_share_for_person_b = build_shared_sighting_preview_result($memory_pdo, 1, 3, false);
assert_clip_unlock_check(
    $pending_share_for_person_b['http_status'] === 410,
    'Pending (unapproved) clip is not shareable to Person B until approved (410)'
);

// 2. Unpaid Person B cannot stream raw video, and shared link hides the quick verdict
$fresh_clip_row = $memory_pdo->query('SELECT * FROM recon_requests WHERE recon_request_id = 2')->fetch();
$unpaid_stream = evaluate_blurred_video_stream_access($memory_pdo, $fresh_clip_row, 3, false);
assert_clip_unlock_check(
    empty($unpaid_stream['allowed']) && $unpaid_stream['http_status'] === 403,
    'Unpaid Person B is blocked from streaming raw video (403)'
);
$guest_stream = evaluate_blurred_video_stream_access($memory_pdo, $fresh_clip_row, 0, false);
assert_clip_unlock_check(
    empty($guest_stream['allowed']) && $guest_stream['http_status'] === 401,
    'Unauthenticated viewer is blocked from streaming raw video (401)'
);
$locked_preview_for_b = build_shared_sighting_preview_result($memory_pdo, 2, 3, false);
assert_clip_unlock_check(
    $locked_preview_for_b['http_status'] === 200 &&
        $locked_preview_for_b['payload']['can_watch_video'] === false &&
        $locked_preview_for_b['payload']['can_unlock_for_pass'] === true &&
        $locked_preview_for_b['payload']['is_verdict_locked'] === true &&
        $locked_preview_for_b['payload']['scout_quick_verdict'] !== 'Open',
    'Shared preview hides quick verdict and offers 1-pass unlock to unpaid Person B'
);

// 3. Anti-abuse guards: Scout self-unlock, same-device alt, and zero-pass buyer
$scout_self_unlock = unlock_fresh_recon_clip_atomic($memory_pdo, 2, 2, false);
assert_clip_unlock_check(
    empty($scout_self_unlock['ok']) && $scout_self_unlock['http_status'] === 403,
    'Scout A cannot pay to unlock their own clip (403)'
);
$same_device_unlock = unlock_fresh_recon_clip_atomic($memory_pdo, 5, 2, false);
assert_clip_unlock_check(
    empty($same_device_unlock['ok']) && $same_device_unlock['http_status'] === 403,
    'Same-device alt account is blocked from unlocking Scout A clip (403)'
);
$broke_buyer_unlock = unlock_fresh_recon_clip_atomic($memory_pdo, 6, 2, false);
assert_clip_unlock_check(
    empty($broke_buyer_unlock['ok']) && $broke_buyer_unlock['http_status'] === 402,
    'Buyer with 0 Check Passes is rejected with 402'
);

// 4. Original requester (Person A) is never charged twice
$owner_unlock = unlock_fresh_recon_clip_atomic($memory_pdo, 1, 2, false);
assert_clip_unlock_check(
    !empty($owner_unlock['ok']) &&
        $owner_unlock['http_status'] === 200 &&
        $owner_unlock['payload']['status'] === 'already_accessible' &&
        $owner_unlock['payload']['charged_passes'] === 0,
    'Original requester Person A is never charged again (0 passes)'
);

// 5. Person B unlocks approved fresh clip -> pays 1 pass, Scout A gets +15 pts (no streak bump!)
$person_b_unlock = unlock_fresh_recon_clip_atomic($memory_pdo, 3, 2, false);
$person_b_after = $memory_pdo->query('SELECT check_pass_balance FROM user_accounts WHERE user_id = 3')->fetch();
$scout_a_after = $memory_pdo->query('SELECT earned_reward_points, scout_approved_streak_count, total_approved_clips FROM user_accounts WHERE user_id = 2')->fetch();
$ledger_rows = $memory_pdo->query('SELECT user_id, bucket_type, entry_type, amount_delta, external_payment_reference FROM account_activity_ledger ORDER BY ledger_entry_id ASC')->fetchAll();

assert_clip_unlock_check(
    !empty($person_b_unlock['ok']) &&
        $person_b_unlock['http_status'] === 201 &&
        $person_b_unlock['payload']['status'] === 'unlocked' &&
        $person_b_unlock['payload']['charged_passes'] === 1 &&
        $person_b_unlock['payload']['scout_reward_points_awarded'] === 15 &&
        $person_b_unlock['payload']['scout_quick_verdict'] === 'Open' &&
        (int)$person_b_after['check_pass_balance'] === 2 &&
        (int)$scout_a_after['earned_reward_points'] === 30 &&
        (int)$scout_a_after['scout_approved_streak_count'] === 1 &&
        (int)$scout_a_after['total_approved_clips'] === 1 &&
        count($ledger_rows) === 2 &&
        $ledger_rows[0]['external_payment_reference'] === 'clip_unlock_purchase' &&
        (int)$ledger_rows[0]['amount_delta'] === -1 &&
        $ledger_rows[1]['external_payment_reference'] === 'clip_unlock_royalty' &&
        (int)$ledger_rows[1]['amount_delta'] === 15,
    'Person B pays 1 pass, Scout A earns +15 base pts (no streak bump), and both ledger entries are logged'
);

// 6. Person B can now stream video & sees unlocked verdict in shared preview
$paid_stream = evaluate_blurred_video_stream_access($memory_pdo, $fresh_clip_row, 3, false);
assert_clip_unlock_check(
    !empty($paid_stream['allowed']) && $paid_stream['http_status'] === 200,
    'Person B can stream blurred video after unlocking (200)'
);
$unlocked_preview_for_b = build_shared_sighting_preview_result($memory_pdo, 2, 3, false);
assert_clip_unlock_check(
    $unlocked_preview_for_b['http_status'] === 200 &&
        $unlocked_preview_for_b['payload']['can_watch_video'] === true &&
        $unlocked_preview_for_b['payload']['already_unlocked'] === true &&
        $unlocked_preview_for_b['payload']['is_verdict_locked'] === false &&
        $unlocked_preview_for_b['payload']['scout_quick_verdict'] === 'Open',
    'Shared preview reveals verdict and watch access to Person B after unlock'
);

// 7. Duplicate unlock attempt by Person B is idempotent (0 charge, 0 extra scout pts)
$duplicate_unlock = unlock_fresh_recon_clip_atomic($memory_pdo, 3, 2, false);
$person_b_dup_check = $memory_pdo->query('SELECT check_pass_balance FROM user_accounts WHERE user_id = 3')->fetch();
$scout_a_dup_check = $memory_pdo->query('SELECT earned_reward_points FROM user_accounts WHERE user_id = 2')->fetch();
assert_clip_unlock_check(
    !empty($duplicate_unlock['ok']) &&
        $duplicate_unlock['http_status'] === 200 &&
        $duplicate_unlock['payload']['status'] === 'already_unlocked' &&
        $duplicate_unlock['payload']['charged_passes'] === 0 &&
        (int)$person_b_dup_check['check_pass_balance'] === 2 &&
        (int)$scout_a_dup_check['earned_reward_points'] === 30,
    'Duplicate unlock by Person B does not double-charge or double-credit Scout A'
);

// 8. 15-minute cutoff blocks new buyers (Person C) while letting Person B keep replaying until 24h expiry
$stale_unlock_for_c = unlock_fresh_recon_clip_atomic($memory_pdo, 4, 3, false);
assert_clip_unlock_check(
    empty($stale_unlock_for_c['ok']) && $stale_unlock_for_c['http_status'] === 410,
    'Clip older than 15 minutes cannot be unlocked by a new buyer (410)'
);
$stale_share_for_c = build_shared_sighting_preview_result($memory_pdo, 3, 4, false);
assert_clip_unlock_check(
    $stale_share_for_c['http_status'] === 200 &&
        $stale_share_for_c['payload']['can_unlock_for_pass'] === false &&
        $stale_share_for_c['payload']['unlock_window_expired'] === true,
    'Shared preview for clip >15m reports unlock window closed for new buyers'
);

// Simulate Clip 2 aging past 15 minutes (to 20m ago) -> Person B who already unlocked can still replay it!
$twenty_minutes_ago = date('Y-m-d H:i:s', time() - 1200);
$memory_pdo->prepare('UPDATE recon_requests SET submitted_at = :aged_time WHERE recon_request_id = 2')
    ->execute([':aged_time' => $twenty_minutes_ago]);
$aged_clip_2_row = $memory_pdo->query('SELECT * FROM recon_requests WHERE recon_request_id = 2')->fetch();
$person_b_replay_after_15m = evaluate_blurred_video_stream_access($memory_pdo, $aged_clip_2_row, 3, false);
$person_b_reopen_after_15m = unlock_fresh_recon_clip_atomic($memory_pdo, 3, 2, false);
$person_c_blocked_after_15m = unlock_fresh_recon_clip_atomic($memory_pdo, 4, 2, false);
assert_clip_unlock_check(
    !empty($person_b_replay_after_15m['allowed']) &&
        !empty($person_b_reopen_after_15m['ok']) &&
        $person_b_reopen_after_15m['payload']['status'] === 'already_unlocked' &&
        empty($person_c_blocked_after_15m['ok']) &&
        $person_c_blocked_after_15m['http_status'] === 410,
    'Person B can still replay an unlocked clip after 15m (until 24h), while new buyer Person C is blocked (410)'
);

// 9. Disputing a clip immediately revokes Person B streaming access
$memory_pdo->exec("UPDATE recon_requests SET request_status = 'disputed' WHERE recon_request_id = 2");
$disputed_clip_2_row = $memory_pdo->query('SELECT * FROM recon_requests WHERE recon_request_id = 2')->fetch();
$revoked_stream_for_b = evaluate_blurred_video_stream_access($memory_pdo, $disputed_clip_2_row, 3, false);
assert_clip_unlock_check(
    empty($revoked_stream_for_b['allowed']) && $revoked_stream_for_b['http_status'] === 403,
    'Disputing a clip immediately revokes streaming playback for Person B (403)'
);

echo "ALL PAID CLIP UNLOCK AND SCOUT ROYALTY CHECKS PASSED.\n";
