<?php
declare(strict_types=1);

// Automated regression suite for PaCheck PH P0 security, fail-closed safety, and SQLite integrity fixes.
// Cleans up all temporary test rows and restores any modified settings afterward.

require_once dirname(__DIR__) . '/shared/connect_database_and_load_current_user.php';

$server_base_url = rtrim($argv[1] ?? 'http://127.0.0.1:8080', '/');

function assert_p0(bool $condition, string $label): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}

function send_p0_request(
    string $url,
    string $method,
    string $cookie_path,
    ?array $payload = null,
    ?string $override_csrf_token = null,
    string $content_type = 'application/json'
): array {
    static $csrf_tokens_by_cookie = [];
    $curl = curl_init($url);
    curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($curl, CURLOPT_CUSTOMREQUEST, $method);
    if ($cookie_path !== '') {
        curl_setopt($curl, CURLOPT_COOKIEJAR, $cookie_path);
        curl_setopt($curl, CURLOPT_COOKIEFILE, $cookie_path);
    }
    curl_setopt($curl, CURLOPT_TIMEOUT, 20);

    $headers = [];
    if ($method === 'POST') {
        $csrf_to_send = $override_csrf_token !== null
            ? $override_csrf_token
            : ($cookie_path !== '' ? (string)($csrf_tokens_by_cookie[$cookie_path] ?? '') : '');
        if ($csrf_to_send !== '') {
            $headers[] = 'X-PCPH-CSRF-Token: ' . $csrf_to_send;
        }
    }
    if ($payload !== null) {
        $headers[] = 'Content-Type: ' . $content_type;
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE));
    }
    if (!empty($headers)) {
        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
    }

    $body = (string)curl_exec($curl);
    $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);

    $decoded = json_decode($body, true);
    if ($cookie_path !== '' && is_array($decoded) && !empty($decoded['csrf_token']) && is_string($decoded['csrf_token'])) {
        $csrf_tokens_by_cookie[$cookie_path] = $decoded['csrf_token'];
    }

    return [
        'status' => $status,
        'json' => $decoded,
        'raw' => $body,
    ];
}

$admin_cookie = tempnam(sys_get_temp_dir(), 'pcph_p0_adm_');
$req_cookie = tempnam(sys_get_temp_dir(), 'pcph_p0_req_');
$scout_cookie = tempnam(sys_get_temp_dir(), 'pcph_p0_sct_');
$guest_cookie = tempnam(sys_get_temp_dir(), 'pcph_p0_gst_');

$temp_req_mobile = '0917' . random_int(3000000, 3999999);
$temp_scout_mobile = '0917' . random_int(4000000, 4999999);
$temp_rate_mobile = '0917' . random_int(4100000, 4899999);
$created_user_ids = [];
$created_poi_id = 0;
$created_request_id = 0;
$created_topup_ids = [];

$previous_curfew_start = get_safety_setting_value($database_connection, 'curfew_start_hour', '22');
$previous_curfew_end = get_safety_setting_value($database_connection, 'curfew_end_hour', '5');
$previous_typhoon = get_safety_setting_value($database_connection, 'is_typhoon_pause_enabled', '0');

$original_admin_hash = (string)$database_connection
    ->query("SELECT password_hash FROM user_accounts WHERE mobile_number = 'admin'")
    ->fetchColumn();

try {
    // 1. Re-running DB init must NOT overwrite a changed admin password.
    $custom_temp_hash = password_hash('CustomSecureAdminPass99!', PASSWORD_DEFAULT);
    $database_connection->prepare("UPDATE user_accounts SET password_hash = :hash WHERE mobile_number = 'admin'")
        ->execute([':hash' => $custom_temp_hash]);

    exec('php ' . escapeshellarg(dirname(__DIR__) . '/database/initialize_micro_recon_sqlite_database.php'), $init_out, $init_code);
    $hash_after_reinit = (string)$database_connection
        ->query("SELECT password_hash FROM user_accounts WHERE mobile_number = 'admin'")
        ->fetchColumn();
    assert_p0(
        $init_code === 0 && hash_equals($custom_temp_hash, $hash_after_reinit),
        'Re-running initialize_micro_recon_sqlite_database.php preserves existing admin password'
    );

    // Restore admin password hash so normal login checks proceed.
    $database_connection->prepare("UPDATE user_accounts SET password_hash = :hash WHERE mobile_number = 'admin'")
        ->execute([':hash' => $original_admin_hash]);

    // 2. Unauthenticated pin check rejected (401); guest POI list hides POIs & restricted zones.
    $guest_pin = send_p0_request($server_base_url . '/api/resolve_and_validate_custom_pin.php', 'POST', $guest_cookie, [
        'latitude' => 14.5815,
        'longitude' => 121.0537,
    ]);
    assert_p0($guest_pin['status'] === 401, 'Unauthenticated custom pin validation returns 401');

    $guest_pois = send_p0_request($server_base_url . '/api/list_active_points_of_interest.php', 'GET', $guest_cookie);
    assert_p0(
        $guest_pois['status'] === 200
            && empty($guest_pois['json']['points_of_interest'])
            && empty($guest_pois['json']['restricted_zones']),
        'Unauthenticated POI endpoint hides open requests, POIs, and restricted zones'
    );

    // 3. Sign in Admin and register temporary Requester & Scout.
    $admin_login = send_p0_request($server_base_url . '/api/register_or_login_user_account.php', 'POST', $admin_cookie, [
        'action' => 'login',
        'mobile_number' => 'admin',
        'password' => 'Admin123',
    ]);
    assert_p0(
        $admin_login['status'] === 200 && !empty($admin_login['json']['csrf_token']),
        'Admin sign-in returns session CSRF token'
    );

    // 4. CSRF token & Content-Type enforcement on authenticated POST.
    $missing_csrf = send_p0_request(
        $server_base_url . '/api/admin_manage_safety_and_fulfillment.php',
        'POST',
        $admin_cookie,
        ['action' => 'set_typhoon_pause', 'is_typhoon_pause_enabled' => false],
        ''
    );
    assert_p0($missing_csrf['status'] === 403, 'Missing X-PCPH-CSRF-Token on authenticated POST returns 403');

    $wrong_content_type = send_p0_request(
        $server_base_url . '/api/admin_manage_safety_and_fulfillment.php',
        'POST',
        $admin_cookie,
        ['action' => 'set_typhoon_pause', 'is_typhoon_pause_enabled' => false],
        null,
        'text/plain'
    );
    assert_p0($wrong_content_type['status'] === 415, 'Non-JSON Content-Type on JSON POST returns 415');

    // 5. Failed-login rate limiter triggers 429 on 7th attempt.
    for ($attempt = 1; $attempt <= 6; $attempt++) {
        $fail_login = send_p0_request($server_base_url . '/api/register_or_login_user_account.php', 'POST', $guest_cookie, [
            'action' => 'login',
            'mobile_number' => $temp_rate_mobile,
            'password' => 'WrongPass123',
        ]);
        assert_p0($fail_login['status'] === 401, "Failed login #{$attempt} returns 401");
    }
    $rate_limited_login = send_p0_request($server_base_url . '/api/register_or_login_user_account.php', 'POST', $guest_cookie, [
        'action' => 'login',
        'mobile_number' => $temp_rate_mobile,
        'password' => 'WrongPass123',
    ]);
    assert_p0($rate_limited_login['status'] === 429, 'Repeated failed logins trigger HTTP 429 rate limit');

    // Clean rate limit rows created for our synthetic mobile/IP test so subsequent suites stay clean.
    $database_connection->prepare('DELETE FROM api_rate_limit_events WHERE bucket_key LIKE :acct OR bucket_key LIKE :ip')
        ->execute([':acct' => 'login_fail_acct:' . $temp_rate_mobile, ':ip' => 'login_fail_ip:%']);

    // 6. Claim endpoint enforces typhoon pause (503) and curfew (403).
    send_p0_request($server_base_url . '/api/admin_manage_safety_and_fulfillment.php', 'POST', $admin_cookie, [
        'action' => 'set_curfew_hours',
        'curfew_start_hour' => 0,
        'curfew_end_hour' => 0,
    ]);
    send_p0_request($server_base_url . '/api/admin_manage_safety_and_fulfillment.php', 'POST', $admin_cookie, [
        'action' => 'set_typhoon_pause',
        'is_typhoon_pause_enabled' => false,
    ]);

    $req_reg = send_p0_request($server_base_url . '/api/register_or_login_user_account.php', 'POST', $req_cookie, [
        'action' => 'register',
        'display_name' => 'P0 Test Requester',
        'mobile_number' => $temp_req_mobile,
        'password' => 'TestPass123!',
        'terms_accepted' => true,
        'privacy_acknowledged' => true,
    ]);
    assert_p0($req_reg['status'] === 201, 'Registered temp requester for P0 checks');
    $created_user_ids[] = (int)($req_reg['json']['user_id'] ?? 0);

    $scout_reg = send_p0_request($server_base_url . '/api/register_or_login_user_account.php', 'POST', $scout_cookie, [
        'action' => 'register',
        'display_name' => 'P0 Test Scout',
        'mobile_number' => $temp_scout_mobile,
        'password' => 'TestPass123!',
        'terms_accepted' => true,
        'privacy_acknowledged' => true,
    ]);
    assert_p0($scout_reg['status'] === 201, 'Registered temp scout for P0 checks');
    $created_user_ids[] = (int)($scout_reg['json']['user_id'] ?? 0);

    $poi_resp = send_p0_request($server_base_url . '/api/admin_manage_safety_and_fulfillment.php', 'POST', $admin_cookie, [
        'action' => 'add_point_of_interest',
        'location_name' => 'P0 Safety Gate Spot ' . bin2hex(random_bytes(3)),
        'district_label' => 'Manila',
        'exterior_vantage_note' => 'Film the public sidewalk outside the main gate.',
        'latitude' => 14.5900,
        'longitude' => 120.9800,
        'allowed_radius_meters' => 200,
    ]);
    $created_poi_id = (int)($poi_resp['json']['point_of_interest_id'] ?? 0);

    $create_resp = send_p0_request($server_base_url . '/api/create_recon_request.php', 'POST', $req_cookie, [
        'point_of_interest_id' => $created_poi_id,
        'recon_tag' => 'road_traffic',
    ]);
    assert_p0($create_resp['status'] === 201, 'Created open request for claim safety tests');
    $created_request_id = (int)($create_resp['json']['recon_request_id'] ?? 0);

    // Enable typhoon pause -> claim MUST return 503.
    send_p0_request($server_base_url . '/api/admin_manage_safety_and_fulfillment.php', 'POST', $admin_cookie, [
        'action' => 'set_typhoon_pause',
        'is_typhoon_pause_enabled' => true,
    ]);
    $typhoon_claim = send_p0_request($server_base_url . '/api/claim_open_recon_request.php', 'POST', $scout_cookie, [
        'recon_request_id' => $created_request_id,
        'scout_latitude' => 14.5900,
        'scout_longitude' => 120.9800,
        'gps_accuracy_meters' => 15,
    ]);
    assert_p0($typhoon_claim['status'] === 503, 'claim_open_recon_request blocks claims during typhoon pause (503)');

    // Disable typhoon, enable active curfew around current hour -> claim MUST return 403.
    send_p0_request($server_base_url . '/api/admin_manage_safety_and_fulfillment.php', 'POST', $admin_cookie, [
        'action' => 'set_typhoon_pause',
        'is_typhoon_pause_enabled' => false,
    ]);
    $current_hour = (int)date('G');
    send_p0_request($server_base_url . '/api/admin_manage_safety_and_fulfillment.php', 'POST', $admin_cookie, [
        'action' => 'set_curfew_hours',
        'curfew_start_hour' => $current_hour,
        'curfew_end_hour' => ($current_hour + 2) % 24,
    ]);
    $curfew_claim = send_p0_request($server_base_url . '/api/claim_open_recon_request.php', 'POST', $scout_cookie, [
        'recon_request_id' => $created_request_id,
        'scout_latitude' => 14.5900,
        'scout_longitude' => 120.9800,
        'gps_accuracy_meters' => 15,
    ]);
    assert_p0($curfew_claim['status'] === 403, 'claim_open_recon_request blocks claims during curfew hours (403)');

    // Reopen curfew for remaining checks.
    send_p0_request($server_base_url . '/api/admin_manage_safety_and_fulfillment.php', 'POST', $admin_cookie, [
        'action' => 'set_curfew_hours',
        'curfew_start_hour' => 0,
        'curfew_end_hour' => 0,
    ]);

    // 7. Pending GCash top-ups count toward max_passes_per_account (20).
    // Requester has 2 passes left (3 - 1). First 10-pass topup -> 12 (OK). Second 10-pass topup -> 22 > 20 -> 422!
    $topup_one = send_p0_request($server_base_url . '/api/submit_gcash_pass_bundle_topup.php', 'POST', $req_cookie, [
        'bundle_key' => 'commuter_10',
        'gcash_reference_number' => 'P0TESTREF1' . random_int(1000, 9999),
    ]);
    assert_p0($topup_one['status'] === 201, 'First pending 10-pass top-up within cap succeeds (201)');
    $created_topup_ids[] = (int)($topup_one['json']['topup_id'] ?? 0);

    $topup_two = send_p0_request($server_base_url . '/api/submit_gcash_pass_bundle_topup.php', 'POST', $req_cookie, [
        'bundle_key' => 'commuter_10',
        'gcash_reference_number' => 'P0TESTREF2' . random_int(1000, 9999),
    ]);
    assert_p0($topup_two['status'] === 422, 'Second pending 10-pass top-up exceeding cap (with pending) is rejected (422)');

    // 8. Stale processing_video (>2 min old) auto-recovers and refunds expired Check Pass.
    $stale_time = date('Y-m-d H:i:s', time() - 300);
    $database_connection->prepare("
        UPDATE recon_requests
        SET request_status = 'processing_video',
            claimed_by_scout_id = :scout_id,
            claim_expires_at = :stale_time,
            processing_started_at = :stale_time,
            request_expires_at = :stale_time
        WHERE recon_request_id = :req_id
    ")->execute([
        ':scout_id' => $created_user_ids[1],
        ':stale_time' => $stale_time,
        ':req_id' => $created_request_id,
    ]);

    run_lightweight_expiry_maintenance($database_connection, $blurred_videos_directory, true);

    $recovered_status = (string)$database_connection
        ->query("SELECT request_status FROM recon_requests WHERE recon_request_id = {$created_request_id}")
        ->fetchColumn();
    $refunded_balance = (int)$database_connection
        ->query("SELECT check_pass_balance FROM user_accounts WHERE user_id = {$created_user_ids[0]}")
        ->fetchColumn();
    assert_p0(
        $recovered_status === 'expired' && $refunded_balance === 3,
        'Stale processing_video row auto-recovers and refunds Check Pass (2 -> 3)'
    );

    // 9. Python worker fails closed when nudenet is unavailable (never fails open).
    $py_check_cmd = 'python -c "import sys; sys.path.insert(0, r\'' . dirname(__DIR__) . '/scripts\'); sys.modules[\'nudenet\'] = None; import verify_and_blur_recon_video as v; ok, reason = v.run_explicit_content_check([]); print(ok, reason)"';
    $py_out = trim((string)shell_exec($py_check_cmd));
    assert_p0(
        $py_out === 'False safety_filter_unavailable',
        'Python NSFW check fails closed (safety_filter_unavailable) when nudenet is unavailable'
    );

    echo "ALL P0 SECURITY, FAIL-CLOSED SAFETY, AND INTEGRITY CHECKS PASSED.\n";
} finally {
    $database_connection->prepare("UPDATE user_accounts SET password_hash = :hash WHERE mobile_number = 'admin'")
        ->execute([':hash' => $original_admin_hash]);
    send_p0_request($server_base_url . '/api/admin_manage_safety_and_fulfillment.php', 'POST', $admin_cookie, [
        'action' => 'set_typhoon_pause',
        'is_typhoon_pause_enabled' => $previous_typhoon === '1',
    ]);
    send_p0_request($server_base_url . '/api/admin_manage_safety_and_fulfillment.php', 'POST', $admin_cookie, [
        'action' => 'set_curfew_hours',
        'curfew_start_hour' => (int)$previous_curfew_start,
        'curfew_end_hour' => (int)$previous_curfew_end,
    ]);
    foreach ($created_topup_ids as $tid) {
        if ($tid > 0) {
            $database_connection->prepare('DELETE FROM manual_pass_bundle_topups WHERE topup_id = ?')->execute([$tid]);
        }
    }
    if ($created_request_id > 0) {
        $database_connection->prepare('DELETE FROM account_activity_ledger WHERE related_recon_request_id = ?')->execute([$created_request_id]);
        $database_connection->prepare('DELETE FROM recon_requests WHERE recon_request_id = ?')->execute([$created_request_id]);
    }
    if ($created_poi_id > 0) {
        $database_connection->prepare('DELETE FROM approved_points_of_interest WHERE point_of_interest_id = ?')->execute([$created_poi_id]);
    }
    foreach ($created_user_ids as $uid) {
        if ($uid > 0) {
            $database_connection->prepare('DELETE FROM account_activity_ledger WHERE user_id = ?')->execute([$uid]);
            $database_connection->prepare('DELETE FROM user_accounts WHERE user_id = ?')->execute([$uid]);
        }
    }
    @unlink($admin_cookie);
    @unlink($req_cookie);
    @unlink($scout_cookie);
    @unlink($guest_cookie);
}
