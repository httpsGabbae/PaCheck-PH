<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response(['error' => 'Use POST to report a guard block or unsafe condition.'], 405);
}

$current_user = require_authenticated_user($database_connection);
require_valid_csrf_and_origin_for_post(true, true);
$request_data = read_json_request_body();
$recon_request_id = (int)($request_data['recon_request_id'] ?? 0);
$raw_withdrawal_reason = trim((string)($request_data['reason'] ?? 'guard_asked_to_stop'));
$allowed_withdrawal_reasons = [
    'guard_asked_to_stop',
    'property_owner_objection',
    'unsafe_surroundings',
    'harassment',
    'suspicious_activity',
    'unsafe_weather',
    'poor_network',
    'personal_emergency',
];
$withdrawal_reason = in_array($raw_withdrawal_reason, $allowed_withdrawal_reasons, true)
    ? $raw_withdrawal_reason
    : 'guard_asked_to_stop';
$scout_user_id = (int)$current_user['user_id'];
$current_manila_time = date('Y-m-d H:i:s');

if ($recon_request_id <= 0) {
    send_json_response(['error' => 'Specify which claimed check is blocked or unsafe.'], 422);
}

$database_connection->exec('BEGIN IMMEDIATE');
try {
    $lookup_query = $database_connection->prepare("
        SELECT recon_request_id, requester_user_id, point_of_interest_id, pass_cost_count
        FROM recon_requests
        WHERE recon_request_id = :recon_request_id
          AND claimed_by_scout_id = :scout_user_id
          AND request_status = 'claimed'
    ");
    $lookup_query->execute([
        ':recon_request_id' => $recon_request_id,
        ':scout_user_id' => $scout_user_id,
    ]);
    $claimed_request = $lookup_query->fetch();

    if (!$claimed_request) {
        $database_connection->exec('ROLLBACK');
        send_json_response(['error' => 'Active claimed check not found.'], 409);
    }

    $cancel_query = $database_connection->prepare("
        UPDATE recon_requests
        SET request_status = 'cancelled_unsafe',
            withdrawal_reason = :withdrawal_reason,
            recording_session_token = NULL,
            recording_token_expires_at = NULL,
            resolved_at = :resolved_at
        WHERE recon_request_id = :recon_request_id AND request_status = 'claimed'
    ");
    $cancel_query->execute([
        ':withdrawal_reason' => $withdrawal_reason,
        ':resolved_at' => $current_manila_time,
        ':recon_request_id' => $recon_request_id,
    ]);

    if ($cancel_query->rowCount() !== 1) {
        $database_connection->exec('ROLLBACK');
        send_json_response(['error' => 'Active claimed check was already resolved.'], 409);
    }

    // Refund the requester's Check Pass with zero penalty to the scout.
    $refund_query = $database_connection->prepare("
        UPDATE user_accounts
        SET check_pass_balance = check_pass_balance + :pass_count
        WHERE user_id = :requester_user_id
    ");
    $refund_query->execute([
        ':pass_count' => (int)$claimed_request['pass_cost_count'],
        ':requester_user_id' => (int)$claimed_request['requester_user_id'],
    ]);

    $insert_ledger_query = $database_connection->prepare("
        INSERT INTO account_activity_ledger
            (user_id, bucket_type, entry_type, amount_delta, related_recon_request_id, created_at)
        VALUES
            (:user_id, 'check_pass', 'request_refund', :amount_delta, :recon_request_id, :created_at)
    ");
    $insert_ledger_query->execute([
        ':user_id' => (int)$claimed_request['requester_user_id'],
        ':amount_delta' => (int)$claimed_request['pass_cost_count'],
        ':recon_request_id' => $recon_request_id,
        ':created_at' => $current_manila_time,
    ]);

    if (in_array($withdrawal_reason, ['guard_asked_to_stop', 'property_owner_objection'], true)) {
        $increment_guard_count = $database_connection->prepare("
            UPDATE approved_points_of_interest
            SET guard_cancellation_count = guard_cancellation_count + 1
            WHERE point_of_interest_id = :point_of_interest_id
        ");
        $increment_guard_count->execute([':point_of_interest_id' => (int)$claimed_request['point_of_interest_id']]);
    }

    $database_connection->exec('COMMIT');
} catch (Throwable $database_error) {
    $database_connection->exec('ROLLBACK');
    send_json_response(['error' => 'Could not cancel the check safely.'], 500);
}

record_system_error_or_event_log(
    $database_connection,
    'info',
    'scout_safety_withdrawal',
    "Scout safely withdrew from check #{$recon_request_id} ({$withdrawal_reason})",
    "point_of_interest_id={$claimed_request['point_of_interest_id']}",
    $scout_user_id
);

send_json_response([
    'status' => 'cancelled_unsafe',
    'reason' => $withdrawal_reason,
    'message' => 'Cancelled with zero penalty. Stay safe—the requester pass has been returned.',
]);
