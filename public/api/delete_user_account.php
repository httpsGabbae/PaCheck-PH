<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response(['error' => 'Use POST to permanently delete your account.'], 405);
}

$current_user = require_authenticated_user($database_connection);
require_valid_csrf_and_origin_for_post(true, true);

$current_user_id = (int)$current_user['user_id'];
if ((int)$current_user['is_admin'] === 1) {
    send_json_response(['error' => 'Administrator accounts cannot be self-deleted.'], 403);
}

$request_data = read_json_request_body();
$confirmation_text = strtoupper(trim((string)($request_data['confirmation_text'] ?? '')));
$submitted_password = (string)($request_data['current_password'] ?? '');

if ($confirmation_text !== 'DELETE') {
    send_json_response(['error' => 'Type DELETE to confirm permanent account deletion.'], 422);
}

// Password-only accounts (not verified via SMS OTP) must re-enter their password before erasure.
$is_mobile_otp_verified = !empty($current_user['mobile_verified_at']);
if (!$is_mobile_otp_verified || $submitted_password !== '') {
    $hash_query = $database_connection->prepare('SELECT password_hash FROM user_accounts WHERE user_id = :user_id');
    $hash_query->execute([':user_id' => $current_user_id]);
    $stored_password_hash = (string)$hash_query->fetchColumn();
    if ($submitted_password === '' || !password_verify($submitted_password, $stored_password_hash)) {
        send_json_response(['error' => 'Enter your current password to confirm account deletion.'], 401);
    }
}

$original_mobile_number = (string)$current_user['mobile_number'];
$current_manila_time = date('Y-m-d H:i:s');
$video_files_to_unlink = [];

ensure_mobile_support_tables_exist($database_connection);
$database_connection->exec('BEGIN IMMEDIATE');
try {
    $owned_videos_query = $database_connection->prepare("
        SELECT recon_request_id, blurred_video_filename
        FROM recon_requests
        WHERE (requester_user_id = :requester_id OR claimed_by_scout_id = :scout_id)
          AND blurred_video_filename IS NOT NULL
    ");
    $owned_videos_query->execute([
        ':requester_id' => $current_user_id,
        ':scout_id' => $current_user_id,
    ]);
    foreach ($owned_videos_query->fetchAll() as $video_row) {
        $video_files_to_unlink[] = basename((string)$video_row['blurred_video_filename']);
    }

    $database_connection->prepare("
        UPDATE recon_requests
        SET blurred_video_filename = NULL
        WHERE requester_user_id = :requester_id OR claimed_by_scout_id = :scout_id
    ")->execute([
        ':requester_id' => $current_user_id,
        ':scout_id' => $current_user_id,
    ]);

    // Cancel active open requests created by this user and release active scout claims.
    $database_connection->prepare("
        UPDATE recon_requests
        SET request_status = 'expired', resolved_at = :resolved_at
        WHERE requester_user_id = :user_id AND request_status = 'open'
    ")->execute([
        ':resolved_at' => $current_manila_time,
        ':user_id' => $current_user_id,
    ]);

    $database_connection->prepare("
        UPDATE recon_requests
        SET request_status = 'open',
            claimed_by_scout_id = NULL,
            claimed_at = NULL,
            claim_expires_at = NULL,
            processing_started_at = NULL,
            recording_session_token = NULL,
            recording_token_expires_at = NULL
        WHERE claimed_by_scout_id = :user_id AND request_status IN ('claimed', 'processing_video')
    ")->execute([':user_id' => $current_user_id]);

    $database_connection->prepare('DELETE FROM mobile_auth_tokens WHERE user_id = :user_id')
        ->execute([':user_id' => $current_user_id]);
    $database_connection->prepare('DELETE FROM mobile_push_tokens WHERE user_id = :user_id')
        ->execute([':user_id' => $current_user_id]);
    $database_connection->prepare('DELETE FROM blocked_contributors WHERE blocker_user_id = :uid1 OR blocked_user_id = :uid2')
        ->execute([':uid1' => $current_user_id, ':uid2' => $current_user_id]);
    $database_connection->prepare('DELETE FROM otp_verification_challenges WHERE mobile_number = :mobile_number')
        ->execute([':mobile_number' => $original_mobile_number]);

    $anonymized_identifier = 'deleted_' . $current_user_id . '_' . bin2hex(random_bytes(4));
    $unusable_password_hash = password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT);
    $database_connection->prepare("
        UPDATE user_accounts
        SET mobile_number = :anonymized_mobile,
            password_hash = :unusable_hash,
            display_name = 'Deleted Account',
            check_pass_balance = 0,
            earned_reward_points = 0,
            scout_approved_streak_count = 0,
            is_scout_on_duty = 0,
            share_coarse_heat_presence = 0,
            mobile_verified_at = NULL,
            last_known_latitude = NULL,
            last_known_longitude = NULL,
            last_location_updated_at = NULL,
            last_ip_address = NULL,
            device_fingerprint_hash = NULL,
            is_account_suspended = 1
        WHERE user_id = :user_id
    ")->execute([
        ':anonymized_mobile' => $anonymized_identifier,
        ':unusable_hash' => $unusable_password_hash,
        ':user_id' => $current_user_id,
    ]);

    $database_connection->exec('COMMIT');
} catch (Throwable $deletion_error) {
    if ($database_connection->inTransaction()) {
        $database_connection->exec('ROLLBACK');
    }
    send_json_response(['error' => 'Could not complete account deletion right now.'], 500);
}

foreach ($video_files_to_unlink as $safe_video_filename) {
    $video_path = $blurred_videos_directory . '/' . $safe_video_filename;
    if (is_file($video_path)) {
        @unlink($video_path);
    }
}

record_system_error_or_event_log(
    $database_connection,
    'info',
    'account_privacy',
    'User completed self-service account deletion and PII erasure',
    "anonymized_user_id={$current_user_id}",
    $current_user_id
);

if (session_status() === PHP_SESSION_ACTIVE) {
    $_SESSION = [];
    session_destroy();
}

send_json_response([
    'status' => 'deleted',
    'message' => 'Your account and personal data have been permanently deleted.',
]);
