<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response(['error' => 'Use POST to redeem scout reward points.'], 405);
}

$current_user = require_authenticated_user($database_connection);
require_valid_csrf_and_origin_for_post(true, true);
$request_data = read_json_request_body();

$redemption_type = trim((string)($request_data['redemption_type'] ?? ''));
$reward_label = trim((string)($request_data['reward_label'] ?? ''));
$recipient_mobile = preg_replace('/\D+/', '', (string)($request_data['recipient_mobile_number'] ?? $current_user['mobile_number']));
$scout_user_id = (int)$current_user['user_id'];
$current_manila_time = date('Y-m-d H:i:s');

if (!in_array($redemption_type, ['prepaid_mobile_load', 'merchant_egc_voucher'], true)) {
    send_json_response(['error' => 'Only prepaid mobile load and merchant eGC vouchers can be redeemed.'], 422);
}

if (!preg_match('/^09\d{9}$/', $recipient_mobile)) {
    send_json_response(['error' => 'Enter a valid 11-digit Philippine mobile number starting with 09.'], 422);
}

// Prepaid mobile load catalog (strictly non-cash telco load).
$prepaid_load_catalog = [
    'Globe / TM 30 PHP Load' => 30,
    'Smart / TNT 30 PHP Load' => 30,
    'DITO 30 PHP Load' => 30,
    'Globe / TM 50 PHP Load' => 50,
    'Smart / TNT 50 PHP Load' => 50,
];

// Use BEGIN IMMEDIATE in SQLite so two concurrent redemptions cannot double-spend points or claim the same eGC code.
$database_connection->exec('BEGIN IMMEDIATE');
try {
    if ($redemption_type === 'prepaid_mobile_load') {
        if (!isset($prepaid_load_catalog[$reward_label])) {
            $database_connection->exec('ROLLBACK');
            send_json_response(['error' => 'Choose a supported prepaid mobile load option.'], 422);
        }
        $required_points = $prepaid_load_catalog[$reward_label];

        $deduct_points_query = $database_connection->prepare("
            UPDATE user_accounts
            SET earned_reward_points = earned_reward_points - :point_cost
            WHERE user_id = :scout_user_id AND earned_reward_points >= :point_cost
        ");
        $deduct_points_query->execute([
            ':point_cost' => $required_points,
            ':scout_user_id' => $scout_user_id,
        ]);

        if ($deduct_points_query->rowCount() !== 1) {
            $database_connection->exec('ROLLBACK');
            send_json_response(['error' => "You need at least {$required_points} earned scout points for {$reward_label}."], 402);
        }

        $insert_redemption = $database_connection->prepare("
            INSERT INTO reward_redemption_requests
                (scout_user_id, redemption_type, reward_label, point_cost, recipient_mobile_number, fulfillment_status, created_at)
            VALUES
                (:scout_user_id, 'prepaid_mobile_load', :reward_label, :point_cost, :recipient_mobile, 'pending', :created_at)
        ");
        $insert_redemption->execute([
            ':scout_user_id' => $scout_user_id,
            ':reward_label' => $reward_label,
            ':point_cost' => $required_points,
            ':recipient_mobile' => $recipient_mobile,
            ':created_at' => $current_manila_time,
        ]);
        $redemption_id = (int)$database_connection->lastInsertId();

        $insert_ledger = $database_connection->prepare("
            INSERT INTO account_activity_ledger
                (user_id, bucket_type, entry_type, amount_delta, created_at)
            VALUES
                (:user_id, 'scout_reward_points', 'voucher_redemption', :amount_delta, :created_at)
        ");
        $insert_ledger->execute([
            ':user_id' => $scout_user_id,
            ':amount_delta' => -$required_points,
            ':created_at' => $current_manila_time,
        ]);

        $database_connection->exec('COMMIT');
        send_json_response([
            'status' => 'pending',
            'redemption_id' => $redemption_id,
            'reward_label' => $reward_label,
            'point_cost' => $required_points,
            'message' => "{$reward_label} queued for {$recipient_mobile}. Sent in the nightly load batch.",
        ], 201);
    }

    // Instant pre-bought merchant eGC voucher claim.
    $find_voucher_query = $database_connection->prepare("
        SELECT voucher_inventory_id, point_cost, voucher_code
        FROM reward_voucher_inventory
        WHERE reward_label = :reward_label AND claimed_by_scout_id IS NULL
        ORDER BY voucher_inventory_id ASC
        LIMIT 1
    ");
    $find_voucher_query->execute([':reward_label' => $reward_label]);
    $available_voucher = $find_voucher_query->fetch();

    if (!$available_voucher) {
        $database_connection->exec('ROLLBACK');
        send_json_response(['error' => 'This merchant eGC is temporarily out of stock. Pick prepaid load or another voucher.'], 409);
    }

    $required_points = (int)$available_voucher['point_cost'];
    $deduct_points_query = $database_connection->prepare("
        UPDATE user_accounts
        SET earned_reward_points = earned_reward_points - :point_cost
        WHERE user_id = :scout_user_id AND earned_reward_points >= :point_cost
    ");
    $deduct_points_query->execute([
        ':point_cost' => $required_points,
        ':scout_user_id' => $scout_user_id,
    ]);

    if ($deduct_points_query->rowCount() !== 1) {
        $database_connection->exec('ROLLBACK');
        send_json_response(['error' => "You need at least {$required_points} earned scout points for {$reward_label}."], 402);
    }

    $claim_voucher_query = $database_connection->prepare("
        UPDATE reward_voucher_inventory
        SET claimed_by_scout_id = :scout_user_id, claimed_at = :claimed_at
        WHERE voucher_inventory_id = :voucher_inventory_id AND claimed_by_scout_id IS NULL
    ");
    $claim_voucher_query->execute([
        ':scout_user_id' => $scout_user_id,
        ':claimed_at' => $current_manila_time,
        ':voucher_inventory_id' => (int)$available_voucher['voucher_inventory_id'],
    ]);

    if ($claim_voucher_query->rowCount() !== 1) {
        $database_connection->exec('ROLLBACK');
        send_json_response(['error' => 'Voucher code was just claimed. Try again.'], 409);
    }

    $insert_redemption = $database_connection->prepare("
        INSERT INTO reward_redemption_requests
            (scout_user_id, redemption_type, reward_label, point_cost, recipient_mobile_number, voucher_inventory_id, fulfillment_status, created_at, fulfilled_at)
        VALUES
            (:scout_user_id, 'merchant_egc_voucher', :reward_label, :point_cost, :recipient_mobile, :voucher_inventory_id, 'fulfilled', :created_at, :fulfilled_at)
    ");
    $insert_redemption->execute([
        ':scout_user_id' => $scout_user_id,
        ':reward_label' => $reward_label,
        ':point_cost' => $required_points,
        ':recipient_mobile' => $recipient_mobile,
        ':voucher_inventory_id' => (int)$available_voucher['voucher_inventory_id'],
        ':created_at' => $current_manila_time,
        ':fulfilled_at' => $current_manila_time,
    ]);
    $redemption_id = (int)$database_connection->lastInsertId();

    $insert_ledger = $database_connection->prepare("
        INSERT INTO account_activity_ledger
            (user_id, bucket_type, entry_type, amount_delta, created_at)
        VALUES
            (:user_id, 'scout_reward_points', 'voucher_redemption', :amount_delta, :created_at)
    ");
    $insert_ledger->execute([
        ':user_id' => $scout_user_id,
        ':amount_delta' => -$required_points,
        ':created_at' => $current_manila_time,
    ]);

    $database_connection->exec('COMMIT');
    send_json_response([
        'status' => 'fulfilled',
        'redemption_id' => $redemption_id,
        'reward_label' => $reward_label,
        'point_cost' => $required_points,
        'voucher_code' => $available_voucher['voucher_code'],
        'message' => "Redeemed {$reward_label}. Save your voucher code below.",
    ], 201);
} catch (Throwable $database_error) {
    $database_connection->exec('ROLLBACK');
    send_json_response(['error' => 'Could not complete reward redemption.'], 500);
}
