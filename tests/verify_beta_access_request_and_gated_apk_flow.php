<?php
declare(strict_types=1);

$server_base_url = rtrim($argv[1] ?? 'http://127.0.0.1:8080', '/');
$database_file_path = dirname(__DIR__) . '/private_storage/micro_recon_database.sqlite';

function assert_beta_check(bool $condition, string $label): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}

function beta_http_call(
    string $url,
    string $method,
    string $cookie_file,
    ?array $json_payload = null,
    string $csrf_token = '',
    bool $follow_redirects = false
): array {
    $curl = curl_init($url);
    $headers = ['Accept: application/json'];
    if ($csrf_token !== '') {
        $headers[] = 'X-PCPH-CSRF-Token: ' . $csrf_token;
    }
    if ($json_payload !== null) {
        $headers[] = 'Content-Type: application/json';
    }
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => $follow_redirects,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_COOKIEJAR => $cookie_file,
        CURLOPT_COOKIEFILE => $cookie_file,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 15,
    ]);
    if ($json_payload !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($json_payload));
    }
    $raw_response = (string)curl_exec($curl);
    $status_code = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $header_size = (int)curl_getinfo($curl, CURLINFO_HEADER_SIZE);
    $redirect_url = (string)curl_getinfo($curl, CURLINFO_REDIRECT_URL);
    curl_close($curl);

    $body_text = substr($raw_response, $header_size);
    $decoded = json_decode($body_text, true);

    return [
        'status' => $status_code,
        'body' => is_array($decoded) ? $decoded : ['raw' => $body_text],
        'redirect_url' => $redirect_url,
    ];
}

$admin_cookie = tempnam(sys_get_temp_dir(), 'pcph_beta_admin_');
$tester_cookie = tempnam(sys_get_temp_dir(), 'pcph_beta_tester_');
$test_mobile = '0997' . str_pad((string)random_int(1000000, 9999999), 7, '0', STR_PAD_LEFT);
$test_email = 'tester.' . substr($test_mobile, -5) . '@example.com';

$db = new PDO('sqlite:' . $database_file_path);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$previous_invite_setting = $db->query("SELECT setting_value FROM system_safety_settings WHERE setting_key = 'is_invite_only_beta_enabled'")->fetchColumn();
$previous_apk_url = $db->query("SELECT setting_value FROM system_safety_settings WHERE setting_key = 'beta_apk_download_url'")->fetchColumn();

try {
    // 1. Admin signs in and enables invite-only closed beta + configures test HTTPS APK URL
    $admin_login = beta_http_call($server_base_url . '/api/register_or_login_user_account.php', 'POST', $admin_cookie, [
        'action' => 'login',
        'mobile_number' => 'admin',
        'password' => 'Admin123',
    ]);
    assert_beta_check($admin_login['status'] === 200, 'Admin signs in cleanly');

    $admin_account = beta_http_call($server_base_url . '/api/get_current_user_account_and_activity.php', 'GET', $admin_cookie);
    $admin_csrf = (string)($admin_account['body']['csrf_token'] ?? '');
    assert_beta_check($admin_csrf !== '', 'Admin CSRF token retrieved');

    $save_settings = beta_http_call($server_base_url . '/api/admin_manage_safety_and_fulfillment.php', 'POST', $admin_cookie, [
        'action' => 'save_beta_access_and_apk_settings',
        'is_invite_only_beta_enabled' => true,
        'apk_download_url' => 'https://github.com/example/pacheck-ph/releases/download/v1.0.0-beta/pacheck-ph-beta.apk',
        'apk_version_label' => '1.0.0-beta',
        'beta_contact_email' => 'support@pacheck.ph',
        'apk_sha256_checksum' => '',
    ], $admin_csrf);
    assert_beta_check($save_settings['status'] === 200, 'Admin enables invite-only beta and HTTPS APK URL');

    // 2. Unapproved user cannot download APK or self-register or request signup OTP
    $guest_apk = beta_http_call($server_base_url . '/api/download_approved_beta_apk.php', 'GET', $tester_cookie);
    assert_beta_check($guest_apk['status'] === 403, 'Unauthenticated guest is blocked from downloading APK (403)');

    $guest_status = beta_http_call($server_base_url . '/api/get_current_user_account_and_activity.php', 'GET', $tester_cookie);
    assert_beta_check(
        ($guest_status['body']['beta_access_config']['is_invite_only_beta_enabled'] ?? false) === true,
        'Guest API reports closed beta enabled without leaking raw APK URL'
    );
    assert_beta_check(
        !array_key_exists('apk_download_url', $guest_status['body']['beta_access_config'] ?? []),
        'Raw external APK URL is never leaked to unauthenticated clients'
    );

    $blocked_reg = beta_http_call($server_base_url . '/api/register_or_login_user_account.php', 'POST', $tester_cookie, [
        'action' => 'register',
        'display_name' => 'Unapproved Tester',
        'mobile_number' => $test_mobile,
        'password' => 'TesterPass123!',
    ]);
    assert_beta_check($blocked_reg['status'] === 403, 'Unapproved mobile number is blocked from registering (403)');

    $blocked_otp = beta_http_call($server_base_url . '/api/request_sms_otp.php', 'POST', $tester_cookie, [
        'mobile_number' => $test_mobile,
    ]);
    assert_beta_check($blocked_otp['status'] === 403, 'Unapproved mobile number is blocked from requesting signup OTP (403)');

    // 3. Tester submits Beta Access Request (consent required)
    $no_consent_req = beta_http_call($server_base_url . '/api/submit_beta_access_request.php', 'POST', $tester_cookie, [
        'requester_name' => 'Close Friend Tester',
        'mobile_number' => $test_mobile,
        'email_address' => $test_email,
        'request_note' => 'Testing on Pixel',
        'privacy_consent_accepted' => false,
    ]);
    assert_beta_check($no_consent_req['status'] === 422, 'Beta access request without RA 10173 consent is rejected (422)');

    $valid_req = beta_http_call($server_base_url . '/api/submit_beta_access_request.php', 'POST', $tester_cookie, [
        'requester_name' => 'Close Friend Tester',
        'mobile_number' => $test_mobile,
        'email_address' => $test_email,
        'request_note' => 'Testing on Pixel',
        'privacy_consent_accepted' => true,
    ]);
    assert_beta_check($valid_req['status'] === 201, 'Valid beta access request succeeds (201)');
    $created_request_id = (int)($valid_req['body']['request_id'] ?? 0);
    assert_beta_check($created_request_id > 0, 'Created request_id returned');

    // 4. Admin sees pending request in dashboard and approves it
    $dashboard = beta_http_call($server_base_url . '/api/get_admin_dashboard_overview_and_logs.php', 'GET', $admin_cookie);
    assert_beta_check($dashboard['status'] === 200, 'Admin dashboard loads');
    assert_beta_check(
        (int)($dashboard['body']['overview_metrics']['pending_beta_access_request_count'] ?? 0) >= 1,
        'Admin dashboard reports pending beta access request count'
    );

    $approve_res = beta_http_call($server_base_url . '/api/admin_manage_safety_and_fulfillment.php', 'POST', $admin_cookie, [
        'action' => 'review_beta_access_request',
        'request_id' => $created_request_id,
        'decision' => 'approve',
    ], $admin_csrf);
    assert_beta_check($approve_res['status'] === 200, 'Admin approves beta access request');
    $apk_download_path = (string)($approve_res['body']['apk_download_path'] ?? '');
    assert_beta_check(str_starts_with($apk_download_path, '/api/download_approved_beta_apk.php?token='), 'Private APK download token path returned');

    // 5. Approved tester can verify & download APK via gated token AND can now register
    $token_apk_check = beta_http_call($server_base_url . $apk_download_path . '&format=json', 'GET', $tester_cookie);
    assert_beta_check(
        $token_apk_check['status'] === 200 && ($token_apk_check['body']['authorized'] ?? false) === true,
        'Approved token authorizes APK download metadata check'
    );

    $token_apk_redirect = beta_http_call($server_base_url . $apk_download_path, 'GET', $tester_cookie);
    assert_beta_check(
        $token_apk_redirect['status'] === 302 && str_contains($token_apk_redirect['redirect_url'], 'pacheck-ph-beta.apk'),
        'Approved token cleanly redirects to configured HTTPS APK URL (302)'
    );

    $approved_reg = beta_http_call($server_base_url . '/api/register_or_login_user_account.php', 'POST', $tester_cookie, [
        'action' => 'register',
        'display_name' => 'Close Friend Tester',
        'mobile_number' => $test_mobile,
        'password' => 'TesterPass123!',
        'terms_accepted' => true,
        'privacy_acknowledged' => true,
    ]);
    assert_beta_check($approved_reg['status'] === 201, 'Approved mobile number can now create account (201)');

    // 6. Signed-in user can download APK without a separate token
    $session_apk_check = beta_http_call($server_base_url . '/api/download_approved_beta_apk.php?format=json', 'GET', $tester_cookie);
    assert_beta_check(
        $session_apk_check['status'] === 200 && ($session_apk_check['body']['authorized_mode'] ?? '') === 'signed_in_user',
        'Signed-in approved tester can download APK via session'
    );

    // 7. Revoking access invalidates the private APK token immediately
    $revoke_res = beta_http_call($server_base_url . '/api/admin_manage_safety_and_fulfillment.php', 'POST', $admin_cookie, [
        'action' => 'review_beta_access_request',
        'request_id' => $created_request_id,
        'decision' => 'revoke',
    ], $admin_csrf);
    assert_beta_check($revoke_res['status'] === 200, 'Admin revokes beta request');

    $revoked_token_check = beta_http_call($server_base_url . $apk_download_path . '&format=json', 'GET', $tester_cookie);
    assert_beta_check($revoked_token_check['status'] === 403, 'Revoked APK token is immediately rejected (403)');

    echo "ALL BETA ACCESS & GATED APK CHECKS PASSED.\n";
} finally {
    // Clean up test user, test request, and restore previous settings so local dev state stays clean
    $db->prepare('DELETE FROM account_activity_ledger WHERE user_id IN (SELECT user_id FROM user_accounts WHERE mobile_number = :mobile)')->execute([':mobile' => $test_mobile]);
    $db->prepare('DELETE FROM user_accounts WHERE mobile_number = :mobile')->execute([':mobile' => $test_mobile]);
    $db->prepare('DELETE FROM beta_access_requests WHERE mobile_number = :mobile')->execute([':mobile' => $test_mobile]);

    if ($previous_invite_setting === false) {
        $db->exec("DELETE FROM system_safety_settings WHERE setting_key = 'is_invite_only_beta_enabled'");
    } else {
        $db->prepare("UPDATE system_safety_settings SET setting_value = :v WHERE setting_key = 'is_invite_only_beta_enabled'")
            ->execute([':v' => (string)$previous_invite_setting]);
    }
    if ($previous_apk_url === false) {
        $db->exec("DELETE FROM system_safety_settings WHERE setting_key = 'beta_apk_download_url'");
    } else {
        $db->prepare("UPDATE system_safety_settings SET setting_value = :v WHERE setting_key = 'beta_apk_download_url'")
            ->execute([':v' => (string)$previous_apk_url]);
    }

    @unlink($admin_cookie);
    @unlink($tester_cookie);
}
