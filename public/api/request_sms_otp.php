<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response(['error' => 'Use POST to request an SMS verification code.'], 405);
}

require_valid_csrf_and_origin_for_post(true, false);
ensure_mobile_support_tables_exist($database_connection);

$request_data = read_json_request_body();
$raw_mobile_digits = preg_replace('/\D+/', '', trim((string)($request_data['mobile_number'] ?? '')));
if (str_starts_with($raw_mobile_digits, '639') && strlen($raw_mobile_digits) === 12) {
    $normalized_local_mobile = '0' . substr($raw_mobile_digits, 2);
} else {
    $normalized_local_mobile = $raw_mobile_digits;
}

if (!preg_match('/^09\d{9}$/', $normalized_local_mobile)) {
    send_json_response(['error' => 'Enter a valid 11-digit Philippine mobile number starting with 09.'], 422);
}

$api_config = load_external_api_keys_config();
$integrity_token = trim((string)($request_data['play_integrity_token'] ?? ''));
$integrity_check = verify_play_integrity_token_if_enabled($integrity_token, $api_config, $normalized_local_mobile);
if (empty($integrity_check['allowed'])) {
    send_json_response(['error' => (string)($integrity_check['error'] ?? 'Device verification failed.')], 403);
}

$client_ip_address = get_client_ip_address();
enforce_sqlite_rate_limit(
    $database_connection,
    'otp_mobile_60s:' . $normalized_local_mobile,
    1,
    60,
    'Please wait 60 seconds before requesting another verification code.'
);
enforce_sqlite_rate_limit(
    $database_connection,
    'otp_mobile_1h:' . $normalized_local_mobile,
    3,
    3600,
    'Too many verification codes requested for this number. Try again in an hour.'
);
if (!is_local_development_environment()) {
    enforce_sqlite_rate_limit(
        $database_connection,
        'otp_ip_1h:' . $client_ip_address,
        5,
        3600,
        'Too many verification requests from this network. Please try again later.'
    );
}

$existing_user_query = $database_connection->prepare('SELECT user_id, is_account_suspended, is_admin FROM user_accounts WHERE mobile_number = :mobile_number');
$existing_user_query->execute([':mobile_number' => $normalized_local_mobile]);
$existing_user = $existing_user_query->fetch();
if ($existing_user && (int)$existing_user['is_account_suspended'] === 1) {
    send_json_response(['error' => 'This account is suspended pending a safety review.'], 403);
}
if ($existing_user && (int)$existing_user['is_admin'] === 1) {
    send_json_response(['error' => 'Administrator accounts must sign in using a password on the web console.'], 403);
}
if (
    !$existing_user
    && is_invite_only_beta_gate_enabled($database_connection)
    && !is_mobile_number_approved_for_beta_access($database_connection, $normalized_local_mobile)
) {
    send_json_response([
        'error' => 'PaCheck PH is in closed beta. Request access on the website so your mobile number can be approved first.',
    ], 403);
}

$challenge_purpose = $existing_user ? 'login' : 'register';
$six_digit_otp_code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
$current_manila_time = date('Y-m-d H:i:s');
$otp_expires_at = date('Y-m-d H:i:s', time() + 300);

$semaphore_api_key = (string)($api_config['semaphore_api_key'] ?? '');
$semaphore_sender_name = (string)($api_config['semaphore_sender_name'] ?? 'PaCheckPH');
// Never accept client-supplied SMS Retriever hashes so a rogue app cannot hijack SMS autofill delivery.
$android_sms_retriever_hash = trim((string)($api_config['android_sms_retriever_hash'] ?? ''));
$clean_sms_hash = preg_replace('/[^A-Za-z0-9+\/=]/', '', $android_sms_retriever_hash);
if (strlen($clean_sms_hash) > 16) {
    $clean_sms_hash = substr($clean_sms_hash, 0, 16);
}

// Keep SMS strictly free of URLs so Philippine telcos do not filter the verification code.
$sms_message_body = "Your PaCheck PH verification code is {$six_digit_otp_code}. Valid for 5 mins. Never share this code.";
if ($clean_sms_hash !== '') {
    $sms_message_body .= "\n{$clean_sms_hash}";
}

$delivery_mode = 'semaphore_sms';
if ($semaphore_api_key !== '') {
    $e164_philippines_number = '+63' . substr($normalized_local_mobile, 1);
    $semaphore_payload = [
        'apikey' => $semaphore_api_key,
        'number' => $e164_philippines_number,
        'message' => $sms_message_body,
        'code' => $six_digit_otp_code,
    ];
    if ($semaphore_sender_name !== '') {
        $semaphore_payload['sendername'] = $semaphore_sender_name;
    }

    $curl_handle = curl_init('https://api.semaphore.co/api/v4/otp');
    configure_verified_https_curl($curl_handle, 8);
    curl_setopt($curl_handle, CURLOPT_POST, true);
    curl_setopt($curl_handle, CURLOPT_POSTFIELDS, http_build_query($semaphore_payload));
    $gateway_response = curl_exec($curl_handle);
    $gateway_status = (int)curl_getinfo($curl_handle, CURLINFO_HTTP_CODE);
    curl_close($curl_handle);

    if ($gateway_response === false || $gateway_status < 200 || $gateway_status >= 300) {
        send_json_response(['error' => 'Could not deliver SMS verification code right now. Try again shortly.'], 503);
    }
} elseif (is_local_development_environment()) {
    $delivery_mode = 'local_dev_preview';
} else {
    send_json_response(['error' => 'SMS sign-in is not configured yet. Please sign in using your password.'], 503);
}

$database_connection->prepare("
    UPDATE otp_verification_challenges
    SET consumed_at = :consumed_at
    WHERE mobile_number = :mobile_number AND consumed_at IS NULL
")->execute([
    ':consumed_at' => $current_manila_time,
    ':mobile_number' => $normalized_local_mobile,
]);

$insert_challenge_query = $database_connection->prepare("
    INSERT INTO otp_verification_challenges
        (mobile_number, purpose, otp_code_hash, attempt_count, expires_at, client_ip_address, created_at)
    VALUES
        (:mobile_number, :purpose, :otp_code_hash, 0, :expires_at, :client_ip_address, :created_at)
");
$insert_challenge_query->execute([
    ':mobile_number' => $normalized_local_mobile,
    ':purpose' => $challenge_purpose,
    ':otp_code_hash' => password_hash($six_digit_otp_code, PASSWORD_DEFAULT),
    ':expires_at' => $otp_expires_at,
    ':client_ip_address' => $client_ip_address,
    ':created_at' => $current_manila_time,
]);
$challenge_id = (int)$database_connection->lastInsertId();

$response_payload = [
    'status' => 'otp_sent',
    'challenge_id' => $challenge_id,
    'mobile_number' => $normalized_local_mobile,
    'account_exists' => (bool)$existing_user,
    'purpose' => $challenge_purpose,
    'expires_in_seconds' => 300,
    'resend_cooldown_seconds' => 60,
    'delivery_mode' => $delivery_mode,
];
if ($delivery_mode === 'local_dev_preview') {
    $response_payload['dev_preview_otp_code'] = $six_digit_otp_code;
}

send_json_response($response_payload, 201);
