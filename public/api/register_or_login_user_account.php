<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response(['error' => 'Use POST for authentication requests.'], 405);
}

$request_data = read_json_request_body();
$auth_action = trim((string)($request_data['action'] ?? 'login'));

if ($auth_action === 'logout') {
    $resolved_user_id = resolve_authenticated_user_id_from_session_or_bearer($database_connection);
    require_valid_csrf_and_origin_for_post(true, isset($_SESSION['authenticated_user_id']) && ($GLOBALS['pcph_request_auth_mode'] ?? '') !== 'bearer');
    revoke_active_mobile_auth_token($database_connection);
    $push_token_to_clear = trim((string)($request_data['fcm_registration_token'] ?? ''));
    if ($resolved_user_id !== null && $push_token_to_clear !== '') {
        ensure_mobile_support_tables_exist($database_connection);
        $database_connection->prepare('DELETE FROM mobile_push_tokens WHERE user_id = :user_id AND fcm_registration_token = :token')
            ->execute([':user_id' => $resolved_user_id, ':token' => $push_token_to_clear]);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION = [];
        session_destroy();
    }
    send_json_response(['status' => 'signed_out']);
}

$client_type = trim((string)($request_data['client_type'] ?? 'web'));
$device_label = trim((string)($request_data['device_label'] ?? 'Android'));
$should_issue_mobile_tokens = ($client_type === 'android_mobile');

require_valid_csrf_and_origin_for_post(true, false);

$raw_login_identifier = trim((string)($request_data['mobile_number'] ?? ''));
$digits_only_identifier = preg_replace('/\D+/', '', $raw_login_identifier);
$is_mobile_number_format = preg_match('/^09\d{9}$/', $digits_only_identifier) === 1
    && preg_match('/^[0-9\s\-()+]+$/', $raw_login_identifier) === 1;
$normalized_lowercase_identifier = strtolower($raw_login_identifier);
$is_fixed_admin_login = ($auth_action === 'login' && $normalized_lowercase_identifier === 'admin');
$is_username_login = (
    $auth_action === 'login'
    && !$is_mobile_number_format
    && preg_match('/^[a-z][a-z0-9._-]{2,31}$/', $normalized_lowercase_identifier) === 1
);

if ($is_fixed_admin_login) {
    $mobile_number = 'admin';
} elseif ($is_mobile_number_format) {
    $mobile_number = $digits_only_identifier;
} elseif ($is_username_login) {
    $mobile_number = $normalized_lowercase_identifier;
} else {
    $mobile_number = $digits_only_identifier;
}

$raw_password = (string)($request_data['password'] ?? '');
$device_fingerprint = substr(preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($request_data['device_fingerprint'] ?? '')), 0, 64);

if ($auth_action === 'register' && !$is_mobile_number_format) {
    send_json_response(['error' => 'Enter a valid 11-digit Philippine mobile number starting with 09.'], 422);
}
if ($auth_action !== 'register' && !$is_fixed_admin_login && !$is_mobile_number_format && !$is_username_login) {
    send_json_response(['error' => 'Enter a valid 11-digit Philippine mobile number (09XXXXXXXXX) or username.'], 422);
}

if (strlen($raw_password) < 6 || strlen($raw_password) > 72) {
    send_json_response(['error' => 'Password must be between 6 and 72 characters long.'], 422);
}

$current_manila_time = date('Y-m-d H:i:s');
$client_ip_address = get_client_ip_address();

if ($auth_action === 'register') {
    if (!is_local_development_environment()) {
        enforce_sqlite_rate_limit(
            $database_connection,
            'register_ip:' . $client_ip_address,
            6,
            3600,
            'Too many account registrations from this network. Please try again later.'
        );
    }

    $display_name = trim((string)($request_data['display_name'] ?? ''));
    if (strlen($display_name) < 2 || strlen($display_name) > 60) {
        send_json_response(['error' => 'Display name must be between 2 and 60 characters.'], 422);
    }

    $existing_user_query = $database_connection->prepare('SELECT user_id FROM user_accounts WHERE mobile_number = :mobile_number');
    $existing_user_query->execute([':mobile_number' => $mobile_number]);
    if ($existing_user_query->fetch()) {
        send_json_response(['error' => 'That mobile number is already registered. Sign in instead.'], 409);
    }

    if (
        is_invite_only_beta_gate_enabled($database_connection)
        && !is_mobile_number_approved_for_beta_access($database_connection, $mobile_number)
    ) {
        send_json_response([
            'error' => 'PaCheck PH is in closed beta. Use Request access on the website so the developer can approve your mobile number first.',
        ], 403);
    }

    $resolved_legal_acceptance = validate_and_resolve_legal_acceptance_payload($database_connection, $request_data);
    $optional_consents_input = is_array($request_data['optional_consents'] ?? null)
        ? $request_data['optional_consents']
        : [];
    $coarse_heat_opted_in = ($optional_consents_input['coarse_heat_presence'] ?? false) === true;

    // Phase-1 Zero-Money Beta grants 3 free non-withdrawable Check Passes on signup.
    $starting_beta_passes = 3;
    $database_connection->exec('BEGIN IMMEDIATE');
    try {
        $insert_user_query = $database_connection->prepare("
            INSERT INTO user_accounts
                (mobile_number, password_hash, display_name, check_pass_balance, earned_reward_points, share_coarse_heat_presence, last_ip_address, device_fingerprint_hash, created_at)
            VALUES
                (:mobile_number, :password_hash, :display_name, :starting_passes, 0, :share_heat, :ip_address, :device_hash, :created_at)
        ");
        $insert_user_query->execute([
            ':mobile_number' => $mobile_number,
            ':password_hash' => password_hash($raw_password, PASSWORD_DEFAULT),
            ':display_name' => $display_name,
            ':starting_passes' => $starting_beta_passes,
            ':share_heat' => $coarse_heat_opted_in ? 1 : 0,
            ':ip_address' => $client_ip_address,
            ':device_hash' => $device_fingerprint !== '' ? hash('sha256', $device_fingerprint) : null,
            ':created_at' => $current_manila_time,
        ]);

        $new_user_id = (int)$database_connection->lastInsertId();
        $insert_beta_ledger = $database_connection->prepare("
            INSERT INTO account_activity_ledger (user_id, bucket_type, entry_type, amount_delta, created_at)
            VALUES (:user_id, 'check_pass', 'beta_grant', :amount_delta, :created_at)
        ");
        $insert_beta_ledger->execute([
            ':user_id' => $new_user_id,
            ':amount_delta' => $starting_beta_passes,
            ':created_at' => $current_manila_time,
        ]);

        record_user_legal_agreement(
            $database_connection,
            $new_user_id,
            $resolved_legal_acceptance['terms_version_id'],
            $resolved_legal_acceptance['privacy_version_id'],
            'registration_checkbox',
            $should_issue_mobile_tokens ? 'android_mobile' : 'web',
            $current_manila_time
        );
        record_user_optional_consent_change(
            $database_connection,
            $new_user_id,
            'coarse_heat_presence',
            $coarse_heat_opted_in ? 'granted' : 'declined',
            $resolved_legal_acceptance['privacy_version'],
            $current_manila_time
        );
        $database_connection->exec('COMMIT');
    } catch (Throwable $registration_error) {
        $database_connection->exec('ROLLBACK');
        send_json_response(['error' => 'That mobile number is already registered or could not be saved.'], 409);
    }

    session_regenerate_id(true);
    $_SESSION['authenticated_user_id'] = $new_user_id;
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    $register_payload = [
        'status' => 'registered',
        'user_id' => $new_user_id,
        'display_name' => $display_name,
        'check_pass_balance' => $starting_beta_passes,
        'earned_reward_points' => 0,
        'csrf_token' => $_SESSION['csrf_token'],
    ];
    if ($should_issue_mobile_tokens) {
        $register_payload['mobile_tokens'] = issue_mobile_access_and_refresh_tokens(
            $database_connection,
            $new_user_id,
            $device_label
        );
    }
    send_json_response($register_payload, 201);
}

$failed_login_account_bucket = 'login_fail_acct:' . $mobile_number;
$failed_login_ip_bucket = 'login_fail_ip:' . $client_ip_address;
if (
    check_sqlite_rate_limit_exceeded($database_connection, $failed_login_account_bucket, 6, 300)
    || check_sqlite_rate_limit_exceeded($database_connection, $failed_login_ip_bucket, 20, 300)
) {
    header('Retry-After: 60');
    send_json_response(['error' => 'Too many failed sign-in attempts. Wait a few minutes before trying again.'], 429);
}

$lookup_user_query = $database_connection->prepare("
    SELECT user_id, mobile_number, password_hash, display_name, check_pass_balance,
           earned_reward_points, is_account_suspended, is_admin
    FROM user_accounts
    WHERE mobile_number = :mobile_number
");
$lookup_user_query->execute([':mobile_number' => $mobile_number]);
$matched_user = $lookup_user_query->fetch();

if (!$matched_user || !password_verify($raw_password, (string)$matched_user['password_hash'])) {
    record_sqlite_rate_limit_event($database_connection, $failed_login_account_bucket, 300);
    record_sqlite_rate_limit_event($database_connection, $failed_login_ip_bucket, 300);
    send_json_response(['error' => 'Incorrect mobile number, username, or password.'], 401);
}
if ((int)$matched_user['is_account_suspended'] === 1) {
    send_json_response(['error' => 'This account is suspended pending a safety review.'], 403);
}

$update_login_metadata = $database_connection->prepare("
    UPDATE user_accounts
    SET last_ip_address = :ip_address,
        device_fingerprint_hash = COALESCE(:device_hash, device_fingerprint_hash)
    WHERE user_id = :user_id
");
$update_login_metadata->execute([
    ':ip_address' => $client_ip_address,
    ':device_hash' => $device_fingerprint !== '' ? hash('sha256', $device_fingerprint) : null,
    ':user_id' => (int)$matched_user['user_id'],
]);

session_regenerate_id(true);
$_SESSION['authenticated_user_id'] = (int)$matched_user['user_id'];
$_SESSION['csrf_token'] = bin2hex(random_bytes(32));

$login_payload = [
    'status' => 'signed_in',
    'user_id' => (int)$matched_user['user_id'],
    'display_name' => $matched_user['display_name'],
    'check_pass_balance' => (int)$matched_user['check_pass_balance'],
    'earned_reward_points' => (int)$matched_user['earned_reward_points'],
    'is_admin' => (int)$matched_user['is_admin'] === 1,
    'csrf_token' => $_SESSION['csrf_token'],
];
if ($should_issue_mobile_tokens) {
    $login_payload['mobile_tokens'] = issue_mobile_access_and_refresh_tokens(
        $database_connection,
        (int)$matched_user['user_id'],
        $device_label
    );
}
send_json_response($login_payload);
