<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Manila');

$project_root_directory = dirname(__DIR__);
$private_storage_directory = $project_root_directory . '/private_storage';
$raw_uploads_directory = $private_storage_directory . '/raw_uploads_temp';
$blurred_videos_directory = $private_storage_directory . '/blurred_recon_videos';
$sqlite_database_path = $private_storage_directory . '/micro_recon_database.sqlite';

if (!file_exists($sqlite_database_path)) {
    require_once $project_root_directory . '/database/initialize_micro_recon_sqlite_database.php';
}

if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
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
require_once __DIR__ . '/classify_restricted_area_with_mapbox_and_gemini.php';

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
        if ($resolved_user_id === null && isset($_SESSION['authenticated_user_id']) && ctype_digit((string)$_SESSION['authenticated_user_id'])) {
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
    $logged_in_user_id = $_SESSION['authenticated_user_id'] ?? null;
    if (!is_int($logged_in_user_id) && !ctype_digit((string)$logged_in_user_id)) {
        send_json_response(['error' => 'Sign in with your mobile number first.'], 401);
    }

    $lookup_user_query = $database_connection->prepare("
        SELECT user_id, mobile_number, display_name, check_pass_balance, earned_reward_points,
               scout_approved_streak_count, total_approved_clips,
               is_scout_on_duty, last_known_latitude, last_known_longitude, last_location_updated_at,
               last_ip_address, device_fingerprint_hash, dispute_count_last_30_days,
               is_account_suspended, is_admin, created_at
        FROM user_accounts
        WHERE user_id = :user_id
    ");
    $lookup_user_query->execute([':user_id' => (int)$logged_in_user_id]);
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
    return (string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
}

function validate_requester_note_safety(string $raw_note): ?string
{
    $trimmed_note = trim($raw_note);
    if ($trimmed_note === '') {
        return null;
    }
    if (mb_strlen($trimmed_note) > 120) {
        return 'Keep your note under 120 characters.';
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
    return [
        // High-restriction security, government, medical, and correctional zones (strong red — strictly inside perimeter walls)
        [
            'zone_id' => 'malacanang_palace',
            'zone_kind' => 'restricted',
            'label' => 'Malacañang Palace Complex',
            'reason' => 'Government security complex — filming restricted.',
            'bounds' => [14.5924, 14.5955, 120.9918, 120.9962],
        ],
        [
            'zone_id' => 'camp_crame_pnp',
            'zone_kind' => 'restricted',
            'label' => 'Camp Crame (PNP HQ)',
            'reason' => 'Police headquarters — filming restricted.',
            'bounds' => [14.6068, 14.6126, 121.0512, 121.0556],
        ],
        [
            'zone_id' => 'camp_aguinaldo_afp',
            'zone_kind' => 'restricted',
            'label' => 'Camp Aguinaldo (AFP HQ)',
            'reason' => 'Military compound — filming restricted.',
            'bounds' => [14.6038, 14.6140, 121.0580, 121.0685],
        ],
        [
            'zone_id' => 'pgh_hospital_manila',
            'zone_kind' => 'restricted',
            'label' => 'Philippine General Hospital (PGH)',
            'reason' => 'Hospital & patient privacy zone — pin Taft Ave outside instead.',
            'bounds' => [14.5772, 14.5802, 120.9846, 120.9878],
        ],
        [
            'zone_id' => 'us_embassy_manila',
            'zone_kind' => 'restricted',
            'label' => 'U.S. Embassy Manila',
            'reason' => 'Diplomatic security zone — filming restricted.',
            'bounds' => [14.5748, 14.5774, 120.9765, 120.9788],
        ],
        [
            'zone_id' => 'fort_bonifacio_military',
            'zone_kind' => 'restricted',
            'label' => 'Fort Bonifacio Military Camp',
            'reason' => 'Military reservation — filming restricted.',
            'bounds' => [14.5265, 14.5365, 121.0460, 121.0560],
        ],
        [
            'zone_id' => 'new_bilibid_prison',
            'zone_kind' => 'restricted',
            'label' => 'New Bilibid Prison Compound',
            'reason' => 'Correctional facility — filming restricted.',
            'bounds' => [14.3770, 14.3875, 121.0245, 121.0355],
        ],
        // Private gated residential subdivisions & villages (light red — trimmed off EDSA/Ayala/Ortigas highways)
        [
            'zone_id' => 'forbes_park_makati',
            'zone_kind' => 'private',
            'label' => 'Forbes Park Village',
            'reason' => 'Private residential subdivision — pin public avenues outside the village gate.',
            'bounds' => [14.5440, 14.5555, 121.0315, 121.0425],
        ],
        [
            'zone_id' => 'dasmarinas_village_makati',
            'zone_kind' => 'private',
            'label' => 'Dasmariñas Village',
            'reason' => 'Private residential subdivision — pin EDSA or McKinley public sidewalks instead.',
            'bounds' => [14.5398, 14.5468, 121.0268, 121.0355],
        ],
        [
            'zone_id' => 'urdaneta_village_makati',
            'zone_kind' => 'private',
            'label' => 'Urdaneta Village',
            'reason' => 'Private residential village — pin Ayala Ave or EDSA exterior instead.',
            'bounds' => [14.5548, 14.5596, 121.0298, 121.0350],
        ],
        [
            'zone_id' => 'corinthian_gardens_qc',
            'zone_kind' => 'private',
            'label' => 'Corinthian Gardens',
            'reason' => 'Private gated subdivision — pin EDSA or Ortigas Ave public road instead.',
            'bounds' => [14.5962, 14.6018, 121.0642, 121.0728],
        ],
        [
            'zone_id' => 'valle_verde_pasig',
            'zone_kind' => 'private',
            'label' => 'Valle Verde Residential Villages',
            'reason' => 'Private gated residential area — pin C-5 or Ortigas public sidewalk instead.',
            'bounds' => [14.5785, 14.5878, 121.0665, 121.0752],
        ],
    ];
}

function build_visible_restricted_box_bounds(float $latitude, float $longitude, mixed $nominatim_boundingbox = null): array
{
    $min_half_span = 0.00045;
    if (is_array($nominatim_boundingbox) && count($nominatim_boundingbox) === 4) {
        $south = (float)$nominatim_boundingbox[0];
        $north = (float)$nominatim_boundingbox[1];
        $west = (float)$nominatim_boundingbox[2];
        $east = (float)$nominatim_boundingbox[3];
        if (($north - $south) < ($min_half_span * 2)) {
            $mid_lat = ($south + $north) / 2.0;
            $south = $mid_lat - $min_half_span;
            $north = $mid_lat + $min_half_span;
        }
        if (($east - $west) < ($min_half_span * 2)) {
            $mid_lng = ($west + $east) / 2.0;
            $west = $mid_lng - $min_half_span;
            $east = $mid_lng + $min_half_span;
        }
        return [round($south, 6), round($north, 6), round($west, 6), round($east, 6)];
    }

    return [
        round($latitude - $min_half_span, 6),
        round($latitude + $min_half_span, 6),
        round($longitude - $min_half_span, 6),
        round($longitude + $min_half_span, 6),
    ];
}

function configure_verified_https_curl(\CurlHandle $curl_handle, int $timeout_seconds = 8): void
{
    curl_setopt($curl_handle, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($curl_handle, CURLOPT_ENCODING, '');
    curl_setopt($curl_handle, CURLOPT_TIMEOUT, $timeout_seconds);
    curl_setopt($curl_handle, CURLOPT_CONNECTTIMEOUT, 5);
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

    foreach (get_known_restricted_zone_boxes() as $restricted_zone) {
        [$south, $north, $west, $east] = $restricted_zone['bounds'];
        if ($latitude >= $south && $latitude <= $north && $longitude >= $west && $longitude <= $east) {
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
    $mapbox_context = fetch_mapbox_place_and_landuse_context(
        $latitude,
        $longitude,
        (string)($api_config['mapbox_access_token'] ?? '')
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
                    'reason' => 'Private or restricted-access road detected by Mapbox. Pin an open public street instead.',
                    'radius_meters' => 85,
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
                        'reason' => "{$matched_label} zone detected by Mapbox. Pin a public road outside the compound instead.",
                        'radius_meters' => 110,
                    ];
                    break;
                }
            }
        }

        // Run Gemini API classifier using Mapbox ground-truth context for full Philippine restricted/private intelligence.
        $gemini_verdict = classify_philippines_spot_with_gemini_api($latitude, $longitude, $mapbox_context, $api_config);
        $road_or_place = (string)($mapbox_context['road_or_place_name'] ?: sprintf('Public Spot %.4f, %.4f', $latitude, $longitude));
        $barangay_name = (string)($mapbox_context['barangay_name'] ?? '');
        $city_or_town = (string)($mapbox_context['city_or_town_name'] ?: 'Philippines');

        if ($gemini_verdict !== null && !$gemini_verdict['allowed']) {
            $zone_kind = $gemini_verdict['zone_kind'] === 'private' ? 'private' : 'restricted';
            $zone_label = $gemini_verdict['zone_label'] !== '' ? $gemini_verdict['zone_label'] : $road_or_place;
            $reason_text = $gemini_verdict['reason'] !== ''
                ? $gemini_verdict['reason']
                : ($zone_kind === 'private'
                    ? 'Private residential area cannot be pinned. Choose a public street instead.'
                    : 'Restricted security or sensitive area cannot be pinned. Choose a public street instead.');
            $zone_bounds = is_array($mapbox_context['mapbox_bbox'] ?? null)
                ? build_visible_restricted_box_bounds($latitude, $longitude, $mapbox_context['mapbox_bbox'])
                : build_bounds_from_radius_meters($latitude, $longitude, (int)$gemini_verdict['suggested_radius_meters']);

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

        if ($deterministic_block !== null && $gemini_verdict === null) {
            $zone_bounds = is_array($mapbox_context['mapbox_bbox'] ?? null)
                ? build_visible_restricted_box_bounds($latitude, $longitude, $mapbox_context['mapbox_bbox'])
                : build_bounds_from_radius_meters($latitude, $longitude, (int)$deterministic_block['radius_meters']);

            if ($active_database instanceof PDO) {
                save_cached_restricted_area_verdict(
                    $active_database,
                    $latitude,
                    $longitude,
                    false,
                    (string)$deterministic_block['zone_kind'],
                    (string)$deterministic_block['zone_label'],
                    $city_or_town,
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

        $location_name = $barangay_name !== '' && !str_contains(strtolower($road_or_place), strtolower($barangay_name))
            ? "{$road_or_place}, {$barangay_name}"
            : $road_or_place;
        $clean_location_name = mb_substr(trim($location_name), 0, 118);
        $clean_district_label = mb_substr(trim($city_or_town), 0, 58);
        $verified_by = $gemini_verdict !== null ? 'mapbox_gemini' : 'mapbox_rules';
        $ai_reason = $gemini_verdict['reason'] ?? 'Verified public street exterior via Mapbox.';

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
            'exterior_vantage_note' => "Film from the public exterior near {$road_or_place} ({$clean_district_label}). Stay off private property.",
            'verified_by' => $verified_by,
            'ai_reason' => $ai_reason,
        ];
    }

    // Fallback to OpenStreetMap Nominatim + Gemini when Mapbox is unavailable.
    $nominatim_url = sprintf(
        'https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=%.6f&lon=%.6f&zoom=18&addressdetails=1&extratags=1',
        $latitude,
        $longitude
    );

    $curl_handle = curl_init($nominatim_url);
    configure_verified_https_curl($curl_handle, 6);
    curl_setopt($curl_handle, CURLOPT_HTTPHEADER, [
        'User-Agent: PaCheckPH-PCPH/3.0 (contact: local-beta)',
        'Accept-Language: en',
    ]);
    $raw_response = curl_exec($curl_handle);
    $http_status = (int)curl_getinfo($curl_handle, CURLINFO_HTTP_CODE);
    curl_close($curl_handle);

    if ($raw_response === false || $http_status !== 200) {
        $coord_label = sprintf('Public Road Spot (%.4f, %.4f)', $latitude, $longitude);
        return [
            'allowed' => true,
            'location_name' => $coord_label,
            'district_label' => 'Philippines',
            'exterior_vantage_note' => 'Film strictly from the nearest public road or sidewalk exterior only.',
            'verified_by' => 'coordinate_fallback',
        ];
    }

    $geo_data = json_decode((string)$raw_response, true);
    if (!is_array($geo_data)) {
        return ['allowed' => false, 'error' => 'Could not verify that map location.'];
    }

    $address = is_array($geo_data['address'] ?? null) ? $geo_data['address'] : [];
    $country_code = strtolower((string)($address['country_code'] ?? ''));
    if ($country_code !== '' && $country_code !== 'ph') {
        return ['allowed' => false, 'error' => 'Only public locations inside the Philippines are supported.'];
    }

    $osm_category = strtolower((string)($geo_data['category'] ?? ''));
    $osm_type = strtolower((string)($geo_data['type'] ?? ''));
    $place_name = strtolower((string)($geo_data['name'] ?? ''));
    $extra_tags = is_array($geo_data['extratags'] ?? null) ? $geo_data['extratags'] : [];
    $access_tag = strtolower((string)($extra_tags['access'] ?? ''));

    $is_private_gated_road = $osm_category === 'highway' && in_array($access_tag, ['private', 'no'], true);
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
        || ($osm_category === 'landuse' && $osm_type === 'residential');
    $is_restricted_site = in_array($osm_type, $restricted_sensitive_types, true)
        || in_array($osm_category, ['military'], true);

    if ($is_private_residence || $is_restricted_site) {
        $zone_kind = ($is_private_residence && !$is_restricted_site) ? 'private' : 'restricted';
        $zone_label = trim((string)($geo_data['name'] ?? '')) ?: ucfirst(str_replace('_', ' ', $osm_type ?: ($zone_kind === 'private' ? 'Private residence' : 'Restricted area')));
        return [
            'allowed' => false,
            'error' => $zone_kind === 'private'
                ? 'Private residences and residential compounds cannot be pinned. Tap a public road, highway, bridge, or plaza instead.'
                : 'Schools, hospitals, police/military, and restricted sites cannot be pinned. Tap a public road, highway, bridge, or plaza instead.',
            'restricted_zone_kind' => $zone_kind,
            'restricted_zone_label' => $zone_label,
            'restricted_zone_bounds' => build_visible_restricted_box_bounds($latitude, $longitude, $geo_data['boundingbox'] ?? null),
            'verified_by' => 'nominatim_rules',
        ];
    }

    foreach (['elementary school', 'high school', 'hospital', 'camp ', 'police station'] as $sensitive_phrase) {
        if (str_contains($place_name, $sensitive_phrase)) {
            $zone_label = trim((string)($geo_data['name'] ?? '')) ?: 'Restricted sensitive site';
            return [
                'allowed' => false,
                'error' => 'Sensitive sites (schools, hospitals, police/military) are blocked. Pin the nearest public street instead.',
                'restricted_zone_kind' => 'restricted',
                'restricted_zone_label' => $zone_label,
                'restricted_zone_bounds' => build_visible_restricted_box_bounds($latitude, $longitude, $geo_data['boundingbox'] ?? null),
                'verified_by' => 'nominatim_rules',
            ];
        }
    }

    $road_or_landmark = (string)(
        $geo_data['name']
        ?: ($address['road'] ?? '')
        ?: ($address['neighbourhood'] ?? '')
        ?: ($address['suburb'] ?? '')
        ?: sprintf('Public Spot %.4f, %.4f', $latitude, $longitude)
    );
    $barangay = (string)($address['quarter'] ?? $address['suburb'] ?? $address['village'] ?? '');
    $city_or_town = (string)($address['city'] ?? $address['town'] ?? $address['municipality'] ?? $address['county'] ?? $address['state'] ?? 'Philippines');

    $nominatim_context = [
        'full_address' => (string)($geo_data['display_name'] ?? ''),
        'road_or_place_name' => $road_or_landmark,
        'barangay_name' => $barangay,
        'city_or_town_name' => $city_or_town,
        'feature_type' => "{$osm_category}:{$osm_type}",
    ];
    $gemini_fallback_verdict = classify_philippines_spot_with_gemini_api($latitude, $longitude, $nominatim_context, $api_config);
    if ($gemini_fallback_verdict !== null && !$gemini_fallback_verdict['allowed']) {
        $zone_kind = $gemini_fallback_verdict['zone_kind'] === 'private' ? 'private' : 'restricted';
        $zone_label = $gemini_fallback_verdict['zone_label'] ?: $road_or_landmark;
        $zone_bounds = build_visible_restricted_box_bounds($latitude, $longitude, $geo_data['boundingbox'] ?? null);
        return [
            'allowed' => false,
            'error' => "{$zone_label} — {$gemini_fallback_verdict['reason']}",
            'restricted_zone_kind' => $zone_kind,
            'restricted_zone_label' => $zone_label,
            'restricted_zone_bounds' => $zone_bounds,
            'verified_by' => 'nominatim_gemini',
        ];
    }

    $location_name = $barangay !== '' && !str_contains(strtolower($road_or_landmark), strtolower($barangay))
        ? "{$road_or_landmark}, {$barangay}"
        : $road_or_landmark;

    return [
        'allowed' => true,
        'location_name' => mb_substr(trim($location_name), 0, 118),
        'district_label' => mb_substr(trim($city_or_town), 0, 58),
        'exterior_vantage_note' => "Film from the public exterior near {$road_or_landmark} ({$city_or_town}). Stay off private property.",
        'verified_by' => $gemini_fallback_verdict !== null ? 'nominatim_gemini' : 'nominatim_rules',
        'ai_reason' => $gemini_fallback_verdict['reason'] ?? '',
    ];
}

function award_scout_clip_points_and_streak_bonus(
    PDO $database_connection,
    int $scout_user_id,
    int $recon_request_id,
    int $base_reward_points,
    string $timestamp
): array {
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

function run_lightweight_expiry_maintenance(PDO $database_connection, string $blurred_videos_directory): void
{
    $current_manila_time = date('Y-m-d H:i:s');

    // Re-open claimed pins whose 5-minute upload timer expired.
    $reopen_stale_claims_query = $database_connection->prepare("
        UPDATE recon_requests
        SET request_status = 'open',
            claimed_by_scout_id = NULL,
            claimed_at = NULL,
            claim_expires_at = NULL,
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
        $database_connection->beginTransaction();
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
        $database_connection->commit();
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
        $database_connection->beginTransaction();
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
        $database_connection->commit();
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
}
