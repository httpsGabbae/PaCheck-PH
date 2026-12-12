<?php
declare(strict_types=1);

/**
 * Verifies PaCheck PH mobile Bearer auth, rotating refresh tokens (with reuse revocation),
 * SMS OTP challenge lifecycle (local dev preview mode), contributor blocking, and FCM push token storage.
 */

$base_url = rtrim($argv[1] ?? 'http://127.0.0.1:8080', '/');

function mobile_api_call(
    string $method,
    string $url,
    ?array $json_body = null,
    ?string $bearer_token = null,
    array $extra_headers = []
): array {
    $curl = curl_init($url);
    $headers = array_merge(['Accept: application/json'], $extra_headers);
    if ($bearer_token !== null) {
        $headers[] = 'Authorization: Bearer ' . $bearer_token;
    }
    if ($json_body !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($json_body));
    }
    curl_setopt($curl, CURLOPT_CUSTOMREQUEST, $method);
    curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($curl, CURLOPT_TIMEOUT, 15);
    $raw_response = curl_exec($curl);
    $status_code = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);

    return [
        'status' => $status_code,
        'body' => is_string($raw_response) ? (json_decode($raw_response, true) ?? ['raw' => $raw_response]) : [],
    ];
}

function assert_true(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

echo "Running mobile Bearer, OTP, token rotation, push, and Block Contributor checks against {$base_url}...\n";

// 1. Password login with client_type=android_mobile issues Bearer tokens
$login_response = mobile_api_call('POST', "{$base_url}/api/register_or_login_user_account.php", [
    'action' => 'login',
    'mobile_number' => '09171110001',
    'password' => 'beta1234',
    'client_type' => 'android_mobile',
    'device_label' => 'AutomatedTestPhone',
]);
assert_true($login_response['status'] === 200, 'Mobile password login should succeed (got ' . $login_response['status'] . ')');
$access_token = (string)($login_response['body']['mobile_tokens']['access_token'] ?? '');
$refresh_token = (string)($login_response['body']['mobile_tokens']['refresh_token'] ?? '');
assert_true(strlen($access_token) >= 32 && strlen($refresh_token) >= 32, 'Mobile login must return access and refresh tokens.');

// 2. Bearer token authenticates GET and POST endpoints WITHOUT browser session cookies or CSRF header
$account_response = mobile_api_call('GET', "{$base_url}/api/get_current_user_account_and_activity.php", null, $access_token);
assert_true($account_response['status'] === 200 && !empty($account_response['body']['authenticated']), 'Bearer GET account should authenticate.');
assert_true((string)($account_response['body']['user']['mobile_number'] ?? '') === '09171110001', 'Bearer GET should return matching account.');

$poi_response = mobile_api_call('GET', "{$base_url}/api/list_active_points_of_interest.php", null, $access_token);
assert_true($poi_response['status'] === 200 && array_key_exists('points_of_interest', $poi_response['body']), 'Bearer GET POIs should succeed.');

// Cross-origin POST must still be blocked even with Bearer token
$cross_origin_response = mobile_api_call(
    'POST',
    "{$base_url}/api/register_mobile_push_token.php",
    ['fcm_registration_token' => 'fake_fcm_token_value_12345678901234567890'],
    $access_token,
    ['Origin: https://evil.example']
);
assert_true($cross_origin_response['status'] === 403, 'Cross-origin POST with Bearer token must be rejected.');

// 3. Register and clear FCM push token via Bearer auth
$push_register = mobile_api_call(
    'POST',
    "{$base_url}/api/register_mobile_push_token.php",
    ['fcm_registration_token' => 'test_android_fcm_token_' . bin2hex(random_bytes(12))],
    $access_token
);
assert_true($push_register['status'] === 200 && ($push_register['body']['status'] ?? '') === 'registered', 'FCM push token registration should succeed.');

$push_clear = mobile_api_call(
    'POST',
    "{$base_url}/api/register_mobile_push_token.php",
    ['action' => 'clear'],
    $access_token
);
assert_true($push_clear['status'] === 200 && ($push_clear['body']['status'] ?? '') === 'cleared', 'FCM push token clear should succeed.');

// 4. Rotating refresh token and reuse family revocation
$rotated_response = mobile_api_call('POST', "{$base_url}/api/refresh_mobile_auth_token.php", [
    'refresh_token' => $refresh_token,
    'device_label' => 'AutomatedTestPhone',
]);
assert_true($rotated_response['status'] === 200, 'Refresh rotation should succeed.');
$rotated_access = (string)($rotated_response['body']['mobile_tokens']['access_token'] ?? '');
$rotated_refresh = (string)($rotated_response['body']['mobile_tokens']['refresh_token'] ?? '');
assert_true($rotated_access !== '' && $rotated_access !== $access_token, 'Rotated access token must be new.');

// Old access token must now fail
$stale_access_check = mobile_api_call('GET', "{$base_url}/api/get_current_user_account_and_activity.php", null, $access_token);
assert_true(empty($stale_access_check['body']['authenticated']), 'Old revoked access token must no longer authenticate.');

// Replaying already-used refresh token must fail AND revoke the rotated token family
$replay_response = mobile_api_call('POST', "{$base_url}/api/refresh_mobile_auth_token.php", [
    'refresh_token' => $refresh_token,
]);
assert_true($replay_response['status'] === 401, 'Replayed refresh token must be rejected with 401.');

$family_revoked_check = mobile_api_call('GET', "{$base_url}/api/get_current_user_account_and_activity.php", null, $rotated_access);
assert_true(empty($family_revoked_check['body']['authenticated']), 'Replay detection must revoke entire token family.');

// 5. SMS OTP full registration + rate limit + wrong-code counter + login flow (local dev preview)
$random_suffix = str_pad((string)random_int(1000000, 9999999), 7, '0', STR_PAD_LEFT);
$fresh_mobile = '0998' . $random_suffix;

$otp_request = mobile_api_call('POST', "{$base_url}/api/request_sms_otp.php", [
    'mobile_number' => '+63' . substr($fresh_mobile, 1),
    'sms_retriever_hash' => 'Fa+9qCX9VSu',
]);
assert_true($otp_request['status'] === 201, 'Fresh SMS OTP request should succeed in local mode (got ' . $otp_request['status'] . ')');
$challenge_id = (int)($otp_request['body']['challenge_id'] ?? 0);
$preview_otp = (string)($otp_request['body']['dev_preview_otp_code'] ?? '');
assert_true($challenge_id > 0 && preg_match('/^\d{6}$/', $preview_otp) === 1, 'Local OTP request should issue 6-digit preview code.');

// Immediate resend must trigger 429 cooldown
$otp_cooldown = mobile_api_call('POST', "{$base_url}/api/request_sms_otp.php", [
    'mobile_number' => $fresh_mobile,
]);
assert_true($otp_cooldown['status'] === 429, 'Immediate OTP resend within 60s must return 429.');

// Wrong OTP code must return 401 and leave challenge active
$wrong_code = ($preview_otp === '000000') ? '111111' : '000000';
$otp_wrong = mobile_api_call('POST', "{$base_url}/api/verify_sms_otp.php", [
    'challenge_id' => $challenge_id,
    'mobile_number' => $fresh_mobile,
    'otp_code' => $wrong_code,
    'display_name' => 'Mobile OTP Tester',
]);
assert_true($otp_wrong['status'] === 401, 'Wrong OTP code must return 401.');

// Correct OTP code creates verified account and returns Bearer tokens
$otp_verify = mobile_api_call('POST', "{$base_url}/api/verify_sms_otp.php", [
    'challenge_id' => $challenge_id,
    'mobile_number' => $fresh_mobile,
    'otp_code' => $preview_otp,
    'display_name' => 'Mobile OTP Tester',
    'device_label' => 'PixelEmulator',
    'terms_accepted' => true,
    'privacy_acknowledged' => true,
]);
assert_true($otp_verify['status'] === 201, 'Valid OTP verification for new user should return 201 (got ' . $otp_verify['status'] . ')');
$otp_access_token = (string)($otp_verify['body']['mobile_tokens']['access_token'] ?? '');
assert_true(strlen($otp_access_token) >= 32, 'OTP verification must issue mobile Bearer token.');
assert_true((int)($otp_verify['body']['check_pass_balance'] ?? 0) === 3, 'New OTP account should receive 3 starter passes.');

// 6. Block & Unblock Contributor API
$scout_login = mobile_api_call('POST', "{$base_url}/api/register_or_login_user_account.php", [
    'action' => 'login',
    'mobile_number' => '09172220002',
    'password' => 'beta1234',
    'client_type' => 'android_mobile',
]);
$scout_user_id = (int)($scout_login['body']['user_id'] ?? 0);
assert_true($scout_user_id > 0, 'Seeded Scout account should exist.');

$block_response = mobile_api_call('POST', "{$base_url}/api/block_or_unblock_contributor.php", [
    'action' => 'block',
    'target_user_id' => $scout_user_id,
    'reason_note' => 'Automated safety test',
], $otp_access_token);
assert_true($block_response['status'] === 200 && ($block_response['body']['status'] ?? '') === 'blocked', 'Blocking contributor must succeed.');
assert_true(count($block_response['body']['blocked_contributors'] ?? []) === 1, 'Blocked contributors list should contain 1 user.');

$unblock_response = mobile_api_call('POST', "{$base_url}/api/block_or_unblock_contributor.php", [
    'action' => 'unblock',
    'target_user_id' => $scout_user_id,
], $otp_access_token);
assert_true($unblock_response['status'] === 200 && ($unblock_response['body']['status'] ?? '') === 'unblocked', 'Unblocking contributor must succeed.');
assert_true(count($unblock_response['body']['blocked_contributors'] ?? []) === 0, 'Blocked contributors list should be empty after unblock.');

// 7. Logout revokes Bearer token
$logout_response = mobile_api_call('POST', "{$base_url}/api/register_or_login_user_account.php", [
    'action' => 'logout',
], $otp_access_token);
assert_true($logout_response['status'] === 200 && ($logout_response['body']['status'] ?? '') === 'signed_out', 'Bearer logout should succeed.');

$post_logout_check = mobile_api_call('GET', "{$base_url}/api/get_current_user_account_and_activity.php", null, $otp_access_token);
assert_true(empty($post_logout_check['body']['authenticated']), 'Logged-out Bearer token must no longer authenticate.');

echo "PASS: Mobile Bearer auth, token rotation/reuse-revocation, SMS OTP, push registration, and Block Contributor verified.\n";
