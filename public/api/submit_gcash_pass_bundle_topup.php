<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response(['error' => 'Use POST to submit a Check Pass bundle top-up.'], 405);
}

$current_user = require_authenticated_user($database_connection);
require_valid_csrf_and_origin_for_post(true, true);
$current_user_id = (int)$current_user['user_id'];
$request_data = read_json_request_body();

$bundle_key = trim((string)($request_data['bundle_key'] ?? ''));
$gcash_reference = strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', trim((string)($request_data['gcash_reference_number'] ?? ''))));

// Strictly closed-loop Check Pass bundles (non-refundable, non-withdrawable).
$allowed_pass_bundles = [
    'starter_4' => ['label' => '4 Check Passes (100 PHP)', 'passes' => 4, 'amount_php' => 100],
    'commuter_10' => ['label' => '10 Check Passes (250 PHP)', 'passes' => 10, 'amount_php' => 250],
];

if (!isset($allowed_pass_bundles[$bundle_key])) {
    send_json_response(['error' => 'Select a valid Check Pass bundle (4 or 10 passes).'], 422);
}

if (strlen($gcash_reference) < 8 || strlen($gcash_reference) > 32) {
    send_json_response(['error' => 'Enter a valid GCash reference number (8 to 32 characters).'], 422);
}

$selected_bundle = $allowed_pass_bundles[$bundle_key];
$max_passes_cap = (int)get_safety_setting_value($database_connection, 'max_passes_per_account', '20');
$current_manila_time = date('Y-m-d H:i:s');

$database_connection->exec('BEGIN IMMEDIATE');
try {
    $balance_query = $database_connection->prepare('SELECT check_pass_balance FROM user_accounts WHERE user_id = :user_id');
    $balance_query->execute([':user_id' => $current_user_id]);
    $live_pass_balance = (int)$balance_query->fetchColumn();

    $pending_passes_query = $database_connection->prepare("
        SELECT COALESCE(SUM(pass_count), 0)
        FROM manual_pass_bundle_topups
        WHERE user_id = :user_id AND topup_status = 'pending'
    ");
    $pending_passes_query->execute([':user_id' => $current_user_id]);
    $pending_topup_passes = (int)$pending_passes_query->fetchColumn();

    if (($live_pass_balance + $pending_topup_passes + $selected_bundle['passes']) > $max_passes_cap) {
        $database_connection->exec('ROLLBACK');
        send_json_response([
            'error' => "Account pass cap is {$max_passes_cap} passes (including pending top-ups) during beta to limit unspent balance liability.",
        ], 422);
    }

    $insert_topup_query = $database_connection->prepare("
        INSERT INTO manual_pass_bundle_topups
            (user_id, bundle_label, pass_count, amount_php, gcash_reference_number, topup_status, created_at)
        VALUES
            (:user_id, :bundle_label, :pass_count, :amount_php, :gcash_ref, 'pending', :created_at)
    ");
    $insert_topup_query->execute([
        ':user_id' => $current_user_id,
        ':bundle_label' => $selected_bundle['label'],
        ':pass_count' => $selected_bundle['passes'],
        ':amount_php' => $selected_bundle['amount_php'],
        ':gcash_ref' => $gcash_reference,
        ':created_at' => $current_manila_time,
    ]);
    $created_topup_id = (int)$database_connection->lastInsertId();
    $database_connection->exec('COMMIT');
} catch (Throwable $duplicate_ref_error) {
    $database_connection->exec('ROLLBACK');
    send_json_response(['error' => 'That GCash reference number has already been submitted.'], 409);
}

send_json_response([
    'status' => 'pending',
    'topup_id' => $created_topup_id,
    'bundle_label' => $selected_bundle['label'],
    'gcash_reference_number' => $gcash_reference,
    'message' => 'Top-up submitted for admin reference verification. Passes credit immediately once approved.',
], 201);
