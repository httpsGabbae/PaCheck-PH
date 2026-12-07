<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response(['error' => 'Use POST to approve or report a clip.'], 405);
}

$current_user = require_authenticated_user($database_connection);
require_valid_csrf_and_origin_for_post(true, true);
$request_data = read_json_request_body();
$recon_request_id = (int)($request_data['recon_request_id'] ?? 0);
$decision = trim((string)($request_data['decision'] ?? ''));
$dispute_reason = trim((string)($request_data['dispute_reason'] ?? ''));
$requester_user_id = (int)$current_user['user_id'];
$current_manila_time = date('Y-m-d H:i:s');

if ($recon_request_id <= 0 || !in_array($decision, ['approve', 'dispute'], true)) {
    send_json_response(['error' => 'Specify a valid check ID and decision (approve or dispute).'], 422);
}

$database_connection->exec('BEGIN IMMEDIATE');
try {
    $allowed_lookup_statuses = $decision === 'approve'
        ? "request_status = 'submitted'"
        : "request_status IN ('submitted', 'approved') AND dispute_reason IS NULL AND (video_expires_at IS NULL OR video_expires_at > :current_time)";
    $lookup_query = $database_connection->prepare("
        SELECT recon_request_id, claimed_by_scout_id, scout_reward_points, request_status
        FROM recon_requests
        WHERE recon_request_id = :recon_request_id
          AND requester_user_id = :requester_user_id
          AND {$allowed_lookup_statuses}
    ");
    $lookup_params = [
        ':recon_request_id' => $recon_request_id,
        ':requester_user_id' => $requester_user_id,
    ];
    if ($decision !== 'approve') {
        $lookup_params[':current_time'] = $current_manila_time;
    }
    $lookup_query->execute($lookup_params);
    $submitted_request = $lookup_query->fetch();

    if (!$submitted_request) {
        $database_connection->exec('ROLLBACK');
        send_json_response(['error' => 'Submitted clip not found or already resolved.'], 409);
    }

    if ($decision === 'approve') {
        $approve_query = $database_connection->prepare("
            UPDATE recon_requests
            SET request_status = 'approved', resolved_at = :resolved_at
            WHERE recon_request_id = :recon_request_id AND request_status = 'submitted'
        ");
        $approve_query->execute([
            ':resolved_at' => $current_manila_time,
            ':recon_request_id' => $recon_request_id,
        ]);

        if ($approve_query->rowCount() !== 1) {
            $database_connection->exec('ROLLBACK');
            send_json_response(['error' => 'Submitted clip was already resolved.'], 409);
        }

        $award_summary = award_scout_clip_points_and_streak_bonus(
            $database_connection,
            (int)$submitted_request['claimed_by_scout_id'],
            $recon_request_id,
            (int)$submitted_request['scout_reward_points'],
            $current_manila_time
        );

        $database_connection->exec('COMMIT');
        $bonus_note = $award_summary['streak_bonus_points'] > 0
            ? " (+{$award_summary['streak_bonus_points']} streak bonus!)"
            : '';
        send_json_response([
            'status' => 'approved',
            'streak_bonus_points' => $award_summary['streak_bonus_points'],
            'message' => "Clip approved. Scout earned {$award_summary['base_points']} reward points{$bonus_note}.",
        ]);
    }

    $thirty_days_ago = date('Y-m-d H:i:s', time() - (30 * 86400));
    $rolling_dispute_query = $database_connection->prepare("
        SELECT COUNT(*) FROM recon_requests
        WHERE requester_user_id = :requester_user_id
          AND dispute_reason IS NOT NULL
          AND created_at >= :thirty_days_ago
    ");
    $rolling_dispute_query->execute([
        ':requester_user_id' => $requester_user_id,
        ':thirty_days_ago' => $thirty_days_ago,
    ]);
    $rolling_dispute_count = (int)$rolling_dispute_query->fetchColumn();
    if ($rolling_dispute_count >= 3) {
        $database_connection->exec('ROLLBACK');
        send_json_response(['error' => 'Monthly dispute limit (3) reached. Contact support for manual help.'], 429);
    }

    $allowed_reasons = ['wrong_location', 'unusable_or_fake', 'inappropriate_or_privacy'];
    if (!in_array($dispute_reason, $allowed_reasons, true)) {
        $dispute_reason = 'unusable_or_fake';
    }

    $mark_disputed_query = $database_connection->prepare("
        UPDATE recon_requests
        SET request_status = 'disputed', dispute_reason = :dispute_reason
        WHERE recon_request_id = :recon_request_id
          AND request_status IN ('submitted', 'approved')
          AND dispute_reason IS NULL
    ");
    $mark_disputed_query->execute([
        ':dispute_reason' => $dispute_reason,
        ':recon_request_id' => $recon_request_id,
    ]);

    if ($mark_disputed_query->rowCount() !== 1) {
        $database_connection->exec('ROLLBACK');
        send_json_response(['error' => 'Submitted clip was already resolved.'], 409);
    }

    $sync_disputes = $database_connection->prepare("
        UPDATE user_accounts
        SET dispute_count_last_30_days = :rolling_count
        WHERE user_id = :requester_user_id
    ");
    $sync_disputes->execute([
        ':rolling_count' => $rolling_dispute_count + 1,
        ':requester_user_id' => $requester_user_id,
    ]);

    // Immediately revoke any temporary private share links for a disputed/reported clip.
    ensure_extended_platform_tables_and_columns($database_connection);
    $database_connection->prepare("
        UPDATE temporary_clip_share_links
        SET revoked_at = :revoked_at
        WHERE recon_request_id = :recon_request_id AND revoked_at IS NULL
    ")->execute([
        ':revoked_at' => $current_manila_time,
        ':recon_request_id' => $recon_request_id,
    ]);

    $database_connection->exec('COMMIT');
    send_json_response([
        'status' => 'disputed',
        'message' => 'Flagged for admin review. Scout points are held until verification finishes.',
    ]);
} catch (Throwable $database_error) {
    $database_connection->exec('ROLLBACK');
    send_json_response(['error' => 'Could not save your clip decision.'], 500);
}
