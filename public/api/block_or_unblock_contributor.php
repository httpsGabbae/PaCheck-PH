<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

$current_user = require_authenticated_user($database_connection);
ensure_mobile_support_tables_exist($database_connection);
$current_user_id = (int)$current_user['user_id'];

$list_blocked_contributors = static function (PDO $db, int $blocker_id): array {
    $query = $db->prepare("
        SELECT b.blocked_user_id, u.display_name, b.reason_note, b.created_at
        FROM blocked_contributors b
        JOIN user_accounts u ON u.user_id = b.blocked_user_id
        WHERE b.blocker_user_id = :blocker_id
        ORDER BY b.created_at DESC
    ");
    $query->execute([':blocker_id' => $blocker_id]);
    return $query->fetchAll();
};

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    send_json_response([
        'blocked_contributors' => $list_blocked_contributors($database_connection, $current_user_id),
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response(['error' => 'Use GET or POST to manage blocked contributors.'], 405);
}

require_valid_csrf_and_origin_for_post(true, true);
$request_data = read_json_request_body();
$block_action = trim((string)($request_data['action'] ?? 'block'));
$target_user_id = (int)($request_data['target_user_id'] ?? 0);
$reason_note = mb_substr(trim((string)($request_data['reason_note'] ?? '')), 0, 140);

if ($target_user_id <= 0 || $target_user_id === $current_user_id) {
    send_json_response(['error' => 'Choose a valid contributor account to update.'], 422);
}

if ($block_action === 'block') {
    $target_exists = $database_connection->prepare('SELECT user_id FROM user_accounts WHERE user_id = :target_id');
    $target_exists->execute([':target_id' => $target_user_id]);
    if (!$target_exists->fetch()) {
        send_json_response(['error' => 'Contributor account not found.'], 404);
    }

    $insert_block = $database_connection->prepare("
        INSERT OR REPLACE INTO blocked_contributors (blocker_user_id, blocked_user_id, reason_note, created_at)
        VALUES (:blocker_id, :blocked_id, :reason_note, :created_at)
    ");
    $insert_block->execute([
        ':blocker_id' => $current_user_id,
        ':blocked_id' => $target_user_id,
        ':reason_note' => $reason_note !== '' ? $reason_note : null,
        ':created_at' => date('Y-m-d H:i:s'),
    ]);

    send_json_response([
        'status' => 'blocked',
        'blocked_user_id' => $target_user_id,
        'blocked_contributors' => $list_blocked_contributors($database_connection, $current_user_id),
        'message' => 'Contributor blocked. Their clips and requests are now hidden for you.',
    ]);
}

if ($block_action === 'unblock') {
    $delete_block = $database_connection->prepare("
        DELETE FROM blocked_contributors
        WHERE blocker_user_id = :blocker_id AND blocked_user_id = :blocked_id
    ");
    $delete_block->execute([
        ':blocker_id' => $current_user_id,
        ':blocked_id' => $target_user_id,
    ]);

    send_json_response([
        'status' => 'unblocked',
        'unblocked_user_id' => $target_user_id,
        'blocked_contributors' => $list_blocked_contributors($database_connection, $current_user_id),
        'message' => 'Contributor unblocked.',
    ]);
}

send_json_response(['error' => 'Use action "block" or "unblock".'], 422);
