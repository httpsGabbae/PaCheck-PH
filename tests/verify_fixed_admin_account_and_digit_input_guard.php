<?php
declare(strict_types=1);

// Verifies the fixed admin account (admin / Admin123) and strict digit-only validation for regular users.

$server_base_url = $argv[1] ?? 'http://127.0.0.1:8080';
$cookie_file_path = sys_get_temp_dir() . '/pcph_fixed_admin_check_' . bin2hex(random_bytes(4)) . '.cookies';

function call_json_endpoint(string $url, string $method, string $cookie_file_path, ?array $payload = null): array
{
    $curl_handle = curl_init($url);
    curl_setopt($curl_handle, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($curl_handle, CURLOPT_CUSTOMREQUEST, $method);
    curl_setopt($curl_handle, CURLOPT_COOKIEJAR, $cookie_file_path);
    curl_setopt($curl_handle, CURLOPT_COOKIEFILE, $cookie_file_path);
    if ($payload !== null) {
        curl_setopt($curl_handle, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($curl_handle, CURLOPT_POSTFIELDS, json_encode($payload));
    }
    $response_body = (string)curl_exec($curl_handle);
    $http_status = (int)curl_getinfo($curl_handle, CURLINFO_HTTP_CODE);
    curl_close($curl_handle);

    return [
        'status' => $http_status,
        'json' => json_decode($response_body, true),
    ];
}

function assert_check(bool $condition, string $label): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}

$invalid_format_login = call_json_endpoint($server_base_url . '/api/register_or_login_user_account.php', 'POST', $cookie_file_path, [
    'action' => 'login',
    'mobile_number' => 'bad user!',
    'password' => 'Admin123',
]);
assert_check($invalid_format_login['status'] === 422, 'Invalid login identifier format is rejected (422)');

$unknown_username_login = call_json_endpoint($server_base_url . '/api/register_or_login_user_account.php', 'POST', $cookie_file_path, [
    'action' => 'login',
    'mobile_number' => 'nonexistent_user',
    'password' => 'Admin123',
]);
assert_check($unknown_username_login['status'] === 401, 'Unknown username login returns invalid credentials (401)');

$register_username_attempt = call_json_endpoint($server_base_url . '/api/register_or_login_user_account.php', 'POST', $cookie_file_path, [
    'action' => 'register',
    'display_name' => 'Non Mobile Signup',
    'mobile_number' => 'hello_user',
    'password' => 'Pass1234',
]);
assert_check($register_username_attempt['status'] === 422, 'Self-registration still requires 09XXXXXXXXX mobile number (422)');

$register_admin_attempt = call_json_endpoint($server_base_url . '/api/register_or_login_user_account.php', 'POST', $cookie_file_path, [
    'action' => 'register',
    'display_name' => 'Fake Admin',
    'mobile_number' => 'admin',
    'password' => 'Admin123',
]);
assert_check($register_admin_attempt['status'] === 422, 'Registering admin credential is blocked (422)');

$wrong_admin_password = call_json_endpoint($server_base_url . '/api/register_or_login_user_account.php', 'POST', $cookie_file_path, [
    'action' => 'login',
    'mobile_number' => 'admin',
    'password' => 'wrongpass',
]);
assert_check($wrong_admin_password['status'] === 401, 'Wrong password for admin is rejected (401)');

$valid_admin_login = call_json_endpoint($server_base_url . '/api/register_or_login_user_account.php', 'POST', $cookie_file_path, [
    'action' => 'login',
    'mobile_number' => 'admin',
    'password' => 'Admin123',
]);
assert_check(
    $valid_admin_login['status'] === 200 && ($valid_admin_login['json']['is_admin'] ?? false) === true,
    'Fixed admin login (admin / Admin123) succeeds with is_admin=true'
);

$admin_account_payload = call_json_endpoint($server_base_url . '/api/get_current_user_account_and_activity.php', 'GET', $cookie_file_path);
assert_check(
    $admin_account_payload['status'] === 200
        && ($admin_account_payload['json']['authenticated'] ?? false) === true
        && ($admin_account_payload['json']['user']['is_admin'] ?? false) === true
        && is_array($admin_account_payload['json']['admin_queues'] ?? null),
    'Authenticated admin session loads admin_queues payload'
);

$normal_mobile_login = call_json_endpoint($server_base_url . '/api/register_or_login_user_account.php', 'POST', $cookie_file_path, [
    'action' => 'login',
    'mobile_number' => '09171110001',
    'password' => 'beta1234',
]);
assert_check(
    $normal_mobile_login['status'] === 200 && ($normal_mobile_login['json']['is_admin'] ?? true) === false,
    'Normal 11-digit PH mobile user still signs in cleanly'
);

@unlink($cookie_file_path);
echo "All fixed admin account and digit-only guard checks PASSED.\n";
