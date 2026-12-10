<?php
declare(strict_types=1);

function load_external_api_keys_config(): array
{
    static $cached_config = null;
    if (is_array($cached_config)) {
        return $cached_config;
    }

    $local_config_file = dirname(__DIR__) . '/private_storage/external_api_keys_config.php';
    $file_values = is_file($local_config_file) ? require $local_config_file : [];
    if (!is_array($file_values)) {
        $file_values = [];
    }

    $app_env_value = strtolower(trim((string)(getenv('PCPH_APP_ENV') ?: ($file_values['app_env'] ?? 'production'))));
    $admin_initial_password = trim((string)(getenv('PCPH_ADMIN_INITIAL_PASSWORD') ?: ($file_values['admin_initial_password'] ?? '')));
    $gemini_env_key = trim(
        (string)(
            getenv('PCPH_GEMINI_API_KEY')
            ?: getenv('SILIP_GEMINI_API_KEY')
            ?: getenv('GEMINI_API_KEY')
            ?: getenv('GOOGLE_API_KEY')
            ?: ''
        ),
        " \t\n\r\0\x0B\"'"
    );
    $gemini_env_model = trim((string)(getenv('PCPH_GEMINI_MODEL') ?: getenv('SILIP_GEMINI_MODEL') ?: ''));

    // Default to 100% free OpenStreetMap street map + OpenFreeMap/Nominatim (no card or Mapbox account required).
    // Opt into Mapbox only when PCPH_USE_MAPBOX=1 is explicitly enabled.
    $raw_use_mapbox_env = getenv('PCPH_USE_MAPBOX');
    $use_mapbox_env = $raw_use_mapbox_env !== false ? trim((string)$raw_use_mapbox_env) : '';
    $use_mapbox = $use_mapbox_env !== ''
        ? in_array(strtolower($use_mapbox_env), ['1', 'true', 'yes'], true)
        : !empty($file_values['use_mapbox']);

    $mapbox_legacy_token = $use_mapbox
        ? trim((string)(getenv('PCPH_MAPBOX_ACCESS_TOKEN') ?: getenv('SILIP_MAPBOX_ACCESS_TOKEN') ?: ($file_values['mapbox_access_token'] ?? '')))
        : '';
    $mapbox_public_token = $use_mapbox
        ? trim((string)(getenv('PCPH_MAPBOX_PUBLIC_TOKEN') ?: ($file_values['mapbox_public_token'] ?? '')))
        : '';
    $mapbox_server_token = $use_mapbox
        ? trim((string)(getenv('PCPH_MAPBOX_SERVER_TOKEN') ?: ($file_values['mapbox_server_token'] ?? '')))
        : '';
    $mapbox_permanent_env = trim((string)(getenv('PCPH_MAPBOX_PERMANENT_GEOCODING') ?: ''));
    $mapbox_permanent_geocoding = $mapbox_permanent_env !== ''
        ? in_array(strtolower($mapbox_permanent_env), ['1', 'true', 'yes'], true)
        : !empty($file_values['mapbox_permanent_geocoding']);

    $raw_trusted_proxies = getenv('PCPH_TRUSTED_PROXY_IPS');
    if ($raw_trusted_proxies !== false && trim((string)$raw_trusted_proxies) !== '') {
        $trusted_proxy_ips = array_values(array_filter(array_map('trim', explode(',', (string)$raw_trusted_proxies))));
    } elseif (is_array($file_values['trusted_proxy_ips'] ?? null)) {
        $trusted_proxy_ips = array_values(array_filter(array_map('trim', $file_values['trusted_proxy_ips'])));
    } else {
        $trusted_proxy_ips = [];
    }

    $contact_email = trim((string)(getenv('PCPH_CONTACT_EMAIL') ?: ($file_values['contact_email'] ?? 'support@pacheck.ph')));
    $semaphore_api_key = trim((string)(getenv('PCPH_SEMAPHORE_API_KEY') ?: ($file_values['semaphore_api_key'] ?? '')));
    $semaphore_sender_name = trim((string)(getenv('PCPH_SEMAPHORE_SENDER_NAME') ?: ($file_values['semaphore_sender_name'] ?? 'PaCheckPH')));
    $android_sms_retriever_hash = trim((string)(getenv('PCPH_ANDROID_SMS_HASH') ?: ($file_values['android_sms_retriever_hash'] ?? '')));
    $play_integrity_env = trim((string)(getenv('PCPH_PLAY_INTEGRITY_ENABLED') ?: ''));
    $play_integrity_enabled = $play_integrity_env !== ''
        ? in_array(strtolower($play_integrity_env), ['1', 'true', 'yes'], true)
        : !empty($file_values['play_integrity_enabled']);
    $play_integrity_package_name = trim((string)(getenv('PCPH_PLAY_INTEGRITY_PACKAGE') ?: ($file_values['play_integrity_package_name'] ?? 'ph.pacheck.app')));
    $google_service_account_json_path = trim((string)(getenv('PCPH_GOOGLE_SERVICE_ACCOUNT_JSON') ?: ($file_values['google_service_account_json_path'] ?? '')));
    $fcm_project_id = trim((string)(getenv('PCPH_FCM_PROJECT_ID') ?: ($file_values['fcm_project_id'] ?? '')));

    $trust_cloudflare_env = trim((string)(getenv('PCPH_TRUST_CLOUDFLARE_HEADER') ?: ''));
    $trust_cloudflare_header = $trust_cloudflare_env !== ''
        ? in_array(strtolower($trust_cloudflare_env), ['1', 'true', 'yes'], true)
        : !empty($file_values['trust_cloudflare_header']);

    $fcm_dispatch_env = trim((string)(getenv('PCPH_FCM_DISPATCH_ENABLED') ?: ''));
    $fcm_dispatch_enabled = $fcm_dispatch_env !== ''
        ? in_array(strtolower($fcm_dispatch_env), ['1', 'true', 'yes'], true)
        : !empty($file_values['fcm_dispatch_enabled']);

    $cached_config = [
        'app_env' => $app_env_value !== '' ? $app_env_value : 'production',
        'admin_initial_password' => $admin_initial_password,
        'gemini_api_key' => $gemini_env_key !== '' ? $gemini_env_key : trim((string)($file_values['gemini_api_key'] ?? '')),
        'gemini_model' => $gemini_env_model !== '' ? $gemini_env_model : trim((string)($file_values['gemini_model'] ?? 'gemini-flash-lite-latest')),
        'gemini_fallback_model' => trim((string)($file_values['gemini_fallback_model'] ?? 'gemini-3.1-flash-lite-preview')),
        'mapbox_access_token' => $mapbox_legacy_token,
        'mapbox_public_token' => $mapbox_public_token !== '' ? $mapbox_public_token : $mapbox_legacy_token,
        'mapbox_server_token' => $mapbox_server_token !== '' ? $mapbox_server_token : $mapbox_legacy_token,
        'mapbox_permanent_geocoding' => $mapbox_permanent_geocoding,
        'trusted_proxy_ips' => $trusted_proxy_ips,
        'trust_cloudflare_header' => $trust_cloudflare_header,
        'contact_email' => $contact_email !== '' ? $contact_email : 'support@pacheck.ph',
        'semaphore_api_key' => $semaphore_api_key,
        'semaphore_sender_name' => $semaphore_sender_name !== '' ? $semaphore_sender_name : 'PaCheckPH',
        'android_sms_retriever_hash' => $android_sms_retriever_hash,
        'play_integrity_enabled' => $play_integrity_enabled,
        'play_integrity_package_name' => $play_integrity_package_name !== '' ? $play_integrity_package_name : 'ph.pacheck.app',
        'google_service_account_json_path' => $google_service_account_json_path,
        'fcm_project_id' => $fcm_project_id,
        'fcm_dispatch_enabled' => $fcm_dispatch_enabled,
    ];

    return $cached_config;
}

function ensure_ai_restricted_area_cache_table(PDO $database_connection): void
{
    static $table_verified = false;
    if ($table_verified) {
        return;
    }
    $database_connection->exec("
        CREATE TABLE IF NOT EXISTS ai_restricted_area_cache (
            coordinate_cell_key TEXT PRIMARY KEY,
            latitude REAL NOT NULL,
            longitude REAL NOT NULL,
            is_allowed INTEGER NOT NULL,
            zone_kind TEXT NOT NULL CHECK (zone_kind IN ('public', 'restricted', 'private')),
            zone_label TEXT NOT NULL,
            district_label TEXT NOT NULL,
            reason_text TEXT NOT NULL,
            south_lat REAL NULL,
            north_lat REAL NULL,
            west_lng REAL NULL,
            east_lng REAL NULL,
            verified_by TEXT NOT NULL,
            cached_at TEXT NOT NULL
        );
    ");
    $table_verified = true;
}

function build_coordinate_cell_key(float $latitude, float $longitude): string
{
    return sprintf('%.4f,%.4f', round($latitude, 4), round($longitude, 4));
}

function lookup_cached_restricted_area_verdict(PDO $database_connection, float $latitude, float $longitude): ?array
{
    ensure_ai_restricted_area_cache_table($database_connection);
    $expiry_cutoff = date('Y-m-d H:i:s', time() - (7 * 86400));
    $cell_key = build_coordinate_cell_key($latitude, $longitude);

    // Honor human admin appeal resolutions first (no 7-day cache expiry) so an approved public street is never shadowed by older automated boxes.
    $admin_override_query = $database_connection->prepare("
        SELECT is_allowed, zone_kind, zone_label, district_label, reason_text,
               south_lat, north_lat, west_lng, east_lng, verified_by
        FROM ai_restricted_area_cache
        WHERE coordinate_cell_key = :cell_key
          AND verified_by = 'admin_appeal_review'
        LIMIT 1
    ");
    $admin_override_query->execute([':cell_key' => $cell_key]);
    $admin_override_row = $admin_override_query->fetch();
    if ($admin_override_row) {
        if ((int)$admin_override_row['is_allowed'] === 1) {
            $zone_label = (string)$admin_override_row['zone_label'];
            $district_label = (string)$admin_override_row['district_label'];
            return [
                'allowed' => true,
                'location_name' => $zone_label,
                'district_label' => $district_label,
                'exterior_vantage_note' => "Film from the public exterior near {$zone_label} ({$district_label}). Stay off private property.",
                'verified_by' => 'admin_appeal_review_cached',
                'ai_reason' => (string)$admin_override_row['reason_text'],
            ];
        }
        $override_bounds = ($admin_override_row['south_lat'] !== null && $admin_override_row['east_lng'] !== null)
            ? [
                (float)$admin_override_row['south_lat'],
                (float)$admin_override_row['north_lat'],
                (float)$admin_override_row['west_lng'],
                (float)$admin_override_row['east_lng'],
            ]
            : build_visible_restricted_box_bounds($latitude, $longitude, null);
        $override_kind = ((string)$admin_override_row['zone_kind'] === 'private') ? 'private' : 'restricted';
        return [
            'allowed' => false,
            'error' => (string)$admin_override_row['reason_text'],
            'restricted_zone_kind' => $override_kind,
            'restricted_zone_label' => (string)$admin_override_row['zone_label'],
            'restricted_zone_bounds' => $override_bounds,
            'verified_by' => 'admin_appeal_review_cached',
        ];
    }

    // Next enforce bounding-box containment (with a small ~8m border-snap margin so hairline edge taps never slip through).
    // Compare directly against REAL columns so SQLite always uses numeric affinity.
    $border_margin_degrees = 0.00008;
    $box_containment_query = $database_connection->prepare("
        SELECT zone_kind, zone_label, reason_text, south_lat, north_lat, west_lng, east_lng, verified_by
        FROM ai_restricted_area_cache
        WHERE is_allowed = 0
          AND south_lat IS NOT NULL
          AND north_lat IS NOT NULL
          AND west_lng IS NOT NULL
          AND east_lng IS NOT NULL
          AND south_lat <= :lat_plus_margin
          AND north_lat >= :lat_minus_margin
          AND west_lng <= :lng_plus_margin
          AND east_lng >= :lng_minus_margin
          AND cached_at >= :expiry_cutoff
        ORDER BY CASE WHEN zone_kind = 'restricted' THEN 0 ELSE 1 END, cached_at DESC
        LIMIT 1
    ");
    $box_containment_query->execute([
        ':lat_plus_margin' => $latitude + $border_margin_degrees,
        ':lat_minus_margin' => $latitude - $border_margin_degrees,
        ':lng_plus_margin' => $longitude + $border_margin_degrees,
        ':lng_minus_margin' => $longitude - $border_margin_degrees,
        ':expiry_cutoff' => $expiry_cutoff,
    ]);
    $containing_blocked_box = $box_containment_query->fetch();
    if ($containing_blocked_box) {
        $zone_kind = ((string)$containing_blocked_box['zone_kind'] === 'private') ? 'private' : 'restricted';
        return [
            'allowed' => false,
            'error' => (string)$containing_blocked_box['reason_text'],
            'restricted_zone_kind' => $zone_kind,
            'restricted_zone_label' => (string)$containing_blocked_box['zone_label'],
            'restricted_zone_bounds' => [
                (float)$containing_blocked_box['south_lat'],
                (float)$containing_blocked_box['north_lat'],
                (float)$containing_blocked_box['west_lng'],
                (float)$containing_blocked_box['east_lng'],
            ],
            'verified_by' => (string)$containing_blocked_box['verified_by'] . '_cached',
        ];
    }

    $lookup_query = $database_connection->prepare("
        SELECT is_allowed, zone_kind, zone_label, district_label, reason_text,
               south_lat, north_lat, west_lng, east_lng, verified_by
        FROM ai_restricted_area_cache
        WHERE coordinate_cell_key = :cell_key AND cached_at >= :expiry_cutoff
    ");
    $lookup_query->execute([
        ':cell_key' => $cell_key,
        ':expiry_cutoff' => $expiry_cutoff,
    ]);
    $cached_row = $lookup_query->fetch();
    if (!$cached_row) {
        return null;
    }

    if ((int)$cached_row['is_allowed'] === 1) {
        $zone_label = (string)$cached_row['zone_label'];
        $district_label = (string)$cached_row['district_label'];
        return [
            'allowed' => true,
            'location_name' => $zone_label,
            'district_label' => $district_label,
            'exterior_vantage_note' => "Film from the public exterior near {$zone_label} ({$district_label}). Stay off private property.",
            'verified_by' => (string)$cached_row['verified_by'] . '_cached',
            'ai_reason' => (string)$cached_row['reason_text'],
        ];
    }

    $bounds = ($cached_row['south_lat'] !== null && $cached_row['east_lng'] !== null)
        ? [
            (float)$cached_row['south_lat'],
            (float)$cached_row['north_lat'],
            (float)$cached_row['west_lng'],
            (float)$cached_row['east_lng'],
        ]
        : build_visible_restricted_box_bounds($latitude, $longitude, null);

    $zone_kind = ((string)$cached_row['zone_kind'] === 'private') ? 'private' : 'restricted';
    return [
        'allowed' => false,
        'error' => (string)$cached_row['reason_text'],
        'restricted_zone_kind' => $zone_kind,
        'restricted_zone_label' => (string)$cached_row['zone_label'],
        'restricted_zone_bounds' => $bounds,
        'verified_by' => (string)$cached_row['verified_by'] . '_cached',
    ];
}

function save_cached_restricted_area_verdict(
    PDO $database_connection,
    float $latitude,
    float $longitude,
    bool $is_allowed,
    string $zone_kind,
    string $zone_label,
    string $district_label,
    string $reason_text,
    ?array $zone_bounds,
    string $verified_by
): void {
    ensure_ai_restricted_area_cache_table($database_connection);
    $normalized_kind = in_array($zone_kind, ['public', 'restricted', 'private'], true)
        ? $zone_kind
        : ($is_allowed ? 'public' : 'restricted');

    $save_query = $database_connection->prepare("
        INSERT OR REPLACE INTO ai_restricted_area_cache
            (coordinate_cell_key, latitude, longitude, is_allowed, zone_kind, zone_label, district_label,
             reason_text, south_lat, north_lat, west_lng, east_lng, verified_by, cached_at)
        VALUES
            (:cell_key, :latitude, :longitude, :is_allowed, :zone_kind, :zone_label, :district_label,
             :reason_text, :south_lat, :north_lat, :west_lng, :east_lng, :verified_by, :cached_at)
    ");
    $save_query->execute([
        ':cell_key' => build_coordinate_cell_key($latitude, $longitude),
        ':latitude' => round($latitude, 6),
        ':longitude' => round($longitude, 6),
        ':is_allowed' => $is_allowed ? 1 : 0,
        ':zone_kind' => $normalized_kind,
        ':zone_label' => mb_substr(trim($zone_label) ?: 'Philippines Location', 0, 118),
        ':district_label' => mb_substr(trim($district_label) ?: 'Philippines', 0, 58),
        ':reason_text' => mb_substr(trim($reason_text), 0, 240),
        ':south_lat' => is_array($zone_bounds) && count($zone_bounds) === 4 ? (float)$zone_bounds[0] : null,
        ':north_lat' => is_array($zone_bounds) && count($zone_bounds) === 4 ? (float)$zone_bounds[1] : null,
        ':west_lng' => is_array($zone_bounds) && count($zone_bounds) === 4 ? (float)$zone_bounds[2] : null,
        ':east_lng' => is_array($zone_bounds) && count($zone_bounds) === 4 ? (float)$zone_bounds[3] : null,
        ':verified_by' => mb_substr($verified_by, 0, 40),
        ':cached_at' => date('Y-m-d H:i:s'),
    ]);
}

function list_cached_ai_restricted_zone_boxes(PDO $database_connection): array
{
    ensure_ai_restricted_area_cache_table($database_connection);
    $expiry_cutoff = date('Y-m-d H:i:s', time() - (7 * 86400));

    $query = $database_connection->prepare("
        SELECT coordinate_cell_key, zone_kind, zone_label, reason_text,
               south_lat, north_lat, west_lng, east_lng
        FROM ai_restricted_area_cache
        WHERE is_allowed = 0
          AND south_lat IS NOT NULL
          AND east_lng IS NOT NULL
          AND cached_at >= :expiry_cutoff
        ORDER BY cached_at DESC
        LIMIT 60
    ");
    $query->execute([':expiry_cutoff' => $expiry_cutoff]);

    $zones = [];
    foreach ($query->fetchAll() as $row) {
        $zones[] = [
            'zone_id' => 'ai_zone_' . str_replace(['.', ',', '-'], '_', (string)$row['coordinate_cell_key']),
            'zone_kind' => ((string)$row['zone_kind'] === 'private') ? 'private' : 'restricted',
            'label' => (string)$row['zone_label'],
            'reason' => (string)$row['reason_text'],
            'bounds' => [
                (float)$row['south_lat'],
                (float)$row['north_lat'],
                (float)$row['west_lng'],
                (float)$row['east_lng'],
            ],
        ];
    }
    return $zones;
}

function build_bounds_from_radius_meters(float $latitude, float $longitude, int $radius_meters): array
{
    // Clamp AI-generated point boxes tightly (22m–45m radius) so they cover the site without swallowing adjacent green areas.
    $clamped_radius = max(22, min(45, $radius_meters));
    $lat_delta = $clamped_radius / 111320.0;
    $cos_lat = max(0.2, cos(deg2rad($latitude)));
    $lng_delta = $clamped_radius / (111320.0 * $cos_lat);

    return [
        round($latitude - $lat_delta, 6),
        round($latitude + $lat_delta, 6),
        round($longitude - $lng_delta, 6),
        round($longitude + $lng_delta, 6),
    ];
}

function fetch_mapbox_place_and_landuse_context(float $latitude, float $longitude, string $mapbox_access_token): ?array
{
    if ($mapbox_access_token === '') {
        return null;
    }

    $reverse_url = sprintf(
        'https://api.mapbox.com/search/geocode/v6/reverse?longitude=%.6f&latitude=%.6f&language=en&access_token=%s',
        $longitude,
        $latitude,
        urlencode($mapbox_access_token)
    );
    $tilequery_url = sprintf(
        'https://api.mapbox.com/v4/mapbox.mapbox-streets-v8/tilequery/%.6f,%.6f.json?radius=60&limit=12&layers=landuse,poi_label,building,road&access_token=%s',
        $longitude,
        $latitude,
        urlencode($mapbox_access_token)
    );

    $reverse_handle = curl_init($reverse_url);
    $tilequery_handle = curl_init($tilequery_url);
    configure_verified_https_curl($reverse_handle, 4);
    configure_verified_https_curl($tilequery_handle, 4);

    $multi_handle = curl_multi_init();
    curl_multi_add_handle($multi_handle, $reverse_handle);
    curl_multi_add_handle($multi_handle, $tilequery_handle);

    $running = 0;
    do {
        $multi_status = curl_multi_exec($multi_handle, $running);
        if ($running > 0) {
            curl_multi_select($multi_handle, 0.5);
        }
    } while ($running > 0 && $multi_status === CURLM_OK);

    $reverse_raw = curl_multi_getcontent($reverse_handle);
    $reverse_status = (int)curl_getinfo($reverse_handle, CURLINFO_HTTP_CODE);
    $tilequery_raw = curl_multi_getcontent($tilequery_handle);
    $tilequery_status = (int)curl_getinfo($tilequery_handle, CURLINFO_HTTP_CODE);

    curl_multi_remove_handle($multi_handle, $reverse_handle);
    curl_multi_remove_handle($multi_handle, $tilequery_handle);
    curl_close($reverse_handle);
    curl_close($tilequery_handle);
    curl_multi_close($multi_handle);

    if ($reverse_status !== 200 && $tilequery_status !== 200) {
        return null;
    }

    $reverse_json = $reverse_status === 200 ? json_decode((string)$reverse_raw, true) : null;
    $tilequery_json = $tilequery_status === 200 ? json_decode((string)$tilequery_raw, true) : null;

    $primary_feature = is_array($reverse_json['features'][0] ?? null) ? $reverse_json['features'][0] : [];
    $primary_props = is_array($primary_feature['properties'] ?? null) ? $primary_feature['properties'] : [];
    $context_map = is_array($primary_props['context'] ?? null) ? $primary_props['context'] : [];

    $country_code = strtolower((string)($context_map['country']['country_code'] ?? ''));
    $feature_type = strtolower((string)($primary_props['feature_type'] ?? ''));
    $road_or_place_name = trim((string)(
        $primary_props['name']
        ?? ($context_map['street']['name'] ?? '')
        ?? ($context_map['neighborhood']['name'] ?? '')
    ));
    $barangay_name = trim((string)(
        $context_map['neighborhood']['name']
        ?? ($context_map['locality']['name'] ?? '')
    ));
    $city_or_town_name = trim((string)(
        $context_map['place']['name']
        ?? ($context_map['district']['name'] ?? '')
        ?? ($context_map['region']['name'] ?? 'Philippines')
    ));
    $full_address = trim((string)($primary_props['full_address'] ?? $primary_props['place_formatted'] ?? ''));

    $mapbox_bbox = null;
    if (is_array($primary_props['bbox'] ?? null) && count($primary_props['bbox']) === 4) {
        // Mapbox bbox order is [minLon, minLat, maxLon, maxLat]; convert to [south, north, west, east].
        $min_lng = (float)$primary_props['bbox'][0];
        $min_lat = (float)$primary_props['bbox'][1];
        $max_lng = (float)$primary_props['bbox'][2];
        $max_lat = (float)$primary_props['bbox'][3];
        if (($max_lat - $min_lat) <= 0.0012 && ($max_lng - $min_lng) <= 0.0012) {
            $mapbox_bbox = [$min_lat, $max_lat, $min_lng, $max_lng];
        }
    }

    $landuse_hits = [];
    $nearby_pois = [];
    $road_hits = [];
    $building_hits = [];

    foreach (($tilequery_json['features'] ?? []) as $tile_feature) {
        if (!is_array($tile_feature['properties'] ?? null)) {
            continue;
        }
        $props = $tile_feature['properties'];
        $tq_meta = is_array($props['tilequery'] ?? null) ? $props['tilequery'] : [];
        $layer_name = (string)($tq_meta['layer'] ?? '');
        $distance_meters = (int)round((float)($tq_meta['distance'] ?? 999));

        if ($layer_name === 'landuse') {
            $land_class = strtolower((string)($props['class'] ?? $props['type'] ?? ''));
            $land_type = strtolower((string)($props['type'] ?? ''));
            if ($land_class !== '' || $land_type !== '') {
                $landuse_hits[] = [
                    'class' => $land_class,
                    'type' => $land_type,
                    'distance_meters' => $distance_meters,
                ];
            }
        } elseif ($layer_name === 'poi_label') {
            $poi_name = trim((string)($props['name_en'] ?? $props['name'] ?? ''));
            $poi_category = strtolower((string)($props['category_en'] ?? $props['class'] ?? $props['type'] ?? $props['maki'] ?? ''));
            if ($poi_name !== '' || $poi_category !== '') {
                $nearby_pois[] = [
                    'name' => $poi_name,
                    'category' => $poi_category,
                    'distance_meters' => $distance_meters,
                ];
            }
        } elseif ($layer_name === 'road') {
            $road_hits[] = [
                'class' => strtolower((string)($props['class'] ?? '')),
                'type' => strtolower((string)($props['type'] ?? '')),
                'access' => strtolower((string)($props['access'] ?? '')),
                'distance_meters' => $distance_meters,
            ];
        } elseif ($layer_name === 'building') {
            $building_type = strtolower((string)($props['type'] ?? 'building'));
            $building_hits[] = [
                'type' => $building_type,
                'distance_meters' => $distance_meters,
            ];
        }
    }

    $tilequery_place_label = '';
    foreach ($nearby_pois as $poi_entry) {
        if ((int)($poi_entry['distance_meters'] ?? 999) <= 45 && trim((string)($poi_entry['name'] ?? '')) !== '') {
            $tilequery_place_label = trim((string)$poi_entry['name']);
            break;
        }
    }

    return [
        'source' => 'mapbox',
        'country_code' => $country_code,
        'feature_type' => $feature_type,
        'road_or_place_name' => $road_or_place_name,
        'tilequery_place_label' => $tilequery_place_label,
        'barangay_name' => $barangay_name,
        'city_or_town_name' => $city_or_town_name !== '' ? $city_or_town_name : 'Philippines',
        'full_address' => $full_address,
        'mapbox_bbox' => $mapbox_bbox,
        'landuse_hits' => $landuse_hits,
        'nearby_pois' => $nearby_pois,
        'road_hits' => $road_hits,
        'building_hits' => $building_hits,
    ];
}

function classify_philippines_spot_with_gemini_api(
    float $latitude,
    float $longitude,
    array $location_context,
    array $api_config
): ?array {
    $gemini_api_key = trim((string)($api_config['gemini_api_key'] ?? ''), " \t\n\r\0\x0B\"'");
    if ($gemini_api_key === '') {
        $GLOBALS['pcph_last_gemini_failure_reason'] = 'missing_gemini_api_key';
        if (isset($GLOBALS['database_connection']) && $GLOBALS['database_connection'] instanceof PDO && function_exists('record_system_error_or_event_log')) {
            record_system_error_or_event_log(
                $GLOBALS['database_connection'],
                'error',
                'location_safety_verifier',
                'Gemini API key is missing on this server (set PCPH_GEMINI_API_KEY or GEMINI_API_KEY).'
            );
        }
        return null;
    }

    $context_summary_json = json_encode([
        'latitude' => round($latitude, 6),
        'longitude' => round($longitude, 6),
        'full_address' => $location_context['full_address'] ?? '',
        'road_or_place' => $location_context['road_or_place_name'] ?? '',
        'barangay' => $location_context['barangay_name'] ?? '',
        'city_or_town' => $location_context['city_or_town_name'] ?? 'Philippines',
        'feature_type' => $location_context['feature_type'] ?? '',
        'inside_residential_landuse' => !empty($location_context['inside_residential_landuse']),
        'is_on_building_footprint' => !empty($location_context['is_on_building_footprint']),
        'has_public_major_road_at_pin' => !empty($location_context['has_public_major_road_at_pin']),
        'openfreemap_landuse' => array_slice($location_context['containing_landuse_classes'] ?? [], 0, 5),
        'openfreemap_places' => array_slice($location_context['nearby_places'] ?? [], 0, 5),
        'openfreemap_road_names' => array_slice($location_context['nearby_road_names'] ?? [], 0, 4),
        'mapbox_landuse' => array_slice($location_context['landuse_hits'] ?? [], 0, 5),
        'nearby_pois' => array_slice($location_context['nearby_pois'] ?? [], 0, 8),
        'nearby_roads' => array_slice($location_context['road_hits'] ?? [], 0, 6),
        'mapbox_buildings' => array_slice($location_context['building_hits'] ?? [], 0, 3),
    ], JSON_UNESCAPED_UNICODE);

    $classification_prompt =
        "You are the Philippine street-safety and privacy geofence classifier for PaCheck PH (PCPH, a crowdsourced 3-second silent outdoor public road check app).\n"
        . "Given the exact Philippine GPS coordinate and map metadata below, decide whether a Scout may film a 3-second outdoor clip here.\n\n"
        . "CLASSIFICATION RULES:\n"
        . "1. RESTRICTED (allowed=false, zone_kind='restricted'):\n"
        . "   - Military/AFP/Navy/Air Force/Coast Guard camps, bases, and reservations (e.g. Villamor Air Base, Camp Aguinaldo, Camp Crame, Fort Bonifacio military zone, Sangley Point, Camp Lapu-Lapu, Fort Magsaysay)\n"
        . "   - Police stations, PNP camps/headquarters, jails, prisons, correctional facilities\n"
        . "   - Embassies, consulates, Malacañang, secure government/judicial security compounds\n"
        . "   - Hospitals, clinics, medical centers, emergency rooms\n"
        . "   - Schools, daycares, elementary/high schools, colleges, universities (inside campus grounds)\n"
        . "   - Airport airside/runways, military ports, power plants, bank vaults\n"
        . "   - CRITICAL: If nearby_places/nearby_pois or coordinates indicate the pin is INSIDE a camp or sensitive compound (such as Camp Crame / Bagong Lipunan ng Crame), block it as restricted even if reverse geocoding mentions a nearby highway like EDSA and has_public_major_road_at_pin is false.\n"
        . "2. PRIVATE (allowed=false, zone_kind='private'):\n"
        . "   - Gated residential subdivisions and exclusive villages (e.g. Forbes Park, Ayala Alabang, Dasmariñas Village, Urdaneta, Bel-Air residential village, BF Homes interior, Greenhills residential villages, Greenmeadows, White Plains, Corinthian Gardens, Maria Luisa, Valle Verde, exclusive townhouse compounds)\n"
        . "   - Private-access roads (access=private, access=restricted, access=no) and private driveways/courts\n"
        . "   - Individual private residential houses, residential lots, dormitories, apartment/condo private interiors (especially when is_on_building_footprint=true inside a residential area)\n"
        . "3. PUBLIC (allowed=true, zone_kind='public'):\n"
        . "   - Public national highways, avenues, major streets, bridges, footbridges, overpasses (e.g. EDSA, C-5, Taft Ave, Shaw Blvd, Osmeña Blvd, Roxas Blvd)\n"
        . "   - Normal open public barangay and city streets that are open to general public traffic (NOT inside a gated subdivision/exclusive village and NOT directly on a private house lot)\n"
        . "   - Public transit stations/terminals (LRT, MRT, PNR, bus/jeepney terminals, public piers), public plazas, public parks, public markets, commercial mall exterior sidewalks\n"
        . "   - Important: If the pin is directly on a major public highway/avenue (has_public_major_road_at_pin=true) passing OUTSIDE a restricted site or gated village, allow it as public.\n"
        . "   - Do NOT block a normal public commercial or barangay street solely because a clinic, school, or police station appears in nearby_pois 60+ meters away on a different block.\n"
        . "   - When uncertain whether a residential area is a gated subdivision or a private compound, err on the side of privacy and mark it private (allowed=false).\n\n"
        . "Return ONLY valid JSON matching this schema:\n"
        . '{"allowed":boolean,"zone_kind":"public"|"restricted"|"private","zone_label":"short place name","reason":"concise reason under 115 chars","suggested_radius_meters":90}'
        . "\n\nLOCATION DATA:\n" . $context_summary_json;

    $request_body = json_encode([
        'contents' => [[
            'role' => 'user',
            'parts' => [['text' => $classification_prompt]],
        ]],
        'generationConfig' => [
            'responseMimeType' => 'application/json',
            'temperature' => 0,
        ],
    ], JSON_UNESCAPED_UNICODE);

    $models_to_try = array_values(array_unique(array_filter([
        (string)($api_config['gemini_model'] ?? 'gemini-flash-lite-latest'),
        (string)($api_config['gemini_fallback_model'] ?? 'gemini-3.1-flash-lite-preview'),
        'gemini-3-flash-preview',
    ])));

    $failure_notes = [];
    foreach ($models_to_try as $model_name) {
        $endpoint_url = sprintf(
            'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent?key=%s',
            rawurlencode($model_name),
            urlencode($gemini_api_key)
        );
        $curl_handle = curl_init($endpoint_url);
        configure_verified_https_curl($curl_handle, 10);
        curl_setopt($curl_handle, CURLOPT_POST, true);
        curl_setopt($curl_handle, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($curl_handle, CURLOPT_POSTFIELDS, $request_body);

        $raw_response = curl_exec($curl_handle);
        $curl_error = curl_error($curl_handle);
        $http_status = (int)curl_getinfo($curl_handle, CURLINFO_HTTP_CODE);
        curl_close($curl_handle);

        if ($raw_response === false || $http_status !== 200) {
            $failure_notes[] = $http_status > 0
                ? "{$model_name}:HTTP_{$http_status}"
                : "{$model_name}:net_" . ($curl_error !== '' ? substr($curl_error, 0, 60) : 'timeout');
            continue;
        }

        $decoded_envelope = json_decode((string)$raw_response, true);
        $response_parts = $decoded_envelope['candidates'][0]['content']['parts'] ?? [];
        $candidate_text = '';
        if (is_array($response_parts)) {
            foreach ($response_parts as $part_item) {
                if (!is_array($part_item) || !empty($part_item['thought'])) {
                    continue;
                }
                $part_text = trim((string)($part_item['text'] ?? ''));
                if ($part_text !== '') {
                    $candidate_text = $part_text;
                }
            }
        }
        if ($candidate_text === '') {
            $failure_notes[] = "{$model_name}:empty_parts";
            continue;
        }

        $cleaned_json_text = trim(preg_replace('/^```json\s*|\s*```$/i', '', trim($candidate_text)) ?? $candidate_text);
        $verdict = json_decode($cleaned_json_text, true);
        if (!is_array($verdict) && preg_match('/\{.*\}/s', $cleaned_json_text, $json_match)) {
            $verdict = json_decode($json_match[0], true);
        }
        if (!is_array($verdict) || !isset($verdict['allowed']) || !is_bool($verdict['allowed'])) {
            $failure_notes[] = "{$model_name}:invalid_json";
            continue;
        }

        $zone_kind = strtolower(trim((string)($verdict['zone_kind'] ?? '')));
        if (!in_array($zone_kind, ['public', 'restricted', 'private'], true)) {
            $zone_kind = $verdict['allowed'] ? 'public' : 'restricted';
        }
        $is_allowed = $verdict['allowed'] && $zone_kind === 'public';

        return [
            'allowed' => $is_allowed,
            'zone_kind' => $is_allowed ? 'public' : ($zone_kind === 'private' ? 'private' : 'restricted'),
            'zone_label' => mb_substr(trim((string)($verdict['zone_label'] ?? '')), 0, 118),
            'reason' => mb_substr(trim((string)($verdict['reason'] ?? '')), 0, 220),
            'suggested_radius_meters' => max(55, min(350, (int)($verdict['suggested_radius_meters'] ?? 95))),
            'model_used' => $model_name,
        ];
    }

    $combined_failure_summary = implode(', ', $failure_notes);
    $GLOBALS['pcph_last_gemini_failure_reason'] = $combined_failure_summary !== '' ? $combined_failure_summary : 'gemini_all_models_failed';
    if (isset($GLOBALS['database_connection']) && $GLOBALS['database_connection'] instanceof PDO && function_exists('record_system_error_or_event_log')) {
        record_system_error_or_event_log(
            $GLOBALS['database_connection'],
            'error',
            'location_safety_verifier',
            'Gemini safety verifier failed across all fallback models.',
            $combined_failure_summary
        );
    }

    return null;
}
