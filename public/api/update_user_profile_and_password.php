<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response(['error' => 'Use POST to update your profile or password.'], 405);
}

$current_user = require_authenticated_user($database_connection);
require_valid_csrf_and_origin_for_post(true, true);
$current_user_id = (int)$current_user['user_id'];
$request_data = read_json_request_body();
$update_action = trim((string)($request_data['action'] ?? ''));

if ($update_action === 'update_display_name') {
    $new_display_name = trim((string)($request_data['display_name'] ?? ''));
    if (mb_strlen($new_display_name) < 2 || mb_strlen($new_display_name) > 60) {
        send_json_response(['error' => 'Display name must be between 2 and 60 characters.'], 422);
    }

    $update_name_query = $database_connection->prepare('UPDATE user_accounts SET display_name = :display_name WHERE user_id = :user_id');
    $update_name_query->execute([
        ':display_name' => $new_display_name,
        ':user_id' => $current_user_id,
    ]);

    send_json_response([
        'status' => 'updated',
        'display_name' => $new_display_name,
        'message' => 'Profile name updated.',
    ]);
}

if ($update_action === 'change_password') {
    $current_password = (string)($request_data['current_password'] ?? '');
    $new_password = (string)($request_data['new_password'] ?? '');

    if (strlen($new_password) < 6 || strlen($new_password) > 128) {
        send_json_response(['error' => 'New password must be at least 6 characters long.'], 422);
    }

    $hash_lookup = $database_connection->prepare('SELECT password_hash FROM user_accounts WHERE user_id = :user_id');
    $hash_lookup->execute([':user_id' => $current_user_id]);
    $stored_hash = (string)$hash_lookup->fetchColumn();

    if (!password_verify($current_password, $stored_hash)) {
        send_json_response(['error' => 'Current password is incorrect.'], 401);
    }

    $update_password_query = $database_connection->prepare('UPDATE user_accounts SET password_hash = :new_hash WHERE user_id = :user_id');
    $update_password_query->execute([
        ':new_hash' => password_hash($new_password, PASSWORD_DEFAULT),
        ':user_id' => $current_user_id,
    ]);

    session_regenerate_id(true);
    send_json_response([
        'status' => 'password_updated',
        'message' => 'Password changed successfully.',
    ]);
}

if ($update_action === 'update_heat_presence_preference') {
    ensure_heat_presence_column_exists($database_connection);
    $share_presence_flag = !empty($request_data['share_coarse_heat_presence']) ? 1 : 0;
    $update_presence_query = $database_connection->prepare(
        'UPDATE user_accounts SET share_coarse_heat_presence = :share_flag WHERE user_id = :user_id'
    );
    $update_presence_query->execute([
        ':share_flag' => $share_presence_flag,
        ':user_id' => $current_user_id,
    ]);

    send_json_response([
        'status' => 'updated',
        'share_coarse_heat_presence' => $share_presence_flag === 1,
        'message' => $share_presence_flag === 1
            ? 'Coarse ~1 km Scout Heat Zone presence enabled.'
            : 'Coarse Scout Heat Zone presence paused.',
    ]);
}

send_json_response(['error' => 'Unknown profile action.'], 422);
