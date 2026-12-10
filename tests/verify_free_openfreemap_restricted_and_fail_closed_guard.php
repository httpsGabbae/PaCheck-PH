<?php
declare(strict_types=1);

// Verifies 100% free OpenFreeMap + Nominatim + Gemini restricted/private blocking and strict fail-closed behavior.
putenv('PCPH_USE_MAPBOX=0');

require_once dirname(__DIR__) . '/shared/connect_database_and_load_current_user.php';

function assert_guard_check(bool $condition, string $label): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}

$loaded_config = load_external_api_keys_config();
assert_guard_check(
    $loaded_config['mapbox_server_token'] === '' && $loaded_config['mapbox_public_token'] === '',
    'PCPH_USE_MAPBOX=0 cleanly disables Mapbox (100% free OpenFreeMap mode)'
);

$memory_database = new PDO('sqlite::memory:');
$memory_database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$memory_database->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

$blocked_test_locations = [
    ['Camp Crame interior', 14.6085, 121.0550, ['restricted']],
    ['Fort Bonifacio military zone', 14.5255, 121.0365, ['restricted']],
    ['St. Luke\'s Medical Center BGC', 14.5548, 121.0482, ['restricted']],
    ['UP Diliman campus', 14.6538, 121.0685, ['restricted']],
    ['NAIA airport runway/aerodrome', 14.5086, 121.0194, ['restricted']],
    ['U.S. Embassy Manila', 14.5760, 120.9776, ['restricted']],
    ['Forbes Park gated village', 14.5522, 121.0358, ['private', 'restricted']],
    ['Ayala Alabang gated village', 14.4215, 121.0235, ['private', 'restricted']],
    ['Private residential court road', 14.6225, 121.0715, ['private', 'restricted']],
];

foreach ($blocked_test_locations as [$location_label, $latitude, $longitude, $expected_kinds]) {
    $verdict = reverse_geocode_and_validate_philippines_pin($latitude, $longitude, $memory_database);
    $actual_kind = (string)($verdict['restricted_zone_kind'] ?? 'public');
    $actual_source = (string)($verdict['verified_by'] ?? 'unknown');
    echo sprintf(
        "  [BLOCK TEST] %-32s => allowed=%s | kind=%-10s | by=%-26s | %s\n",
        $location_label,
        !empty($verdict['allowed']) ? 'TRUE' : 'false',
        $actual_kind,
        $actual_source,
        (string)($verdict['error'] ?? $verdict['ai_reason'] ?? '')
    );
    assert_guard_check(
        empty($verdict['allowed']) && empty($verdict['service_unavailable']) && in_array($actual_kind, $expected_kinds, true),
        "Blocks {$location_label}"
    );
}

$allowed_test_locations = [
    ['EDSA / Shaw Blvd public highway', 14.5815, 121.0537],
    ['Open public city street (P. Burgos St Makati)', 14.56530, 121.03030],
    ['Open provincial public road (Quilib Rosario)', 13.86092, 121.20665],
];

foreach ($allowed_test_locations as [$location_label, $latitude, $longitude]) {
    $verdict = reverse_geocode_and_validate_philippines_pin($latitude, $longitude, $memory_database);
    echo sprintf(
        "  [ALLOW TEST] %-32s => allowed=%s | by=%-26s | name=%s | %s\n",
        $location_label,
        !empty($verdict['allowed']) ? 'TRUE' : 'false',
        (string)($verdict['verified_by'] ?? 'unknown'),
        (string)($verdict['location_name'] ?? ''),
        (string)($verdict['ai_reason'] ?? $verdict['error'] ?? '')
    );
    assert_guard_check(
        !empty($verdict['allowed']),
        "Allows {$location_label}"
    );
}

// Verify strict fail-closed behavior in a fresh subprocess when Gemini API key is unavailable.
$project_root = str_replace('\\', '/', dirname(__DIR__));
$fail_closed_script_path = sys_get_temp_dir() . '/pcph_fail_closed_probe_' . bin2hex(random_bytes(4)) . '.php';
$fail_closed_probe = "<?php\n"
    . "putenv('PCPH_USE_MAPBOX=0');\n"
    . "putenv('PCPH_GEMINI_API_KEY=invalid_test_key_for_fail_closed');\n"
    . "require_once '{$project_root}/shared/connect_database_and_load_current_user.php';\n"
    . "\$mem = new PDO('sqlite::memory:');\n"
    . "\$mem->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);\n"
    . "\$mem->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);\n"
    . "\$result = reverse_geocode_and_validate_philippines_pin(14.5815, 121.0537, \$mem);\n"
    . "echo json_encode(['allowed' => !empty(\$result['allowed']), 'service_unavailable' => !empty(\$result['service_unavailable'])]);\n";
file_put_contents($fail_closed_script_path, $fail_closed_probe);
$probe_output = trim((string)shell_exec('php ' . escapeshellarg($fail_closed_script_path)));
@unlink($fail_closed_script_path);
$probe_json = json_decode($probe_output, true);
echo "  [FAIL-CLOSED TEST] Dead Gemini key => {$probe_output}\n";
assert_guard_check(
    is_array($probe_json) && $probe_json['allowed'] === false && $probe_json['service_unavailable'] === true,
    'Fails closed (503 service_unavailable) when Gemini safety verifier is unavailable'
);

echo "\nALL 100% FREE OPENFREEMAP RESTRICTED-ZONE AND FAIL-CLOSED CHECKS PASSED.\n";
