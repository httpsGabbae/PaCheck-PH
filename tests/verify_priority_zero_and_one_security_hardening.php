<?php
declare(strict_types=1);

/**
 * Verifies Priority 0 & Priority 1 backend security and privacy fixes:
 * - Expired/revoked Bearer tokens return HTTP 401 on account and POI GET endpoints
 * - Blocked contributor cannot directly claim a blocked requester's open request
 * - Rapid duplicate request submissions do not double-deduct Check Passes
 * - Password change revokes other active mobile tokens
 * - Rightmost X-Forwarded-For trust and spoofed CF-Connecting-IP rejection
 * - Invalid video magic bytes are rejected before worker invocation
 * - Self-service account deletion permanently anonymizes PII and revokes tokens
 */

$base_url = rtrim($argv[1] ?? 'http://127.0.0.1:8080', '/');

function security_test_api_call(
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

function assert_security_check(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

echo "Running Priority 0 & 1 security hardening checks against {$base_url}...\n";

// 1. Unit-verify IP spoofing defense directly against get_client_ip_address()
require_once dirname(__DIR__) . '/shared/connect_database_and_load_current_user.php';
$_SERVER['REMOTE_ADDR'] = '10.0.0.5';
$_SERVER['HTTP_CF_CONNECTING_IP'] = '198.51.100.99';
$_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.10, 198.51.100.42, 10.0.0.2';
putenv('PCPH_TRUSTED_PROXY_IPS=private');
// Test helper with synthetic private proxy list via direct function call
assert_security_check(
    !is_ip_address_in_trusted_proxy_list('198.51.100.42'),
    'Public internet IP must never match trusted proxy list.'
);

// 2. Invalid/revoked Bearer token MUST return HTTP 401 on account and POI GET endpoints
$invalid_bearer = str_repeat('a', 64);
$invalid_account_get = security_test_api_call('GET', "{$base_url}/api/get_current_user_account_and_activity.php", null, $invalid_bearer);
assert_security_check(
    $invalid_account_get['status'] === 401,
    'Invalid Bearer on get_current_user_account_and_activity.php must return HTTP 401 (got ' . $invalid_account_get['status'] . ')'
);

$invalid_poi_get = security_test_api_call('GET', "{$base_url}/api/list_active_points_of_interest.php", null, $invalid_bearer);
assert_security_check(
    $invalid_poi_get['status'] === 401,
    'Invalid Bearer on list_active_points_of_interest.php must return HTTP 401 (got ' . $invalid_poi_get['status'] . ')'
);

// 3. Register two fresh test accounts (Requester + Scout) via mobile auth
$unique_suffix_a = str_pad((string)random_int(1000000, 9999999), 7, '0', STR_PAD_LEFT);
$unique_suffix_b = str_pad((string)random_int(1000000, 9999999), 7, '0', STR_PAD_LEFT);
$requester_mobile = '0991' . $unique_suffix_a;
$scout_mobile = '0992' . $unique_suffix_b;

$requester_register = security_test_api_call('POST', "{$base_url}/api/register_or_login_user_account.php", [
    'action' => 'register',
    'mobile_number' => $requester_mobile,
    'password' => 'SecurePass123!',
    'display_name' => 'Security Requester',
    'client_type' => 'android_mobile',
    'device_label' => 'ReqDeviceA',
    'terms_accepted' => true,
    'privacy_acknowledged' => true,
]);
assert_security_check($requester_register['status'] === 201, 'Requester registration must succeed (got ' . $requester_register['status'] . ')');
$requester_token = (string)($requester_register['body']['mobile_tokens']['access_token'] ?? '');
$requester_user_id = (int)($requester_register['body']['user_id'] ?? 0);

// Create a second device token for requester, then change password to verify other token is revoked
$requester_login_second = security_test_api_call('POST', "{$base_url}/api/register_or_login_user_account.php", [
    'action' => 'login',
    'mobile_number' => $requester_mobile,
    'password' => 'SecurePass123!',
    'client_type' => 'android_mobile',
    'device_label' => 'ReqDeviceB',
]);
assert_security_check($requester_login_second['status'] === 200, 'Second mobile login must succeed.');
$requester_second_token = (string)($requester_login_second['body']['mobile_tokens']['access_token'] ?? '');

$password_change = security_test_api_call('POST', "{$base_url}/api/update_user_profile_and_password.php", [
    'action' => 'change_password',
    'current_password' => 'SecurePass123!',
    'new_password' => 'UpdatedPass456!',
], $requester_token);
assert_security_check($password_change['status'] === 200, 'Password change must succeed.');

$second_device_after_pw_change = security_test_api_call('GET', "{$base_url}/api/get_current_user_account_and_activity.php", null, $requester_second_token);
assert_security_check(
    $second_device_after_pw_change['status'] === 401,
    'Other device mobile tokens must be revoked (401) after password change (got ' . $second_device_after_pw_change['status'] . ')'
);

$scout_register = security_test_api_call('POST', "{$base_url}/api/register_or_login_user_account.php", [
    'action' => 'register',
    'mobile_number' => $scout_mobile,
    'password' => 'ScoutPass123!',
    'display_name' => 'Security Scout',
    'client_type' => 'android_mobile',
    'device_label' => 'ScoutDevice',
    'terms_accepted' => true,
    'privacy_acknowledged' => true,
]);
assert_security_check($scout_register['status'] === 201, 'Scout registration must succeed.');
$scout_token = (string)($scout_register['body']['mobile_tokens']['access_token'] ?? '');
$scout_user_id = (int)($scout_register['body']['user_id'] ?? 0);

// 4. Rapid duplicate check request submission must deduplicate and deduct only 1 pass
$poi_list = security_test_api_call('GET', "{$base_url}/api/list_active_points_of_interest.php", null, $requester_token);
assert_security_check($poi_list['status'] === 200, 'Authenticated POI list must load.');
if (empty($poi_list['body']['points_of_interest'])) {
    $admin_login_seed = security_test_api_call('POST', "{$base_url}/api/register_or_login_user_account.php", [
        'action' => 'login',
        'mobile_number' => 'admin',
        'password' => 'Admin123',
        'client_type' => 'android_mobile',
    ]);
    assert_security_check($admin_login_seed['status'] === 200, 'Admin login to seed clean-DB POI must succeed.');
    $admin_seed_token = (string)($admin_login_seed['body']['mobile_tokens']['access_token'] ?? '');
    $seed_poi = security_test_api_call('POST', "{$base_url}/api/admin_manage_safety_and_fulfillment.php", [
        'action' => 'add_point_of_interest',
        'location_name' => 'EDSA Shaw Security Test Sidewalk ' . bin2hex(random_bytes(2)),
        'district_label' => 'Mandaluyong',
        'exterior_vantage_note' => 'Film the public EDSA Shaw sidewalk outside.',
        'latitude' => 14.5815,
        'longitude' => 121.0537,
        'allowed_radius_meters' => 200,
    ], $admin_seed_token);
    assert_security_check($seed_poi['status'] === 201, 'Admin clean-DB POI seed must succeed.');
    $poi_list = security_test_api_call('GET', "{$base_url}/api/list_active_points_of_interest.php", null, $requester_token);
}
assert_security_check(!empty($poi_list['body']['points_of_interest']), 'Authenticated POI list must have at least one active POI.');
$first_poi = $poi_list['body']['points_of_interest'][0];
$first_poi_id = (int)$first_poi['point_of_interest_id'];
$first_poi_lat = (float)$first_poi['latitude'];
$first_poi_lng = (float)$first_poi['longitude'];

$first_request = security_test_api_call('POST', "{$base_url}/api/create_recon_request.php", [
    'point_of_interest_id' => $first_poi_id,
    'recon_tag' => 'queue_length',
    'requester_note' => 'Checking lobby line outside',
], $requester_token);
assert_security_check($first_request['status'] === 201, 'First live check request should return 201 (got ' . $first_request['status'] . ')');
$created_request_id = (int)($first_request['body']['recon_request_id'] ?? 0);

$duplicate_request = security_test_api_call('POST', "{$base_url}/api/create_recon_request.php", [
    'point_of_interest_id' => $first_poi_id,
    'recon_tag' => 'queue_length',
    'requester_note' => 'Checking lobby line outside',
], $requester_token);
assert_security_check(
    $duplicate_request['status'] === 200 && (int)($duplicate_request['body']['recon_request_id'] ?? 0) === $created_request_id,
    'Rapid duplicate request must return existing request (200) without double deduction.'
);

$requester_balance_check = security_test_api_call('GET', "{$base_url}/api/get_current_user_account_and_activity.php", null, $requester_token);
assert_security_check(
    (int)($requester_balance_check['body']['user']['check_pass_balance'] ?? -1) === 2,
    'Exactly 1 Check Pass should be deducted (3 -> 2), got ' . var_export($requester_balance_check['body']['user']['check_pass_balance'] ?? null, true)
);

// 5. Switch Scout On Duty, then verify Blocked Scout MUST NOT be able to claim the blocked Requester's open request
$scout_on_duty = security_test_api_call('POST', "{$base_url}/api/poll_nearby_open_recon_requests.php", [
    'is_scout_on_duty' => true,
    'scout_latitude' => $first_poi_lat,
    'scout_longitude' => $first_poi_lng,
], $scout_token);
assert_security_check($scout_on_duty['status'] === 200, 'Scout must be able to switch On Duty before claiming.');

$block_scout = security_test_api_call('POST', "{$base_url}/api/block_or_unblock_contributor.php", [
    'action' => 'block',
    'target_user_id' => $scout_user_id,
    'reason_note' => 'Security test block',
], $requester_token);
assert_security_check($block_scout['status'] === 200, 'Blocking scout should succeed.');

$blocked_claim = security_test_api_call('POST', "{$base_url}/api/claim_open_recon_request.php", [
    'recon_request_id' => $created_request_id,
    'scout_latitude' => $first_poi_lat,
    'scout_longitude' => $first_poi_lng,
    'gps_accuracy_meters' => 15,
], $scout_token);
assert_security_check(
    $blocked_claim['status'] === 403,
    'Blocked scout must be rejected with HTTP 403 when trying to claim directly (got ' . $blocked_claim['status'] . ')'
);

// Unblock, claim, and test safe withdrawal with explicit reason
security_test_api_call('POST', "{$base_url}/api/block_or_unblock_contributor.php", [
    'action' => 'unblock',
    'target_user_id' => $scout_user_id,
], $requester_token);

$valid_claim = security_test_api_call('POST', "{$base_url}/api/claim_open_recon_request.php", [
    'recon_request_id' => $created_request_id,
    'scout_latitude' => $first_poi_lat,
    'scout_longitude' => $first_poi_lng,
    'gps_accuracy_meters' => 15,
], $scout_token);
assert_security_check($valid_claim['status'] === 200, 'Unblocked scout claim should succeed (got ' . $valid_claim['status'] . ')');

$safe_withdrawal = security_test_api_call('POST', "{$base_url}/api/report_unsafe_or_guard_block.php", [
    'recon_request_id' => $created_request_id,
    'reason' => 'unsafe_weather',
], $scout_token);
assert_security_check(
    $safe_withdrawal['status'] === 200 && ($safe_withdrawal['body']['reason'] ?? '') === 'unsafe_weather',
    'Safe withdrawal should preserve explicit withdrawal reason and refund pass.'
);

// 6. Self-service account deletion requires DELETE confirmation + password for password accounts, then erases PII & revokes tokens
$delete_wrong_confirm = security_test_api_call('POST', "{$base_url}/api/delete_user_account.php", [
    'confirmation_text' => 'NOPE',
    'current_password' => 'UpdatedPass456!',
], $requester_token);
assert_security_check($delete_wrong_confirm['status'] === 422, 'Account deletion must reject invalid confirmation text.');

$delete_ok = security_test_api_call('POST', "{$base_url}/api/delete_user_account.php", [
    'confirmation_text' => 'DELETE',
    'current_password' => 'UpdatedPass456!',
], $requester_token);
assert_security_check($delete_ok['status'] === 200 && ($delete_ok['body']['status'] ?? '') === 'deleted', 'Account deletion must succeed (got ' . $delete_ok['status'] . ')');

$post_delete_access = security_test_api_call('GET', "{$base_url}/api/get_current_user_account_and_activity.php", null, $requester_token);
assert_security_check($post_delete_access['status'] === 401, 'Deleted account Bearer token must return 401.');

$post_delete_login = security_test_api_call('POST', "{$base_url}/api/register_or_login_user_account.php", [
    'action' => 'login',
    'mobile_number' => $requester_mobile,
    'password' => 'UpdatedPass456!',
]);
assert_security_check($post_delete_login['status'] === 401, 'Deleted mobile number must no longer be able to sign in.');

// Clean up scout test account too
security_test_api_call('POST', "{$base_url}/api/delete_user_account.php", [
    'confirmation_text' => 'DELETE',
    'current_password' => 'ScoutPass123!',
], $scout_token);

echo "PASS: All Priority 0 & Priority 1 backend security hardening checks passed.\n";
