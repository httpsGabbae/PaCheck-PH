<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/public/api/get_capped_directions_route.php';

function assert_directions_proxy_check(bool $condition, string $label): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}

// Isolated in-memory SQLite DB so live data is never modified.
$memory_pdo = new PDO('sqlite::memory:');
$memory_pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$memory_pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

// 1. Hard monthly cap strictly blocks once cap is reached (cap = 2 for test).
$slot_one = try_reserve_monthly_mapbox_directions_slot($memory_pdo, 2);
$slot_two = try_reserve_monthly_mapbox_directions_slot($memory_pdo, 2);
$slot_three = try_reserve_monthly_mapbox_directions_slot($memory_pdo, 2);

assert_directions_proxy_check(
    $slot_one['allowed'] === true && $slot_one['remaining'] === 1 && $slot_one['used'] === 1,
    'First monthly Mapbox slot reserved (1/2 used, 1 remaining)'
);
assert_directions_proxy_check(
    $slot_two['allowed'] === true && $slot_two['remaining'] === 0 && $slot_two['used'] === 2,
    'Second monthly Mapbox slot reserved (2/2 used, 0 remaining)'
);
assert_directions_proxy_check(
    $slot_three['allowed'] === false && $slot_three['remaining'] === 0 && $slot_three['used'] === 2,
    'Third request is hard-blocked once monthly safety cap is reached (0 overage)'
);

// 2. Philippines routing bounds validation
assert_directions_proxy_check(
    is_coordinate_within_philippines_routing_bounds(14.5547, 121.0244) === true,
    'Makati coordinates pass Philippines routing bounds check'
);
assert_directions_proxy_check(
    is_coordinate_within_philippines_routing_bounds(35.6762, 139.6503) === false,
    'Foreign coordinates (Tokyo) are rejected outside Philippines bounds'
);

// 3. Direct fallback payload calculation (including turn_by_turn_steps array)
$fallback = build_fallback_directions_payload(
    14.5995,
    120.9842,
    14.5547,
    121.0244,
    'motorcycle',
    'monthly_cap_reached',
    0
);
assert_directions_proxy_check(
    $fallback['route_available'] === false &&
        $fallback['provider'] === 'fallback_direct' &&
        $fallback['travel_mode'] === 'motorcycle' &&
        $fallback['fallback_reason'] === 'monthly_cap_reached' &&
        $fallback['distance_meters'] > 5000 &&
        count($fallback['geometry_lat_lng']) === 2 &&
        is_array($fallback['turn_by_turn_steps']) &&
        count($fallback['turn_by_turn_steps']) === 0,
    'Direct fallback payload returns clean guide geometry, motorcycle mode, empty steps array, and accurate distance'
);

// 4. Valhalla polyline6 precision decoder (positive and negative coordinate deltas)
function encode_polyline6_value_for_test(int $signed_delta): string
{
    $shifted_bits = $signed_delta < 0 ? ~($signed_delta << 1) : ($signed_delta << 1);
    $encoded_chunk = '';
    while ($shifted_bits >= 0x20) {
        $encoded_chunk .= chr((0x20 | ($shifted_bits & 0x1f)) + 63);
        $shifted_bits >>= 5;
    }
    return $encoded_chunk . chr($shifted_bits + 63);
}

$sample_route_points = [
    [14.599500, 120.984200],
    [14.554700, 121.024400],
    [14.560125, 121.019875],
];
$encoded_test_polyline6 = '';
$previous_scaled_latitude = 0;
$previous_scaled_longitude = 0;
foreach ($sample_route_points as [$point_latitude, $point_longitude]) {
    $scaled_latitude = (int)round($point_latitude * 1000000);
    $scaled_longitude = (int)round($point_longitude * 1000000);
    $encoded_test_polyline6 .= encode_polyline6_value_for_test($scaled_latitude - $previous_scaled_latitude);
    $encoded_test_polyline6 .= encode_polyline6_value_for_test($scaled_longitude - $previous_scaled_longitude);
    $previous_scaled_latitude = $scaled_latitude;
    $previous_scaled_longitude = $scaled_longitude;
}

$decoded_test_points = decode_valhalla_polyline6($encoded_test_polyline6);
assert_directions_proxy_check(
    count($decoded_test_points) === 3 &&
        abs($decoded_test_points[0][0] - 14.599500) < 0.000001 &&
        abs($decoded_test_points[0][1] - 120.984200) < 0.000001 &&
        abs($decoded_test_points[1][0] - 14.554700) < 0.000001 &&
        abs($decoded_test_points[1][1] - 121.024400) < 0.000001 &&
        abs($decoded_test_points[2][0] - 14.560125) < 0.000001 &&
        abs($decoded_test_points[2][1] - 121.019875) < 0.000001,
    'Valhalla polyline6 decoder accurately decodes multi-point positive and negative deltas'
);

echo "ALL CAPPED DIRECTIONS PROXY CHECKS PASSED.\n";
