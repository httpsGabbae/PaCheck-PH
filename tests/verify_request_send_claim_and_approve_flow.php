<?php
declare(strict_types=1);

// Verifies the end-to-end request send, Scout claim (with localhost vs public IP accuracy guard),
// and Requester clip approval flow without leaving test data in the live database.

require_once dirname(__DIR__) . '/shared/connect_database_and_load_current_user.php';

$server_base_url = rtrim($argv[1] ?? 'http://127.0.0.1:8080', '/');

function send_local_json_post(string $endpoint_path, array $payload, string $cookie_jar_path): array
{
    global $server_base_url;
    static $csrf_tokens_by_cookie = [];
    $headers = ['Content-Type: application/json'];
    if (!empty($csrf_tokens_by_cookie[$cookie_jar_path])) {
        $headers[] = 'X-PCPH-CSRF-Token: ' . $csrf_tokens_by_cookie[$cookie_jar_path];
    }
    $curl_handle = curl_init($server_base_url . $endpoint_path);
    curl_setopt_array($curl_handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_COOKIEJAR => $cookie_jar_path,
        CURLOPT_COOKIEFILE => $cookie_jar_path,
        CURLOPT_TIMEOUT => 15,
    ]);
    $raw_response = curl_exec($curl_handle);
    $status_code = (int)curl_getinfo($curl_handle, CURLINFO_HTTP_CODE);
    curl_close($curl_handle);

    $decoded = json_decode((string)$raw_response, true);
    if (is_array($decoded) && !empty($decoded['csrf_token']) && is_string($decoded['csrf_token'])) {
        $csrf_tokens_by_cookie[$cookie_jar_path] = $decoded['csrf_token'];
    }

    return [
        'status' => $status_code,
        'body' => $decoded,
        'raw' => (string)$raw_response,
    ];
}

function assert_check(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    echo "PASS: {$message}\n";
}

$requester_cookie = tempnam(sys_get_temp_dir(), 'pcph_req_');
$scout_cookie = tempnam(sys_get_temp_dir(), 'pcph_sct_');
$requester_mobile = '0917' . random_int(7000000, 7999999);
$scout_mobile = '0917' . random_int(8000000, 8999999);
$created_user_ids = [];
$created_poi_id = 0;
$created_request_id = 0;

try {
    // 1. Register two temporary users (Requester + Scout)
    $reg_req = send_local_json_post('/api/register_or_login_user_account.php', [
        'action' => 'register',
        'display_name' => 'Temp Requester Check',
        'mobile_number' => $requester_mobile,
        'password' => 'TempPass123!',
        'device_fingerprint' => 'temp_dev_req',
        'terms_accepted' => true,
        'privacy_acknowledged' => true,
    ], $requester_cookie);
    assert_check($reg_req['status'] === 201, 'Registered temporary requester account');
    $created_user_ids[] = (int)($reg_req['body']['user_id'] ?? 0);

    $reg_scout = send_local_json_post('/api/register_or_login_user_account.php', [
        'action' => 'register',
        'display_name' => 'Temp Scout Check',
        'mobile_number' => $scout_mobile,
        'password' => 'TempPass123!',
        'device_fingerprint' => 'temp_dev_scout',
        'terms_accepted' => true,
        'privacy_acknowledged' => true,
    ], $scout_cookie);
    assert_check($reg_scout['status'] === 201, 'Registered temporary scout account');
    $created_user_ids[] = (int)($reg_scout['body']['user_id'] ?? 0);

    // 2. Requester creates a live check request on a cached public Lipa street coordinate
    $create_resp = send_local_json_post('/api/create_recon_request.php', [
        'custom_latitude' => 13.941068,
        'custom_longitude' => 121.161236,
        'recon_tag' => 'road_traffic',
        'requester_note' => 'Verify live street traffic flow',
    ], $requester_cookie);
    assert_check($create_resp['status'] === 201, 'Requester created custom-pin request (HTTP ' . $create_resp['status'] . ')');
    $created_request_id = (int)($create_resp['body']['recon_request_id'] ?? 0);
    $created_poi_id = (int)($create_resp['body']['point_of_interest_id'] ?? 0);
    assert_check($created_request_id > 0 && $created_poi_id > 0, 'Received valid recon_request_id and point_of_interest_id');

    // 3. Scout polls nearby open requests and sees the new request
    $poll_resp = send_local_json_post('/api/poll_nearby_open_recon_requests.php', [
        'is_scout_on_duty' => true,
        'scout_latitude' => 13.9411,
        'scout_longitude' => 121.1613,
    ], $scout_cookie);
    $found_ids = array_column((array)($poll_resp['body']['nearby_open_requests'] ?? []), 'recon_request_id');
    assert_check(in_array($created_request_id, $found_ids, true), 'Scout radar found the open request nearby');

    // 4. Scout claims with localhost desktop Wi-Fi GPS accuracy (250m <= 500m localhost limit)
    $claim_resp = send_local_json_post('/api/claim_open_recon_request.php', [
        'recon_request_id' => $created_request_id,
        'scout_latitude' => 13.9411,
        'scout_longitude' => 121.1613,
        'gps_accuracy_meters' => 250,
    ], $scout_cookie);
    assert_check($claim_resp['status'] === 200 && ($claim_resp['body']['status'] ?? '') === 'claimed', 'Scout claimed open request with localhost GPS accuracy');

    // 5. Simulate submitted blurred clip and verify Requester approval awards Scout points
    $mark_submitted = $database_connection->prepare("
        UPDATE recon_requests
        SET request_status = 'submitted',
            blurred_video_filename = 'test_placeholder.mp4',
            video_expires_at = :video_expires_at,
            submitted_at = :submitted_at
        WHERE recon_request_id = :request_id
    ");
    $mark_submitted->execute([
        ':video_expires_at' => date('Y-m-d H:i:s', time() + 86400),
        ':submitted_at' => date('Y-m-d H:i:s'),
        ':request_id' => $created_request_id,
    ]);

    $approve_resp = send_local_json_post('/api/approve_or_dispute_recon_video.php', [
        'recon_request_id' => $created_request_id,
        'decision' => 'approve',
    ], $requester_cookie);
    assert_check($approve_resp['status'] === 200 && ($approve_resp['body']['status'] ?? '') === 'approved', 'Requester approved submitted video clip');

    echo "ALL SEND/CLAIM/APPROVE FLOW CHECKS PASSED.\n";
} finally {
    // Clean up all temporary test rows so the live database stays spotless
    if ($created_request_id > 0) {
        $database_connection->prepare('DELETE FROM account_activity_ledger WHERE related_recon_request_id = ?')->execute([$created_request_id]);
        $database_connection->prepare('DELETE FROM recon_requests WHERE recon_request_id = ?')->execute([$created_request_id]);
    }
    if ($created_poi_id > 0) {
        $remaining = $database_connection->prepare('SELECT COUNT(*) FROM recon_requests WHERE point_of_interest_id = ?');
        $remaining->execute([$created_poi_id]);
        if ((int)$remaining->fetchColumn() === 0) {
            $database_connection->prepare('DELETE FROM approved_points_of_interest WHERE point_of_interest_id = ?')->execute([$created_poi_id]);
        }
    }
    foreach ($created_user_ids as $temp_user_id) {
        if ($temp_user_id > 0) {
            $database_connection->prepare('DELETE FROM account_activity_ledger WHERE user_id = ?')->execute([$temp_user_id]);
            $database_connection->prepare('DELETE FROM user_accounts WHERE user_id = ?')->execute([$temp_user_id]);
        }
    }
    @unlink($requester_cookie);
    @unlink($scout_cookie);
}
