<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response(['error' => 'Use POST to register or clear a mobile push token.'], 405);
}

$current_user = require_authenticated_user($database_connection);
require_valid_csrf_and_origin_for_post(true, true);
ensure_mobile_support_tables_exist($database_connection);

$current_user_id = (int)$current_user['user_id'];
$request_data = read_json_request_body();
$action = trim((string)($request_data['action'] ?? 'register'));
$fcm_token = trim((string)($request_data['fcm_registration_token'] ?? ''));

if ($action === 'clear') {
    if ($fcm_token !== '') {
        $database_connection->prepare('DELETE FROM mobile_push_tokens WHERE user_id = :user_id AND fcm_registration_token = :token')
            ->execute([':user_id' => $current_user_id, ':token' => $fcm_token]);
    } else {
        $database_connection->prepare('DELETE FROM mobile_push_tokens WHERE user_id = :user_id')
            ->execute([':user_id' => $current_user_id]);
    }
    send_json_response(['status' => 'cleared']);
}

if (strlen($fcm_token) < 20 || strlen($fcm_token) > 512) {
    send_json_response(['error' => 'Provide a valid push notification registration token.'], 422);
}

$current_manila_time = date('Y-m-d H:i:s');
$upsert_token = $database_connection->prepare("
    INSERT INTO mobile_push_tokens (user_id, fcm_registration_token, platform, updated_at, created_at)
    VALUES (:user_id, :fcm_token, 'android', :updated_at, :created_at)
    ON CONFLICT(fcm_registration_token) DO UPDATE SET
        user_id = excluded.user_id,
        updated_at = excluded.updated_at
");
$upsert_token->execute([
    ':user_id' => $current_user_id,
    ':fcm_token' => $fcm_token,
    ':updated_at' => $current_manila_time,
    ':created_at' => $current_manila_time,
]);

send_json_response([
    'status' => 'registered',
    'platform' => 'android',
]);
