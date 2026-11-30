<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response(['error' => 'Use POST to submit a Check Pass bundle top-up.'], 405);
}

$current_user = require_authenticated_user($database_connection);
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
if ((int)$current_user['check_pass_balance'] + $selected_bundle['passes'] > $max_passes_cap) {
    send_json_response([
        'error' => "Account pass cap is {$max_passes_cap} passes during beta to limit unspent balance liability.",
    ], 422);
}

$current_manila_time = date('Y-m-d H:i:s');
try {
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
} catch (Throwable $duplicate_ref_error) {
    send_json_response(['error' => 'That GCash reference number has already been submitted.'], 409);
}

send_json_response([
    'status' => 'pending',
    'topup_id' => (int)$database_connection->lastInsertId(),
    'bundle_label' => $selected_bundle['label'],
    'gcash_reference_number' => $gcash_reference,
    'message' => 'Top-up submitted for admin reference verification. Passes credit immediately once approved.',
], 201);
