<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response(['error' => 'Use POST to verify an SMS code.'], 405);
}

require_valid_csrf_and_origin_for_post(true, false);
ensure_mobile_support_tables_exist($database_connection);

$request_data = read_json_request_body();
$challenge_id = (int)($request_data['challenge_id'] ?? 0);
$raw_mobile_digits = preg_replace('/\D+/', '', trim((string)($request_data['mobile_number'] ?? '')));
if (str_starts_with($raw_mobile_digits, '639') && strlen($raw_mobile_digits) === 12) {
    $normalized_local_mobile = '0' . substr($raw_mobile_digits, 2);
} else {
    $normalized_local_mobile = $raw_mobile_digits;
}
$submitted_otp_code = preg_replace('/\D+/', '', trim((string)($request_data['otp_code'] ?? '')));
$display_name = trim((string)($request_data['display_name'] ?? ''));
$device_label = trim((string)($request_data['device_label'] ?? 'Android'));
$device_fingerprint = substr(preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($request_data['device_fingerprint'] ?? '')), 0, 64);

if ($challenge_id <= 0 || !preg_match('/^09\d{9}$/', $normalized_local_mobile) || !preg_match('/^\d{6}$/', $submitted_otp_code)) {
    send_json_response(['error' => 'Enter a valid 6-digit verification code and mobile number.'], 422);
}

$current_manila_time = date('Y-m-d H:i:s');
$client_ip_address = get_client_ip_address();
if (!is_local_development_environment()) {
    enforce_sqlite_rate_limit(
        $database_connection,
        'otp_verify_ip_10m:' . $client_ip_address,
        20,
        600,
        'Too many verification attempts from this network. Please wait a few minutes.'
    );
}

$database_connection->exec('BEGIN IMMEDIATE');
try {
    $challenge_query = $database_connection->prepare("
        SELECT challenge_id, mobile_number, purpose, otp_code_hash, attempt_count, expires_at, consumed_at
        FROM otp_verification_challenges
        WHERE challenge_id = :challenge_id AND mobile_number = :mobile_number
        LIMIT 1
    ");
    $challenge_query->execute([
        ':challenge_id' => $challenge_id,
        ':mobile_number' => $normalized_local_mobile,
    ]);
    $challenge_row = $challenge_query->fetch();

    if (!$challenge_row || !empty($challenge_row['consumed_at'])) {
        $database_connection->exec('ROLLBACK');
        send_json_response(['error' => 'Verification code is no longer active. Request a new code.'], 410);
    }

    if ((string)$challenge_row['expires_at'] < $current_manila_time) {
        $database_connection->exec('ROLLBACK');
        send_json_response(['error' => 'Verification code expired. Request a new 6-digit code.'], 410);
    }

    $current_attempts = (int)$challenge_row['attempt_count'];
    if ($current_attempts >= 5) {
        $database_connection->exec('ROLLBACK');
        send_json_response(['error' => 'Too many incorrect attempts. Request a fresh verification code.'], 429);
    }

    if (!password_verify($submitted_otp_code, (string)$challenge_row['otp_code_hash'])) {
        $increment_attempts = $database_connection->prepare("
            UPDATE otp_verification_challenges
            SET attempt_count = attempt_count + 1
            WHERE challenge_id = :challenge_id
        ");
        $increment_attempts->execute([':challenge_id' => $challenge_id]);
        $database_connection->exec('COMMIT');
        $remaining_attempts = max(0, 4 - $current_attempts);
        send_json_response([
            'error' => $remaining_attempts > 0
                ? "Incorrect verification code. {$remaining_attempts} attempt(s) left."
                : 'Too many incorrect attempts. Request a fresh verification code.',
        ], 401);
    }

    $existing_user_query = $database_connection->prepare("
        SELECT user_id, mobile_number, display_name, check_pass_balance,
               earned_reward_points, is_account_suspended, is_admin
        FROM user_accounts
        WHERE mobile_number = :mobile_number
        LIMIT 1
    ");
    $existing_user_query->execute([':mobile_number' => $normalized_local_mobile]);
    $matched_user = $existing_user_query->fetch();

    if (!$matched_user) {
        if (
            is_invite_only_beta_gate_enabled($database_connection)
            && !is_mobile_number_approved_for_beta_access($database_connection, $normalized_local_mobile)
        ) {
            $database_connection->exec('ROLLBACK');
            send_json_response([
                'error' => 'PaCheck PH is in closed beta. Ask for approval via Request access on the website first.',
            ], 403);
        }
        if (mb_strlen($display_name) < 2 || mb_strlen($display_name) > 60) {
            $database_connection->exec('ROLLBACK');
            send_json_response(['error' => 'Enter a display name (2 to 60 characters) to finish creating your account.'], 422);
        }

        $terms_accepted = ($request_data['terms_accepted'] ?? false) === true;
        $privacy_acknowledged = ($request_data['privacy_acknowledged'] ?? false) === true;
        if (!$terms_accepted || !$privacy_acknowledged) {
            $database_connection->exec('ROLLBACK');
            send_json_response([
                'error' => 'You must explicitly accept the Terms and Conditions and acknowledge the Privacy Policy to create an account.',
                'missing_legal_acceptance' => true,
            ], 422);
        }
        $active_legal = get_active_published_legal_versions($database_connection);
        $published_terms = $active_legal['terms'];
        $published_privacy = $active_legal['privacy'];
        if (!$published_terms || !$published_privacy) {
            $database_connection->exec('ROLLBACK');
            send_json_response(['error' => 'Published legal documents are temporarily unavailable.'], 503);
        }
        $optional_consents_input = is_array($request_data['optional_consents'] ?? null)
            ? $request_data['optional_consents']
            : [];
        $coarse_heat_opted_in = ($optional_consents_input['coarse_heat_presence'] ?? false) === true;

        $starting_beta_passes = 3;
        $random_unusable_password = bin2hex(random_bytes(24));
        $insert_user_query = $database_connection->prepare("
            INSERT INTO user_accounts
                (mobile_number, password_hash, display_name, check_pass_balance, earned_reward_points,
                 share_coarse_heat_presence, mobile_verified_at, last_ip_address, device_fingerprint_hash, created_at)
            VALUES
                (:mobile_number, :password_hash, :display_name, :starting_passes, 0,
                 :share_heat, :verified_at, :ip_address, :device_hash, :created_at)
        ");
        $insert_user_query->execute([
            ':mobile_number' => $normalized_local_mobile,
            ':password_hash' => password_hash($random_unusable_password, PASSWORD_DEFAULT),
            ':display_name' => $display_name,
            ':starting_passes' => $starting_beta_passes,
            ':share_heat' => $coarse_heat_opted_in ? 1 : 0,
            ':verified_at' => $current_manila_time,
            ':ip_address' => $client_ip_address,
            ':device_hash' => $device_fingerprint !== '' ? hash('sha256', $device_fingerprint) : null,
            ':created_at' => $current_manila_time,
        ]);
        $authenticated_user_id = (int)$database_connection->lastInsertId();

        $insert_beta_ledger = $database_connection->prepare("
            INSERT INTO account_activity_ledger (user_id, bucket_type, entry_type, amount_delta, created_at)
            VALUES (:user_id, 'check_pass', 'beta_grant', :amount_delta, :created_at)
        ");
        $insert_beta_ledger->execute([
            ':user_id' => $authenticated_user_id,
            ':amount_delta' => $starting_beta_passes,
            ':created_at' => $current_manila_time,
        ]);

        record_user_legal_agreement(
            $database_connection,
            $authenticated_user_id,
            (int)$published_terms['id'],
            (int)$published_privacy['id'],
            'sms_otp_registration_checkbox',
            'android_mobile',
            $current_manila_time
        );
        record_user_optional_consent_change(
            $database_connection,
            $authenticated_user_id,
            'coarse_heat_presence',
            $coarse_heat_opted_in ? 'granted' : 'declined',
            (string)$published_privacy['version'],
            $current_manila_time
        );

        $response_status_label = 'registered';
        $response_http_code = 201;
        $resolved_display_name = $display_name;
        $resolved_pass_balance = $starting_beta_passes;
        $resolved_reward_points = 0;
        $resolved_is_admin = false;
    } else {
        if ((int)$matched_user['is_account_suspended'] === 1) {
            $database_connection->exec('ROLLBACK');
            send_json_response(['error' => 'This account is suspended pending a safety review.'], 403);
        }
        if ((int)$matched_user['is_admin'] === 1) {
            $database_connection->exec('ROLLBACK');
            send_json_response(['error' => 'Administrator accounts must sign in using a password on the web console.'], 403);
        }
        $authenticated_user_id = (int)$matched_user['user_id'];
        $update_verified_query = $database_connection->prepare("
            UPDATE user_accounts
            SET mobile_verified_at = :verified_at,
                last_ip_address = :ip_address,
                device_fingerprint_hash = COALESCE(:device_hash, device_fingerprint_hash)
            WHERE user_id = :user_id
        ");
        $update_verified_query->execute([
            ':verified_at' => $current_manila_time,
            ':ip_address' => $client_ip_address,
            ':device_hash' => $device_fingerprint !== '' ? hash('sha256', $device_fingerprint) : null,
            ':user_id' => $authenticated_user_id,
        ]);

        $response_status_label = 'signed_in';
        $response_http_code = 200;
        $resolved_display_name = (string)$matched_user['display_name'];
        $resolved_pass_balance = (int)$matched_user['check_pass_balance'];
        $resolved_reward_points = (int)$matched_user['earned_reward_points'];
        $resolved_is_admin = (int)$matched_user['is_admin'] === 1;
    }

    $consume_challenge_query = $database_connection->prepare("
        UPDATE otp_verification_challenges
        SET consumed_at = :consumed_at
        WHERE challenge_id = :challenge_id
    ");
    $consume_challenge_query->execute([
        ':consumed_at' => $current_manila_time,
        ':challenge_id' => $challenge_id,
    ]);

    $mobile_tokens = issue_mobile_access_and_refresh_tokens(
        $database_connection,
        $authenticated_user_id,
        $device_label
    );

    $database_connection->exec('COMMIT');
} catch (Throwable $verification_error) {
    if ($database_connection->inTransaction()) {
        $database_connection->exec('ROLLBACK');
    }
    send_json_response(['error' => 'Could not complete verification right now.'], 500);
}

send_json_response([
    'status' => $response_status_label,
    'user_id' => $authenticated_user_id,
    'display_name' => $resolved_display_name,
    'check_pass_balance' => $resolved_pass_balance,
    'earned_reward_points' => $resolved_reward_points,
    'is_admin' => $resolved_is_admin,
    'mobile_verified_at' => $current_manila_time,
    'mobile_tokens' => $mobile_tokens,
], $response_http_code);
