<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response(['error' => 'Use POST for admin actions.'], 405);
}

$current_user = require_authenticated_user($database_connection);
if ((int)$current_user['is_admin'] !== 1) {
    send_json_response(['error' => 'Admin access required.'], 403);
}
require_valid_csrf_and_origin_for_post(true, true);

$request_data = read_json_request_body();
$admin_action = trim((string)($request_data['action'] ?? ''));
$current_manila_time = date('Y-m-d H:i:s');

if ($admin_action === 'set_typhoon_pause') {
    $is_paused = !empty($request_data['is_typhoon_pause_enabled']) ? '1' : '0';
    $update_setting = $database_connection->prepare("
        INSERT INTO system_safety_settings (setting_key, setting_value, updated_at)
        VALUES ('is_typhoon_pause_enabled', :setting_value, :updated_at)
        ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value, updated_at = excluded.updated_at
    ");
    $update_setting->execute([':setting_value' => $is_paused, ':updated_at' => $current_manila_time]);
    record_system_error_or_event_log(
        $database_connection,
        $is_paused === '1' ? 'warning' : 'info',
        'admin_console',
        $is_paused === '1' ? 'Typhoon safety pause enabled' : 'Typhoon safety pause lifted'
    );
    send_json_response(['status' => 'updated', 'is_typhoon_pause_enabled' => $is_paused === '1']);
}

if ($admin_action === 'set_curfew_hours') {
    $start_hour = max(0, min(23, (int)($request_data['curfew_start_hour'] ?? 22)));
    $end_hour = max(0, min(23, (int)($request_data['curfew_end_hour'] ?? 5)));
    $update_setting = $database_connection->prepare("
        INSERT INTO system_safety_settings (setting_key, setting_value, updated_at)
        VALUES (:setting_key, :setting_value, :updated_at)
        ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value, updated_at = excluded.updated_at
    ");
    $update_setting->execute([':setting_key' => 'curfew_start_hour', ':setting_value' => (string)$start_hour, ':updated_at' => $current_manila_time]);
    $update_setting->execute([':setting_key' => 'curfew_end_hour', ':setting_value' => (string)$end_hour, ':updated_at' => $current_manila_time]);
    record_system_error_or_event_log(
        $database_connection,
        'info',
        'admin_console',
        "Curfew hours updated to {$start_hour}:00 - {$end_hour}:00 PHT"
    );
    send_json_response(['status' => 'updated', 'curfew_start_hour' => $start_hour, 'curfew_end_hour' => $end_hour]);
}

if ($admin_action === 'grant_beta_passes') {
    $target_mobile = preg_replace('/\D+/', '', (string)($request_data['mobile_number'] ?? ''));
    $pass_count = (int)($request_data['pass_count'] ?? 0);
    if (!preg_match('/^09\d{9}$/', $target_mobile) || $pass_count < 1 || $pass_count > 20) {
        send_json_response(['error' => 'Provide a valid 09XXXXXXXXX mobile number and 1 to 20 passes.'], 422);
    }

    $max_passes_allowed = (int)get_safety_setting_value($database_connection, 'max_passes_per_account', '20');
    $database_connection->exec('BEGIN IMMEDIATE');
    try {
        $user_lookup = $database_connection->prepare('SELECT user_id, check_pass_balance FROM user_accounts WHERE mobile_number = :mobile_number');
        $user_lookup->execute([':mobile_number' => $target_mobile]);
        $target_user = $user_lookup->fetch();
        if (!$target_user) {
            $database_connection->exec('ROLLBACK');
            send_json_response(['error' => 'User account not found.'], 404);
        }
        if ((int)$target_user['check_pass_balance'] + $pass_count > $max_passes_allowed) {
            $database_connection->exec('ROLLBACK');
            send_json_response(['error' => "Account pass cap is {$max_passes_allowed} passes."], 422);
        }

        $update_balance = $database_connection->prepare('UPDATE user_accounts SET check_pass_balance = check_pass_balance + :pass_count WHERE user_id = :user_id');
        $update_balance->execute([':pass_count' => $pass_count, ':user_id' => (int)$target_user['user_id']]);

        $insert_ledger = $database_connection->prepare("
            INSERT INTO account_activity_ledger (user_id, bucket_type, entry_type, amount_delta, created_at)
            VALUES (:user_id, 'check_pass', 'beta_grant', :amount_delta, :created_at)
        ");
        $insert_ledger->execute([
            ':user_id' => (int)$target_user['user_id'],
            ':amount_delta' => $pass_count,
            ':created_at' => $current_manila_time,
        ]);
        $database_connection->exec('COMMIT');
    } catch (Throwable $grant_error) {
        $database_connection->exec('ROLLBACK');
        send_json_response(['error' => 'Could not grant beta passes.'], 500);
    }
    send_json_response(['status' => 'granted', 'mobile_number' => $target_mobile, 'added_passes' => $pass_count]);
}

if ($admin_action === 'resolve_dispute') {
    $recon_request_id = (int)($request_data['recon_request_id'] ?? 0);
    $resolution = trim((string)($request_data['resolution'] ?? ''));
    if ($recon_request_id <= 0 || !in_array($resolution, ['uphold_scout', 'refund_requester'], true)) {
        send_json_response(['error' => 'Provide check ID and resolution (uphold_scout or refund_requester).'], 422);
    }

    $database_connection->exec('BEGIN IMMEDIATE');
    try {
        $lookup_dispute = $database_connection->prepare("
            SELECT recon_request_id, requester_user_id, claimed_by_scout_id, pass_cost_count, scout_reward_points
            FROM recon_requests
            WHERE recon_request_id = :recon_request_id AND request_status = 'disputed'
        ");
        $lookup_dispute->execute([':recon_request_id' => $recon_request_id]);
        $disputed_row = $lookup_dispute->fetch();
        if (!$disputed_row) {
            $database_connection->exec('ROLLBACK');
            send_json_response(['error' => 'Disputed check not found.'], 404);
        }

        if ($resolution === 'uphold_scout') {
            $uphold_update = $database_connection->prepare("
                UPDATE recon_requests SET request_status = 'approved', resolved_at = :resolved_at
                WHERE recon_request_id = :id AND request_status = 'disputed'
            ");
            $uphold_update->execute([':resolved_at' => $current_manila_time, ':id' => $recon_request_id]);
            if ($uphold_update->rowCount() !== 1) {
                $database_connection->exec('ROLLBACK');
                send_json_response(['error' => 'Dispute was already resolved.'], 409);
            }
            award_scout_clip_points_and_streak_bonus(
                $database_connection,
                (int)$disputed_row['claimed_by_scout_id'],
                $recon_request_id,
                (int)$disputed_row['scout_reward_points'],
                $current_manila_time
            );
        } else {
            $refund_update = $database_connection->prepare("
                UPDATE recon_requests SET request_status = 'expired', resolved_at = :resolved_at
                WHERE recon_request_id = :id AND request_status = 'disputed'
            ");
            $refund_update->execute([':resolved_at' => $current_manila_time, ':id' => $recon_request_id]);
            if ($refund_update->rowCount() !== 1) {
                $database_connection->exec('ROLLBACK');
                send_json_response(['error' => 'Dispute was already resolved.'], 409);
            }
            $database_connection->prepare('UPDATE user_accounts SET check_pass_balance = check_pass_balance + :passes WHERE user_id = :uid')
                ->execute([':passes' => (int)$disputed_row['pass_cost_count'], ':uid' => (int)$disputed_row['requester_user_id']]);
            if (!empty($disputed_row['claimed_by_scout_id'])) {
                clawback_scout_clip_points_if_previously_awarded(
                    $database_connection,
                    (int)$disputed_row['claimed_by_scout_id'],
                    $recon_request_id,
                    $current_manila_time
                );
                $database_connection->prepare('UPDATE user_accounts SET scout_approved_streak_count = 0 WHERE user_id = :scout_uid')
                    ->execute([':scout_uid' => (int)$disputed_row['claimed_by_scout_id']]);
            }
            $database_connection->prepare("
                INSERT INTO account_activity_ledger (user_id, bucket_type, entry_type, amount_delta, related_recon_request_id, created_at)
                VALUES (:uid, 'check_pass', 'request_refund', :passes, :id, :created_at)
            ")->execute([
                ':uid' => (int)$disputed_row['requester_user_id'],
                ':passes' => (int)$disputed_row['pass_cost_count'],
                ':id' => $recon_request_id,
                ':created_at' => $current_manila_time,
            ]);
        }
        $database_connection->exec('COMMIT');
    } catch (Throwable $resolve_error) {
        $database_connection->exec('ROLLBACK');
        send_json_response(['error' => 'Could not resolve dispute.'], 500);
    }
    send_json_response(['status' => 'resolved', 'resolution' => $resolution]);
}

if ($admin_action === 'fulfill_load_redemption') {
    $redemption_id = (int)($request_data['redemption_id'] ?? 0);
    $reference_number = trim((string)($request_data['external_fulfillment_reference'] ?? ''));
    if ($redemption_id <= 0 || $reference_number === '') {
        send_json_response(['error' => 'Provide redemption ID and telco load reference number.'], 422);
    }

    $fulfill_query = $database_connection->prepare("
        UPDATE reward_redemption_requests
        SET fulfillment_status = 'fulfilled',
            external_fulfillment_reference = :reference_number,
            fulfilled_at = :fulfilled_at
        WHERE redemption_id = :redemption_id AND fulfillment_status = 'pending'
    ");
    $fulfill_query->execute([
        ':reference_number' => substr($reference_number, 0, 80),
        ':fulfilled_at' => $current_manila_time,
        ':redemption_id' => $redemption_id,
    ]);
    if ($fulfill_query->rowCount() !== 1) {
        send_json_response(['error' => 'Pending load redemption not found.'], 404);
    }
    send_json_response(['status' => 'fulfilled', 'redemption_id' => $redemption_id]);
}

if ($admin_action === 'reject_load_redemption') {
    $redemption_id = (int)($request_data['redemption_id'] ?? 0);
    $rejection_reason = trim((string)($request_data['reason'] ?? 'Unable to complete load delivery'));
    if ($redemption_id <= 0) {
        send_json_response(['error' => 'Provide a valid redemption ID to reject.'], 422);
    }

    $database_connection->exec('BEGIN IMMEDIATE');
    try {
        $lookup_redemption = $database_connection->prepare("
            SELECT redemption_id, scout_user_id, point_cost, reward_label
            FROM reward_redemption_requests
            WHERE redemption_id = :redemption_id AND fulfillment_status = 'pending'
        ");
        $lookup_redemption->execute([':redemption_id' => $redemption_id]);
        $pending_redemption = $lookup_redemption->fetch();
        if (!$pending_redemption) {
            $database_connection->exec('ROLLBACK');
            send_json_response(['error' => 'Pending load redemption not found.'], 404);
        }

        $reject_query = $database_connection->prepare("
            UPDATE reward_redemption_requests
            SET fulfillment_status = 'rejected',
                external_fulfillment_reference = :reason_note,
                fulfilled_at = :resolved_at
            WHERE redemption_id = :redemption_id AND fulfillment_status = 'pending'
        ");
        $reject_query->execute([
            ':reason_note' => mb_substr($rejection_reason, 0, 80),
            ':resolved_at' => $current_manila_time,
            ':redemption_id' => $redemption_id,
        ]);
        if ($reject_query->rowCount() !== 1) {
            $database_connection->exec('ROLLBACK');
            send_json_response(['error' => 'Redemption was already processed.'], 409);
        }

        $refund_points = (int)$pending_redemption['point_cost'];
        $scout_uid = (int)$pending_redemption['scout_user_id'];
        $database_connection->prepare('UPDATE user_accounts SET earned_reward_points = earned_reward_points + :points WHERE user_id = :uid')
            ->execute([':points' => $refund_points, ':uid' => $scout_uid]);
        $database_connection->prepare("
            INSERT INTO account_activity_ledger (user_id, bucket_type, entry_type, amount_delta, external_payment_reference, created_at)
            VALUES (:uid, 'scout_reward_points', 'redemption_refund', :points, :ref, :created_at)
        ")->execute([
            ':uid' => $scout_uid,
            ':points' => $refund_points,
            ':ref' => 'REDEMPTION_REJECT_' . $redemption_id,
            ':created_at' => $current_manila_time,
        ]);
        $database_connection->exec('COMMIT');
    } catch (Throwable $reject_error) {
        if ($database_connection->inTransaction()) {
            $database_connection->exec('ROLLBACK');
        }
        send_json_response(['error' => 'Could not reject and refund load redemption.'], 500);
    }

    record_system_error_or_event_log(
        $database_connection,
        'warning',
        'admin_console',
        "Load redemption #{$redemption_id} rejected and {$pending_redemption['point_cost']} pts refunded",
        mb_substr($rejection_reason, 0, 120)
    );
    send_json_response(['status' => 'rejected', 'redemption_id' => $redemption_id]);
}

if ($admin_action === 'add_voucher_codes') {
    $reward_label = trim((string)($request_data['reward_label'] ?? ''));
    $point_cost = (int)($request_data['point_cost'] ?? 0);
    $raw_codes_text = trim((string)($request_data['voucher_codes_text'] ?? ''));

    if (strlen($reward_label) < 3 || $point_cost < 15 || $point_cost > 1000 || $raw_codes_text === '') {
        send_json_response(['error' => 'Provide reward label, valid point cost (15-1000), and at least one voucher code.'], 422);
    }

    $code_lines = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $raw_codes_text) ?: [])));
    $inserted_count = 0;
    $insert_voucher = $database_connection->prepare("
        INSERT OR IGNORE INTO reward_voucher_inventory (reward_label, point_cost, voucher_code)
        VALUES (:reward_label, :point_cost, :voucher_code)
    ");

    foreach ($code_lines as $single_code) {
        if ($single_code === '') {
            continue;
        }
        $insert_voucher->execute([
            ':reward_label' => substr($reward_label, 0, 80),
            ':point_cost' => $point_cost,
            ':voucher_code' => substr($single_code, 0, 120),
        ]);
        if ($insert_voucher->rowCount() === 1) {
            $inserted_count++;
        }
    }

    send_json_response(['status' => 'added', 'inserted_code_count' => $inserted_count], 201);
}

if ($admin_action === 'add_point_of_interest') {
    $location_name = trim((string)($request_data['location_name'] ?? ''));
    $district_label = trim((string)($request_data['district_label'] ?? ''));
    $exterior_vantage_note = trim((string)($request_data['exterior_vantage_note'] ?? ''));
    $latitude = (float)($request_data['latitude'] ?? 0);
    $longitude = (float)($request_data['longitude'] ?? 0);
    $allowed_radius = max(50, min(300, (int)($request_data['allowed_radius_meters'] ?? 200)));

    if (strlen($location_name) < 4 || strlen($district_label) < 2 || strlen($exterior_vantage_note) < 10) {
        send_json_response(['error' => 'Provide location name, district, and clear outdoor sidewalk vantage note.'], 422);
    }
    if ($latitude < 4.0 || $latitude > 22.0 || $longitude < 116.0 || $longitude > 127.0) {
        send_json_response(['error' => 'Coordinates must be inside the Philippines.'], 422);
    }

    $insert_poi = $database_connection->prepare("
        INSERT INTO approved_points_of_interest
            (location_name, district_label, exterior_vantage_note, latitude, longitude, allowed_radius_meters, is_active)
        VALUES
            (:location_name, :district_label, :exterior_vantage_note, :latitude, :longitude, :allowed_radius_meters, 1)
    ");
    try {
        $insert_poi->execute([
            ':location_name' => substr($location_name, 0, 120),
            ':district_label' => substr($district_label, 0, 60),
            ':exterior_vantage_note' => substr($exterior_vantage_note, 0, 200),
            ':latitude' => $latitude,
            ':longitude' => $longitude,
            ':allowed_radius_meters' => $allowed_radius,
        ]);
    } catch (Throwable $duplicate_error) {
        send_json_response(['error' => 'A spot with that name already exists.'], 409);
    }

    send_json_response(['status' => 'created', 'point_of_interest_id' => (int)$database_connection->lastInsertId()], 201);
}

if ($admin_action === 'review_pass_topup') {
    $topup_id = (int)($request_data['topup_id'] ?? 0);
    $decision = trim((string)($request_data['decision'] ?? ''));
    if ($topup_id <= 0 || !in_array($decision, ['approve', 'reject'], true)) {
        send_json_response(['error' => 'Provide top-up ID and decision (approve or reject).'], 422);
    }

    $admin_user_id = (int)$current_user['user_id'];
    $database_connection->exec('BEGIN IMMEDIATE');
    try {
        $lookup = $database_connection->prepare("
            SELECT topup_id, user_id, pass_count, gcash_reference_number
            FROM manual_pass_bundle_topups
            WHERE topup_id = :topup_id AND topup_status = 'pending'
        ");
        $lookup->execute([':topup_id' => $topup_id]);
        $topup_row = $lookup->fetch();
        if (!$topup_row) {
            $database_connection->exec('ROLLBACK');
            send_json_response(['error' => 'Pending pass top-up not found.'], 404);
        }

        if ($decision === 'approve') {
            $max_passes_cap = (int)get_safety_setting_value($database_connection, 'max_passes_per_account', '20');
            $balance_check = $database_connection->prepare('SELECT check_pass_balance FROM user_accounts WHERE user_id = :user_id');
            $balance_check->execute([':user_id' => (int)$topup_row['user_id']]);
            $current_user_passes = (int)$balance_check->fetchColumn();
            if (($current_user_passes + (int)$topup_row['pass_count']) > $max_passes_cap) {
                $database_connection->exec('ROLLBACK');
                send_json_response(['error' => "Approving this top-up would exceed the account cap of {$max_passes_cap} passes."], 422);
            }

            $approve_topup_update = $database_connection->prepare("
                UPDATE manual_pass_bundle_topups
                SET topup_status = 'approved', reviewed_by_admin_id = :admin_id, reviewed_at = :reviewed_at
                WHERE topup_id = :topup_id AND topup_status = 'pending'
            ");
            $approve_topup_update->execute([
                ':admin_id' => $admin_user_id,
                ':reviewed_at' => $current_manila_time,
                ':topup_id' => $topup_id,
            ]);
            if ($approve_topup_update->rowCount() !== 1) {
                $database_connection->exec('ROLLBACK');
                send_json_response(['error' => 'Pass top-up was already reviewed.'], 409);
            }

            $database_connection->prepare('UPDATE user_accounts SET check_pass_balance = check_pass_balance + :passes WHERE user_id = :user_id')
                ->execute([
                    ':passes' => (int)$topup_row['pass_count'],
                    ':user_id' => (int)$topup_row['user_id'],
                ]);

            $database_connection->prepare("
                INSERT INTO account_activity_ledger (user_id, bucket_type, entry_type, amount_delta, external_payment_reference, created_at)
                VALUES (:user_id, 'check_pass', 'pass_purchase', :passes, :gcash_ref, :created_at)
            ")->execute([
                ':user_id' => (int)$topup_row['user_id'],
                ':passes' => (int)$topup_row['pass_count'],
                ':gcash_ref' => (string)$topup_row['gcash_reference_number'],
                ':created_at' => $current_manila_time,
            ]);
        } else {
            $reject_topup_update = $database_connection->prepare("
                UPDATE manual_pass_bundle_topups
                SET topup_status = 'rejected', reviewed_by_admin_id = :admin_id, reviewed_at = :reviewed_at
                WHERE topup_id = :topup_id AND topup_status = 'pending'
            ");
            $reject_topup_update->execute([
                ':admin_id' => $admin_user_id,
                ':reviewed_at' => $current_manila_time,
                ':topup_id' => $topup_id,
            ]);
            if ($reject_topup_update->rowCount() !== 1) {
                $database_connection->exec('ROLLBACK');
                send_json_response(['error' => 'Pass top-up was already reviewed.'], 409);
            }
        }
        $database_connection->exec('COMMIT');
        send_json_response(['status' => $decision === 'approve' ? 'approved' : 'rejected', 'topup_id' => $topup_id]);
    } catch (Throwable $error) {
        $database_connection->exec('ROLLBACK');
        send_json_response(['error' => 'Could not review pass top-up.'], 500);
    }
}

if ($admin_action === 'review_spot_suggestion') {
    $suggestion_id = (int)($request_data['suggestion_id'] ?? 0);
    $decision = trim((string)($request_data['decision'] ?? ''));
    if ($suggestion_id <= 0 || !in_array($decision, ['approve', 'reject'], true)) {
        send_json_response(['error' => 'Provide suggestion ID and decision (approve or reject).'], 422);
    }

    $admin_user_id = (int)$current_user['user_id'];
    $database_connection->exec('BEGIN IMMEDIATE');
    try {
        $lookup = $database_connection->prepare("
            SELECT suggestion_id, location_name, district_label, exterior_vantage_note, latitude, longitude
            FROM community_spot_suggestions
            WHERE suggestion_id = :suggestion_id AND suggestion_status = 'pending'
        ");
        $lookup->execute([':suggestion_id' => $suggestion_id]);
        $suggestion = $lookup->fetch();
        if (!$suggestion) {
            $database_connection->exec('ROLLBACK');
            send_json_response(['error' => 'Pending spot suggestion not found.'], 404);
        }

        $update_suggestion = $database_connection->prepare("
            UPDATE community_spot_suggestions
            SET suggestion_status = :status, reviewed_by_admin_id = :admin_id, reviewed_at = :reviewed_at
            WHERE suggestion_id = :suggestion_id AND suggestion_status = 'pending'
        ");
        $update_suggestion->execute([
            ':status' => $decision === 'approve' ? 'approved' : 'rejected',
            ':admin_id' => $admin_user_id,
            ':reviewed_at' => $current_manila_time,
            ':suggestion_id' => $suggestion_id,
        ]);
        if ($update_suggestion->rowCount() !== 1) {
            $database_connection->exec('ROLLBACK');
            send_json_response(['error' => 'Spot suggestion was already reviewed.'], 409);
        }

        if ($decision === 'approve') {
            $insert_poi = $database_connection->prepare("
                INSERT OR IGNORE INTO approved_points_of_interest
                    (location_name, district_label, exterior_vantage_note, latitude, longitude, allowed_radius_meters, is_active)
                VALUES
                    (:location_name, :district_label, :exterior_vantage_note, :latitude, :longitude, 250, 1)
            ");
            $insert_poi->execute([
                ':location_name' => $suggestion['location_name'],
                ':district_label' => $suggestion['district_label'],
                ':exterior_vantage_note' => $suggestion['exterior_vantage_note'],
                ':latitude' => $suggestion['latitude'],
                ':longitude' => $suggestion['longitude'],
            ]);
        }
        $database_connection->exec('COMMIT');
    } catch (Throwable $suggestion_error) {
        $database_connection->exec('ROLLBACK');
        send_json_response(['error' => 'Could not review spot suggestion.'], 500);
    }
    record_system_error_or_event_log(
        $database_connection,
        'info',
        'admin_console',
        "Spot suggestion #{$suggestion_id} {$decision}d",
        (string)$suggestion['location_name']
    );
    send_json_response(['status' => $decision === 'approve' ? 'approved' : 'rejected', 'suggestion_id' => $suggestion_id]);
}

if ($admin_action === 'create_user_account') {
    $raw_login_identifier = trim((string)($request_data['username'] ?? ''));
    $raw_password = (string)($request_data['password'] ?? '');
    $raw_display_name = trim((string)($request_data['display_name'] ?? ''));
    $raw_pass_balance = $request_data['check_pass_balance'] ?? null;

    $digits_only_identifier = preg_replace('/\D+/', '', $raw_login_identifier);
    $is_mobile_number_format = preg_match('/^09\d{9}$/', $digits_only_identifier) === 1
        && preg_match('/^[0-9\s\-()+]+$/', $raw_login_identifier) === 1;
    $normalized_login_identifier = $is_mobile_number_format
        ? $digits_only_identifier
        : strtolower($raw_login_identifier);

    $is_valid_username_format = preg_match('/^[a-z][a-z0-9._-]{2,31}$/', $normalized_login_identifier) === 1;
    if (!$is_mobile_number_format && !$is_valid_username_format) {
        send_json_response([
            'error' => 'Username must be 3-32 characters starting with a letter (letters, numbers, ., _, -) or a valid 09XXXXXXXXX mobile number.',
        ], 422);
    }
    if (
        $normalized_login_identifier === 'admin'
        || $normalized_login_identifier === 'deleted'
        || str_starts_with($normalized_login_identifier, 'deleted_')
    ) {
        send_json_response(['error' => 'That username is reserved by the system. Choose another username.'], 422);
    }

    if (strlen($raw_password) < 6 || strlen($raw_password) > 72) {
        send_json_response(['error' => 'Password must be between 6 and 72 characters long.'], 422);
    }

    $final_display_name = $raw_display_name !== '' ? $raw_display_name : $normalized_login_identifier;
    if (mb_strlen($final_display_name) < 2 || mb_strlen($final_display_name) > 60) {
        send_json_response(['error' => 'Display name must be between 2 and 60 characters.'], 422);
    }

    if (
        $raw_pass_balance === null
        || $raw_pass_balance === ''
        || !is_numeric($raw_pass_balance)
        || (int)$raw_pass_balance != (float)$raw_pass_balance
    ) {
        send_json_response(['error' => 'Enter a whole number for the Check Pass balance (0 to 10000).'], 422);
    }
    $starting_pass_balance = (int)$raw_pass_balance;
    if ($starting_pass_balance < 0 || $starting_pass_balance > 10000) {
        send_json_response(['error' => 'Check Pass balance must be between 0 and 10000.'], 422);
    }

    $database_connection->exec('BEGIN IMMEDIATE');
    try {
        $duplicate_lookup = $database_connection->prepare('SELECT user_id FROM user_accounts WHERE LOWER(mobile_number) = :login_identifier LIMIT 1');
        $duplicate_lookup->execute([':login_identifier' => $normalized_login_identifier]);
        if ($duplicate_lookup->fetch()) {
            $database_connection->exec('ROLLBACK');
            send_json_response(['error' => 'That username or mobile number already exists.'], 409);
        }

        $insert_user_query = $database_connection->prepare("
            INSERT INTO user_accounts
                (mobile_number, password_hash, display_name, check_pass_balance, earned_reward_points, is_admin, created_at)
            VALUES
                (:login_identifier, :password_hash, :display_name, :starting_pass_balance, 0, 0, :created_at)
        ");
        $insert_user_query->execute([
            ':login_identifier' => $normalized_login_identifier,
            ':password_hash' => password_hash($raw_password, PASSWORD_DEFAULT),
            ':display_name' => $final_display_name,
            ':starting_pass_balance' => $starting_pass_balance,
            ':created_at' => $current_manila_time,
        ]);
        $created_user_id = (int)$database_connection->lastInsertId();

        if ($starting_pass_balance > 0) {
            $insert_ledger_query = $database_connection->prepare("
                INSERT INTO account_activity_ledger
                    (user_id, bucket_type, entry_type, amount_delta, external_payment_reference, created_at)
                VALUES
                    (:user_id, 'check_pass', 'beta_grant', :amount_delta, 'admin_create_user', :created_at)
            ");
            $insert_ledger_query->execute([
                ':user_id' => $created_user_id,
                ':amount_delta' => $starting_pass_balance,
                ':created_at' => $current_manila_time,
            ]);
        }

        $database_connection->exec('COMMIT');
    } catch (Throwable $create_user_error) {
        if ($database_connection->inTransaction()) {
            $database_connection->exec('ROLLBACK');
        }
        send_json_response(['error' => 'Could not create user account.'], 500);
    }

    record_system_error_or_event_log(
        $database_connection,
        'info',
        'admin_console',
        "Admin created user {$final_display_name} ({$normalized_login_identifier}) with {$starting_pass_balance} passes",
        "created_user_id={$created_user_id}"
    );
    send_json_response([
        'status' => 'created',
        'user_id' => $created_user_id,
        'username' => $normalized_login_identifier,
        'display_name' => $final_display_name,
        'check_pass_balance' => $starting_pass_balance,
    ], 201);
}

if ($admin_action === 'set_user_check_pass_balance') {
    $target_user_id = (int)($request_data['target_user_id'] ?? 0);
    $raw_pass_balance = $request_data['check_pass_balance'] ?? null;
    if ($target_user_id <= 0) {
        send_json_response(['error' => 'Provide a valid target user ID.'], 422);
    }
    if (
        $raw_pass_balance === null
        || $raw_pass_balance === ''
        || !is_numeric($raw_pass_balance)
        || (int)$raw_pass_balance != (float)$raw_pass_balance
    ) {
        send_json_response(['error' => 'Enter a whole number for the Check Pass balance (0 to 10000).'], 422);
    }
    $desired_pass_balance = (int)$raw_pass_balance;
    if ($desired_pass_balance < 0 || $desired_pass_balance > 10000) {
        send_json_response(['error' => 'Check Pass balance must be between 0 and 10000.'], 422);
    }

    $database_connection->exec('BEGIN IMMEDIATE');
    try {
        $lookup_target = $database_connection->prepare('SELECT user_id, display_name, mobile_number, check_pass_balance FROM user_accounts WHERE user_id = :user_id');
        $lookup_target->execute([':user_id' => $target_user_id]);
        $target_row = $lookup_target->fetch();
        if (!$target_row) {
            $database_connection->exec('ROLLBACK');
            send_json_response(['error' => 'User account not found.'], 404);
        }

        $previous_pass_balance = (int)$target_row['check_pass_balance'];
        $pass_balance_delta = $desired_pass_balance - $previous_pass_balance;

        if ($pass_balance_delta !== 0) {
            $database_connection->prepare('UPDATE user_accounts SET check_pass_balance = :new_balance WHERE user_id = :user_id')
                ->execute([
                    ':new_balance' => $desired_pass_balance,
                    ':user_id' => $target_user_id,
                ]);

            $database_connection->prepare("
                INSERT INTO account_activity_ledger
                    (user_id, bucket_type, entry_type, amount_delta, external_payment_reference, created_at)
                VALUES
                    (:user_id, 'check_pass', 'beta_grant', :amount_delta, 'admin_set_pass_balance', :created_at)
            ")->execute([
                ':user_id' => $target_user_id,
                ':amount_delta' => $pass_balance_delta,
                ':created_at' => $current_manila_time,
            ]);
        }

        $database_connection->exec('COMMIT');
    } catch (Throwable $balance_update_error) {
        if ($database_connection->inTransaction()) {
            $database_connection->exec('ROLLBACK');
        }
        send_json_response(['error' => 'Could not update Check Pass balance.'], 500);
    }

    record_system_error_or_event_log(
        $database_connection,
        'info',
        'admin_console',
        "Admin set passes for {$target_row['display_name']} ({$target_row['mobile_number']}) from {$previous_pass_balance} to {$desired_pass_balance}",
        "target_user_id={$target_user_id}"
    );
    send_json_response([
        'status' => 'updated',
        'target_user_id' => $target_user_id,
        'previous_pass_balance' => $previous_pass_balance,
        'check_pass_balance' => $desired_pass_balance,
    ]);
}

if ($admin_action === 'toggle_user_suspension') {
    $target_user_id = (int)($request_data['target_user_id'] ?? 0);
    $should_suspend = !empty($request_data['is_suspended']) ? 1 : 0;
    if ($target_user_id <= 0) {
        send_json_response(['error' => 'Provide a valid target user ID.'], 422);
    }
    if ($target_user_id === (int)$current_user['user_id']) {
        send_json_response(['error' => 'You cannot suspend your own active admin account.'], 422);
    }

    $lookup_target = $database_connection->prepare('SELECT user_id, display_name, mobile_number, is_admin FROM user_accounts WHERE user_id = :user_id');
    $lookup_target->execute([':user_id' => $target_user_id]);
    $target_row = $lookup_target->fetch();
    if (!$target_row) {
        send_json_response(['error' => 'User account not found.'], 404);
    }

    $database_connection->prepare('UPDATE user_accounts SET is_account_suspended = :suspended WHERE user_id = :user_id')
        ->execute([':suspended' => $should_suspend, ':user_id' => $target_user_id]);

    if ($should_suspend === 1) {
        revoke_all_mobile_auth_tokens_for_user($database_connection, $target_user_id, null);
        ensure_mobile_support_tables_exist($database_connection);
        $database_connection->prepare('DELETE FROM mobile_push_tokens WHERE user_id = :user_id')
            ->execute([':user_id' => $target_user_id]);
    }

    $status_verb = $should_suspend === 1 ? 'suspended' : 'restored';
    record_system_error_or_event_log(
        $database_connection,
        $should_suspend === 1 ? 'warning' : 'info',
        'admin_console',
        "User {$target_row['display_name']} ({$target_row['mobile_number']}) {$status_verb}",
        "target_user_id={$target_user_id}"
    );
    send_json_response(['status' => $status_verb, 'target_user_id' => $target_user_id, 'is_suspended' => $should_suspend === 1]);
}

if ($admin_action === 'toggle_spot_active') {
    $point_of_interest_id = (int)($request_data['point_of_interest_id'] ?? 0);
    $is_active = !empty($request_data['is_active']) ? 1 : 0;
    if ($point_of_interest_id <= 0) {
        send_json_response(['error' => 'Provide a valid spot ID.'], 422);
    }

    $update_spot = $database_connection->prepare('UPDATE approved_points_of_interest SET is_active = :is_active WHERE point_of_interest_id = :spot_id');
    $update_spot->execute([':is_active' => $is_active, ':spot_id' => $point_of_interest_id]);
    if ($update_spot->rowCount() !== 1) {
        send_json_response(['error' => 'Approved spot not found.'], 404);
    }

    record_system_error_or_event_log(
        $database_connection,
        'info',
        'admin_console',
        "Spot #{$point_of_interest_id} " . ($is_active === 1 ? 'activated' : 'paused')
    );
    send_json_response(['status' => 'updated', 'point_of_interest_id' => $point_of_interest_id, 'is_active' => $is_active === 1]);
}

if ($admin_action === 'review_restricted_area_appeal') {
    ensure_extended_platform_tables_and_columns($database_connection);
    $appeal_id = (int)($request_data['appeal_id'] ?? 0);
    $decision = trim((string)($request_data['decision'] ?? ''));
    $resolution_note = trim((string)($request_data['admin_resolution_note'] ?? ''));
    if ($appeal_id <= 0 || !in_array($decision, ['approved_public', 'confirmed_restricted', 'confirmed_private'], true)) {
        send_json_response(['error' => 'Provide valid appeal_id and decision (approved_public, confirmed_restricted, confirmed_private).'], 422);
    }

    $lookup_appeal = $database_connection->prepare('SELECT * FROM restricted_area_appeals WHERE appeal_id = :id');
    $lookup_appeal->execute([':id' => $appeal_id]);
    $appeal_row = $lookup_appeal->fetch();
    if (!$appeal_row) {
        send_json_response(['error' => 'Restricted-area appeal not found.'], 404);
    }

    $database_connection->prepare("
        UPDATE restricted_area_appeals
        SET appeal_status = :status,
            reviewed_by_admin_id = :admin_id,
            admin_resolution_note = :note,
            reviewed_at = :reviewed_at
        WHERE appeal_id = :id
    ")->execute([
        ':status' => $decision,
        ':admin_id' => (int)$current_user['user_id'],
        ':note' => mb_substr($resolution_note ?: "Reviewed as {$decision}", 0, 220),
        ':reviewed_at' => $current_manila_time,
        ':id' => $appeal_id,
    ]);

    $zone_is_allowed = $decision === 'approved_public';
    $zone_kind = $decision === 'approved_public' ? 'public' : ($decision === 'confirmed_private' ? 'private' : 'restricted');
    $zone_bounds = $zone_is_allowed
        ? null
        : build_bounds_from_radius_meters((float)$appeal_row['latitude'], (float)$appeal_row['longitude'], 35);
    if ($zone_is_allowed) {
        ensure_ai_restricted_area_cache_table($database_connection);
        $database_connection->prepare("
            DELETE FROM ai_restricted_area_cache
            WHERE is_allowed = 0
              AND verified_by != 'admin_appeal_review'
              AND south_lat IS NOT NULL AND east_lng IS NOT NULL
              AND south_lat <= :lat_max AND north_lat >= :lat_min
              AND west_lng <= :lng_max AND east_lng >= :lng_min
        ")->execute([
            ':lat_max' => (float)$appeal_row['latitude'] + 0.0001,
            ':lat_min' => (float)$appeal_row['latitude'] - 0.0001,
            ':lng_max' => (float)$appeal_row['longitude'] + 0.0001,
            ':lng_min' => (float)$appeal_row['longitude'] - 0.0001,
        ]);
    }
    save_cached_restricted_area_verdict(
        $database_connection,
        (float)$appeal_row['latitude'],
        (float)$appeal_row['longitude'],
        $zone_is_allowed,
        $zone_kind,
        (string)$appeal_row['location_label'],
        'Philippines',
        $resolution_note ?: "Admin verified classification: {$zone_kind}",
        $zone_bounds,
        'admin_appeal_review'
    );

    record_system_error_or_event_log(
        $database_connection,
        'info',
        'admin_console',
        "Restricted-area appeal #{$appeal_id} resolved as {$decision}",
        (string)$appeal_row['location_label']
    );
    send_json_response(['status' => 'reviewed', 'appeal_id' => $appeal_id, 'decision' => $decision]);
}

if ($admin_action === 'manual_resolve_request') {
    ensure_extended_platform_tables_and_columns($database_connection);
    $recon_request_id = (int)($request_data['recon_request_id'] ?? 0);
    $resolution = trim((string)($request_data['resolution'] ?? ''));
    $reason_note = trim((string)($request_data['reason'] ?? ''));
    if ($recon_request_id <= 0 || !in_array($resolution, ['refund_and_expire', 'force_approve'], true) || mb_strlen($reason_note) < 5) {
        send_json_response(['error' => 'Provide recon_request_id, resolution (refund_and_expire or force_approve), and a clear reason (5+ chars).'], 422);
    }

    $database_connection->exec('BEGIN IMMEDIATE');
    try {
        $req_lookup = $database_connection->prepare('SELECT * FROM recon_requests WHERE recon_request_id = :id');
        $req_lookup->execute([':id' => $recon_request_id]);
        $target_req = $req_lookup->fetch();
        if (!$target_req || in_array((string)$target_req['request_status'], ['approved', 'expired', 'cancelled_unsafe'], true)) {
            $database_connection->exec('ROLLBACK');
            send_json_response(['error' => 'Request not found or already in a final state.'], 409);
        }

        if ($resolution === 'refund_and_expire') {
            $database_connection->prepare("
                UPDATE recon_requests
                SET request_status = 'expired', resolved_at = :now, withdrawal_reason = :reason
                WHERE recon_request_id = :id
            ")->execute([':now' => $current_manila_time, ':reason' => mb_substr($reason_note, 0, 80), ':id' => $recon_request_id]);
            $database_connection->prepare('UPDATE user_accounts SET check_pass_balance = check_pass_balance + :passes WHERE user_id = :uid')
                ->execute([':passes' => (int)$target_req['pass_cost_count'], ':uid' => (int)$target_req['requester_user_id']]);
            if (!empty($target_req['claimed_by_scout_id'])) {
                clawback_scout_clip_points_if_previously_awarded(
                    $database_connection,
                    (int)$target_req['claimed_by_scout_id'],
                    $recon_request_id,
                    $current_manila_time
                );
            }
            $database_connection->prepare("
                INSERT INTO account_activity_ledger (user_id, bucket_type, entry_type, amount_delta, related_recon_request_id, external_payment_reference, created_at)
                VALUES (:uid, 'check_pass', 'request_refund', :passes, :id, :ref, :created_at)
            ")->execute([
                ':uid' => (int)$target_req['requester_user_id'],
                ':passes' => (int)$target_req['pass_cost_count'],
                ':id' => $recon_request_id,
                ':ref' => 'ADMIN_MANUAL_RESOLVE',
                ':created_at' => $current_manila_time,
            ]);
        } else {
            if (empty($target_req['claimed_by_scout_id'])) {
                $database_connection->exec('ROLLBACK');
                send_json_response(['error' => 'Cannot force-approve a request with no assigned Scout.'], 422);
            }
            $database_connection->prepare("
                UPDATE recon_requests SET request_status = 'approved', resolved_at = :now WHERE recon_request_id = :id
            ")->execute([':now' => $current_manila_time, ':id' => $recon_request_id]);
            award_scout_clip_points_and_streak_bonus(
                $database_connection,
                (int)$target_req['claimed_by_scout_id'],
                $recon_request_id,
                (int)$target_req['scout_reward_points'],
                $current_manila_time
            );
        }
        $database_connection->exec('COMMIT');
    } catch (Throwable $manual_err) {
        if ($database_connection->inTransaction()) {
            $database_connection->exec('ROLLBACK');
        }
        send_json_response(['error' => 'Could not manually resolve request.'], 500);
    }

    record_system_error_or_event_log(
        $database_connection,
        'warning',
        'admin_console',
        "Admin manually resolved request #{$recon_request_id} ({$resolution})",
        mb_substr($reason_note, 0, 200)
    );
    send_json_response(['status' => 'resolved', 'recon_request_id' => $recon_request_id, 'resolution' => $resolution]);
}

if ($admin_action === 'moderate_community_update') {
    ensure_extended_platform_tables_and_columns($database_connection);
    $update_id = (int)($request_data['update_id'] ?? 0);
    $new_status = trim((string)($request_data['moderation_status'] ?? ''));
    if ($update_id <= 0 || !in_array($new_status, ['active', 'removed'], true)) {
        send_json_response(['error' => 'Provide valid update_id and moderation_status (active or removed).'], 422);
    }
    $mod_query = $database_connection->prepare('UPDATE community_street_updates SET moderation_status = :status WHERE update_id = :id');
    $mod_query->execute([':status' => $new_status, ':id' => $update_id]);
    if ($mod_query->rowCount() !== 1) {
        send_json_response(['error' => 'Community street update not found.'], 404);
    }
    record_system_error_or_event_log(
        $database_connection,
        'info',
        'admin_console',
        "Community street update #{$update_id} set to {$new_status}"
    );
    send_json_response(['status' => 'updated', 'update_id' => $update_id, 'moderation_status' => $new_status]);
}

if ($admin_action === 'review_beta_access_request') {
    ensure_extended_platform_tables_and_columns($database_connection);
    $beta_request_id = (int)($request_data['request_id'] ?? 0);
    $decision = trim((string)($request_data['decision'] ?? ''));
    $admin_note = mb_substr(trim((string)($request_data['admin_note'] ?? '')), 0, 200);
    if ($beta_request_id <= 0 || !in_array($decision, ['approve', 'reject', 'revoke', 'regenerate_apk_link'], true)) {
        send_json_response(['error' => 'Provide valid request_id and decision (approve, reject, revoke, regenerate_apk_link).'], 422);
    }

    $lookup_request = $database_connection->prepare('SELECT * FROM beta_access_requests WHERE request_id = :id LIMIT 1');
    $lookup_request->execute([':id' => $beta_request_id]);
    $beta_request_row = $lookup_request->fetch();
    if (!$beta_request_row) {
        send_json_response(['error' => 'Beta access request not found.'], 404);
    }

    $admin_user_id = (int)$current_user['user_id'];
    if ($decision === 'approve' || $decision === 'regenerate_apk_link') {
        $raw_apk_token = bin2hex(random_bytes(24));
        $hashed_apk_token = hash('sha256', $raw_apk_token);
        $apk_token_expires_at = date('Y-m-d H:i:s', time() + (14 * 86400));

        $approve_stmt = $database_connection->prepare("
            UPDATE beta_access_requests
            SET request_status = 'approved',
                apk_download_token_hash = :token_hash,
                apk_token_expires_at = :expires_at,
                reviewed_by_admin_id = :admin_id,
                admin_note = CASE WHEN :admin_note != '' THEN :admin_note ELSE admin_note END,
                reviewed_at = :reviewed_at
            WHERE request_id = :id
        ");
        $approve_stmt->execute([
            ':token_hash' => $hashed_apk_token,
            ':expires_at' => $apk_token_expires_at,
            ':admin_id' => $admin_user_id,
            ':admin_note' => $admin_note,
            ':reviewed_at' => $current_manila_time,
            ':id' => $beta_request_id,
        ]);

        record_system_error_or_event_log(
            $database_connection,
            'info',
            'admin_console',
            "Beta access request #{$beta_request_id} ({$beta_request_row['requester_name']}) {$decision}",
            (string)$beta_request_row['email_address']
        );

        send_json_response([
            'status' => 'approved',
            'request_id' => $beta_request_id,
            'requester_name' => (string)$beta_request_row['requester_name'],
            'mobile_number' => (string)$beta_request_row['mobile_number'],
            'email_address' => (string)$beta_request_row['email_address'],
            'apk_download_path' => '/api/download_approved_beta_apk.php?token=' . $raw_apk_token,
            'apk_token_expires_at' => $apk_token_expires_at,
        ]);
    }

    $next_status = $decision === 'reject' ? 'rejected' : 'revoked';
    $reject_stmt = $database_connection->prepare("
        UPDATE beta_access_requests
        SET request_status = :next_status,
            apk_download_token_hash = NULL,
            apk_token_expires_at = NULL,
            reviewed_by_admin_id = :admin_id,
            admin_note = CASE WHEN :admin_note != '' THEN :admin_note ELSE admin_note END,
            reviewed_at = :reviewed_at
        WHERE request_id = :id
    ");
    $reject_stmt->execute([
        ':next_status' => $next_status,
        ':admin_id' => $admin_user_id,
        ':admin_note' => $admin_note,
        ':reviewed_at' => $current_manila_time,
        ':id' => $beta_request_id,
    ]);

    record_system_error_or_event_log(
        $database_connection,
        'warning',
        'admin_console',
        "Beta access request #{$beta_request_id} set to {$next_status}"
    );
    send_json_response(['status' => $next_status, 'request_id' => $beta_request_id]);
}

if ($admin_action === 'save_beta_access_and_apk_settings') {
    $is_invite_only = !empty($request_data['is_invite_only_beta_enabled']) ? '1' : '0';
    $apk_download_url = trim((string)($request_data['apk_download_url'] ?? ''));
    $apk_version_label = mb_substr(trim((string)($request_data['apk_version_label'] ?? '1.0.0-beta')), 0, 40);
    $apk_sha256_checksum = preg_replace('/[^a-fA-F0-9]/', '', trim((string)($request_data['apk_sha256_checksum'] ?? '')));
    $beta_contact_email = strtolower(trim((string)($request_data['beta_contact_email'] ?? 'support@pacheck.ph')));

    if ($apk_download_url !== '' && !is_safe_https_apk_download_url($apk_download_url)) {
        send_json_response(['error' => 'APK download URL must be a valid https:// link (or leave blank to use local private storage).'], 422);
    }
    if ($apk_sha256_checksum !== '' && strlen($apk_sha256_checksum) !== 64) {
        send_json_response(['error' => 'SHA-256 checksum must be exactly 64 hex characters (or leave blank).'], 422);
    }
    if ($beta_contact_email === '' || filter_var($beta_contact_email, FILTER_VALIDATE_EMAIL) === false) {
        send_json_response(['error' => 'Provide a valid contact email address.'], 422);
    }
    if ($apk_version_label === '') {
        $apk_version_label = '1.0.0-beta';
    }

    $upsert_setting = $database_connection->prepare("
        INSERT INTO system_safety_settings (setting_key, setting_value, updated_at)
        VALUES (:setting_key, :setting_value, :updated_at)
        ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value, updated_at = excluded.updated_at
    ");
    $settings_to_save = [
        'is_invite_only_beta_enabled' => $is_invite_only,
        'beta_apk_download_url' => $apk_download_url,
        'beta_apk_version_label' => $apk_version_label,
        'beta_apk_sha256_checksum' => strtolower($apk_sha256_checksum),
        'beta_contact_email' => $beta_contact_email,
    ];
    foreach ($settings_to_save as $setting_key => $setting_value) {
        $upsert_setting->execute([
            ':setting_key' => $setting_key,
            ':setting_value' => $setting_value,
            ':updated_at' => $current_manila_time,
        ]);
    }

    record_system_error_or_event_log(
        $database_connection,
        'info',
        'admin_console',
        'Closed beta & Android APK settings updated',
        'invite_only=' . $is_invite_only . ' version=' . $apk_version_label
    );

    send_json_response([
        'status' => 'updated',
        'beta_apk_config' => get_beta_access_and_apk_config($database_connection),
    ]);
}

if ($admin_action === 'publish_legal_document_version') {
    ensure_legal_compliance_tables_and_seed_versions($database_connection);
    $document_type = trim((string)($request_data['document_type'] ?? ''));
    $version_label = trim((string)($request_data['version'] ?? ''));
    $title = trim((string)($request_data['title'] ?? ''));
    $summary_of_changes = trim((string)($request_data['summary_of_changes'] ?? ''));
    $raw_content_text = trim((string)($request_data['content_text'] ?? ''));
    $requires_reacceptance = ($request_data['requires_reacceptance'] ?? true) === true ? 1 : 0;

    if (!in_array($document_type, ['terms', 'privacy'], true)) {
        send_json_response(['error' => 'Choose document_type "terms" or "privacy".'], 422);
    }
    if (!preg_match('/^[0-9]{1,3}\.[0-9]{1,3}(\.[0-9]{1,3})?$/', $version_label)) {
        send_json_response(['error' => 'Version must use semantic format such as 1.1.0 or 2.0.0.'], 422);
    }
    if (mb_strlen($title) < 4 || mb_strlen($title) > 120) {
        send_json_response(['error' => 'Provide a document title between 4 and 120 characters.'], 422);
    }
    if (mb_strlen($summary_of_changes) < 10 || mb_strlen($summary_of_changes) > 300) {
        send_json_response(['error' => 'Provide a clear summary of changes (10 to 300 characters) for users.'], 422);
    }
    if (mb_strlen($raw_content_text) < 80 || mb_strlen($raw_content_text) > 60000) {
        send_json_response(['error' => 'Provide full legal document text (at least 80 characters).'], 422);
    }

    // Convert plain text paragraphs / "## Heading" lines into safe escaped HTML so XSS cannot be injected into public legal pages.
    $lines = preg_split("/\r\n|\r|\n/", $raw_content_text) ?: [];
    $html_blocks = [];
    foreach ($lines as $line) {
        $trimmed_line = trim($line);
        if ($trimmed_line === '') {
            continue;
        }
        if (str_starts_with($trimmed_line, '## ')) {
            $heading_text = htmlspecialchars(trim(substr($trimmed_line, 3)), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $html_blocks[] = "<h2>{$heading_text}</h2>";
        } else {
            $paragraph_text = htmlspecialchars($trimmed_line, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $html_blocks[] = "<p>{$paragraph_text}</p>";
        }
    }
    $safe_content_html = "<section>\n" . implode("\n", $html_blocks) . "\n</section>";

    $target_table = ($document_type === 'terms') ? 'terms_versions' : 'privacy_versions';
    $admin_user_id = (int)$current_user['user_id'];

    $database_connection->exec('BEGIN IMMEDIATE');
    try {
        $dup_check = $database_connection->prepare("SELECT id FROM {$target_table} WHERE version = :version LIMIT 1");
        $dup_check->execute([':version' => $version_label]);
        if ($dup_check->fetch()) {
            $database_connection->exec('ROLLBACK');
            send_json_response(['error' => "Version {$version_label} already exists. Use a higher version number."], 409);
        }

        // Archive previously published row (preserving its immutable content_html and effective dates).
        $database_connection->exec("UPDATE {$target_table} SET status = 'archived' WHERE status = 'published'");

        $insert_version = $database_connection->prepare("
            INSERT INTO {$target_table}
                (version, title, summary_of_changes, content_html, effective_at, published_at, status, requires_reacceptance, created_by_admin_id)
            VALUES
                (:version, :title, :summary, :content_html, :effective_at, :published_at, 'published', :requires_reacceptance, :admin_id)
        ");
        $insert_version->execute([
            ':version' => $version_label,
            ':title' => $title,
            ':summary' => $summary_of_changes,
            ':content_html' => $safe_content_html,
            ':effective_at' => $current_manila_time,
            ':published_at' => $current_manila_time,
            ':requires_reacceptance' => $requires_reacceptance,
            ':admin_id' => $admin_user_id,
        ]);
        $new_version_id = (int)$database_connection->lastInsertId();
        $database_connection->exec('COMMIT');
    } catch (Throwable $publish_error) {
        if ($database_connection->inTransaction()) {
            $database_connection->exec('ROLLBACK');
        }
        send_json_response(['error' => 'Could not publish legal document version.'], 500);
    }

    record_system_error_or_event_log(
        $database_connection,
        'info',
        'legal_compliance',
        "Published {$document_type} v{$version_label} (requires_reacceptance={$requires_reacceptance})",
        mb_substr($summary_of_changes, 0, 120),
        $admin_user_id
    );

    send_json_response([
        'status' => 'published',
        'document_type' => $document_type,
        'version_id' => $new_version_id,
        'version' => $version_label,
        'legal_compliance_overview' => build_admin_legal_compliance_overview($database_connection),
    ], 201);
}

if ($admin_action === 'clear_system_logs') {
    ensure_system_error_logs_table_exists($database_connection);
    $deleted_count = (int)$database_connection->exec('DELETE FROM system_error_and_event_logs');
    record_system_error_or_event_log(
        $database_connection,
        'info',
        'admin_console',
        "Admin cleared {$deleted_count} historical system log entries"
    );
    send_json_response(['status' => 'cleared', 'deleted_count' => $deleted_count]);
}

send_json_response(['error' => 'Unknown admin action.'], 422);
