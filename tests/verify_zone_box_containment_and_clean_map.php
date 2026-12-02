<?php
declare(strict_types=1);

// Verifies:
// 1. Seeded test POIs are removed (points_of_interest starts clean).
// 2. Any offset coordinate falling inside a cached AI restricted/private box is blocked (403)
//    by BOTH resolve_and_validate_custom_pin.php AND create_recon_request.php.
// 3. Preset restricted/private boxes also reject requests with 403.

$server_base_url = rtrim($argv[1] ?? 'http://127.0.0.1:8080', '/');
$cookie_file_path = sys_get_temp_dir() . '/pcph_box_guard_' . bin2hex(random_bytes(4)) . '.cookies';

function call_api_json(string $url, string $method, string $cookie_path, ?array $payload = null): array
{
    static $csrf_tokens_by_cookie = [];
    $curl_handle = curl_init($url);
    curl_setopt($curl_handle, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($curl_handle, CURLOPT_CUSTOMREQUEST, $method);
    curl_setopt($curl_handle, CURLOPT_COOKIEJAR, $cookie_path);
    curl_setopt($curl_handle, CURLOPT_COOKIEFILE, $cookie_path);
    $headers = [];
    if ($method === 'POST' && !empty($csrf_tokens_by_cookie[$cookie_path])) {
        $headers[] = 'X-PCPH-CSRF-Token: ' . $csrf_tokens_by_cookie[$cookie_path];
    }
    if ($payload !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($curl_handle, CURLOPT_POSTFIELDS, json_encode($payload));
    }
    if (!empty($headers)) {
        curl_setopt($curl_handle, CURLOPT_HTTPHEADER, $headers);
    }
    $response_body = (string)curl_exec($curl_handle);
    $http_status = (int)curl_getinfo($curl_handle, CURLINFO_HTTP_CODE);
    curl_close($curl_handle);
    $decoded = json_decode($response_body, true);
    if (is_array($decoded) && !empty($decoded['csrf_token']) && is_string($decoded['csrf_token'])) {
        $csrf_tokens_by_cookie[$cookie_path] = $decoded['csrf_token'];
    }
    return ['status' => $http_status, 'json' => $decoded];
}

function assert_ok(bool $condition, string $label): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}

$login_response = call_api_json($server_base_url . '/api/register_or_login_user_account.php', 'POST', $cookie_file_path, [
    'action' => 'login',
    'mobile_number' => '09171110001',
    'password' => 'beta1234',
]);
assert_ok($login_response['status'] === 200, 'Signed in as requester account');

$pois_response = call_api_json($server_base_url . '/api/list_active_points_of_interest.php', 'GET', $cookie_file_path);
assert_ok($pois_response['status'] === 200, 'POI list endpoint returns 200');
assert_ok(
    count($pois_response['json']['points_of_interest'] ?? []) === 0,
    'Seeded test locations are removed (0 starter POIs)'
);

// Pick a cached AI blocked box and test an offset point INSIDE its bounding box (not its exact cell key).
$cached_ai_zone = null;
foreach (($pois_response['json']['restricted_zones'] ?? []) as $zone_row) {
    if (str_starts_with((string)($zone_row['zone_id'] ?? ''), 'ai_zone_') && count($zone_row['bounds'] ?? []) === 4) {
        $cached_ai_zone = $zone_row;
        break;
    }
}
assert_ok($cached_ai_zone !== null, 'Found at least one cached AI restricted/private box to test containment');

[$south, $north, $west, $east] = $cached_ai_zone['bounds'];
$offset_lat = round($south + (($north - $south) * 0.28), 6);
$offset_lng = round($west + (($east - $west) * 0.72), 6);

$pin_inside_cached_box = call_api_json($server_base_url . '/api/resolve_and_validate_custom_pin.php', 'POST', $cookie_file_path, [
    'latitude' => $offset_lat,
    'longitude' => $offset_lng,
]);
assert_ok(
    $pin_inside_cached_box['status'] === 403 && ($pin_inside_cached_box['json']['allowed'] ?? true) === false,
    "Offset coordinate ({$offset_lat}, {$offset_lng}) inside cached box '{$cached_ai_zone['label']}' is blocked (403)"
);

$request_inside_cached_box = call_api_json($server_base_url . '/api/create_recon_request.php', 'POST', $cookie_file_path, [
    'custom_latitude' => $offset_lat,
    'custom_longitude' => $offset_lng,
    'recon_tag' => 'road_traffic',
]);
assert_ok(
    $request_inside_cached_box['status'] === 403,
    'create_recon_request.php rejects video requests inside cached restricted/private box (403)'
);

$request_inside_preset_box = call_api_json($server_base_url . '/api/create_recon_request.php', 'POST', $cookie_file_path, [
    'custom_latitude' => 14.5760,
    'custom_longitude' => 120.9776,
    'recon_tag' => 'road_traffic',
]);
assert_ok(
    $request_inside_preset_box['status'] === 403,
    'create_recon_request.php rejects video requests inside tight U.S. Embassy Manila box (403)'
);

$mckinley_hill_check = call_api_json($server_base_url . '/api/resolve_and_validate_custom_pin.php', 'POST', $cookie_file_path, [
    'latitude' => 14.5345,
    'longitude' => 121.0505,
]);
assert_ok(
    ($mckinley_hill_check['json']['verified_by'] ?? '') !== 'known_security_box',
    'McKinley Hill commercial area is no longer swallowed by an oversized Fort Bonifacio preset box'
);

@unlink($cookie_file_path);
echo "All zone-box containment and clean map checks PASSED.\n";
