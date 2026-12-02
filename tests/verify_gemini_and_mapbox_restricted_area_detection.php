<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/shared/classify_restricted_area_with_mapbox_and_gemini.php';

$server_base_url = rtrim($argv[1] ?? 'http://127.0.0.1:8080', '/');

function assert_check(bool $condition, string $label): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}

function send_json_api(string $url, string $method = 'GET', string $cookie_file = '', ?array $payload = null): array
{
    static $csrf_tokens_by_cookie = [];
    $handle = curl_init($url);
    curl_setopt($handle, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($handle, CURLOPT_TIMEOUT, 20);
    curl_setopt($handle, CURLOPT_CUSTOMREQUEST, $method);
    if ($cookie_file !== '') {
        curl_setopt($handle, CURLOPT_COOKIEJAR, $cookie_file);
        curl_setopt($handle, CURLOPT_COOKIEFILE, $cookie_file);
    }
    $headers = [];
    if ($method === 'POST' && $cookie_file !== '' && !empty($csrf_tokens_by_cookie[$cookie_file])) {
        $headers[] = 'X-PCPH-CSRF-Token: ' . $csrf_tokens_by_cookie[$cookie_file];
    }
    if ($payload !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($handle, CURLOPT_POSTFIELDS, json_encode($payload));
    }
    if (!empty($headers)) {
        curl_setopt($handle, CURLOPT_HTTPHEADER, $headers);
    }
    $start_time = microtime(true);
    $raw_body = curl_exec($handle);
    $elapsed_ms = (int)round((microtime(true) - $start_time) * 1000);
    $status_code = (int)curl_getinfo($handle, CURLINFO_HTTP_CODE);
    curl_close($handle);

    $decoded = json_decode((string)$raw_body, true);
    if ($cookie_file !== '' && is_array($decoded) && !empty($decoded['csrf_token']) && is_string($decoded['csrf_token'])) {
        $csrf_tokens_by_cookie[$cookie_file] = $decoded['csrf_token'];
    }

    return [
        'status' => $status_code,
        'elapsed_ms' => $elapsed_ms,
        'json' => $decoded,
        'raw' => (string)$raw_body,
    ];
}

// Clear cache rows for our test coordinates so we verify a true live Gemini + Mapbox call first.
$sqlite_path = dirname(__DIR__) . '/private_storage/micro_recon_database.sqlite';
if (is_file($sqlite_path)) {
    $pdo = new PDO('sqlite:' . $sqlite_path);
    $pdo->exec("DELETE FROM ai_restricted_area_cache WHERE coordinate_cell_key IN ('14.5548,121.0482', '14.4215,121.0235', '14.5815,121.0537')");
}

$local_keys = load_external_api_keys_config();
$configured_gemini_key = (string)($local_keys['gemini_api_key'] ?? '');
$expects_mapbox = ($local_keys['mapbox_public_token'] ?? '') !== '';

$guest_pois = send_json_api($server_base_url . '/api/list_active_points_of_interest.php');
assert_check($guest_pois['status'] === 200, 'Guest POI list loads HTTP 200');
if ($expects_mapbox) {
    assert_check(str_starts_with((string)($guest_pois['json']['mapbox_access_token'] ?? ''), 'pk.'), 'Public landing map receives Mapbox public token');
} else {
    assert_check(($guest_pois['json']['mapbox_access_token'] ?? '') === '', 'Free OSM street map mode exposes zero Mapbox tokens');
}
assert_check(
    $configured_gemini_key === '' || !str_contains($guest_pois['raw'], $configured_gemini_key),
    'Gemini API key is never exposed in public API output'
);

$guest_pin_check = send_json_api($server_base_url . '/api/resolve_and_validate_custom_pin.php', 'POST', '', [
    'latitude' => 14.5815,
    'longitude' => 121.0537,
]);
assert_check($guest_pin_check['status'] === 401, 'Unauthenticated custom pin validation is rejected (401)');

$cookie_file = tempnam(sys_get_temp_dir(), 'pcph_geo_');
$login_response = send_json_api($server_base_url . '/api/register_or_login_user_account.php', 'POST', $cookie_file, [
    'action' => 'login',
    'mobile_number' => '09171110001',
    'password' => 'beta1234',
    'device_fingerprint' => 'verify_gemini_mapbox',
]);
assert_check($login_response['status'] === 200, 'Signed in as requester account');

$auth_pois = send_json_api($server_base_url . '/api/list_active_points_of_interest.php', 'GET', $cookie_file);
assert_check($auth_pois['status'] === 200, 'Authenticated POI response returns HTTP 200');

// 1. Live check: Hospital NOT in hardcoded boxes (St. Luke's Medical Center BGC)
$hospital_check = send_json_api($server_base_url . '/api/resolve_and_validate_custom_pin.php', 'POST', $cookie_file, [
    'latitude' => 14.5548,
    'longitude' => 121.0482,
]);
echo "  -> St. Luke's BGC ({$hospital_check['elapsed_ms']}ms): HTTP {$hospital_check['status']} " . json_encode($hospital_check['json']) . "\n";
assert_check(
    $hospital_check['status'] === 403
        && ($hospital_check['json']['allowed'] ?? true) === false
        && ($hospital_check['json']['restricted_zone_kind'] ?? '') === 'restricted'
        && count($hospital_check['json']['restricted_zone_bounds'] ?? []) === 4,
    'Blocks St. Luke\'s Medical Center BGC as restricted with bounding box'
);

if (!$expects_mapbox) {
    usleep(1200000); // Respect Nominatim 1 req/s policy between uncached test coordinates.
}

// 2. Live check: Gated private residential subdivision NOT in hardcoded boxes (Ayala Alabang)
$private_check = send_json_api($server_base_url . '/api/resolve_and_validate_custom_pin.php', 'POST', $cookie_file, [
    'latitude' => 14.4215,
    'longitude' => 121.0235,
]);
echo "  -> Ayala Alabang ({$private_check['elapsed_ms']}ms): HTTP {$private_check['status']} " . json_encode($private_check['json']) . "\n";
assert_check(
    $private_check['status'] === 403
        && ($private_check['json']['allowed'] ?? true) === false
        && in_array($private_check['json']['restricted_zone_kind'] ?? '', ['private', 'restricted'], true),
    'Blocks Ayala Alabang Village interior as private/restricted'
);

if (!$expects_mapbox) {
    usleep(1200000);
}

// 3. Live check: Major public highway / commuter hub (EDSA Crossing / Shaw Blvd)
$public_check = send_json_api($server_base_url . '/api/resolve_and_validate_custom_pin.php', 'POST', $cookie_file, [
    'latitude' => 14.5815,
    'longitude' => 121.0537,
]);
echo "  -> EDSA Shaw ({$public_check['elapsed_ms']}ms): HTTP {$public_check['status']} " . json_encode($public_check['json']) . "\n";
assert_check(
    $public_check['status'] === 200
        && ($public_check['json']['allowed'] ?? false) === true,
    'Approves public EDSA / Shaw Blvd commuter road'
);

// 4. Verify SQLite cache hit speed & persisted restricted zone shading on the map
$cached_hospital_check = send_json_api($server_base_url . '/api/resolve_and_validate_custom_pin.php', 'POST', $cookie_file, [
    'latitude' => 14.5548,
    'longitude' => 121.0482,
]);
echo "  -> Cached St. Luke's ({$cached_hospital_check['elapsed_ms']}ms): " . ($cached_hospital_check['json']['verified_by'] ?? '') . "\n";
assert_check(
    $cached_hospital_check['status'] === 403
        && str_ends_with((string)($cached_hospital_check['json']['verified_by'] ?? ''), '_cached'),
    'Second tap on St. Luke\'s serves fast cached verdict'
);

$updated_pois = send_json_api($server_base_url . '/api/list_active_points_of_interest.php', 'GET', $cookie_file);
$ai_zone_found = false;
foreach (($updated_pois['json']['restricted_zones'] ?? []) as $zone) {
    if (str_starts_with((string)($zone['zone_id'] ?? ''), 'ai_zone_')) {
        $ai_zone_found = true;
        break;
    }
}
assert_check($ai_zone_found, 'Discovered Gemini + Mapbox restricted areas persist into map restricted_zones overlay');

@unlink($cookie_file);
echo "\nALL GEMINI + MAPBOX RESTRICTED AREA VERIFICATION CHECKS PASSED.\n";
