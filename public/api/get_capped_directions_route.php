<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

const DEFAULT_MONTHLY_MAPBOX_DIRECTIONS_CAP = 90000;
const ALLOWED_TRAVEL_MODES = ['walking', 'driving', 'motorcycle'];
const VALHALLA_PUBLIC_MAX_DISTANCE_METERS = 148000;

function ensure_monthly_directions_quota_table_exists(PDO $database_connection): void
{
    $database_connection->exec("
        CREATE TABLE IF NOT EXISTS monthly_directions_api_quota (
            quota_month_key TEXT PRIMARY KEY,
            request_count INTEGER NOT NULL DEFAULT 0,
            updated_at TEXT NOT NULL
        );
    ");
}

function get_monthly_directions_safety_cap(): int
{
    $configured_cap = (int)(getenv('PCPH_MAPBOX_DIRECTIONS_MONTHLY_CAP') ?: DEFAULT_MONTHLY_MAPBOX_DIRECTIONS_CAP);
    return max(0, min($configured_cap, 99000));
}

function try_reserve_monthly_mapbox_directions_slot(PDO $database_connection, int $monthly_cap): array
{
    ensure_monthly_directions_quota_table_exists($database_connection);
    $current_month_key = date('Y-m');
    $current_timestamp = date('Y-m-d H:i:s');

    if ($monthly_cap <= 0) {
        return ['allowed' => false, 'remaining' => 0, 'used' => 0];
    }

    $database_connection->exec('BEGIN IMMEDIATE');
    try {
        $database_connection->prepare("
            INSERT OR IGNORE INTO monthly_directions_api_quota (quota_month_key, request_count, updated_at)
            VALUES (:month_key, 0, :updated_at)
        ")->execute([
            ':month_key' => $current_month_key,
            ':updated_at' => $current_timestamp,
        ]);

        $count_statement = $database_connection->prepare("
            SELECT request_count FROM monthly_directions_api_quota WHERE quota_month_key = :month_key
        ");
        $count_statement->execute([':month_key' => $current_month_key]);
        $current_used_count = (int)$count_statement->fetchColumn();

        if ($current_used_count >= $monthly_cap) {
            $database_connection->exec('COMMIT');
            return ['allowed' => false, 'remaining' => 0, 'used' => $current_used_count];
        }

        $next_used_count = $current_used_count + 1;
        $database_connection->prepare("
            UPDATE monthly_directions_api_quota
            SET request_count = :next_count, updated_at = :updated_at
            WHERE quota_month_key = :month_key
        ")->execute([
            ':next_count' => $next_used_count,
            ':updated_at' => $current_timestamp,
            ':month_key' => $current_month_key,
        ]);

        $database_connection->exec('COMMIT');
        return [
            'allowed' => true,
            'remaining' => max(0, $monthly_cap - $next_used_count),
            'used' => $next_used_count,
        ];
    } catch (Throwable $transaction_error) {
        if ($database_connection->inTransaction()) {
            $database_connection->exec('ROLLBACK');
        }
        throw $transaction_error;
    }
}

function calculate_haversine_distance_meters(
    float $origin_latitude,
    float $origin_longitude,
    float $destination_latitude,
    float $destination_longitude
): int {
    $earth_radius_meters = 6371000.0;
    $delta_latitude = deg2rad($destination_latitude - $origin_latitude);
    $delta_longitude = deg2rad($destination_longitude - $origin_longitude);
    $haversine_part =
        sin($delta_latitude / 2) * sin($delta_latitude / 2) +
        cos(deg2rad($origin_latitude)) *
        cos(deg2rad($destination_latitude)) *
        sin($delta_longitude / 2) * sin($delta_longitude / 2);
    return (int)round($earth_radius_meters * 2.0 * atan2(sqrt($haversine_part), sqrt(max(0.0, 1.0 - $haversine_part))));
}

function estimate_fallback_duration_seconds(int $straight_distance_meters, string $travel_mode): int
{
    $meters_per_second = $travel_mode === 'walking' ? 1.3 : ($travel_mode === 'motorcycle' ? 8.0 : 6.5);
    return max(60, (int)round($straight_distance_meters / $meters_per_second));
}

function is_coordinate_within_philippines_routing_bounds(float $latitude, float $longitude): bool
{
    return $latitude >= 4.4 && $latitude <= 21.5 && $longitude >= 116.0 && $longitude <= 127.6;
}

function decode_valhalla_polyline6(string $encoded_polyline): array
{
    $decoded_coordinates = [];
    $encoded_length = strlen($encoded_polyline);
    $cursor = 0;
    $running_latitude = 0;
    $running_longitude = 0;

    while ($cursor < $encoded_length) {
        $shift = 0;
        $latitude_delta_bits = 0;
        do {
            if ($cursor >= $encoded_length) {
                return $decoded_coordinates;
            }
            $byte_value = ord($encoded_polyline[$cursor++]) - 63;
            $latitude_delta_bits |= ($byte_value & 0x1f) << $shift;
            $shift += 5;
        } while ($byte_value >= 0x20);
        $running_latitude += (($latitude_delta_bits & 1) !== 0) ? ~($latitude_delta_bits >> 1) : ($latitude_delta_bits >> 1);

        $shift = 0;
        $longitude_delta_bits = 0;
        do {
            if ($cursor >= $encoded_length) {
                return $decoded_coordinates;
            }
            $byte_value = ord($encoded_polyline[$cursor++]) - 63;
            $longitude_delta_bits |= ($byte_value & 0x1f) << $shift;
            $shift += 5;
        } while ($byte_value >= 0x20);
        $running_longitude += (($longitude_delta_bits & 1) !== 0) ? ~($longitude_delta_bits >> 1) : ($longitude_delta_bits >> 1);

        $decoded_coordinates[] = [
            round($running_latitude / 1000000.0, 6),
            round($running_longitude / 1000000.0, 6),
        ];
    }

    return $decoded_coordinates;
}

function build_fallback_directions_payload(
    float $origin_latitude,
    float $origin_longitude,
    float $destination_latitude,
    float $destination_longitude,
    string $travel_mode,
    string $fallback_reason,
    int $monthly_quota_remaining
): array {
    $straight_distance_meters = calculate_haversine_distance_meters(
        $origin_latitude,
        $origin_longitude,
        $destination_latitude,
        $destination_longitude
    );
    return [
        'route_available' => false,
        'provider' => 'fallback_direct',
        'fallback_reason' => $fallback_reason,
        'travel_mode' => $travel_mode,
        'distance_meters' => $straight_distance_meters,
        'duration_seconds' => estimate_fallback_duration_seconds($straight_distance_meters, $travel_mode),
        'geometry_lat_lng' => [
            [round($origin_latitude, 6), round($origin_longitude, 6)],
            [round($destination_latitude, 6), round($destination_longitude, 6)],
        ],
        'first_step_instruction' => '',
        'turn_by_turn_steps' => [],
        'monthly_quota_remaining' => $monthly_quota_remaining,
    ];
}

// shortcut: public FOSSGIS Valhalla covers pilot PH traffic up to 150 km/route; self-host Valhalla on a PH .osm.pbf extract for high-volume production.
function fetch_valhalla_free_directions_route(
    float $origin_latitude,
    float $origin_longitude,
    float $destination_latitude,
    float $destination_longitude,
    string $travel_mode
): ?array {
    $valhalla_costing = $travel_mode === 'walking'
        ? 'pedestrian'
        : ($travel_mode === 'motorcycle' ? 'motorcycle' : 'auto');

    $request_payload = json_encode([
        'locations' => [
            ['lat' => round($origin_latitude, 6), 'lon' => round($origin_longitude, 6)],
            ['lat' => round($destination_latitude, 6), 'lon' => round($destination_longitude, 6)],
        ],
        'costing' => $valhalla_costing,
        'directions_options' => [
            'units' => 'kilometers',
            'language' => 'en-US',
        ],
    ]);

    $valhalla_endpoint = trim((string)(getenv('PCPH_VALHALLA_ROUTE_URL') ?: 'https://valhalla1.openstreetmap.de/route'));
    $curl_handle = curl_init($valhalla_endpoint);
    curl_setopt_array($curl_handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $request_payload,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Accept: application/json',
            'User-Agent: PaCheckPH-Pilot/1.0 (https://pacheck.ph)',
            'X-Client-Id: pacheck-ph-pilot',
        ],
    ]);
    $raw_response = curl_exec($curl_handle);
    $http_status = (int)curl_getinfo($curl_handle, CURLINFO_HTTP_CODE);
    curl_close($curl_handle);

    if (!is_string($raw_response) || $http_status !== 200) {
        return null;
    }

    $decoded_response = json_decode($raw_response, true);
    $first_leg = is_array($decoded_response['trip']['legs'][0] ?? null) ? $decoded_response['trip']['legs'][0] : null;
    $encoded_shape = is_string($first_leg['shape'] ?? null) ? $first_leg['shape'] : '';
    if ($first_leg === null || $encoded_shape === '') {
        return null;
    }

    $geometry_lat_lng = decode_valhalla_polyline6($encoded_shape);
    if (count($geometry_lat_lng) < 2) {
        return null;
    }

    $turn_by_turn_steps = [];
    $raw_maneuvers = is_array($first_leg['maneuvers'] ?? null) ? $first_leg['maneuvers'] : [];
    foreach ($raw_maneuvers as $maneuver) {
        if (!is_array($maneuver)) {
            continue;
        }
        $instruction_text = trim((string)($maneuver['instruction'] ?? ''));
        if ($instruction_text === '') {
            continue;
        }
        $shape_index = isset($maneuver['begin_shape_index']) ? (int)$maneuver['begin_shape_index'] : 0;
        $clamped_index = max(0, min($shape_index, count($geometry_lat_lng) - 1));
        $step_point = $geometry_lat_lng[$clamped_index];

        $turn_by_turn_steps[] = [
            'instruction' => $instruction_text,
            'distance_meters' => max(0, (int)round(((float)($maneuver['length'] ?? 0.0)) * 1000.0)),
            'duration_seconds' => max(0, (int)round((float)($maneuver['time'] ?? 0.0))),
            'latitude' => $step_point[0],
            'longitude' => $step_point[1],
        ];
    }

    $summary_length_km = (float)($first_leg['summary']['length'] ?? 0.0);
    $summary_time_sec = (float)($first_leg['summary']['time'] ?? 60.0);

    return [
        'provider' => 'valhalla_osm',
        'distance_meters' => max(1, (int)round($summary_length_km * 1000.0)),
        'duration_seconds' => max(60, (int)round($summary_time_sec)),
        'geometry_lat_lng' => $geometry_lat_lng,
        'first_step_instruction' => $turn_by_turn_steps[0]['instruction'] ?? '',
        'turn_by_turn_steps' => $turn_by_turn_steps,
    ];
}

function fetch_mapbox_directions_route(
    string $mapbox_server_token,
    float $origin_latitude,
    float $origin_longitude,
    float $destination_latitude,
    float $destination_longitude,
    string $travel_mode
): ?array {
    $mapbox_profile = $travel_mode === 'walking' ? 'walking' : 'driving';
    $coordinates_segment = sprintf(
        '%.6f,%.6f;%.6f,%.6f',
        $origin_longitude,
        $origin_latitude,
        $destination_longitude,
        $destination_latitude
    );
    $request_url =
        'https://api.mapbox.com/directions/v5/mapbox/' . $mapbox_profile . '/' . $coordinates_segment .
        '?geometries=geojson&overview=full&steps=true&language=en&access_token=' . rawurlencode($mapbox_server_token);

    $curl_handle = curl_init($request_url);
    curl_setopt_array($curl_handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 6,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
    ]);
    $raw_response = curl_exec($curl_handle);
    $http_status = (int)curl_getinfo($curl_handle, CURLINFO_HTTP_CODE);
    curl_close($curl_handle);

    if (!is_string($raw_response) || $http_status !== 200) {
        return null;
    }

    $decoded_response = json_decode($raw_response, true);
    $best_route = is_array($decoded_response['routes'][0] ?? null) ? $decoded_response['routes'][0] : null;
    $raw_coordinates = is_array($best_route['geometry']['coordinates'] ?? null)
        ? $best_route['geometry']['coordinates']
        : [];

    if ($best_route === null || count($raw_coordinates) < 2) {
        return null;
    }

    $geometry_lat_lng = [];
    foreach ($raw_coordinates as $coordinate_pair) {
        if (is_array($coordinate_pair) && count($coordinate_pair) >= 2) {
            $geometry_lat_lng[] = [round((float)$coordinate_pair[1], 6), round((float)$coordinate_pair[0], 6)];
        }
    }

    if (count($geometry_lat_lng) < 2) {
        return null;
    }

    $turn_by_turn_steps = [];
    $first_leg_steps = $best_route['legs'][0]['steps'] ?? [];
    if (is_array($first_leg_steps)) {
        foreach ($first_leg_steps as $step_entry) {
            $instruction_text = trim((string)($step_entry['maneuver']['instruction'] ?? ''));
            if ($instruction_text === '') {
                continue;
            }
            $maneuver_location = is_array($step_entry['maneuver']['location'] ?? null)
                ? $step_entry['maneuver']['location']
                : null;
            $turn_by_turn_steps[] = [
                'instruction' => $instruction_text,
                'distance_meters' => max(0, (int)round((float)($step_entry['distance'] ?? 0))),
                'duration_seconds' => max(0, (int)round((float)($step_entry['duration'] ?? 0))),
                'latitude' => $maneuver_location ? round((float)$maneuver_location[1], 6) : $geometry_lat_lng[0][0],
                'longitude' => $maneuver_location ? round((float)$maneuver_location[0], 6) : $geometry_lat_lng[0][1],
            ];
        }
    }

    return [
        'provider' => 'mapbox',
        'distance_meters' => max(1, (int)round((float)($best_route['distance'] ?? 0))),
        'duration_seconds' => max(60, (int)round((float)($best_route['duration'] ?? 60))),
        'geometry_lat_lng' => $geometry_lat_lng,
        'first_step_instruction' => $turn_by_turn_steps[0]['instruction'] ?? '',
        'turn_by_turn_steps' => $turn_by_turn_steps,
    ];
}

if (PHP_SAPI !== 'cli' || realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        send_json_response(['error' => 'Use POST to fetch directions.'], 405);
    }

    $current_user = require_authenticated_user($database_connection);
    require_valid_csrf_and_origin_for_post(true, true);

    $client_ip_address = get_client_ip_address();
    enforce_sqlite_rate_limit(
        $database_connection,
        'directions_user:' . (int)$current_user['user_id'],
        25,
        300,
        'Too many route requests. Please wait a moment or open Google Maps directly.'
    );
    enforce_sqlite_rate_limit(
        $database_connection,
        'directions_ip:' . $client_ip_address,
        50,
        300,
        'Too many route requests from this network. Please retry shortly.'
    );

    $request_body = read_json_request_body();
    $origin_latitude = isset($request_body['origin_latitude']) ? (float)$request_body['origin_latitude'] : null;
    $origin_longitude = isset($request_body['origin_longitude']) ? (float)$request_body['origin_longitude'] : null;
    $destination_latitude = isset($request_body['destination_latitude']) ? (float)$request_body['destination_latitude'] : null;
    $destination_longitude = isset($request_body['destination_longitude']) ? (float)$request_body['destination_longitude'] : null;
    $travel_mode = strtolower(trim((string)($request_body['travel_mode'] ?? 'walking')));

    if (
        $origin_latitude === null ||
        $origin_longitude === null ||
        $destination_latitude === null ||
        $destination_longitude === null ||
        !is_finite($origin_latitude) ||
        !is_finite($origin_longitude) ||
        !is_finite($destination_latitude) ||
        !is_finite($destination_longitude)
    ) {
        send_json_response(['error' => 'Provide valid origin and destination coordinates.'], 422);
    }

    if (!in_array($travel_mode, ALLOWED_TRAVEL_MODES, true)) {
        send_json_response(['error' => 'Travel mode must be walking, driving, or motorcycle.'], 422);
    }

    if (
        !is_coordinate_within_philippines_routing_bounds($origin_latitude, $origin_longitude) ||
        !is_coordinate_within_philippines_routing_bounds($destination_latitude, $destination_longitude)
    ) {
        send_json_response(['error' => 'In-app routing is available for locations inside the Philippines.'], 422);
    }

    $straight_distance_meters = calculate_haversine_distance_meters(
        $origin_latitude,
        $origin_longitude,
        $destination_latitude,
        $destination_longitude
    );

    // 1. Primary default: 100% Free, Zero-Signup, Zero-API-Key Valhalla (OSM) road-following routing
    if ($straight_distance_meters <= VALHALLA_PUBLIC_MAX_DISTANCE_METERS) {
        $valhalla_route = fetch_valhalla_free_directions_route(
            $origin_latitude,
            $origin_longitude,
            $destination_latitude,
            $destination_longitude,
            $travel_mode
        );
        if ($valhalla_route !== null) {
            send_json_response([
                'route_available' => true,
                'provider' => $valhalla_route['provider'],
                'travel_mode' => $travel_mode,
                'distance_meters' => $valhalla_route['distance_meters'],
                'duration_seconds' => $valhalla_route['duration_seconds'],
                'geometry_lat_lng' => $valhalla_route['geometry_lat_lng'],
                'first_step_instruction' => $valhalla_route['first_step_instruction'],
                'turn_by_turn_steps' => $valhalla_route['turn_by_turn_steps'],
                'monthly_quota_remaining' => get_monthly_directions_safety_cap(),
            ]);
        }
    }

    // 2. Optional backup if Mapbox is explicitly enabled (hard-capped at 90k/month for 0 PHP overage)
    $api_keys_config = load_external_api_keys_config();
    $mapbox_server_token = trim((string)($api_keys_config['mapbox_server_token'] ?? ''));
    $monthly_cap = get_monthly_directions_safety_cap();

    if ($mapbox_server_token !== '') {
        $quota_reservation = try_reserve_monthly_mapbox_directions_slot($database_connection, $monthly_cap);
        if (!empty($quota_reservation['allowed'])) {
            $mapbox_route = fetch_mapbox_directions_route(
                $mapbox_server_token,
                $origin_latitude,
                $origin_longitude,
                $destination_latitude,
                $destination_longitude,
                $travel_mode
            );
            if ($mapbox_route !== null) {
                send_json_response([
                    'route_available' => true,
                    'provider' => $mapbox_route['provider'],
                    'travel_mode' => $travel_mode,
                    'distance_meters' => $mapbox_route['distance_meters'],
                    'duration_seconds' => $mapbox_route['duration_seconds'],
                    'geometry_lat_lng' => $mapbox_route['geometry_lat_lng'],
                    'first_step_instruction' => $mapbox_route['first_step_instruction'],
                    'turn_by_turn_steps' => $mapbox_route['turn_by_turn_steps'],
                    'monthly_quota_remaining' => (int)$quota_reservation['remaining'],
                ]);
            }
        }
    }

    $fallback_reason = $straight_distance_meters > VALHALLA_PUBLIC_MAX_DISTANCE_METERS
        ? 'route_exceeds_free_distance_limit'
        : 'provider_unavailable';

    send_json_response(
        build_fallback_directions_payload(
            $origin_latitude,
            $origin_longitude,
            $destination_latitude,
            $destination_longitude,
            $travel_mode,
            $fallback_reason,
            $monthly_cap
        )
    );
}
