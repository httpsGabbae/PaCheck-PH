<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

// 25 Scout Points per Check Pass exceeds the 15-point clip reward so self-requesting/wash-trading loses 10 pts/cycle.
const SCOUT_POINTS_PER_CHECK_PASS = 25;
const MAX_CONVERTED_PASSES_PER_DAY = 4;
const POINTS_TO_PASS_LEDGER_REFERENCE = 'points_to_check_pass_conversion';

function convert_scout_points_to_passes_atomic(
    PDO $database_connection,
    int $scout_user_id,
    int $requested_pass_count,
    int $max_passes_per_account = 20
): array {
    if ($requested_pass_count < 1 || $requested_pass_count > MAX_CONVERTED_PASSES_PER_DAY) {
        return [
            'ok' => false,
            'http_status' => 422,
            'error' => 'Convert between 1 and ' . MAX_CONVERTED_PASSES_PER_DAY . ' Check Passes at a time.',
        ];
    }

    $required_points = $requested_pass_count * SCOUT_POINTS_PER_CHECK_PASS;
    $current_manila_time = date('Y-m-d H:i:s');
    $today_start_time = date('Y-m-d 00:00:00');

    $database_connection->exec('BEGIN IMMEDIATE');
    try {
        $daily_converted_query = $database_connection->prepare("
            SELECT COALESCE(SUM(amount_delta), 0)
            FROM account_activity_ledger
            WHERE user_id = :user_id
              AND bucket_type = 'check_pass'
              AND external_payment_reference = :reference_tag
              AND created_at >= :today_start
        ");
        $daily_converted_query->execute([
            ':user_id' => $scout_user_id,
            ':reference_tag' => POINTS_TO_PASS_LEDGER_REFERENCE,
            ':today_start' => $today_start_time,
        ]);
        $passes_converted_today = (int)$daily_converted_query->fetchColumn();
        if (($passes_converted_today + $requested_pass_count) > MAX_CONVERTED_PASSES_PER_DAY) {
            $database_connection->exec('ROLLBACK');
            return [
                'ok' => false,
                'http_status' => 429,
                'error' => 'Daily self-conversion limit reached (' . MAX_CONVERTED_PASSES_PER_DAY . ' passes/day).',
            ];
        }

        $balance_lookup_query = $database_connection->prepare("
            SELECT check_pass_balance, earned_reward_points
            FROM user_accounts
            WHERE user_id = :user_id
        ");
        $balance_lookup_query->execute([':user_id' => $scout_user_id]);
        $account_balances = $balance_lookup_query->fetch();
        if (!$account_balances) {
            $database_connection->exec('ROLLBACK');
            return ['ok' => false, 'http_status' => 404, 'error' => 'Account not found.'];
        }

        $current_pass_balance = (int)$account_balances['check_pass_balance'];
        if (($current_pass_balance + $requested_pass_count) > $max_passes_per_account) {
            $database_connection->exec('ROLLBACK');
            return [
                'ok' => false,
                'http_status' => 409,
                'error' => "Maximum balance is {$max_passes_per_account} Check Passes per account.",
            ];
        }

        $convert_balances_query = $database_connection->prepare("
            UPDATE user_accounts
            SET earned_reward_points = earned_reward_points - :point_cost,
                check_pass_balance = check_pass_balance + :pass_count
            WHERE user_id = :user_id
              AND earned_reward_points >= :point_cost
        ");
        $convert_balances_query->execute([
            ':point_cost' => $required_points,
            ':pass_count' => $requested_pass_count,
            ':user_id' => $scout_user_id,
        ]);

        if ($convert_balances_query->rowCount() !== 1) {
            $database_connection->exec('ROLLBACK');
            return [
                'ok' => false,
                'http_status' => 402,
                'error' => "You need at least {$required_points} Scout Points to convert {$requested_pass_count} Check Pass(es).",
            ];
        }

        $insert_points_ledger = $database_connection->prepare("
            INSERT INTO account_activity_ledger
                (user_id, bucket_type, entry_type, amount_delta, external_payment_reference, created_at)
            VALUES
                (:user_id, 'scout_reward_points', 'voucher_redemption', :points_delta, :reference_tag, :created_at)
        ");
        $insert_points_ledger->execute([
            ':user_id' => $scout_user_id,
            ':points_delta' => -$required_points,
            ':reference_tag' => POINTS_TO_PASS_LEDGER_REFERENCE,
            ':created_at' => $current_manila_time,
        ]);

        $insert_pass_ledger = $database_connection->prepare("
            INSERT INTO account_activity_ledger
                (user_id, bucket_type, entry_type, amount_delta, external_payment_reference, created_at)
            VALUES
                (:user_id, 'check_pass', 'pass_purchase', :pass_delta, :reference_tag, :created_at)
        ");
        $insert_pass_ledger->execute([
            ':user_id' => $scout_user_id,
            ':pass_delta' => $requested_pass_count,
            ':reference_tag' => POINTS_TO_PASS_LEDGER_REFERENCE,
            ':created_at' => $current_manila_time,
        ]);

        $database_connection->exec('COMMIT');

        $updated_pass_balance = $current_pass_balance + $requested_pass_count;
        $updated_points_balance = (int)$account_balances['earned_reward_points'] - $required_points;

        return [
            'ok' => true,
            'http_status' => 201,
            'payload' => [
                'status' => 'converted',
                'passes_added' => $requested_pass_count,
                'points_spent' => $required_points,
                'check_pass_balance' => $updated_pass_balance,
                'earned_reward_points' => $updated_points_balance,
                'message' => "Converted {$required_points} Scout Points into {$requested_pass_count} Check Pass(es) (closed-loop in-app only).",
            ],
        ];
    } catch (Throwable $conversion_error) {
        if ($database_connection->inTransaction()) {
            $database_connection->exec('ROLLBACK');
        }
        return ['ok' => false, 'http_status' => 500, 'error' => 'Could not convert Scout Points right now.'];
    }
}

if (PHP_SAPI !== 'cli' || realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        send_json_response(['error' => 'Use POST to convert Scout Points into Check Passes.'], 405);
    }

    $current_user = require_authenticated_user($database_connection);
    require_valid_csrf_and_origin_for_post(true, true);

    $request_body = read_json_request_body();
    $requested_pass_count = (int)($request_body['pass_count'] ?? 1);
    $max_passes_cap = (int)get_safety_setting_value($database_connection, 'max_passes_per_account', '20');

    $conversion_result = convert_scout_points_to_passes_atomic(
        $database_connection,
        (int)$current_user['user_id'],
        $requested_pass_count,
        $max_passes_cap
    );

    if (empty($conversion_result['ok'])) {
        send_json_response(
            ['error' => (string)($conversion_result['error'] ?? 'Conversion failed.')],
            (int)($conversion_result['http_status'] ?? 400)
        );
    }

    send_json_response($conversion_result['payload'], (int)$conversion_result['http_status']);
}
