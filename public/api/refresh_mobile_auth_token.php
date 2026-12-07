<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response(['error' => 'Use POST to refresh a mobile session token.'], 405);
}

require_valid_csrf_and_origin_for_post(true, false);
ensure_mobile_support_tables_exist($database_connection);

$request_data = read_json_request_body();
$raw_refresh_token = trim((string)($request_data['refresh_token'] ?? ''));
$device_label = trim((string)($request_data['device_label'] ?? 'Android'));

if (strlen($raw_refresh_token) < 32) {
    send_json_response(['error' => 'Missing or invalid refresh token. Sign in again.'], 401);
}

$hashed_refresh_token = hash('sha256', $raw_refresh_token);
$current_manila_time = date('Y-m-d H:i:s');

$database_connection->exec('BEGIN IMMEDIATE');
try {
    $token_lookup = $database_connection->prepare("
        SELECT t.token_id, t.user_id, t.token_family_id, t.refresh_expires_at, t.revoked_at,
               u.is_account_suspended
        FROM mobile_auth_tokens t
        JOIN user_accounts u ON u.user_id = t.user_id
        WHERE t.refresh_token_hash = :refresh_token_hash
        LIMIT 1
    ");
    $token_lookup->execute([':refresh_token_hash' => $hashed_refresh_token]);
    $token_row = $token_lookup->fetch();

    if (!$token_row) {
        $database_connection->exec('ROLLBACK');
        send_json_response(['error' => 'Session expired. Please sign in again.'], 401);
    }

    // Revoke the entire token family immediately if an already-rotated refresh token is replayed.
    if (!empty($token_row['revoked_at'])) {
        $revoke_family_query = $database_connection->prepare("
            UPDATE mobile_auth_tokens
            SET revoked_at = :revoked_at
            WHERE token_family_id = :token_family_id AND revoked_at IS NULL
        ");
        $revoke_family_query->execute([
            ':revoked_at' => $current_manila_time,
            ':token_family_id' => (string)$token_row['token_family_id'],
        ]);
        $database_connection->exec('COMMIT');
        send_json_response(['error' => 'Session was reset for security. Please sign in again.'], 401);
    }

    if ((string)$token_row['refresh_expires_at'] <= $current_manila_time) {
        $database_connection->exec('ROLLBACK');
        send_json_response(['error' => 'Session expired. Please sign in again.'], 401);
    }

    if ((int)$token_row['is_account_suspended'] === 1) {
        $database_connection->exec('ROLLBACK');
        send_json_response(['error' => 'This account is suspended pending a safety review.'], 403);
    }

    $revoke_previous_query = $database_connection->prepare("
        UPDATE mobile_auth_tokens
        SET revoked_at = :revoked_at
        WHERE token_id = :token_id
    ");
    $revoke_previous_query->execute([
        ':revoked_at' => $current_manila_time,
        ':token_id' => (int)$token_row['token_id'],
    ]);

    $rotated_tokens = issue_mobile_access_and_refresh_tokens(
        $database_connection,
        (int)$token_row['user_id'],
        $device_label,
        (string)$token_row['token_family_id']
    );

    $database_connection->exec('COMMIT');
} catch (Throwable $rotation_error) {
    if ($database_connection->inTransaction()) {
        $database_connection->exec('ROLLBACK');
    }
    send_json_response(['error' => 'Unable to refresh session right now.'], 500);
}

send_json_response([
    'status' => 'refreshed',
    'mobile_tokens' => $rotated_tokens,
]);
