<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

const CLIP_UNLOCK_PASS_COST = 1;
const CLIP_UNLOCK_BUYER_LEDGER_REFERENCE = 'clip_unlock_purchase';
const CLIP_UNLOCK_SCOUT_LEDGER_REFERENCE = 'clip_unlock_royalty';

function unlock_fresh_recon_clip_atomic(
    PDO $database_connection,
    int $buyer_user_id,
    int $recon_request_id,
    bool $buyer_is_admin = false
): array {
    if ($buyer_user_id <= 0 || $recon_request_id <= 0) {
        return [
            'ok' => false,
            'http_status' => 422,
            'error' => 'Specify a valid clip ID to unlock.',
        ];
    }

    ensure_recon_clip_unlocks_table_exists($database_connection);
    $current_manila_time = date('Y-m-d H:i:s');
    $current_epoch = time();

    $database_connection->exec('BEGIN IMMEDIATE');
    try {
        $clip_lookup_query = $database_connection->prepare("
            SELECT r.recon_request_id, r.requester_user_id, r.claimed_by_scout_id,
                   r.recon_tag, r.request_status, r.scout_reward_points,
                   r.scout_quick_verdict, r.ai_match_summary,
                   r.blurred_video_filename, r.submitted_at, r.video_expires_at,
                   p.location_name, p.district_label,
                   scout.device_fingerprint_hash AS scout_device_fingerprint_hash,
                   scout.is_account_suspended AS scout_is_suspended
            FROM recon_requests r
            JOIN approved_points_of_interest p ON p.point_of_interest_id = r.point_of_interest_id
            LEFT JOIN user_accounts scout ON scout.user_id = r.claimed_by_scout_id
            WHERE r.recon_request_id = :recon_request_id
            LIMIT 1
        ");
        $clip_lookup_query->execute([':recon_request_id' => $recon_request_id]);
        $clip_record = $clip_lookup_query->fetch();

        if (!$clip_record) {
            $database_connection->exec('ROLLBACK');
            return ['ok' => false, 'http_status' => 404, 'error' => 'Clip not found.'];
        }

        $video_expires_at = (string)($clip_record['video_expires_at'] ?? '');
        if (empty($clip_record['blurred_video_filename']) || $video_expires_at === '' || $video_expires_at <= $current_manila_time) {
            $database_connection->exec('ROLLBACK');
            return [
                'ok' => false,
                'http_status' => 410,
                'error' => 'This clip has expired under the 24-hour privacy rule.',
            ];
        }

        $request_status = (string)$clip_record['request_status'];
        if ($request_status === 'disputed') {
            $database_connection->exec('ROLLBACK');
            return [
                'ok' => false,
                'http_status' => 409,
                'error' => 'This clip was reported for review and cannot be unlocked.',
            ];
        }

        $original_requester_id = (int)$clip_record['requester_user_id'];
        $filming_scout_id = (int)($clip_record['claimed_by_scout_id'] ?? 0);

        if (!$buyer_is_admin && $filming_scout_id === $buyer_user_id) {
            $database_connection->exec('ROLLBACK');
            return [
                'ok' => false,
                'http_status' => 403,
                'error' => 'You cannot pay to unlock your own filmed clip.',
            ];
        }

        $buyer_account_query = $database_connection->prepare("
            SELECT check_pass_balance, device_fingerprint_hash, is_account_suspended
            FROM user_accounts
            WHERE user_id = :buyer_user_id
            LIMIT 1
        ");
        $buyer_account_query->execute([':buyer_user_id' => $buyer_user_id]);
        $buyer_account = $buyer_account_query->fetch();
        if (!$buyer_account || (int)($buyer_account['is_account_suspended'] ?? 0) === 1) {
            $database_connection->exec('ROLLBACK');
            return ['ok' => false, 'http_status' => 403, 'error' => 'Your account is not eligible to unlock clips.'];
        }

        $base_clip_payload = [
            'recon_request_id' => $recon_request_id,
            'location_name' => (string)$clip_record['location_name'],
            'district_label' => (string)$clip_record['district_label'],
            'recon_tag' => (string)$clip_record['recon_tag'],
            'scout_quick_verdict' => (string)($clip_record['scout_quick_verdict'] ?? 'Street checked'),
            'ai_match_summary' => (string)($clip_record['ai_match_summary'] ?? ''),
            'submitted_at' => (string)($clip_record['submitted_at'] ?? ''),
            'video_expires_at' => $video_expires_at,
        ];

        // Original requester or admin already owns access and should never be charged a second pass.
        if ($buyer_is_admin || $original_requester_id === $buyer_user_id) {
            $database_connection->exec('COMMIT');
            return [
                'ok' => true,
                'http_status' => 200,
                'payload' => array_merge($base_clip_payload, [
                    'status' => 'already_accessible',
                    'charged_passes' => 0,
                    'scout_reward_points_awarded' => 0,
                    'buyer_check_pass_balance' => (int)$buyer_account['check_pass_balance'],
                    'message' => 'You already have access to this clip.',
                ]),
            ];
        }

        // Idempotent check: if this buyer already unlocked this clip, open it with zero extra charge.
        $existing_unlock_query = $database_connection->prepare("
            SELECT 1
            FROM recon_clip_unlocks
            WHERE recon_request_id = :recon_request_id
              AND buyer_user_id = :buyer_user_id
            LIMIT 1
        ");
        $existing_unlock_query->execute([
            ':recon_request_id' => $recon_request_id,
            ':buyer_user_id' => $buyer_user_id,
        ]);
        if ($existing_unlock_query->fetchColumn()) {
            if ($request_status !== 'approved') {
                $database_connection->exec('ROLLBACK');
                return [
                    'ok' => false,
                    'http_status' => 409,
                    'error' => 'This clip is no longer available.',
                ];
            }
            $database_connection->exec('COMMIT');
            return [
                'ok' => true,
                'http_status' => 200,
                'payload' => array_merge($base_clip_payload, [
                    'status' => 'already_unlocked',
                    'charged_passes' => 0,
                    'scout_reward_points_awarded' => 0,
                    'buyer_check_pass_balance' => (int)$buyer_account['check_pass_balance'],
                    'message' => 'Clip already unlocked — opening now with no extra pass charged.',
                ]),
            ];
        }

        // New unlocks are strictly allowed ONLY after the clip has been approved.
        if ($request_status !== 'approved') {
            $database_connection->exec('ROLLBACK');
            return [
                'ok' => false,
                'http_status' => 409,
                'error' => 'This clip is still waiting for approval before other users can unlock it.',
            ];
        }

        $submitted_at = (string)($clip_record['submitted_at'] ?? '');
        if (!is_recon_clip_within_fresh_unlock_window($submitted_at, $current_epoch)) {
            $database_connection->exec('ROLLBACK');
            return [
                'ok' => false,
                'http_status' => 410,
                'error' => 'This clip is older than 15 minutes and can no longer be unlocked. Request a fresh clip instead.',
            ];
        }

        if ($filming_scout_id <= 0 || (int)($clip_record['scout_is_suspended'] ?? 0) === 1) {
            $database_connection->exec('ROLLBACK');
            return [
                'ok' => false,
                'http_status' => 403,
                'error' => 'This clip is no longer available to unlock.',
            ];
        }

        $mutually_blocked_user_ids = load_mutually_blocked_user_ids($database_connection, $buyer_user_id);
        if (in_array($filming_scout_id, $mutually_blocked_user_ids, true)) {
            $database_connection->exec('ROLLBACK');
            return [
                'ok' => false,
                'http_status' => 403,
                'error' => 'This clip is hidden because of a contributor block.',
            ];
        }

        $buyer_fingerprint = trim((string)($buyer_account['device_fingerprint_hash'] ?? ''));
        $scout_fingerprint = trim((string)($clip_record['scout_device_fingerprint_hash'] ?? ''));
        if ($buyer_fingerprint !== '' && $scout_fingerprint !== '' && hash_equals($buyer_fingerprint, $scout_fingerprint)) {
            $database_connection->exec('ROLLBACK');
            return [
                'ok' => false,
                'http_status' => 403,
                'error' => 'Unlocking a clip from the same device that filmed it is not allowed.',
            ];
        }

        $scout_royalty_points = max(1, (int)($clip_record['scout_reward_points'] ?? 15));

        $deduct_buyer_pass_query = $database_connection->prepare("
            UPDATE user_accounts
            SET check_pass_balance = check_pass_balance - :pass_cost
            WHERE user_id = :buyer_user_id
              AND check_pass_balance >= :pass_cost
        ");
        $deduct_buyer_pass_query->execute([
            ':pass_cost' => CLIP_UNLOCK_PASS_COST,
            ':buyer_user_id' => $buyer_user_id,
        ]);

        if ($deduct_buyer_pass_query->rowCount() !== 1) {
            $database_connection->exec('ROLLBACK');
            return [
                'ok' => false,
                'http_status' => 402,
                'error' => 'You need at least 1 Check Pass to unlock this clip.',
            ];
        }

        $insert_unlock_query = $database_connection->prepare("
            INSERT INTO recon_clip_unlocks
                (recon_request_id, buyer_user_id, scout_user_id, pass_cost_count, scout_reward_points, created_at)
            VALUES
                (:recon_request_id, :buyer_user_id, :scout_user_id, :pass_cost, :scout_reward_points, :created_at)
        ");
        $insert_unlock_query->execute([
            ':recon_request_id' => $recon_request_id,
            ':buyer_user_id' => $buyer_user_id,
            ':scout_user_id' => $filming_scout_id,
            ':pass_cost' => CLIP_UNLOCK_PASS_COST,
            ':scout_reward_points' => $scout_royalty_points,
            ':created_at' => $current_manila_time,
        ]);

        // Credit Scout A's base reward points only (passive unlocks never trigger the 3-clip filming streak bonus).
        $credit_scout_royalty_query = $database_connection->prepare("
            UPDATE user_accounts
            SET earned_reward_points = earned_reward_points + :royalty_points
            WHERE user_id = :scout_user_id
        ");
        $credit_scout_royalty_query->execute([
            ':royalty_points' => $scout_royalty_points,
            ':scout_user_id' => $filming_scout_id,
        ]);

        $insert_ledger_entry_query = $database_connection->prepare("
            INSERT INTO account_activity_ledger
                (user_id, bucket_type, entry_type, amount_delta, related_recon_request_id, external_payment_reference, created_at)
            VALUES
                (:user_id, :bucket_type, :entry_type, :amount_delta, :related_recon_request_id, :external_payment_reference, :created_at)
        ");
        $insert_ledger_entry_query->execute([
            ':user_id' => $buyer_user_id,
            ':bucket_type' => 'check_pass',
            ':entry_type' => 'request_hold',
            ':amount_delta' => -CLIP_UNLOCK_PASS_COST,
            ':related_recon_request_id' => $recon_request_id,
            ':external_payment_reference' => CLIP_UNLOCK_BUYER_LEDGER_REFERENCE,
            ':created_at' => $current_manila_time,
        ]);
        $insert_ledger_entry_query->execute([
            ':user_id' => $filming_scout_id,
            ':bucket_type' => 'scout_reward_points',
            ':entry_type' => 'scout_clip_reward',
            ':amount_delta' => $scout_royalty_points,
            ':related_recon_request_id' => $recon_request_id,
            ':external_payment_reference' => CLIP_UNLOCK_SCOUT_LEDGER_REFERENCE,
            ':created_at' => $current_manila_time,
        ]);

        $database_connection->exec('COMMIT');

        $updated_buyer_pass_balance = (int)$buyer_account['check_pass_balance'] - CLIP_UNLOCK_PASS_COST;

        return [
            'ok' => true,
            'http_status' => 201,
            'payload' => array_merge($base_clip_payload, [
                'status' => 'unlocked',
                'charged_passes' => CLIP_UNLOCK_PASS_COST,
                'scout_reward_points_awarded' => $scout_royalty_points,
                'buyer_check_pass_balance' => $updated_buyer_pass_balance,
                'message' => "Clip unlocked for 1 Check Pass. Scout earned +{$scout_royalty_points} reward points.",
            ]),
        ];
    } catch (Throwable $unlock_error) {
        if ($database_connection->inTransaction()) {
            $database_connection->exec('ROLLBACK');
        }
        return [
            'ok' => false,
            'http_status' => 500,
            'error' => 'Could not unlock this clip right now. Please try again.',
        ];
    }
}

if (PHP_SAPI !== 'cli' || realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        send_json_response(['error' => 'Use POST to unlock a fresh clip.'], 405);
    }

    $current_user = require_authenticated_user($database_connection);
    require_valid_csrf_and_origin_for_post(true, true);
    run_lightweight_expiry_maintenance($database_connection, $blurred_videos_directory);

    $request_body = read_json_request_body();
    $recon_request_id = (int)($request_body['recon_request_id'] ?? 0);

    $unlock_result = unlock_fresh_recon_clip_atomic(
        $database_connection,
        (int)$current_user['user_id'],
        $recon_request_id,
        (int)$current_user['is_admin'] === 1
    );

    if (empty($unlock_result['ok'])) {
        send_json_response(
            ['error' => (string)($unlock_result['error'] ?? 'Clip unlock failed.')],
            (int)($unlock_result['http_status'] ?? 400)
        );
    }

    send_json_response($unlock_result['payload'], (int)$unlock_result['http_status']);
}
