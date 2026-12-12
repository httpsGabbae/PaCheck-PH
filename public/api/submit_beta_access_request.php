<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response(['error' => 'Use POST to submit a beta access request.'], 405);
}

require_valid_csrf_and_origin_for_post(true, false);
ensure_extended_platform_tables_and_columns($database_connection);

$request_data = read_json_request_body();
$requester_name = trim((string)($request_data['requester_name'] ?? ''));
$raw_mobile_digits = preg_replace('/\D+/', '', trim((string)($request_data['mobile_number'] ?? '')));
if (str_starts_with($raw_mobile_digits, '639') && strlen($raw_mobile_digits) === 12) {
    $mobile_number = '0' . substr($raw_mobile_digits, 2);
} else {
    $mobile_number = $raw_mobile_digits;
}
$email_address = strtolower(trim((string)($request_data['email_address'] ?? '')));
$request_note = trim((string)($request_data['request_note'] ?? ''));
$privacy_consent_accepted = ($request_data['privacy_consent_accepted'] ?? false) === true;

if (mb_strlen($requester_name) < 2 || mb_strlen($requester_name) > 60) {
    send_json_response(['error' => 'Enter your name (2 to 60 characters).'], 422);
}
if (!preg_match('/^09\d{9}$/', $mobile_number)) {
    send_json_response(['error' => 'Enter a valid 11-digit Philippine mobile number starting with 09.'], 422);
}
if ($email_address === '' || strlen($email_address) > 120 || filter_var($email_address, FILTER_VALIDATE_EMAIL) === false) {
    send_json_response(['error' => 'Enter a valid email address so we can send your approval and Android APK link.'], 422);
}
if (mb_strlen($request_note) > 240) {
    send_json_response(['error' => 'Keep your note under 240 characters.'], 422);
}
if (!$privacy_consent_accepted) {
    send_json_response(['error' => 'Please confirm the privacy notice consent checkbox before submitting your request.'], 422);
}

$client_ip_address = get_client_ip_address();
if (!is_local_development_environment()) {
    enforce_sqlite_rate_limit(
        $database_connection,
        'beta_access_req_ip:' . $client_ip_address,
        5,
        3600,
        'Too many access requests from this network. Please try again later.'
    );
}

$existing_account_query = $database_connection->prepare('SELECT user_id FROM user_accounts WHERE mobile_number = :mobile_number LIMIT 1');
$existing_account_query->execute([':mobile_number' => $mobile_number]);
if ($existing_account_query->fetch()) {
    send_json_response([
        'error' => 'This mobile number already has a PaCheck PH account. Sign in to access the map and Android APK.',
    ], 409);
}

$existing_request_query = $database_connection->prepare("
    SELECT request_id, request_status
    FROM beta_access_requests
    WHERE mobile_number = :mobile_number AND request_status IN ('pending', 'approved')
    ORDER BY request_id DESC
    LIMIT 1
");
$existing_request_query->execute([':mobile_number' => $mobile_number]);
$existing_request = $existing_request_query->fetch();
if ($existing_request) {
    if ((string)$existing_request['request_status'] === 'approved') {
        send_json_response([
            'error' => 'This mobile number is already approved! Use Create account in Sign in to finish setting up your password.',
        ], 409);
    }
    send_json_response([
        'error' => 'An access request for this mobile number is already pending review. We will contact you once approved.',
    ], 409);
}

$current_manila_time = date('Y-m-d H:i:s');
$insert_request = $database_connection->prepare("
    INSERT INTO beta_access_requests
        (requester_name, mobile_number, email_address, request_note, privacy_consent_accepted, request_status, client_ip_address, created_at)
    VALUES
        (:requester_name, :mobile_number, :email_address, :request_note, 1, 'pending', :client_ip_address, :created_at)
");
$insert_request->execute([
    ':requester_name' => $requester_name,
    ':mobile_number' => $mobile_number,
    ':email_address' => $email_address,
    ':request_note' => $request_note !== '' ? $request_note : null,
    ':client_ip_address' => $client_ip_address,
    ':created_at' => $current_manila_time,
]);
$new_request_id = (int)$database_connection->lastInsertId();

record_system_error_or_event_log(
    $database_connection,
    'info',
    'beta_access',
    "New beta access & APK request #{$new_request_id} queued for review",
    'pii_redacted_see_beta_access_requests'
);

send_json_response([
    'status' => 'pending_review',
    'request_id' => $new_request_id,
    'message' => 'Request received! Once approved, you will receive your Android APK download link and can create your account with this mobile number.',
], 201);
