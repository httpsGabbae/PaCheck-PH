<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response(['error' => 'Use POST to cancel an open check request.'], 405);
}

$current_user = require_authenticated_user($database_connection);
require_valid_csrf_and_origin_for_post(true, true);
ensure_extended_platform_tables_and_columns($database_connection);

$request_data = read_json_request_body();
$recon_request_id = (int)($request_data['recon_request_id'] ?? 0);
$requester_user_id = (int)$current_user['user_id'];
$current_manila_time = date('Y-m-d H:i:s');

if ($recon_request_id <= 0) {
    send_json_response(['error' => 'Specify a valid open check request ID to cancel.'], 422);
}

$database_connection->exec('BEGIN IMMEDIATE');
try {
    $lookup_query = $database_connection->prepare("
        SELECT recon_request_id, pass_cost_count, request_status
        FROM recon_requests
        WHERE recon_request_id = :recon_request_id
          AND requester_user_id = :requester_user_id
    ");
    $lookup_query->execute([
        ':recon_request_id' => $recon_request_id,
        ':requester_user_id' => $requester_user_id,
    ]);
    $target_request = $lookup_query->fetch();

    if (!$target_request) {
        $database_connection->exec('ROLLBACK');
        send_json_response(['error' => 'Check request not found.'], 404);
    }
    if ((string)$target_request['request_status'] !== 'open') {
        $database_connection->exec('ROLLBACK');
        send_json_response(['error' => 'Only open requests awaiting a Scout can be cancelled for a refund.'], 409);
    }

    $cancel_query = $database_connection->prepare("
        UPDATE recon_requests
        SET request_status = 'cancelled_unsafe',
            withdrawal_reason = 'requester_cancelled',
            resolved_at = :resolved_at
        WHERE recon_request_id = :recon_request_id
          AND requester_user_id = :requester_user_id
          AND request_status = 'open'
    ");
    $cancel_query->execute([
        ':resolved_at' => $current_manila_time,
        ':recon_request_id' => $recon_request_id,
        ':requester_user_id' => $requester_user_id,
    ]);
    if ($cancel_query->rowCount() !== 1) {
        $database_connection->exec('ROLLBACK');
        send_json_response(['error' => 'This request was just claimed or already resolved.'], 409);
    }

    $refund_passes = (int)$target_request['pass_cost_count'];
    $database_connection->prepare('UPDATE user_accounts SET check_pass_balance = check_pass_balance + :passes WHERE user_id = :uid')
        ->execute([':passes' => $refund_passes, ':uid' => $requester_user_id]);

    $database_connection->prepare("
        INSERT INTO account_activity_ledger
            (user_id, bucket_type, entry_type, amount_delta, related_recon_request_id, created_at)
        VALUES
            (:user_id, 'check_pass', 'request_refund', :amount_delta, :recon_request_id, :created_at)
    ")->execute([
        ':user_id' => $requester_user_id,
        ':amount_delta' => $refund_passes,
        ':recon_request_id' => $recon_request_id,
        ':created_at' => $current_manila_time,
    ]);

    $database_connection->exec('COMMIT');
} catch (Throwable $cancel_error) {
    if ($database_connection->inTransaction()) {
        $database_connection->exec('ROLLBACK');
    }
    send_json_response(['error' => 'Could not cancel this check request right now.'], 500);
}

send_json_response([
    'status' => 'cancelled',
    'recon_request_id' => $recon_request_id,
    'refunded_passes' => (int)$target_request['pass_cost_count'],
    'message' => 'Open check cancelled and your Check Pass has been refunded.',
]);
