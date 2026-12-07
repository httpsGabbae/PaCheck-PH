<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    send_json_response(['error' => 'Use GET with latitude and longitude for external weather context.'], 405);
}

$current_user = require_authenticated_user($database_connection);
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}
ensure_extended_platform_tables_and_columns($database_connection);

$latitude = isset($_GET['latitude']) && is_numeric($_GET['latitude']) ? (float)$_GET['latitude'] : null;
$longitude = isset($_GET['longitude']) && is_numeric($_GET['longitude']) ? (float)$_GET['longitude'] : null;
if ($latitude === null || $longitude === null || $latitude < 4.4 || $latitude > 21.4 || $longitude < 116.0 || $longitude > 127.5) {
    send_json_response(['error' => 'Provide valid Philippine latitude and longitude coordinates.'], 422);
}

$grid_lat = round($latitude * 20.0) / 20.0;
$grid_lng = round($longitude * 20.0) / 20.0;
$grid_cell_key = sprintf('%.2f,%.2f', $grid_lat, $grid_lng);
$cache_cutoff = date('Y-m-d H:i:s', time() - 600);

$cache_query = $database_connection->prepare("
    SELECT temperature_c, precipitation_mm, weather_code, weather_label, wind_kph, fetched_at
    FROM weather_context_cache
    WHERE grid_cell_key = :cell_key AND fetched_at >= :cutoff
");
$cache_query->execute([':cell_key' => $grid_cell_key, ':cutoff' => $cache_cutoff]);
$cached = $cache_query->fetch();

$disclaimer_text = 'External regional weather estimate (Open-Meteo), not direct proof of exact street-level flooding or road conditions.';
if ($cached) {
    send_json_response([
        'weather_available' => true,
        'provider' => 'open_meteo',
        'is_external_weather_data' => true,
        'temperature_c' => (float)$cached['temperature_c'],
        'precipitation_mm' => (float)$cached['precipitation_mm'],
        'weather_code' => (int)$cached['weather_code'],
        'weather_label' => (string)$cached['weather_label'],
        'wind_kph' => (float)$cached['wind_kph'],
        'fetched_at' => (string)$cached['fetched_at'],
        'disclaimer' => $disclaimer_text,
    ]);
}

$weather_url = sprintf(
    'https://api.open-meteo.com/v1/forecast?latitude=%.4f&longitude=%.4f&current=temperature_2m,precipitation,weather_code,wind_speed_10m&timezone=Asia%%2FManila',
    $grid_lat,
    $grid_lng
);
$curl_handle = curl_init($weather_url);
configure_verified_https_curl($curl_handle, 4);
$raw_response = curl_exec($curl_handle);
$http_status = (int)curl_getinfo($curl_handle, CURLINFO_HTTP_CODE);
curl_close($curl_handle);

if (!is_string($raw_response) || $http_status !== 200) {
    send_json_response([
        'weather_available' => false,
        'provider' => 'open_meteo',
        'is_external_weather_data' => true,
        'disclaimer' => 'External weather provider is temporarily unavailable. Check actual street footage instead.',
    ]);
}

$decoded = json_decode($raw_response, true);
$current = is_array($decoded['current'] ?? null) ? $decoded['current'] : null;
if ($current === null) {
    send_json_response([
        'weather_available' => false,
        'provider' => 'open_meteo',
        'is_external_weather_data' => true,
        'disclaimer' => 'External weather reading was unavailable.',
    ]);
}

$weather_code = (int)($current['weather_code'] ?? 0);
$weather_label = match (true) {
    $weather_code === 0 => 'Clear sky',
    in_array($weather_code, [1, 2, 3], true) => 'Partly cloudy / overcast',
    in_array($weather_code, [45, 48], true) => 'Foggy / hazy',
    in_array($weather_code, [51, 53, 55, 56, 57], true) => 'Light drizzle',
    in_array($weather_code, [61, 63, 65, 80, 81, 82], true) => 'Rain showers',
    in_array($weather_code, [95, 96, 99], true) => 'Thunderstorm',
    default => 'Variable weather',
};

$temperature_c = round((float)($current['temperature_2m'] ?? 0.0), 1);
$precipitation_mm = round((float)($current['precipitation'] ?? 0.0), 2);
$wind_kph = round((float)($current['wind_speed_10m'] ?? 0.0), 1);
$fetched_at = date('Y-m-d H:i:s');

$database_connection->prepare("
    INSERT OR REPLACE INTO weather_context_cache
        (grid_cell_key, temperature_c, precipitation_mm, weather_code, weather_label, wind_kph, fetched_at)
    VALUES
        (:cell_key, :temp, :precip, :code, :label, :wind, :fetched_at)
")->execute([
    ':cell_key' => $grid_cell_key,
    ':temp' => $temperature_c,
    ':precip' => $precipitation_mm,
    ':code' => $weather_code,
    ':label' => $weather_label,
    ':wind' => $wind_kph,
    ':fetched_at' => $fetched_at,
]);

send_json_response([
    'weather_available' => true,
    'provider' => 'open_meteo',
    'is_external_weather_data' => true,
    'temperature_c' => $temperature_c,
    'precipitation_mm' => $precipitation_mm,
    'weather_code' => $weather_code,
    'weather_label' => $weather_label,
    'wind_kph' => $wind_kph,
    'fetched_at' => $fetched_at,
    'disclaimer' => $disclaimer_text,
]);
