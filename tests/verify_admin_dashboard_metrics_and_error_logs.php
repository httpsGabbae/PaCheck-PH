<?php
declare(strict_types=1);

// Verifies Admin Dashboard telemetry endpoint, strict 401/403 access controls, automatic error logging, and user moderation guards.

$server_base_url = $argv[1] ?? 'http://127.0.0.1:8080';
$guest_cookie = sys_get_temp_dir() . '/pcph_dash_guest_' . bin2hex(random_bytes(4)) . '.cookies';
$user_cookie = sys_get_temp_dir() . '/pcph_dash_user_' . bin2hex(random_bytes(4)) . '.cookies';
$admin_cookie = sys_get_temp_dir() . '/pcph_dash_admin_' . bin2hex(random_bytes(4)) . '.cookies';

function call_api(string $url, string $method, string $cookie_path, ?array $payload = null): array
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

function assert_pass(bool $condition, string $label): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}

// 1. Guest rejected (401)
$guest_res = call_api($server_base_url . '/api/get_admin_dashboard_overview_and_logs.php', 'GET', $guest_cookie);
assert_pass($guest_res['status'] === 401, 'Unauthenticated access to Admin Dashboard API rejected (401)');

// 2. Normal user rejected (403)
$user_login = call_api($server_base_url . '/api/register_or_login_user_account.php', 'POST', $user_cookie, [
    'action' => 'login',
    'mobile_number' => '09171110001',
    'password' => 'beta1234',
]);
assert_pass($user_login['status'] === 200, 'Standard requester signs in');
$requester_user_id = (int)($user_login['json']['user_id'] ?? 0);

$non_admin_res = call_api($server_base_url . '/api/get_admin_dashboard_overview_and_logs.php', 'GET', $user_cookie);
assert_pass($non_admin_res['status'] === 403, 'Non-admin access to Admin Dashboard API rejected (403)');

// 3. Fixed admin loads dashboard telemetry + sees auto-logged 401/403 warnings
$admin_login = call_api($server_base_url . '/api/register_or_login_user_account.php', 'POST', $admin_cookie, [
    'action' => 'login',
    'mobile_number' => 'admin',
    'password' => 'Admin123',
]);
assert_pass($admin_login['status'] === 200 && ($admin_login['json']['is_admin'] ?? false) === true, 'Fixed admin signs in');
$admin_user_id = (int)($admin_login['json']['user_id'] ?? 0);

$dash_res = call_api($server_base_url . '/api/get_admin_dashboard_overview_and_logs.php', 'GET', $admin_cookie);
$dash = $dash_res['json'] ?? [];
assert_pass(
    $dash_res['status'] === 200
        && is_array($dash['overview_metrics'] ?? null)
        && count($dash['daily_request_series'] ?? []) === 7
        && count($dash['request_tag_breakdown'] ?? []) === 6
        && is_array($dash['users_directory'] ?? null)
        && count($dash['users_directory']) >= 4,
    'Admin Dashboard returns overview metrics, 7-day chart series, tag breakdown, and users directory'
);

$logs = $dash['recent_system_logs'] ?? [];
$captured_forbidden_log = false;
foreach ($logs as $log_entry) {
    if (str_contains((string)($log_entry['event_summary'] ?? ''), 'HTTP 403')) {
        $captured_forbidden_log = true;
        break;
    }
}
assert_pass($captured_forbidden_log, 'Automatic API error/warning logger captured the 403 unauthorized attempt');

// 4. Admin self-suspension guard + suspend/restore cycle
$self_suspend = call_api($server_base_url . '/api/admin_manage_safety_and_fulfillment.php', 'POST', $admin_cookie, [
    'action' => 'toggle_user_suspension',
    'target_user_id' => $admin_user_id,
    'is_suspended' => true,
]);
assert_pass($self_suspend['status'] === 422, 'Admin cannot suspend their own active admin account (422)');

$suspend_req = call_api($server_base_url . '/api/admin_manage_safety_and_fulfillment.php', 'POST', $admin_cookie, [
    'action' => 'toggle_user_suspension',
    'target_user_id' => $requester_user_id,
    'is_suspended' => true,
]);
assert_pass($suspend_req['status'] === 200 && ($suspend_req['json']['is_suspended'] ?? false) === true, 'Admin can suspend another account');

$restore_req = call_api($server_base_url . '/api/admin_manage_safety_and_fulfillment.php', 'POST', $admin_cookie, [
    'action' => 'toggle_user_suspension',
    'target_user_id' => $requester_user_id,
    'is_suspended' => false,
]);
assert_pass($restore_req['status'] === 200 && ($restore_req['json']['is_suspended'] ?? true) === false, 'Admin can restore a suspended account');

@unlink($guest_cookie);
@unlink($user_cookie);
@unlink($admin_cookie);
echo "All Admin Dashboard telemetry, security, and error-logging checks PASSED.\n";
