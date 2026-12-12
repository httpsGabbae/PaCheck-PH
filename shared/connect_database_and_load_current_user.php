<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Manila');

$project_root_directory = dirname(__DIR__);
$private_storage_directory = $project_root_directory . '/private_storage';
$raw_uploads_directory = $private_storage_directory . '/raw_uploads_temp';
$blurred_videos_directory = $private_storage_directory . '/blurred_recon_videos';
$sqlite_database_path = $private_storage_directory . '/micro_recon_database.sqlite';

require_once __DIR__ . '/classify_restricted_area_with_mapbox_and_gemini.php';
require_once __DIR__ . '/inspect_openfreemap_tile_restricted_zones.php';
require_once __DIR__ . '/pacheck_ph_extended_platform_helpers.php';
require_once __DIR__ . '/pacheck_ph_legal_compliance_helpers.php';

function is_local_development_environment(): bool
{
    $config = load_external_api_keys_config();
    return ($config['app_env'] ?? 'production') === 'local';
}

function is_ip_address_in_trusted_proxy_list(string $candidate_ip_address): bool
{
    $trimmed_ip = trim($candidate_ip_address);
    if ($trimmed_ip === '' || filter_var($trimmed_ip, FILTER_VALIDATE_IP) === false) {
        return false;
    }
    $config = load_external_api_keys_config();
    $configured_trusted_proxies = is_array($config['trusted_proxy_ips'] ?? null) ? $config['trusted_proxy_ips'] : [];
    if (in_array($trimmed_ip, $configured_trusted_proxies, true)) {
        return true;
    }
    if (in_array('private', $configured_trusted_proxies, true)) {
        $is_public_internet_address = filter_var(
            $trimmed_ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) !== false;
        if (!$is_public_internet_address) {
            return true;
        }
        $ipv4_integer = ip2long($trimmed_ip);
        if ($ipv4_integer !== false) {
            // Also trust RFC 6598 CGNAT proxy range (100.64.0.0/10), used by Railway and cloud edge proxies.
            return ($ipv4_integer & 0xFFC00000) === ip2long('100.64.0.0');
        }
    }
    return false;
}

function is_request_from_trusted_proxy(): bool
{
    $remote_address = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
    return is_ip_address_in_trusted_proxy_list($remote_address);
}

function is_https_request(): bool
{
    $https_flag = strtolower(trim((string)($_SERVER['HTTPS'] ?? '')));
    if ($https_flag !== '' && $https_flag !== 'off') {
        return true;
    }
    if ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443) {
        return true;
    }
    if (is_request_from_trusted_proxy()) {
        $forwarded_proto = strtolower(trim((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));
        if ($forwarded_proto === 'https') {
            return true;
        }
    }
    return false;
}

if (!file_exists($sqlite_database_path)) {
    require_once $project_root_directory . '/database/initialize_micro_recon_sqlite_database.php';
}

if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
    session_set_cookie_params([
        'lifetime' => 604800,
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => is_https_request(),
        'path' => '/',
    ]);
    session_start();
}

function open_micro_recon_sqlite_connection(string $sqlite_database_path): PDO
{
    $connection = new PDO('sqlite:' . $sqlite_database_path);
    $connection->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $connection->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $connection->setAttribute(PDO::ATTR_TIMEOUT, 10);
    $connection->exec('PRAGMA journal_mode = WAL;');
    $connection->exec('PRAGMA busy_timeout = 10000;');
    $connection->exec('PRAGMA foreign_keys = ON;');
    return $connection;
}

$database_connection = open_micro_recon_sqlite_connection($sqlite_database_path);

function ensure_recon_processing_column_exists(PDO $database_connection): void
{
    static $has_checked_column = false;
    if ($has_checked_column) {
        return;
    }
    $columns = array_column($database_connection->query('PRAGMA table_info(recon_requests)')->fetchAll(), 'name');
    if (!in_array('processing_started_at', $columns, true)) {
        $database_connection->exec('ALTER TABLE recon_requests ADD COLUMN processing_started_at TEXT NULL');
    }
    $has_checked_column = true;
}

function ensure_heat_presence_column_exists(PDO $database_connection): void
{
    static $has_checked_heat_column = false;
    if ($has_checked_heat_column) {
        return;
    }
    $user_columns = array_column($database_connection->query('PRAGMA table_info(user_accounts)')->fetchAll(), 'name');
    if (!in_array('share_coarse_heat_presence', $user_columns, true)) {
        $database_connection->exec('ALTER TABLE user_accounts ADD COLUMN share_coarse_heat_presence INTEGER NOT NULL DEFAULT 0');
    }
    if (!in_array('mobile_verified_at', $user_columns, true)) {
        $database_connection->exec('ALTER TABLE user_accounts ADD COLUMN mobile_verified_at TEXT NULL');
    }
    $has_checked_heat_column = true;
}

function ensure_mobile_support_tables_exist(PDO $database_connection): void
{
    static $has_checked_mobile_tables = false;
    if ($has_checked_mobile_tables) {
        return;
    }
    ensure_heat_presence_column_exists($database_connection);
    $database_connection->exec("
        CREATE TABLE IF NOT EXISTS mobile_auth_tokens (
            token_id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            token_family_id TEXT NOT NULL,
            access_token_hash TEXT NOT NULL UNIQUE,
            refresh_token_hash TEXT NOT NULL UNIQUE,
            device_label TEXT NULL,
            access_expires_at TEXT NOT NULL,
            refresh_expires_at TEXT NOT NULL,
            revoked_at TEXT NULL,
            created_at TEXT NOT NULL,
            FOREIGN KEY (user_id) REFERENCES user_accounts(user_id)
        );
        CREATE INDEX IF NOT EXISTS index_mobile_tokens_user_family ON mobile_auth_tokens (user_id, token_family_id);

        CREATE TABLE IF NOT EXISTS otp_verification_challenges (
            challenge_id INTEGER PRIMARY KEY AUTOINCREMENT,
            mobile_number TEXT NOT NULL,
            purpose TEXT NOT NULL CHECK (purpose IN ('login', 'register')),
            otp_code_hash TEXT NOT NULL,
            attempt_count INTEGER NOT NULL DEFAULT 0,
            expires_at TEXT NOT NULL,
            consumed_at TEXT NULL,
            client_ip_address TEXT NULL,
            created_at TEXT NOT NULL
        );
        CREATE INDEX IF NOT EXISTS index_otp_challenges_mobile_created ON otp_verification_challenges (mobile_number, created_at DESC);

        CREATE TABLE IF NOT EXISTS blocked_contributors (
            blocker_user_id INTEGER NOT NULL,
            blocked_user_id INTEGER NOT NULL,
            reason_note TEXT NULL,
            created_at TEXT NOT NULL,
            PRIMARY KEY (blocker_user_id, blocked_user_id),
            FOREIGN KEY (blocker_user_id) REFERENCES user_accounts(user_id),
            FOREIGN KEY (blocked_user_id) REFERENCES user_accounts(user_id)
        );

        CREATE TABLE IF NOT EXISTS mobile_push_tokens (
            push_token_id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            fcm_registration_token TEXT NOT NULL UNIQUE,
            platform TEXT NOT NULL DEFAULT 'android',
            updated_at TEXT NOT NULL,
            created_at TEXT NOT NULL,
            FOREIGN KEY (user_id) REFERENCES user_accounts(user_id)
        );
        CREATE INDEX IF NOT EXISTS index_mobile_push_user ON mobile_push_tokens (user_id);
    ");
    $has_checked_mobile_tables = true;
}

function extract_bearer_token_from_request_headers(): ?string
{
    $raw_authorization_header = trim((string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''));
    if ($raw_authorization_header === '' && function_exists('getallheaders')) {
        $all_headers = getallheaders();
        if (is_array($all_headers)) {
            foreach ($all_headers as $header_name => $header_value) {
                if (strtolower((string)$header_name) === 'authorization') {
                    $raw_authorization_header = trim((string)$header_value);
                    break;
                }
            }
        }
    }
    if ($raw_authorization_header === '' || !preg_match('/^Bearer\s+([A-Za-z0-9._~+\/-]{24,256})$/i', $raw_authorization_header, $token_matches)) {
        return null;
    }
    return $token_matches[1];
}

function resolve_authenticated_user_id_from_session_or_bearer(PDO $database_connection): ?int
{
    $raw_bearer_token = extract_bearer_token_from_request_headers();
    if ($raw_bearer_token !== null) {
        ensure_mobile_support_tables_exist($database_connection);
        $hashed_access_token = hash('sha256', $raw_bearer_token);
        $lookup_token_query = $database_connection->prepare("
            SELECT token_id, user_id, access_expires_at, revoked_at
            FROM mobile_auth_tokens
            WHERE access_token_hash = :access_token_hash
            LIMIT 1
        ");
        $lookup_token_query->execute([':access_token_hash' => $hashed_access_token]);
        $matched_token_row = $lookup_token_query->fetch();

        $current_manila_time = date('Y-m-d H:i:s');
        if (
            $matched_token_row
            && empty($matched_token_row['revoked_at'])
            && (string)$matched_token_row['access_expires_at'] > $current_manila_time
        ) {
            $GLOBALS['pcph_request_auth_mode'] = 'bearer';
            $GLOBALS['pcph_active_mobile_token_id'] = (int)$matched_token_row['token_id'];
            $GLOBALS['pcph_authenticated_user_id'] = (int)$matched_token_row['user_id'];
            return (int)$matched_token_row['user_id'];
        }

        // Reject invalid/expired Bearer headers instead of silently falling back to a stale cookie session.
        $GLOBALS['pcph_request_auth_mode'] = 'bearer_invalid';
        return null;
    }

    $session_user_id = $_SESSION['authenticated_user_id'] ?? null;
    if (is_int($session_user_id) || ctype_digit((string)$session_user_id)) {
        $GLOBALS['pcph_request_auth_mode'] = 'session';
        $GLOBALS['pcph_authenticated_user_id'] = (int)$session_user_id;
        return (int)$session_user_id;
    }
    return null;
}

function issue_mobile_access_and_refresh_tokens(
    PDO $database_connection,
    int $user_id,
    string $device_label = 'Android',
    ?string $existing_family_id = null
): array {
    ensure_mobile_support_tables_exist($database_connection);
    $raw_access_token = bin2hex(random_bytes(32));
    $raw_refresh_token = bin2hex(random_bytes(36));
    $token_family_id = $existing_family_id ?: bin2hex(random_bytes(16));
    $current_manila_time = date('Y-m-d H:i:s');
    $access_expires_at = date('Y-m-d H:i:s', time() + 86400);
    $refresh_expires_at = date('Y-m-d H:i:s', time() + (30 * 86400));
    $clean_device_label = mb_substr(trim($device_label) ?: 'Android', 0, 80);

    $insert_token_query = $database_connection->prepare("
        INSERT INTO mobile_auth_tokens
            (user_id, token_family_id, access_token_hash, refresh_token_hash, device_label, access_expires_at, refresh_expires_at, created_at)
        VALUES
            (:user_id, :token_family_id, :access_token_hash, :refresh_token_hash, :device_label, :access_expires_at, :refresh_expires_at, :created_at)
    ");
    $insert_token_query->execute([
        ':user_id' => $user_id,
        ':token_family_id' => $token_family_id,
        ':access_token_hash' => hash('sha256', $raw_access_token),
        ':refresh_token_hash' => hash('sha256', $raw_refresh_token),
        ':device_label' => $clean_device_label,
        ':access_expires_at' => $access_expires_at,
        ':refresh_expires_at' => $refresh_expires_at,
        ':created_at' => $current_manila_time,
    ]);

    return [
        'access_token' => $raw_access_token,
        'refresh_token' => $raw_refresh_token,
        'access_expires_at' => $access_expires_at,
        'refresh_expires_at' => $refresh_expires_at,
        'token_type' => 'Bearer',
    ];
}

function revoke_active_mobile_auth_token(PDO $database_connection): void
{
    $active_token_id = (int)($GLOBALS['pcph_active_mobile_token_id'] ?? 0);
    if ($active_token_id <= 0) {
        $raw_bearer = extract_bearer_token_from_request_headers();
        if ($raw_bearer === null) {
            return;
        }
        ensure_mobile_support_tables_exist($database_connection);
        $revoke_by_hash = $database_connection->prepare("
            UPDATE mobile_auth_tokens
            SET revoked_at = :revoked_at
            WHERE access_token_hash = :access_token_hash AND revoked_at IS NULL
        ");
        $revoke_by_hash->execute([
            ':revoked_at' => date('Y-m-d H:i:s'),
            ':access_token_hash' => hash('sha256', $raw_bearer),
        ]);
        return;
    }

    ensure_mobile_support_tables_exist($database_connection);
    $revoke_query = $database_connection->prepare("
        UPDATE mobile_auth_tokens
        SET revoked_at = :revoked_at
        WHERE token_id = :token_id AND revoked_at IS NULL
    ");
    $revoke_query->execute([
        ':revoked_at' => date('Y-m-d H:i:s'),
        ':token_id' => $active_token_id,
    ]);
}

function revoke_all_mobile_auth_tokens_for_user(
    PDO $database_connection,
    int $user_id,
    ?int $keep_token_id = null
): void {
    if ($user_id <= 0) {
        return;
    }
    ensure_mobile_support_tables_exist($database_connection);
    $revoked_at = date('Y-m-d H:i:s');
    if ($keep_token_id !== null && $keep_token_id > 0) {
        $revoke_others_query = $database_connection->prepare("
            UPDATE mobile_auth_tokens
            SET revoked_at = :revoked_at
            WHERE user_id = :user_id AND token_id != :keep_token_id AND revoked_at IS NULL
        ");
        $revoke_others_query->execute([
            ':revoked_at' => $revoked_at,
            ':user_id' => $user_id,
            ':keep_token_id' => $keep_token_id,
        ]);
        return;
    }
    $revoke_all_query = $database_connection->prepare("
        UPDATE mobile_auth_tokens
        SET revoked_at = :revoked_at
        WHERE user_id = :user_id AND revoked_at IS NULL
    ");
    $revoke_all_query->execute([
        ':revoked_at' => $revoked_at,
        ':user_id' => $user_id,
    ]);
}

function load_blocked_user_ids_for_viewer(PDO $database_connection, int $viewer_user_id): array
{
    if ($viewer_user_id <= 0) {
        return [];
    }
    ensure_mobile_support_tables_exist($database_connection);
    $blocked_query = $database_connection->prepare("
        SELECT blocked_user_id FROM blocked_contributors WHERE blocker_user_id = :viewer_id
    ");
    $blocked_query->execute([':viewer_id' => $viewer_user_id]);
    return array_map('intval', $blocked_query->fetchAll(PDO::FETCH_COLUMN));
}

function load_mutually_blocked_user_ids(PDO $database_connection, int $viewer_user_id): array
{
    if ($viewer_user_id <= 0) {
        return [];
    }
    ensure_mobile_support_tables_exist($database_connection);
    $blocked_query = $database_connection->prepare("
        SELECT blocked_user_id AS peer_user_id FROM blocked_contributors WHERE blocker_user_id = :viewer_id
        UNION
        SELECT blocker_user_id AS peer_user_id FROM blocked_contributors WHERE blocked_user_id = :viewer_id_reverse
    ");
    $blocked_query->execute([
        ':viewer_id' => $viewer_user_id,
        ':viewer_id_reverse' => $viewer_user_id,
    ]);
    return array_map('intval', $blocked_query->fetchAll(PDO::FETCH_COLUMN));
}

function create_google_service_account_oauth_token(string $service_account_json_path, string $oauth_scope): ?string
{
    if ($service_account_json_path === '' || !is_file($service_account_json_path)) {
        return null;
    }

    $cache_file_path = dirname(__DIR__) . '/private_storage/.google_oauth_cache_' . sha1($service_account_json_path . '|' . $oauth_scope) . '.json';
    if (is_file($cache_file_path)) {
        $cached_token_data = json_decode((string)@file_get_contents($cache_file_path), true);
        if (
            is_array($cached_token_data)
            && !empty($cached_token_data['access_token'])
            && (int)($cached_token_data['expires_at_epoch'] ?? 0) > (time() + 120)
        ) {
            return (string)$cached_token_data['access_token'];
        }
    }

    $service_account = json_decode((string)@file_get_contents($service_account_json_path), true);
    if (!is_array($service_account) || empty($service_account['client_email']) || empty($service_account['private_key'])) {
        return null;
    }

    $base64url_encode = static function (string $input): string {
        return rtrim(strtr(base64_encode($input), '+/', '-_'), '=');
    };
    $now_epoch = time();
    $jwt_header = $base64url_encode((string)json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
    $jwt_claims = $base64url_encode((string)json_encode([
        'iss' => (string)$service_account['client_email'],
        'scope' => $oauth_scope,
        'aud' => 'https://oauth2.googleapis.com/token',
        'iat' => $now_epoch,
        'exp' => $now_epoch + 3600,
    ]));
    $signing_input = $jwt_header . '.' . $jwt_claims;
    $signature_bytes = '';
    if (!@openssl_sign($signing_input, $signature_bytes, (string)$service_account['private_key'], OPENSSL_ALGO_SHA256)) {
        return null;
    }
    $signed_jwt = $signing_input . '.' . $base64url_encode($signature_bytes);

    $curl_handle = curl_init('https://oauth2.googleapis.com/token');
    configure_verified_https_curl($curl_handle, 4);
    curl_setopt($curl_handle, CURLOPT_POST, true);
    curl_setopt($curl_handle, CURLOPT_POSTFIELDS, http_build_query([
        'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
        'assertion' => $signed_jwt,
    ]));
    $raw_response = curl_exec($curl_handle);
    $http_status = (int)curl_getinfo($curl_handle, CURLINFO_HTTP_CODE);
    curl_close($curl_handle);

    if ($raw_response === false || $http_status !== 200) {
        return null;
    }
    $decoded = json_decode((string)$raw_response, true);
    if (!is_array($decoded) || empty($decoded['access_token'])) {
        return null;
    }
    $fresh_access_token = (string)$decoded['access_token'];
    $expires_in_seconds = max(300, min(3600, (int)($decoded['expires_in'] ?? 3600)));
    @file_put_contents(
        $cache_file_path,
        json_encode([
            'access_token' => $fresh_access_token,
            'expires_at_epoch' => time() + $expires_in_seconds,
        ]),
        LOCK_EX
    );
    return $fresh_access_token;
}

function verify_play_integrity_token_if_enabled(
    string $integrity_token,
    array $api_config,
    string $expected_mobile_number = ''
): array {
    if (empty($api_config['play_integrity_enabled']) || is_local_development_environment()) {
        return ['allowed' => true, 'mode' => 'skipped_non_enforced'];
    }
    if (trim($integrity_token) === '') {
        return ['allowed' => false, 'error' => 'Device integrity verification is required before sending an SMS code.'];
    }

    $package_name = (string)($api_config['play_integrity_package_name'] ?? 'ph.pacheck.app');
    $service_account_path = (string)($api_config['google_service_account_json_path'] ?? '');
    $oauth_token = create_google_service_account_oauth_token(
        $service_account_path,
        'https://www.googleapis.com/auth/playintegrity'
    );
    if ($oauth_token === null) {
        return ['allowed' => false, 'error' => 'Device integrity verifier is temporarily unavailable.'];
    }

    $decode_url = 'https://playintegrity.googleapis.com/v1/' . rawurlencode($package_name) . ':decodeIntegrityToken';
    $curl_handle = curl_init($decode_url);
    configure_verified_https_curl($curl_handle, 5);
    curl_setopt($curl_handle, CURLOPT_POST, true);
    curl_setopt($curl_handle, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $oauth_token,
        'Content-Type: application/json',
    ]);
    curl_setopt($curl_handle, CURLOPT_POSTFIELDS, json_encode(['integrity_token' => $integrity_token]));
    $raw_response = curl_exec($curl_handle);
    $http_status = (int)curl_getinfo($curl_handle, CURLINFO_HTTP_CODE);
    curl_close($curl_handle);

    if ($raw_response === false || $http_status !== 200) {
        return ['allowed' => false, 'error' => 'Could not verify device integrity. Please update the app and retry.'];
    }

    $decoded = json_decode((string)$raw_response, true);
    $payload = is_array($decoded['tokenPayloadExternal'] ?? null) ? $decoded['tokenPayloadExternal'] : [];
    $request_details = is_array($payload['requestDetails'] ?? null) ? $payload['requestDetails'] : [];
    $reported_package = (string)($request_details['requestPackageName'] ?? '');
    $reported_timestamp_ms = (int)($request_details['timestampMillis'] ?? 0);
    $now_ms = (int)round(microtime(true) * 1000);

    if ($reported_package !== $package_name) {
        return ['allowed' => false, 'error' => 'Device integrity package mismatch. Please use the official PaCheck PH app.'];
    }
    if ($reported_timestamp_ms <= 0 || abs($now_ms - $reported_timestamp_ms) > 180000) {
        return ['allowed' => false, 'error' => 'Device integrity check expired. Please retry sending the code.'];
    }

    if ($expected_mobile_number !== '') {
        $reported_request_hash = (string)($request_details['requestHash'] ?? $request_details['nonce'] ?? '');
        $current_minute_bucket = intdiv(time(), 60);
        $valid_hashes = [
            hash('sha256', "pacheck_otp:{$expected_mobile_number}:{$current_minute_bucket}"),
            hash('sha256', "pacheck_otp:{$expected_mobile_number}:" . ($current_minute_bucket - 1)),
            hash('sha256', "pacheck_otp:{$expected_mobile_number}:" . ($current_minute_bucket + 1)),
        ];
        $hash_matches_mobile = false;
        foreach ($valid_hashes as $candidate_hash) {
            if ($reported_request_hash !== '' && hash_equals($candidate_hash, $reported_request_hash)) {
                $hash_matches_mobile = true;
                break;
            }
        }
        if (!$hash_matches_mobile) {
            return ['allowed' => false, 'error' => 'Device integrity token did not match this verification request. Please retry.'];
        }
    }

    $app_verdict = (string)($payload['appIntegrity']['appRecognitionVerdict'] ?? '');
    $device_verdicts = is_array($payload['deviceIntegrity']['deviceRecognitionVerdict'] ?? null)
        ? $payload['deviceIntegrity']['deviceRecognitionVerdict']
        : [];
    $is_recognized_app = ($app_verdict === 'PLAY_RECOGNIZED');
    $is_valid_device = in_array('MEETS_DEVICE_INTEGRITY', $device_verdicts, true);

    if (!$is_recognized_app || !$is_valid_device) {
        return ['allowed' => false, 'error' => 'Please use the official PaCheck PH Android app on a certified device.'];
    }
    return ['allowed' => true, 'mode' => 'play_integrity_verified'];
}

function dispatch_fcm_nearby_scout_alerts(
    PDO $database_connection,
    int $requester_user_id,
    int $recon_request_id,
    string $location_name,
    float $spot_latitude,
    float $spot_longitude
): int {
    $api_config = load_external_api_keys_config();
    $fcm_dispatch_enabled = !empty($api_config['fcm_dispatch_enabled']);
    $fcm_project_id = (string)($api_config['fcm_project_id'] ?? '');
    $service_account_path = (string)($api_config['google_service_account_json_path'] ?? '');
    if (!$fcm_dispatch_enabled || $fcm_project_id === '' || $service_account_path === '' || !is_file($service_account_path)) {
        return 0;
    }

    ensure_mobile_support_tables_exist($database_connection);
    $blocked_peer_ids = load_mutually_blocked_user_ids($database_connection, $requester_user_id);
    $active_cutoff_time = date('Y-m-d H:i:s', time() - 900);
    $candidate_query = $database_connection->prepare("
        SELECT u.user_id, u.last_known_latitude, u.last_known_longitude, pt.fcm_registration_token
        FROM user_accounts u
        JOIN mobile_push_tokens pt ON pt.user_id = u.user_id
        WHERE u.is_scout_on_duty = 1
          AND u.is_account_suspended = 0
          AND u.user_id != :requester_user_id
          AND u.last_known_latitude IS NOT NULL
          AND u.last_known_longitude IS NOT NULL
          AND u.last_location_updated_at >= :active_cutoff_time
        LIMIT 25
    ");
    $candidate_query->execute([
        ':requester_user_id' => $requester_user_id,
        ':active_cutoff_time' => $active_cutoff_time,
    ]);

    $eligible_targets = [];
    foreach ($candidate_query->fetchAll() as $candidate_row) {
        if (in_array((int)$candidate_row['user_id'], $blocked_peer_ids, true)) {
            continue;
        }
        $distance_meters = calculate_distance_in_meters(
            $spot_latitude,
            $spot_longitude,
            (float)$candidate_row['last_known_latitude'],
            (float)$candidate_row['last_known_longitude']
        );
        if ($distance_meters > 500.0) {
            continue;
        }
        $eligible_targets[] = [
            'token' => (string)$candidate_row['fcm_registration_token'],
            'distance_meters' => (int)round($distance_meters),
        ];
    }
    if (empty($eligible_targets)) {
        return 0;
    }

    $oauth_token = create_google_service_account_oauth_token(
        $service_account_path,
        'https://www.googleapis.com/auth/firebase.messaging'
    );
    if ($oauth_token === null) {
        return 0;
    }

    $fcm_endpoint = 'https://fcm.googleapis.com/v1/projects/' . rawurlencode($fcm_project_id) . '/messages:send';
    $multi_handle = curl_multi_init();
    $active_handles = [];
    foreach ($eligible_targets as $target_entry) {
        $curl_handle = curl_init($fcm_endpoint);
        configure_verified_https_curl($curl_handle, 2);
        curl_setopt($curl_handle, CURLOPT_TIMEOUT_MS, 1500);
        curl_setopt($curl_handle, CURLOPT_POST, true);
        curl_setopt($curl_handle, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $oauth_token,
            'Content-Type: application/json',
        ]);
        curl_setopt($curl_handle, CURLOPT_POSTFIELDS, json_encode([
            'message' => [
                'token' => $target_entry['token'],
                'notification' => [
                    'title' => 'Nearby street check (+15 pts)',
                    'body' => "{$location_name} ({$target_entry['distance_meters']}m away)",
                ],
                'data' => [
                    'recon_request_id' => (string)$recon_request_id,
                    'location_name' => $location_name,
                ],
            ],
        ]));
        curl_multi_add_handle($multi_handle, $curl_handle);
        $active_handles[] = ['handle' => $curl_handle, 'token' => $target_entry['token']];
    }

    $running_count = null;
    do {
        $multi_status = curl_multi_exec($multi_handle, $running_count);
        if ($running_count > 0) {
            curl_multi_select($multi_handle, 0.2);
        }
    } while ($running_count > 0 && $multi_status === CURLM_OK);

    $sent_count = 0;
    $invalid_tokens_to_prune = [];
    foreach ($active_handles as $handle_entry) {
        $curl_handle = $handle_entry['handle'];
        $fcm_body = (string)curl_multi_getcontent($curl_handle);
        $fcm_status = (int)curl_getinfo($curl_handle, CURLINFO_HTTP_CODE);
        if ($fcm_status >= 200 && $fcm_status < 300) {
            $sent_count++;
        } elseif ($fcm_status === 404 || $fcm_status === 410 || str_contains($fcm_body, 'UNREGISTERED')) {
            $invalid_tokens_to_prune[] = $handle_entry['token'];
        }
        curl_multi_remove_handle($multi_handle, $curl_handle);
        curl_close($curl_handle);
    }
    curl_multi_close($multi_handle);

    if (!empty($invalid_tokens_to_prune)) {
        $prune_token_query = $database_connection->prepare('DELETE FROM mobile_push_tokens WHERE fcm_registration_token = :token');
        foreach (array_unique($invalid_tokens_to_prune) as $dead_token) {
            $prune_token_query->execute([':token' => $dead_token]);
        }
    }
    return $sent_count;
}

function build_k_anonymous_scout_heat_zones(array $online_scout_rows, int $minimum_scouts_per_cell = 3): array
{
    $cell_scouts_by_key = [];
    foreach ($online_scout_rows as $scout_row) {
        $latitude = isset($scout_row['last_known_latitude']) ? (float)$scout_row['last_known_latitude'] : null;
        $longitude = isset($scout_row['last_known_longitude']) ? (float)$scout_row['last_known_longitude'] : null;
        $scout_id = (int)($scout_row['user_id'] ?? 0);
        if ($latitude === null || $longitude === null || $scout_id <= 0) {
            continue;
        }
        // Snap onto a coarse 0.01-degree (~1.1 km) grid so exact Scout GPS is never revealed.
        $cell_lat_index = (int)floor($latitude * 100.0);
        $cell_lng_index = (int)floor($longitude * 100.0);
        $cell_key = $cell_lat_index . ':' . $cell_lng_index;
        $cell_scouts_by_key[$cell_key][$scout_id] = true;
    }

    $heat_zone_cells = [];
    foreach ($cell_scouts_by_key as $cell_key => $distinct_scout_ids) {
        $distinct_scout_count = count($distinct_scout_ids);
        // Strict RA 10173 k-anonymity floor: suppress every cell with fewer than k distinct active Scouts.
        if ($distinct_scout_count < $minimum_scouts_per_cell) {
            continue;
        }
        [$lat_idx_str, $lng_idx_str] = explode(':', $cell_key);
        $center_latitude = round(((int)$lat_idx_str + 0.5) / 100.0, 4);
        $center_longitude = round(((int)$lng_idx_str + 0.5) / 100.0, 4);
        $heat_zone_cells[] = [
            'cell_id' => $cell_key,
            'center_latitude' => $center_latitude,
            'center_longitude' => $center_longitude,
            'radius_meters' => 650,
            'activity_level' => $distinct_scout_count >= 6 ? 'busy' : 'active',
        ];
    }

    return $heat_zone_cells;
}

function ensure_rate_limit_table_exists(PDO $database_connection): void
{
    static $has_checked_rate_table = false;
    if ($has_checked_rate_table) {
        return;
    }
    $database_connection->exec("
        CREATE TABLE IF NOT EXISTS api_rate_limit_events (
            event_id INTEGER PRIMARY KEY AUTOINCREMENT,
            bucket_key TEXT NOT NULL,
            created_at_epoch INTEGER NOT NULL
        );
        CREATE INDEX IF NOT EXISTS index_rate_limit_bucket_time ON api_rate_limit_events (bucket_key, created_at_epoch);
    ");
    $has_checked_rate_table = true;
}

function check_sqlite_rate_limit_exceeded(
    PDO $database_connection,
    string $bucket_key,
    int $max_requests,
    int $window_seconds
): bool {
    ensure_rate_limit_table_exists($database_connection);
    $cutoff_epoch = time() - $window_seconds;
    $count_query = $database_connection->prepare("
        SELECT COUNT(*) FROM api_rate_limit_events
        WHERE bucket_key = :bucket_key AND created_at_epoch >= :cutoff_epoch
    ");
    $count_query->execute([
        ':bucket_key' => $bucket_key,
        ':cutoff_epoch' => $cutoff_epoch,
    ]);
    return (int)$count_query->fetchColumn() >= $max_requests;
}

function record_sqlite_rate_limit_event(
    PDO $database_connection,
    string $bucket_key,
    int $window_seconds
): void {
    ensure_rate_limit_table_exists($database_connection);
    $now_epoch = time();
    $cutoff_epoch = $now_epoch - max(60, $window_seconds);
    $database_connection->prepare("
        DELETE FROM api_rate_limit_events
        WHERE bucket_key = :bucket_key AND created_at_epoch < :cutoff_epoch
    ")->execute([
        ':bucket_key' => $bucket_key,
        ':cutoff_epoch' => $cutoff_epoch,
    ]);
    $database_connection->prepare("
        INSERT INTO api_rate_limit_events (bucket_key, created_at_epoch)
        VALUES (:bucket_key, :created_at_epoch)
    ")->execute([
        ':bucket_key' => $bucket_key,
        ':created_at_epoch' => $now_epoch,
    ]);
}

function enforce_sqlite_rate_limit(
    PDO $database_connection,
    string $bucket_key,
    int $max_requests,
    int $window_seconds,
    string $error_message = 'Too many requests. Please slow down and try again shortly.'
): void {
    ensure_rate_limit_table_exists($database_connection);
    $started_transaction = false;
    if (!$database_connection->inTransaction()) {
        $database_connection->exec('BEGIN IMMEDIATE');
        $started_transaction = true;
    }
    try {
        $exceeded = check_sqlite_rate_limit_exceeded($database_connection, $bucket_key, $max_requests, $window_seconds);
        if ($exceeded) {
            if ($started_transaction) {
                $database_connection->exec('ROLLBACK');
            }
            header('Retry-After: ' . max(5, min($window_seconds, 60)));
            send_json_response(['error' => $error_message], 429);
        }
        record_sqlite_rate_limit_event($database_connection, $bucket_key, $window_seconds);
        if ($started_transaction) {
            $database_connection->exec('COMMIT');
        }
    } catch (Throwable $rate_limit_error) {
        if ($started_transaction && $database_connection->inTransaction()) {
            $database_connection->exec('ROLLBACK');
        }
        throw $rate_limit_error;
    }
}

function try_consume_nominatim_slot(PDO $database_connection): bool
{
    // Respect OpenStreetMap Nominatim's 1 request/second application-wide usage policy.
    if (check_sqlite_rate_limit_exceeded($database_connection, 'nominatim_global_1s', 1, 1)) {
        return false;
    }
    record_sqlite_rate_limit_event($database_connection, 'nominatim_global_1s', 60);
    return true;
}

function get_or_create_session_csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function require_valid_csrf_and_origin_for_post(
    bool $require_json_content_type = true,
    bool $require_csrf_token = true
): void {
    if (PHP_SAPI === 'cli') {
        return;
    }

    $origin_header = trim((string)($_SERVER['HTTP_ORIGIN'] ?? ''));
    $server_host = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? '')));
    if ($origin_header !== '' && $server_host !== '') {
        $origin_parts = parse_url($origin_header);
        $origin_scheme = strtolower((string)($origin_parts['scheme'] ?? ''));
        $expected_scheme = is_https_request() ? 'https' : 'http';
        $origin_host = strtolower((string)($origin_parts['host'] ?? ''));
        $origin_port = isset($origin_parts['port']) ? ':' . $origin_parts['port'] : '';
        $origin_host_with_port = $origin_host . $origin_port;
        $scheme_matches = ($origin_scheme === $expected_scheme);
        $host_matches = ($origin_host_with_port === $server_host || $origin_host === $server_host);
        if (!$scheme_matches || !$host_matches) {
            send_json_response(['error' => 'Cross-origin request blocked.'], 403);
        }
    }

    if ($require_json_content_type) {
        $content_type = strtolower(trim((string)($_SERVER['CONTENT_TYPE'] ?? '')));
        if (!str_starts_with($content_type, 'application/json')) {
            send_json_response(['error' => 'Use Content-Type: application/json for this endpoint.'], 415);
        }
    }

    if ($require_csrf_token && (($GLOBALS['pcph_request_auth_mode'] ?? '') !== 'bearer')) {
        $expected_token = (string)($_SESSION['csrf_token'] ?? '');
        $provided_token = trim((string)($_SERVER['HTTP_X_PCPH_CSRF_TOKEN'] ?? ''));
        if ($expected_token === '' || $provided_token === '' || !hash_equals($expected_token, $provided_token)) {
            send_json_response(['error' => 'Security token expired or missing. Refresh the page and try again.'], 403);
        }
    }
}

function ensure_system_error_logs_table_exists(PDO $database_connection): void
{
    static $has_verified_logs_table = false;
    if ($has_verified_logs_table) {
        return;
    }
    $database_connection->exec("
        CREATE TABLE IF NOT EXISTS system_error_and_event_logs (
            log_id INTEGER PRIMARY KEY AUTOINCREMENT,
            severity TEXT NOT NULL CHECK (severity IN ('error', 'warning', 'info')),
            source_component TEXT NOT NULL,
            event_summary TEXT NOT NULL,
            detail_context TEXT NULL,
            actor_user_id INTEGER NULL,
            client_ip_address TEXT NULL,
            created_at TEXT NOT NULL
        );
        CREATE INDEX IF NOT EXISTS index_system_logs_created ON system_error_and_event_logs (created_at DESC);
    ");
    $has_verified_logs_table = true;
}

function record_system_error_or_event_log(
    PDO $database_connection,
    string $severity,
    string $source_component,
    string $event_summary,
    string $detail_context = '',
    ?int $actor_user_id = null
): void {
    try {
        ensure_system_error_logs_table_exists($database_connection);
        $normalized_severity = in_array($severity, ['error', 'warning', 'info'], true) ? $severity : 'info';
        $resolved_user_id = $actor_user_id;
        if ($resolved_user_id === null && isset($GLOBALS['pcph_authenticated_user_id']) && (int)$GLOBALS['pcph_authenticated_user_id'] > 0) {
            $resolved_user_id = (int)$GLOBALS['pcph_authenticated_user_id'];
        } elseif ($resolved_user_id === null && isset($_SESSION['authenticated_user_id']) && ctype_digit((string)$_SESSION['authenticated_user_id'])) {
            $resolved_user_id = (int)$_SESSION['authenticated_user_id'];
        }
        $insert_log_query = $database_connection->prepare("
            INSERT INTO system_error_and_event_logs
                (severity, source_component, event_summary, detail_context, actor_user_id, client_ip_address, created_at)
            VALUES
                (:severity, :source_component, :event_summary, :detail_context, :actor_user_id, :client_ip_address, :created_at)
        ");
        $insert_log_query->execute([
            ':severity' => $normalized_severity,
            ':source_component' => substr($source_component, 0, 80),
            ':event_summary' => substr($event_summary, 0, 220),
            ':detail_context' => $detail_context !== '' ? substr($detail_context, 0, 500) : null,
            ':actor_user_id' => $resolved_user_id,
            ':client_ip_address' => function_exists('get_client_ip_address') ? get_client_ip_address() : null,
            ':created_at' => date('Y-m-d H:i:s'),
        ]);
    } catch (Throwable $logging_failure) {
        // Logging failures must never break user-facing API responses.
    }
}

if (PHP_SAPI !== 'cli') {
    set_exception_handler(function (Throwable $uncaught_exception) use ($database_connection): void {
        record_system_error_or_event_log(
            $database_connection,
            'error',
            basename((string)($_SERVER['SCRIPT_NAME'] ?? 'server')),
            'Uncaught exception: ' . $uncaught_exception->getMessage(),
            basename($uncaught_exception->getFile()) . ':' . $uncaught_exception->getLine()
        );
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['error' => 'An unexpected server error occurred.'], JSON_UNESCAPED_UNICODE);
        exit;
    });
}

function send_json_response(array $response_payload, int $http_status_code = 200): void
{
    global $database_connection;
    if ($http_status_code >= 400 && isset($database_connection) && $database_connection instanceof PDO) {
        $error_text = trim((string)($response_payload['error'] ?? 'Request rejected'));
        $endpoint_name = basename((string)($_SERVER['SCRIPT_NAME'] ?? 'api'));
        $request_method = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');
        record_system_error_or_event_log(
            $database_connection,
            $http_status_code >= 500 ? 'error' : 'warning',
            $endpoint_name,
            "HTTP {$http_status_code}: {$error_text}",
            "{$request_method} /api/{$endpoint_name}"
        );
    }
    http_response_code($http_status_code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-PCPH-API-Version: ' . PCPH_API_VERSION);
    echo json_encode($response_payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function read_json_request_body(): array
{
    $raw_request_body = file_get_contents('php://input');
    if ($raw_request_body === false || trim($raw_request_body) === '') {
        return [];
    }
    $decoded_payload = json_decode($raw_request_body, true);
    return is_array($decoded_payload) ? $decoded_payload : [];
}

function require_authenticated_user(PDO $database_connection): array
{
    ensure_heat_presence_column_exists($database_connection);
    ensure_extended_platform_tables_and_columns($database_connection);
    $logged_in_user_id = resolve_authenticated_user_id_from_session_or_bearer($database_connection);
    if ($logged_in_user_id === null || $logged_in_user_id <= 0) {
        send_json_response(['error' => 'Sign in with your mobile number first.'], 401);
    }

    $lookup_user_query = $database_connection->prepare("
        SELECT user_id, mobile_number, display_name, check_pass_balance, earned_reward_points,
               scout_approved_streak_count, total_approved_clips,
               is_scout_on_duty, share_coarse_heat_presence, preferred_scout_radius_meters, mobile_verified_at,
               last_known_latitude, last_known_longitude, last_location_updated_at,
               last_ip_address, device_fingerprint_hash, dispute_count_last_30_days,
               is_account_suspended, is_admin, created_at
        FROM user_accounts
        WHERE user_id = :user_id
    ");
    $lookup_user_query->execute([':user_id' => $logged_in_user_id]);
    $current_user = $lookup_user_query->fetch();

    if (!$current_user) {
        send_json_response(['error' => 'Account session is no longer valid. Sign in again.'], 401);
    }
    if ((int)$current_user['is_account_suspended'] === 1) {
        send_json_response(['error' => 'This account is suspended pending a safety review.'], 403);
    }

    return $current_user;
}

function calculate_distance_in_meters(
    float $first_latitude,
    float $first_longitude,
    float $second_latitude,
    float $second_longitude
): float {
    $earth_radius_meters = 6371000.0;
    $latitude_delta = deg2rad($second_latitude - $first_latitude);
    $longitude_delta = deg2rad($second_longitude - $first_longitude);

    $haversine_part = sin($latitude_delta / 2) * sin($latitude_delta / 2)
        + cos(deg2rad($first_latitude)) * cos(deg2rad($second_latitude))
        * sin($longitude_delta / 2) * sin($longitude_delta / 2);

    $central_angle = 2 * atan2(sqrt($haversine_part), sqrt(1 - $haversine_part));
    return $earth_radius_meters * $central_angle;
}

function get_safety_setting_value(PDO $database_connection, string $setting_key, string $default_value): string
{
    $setting_query = $database_connection->prepare("
        SELECT setting_value FROM system_safety_settings WHERE setting_key = :setting_key
    ");
    $setting_query->execute([':setting_key' => $setting_key]);
    $found_value = $setting_query->fetchColumn();
    return $found_value === false ? $default_value : (string)$found_value;
}

function is_currently_inside_curfew(PDO $database_connection): bool
{
    $curfew_start_hour = (int)get_safety_setting_value($database_connection, 'curfew_start_hour', '22');
    $curfew_end_hour = (int)get_safety_setting_value($database_connection, 'curfew_end_hour', '5');
    if ($curfew_start_hour === $curfew_end_hour) {
        return false;
    }

    $current_manila_hour = (int)date('G');
    if ($curfew_start_hour > $curfew_end_hour) {
        return $current_manila_hour >= $curfew_start_hour || $current_manila_hour < $curfew_end_hour;
    }
    return $current_manila_hour >= $curfew_start_hour && $current_manila_hour < $curfew_end_hour;
}

function get_client_ip_address(): string
{
    $remote_addr = trim((string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'));
    if (is_request_from_trusted_proxy()) {
        $config = load_external_api_keys_config();
        if (!empty($config['trust_cloudflare_header'])) {
            $cf_ip = trim((string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
            if ($cf_ip !== '' && filter_var($cf_ip, FILTER_VALIDATE_IP) !== false) {
                return $cf_ip;
            }
        }
        $forwarded_for = trim((string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
        if ($forwarded_for !== '') {
            // Walk from rightmost hop so client-forged leftmost X-Forwarded-For values cannot spoof IP rate limits.
            $forwarded_hops = array_values(array_filter(array_map('trim', explode(',', $forwarded_for))));
            for ($hop_index = count($forwarded_hops) - 1; $hop_index >= 0; $hop_index--) {
                $candidate_hop = $forwarded_hops[$hop_index];
                if (filter_var($candidate_hop, FILTER_VALIDATE_IP) === false) {
                    continue;
                }
                if (!is_ip_address_in_trusted_proxy_list($candidate_hop)) {
                    return $candidate_hop;
                }
            }
            for ($hop_index = count($forwarded_hops) - 1; $hop_index >= 0; $hop_index--) {
                $candidate_hop = $forwarded_hops[$hop_index];
                if (filter_var($candidate_hop, FILTER_VALIDATE_IP) !== false) {
                    return $candidate_hop;
                }
            }
        }
    }
    return $remote_addr !== '' ? $remote_addr : '127.0.0.1';
}

function validate_requester_note_safety(string $raw_note, int $max_length = 120): ?string
{
    $trimmed_note = trim($raw_note);
    if ($trimmed_note === '') {
        return null;
    }
    if (mb_strlen($trimmed_note) > $max_length) {
        return "Keep your note under {$max_length} characters.";
    }

    // Block phone numbers, house/unit/lot addresses, and Philippine license plate patterns.
    if (preg_match('/\b09\d{9}\b|\b\+?639\d{9}\b/', $trimmed_note)) {
        return 'Phone numbers are not allowed in check notes.';
    }
    if (preg_match('/\b(blk|block|lot|unit|room|rm|apt|house\s*#?)\s*\d+/i', $trimmed_note)) {
        return 'Private house, lot, block, or unit numbers are blocked for privacy.';
    }
    if (preg_match('/\b[A-Z]{2,3}[-\s]?\d{3,4}\b/i', $trimmed_note)) {
        return 'Vehicle plate numbers are not allowed in check notes.';
    }

    // Block person-tracking, stalking, or private-interior terms.
    $blocked_keywords = [
        'follow', 'stalk', 'spy', 'sneak', 'my ex', 'ex-girlfriend', 'ex-boyfriend',
        'girlfriend', 'boyfriend', 'wife', 'husband', 'lover', 'cheating',
        'bedroom', 'bathroom', 'cr ', 'toilet', 'window', 'inside house',
        'my house', 'their house', 'face of', 'zoom on face', 'zoom in on', 'plate number',
    ];
    $lowercase_note = mb_strtolower($trimmed_note);
    foreach ($blocked_keywords as $forbidden_term) {
        if (str_contains($lowercase_note, $forbidden_term)) {
            return 'Notes must describe public scenes only (queues, roads, flood, open status)—never people, plates, or private interiors.';
        }
    }

    return null;
}

function get_known_restricted_zone_boxes(): array
{
    // Keep only tight, perimeter-hugging boxes for diplomatic/presidential compounds not traced as OSM military/hospital/residential polygons.
    // Military bases (Fort Bonifacio, Camp Crame, Camp Aguinaldo), hospitals (PGH), prisons (Bilibid), and residential villages
    // (Forbes Park, Dasmariñas, Urdaneta, Corinthian, Valle Verde) are traced accurately by real vector polygons + Mapbox/Gemini checks
    // so giant rectangles never swallow nearby public green areas like McKinley Hill or EDSA.
    return [
        [
            'zone_id' => 'malacanang_palace',
            'zone_kind' => 'restricted',
            'label' => 'Malacañang Palace Complex',
            'reason' => 'Government security complex — filming restricted.',
            'bounds' => [14.5931, 14.5948, 120.9930, 120.9953],
        ],
        [
            'zone_id' => 'us_embassy_manila',
            'zone_kind' => 'restricted',
            'label' => 'U.S. Embassy Manila',
            'reason' => 'Diplomatic security zone — filming restricted.',
            'bounds' => [14.5752, 14.5770, 120.9768, 120.9784],
        ],
    ];
}

function build_visible_restricted_box_bounds(float $latitude, float $longitude, mixed $nominatim_boundingbox = null): array
{
    $min_half_span = 0.00022;
    $max_half_span = 0.00042;
    if (is_array($nominatim_boundingbox) && count($nominatim_boundingbox) === 4) {
        $south = (float)$nominatim_boundingbox[0];
        $north = (float)$nominatim_boundingbox[1];
        $west = (float)$nominatim_boundingbox[2];
        $east = (float)$nominatim_boundingbox[3];
        $half_lat = max($min_half_span, min($max_half_span, ($north - $south) / 2.0));
        $half_lng = max($min_half_span, min($max_half_span, ($east - $west) / 2.0));
        $mid_lat = ($south + $north) / 2.0;
        $mid_lng = ($west + $east) / 2.0;
        // Keep the tight box anchored around the tapped coordinate if an upstream bbox was centered far away.
        if (abs($mid_lat - $latitude) > $max_half_span || abs($mid_lng - $longitude) > $max_half_span) {
            $mid_lat = $latitude;
            $mid_lng = $longitude;
        }
        return [
            round($mid_lat - $half_lat, 6),
            round($mid_lat + $half_lat, 6),
            round($mid_lng - $half_lng, 6),
            round($mid_lng + $half_lng, 6),
        ];
    }

    return [
        round($latitude - 0.00032, 6),
        round($latitude + 0.00032, 6),
        round($longitude - 0.00033, 6),
        round($longitude + 0.00033, 6),
    ];
}

function configure_verified_https_curl(\CurlHandle $curl_handle, int $timeout_seconds = 6): void
{
    curl_setopt($curl_handle, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($curl_handle, CURLOPT_ENCODING, '');
    curl_setopt($curl_handle, CURLOPT_TIMEOUT, $timeout_seconds);
    curl_setopt($curl_handle, CURLOPT_CONNECTTIMEOUT, 3);
    curl_setopt($curl_handle, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
    if ((string)ini_get('curl.cainfo') === '') {
        $xampp_ca_bundle = dirname(PHP_BINARY, 2) . '/apache/bin/curl-ca-bundle.crt';
        if (is_file($xampp_ca_bundle)) {
            curl_setopt($curl_handle, CURLOPT_CAINFO, $xampp_ca_bundle);
        }
    }
}

function reverse_geocode_and_validate_philippines_pin(float $latitude, float $longitude, ?PDO $cache_database = null): array
{
    if ($latitude < 4.5 || $latitude > 21.5 || $longitude < 116.5 || $longitude > 127.0) {
        return ['allowed' => false, 'error' => 'Pin must be inside the Philippines.'];
    }

    $preset_border_margin = 0.00008;
    foreach (get_known_restricted_zone_boxes() as $restricted_zone) {
        [$south, $north, $west, $east] = $restricted_zone['bounds'];
        if (
            $latitude >= ($south - $preset_border_margin)
            && $latitude <= ($north + $preset_border_margin)
            && $longitude >= ($west - $preset_border_margin)
            && $longitude <= ($east + $preset_border_margin)
        ) {
            $is_private_zone = ($restricted_zone['zone_kind'] ?? 'restricted') === 'private';
            return [
                'allowed' => false,
                'error' => "{$restricted_zone['label']} is a " . ($is_private_zone ? 'private location' : 'restricted area') . ". {$restricted_zone['reason']}",
                'restricted_zone_kind' => $is_private_zone ? 'private' : 'restricted',
                'restricted_zone_label' => $restricted_zone['label'],
                'restricted_zone_bounds' => $restricted_zone['bounds'],
                'verified_by' => 'known_security_box',
            ];
        }
    }

    $active_database = $cache_database ?? ($GLOBALS['database_connection'] instanceof PDO ? $GLOBALS['database_connection'] : null);
    if ($active_database instanceof PDO) {
        $cached_verdict = lookup_cached_restricted_area_verdict($active_database, $latitude, $longitude);
        if ($cached_verdict !== null) {
            return $cached_verdict;
        }
    }

    $api_config = load_external_api_keys_config();
    $allow_mapbox_geocode_persistence = !empty($api_config['mapbox_permanent_geocoding']);

    // Check the exact same free OpenFreeMap vector polygons that shade Red restricted zones and private roads on the map.
    $openfreemap_tile_context = inspect_openfreemap_tile_for_philippines_pin($latitude, $longitude);
    if ($openfreemap_tile_context !== null) {
        $hard_restricted_hit = $openfreemap_tile_context['hard_restricted_hit'] ?? null;
        if (is_array($hard_restricted_hit)) {
            $restricted_class = (string)($hard_restricted_hit['class'] ?? 'restricted');
            $readable_class = ucfirst(str_replace('_', ' ', $restricted_class));
            $nearest_poi_name = (string)($openfreemap_tile_context['nearby_pois'][0]['name'] ?? '');
            $zone_label = $nearest_poi_name !== '' && ((int)($openfreemap_tile_context['nearby_pois'][0]['distance_meters'] ?? 999) <= 120)
                ? $nearest_poi_name
                : "{$readable_class} Area";
            $reason_text = "{$readable_class} area is a restricted zone. Tap a clear public road outside the compound instead.";
            $zone_bounds = is_array($hard_restricted_hit['bounds'] ?? null)
                ? build_visible_restricted_box_bounds($latitude, $longitude, $hard_restricted_hit['bounds'])
                : build_bounds_from_radius_meters($latitude, $longitude, 85);
            $district_hint = (string)($openfreemap_tile_context['nearby_places'][0]['name'] ?? 'Philippines');

            if ($active_database instanceof PDO) {
                save_cached_restricted_area_verdict(
                    $active_database,
                    $latitude,
                    $longitude,
                    false,
                    'restricted',
                    $zone_label,
                    $district_hint,
                    $reason_text,
                    $zone_bounds,
                    'openfreemap_rules'
                );
            }
            return [
                'allowed' => false,
                'error' => $reason_text,
                'restricted_zone_kind' => 'restricted',
                'restricted_zone_label' => $zone_label,
                'restricted_zone_bounds' => $zone_bounds,
                'verified_by' => 'openfreemap_rules',
            ];
        }

        $private_road_hit = $openfreemap_tile_context['private_access_road_hit'] ?? null;
        if (is_array($private_road_hit)) {
            $nearest_road_name = (string)($openfreemap_tile_context['nearby_road_names'][0]['name'] ?? '');
            $zone_label = $nearest_road_name !== '' ? $nearest_road_name : 'Private Access Road';
            $reason_text = 'Private or restricted-access road cannot be requested. Tap an open public street instead.';
            $zone_bounds = build_bounds_from_radius_meters($latitude, $longitude, 45);
            $district_hint = (string)($openfreemap_tile_context['nearby_places'][0]['name'] ?? 'Philippines');

            if ($active_database instanceof PDO) {
                save_cached_restricted_area_verdict(
                    $active_database,
                    $latitude,
                    $longitude,
                    false,
                    'private',
                    $zone_label,
                    $district_hint,
                    $reason_text,
                    $zone_bounds,
                    'openfreemap_rules'
                );
            }
            return [
                'allowed' => false,
                'error' => $reason_text,
                'restricted_zone_kind' => 'private',
                'restricted_zone_label' => $zone_label,
                'restricted_zone_bounds' => $zone_bounds,
                'verified_by' => 'openfreemap_rules',
            ];
        }
    }

    $mapbox_context = fetch_mapbox_place_and_landuse_context(
        $latitude,
        $longitude,
        (string)($api_config['mapbox_server_token'] ?? '')
    );

    if ($mapbox_context !== null) {
        $mapbox_country = strtolower((string)($mapbox_context['country_code'] ?? ''));
        if ($mapbox_country !== '' && $mapbox_country !== 'ph') {
            return ['allowed' => false, 'error' => 'Only public locations inside the Philippines are supported.'];
        }

        // Check hard deterministic Mapbox landuse / access guards first when directly inside a polygon (distance 0).
        $hard_restricted_classes = ['military', 'hospital', 'school', 'university', 'college', 'kindergarten', 'prison', 'airport'];
        $deterministic_block = null;
        $has_major_public_road_at_pin = false;
        foreach (($mapbox_context['road_hits'] ?? []) as $road_hit) {
            $road_class = (string)($road_hit['class'] ?? '');
            $road_access = (string)($road_hit['access'] ?? '');
            $road_distance = (int)($road_hit['distance_meters'] ?? 99);
            if ($road_distance <= 15 && in_array($road_class, ['motorway', 'trunk', 'primary', 'secondary'], true) && !in_array($road_access, ['private', 'restricted', 'no'], true)) {
                $has_major_public_road_at_pin = true;
            }
            if ($road_distance <= 10 && in_array($road_access, ['private', 'restricted', 'no'], true) && !$has_major_public_road_at_pin) {
                $deterministic_block = [
                    'zone_kind' => 'private',
                    'zone_label' => ($mapbox_context['road_or_place_name'] ?: 'Private Access Road'),
                    'cached_zone_label' => 'Private Access Road',
                    'reason' => 'Private or restricted-access road detected. Pin an open public street instead.',
                    'radius_meters' => 65,
                ];
            }
        }

        foreach (($mapbox_context['landuse_hits'] ?? []) as $landuse_hit) {
            $land_class = (string)($landuse_hit['class'] ?? '');
            $land_type = (string)($landuse_hit['type'] ?? '');
            $land_distance = (int)($landuse_hit['distance_meters'] ?? 99);
            if ($land_distance === 0 && !$has_major_public_road_at_pin) {
                if (in_array($land_class, $hard_restricted_classes, true) || in_array($land_type, $hard_restricted_classes, true)) {
                    $matched_label = ucfirst(str_replace('_', ' ', $land_type ?: $land_class));
                    $deterministic_block = [
                        'zone_kind' => 'restricted',
                        'zone_label' => ($mapbox_context['road_or_place_name'] ?: $matched_label),
                        'cached_zone_label' => "{$matched_label} Zone",
                        'reason' => "{$matched_label} zone detected. Pin an open public road outside the compound instead.",
                        'radius_meters' => 85,
                    ];
                    break;
                }
            }
        }

        $road_or_place = (string)($mapbox_context['road_or_place_name'] ?: sprintf('Public Spot %.4f, %.4f', $latitude, $longitude));
        $tilequery_place_label = trim((string)($mapbox_context['tilequery_place_label'] ?? ''));
        $barangay_name = (string)($mapbox_context['barangay_name'] ?? '');
        $city_or_town = (string)($mapbox_context['city_or_town_name'] ?: 'Philippines');

        if ($deterministic_block !== null) {
            $zone_bounds = is_array($mapbox_context['mapbox_bbox'] ?? null)
                ? build_visible_restricted_box_bounds($latitude, $longitude, $mapbox_context['mapbox_bbox'])
                : build_bounds_from_radius_meters($latitude, $longitude, (int)$deterministic_block['radius_meters']);

            $cache_zone_label = $allow_mapbox_geocode_persistence
                ? (string)$deterministic_block['zone_label']
                : (string)($deterministic_block['cached_zone_label'] ?? 'Restricted Zone');
            $cache_district_label = $allow_mapbox_geocode_persistence ? $city_or_town : 'Philippines';

            if ($active_database instanceof PDO) {
                save_cached_restricted_area_verdict(
                    $active_database,
                    $latitude,
                    $longitude,
                    false,
                    (string)$deterministic_block['zone_kind'],
                    $cache_zone_label,
                    $cache_district_label,
                    (string)$deterministic_block['reason'],
                    $zone_bounds,
                    'mapbox_rules'
                );
            }

            return [
                'allowed' => false,
                'error' => (string)$deterministic_block['reason'],
                'restricted_zone_kind' => (string)$deterministic_block['zone_kind'],
                'restricted_zone_label' => (string)$deterministic_block['zone_label'],
                'restricted_zone_bounds' => $zone_bounds,
                'verified_by' => 'mapbox_rules',
            ];
        }

        if ($openfreemap_tile_context !== null) {
            $mapbox_context['inside_residential_landuse'] = !empty($openfreemap_tile_context['inside_residential_landuse']);
            $mapbox_context['is_on_building_footprint'] = !empty($openfreemap_tile_context['is_on_building_footprint']);
            $mapbox_context['has_public_major_road_at_pin'] = $has_major_public_road_at_pin || !empty($openfreemap_tile_context['has_public_major_road_at_pin']);
            $mapbox_context['containing_landuse_classes'] = $openfreemap_tile_context['containing_landuse_classes'] ?? [];
            $mapbox_context['nearby_places'] = $openfreemap_tile_context['nearby_places'] ?? [];
            $mapbox_context['nearby_road_names'] = $openfreemap_tile_context['nearby_road_names'] ?? [];
        }

        $gemini_verdict = classify_philippines_spot_with_gemini_api($latitude, $longitude, $mapbox_context, $api_config);
        // Fail closed when Gemini is unavailable so restricted/private spots are never approved unverified.
        if ($gemini_verdict === null) {
            return [
                'allowed' => false,
                'service_unavailable' => true,
                'error' => 'Location safety verifier is temporarily unavailable. Please retry in a moment.',
            ];
        }

        if (!$gemini_verdict['allowed']) {
            $zone_kind = $gemini_verdict['zone_kind'] === 'private' ? 'private' : 'restricted';
            $zone_label = $gemini_verdict['zone_label'] !== '' ? $gemini_verdict['zone_label'] : $road_or_place;
            $reason_text = $gemini_verdict['reason'] !== ''
                ? $gemini_verdict['reason']
                : ($zone_kind === 'private'
                    ? 'Private residential subdivision or property cannot be pinned. Choose an open public street instead.'
                    : 'Restricted security or sensitive area cannot be pinned. Choose an open public street instead.');
            $zone_bounds = is_array($mapbox_context['mapbox_bbox'] ?? null)
                ? build_visible_restricted_box_bounds($latitude, $longitude, $mapbox_context['mapbox_bbox'])
                : build_bounds_from_radius_meters($latitude, $longitude, (int)$gemini_verdict['suggested_radius_meters']);

            $cache_zone_label = $allow_mapbox_geocode_persistence
                ? $zone_label
                : ($zone_kind === 'private' ? 'Private Residential Area' : 'Restricted Area');
            $cache_district_label = $allow_mapbox_geocode_persistence ? $city_or_town : 'Philippines';

            if ($active_database instanceof PDO) {
                save_cached_restricted_area_verdict(
                    $active_database,
                    $latitude,
                    $longitude,
                    false,
                    $zone_kind,
                    $cache_zone_label,
                    $cache_district_label,
                    $reason_text,
                    $zone_bounds,
                    'mapbox_gemini'
                );
            }

            return [
                'allowed' => false,
                'error' => "{$zone_label} — {$reason_text}",
                'restricted_zone_kind' => $zone_kind,
                'restricted_zone_label' => $zone_label,
                'restricted_zone_bounds' => $zone_bounds,
                'verified_by' => 'mapbox_gemini',
            ];
        }

        $location_name = $barangay_name !== '' && !str_contains(strtolower($road_or_place), strtolower($barangay_name))
            ? "{$road_or_place}, {$barangay_name}"
            : $road_or_place;
        $clean_location_name = mb_substr(trim($location_name), 0, 118);
        $clean_district_label = mb_substr(trim($city_or_town), 0, 58);
        $verified_by = 'mapbox_gemini';
        $ai_reason = $gemini_verdict['reason'] ?? 'Verified public street exterior.';

        $persisted_location_name = $allow_mapbox_geocode_persistence
            ? $clean_location_name
            : ($tilequery_place_label !== ''
                ? mb_substr($tilequery_place_label, 0, 118)
                : sprintf('Public Street Spot (%.4f, %.4f)', $latitude, $longitude));
        $persisted_district_label = $allow_mapbox_geocode_persistence ? $clean_district_label : 'Philippines';

        if ($active_database instanceof PDO && $allow_mapbox_geocode_persistence) {
            save_cached_restricted_area_verdict(
                $active_database,
                $latitude,
                $longitude,
                true,
                'public',
                $persisted_location_name,
                $persisted_district_label,
                $ai_reason,
                null,
                $verified_by
            );
        }

        return [
            'allowed' => true,
            'location_name' => $clean_location_name,
            'district_label' => $clean_district_label,
            'persisted_location_name' => $persisted_location_name,
            'persisted_district_label' => $persisted_district_label,
            'exterior_vantage_note' => "Film from the public exterior near {$persisted_location_name} ({$persisted_district_label}). Stay off private property.",
            'verified_by' => $verified_by,
            'ai_reason' => $ai_reason,
        ];
    }

    // 100% free path: OpenFreeMap vector tile context + OpenStreetMap Nominatim (when slot available) + Gemini fail-closed.
    $geo_data = null;
    $nominatim_slot_available = !($active_database instanceof PDO) || try_consume_nominatim_slot($active_database);
    if ($nominatim_slot_available) {
        $nominatim_url = sprintf(
            'https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=%.6f&lon=%.6f&zoom=18&addressdetails=1&extratags=1',
            $latitude,
            $longitude
        );
        $contact_email = (string)($api_config['contact_email'] ?? 'support@pacheck.ph');

        $curl_handle = curl_init($nominatim_url);
        configure_verified_https_curl($curl_handle, 5);
        curl_setopt($curl_handle, CURLOPT_HTTPHEADER, [
            "User-Agent: PaCheckPH-PCPH/3.0 (contact: {$contact_email})",
            'Accept-Language: en',
        ]);
        $raw_response = curl_exec($curl_handle);
        $http_status = (int)curl_getinfo($curl_handle, CURLINFO_HTTP_CODE);
        curl_close($curl_handle);

        if ($raw_response !== false && $http_status === 200) {
            $decoded_nominatim = json_decode((string)$raw_response, true);
            if (is_array($decoded_nominatim)) {
                $geo_data = $decoded_nominatim;
            }
        }
    }

    // Fail closed if both OpenFreeMap and Nominatim are unavailable so no pin is ever approved blindly.
    if ($openfreemap_tile_context === null && $geo_data === null) {
        return [
            'allowed' => false,
            'service_unavailable' => true,
            'error' => 'Location safety verifier is temporarily unavailable. Please retry in a moment.',
        ];
    }

    $address = is_array($geo_data['address'] ?? null) ? $geo_data['address'] : [];
    $country_code = strtolower((string)($address['country_code'] ?? ''));
    if ($country_code !== '' && $country_code !== 'ph') {
        return ['allowed' => false, 'error' => 'Only public locations inside the Philippines are supported.'];
    }

    $osm_category = strtolower((string)($geo_data['category'] ?? ''));
    $osm_type = strtolower((string)($geo_data['type'] ?? ''));
    $place_name = strtolower((string)($geo_data['name'] ?? ''));
    $full_display_name = strtolower((string)($geo_data['display_name'] ?? ''));
    $extra_tags = is_array($geo_data['extratags'] ?? null) ? $geo_data['extratags'] : [];
    $access_tag = strtolower((string)($extra_tags['access'] ?? ''));

    $is_private_gated_road = $osm_category === 'highway' && in_array($access_tag, ['private', 'restricted', 'no'], true);
    $private_building_types = [
        'house', 'detached', 'residential', 'apartments', 'dormitory', 'bungalow', 'semidetached_house', 'terrace',
    ];
    $restricted_sensitive_types = [
        'school', 'kindergarten', 'childcare', 'college', 'university',
        'hospital', 'clinic', 'doctors',
        'military', 'barracks', 'police', 'prison', 'embassy',
    ];
    $is_private_residence = $is_private_gated_road
        || ($osm_category === 'building' && (in_array($osm_type, $private_building_types, true) || !empty($address['house_number'])))
        || (!empty($openfreemap_tile_context['inside_residential_landuse']) && !empty($openfreemap_tile_context['is_on_building_footprint']));
    $is_restricted_site = in_array($osm_type, $restricted_sensitive_types, true)
        || in_array($osm_category, ['military'], true);

    $tile_place_hint = (string)($openfreemap_tile_context['nearby_places'][0]['name'] ?? '');
    $city_or_town = (string)(
        $address['city']
        ?? $address['town']
        ?? $address['municipality']
        ?? $address['county']
        ?? $address['state']
        ?? ($tile_place_hint !== '' ? $tile_place_hint : 'Philippines')
    );

    if ($is_private_residence || $is_restricted_site) {
        $zone_kind = ($is_private_residence && !$is_restricted_site) ? 'private' : 'restricted';
        $zone_label = trim((string)($geo_data['name'] ?? ''))
            ?: ($tile_place_hint !== '' && $zone_kind === 'private'
                ? $tile_place_hint
                : ucfirst(str_replace('_', ' ', $osm_type ?: ($zone_kind === 'private' ? 'Private residence' : 'Restricted area'))));
        $reason_text = $zone_kind === 'private'
            ? 'Private houses, residential lots, and private roads cannot be pinned. Tap an open public street instead.'
            : 'Schools, hospitals, police/military, and restricted sites cannot be pinned. Tap an open public street instead.';
        $zone_bounds = build_visible_restricted_box_bounds($latitude, $longitude, $geo_data['boundingbox'] ?? null);
        $rule_source = $geo_data !== null ? 'nominatim_rules' : 'openfreemap_rules';
        if ($active_database instanceof PDO) {
            save_cached_restricted_area_verdict(
                $active_database,
                $latitude,
                $longitude,
                false,
                $zone_kind,
                $zone_label,
                $city_or_town,
                $reason_text,
                $zone_bounds,
                $rule_source
            );
        }
        return [
            'allowed' => false,
            'error' => $reason_text,
            'restricted_zone_kind' => $zone_kind,
            'restricted_zone_label' => $zone_label,
            'restricted_zone_bounds' => $zone_bounds,
            'verified_by' => $rule_source,
        ];
    }

    $sensitive_name_phrases = [
        'elementary school', 'high school', 'hospital', 'medical center',
        'camp crame', 'camp aguinaldo', 'fort bonifacio', 'air base', 'naval base', 'camp ', 'police station',
    ];
    foreach ($sensitive_name_phrases as $sensitive_phrase) {
        if (str_contains($place_name, $sensitive_phrase)) {
            $zone_label = trim((string)($geo_data['name'] ?? '')) ?: 'Restricted sensitive site';
            $reason_text = 'Sensitive sites (schools, hospitals, police/military) are blocked. Pin an open public street outside instead.';
            $zone_bounds = build_visible_restricted_box_bounds($latitude, $longitude, $geo_data['boundingbox'] ?? null);
            if ($active_database instanceof PDO) {
                save_cached_restricted_area_verdict(
                    $active_database,
                    $latitude,
                    $longitude,
                    false,
                    'restricted',
                    $zone_label,
                    $city_or_town,
                    $reason_text,
                    $zone_bounds,
                    'nominatim_rules'
                );
            }
            return [
                'allowed' => false,
                'error' => $reason_text,
                'restricted_zone_kind' => 'restricted',
                'restricted_zone_label' => $zone_label,
                'restricted_zone_bounds' => $zone_bounds,
                'verified_by' => 'nominatim_rules',
            ];
        }
    }

    $tile_road_hint = (string)($openfreemap_tile_context['nearby_road_names'][0]['name'] ?? '');
    $road_or_landmark = (string)(
        ($geo_data['name'] ?? '')
        ?: ($address['road'] ?? '')
        ?: $tile_road_hint
        ?: ($address['neighbourhood'] ?? '')
        ?: ($address['suburb'] ?? '')
        ?: $tile_place_hint
        ?: sprintf('Public Spot %.4f, %.4f', $latitude, $longitude)
    );
    $barangay = (string)(
        ($address['quarter'] ?? '')
        ?: ($address['suburb'] ?? '')
        ?: ($address['village'] ?? '')
        ?: $tile_place_hint
    );

    $free_map_context = [
        'full_address' => (string)($geo_data['display_name'] ?? trim("{$road_or_landmark}, {$city_or_town}")),
        'road_or_place_name' => $road_or_landmark,
        'barangay_name' => $barangay,
        'city_or_town_name' => $city_or_town,
        'feature_type' => $geo_data !== null ? "{$osm_category}:{$osm_type}" : 'openfreemap_tile',
        'inside_residential_landuse' => !empty($openfreemap_tile_context['inside_residential_landuse']),
        'is_on_building_footprint' => !empty($openfreemap_tile_context['is_on_building_footprint']),
        'has_public_major_road_at_pin' => !empty($openfreemap_tile_context['has_public_major_road_at_pin']),
        'containing_landuse_classes' => $openfreemap_tile_context['containing_landuse_classes'] ?? [],
        'nearby_places' => $openfreemap_tile_context['nearby_places'] ?? [],
        'nearby_road_names' => $openfreemap_tile_context['nearby_road_names'] ?? [],
        'nearby_pois' => $openfreemap_tile_context['nearby_pois'] ?? [],
        'road_hits' => $openfreemap_tile_context['nearby_roads'] ?? [],
    ];
    $gemini_fallback_verdict = classify_philippines_spot_with_gemini_api($latitude, $longitude, $free_map_context, $api_config);
    // Strict fail-closed: never approve an unverified coordinate if Gemini is unreachable, unconfigured, or throttled.
    if ($gemini_fallback_verdict === null) {
        return [
            'allowed' => false,
            'service_unavailable' => true,
            'error' => 'Location safety verifier is temporarily unavailable. Please retry in a moment.',
        ];
    }

    if (!$gemini_fallback_verdict['allowed']) {
        $zone_kind = $gemini_fallback_verdict['zone_kind'] === 'private' ? 'private' : 'restricted';
        $zone_label = $gemini_fallback_verdict['zone_label'] ?: $road_or_landmark;
        $zone_bounds = is_array($geo_data['boundingbox'] ?? null)
            ? build_visible_restricted_box_bounds($latitude, $longitude, $geo_data['boundingbox'])
            : build_bounds_from_radius_meters($latitude, $longitude, (int)($gemini_fallback_verdict['suggested_radius_meters'] ?? 75));
        $reason_text = (string)($gemini_fallback_verdict['reason'] ?: 'This area cannot be pinned. Choose an open public street instead.');
        $verified_source = $geo_data !== null ? 'openfreemap_nominatim_gemini' : 'openfreemap_gemini';
        if ($active_database instanceof PDO) {
            save_cached_restricted_area_verdict(
                $active_database,
                $latitude,
                $longitude,
                false,
                $zone_kind,
                $zone_label,
                $city_or_town,
                $reason_text,
                $zone_bounds,
                $verified_source
            );
        }
        return [
            'allowed' => false,
            'error' => "{$zone_label} — {$reason_text}",
            'restricted_zone_kind' => $zone_kind,
            'restricted_zone_label' => $zone_label,
            'restricted_zone_bounds' => $zone_bounds,
            'verified_by' => $verified_source,
        ];
    }

    $location_name = $barangay !== '' && !str_contains(strtolower($road_or_landmark), strtolower($barangay))
        ? "{$road_or_landmark}, {$barangay}"
        : $road_or_landmark;
    $clean_location_name = mb_substr(trim($location_name), 0, 118);
    $clean_district_label = mb_substr(trim($city_or_town), 0, 58);
    $verified_by = $geo_data !== null ? 'openfreemap_nominatim_gemini' : 'openfreemap_gemini';
    $ai_reason = $gemini_fallback_verdict['reason'] ?? 'Verified public street exterior.';

    if ($active_database instanceof PDO) {
        save_cached_restricted_area_verdict(
            $active_database,
            $latitude,
            $longitude,
            true,
            'public',
            $clean_location_name,
            $clean_district_label,
            $ai_reason,
            null,
            $verified_by
        );
    }

    return [
        'allowed' => true,
        'location_name' => $clean_location_name,
        'district_label' => $clean_district_label,
        'persisted_location_name' => $clean_location_name,
        'persisted_district_label' => $clean_district_label,
        'exterior_vantage_note' => "Film from the public exterior near {$road_or_landmark} ({$clean_district_label}). Stay off private property.",
        'verified_by' => $verified_by,
        'ai_reason' => $ai_reason,
    ];
}

function award_scout_clip_points_and_streak_bonus(
    PDO $database_connection,
    int $scout_user_id,
    int $recon_request_id,
    int $base_reward_points,
    string $timestamp
): array {
    // Prevent double-awarding points if a previously approved clip is disputed and later upheld.
    $existing_award_query = $database_connection->prepare("
        SELECT COALESCE(SUM(amount_delta), 0)
        FROM account_activity_ledger
        WHERE user_id = :user_id
          AND bucket_type = 'scout_reward_points'
          AND entry_type = 'scout_clip_reward'
          AND related_recon_request_id = :recon_request_id
    ");
    $existing_award_query->execute([
        ':user_id' => $scout_user_id,
        ':recon_request_id' => $recon_request_id,
    ]);
    if ((int)$existing_award_query->fetchColumn() > 0) {
        $current_streak_query = $database_connection->prepare('SELECT scout_approved_streak_count FROM user_accounts WHERE user_id = :user_id');
        $current_streak_query->execute([':user_id' => $scout_user_id]);
        return [
            'base_points' => 0,
            'streak_bonus_points' => 0,
            'new_streak_count' => (int)$current_streak_query->fetchColumn(),
            'already_awarded' => true,
        ];
    }

    $streak_lookup = $database_connection->prepare('SELECT scout_approved_streak_count FROM user_accounts WHERE user_id = :user_id');
    $streak_lookup->execute([':user_id' => $scout_user_id]);
    $previous_streak = (int)$streak_lookup->fetchColumn();
    $new_streak_count = $previous_streak + 1;
    $earned_streak_bonus = ($new_streak_count % 3 === 0) ? 5 : 0;
    $total_points_awarded = $base_reward_points + $earned_streak_bonus;

    $credit_scout_query = $database_connection->prepare("
        UPDATE user_accounts
        SET earned_reward_points = earned_reward_points + :total_points,
            scout_approved_streak_count = :new_streak_count,
            total_approved_clips = total_approved_clips + 1
        WHERE user_id = :scout_user_id
    ");
    $credit_scout_query->execute([
        ':total_points' => $total_points_awarded,
        ':new_streak_count' => $new_streak_count,
        ':scout_user_id' => $scout_user_id,
    ]);

    $insert_base_ledger = $database_connection->prepare("
        INSERT INTO account_activity_ledger
            (user_id, bucket_type, entry_type, amount_delta, related_recon_request_id, created_at)
        VALUES
            (:user_id, 'scout_reward_points', 'scout_clip_reward', :amount_delta, :recon_request_id, :created_at)
    ");
    $insert_base_ledger->execute([
        ':user_id' => $scout_user_id,
        ':amount_delta' => $base_reward_points,
        ':recon_request_id' => $recon_request_id,
        ':created_at' => $timestamp,
    ]);

    if ($earned_streak_bonus > 0) {
        $insert_bonus_ledger = $database_connection->prepare("
            INSERT INTO account_activity_ledger
                (user_id, bucket_type, entry_type, amount_delta, related_recon_request_id, created_at)
            VALUES
                (:user_id, 'scout_reward_points', 'scout_streak_bonus', :amount_delta, :recon_request_id, :created_at)
        ");
        $insert_bonus_ledger->execute([
            ':user_id' => $scout_user_id,
            ':amount_delta' => $earned_streak_bonus,
            ':recon_request_id' => $recon_request_id,
            ':created_at' => $timestamp,
        ]);
    }

    return [
        'base_points' => $base_reward_points,
        'streak_bonus_points' => $earned_streak_bonus,
        'new_streak_count' => $new_streak_count,
    ];
}

function clawback_scout_clip_points_if_previously_awarded(
    PDO $database_connection,
    int $scout_user_id,
    int $recon_request_id,
    string $timestamp
): int {
    if ($scout_user_id <= 0) {
        return 0;
    }
    $prior_points_query = $database_connection->prepare("
        SELECT COALESCE(SUM(amount_delta), 0)
        FROM account_activity_ledger
        WHERE user_id = :user_id
          AND bucket_type = 'scout_reward_points'
          AND entry_type IN ('scout_clip_reward', 'scout_streak_bonus')
          AND related_recon_request_id = :recon_request_id
    ");
    $prior_points_query->execute([
        ':user_id' => $scout_user_id,
        ':recon_request_id' => $recon_request_id,
    ]);
    $net_awarded_points = (int)$prior_points_query->fetchColumn();
    if ($net_awarded_points <= 0) {
        return 0;
    }

    $current_points_query = $database_connection->prepare('SELECT earned_reward_points FROM user_accounts WHERE user_id = :uid');
    $current_points_query->execute([':uid' => $scout_user_id]);
    $current_balance = max(0, (int)$current_points_query->fetchColumn());
    $actual_deduction = min($current_balance, $net_awarded_points);

    $database_connection->prepare("
        UPDATE user_accounts
        SET earned_reward_points = MAX(0, earned_reward_points - :deduct),
            total_approved_clips = MAX(0, total_approved_clips - 1),
            scout_approved_streak_count = 0
        WHERE user_id = :scout_uid
    ")->execute([
        ':deduct' => $actual_deduction,
        ':scout_uid' => $scout_user_id,
    ]);

    if ($actual_deduction > 0) {
        $database_connection->prepare("
            INSERT INTO account_activity_ledger
                (user_id, bucket_type, entry_type, amount_delta, related_recon_request_id, external_payment_reference, created_at)
            VALUES
                (:uid, 'scout_reward_points', 'scout_clip_reward', :negative_delta, :recon_id, 'DISPUTE_CLAWBACK', :created_at)
        ")->execute([
            ':uid' => $scout_user_id,
            ':negative_delta' => -$actual_deduction,
            ':recon_id' => $recon_request_id,
            ':created_at' => $timestamp,
        ]);
    }
    return $actual_deduction;
}

function run_lightweight_expiry_maintenance(
    PDO $database_connection,
    string $blurred_videos_directory,
    bool $force_run = false
): void {
    // Throttle background write maintenance to once every 20 seconds using a non-blocking lock
    // so concurrent 8-second polls (POIs + Account) never run maintenance twice or fight for SQLite write locks.
    $maintenance_stamp_path = dirname($blurred_videos_directory) . '/.last_maintenance_epoch';
    $lock_file_handle = null;
    if (!$force_run) {
        clearstatcache(true, $maintenance_stamp_path);
        if (is_file($maintenance_stamp_path)) {
            $last_run_epoch = (int)@filemtime($maintenance_stamp_path);
            if ($last_run_epoch > 0 && (time() - $last_run_epoch) < 20) {
                return;
            }
        }
        $lock_file_handle = @fopen($maintenance_stamp_path, 'c+');
        if ($lock_file_handle === false) {
            return;
        }
        if (!@flock($lock_file_handle, LOCK_EX | LOCK_NB)) {
            @fclose($lock_file_handle);
            return;
        }
        clearstatcache(true, $maintenance_stamp_path);
        $locked_epoch = (int)@filemtime($maintenance_stamp_path);
        if ($locked_epoch > 0 && (time() - $locked_epoch) < 20 && filesize($maintenance_stamp_path) > 0) {
            @flock($lock_file_handle, LOCK_UN);
            @fclose($lock_file_handle);
            return;
        }
        @ftruncate($lock_file_handle, 0);
        @fwrite($lock_file_handle, (string)time());
        @fflush($lock_file_handle);
    }
    try {

    ensure_recon_processing_column_exists($database_connection);
    $current_manila_time = date('Y-m-d H:i:s');
    $stale_processing_cutoff = date('Y-m-d H:i:s', time() - 120);

    // Recover stuck processing_video rows (>2 min old) so crashes/timeouts never trap a Check Pass permanently.
    $revert_stale_processing_to_claimed = $database_connection->prepare("
        UPDATE recon_requests
        SET request_status = 'claimed',
            processing_started_at = NULL,
            recording_session_token = NULL,
            recording_token_expires_at = NULL
        WHERE request_status = 'processing_video'
          AND claim_expires_at > :current_time
          AND processing_started_at IS NOT NULL
          AND processing_started_at <= :stale_cutoff
    ");
    $revert_stale_processing_to_claimed->execute([
        ':current_time' => $current_manila_time,
        ':stale_cutoff' => $stale_processing_cutoff,
    ]);

    $reopen_expired_processing = $database_connection->prepare("
        UPDATE recon_requests
        SET request_status = 'open',
            claimed_by_scout_id = NULL,
            claimed_at = NULL,
            claim_expires_at = NULL,
            processing_started_at = NULL,
            recording_session_token = NULL,
            recording_token_expires_at = NULL
        WHERE request_status = 'processing_video'
          AND (
              (processing_started_at IS NOT NULL AND processing_started_at <= :stale_cutoff AND (claim_expires_at IS NULL OR claim_expires_at <= :current_time))
              OR (processing_started_at IS NULL AND (claim_expires_at IS NULL OR claim_expires_at <= :current_time))
          )
    ");
    $reopen_expired_processing->execute([
        ':stale_cutoff' => $stale_processing_cutoff,
        ':current_time' => $current_manila_time,
    ]);

    // Re-open claimed pins whose 5-minute upload timer expired.
    $reopen_stale_claims_query = $database_connection->prepare("
        UPDATE recon_requests
        SET request_status = 'open',
            claimed_by_scout_id = NULL,
            claimed_at = NULL,
            claim_expires_at = NULL,
            processing_started_at = NULL,
            recording_session_token = NULL,
            recording_token_expires_at = NULL
        WHERE request_status = 'claimed' AND claim_expires_at <= :current_time
    ");
    $reopen_stale_claims_query->execute([':current_time' => $current_manila_time]);

    // Expire open requests older than 15 minutes and refund 1 Check Pass atomically.
    $expired_open_query = $database_connection->prepare("
        SELECT recon_request_id, requester_user_id, pass_cost_count
        FROM recon_requests
        WHERE request_status = 'open' AND request_expires_at <= :current_time
    ");
    $expired_open_query->execute([':current_time' => $current_manila_time]);
    foreach ($expired_open_query->fetchAll() as $expired_request) {
        $database_connection->exec('BEGIN IMMEDIATE');
        try {
            $mark_expired_query = $database_connection->prepare("
                UPDATE recon_requests
                SET request_status = 'expired', resolved_at = :resolved_at
                WHERE recon_request_id = :recon_request_id AND request_status = 'open'
            ");
            $mark_expired_query->execute([
                ':resolved_at' => $current_manila_time,
                ':recon_request_id' => $expired_request['recon_request_id'],
            ]);
            if ($mark_expired_query->rowCount() === 1) {
                $refund_pass_query = $database_connection->prepare("
                    UPDATE user_accounts
                    SET check_pass_balance = check_pass_balance + :pass_count
                    WHERE user_id = :requester_user_id
                ");
                $refund_pass_query->execute([
                    ':pass_count' => (int)$expired_request['pass_cost_count'],
                    ':requester_user_id' => $expired_request['requester_user_id'],
                ]);
                $insert_refund_ledger = $database_connection->prepare("
                    INSERT INTO account_activity_ledger
                        (user_id, bucket_type, entry_type, amount_delta, related_recon_request_id, created_at)
                    VALUES
                        (:user_id, 'check_pass', 'request_refund', :amount_delta, :recon_request_id, :created_at)
                ");
                $insert_refund_ledger->execute([
                    ':user_id' => $expired_request['requester_user_id'],
                    ':amount_delta' => (int)$expired_request['pass_cost_count'],
                    ':recon_request_id' => $expired_request['recon_request_id'],
                    ':created_at' => $current_manila_time,
                ]);
            }
            $database_connection->exec('COMMIT');
        } catch (Throwable $maintenance_error) {
            $database_connection->exec('ROLLBACK');
        }
    }

    // Auto-approve AI-verified clips after 10 minutes (standard clips after 30 minutes) to protect honest scouts.
    $fast_approve_cutoff_time = date('Y-m-d H:i:s', time() - 600);
    $standard_approve_cutoff_time = date('Y-m-d H:i:s', time() - 1800);
    $auto_approve_query = $database_connection->prepare("
        SELECT recon_request_id, claimed_by_scout_id, scout_reward_points
        FROM recon_requests
        WHERE request_status = 'submitted'
          AND (
              (ai_match_status = 'ai_verified' AND submitted_at <= :fast_cutoff)
              OR submitted_at <= :standard_cutoff
          )
    ");
    $auto_approve_query->execute([
        ':fast_cutoff' => $fast_approve_cutoff_time,
        ':standard_cutoff' => $standard_approve_cutoff_time,
    ]);
    foreach ($auto_approve_query->fetchAll() as $submitted_request) {
        $database_connection->exec('BEGIN IMMEDIATE');
        try {
            $approve_query = $database_connection->prepare("
                UPDATE recon_requests
                SET request_status = 'approved', resolved_at = :resolved_at
                WHERE recon_request_id = :recon_request_id AND request_status = 'submitted'
            ");
            $approve_query->execute([
                ':resolved_at' => $current_manila_time,
                ':recon_request_id' => $submitted_request['recon_request_id'],
            ]);
            if ($approve_query->rowCount() === 1 && $submitted_request['claimed_by_scout_id'] !== null) {
                award_scout_clip_points_and_streak_bonus(
                    $database_connection,
                    (int)$submitted_request['claimed_by_scout_id'],
                    (int)$submitted_request['recon_request_id'],
                    (int)$submitted_request['scout_reward_points'],
                    $current_manila_time
                );
            }
            $database_connection->exec('COMMIT');
        } catch (Throwable $maintenance_error) {
            $database_connection->exec('ROLLBACK');
        }
    }

    // Hard-delete expired blurred video files after 24 hours (RA 10173 data minimization).
    $expired_videos_query = $database_connection->prepare("
        SELECT recon_request_id, blurred_video_filename
        FROM recon_requests
        WHERE blurred_video_filename IS NOT NULL AND video_expires_at <= :current_time
    ");
    $expired_videos_query->execute([':current_time' => $current_manila_time]);
    foreach ($expired_videos_query->fetchAll() as $expired_video_row) {
        $safe_filename = basename((string)$expired_video_row['blurred_video_filename']);
        $video_file_path = $blurred_videos_directory . '/' . $safe_filename;
        if (is_file($video_file_path)) {
            @unlink($video_file_path);
        }
        $clear_filename_query = $database_connection->prepare("
            UPDATE recon_requests SET blurred_video_filename = NULL WHERE recon_request_id = :recon_request_id
        ");
        $clear_filename_query->execute([':recon_request_id' => $expired_video_row['recon_request_id']]);
    }

    // Prune stale ephemeral security records to prevent unbounded SQLite growth.
    ensure_rate_limit_table_exists($database_connection);
    $database_connection->prepare('DELETE FROM api_rate_limit_events WHERE created_at_epoch < :cutoff_epoch')
        ->execute([':cutoff_epoch' => time() - 172800]);
    ensure_mobile_support_tables_exist($database_connection);
    $stale_token_cutoff = date('Y-m-d H:i:s', time() - (7 * 86400));
    $database_connection->prepare("
        DELETE FROM mobile_auth_tokens
        WHERE refresh_expires_at <= :cutoff_time
           OR (revoked_at IS NOT NULL AND revoked_at <= :revoked_cutoff)
    ")->execute([
        ':cutoff_time' => $stale_token_cutoff,
        ':revoked_cutoff' => $stale_token_cutoff,
    ]);
    $stale_otp_cutoff = date('Y-m-d H:i:s', time() - 86400);
    $database_connection->prepare("
        DELETE FROM otp_verification_challenges
        WHERE expires_at <= :cutoff_time
           OR (consumed_at IS NOT NULL AND consumed_at <= :consumed_cutoff)
    ")->execute([
        ':cutoff_time' => $stale_otp_cutoff,
        ':consumed_cutoff' => $stale_otp_cutoff,
    ]);
    ensure_extended_platform_tables_and_columns($database_connection);
    $database_connection->prepare("
        DELETE FROM temporary_clip_share_links
        WHERE expires_at <= :cutoff_time
           OR (revoked_at IS NOT NULL AND revoked_at <= :revoked_cutoff)
    ")->execute([
        ':cutoff_time' => $stale_otp_cutoff,
        ':revoked_cutoff' => $stale_otp_cutoff,
    ]);
    $database_connection->prepare('DELETE FROM weather_context_cache WHERE fetched_at <= :cutoff_time')
        ->execute([':cutoff_time' => $stale_otp_cutoff]);
    $database_connection->prepare('DELETE FROM community_street_updates WHERE expires_at <= :cutoff_time')
        ->execute([':cutoff_time' => $stale_token_cutoff]);
    $rejected_beta_cutoff = date('Y-m-d H:i:s', time() - (30 * 86400));
    $stale_pending_beta_cutoff = date('Y-m-d H:i:s', time() - (90 * 86400));
    $database_connection->prepare("
        DELETE FROM beta_access_requests
        WHERE (request_status IN ('rejected', 'revoked') AND COALESCE(reviewed_at, created_at) <= :rejected_cutoff)
           OR (request_status = 'pending' AND created_at <= :pending_cutoff)
    ")->execute([
        ':rejected_cutoff' => $rejected_beta_cutoff,
        ':pending_cutoff' => $stale_pending_beta_cutoff,
    ]);
    } finally {
        if (is_resource($lock_file_handle)) {
            @flock($lock_file_handle, LOCK_UN);
            @fclose($lock_file_handle);
        }
    }
}
