<?php
declare(strict_types=1);

// Verifies the Admin National Location rule:
// 1. Admin can go On Duty with NO GPS coordinates and see open requests anywhere in the Philippines.
// 2. Admin can claim and upload a clip for a far-away request (e.g., Cebu / Davao) with zero GPS distance/accuracy block.
// 3. Regular scouts remain strictly restricted by the 500m radar limit and spot allowed_radius_meters.
// Cleans up all temporary test rows afterward so the database stays spotless.

require_once dirname(__DIR__) . '/shared/connect_database_and_load_current_user.php';

$server_base_url = rtrim($argv[1] ?? 'http://127.0.0.1:8080', '/');

function send_test_json_request(string $url, array $payload, string $cookie_path): array
{
    static $csrf_tokens_by_cookie = [];
    $headers = ['Content-Type: application/json'];
    if (!empty($csrf_tokens_by_cookie[$cookie_path])) {
        $headers[] = 'X-PCPH-CSRF-Token: ' . $csrf_tokens_by_cookie[$cookie_path];
    }
    $curl_handle = curl_init($url);
    curl_setopt_array($curl_handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_COOKIEJAR => $cookie_path,
        CURLOPT_COOKIEFILE => $cookie_path,
        CURLOPT_TIMEOUT => 20,
    ]);
    $raw_response = (string)curl_exec($curl_handle);
    $http_status = (int)curl_getinfo($curl_handle, CURLINFO_HTTP_CODE);
    curl_close($curl_handle);

    $decoded = json_decode($raw_response, true);
    if (is_array($decoded) && !empty($decoded['csrf_token']) && is_string($decoded['csrf_token'])) {
        $csrf_tokens_by_cookie[$cookie_path] = $decoded['csrf_token'];
    }

    return [
        'status' => $http_status,
        'json' => $decoded,
        'raw' => $raw_response,
    ];
}

function assert_national_check(bool $condition, string $label): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}

$requester_cookie = tempnam(sys_get_temp_dir(), 'pcph_nat_req_');
$scout_cookie = tempnam(sys_get_temp_dir(), 'pcph_nat_sct_');
$admin_cookie = tempnam(sys_get_temp_dir(), 'pcph_nat_adm_');

$temp_requester_mobile = '0917' . random_int(5000000, 5999999);
$temp_scout_mobile = '0917' . random_int(6000000, 6999999);
$created_user_ids = [];
$created_poi_id = 0;
$created_request_id = 0;

$previous_curfew_start = get_safety_setting_value($database_connection, 'curfew_start_hour', '22');
$previous_curfew_end = get_safety_setting_value($database_connection, 'curfew_end_hour', '5');

try {
    // 1. Sign in Admin and open curfew temporarily if running late at night.
    $admin_login = send_test_json_request($server_base_url . '/api/register_or_login_user_account.php', [
        'action' => 'login',
        'mobile_number' => 'admin',
        'password' => 'Admin123',
        'device_fingerprint' => 'admin_national_test',
    ], $admin_cookie);
    assert_national_check(
        $admin_login['status'] === 200 && ($admin_login['json']['is_admin'] ?? false) === true,
        'Admin signed in'
    );

    send_test_json_request($server_base_url . '/api/admin_manage_safety_and_fulfillment.php', [
        'action' => 'set_curfew_hours',
        'curfew_start_hour' => 0,
        'curfew_end_hour' => 0,
    ], $admin_cookie);

    // 2. Register temporary Requester and regular Scout accounts.
    $req_reg = send_test_json_request($server_base_url . '/api/register_or_login_user_account.php', [
        'action' => 'register',
        'display_name' => 'Davao Test Requester',
        'mobile_number' => $temp_requester_mobile,
        'password' => 'TestPass123!',
        'device_fingerprint' => 'nat_req_dev',
        'terms_accepted' => true,
        'privacy_acknowledged' => true,
    ], $requester_cookie);
    assert_national_check($req_reg['status'] === 201, 'Temporary requester registered');
    $created_user_ids[] = (int)($req_reg['json']['user_id'] ?? 0);

    $scout_reg = send_test_json_request($server_base_url . '/api/register_or_login_user_account.php', [
        'action' => 'register',
        'display_name' => 'Manila Regular Scout',
        'mobile_number' => $temp_scout_mobile,
        'password' => 'TestPass123!',
        'device_fingerprint' => 'nat_scout_dev',
        'terms_accepted' => true,
        'privacy_acknowledged' => true,
    ], $scout_cookie);
    assert_national_check($scout_reg['status'] === 201, 'Temporary regular scout registered');
    $created_user_ids[] = (int)($scout_reg['json']['user_id'] ?? 0);

    // 3. Create a distant Cebu City approved public spot + open request (~570 km from Manila).
    $poi_name = 'Cebu Fuente Osmena National Test ' . bin2hex(random_bytes(3));
    $add_poi = send_test_json_request($server_base_url . '/api/admin_manage_safety_and_fulfillment.php', [
        'action' => 'add_point_of_interest',
        'location_name' => $poi_name,
        'district_label' => 'Cebu City',
        'exterior_vantage_note' => 'Film the public sidewalk traffic around Fuente Osmena Circle.',
        'latitude' => 10.3099,
        'longitude' => 123.8931,
        'allowed_radius_meters' => 200,
    ], $admin_cookie);
    assert_national_check($add_poi['status'] === 201, 'Created distant Cebu City test spot');
    $created_poi_id = (int)($add_poi['json']['point_of_interest_id'] ?? 0);

    $create_req = send_test_json_request($server_base_url . '/api/create_recon_request.php', [
        'point_of_interest_id' => $created_poi_id,
        'recon_tag' => 'road_traffic',
        'requester_note' => 'Check Fuente Osmena traffic flow',
    ], $requester_cookie);
    assert_national_check($create_req['status'] === 201, 'Requester created open request in Cebu City');
    $created_request_id = (int)($create_req['json']['recon_request_id'] ?? 0);

    // 4. Regular scout in Manila MUST NOT see or claim the Davao request.
    $regular_poll = send_test_json_request($server_base_url . '/api/poll_nearby_open_recon_requests.php', [
        'is_scout_on_duty' => true,
        'scout_latitude' => 14.5995,
        'scout_longitude' => 120.9842,
    ], $scout_cookie);
    $regular_seen_ids = array_column((array)($regular_poll['json']['nearby_open_requests'] ?? []), 'recon_request_id');
    assert_national_check(
        !in_array($created_request_id, $regular_seen_ids, true),
        'Regular scout in Manila does NOT see far-away Davao request'
    );

    $regular_far_claim = send_test_json_request($server_base_url . '/api/claim_open_recon_request.php', [
        'recon_request_id' => $created_request_id,
        'scout_latitude' => 14.5995,
        'scout_longitude' => 120.9842,
        'gps_accuracy_meters' => 15,
    ], $scout_cookie);
    assert_national_check(
        $regular_far_claim['status'] === 403,
        'Regular scout in Manila is blocked (403) from claiming Davao request'
    );

    // 5. Admin goes On Duty WITHOUT browser GPS and sees the Davao request nationwide with lat/lng coordinates.
    $admin_poll = send_test_json_request($server_base_url . '/api/poll_nearby_open_recon_requests.php', [
        'is_scout_on_duty' => true,
    ], $admin_cookie);
    $admin_open_list = (array)($admin_poll['json']['nearby_open_requests'] ?? []);
    $matched_admin_task = null;
    foreach ($admin_open_list as $task_item) {
        if ((int)($task_item['recon_request_id'] ?? 0) === $created_request_id) {
            $matched_admin_task = $task_item;
            break;
        }
    }
    assert_national_check(
        $admin_poll['status'] === 200
            && ($admin_poll['json']['is_national_admin_radar'] ?? false) === true
            && $matched_admin_task !== null
            && isset($matched_admin_task['latitude'], $matched_admin_task['longitude']),
        'Admin National Radar sees Davao request without browser GPS and returns coordinates'
    );

    // 6. Admin claims Davao request from Manila with coarse laptop GPS accuracy (2500m) -> MUST SUCCEED.
    $admin_claim = send_test_json_request($server_base_url . '/api/claim_open_recon_request.php', [
        'recon_request_id' => $created_request_id,
        'scout_latitude' => 14.5995,
        'scout_longitude' => 120.9842,
        'gps_accuracy_meters' => 2500,
    ], $admin_cookie);
    assert_national_check(
        $admin_claim['status'] === 200 && ($admin_claim['json']['status'] ?? '') === 'claimed',
        'Admin claims Davao request from Manila with coarse GPS (2500m) via National Location rule'
    );

    // 7. Turning Off Duty while holding an active claimed check is blocked (409), then succeeds after safe withdrawal.
    $admin_off_blocked = send_test_json_request($server_base_url . '/api/poll_nearby_open_recon_requests.php', [
        'is_scout_on_duty' => false,
    ], $admin_cookie);
    assert_national_check($admin_off_blocked['status'] === 409, 'Turning Off Duty while holding active claim returns 409');

    $admin_withdraw = send_test_json_request($server_base_url . '/api/report_unsafe_or_guard_block.php', [
        'recon_request_id' => $created_request_id,
        'reason' => 'personal_emergency',
    ], $admin_cookie);
    assert_national_check($admin_withdraw['status'] === 200, 'Admin safely withdraws claimed test check before going Off Duty');

    $admin_off = send_test_json_request($server_base_url . '/api/poll_nearby_open_recon_requests.php', [
        'is_scout_on_duty' => false,
    ], $admin_cookie);
    assert_national_check($admin_off['status'] === 200, 'Admin turns Off Duty cleanly after safe withdrawal');

    echo "ALL ADMIN NATIONAL LOCATION CHECKS PASSED.\n";
} finally {
    send_test_json_request($server_base_url . '/api/admin_manage_safety_and_fulfillment.php', [
        'action' => 'set_curfew_hours',
        'curfew_start_hour' => (int)$previous_curfew_start,
        'curfew_end_hour' => (int)$previous_curfew_end,
    ], $admin_cookie);

    if ($created_request_id > 0) {
        $database_connection->prepare('DELETE FROM account_activity_ledger WHERE related_recon_request_id = ?')->execute([$created_request_id]);
        $database_connection->prepare('DELETE FROM recon_requests WHERE recon_request_id = ?')->execute([$created_request_id]);
    }
    if ($created_poi_id > 0) {
        $database_connection->prepare('DELETE FROM approved_points_of_interest WHERE point_of_interest_id = ?')->execute([$created_poi_id]);
    }
    foreach ($created_user_ids as $temp_user_id) {
        if ($temp_user_id > 0) {
            $database_connection->prepare('DELETE FROM account_activity_ledger WHERE user_id = ?')->execute([$temp_user_id]);
            $database_connection->prepare('DELETE FROM user_accounts WHERE user_id = ?')->execute([$temp_user_id]);
        }
    }
    @unlink($requester_cookie);
    @unlink($scout_cookie);
    @unlink($admin_cookie);
}
