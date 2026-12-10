<?php
declare(strict_types=1);

// Verifies admin direct user creation (username + password + custom pass count), username sign-in, pass balance adjustment, and ledger reconciliation.

$server_base_url = $argv[1] ?? 'http://127.0.0.1:8080';
$admin_cookie = sys_get_temp_dir() . '/pcph_create_user_admin_' . bin2hex(random_bytes(4)) . '.cookies';
$new_user_cookie = sys_get_temp_dir() . '/pcph_create_user_member_' . bin2hex(random_bytes(4)) . '.cookies';
$regular_user_cookie = sys_get_temp_dir() . '/pcph_create_user_reg_' . bin2hex(random_bytes(4)) . '.cookies';

function send_test_api_request(string $url, string $method, string $cookie_path, ?array $payload = null): array
{
    static $csrf_tokens_by_cookie = [];
    $curl = curl_init($url);
    curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($curl, CURLOPT_CUSTOMREQUEST, $method);
    curl_setopt($curl, CURLOPT_COOKIEJAR, $cookie_path);
    curl_setopt($curl, CURLOPT_COOKIEFILE, $cookie_path);
    $headers = [];
    if ($method === 'POST' && !empty($csrf_tokens_by_cookie[$cookie_path])) {
        $headers[] = 'X-PCPH-CSRF-Token: ' . $csrf_tokens_by_cookie[$cookie_path];
    }
    if ($payload !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($payload));
    }
    if (!empty($headers)) {
        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
    }
    $body = (string)curl_exec($curl);
    $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);
    $decoded = json_decode($body, true);
    if (is_array($decoded) && !empty($decoded['csrf_token']) && is_string($decoded['csrf_token'])) {
        $csrf_tokens_by_cookie[$cookie_path] = $decoded['csrf_token'];
    }
    return ['status' => $status, 'json' => $decoded];
}

function assert_test_condition(bool $condition, string $label): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}

// 1. Standard user cannot call create_user_account (403)
$regular_login = send_test_api_request($server_base_url . '/api/register_or_login_user_account.php', 'POST', $regular_user_cookie, [
    'action' => 'login',
    'mobile_number' => '09171110001',
    'password' => 'beta1234',
]);
assert_test_condition($regular_login['status'] === 200, 'Regular user signs in');

$non_admin_create = send_test_api_request($server_base_url . '/api/admin_manage_safety_and_fulfillment.php', 'POST', $regular_user_cookie, [
    'action' => 'create_user_account',
    'username' => 'blocked_user',
    'password' => 'Secret123!',
    'check_pass_balance' => 5,
]);
assert_test_condition($non_admin_create['status'] === 403, 'Non-admin cannot create users directly (403)');

// 2. Admin signs in
$admin_login = send_test_api_request($server_base_url . '/api/register_or_login_user_account.php', 'POST', $admin_cookie, [
    'action' => 'login',
    'mobile_number' => 'admin',
    'password' => 'Admin123',
]);
assert_test_condition($admin_login['status'] === 200 && ($admin_login['json']['is_admin'] ?? false) === true, 'Admin signs in');

// 3. Input validation guards
$reserved_username = send_test_api_request($server_base_url . '/api/admin_manage_safety_and_fulfillment.php', 'POST', $admin_cookie, [
    'action' => 'create_user_account',
    'username' => 'admin',
    'password' => 'Secret123!',
    'check_pass_balance' => 5,
]);
assert_test_condition($reserved_username['status'] === 422, 'Reserved username "admin" is rejected (422)');

$negative_passes = send_test_api_request($server_base_url . '/api/admin_manage_safety_and_fulfillment.php', 'POST', $admin_cookie, [
    'action' => 'create_user_account',
    'username' => 'neg_pass_user',
    'password' => 'Secret123!',
    'check_pass_balance' => -1,
]);
assert_test_condition($negative_passes['status'] === 422, 'Negative Check Pass balance is rejected (422)');

// 4. Create user directly with username, password, and 35 passes (above global 20-pass user cap)
$unique_username = 'tester_' . bin2hex(random_bytes(3));
$initial_secret_password = 'PilotPass_' . bin2hex(random_bytes(3));
$create_response = send_test_api_request($server_base_url . '/api/admin_manage_safety_and_fulfillment.php', 'POST', $admin_cookie, [
    'action' => 'create_user_account',
    'username' => strtoupper($unique_username),
    'password' => $initial_secret_password,
    'display_name' => 'Direct Beta Tester',
    'check_pass_balance' => 35,
]);
assert_test_condition(
    $create_response['status'] === 201
        && ($create_response['json']['username'] ?? '') === $unique_username
        && (int)($create_response['json']['check_pass_balance'] ?? -1) === 35,
    'Admin creates user with normalized username and 35 starting passes (201)'
);
$created_user_id = (int)($create_response['json']['user_id'] ?? 0);

// 5. Duplicate username rejected (409)
$duplicate_response = send_test_api_request($server_base_url . '/api/admin_manage_safety_and_fulfillment.php', 'POST', $admin_cookie, [
    'action' => 'create_user_account',
    'username' => $unique_username,
    'password' => 'AnotherPass123',
    'check_pass_balance' => 5,
]);
assert_test_condition($duplicate_response['status'] === 409, 'Duplicate username is rejected (409)');

// 6. Newly created user signs in immediately with username + password
$member_login = send_test_api_request($server_base_url . '/api/register_or_login_user_account.php', 'POST', $new_user_cookie, [
    'action' => 'login',
    'mobile_number' => $unique_username,
    'password' => $initial_secret_password,
]);
assert_test_condition(
    $member_login['status'] === 200
        && (int)($member_login['json']['user_id'] ?? 0) === $created_user_id
        && (int)($member_login['json']['check_pass_balance'] ?? -1) === 35,
    'Admin-created user signs in immediately with username and sees 35 passes'
);

// 7. Admin updates pass balance down to 12, then up to 50
$lower_passes = send_test_api_request($server_base_url . '/api/admin_manage_safety_and_fulfillment.php', 'POST', $admin_cookie, [
    'action' => 'set_user_check_pass_balance',
    'target_user_id' => $created_user_id,
    'check_pass_balance' => 12,
]);
assert_test_condition(
    $lower_passes['status'] === 200 && (int)($lower_passes['json']['check_pass_balance'] ?? -1) === 12,
    'Admin lowers user Check Passes to 12'
);

$raise_passes = send_test_api_request($server_base_url . '/api/admin_manage_safety_and_fulfillment.php', 'POST', $admin_cookie, [
    'action' => 'set_user_check_pass_balance',
    'target_user_id' => $created_user_id,
    'check_pass_balance' => 50,
]);
assert_test_condition(
    $raise_passes['status'] === 200 && (int)($raise_passes['json']['check_pass_balance'] ?? -1) === 50,
    'Admin raises user Check Passes to 50'
);

// 8. Verify dashboard reconciliation stays exact and password never appears in logs
$dashboard_check = send_test_api_request($server_base_url . '/api/get_admin_dashboard_overview_and_logs.php', 'GET', $admin_cookie);
$mismatches = (int)($dashboard_check['json']['transaction_reconciliation']['mismatched_account_count'] ?? -1);
assert_test_condition($dashboard_check['status'] === 200 && $mismatches === 0, 'Ledger reconciliation reports 0 mismatches after create + pass edits');

$logs_json = json_encode($dashboard_check['json']['recent_system_logs'] ?? []);
assert_test_condition(!str_contains((string)$logs_json, $initial_secret_password), 'User password is never leaked into system logs');

@unlink($admin_cookie);
@unlink($new_user_cookie);
@unlink($regular_user_cookie);
echo "All admin direct user creation and Check Pass balance tests PASSED.\n";
