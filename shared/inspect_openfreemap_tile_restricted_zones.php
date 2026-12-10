<?php
declare(strict_types=1);

function fetch_openfreemap_tile_url_template(string $cache_directory): ?string
{
    $template_cache_file = $cache_directory . '/tilejson_template.json';
    if (is_file($template_cache_file)) {
        $cached_meta = json_decode((string)@file_get_contents($template_cache_file), true);
        if (
            is_array($cached_meta)
            && !empty($cached_meta['tile_url_template'])
            && ((int)($cached_meta['fetched_at_epoch'] ?? 0) >= (time() - 86400))
        ) {
            return (string)$cached_meta['tile_url_template'];
        }
    }

    $curl_handle = curl_init('https://tiles.openfreemap.org/planet');
    configure_verified_https_curl($curl_handle, 5);
    curl_setopt($curl_handle, CURLOPT_HTTPHEADER, ['User-Agent: PaCheckPH-PCPH/3.0']);
    $raw_response = curl_exec($curl_handle);
    $http_status = (int)curl_getinfo($curl_handle, CURLINFO_HTTP_CODE);
    curl_close($curl_handle);

    if ($raw_response === false || $http_status !== 200) {
        if (is_file($template_cache_file)) {
            $stale_meta = json_decode((string)@file_get_contents($template_cache_file), true);
            if (is_array($stale_meta) && !empty($stale_meta['tile_url_template'])) {
                return (string)$stale_meta['tile_url_template'];
            }
        }
        return null;
    }

    $decoded_tilejson = json_decode((string)$raw_response, true);
    $tile_url_template = (string)($decoded_tilejson['tiles'][0] ?? '');
    if ($tile_url_template === '') {
        return null;
    }

    @file_put_contents(
        $template_cache_file,
        json_encode([
            'tile_url_template' => $tile_url_template,
            'fetched_at_epoch' => time(),
        ]),
        LOCK_EX
    );

    return $tile_url_template;
}

function download_and_cache_openfreemap_zoom14_tile(int $tile_x, int $tile_y): ?string
{
    $cache_directory = dirname(__DIR__) . '/private_storage/openfreemap_tile_cache';
    if (!is_dir($cache_directory)) {
        @mkdir($cache_directory, 0750, true);
    }

    $tile_cache_file = sprintf('%s/z14_%d_%d.pbf', $cache_directory, $tile_x, $tile_y);
    if (is_file($tile_cache_file) && ((int)@filemtime($tile_cache_file) >= (time() - (7 * 86400)))) {
        $cached_bytes = @file_get_contents($tile_cache_file);
        if (is_string($cached_bytes) && $cached_bytes !== '') {
            return $cached_bytes;
        }
    }

    $tile_url_template = fetch_openfreemap_tile_url_template($cache_directory);
    if ($tile_url_template === null) {
        return null;
    }

    $tile_url = str_replace(
        ['{z}', '{x}', '{y}'],
        ['14', (string)$tile_x, (string)$tile_y],
        $tile_url_template
    );

    $curl_handle = curl_init($tile_url);
    configure_verified_https_curl($curl_handle, 6);
    curl_setopt($curl_handle, CURLOPT_HTTPHEADER, ['User-Agent: PaCheckPH-PCPH/3.0']);
    $raw_tile_bytes = curl_exec($curl_handle);
    $http_status = (int)curl_getinfo($curl_handle, CURLINFO_HTTP_CODE);
    curl_close($curl_handle);

    if ($raw_tile_bytes === false || $http_status !== 200 || $raw_tile_bytes === '') {
        if (is_file($tile_cache_file)) {
            $stale_bytes = @file_get_contents($tile_cache_file);
            if (is_string($stale_bytes) && $stale_bytes !== '') {
                return $stale_bytes;
            }
        }
        return null;
    }

    $decompressed_bytes = $raw_tile_bytes;
    if (substr($raw_tile_bytes, 0, 2) === "\x1f\x8b") {
        $decoded_gzip = @gzdecode($raw_tile_bytes);
        if ($decoded_gzip === false) {
            return null;
        }
        $decompressed_bytes = $decoded_gzip;
    }

    @file_put_contents($tile_cache_file, $decompressed_bytes, LOCK_EX);

    // Keep local tile cache bounded to 150 tiles so disk usage stays small.
    $cached_tile_files = @glob($cache_directory . '/z14_*.pbf') ?: [];
    if (count($cached_tile_files) > 150) {
        usort($cached_tile_files, static function (string $first_file, string $second_file): int {
            return ((int)@filemtime($first_file)) <=> ((int)@filemtime($second_file));
        });
        $excess_count = count($cached_tile_files) - 120;
        for ($prune_index = 0; $prune_index < $excess_count; $prune_index++) {
            @unlink($cached_tile_files[$prune_index]);
        }
    }

    return $decompressed_bytes;
}

function read_protobuf_varint(string $buffer, int &$cursor, int $limit): int
{
    $decoded_value = 0;
    $bit_shift = 0;
    while ($cursor < $limit) {
        $current_byte = ord($buffer[$cursor]);
        $cursor++;
        $decoded_value |= ($current_byte & 0x7F) << $bit_shift;
        if (($current_byte & 0x80) === 0) {
            return $decoded_value;
        }
        $bit_shift += 7;
        if ($bit_shift > 63) {
            break;
        }
    }
    return $decoded_value;
}

function skip_protobuf_wire_field(string $buffer, int &$cursor, int $limit, int $wire_type): void
{
    if ($wire_type === 0) {
        read_protobuf_varint($buffer, $cursor, $limit);
    } elseif ($wire_type === 1) {
        $cursor = min($limit, $cursor + 8);
    } elseif ($wire_type === 2) {
        $field_length = read_protobuf_varint($buffer, $cursor, $limit);
        $cursor = min($limit, $cursor + max(0, $field_length));
    } elseif ($wire_type === 5) {
        $cursor = min($limit, $cursor + 4);
    } else {
        $cursor = $limit;
    }
}

function decode_protobuf_zigzag_int(int $encoded_unsigned): int
{
    return ($encoded_unsigned >> 1) ^ -($encoded_unsigned & 1);
}

function decode_mvt_value_message(string $buffer, int $start_offset, int $end_offset): mixed
{
    $cursor = $start_offset;
    $resolved_value = null;
    while ($cursor < $end_offset) {
        $tag_varint = read_protobuf_varint($buffer, $cursor, $end_offset);
        $field_number = $tag_varint >> 3;
        $wire_type = $tag_varint & 0x07;

        if ($field_number === 1 && $wire_type === 2) {
            $string_length = read_protobuf_varint($buffer, $cursor, $end_offset);
            $resolved_value = substr($buffer, $cursor, $string_length);
            $cursor += $string_length;
        } elseif ($field_number === 2 && $wire_type === 5) {
            $unpacked = unpack('g', substr($buffer, $cursor, 4));
            $resolved_value = $unpacked ? (float)$unpacked[1] : 0.0;
            $cursor += 4;
        } elseif ($field_number === 3 && $wire_type === 1) {
            $unpacked = unpack('e', substr($buffer, $cursor, 8));
            $resolved_value = $unpacked ? (float)$unpacked[1] : 0.0;
            $cursor += 8;
        } elseif (($field_number === 4 || $field_number === 5) && $wire_type === 0) {
            $resolved_value = read_protobuf_varint($buffer, $cursor, $end_offset);
        } elseif ($field_number === 6 && $wire_type === 0) {
            $resolved_value = decode_protobuf_zigzag_int(read_protobuf_varint($buffer, $cursor, $end_offset));
        } elseif ($field_number === 7 && $wire_type === 0) {
            $resolved_value = read_protobuf_varint($buffer, $cursor, $end_offset) !== 0;
        } else {
            skip_protobuf_wire_field($buffer, $cursor, $end_offset, $wire_type);
        }
    }
    return $resolved_value;
}

function decode_mvt_geometry_paths(array $geometry_commands): array
{
    $decoded_paths = [];
    $current_path = [];
    $pen_x = 0;
    $pen_y = 0;
    $command_total = count($geometry_commands);
    $command_index = 0;

    while ($command_index < $command_total) {
        $command_header = $geometry_commands[$command_index];
        $command_index++;
        $command_id = $command_header & 0x07;
        $command_repeat_count = $command_header >> 3;

        if ($command_id === 1) {
            for ($step_index = 0; $step_index < $command_repeat_count; $step_index++) {
                if ($command_index + 1 >= $command_total) {
                    break;
                }
                if (!empty($current_path)) {
                    $decoded_paths[] = $current_path;
                    $current_path = [];
                }
                $pen_x += decode_protobuf_zigzag_int($geometry_commands[$command_index]);
                $pen_y += decode_protobuf_zigzag_int($geometry_commands[$command_index + 1]);
                $command_index += 2;
                $current_path[] = [$pen_x, $pen_y];
            }
        } elseif ($command_id === 2) {
            for ($step_index = 0; $step_index < $command_repeat_count; $step_index++) {
                if ($command_index + 1 >= $command_total) {
                    break;
                }
                $pen_x += decode_protobuf_zigzag_int($geometry_commands[$command_index]);
                $pen_y += decode_protobuf_zigzag_int($geometry_commands[$command_index + 1]);
                $command_index += 2;
                $current_path[] = [$pen_x, $pen_y];
            }
        } elseif ($command_id === 7) {
            if (!empty($current_path)) {
                $current_path[] = $current_path[0];
                $decoded_paths[] = $current_path;
                $current_path = [];
            }
        } else {
            break;
        }
    }

    if (!empty($current_path)) {
        $decoded_paths[] = $current_path;
    }

    return $decoded_paths;
}

function is_point_inside_mvt_polygon_rings(float $target_x, float $target_y, array $polygon_rings): bool
{
    $is_inside = false;
    foreach ($polygon_rings as $ring_vertices) {
        $vertex_count = count($ring_vertices);
        if ($vertex_count < 3) {
            continue;
        }
        $previous_index = $vertex_count - 1;
        for ($current_index = 0; $current_index < $vertex_count; $current_index++) {
            $vertex_x = (float)$ring_vertices[$current_index][0];
            $vertex_y = (float)$ring_vertices[$current_index][1];
            $prev_x = (float)$ring_vertices[$previous_index][0];
            $prev_y = (float)$ring_vertices[$previous_index][1];

            $crosses_horizontal_ray = (($vertex_y > $target_y) !== ($prev_y > $target_y));
            if ($crosses_horizontal_ray) {
                $intersection_x = (($prev_x - $vertex_x) * ($target_y - $vertex_y)) / ($prev_y - $vertex_y) + $vertex_x;
                if ($target_x < $intersection_x) {
                    $is_inside = !$is_inside;
                }
            }
            $previous_index = $current_index;
        }
    }
    return $is_inside;
}

function calculate_shortest_distance_to_polyline_units(float $target_x, float $target_y, array $line_paths): float
{
    $shortest_distance_squared = INF;
    foreach ($line_paths as $vertex_list) {
        $vertex_count = count($vertex_list);
        for ($segment_index = 0; $segment_index < $vertex_count - 1; $segment_index++) {
            $start_x = (float)$vertex_list[$segment_index][0];
            $start_y = (float)$vertex_list[$segment_index][1];
            $end_x = (float)$vertex_list[$segment_index + 1][0];
            $end_y = (float)$vertex_list[$segment_index + 1][1];

            $segment_dx = $end_x - $start_x;
            $segment_dy = $end_y - $start_y;
            $segment_length_squared = ($segment_dx * $segment_dx) + ($segment_dy * $segment_dy);

            if ($segment_length_squared <= 0.000001) {
                $distance_dx = $target_x - $start_x;
                $distance_dy = $target_y - $start_y;
            } else {
                $projection_ratio = (($target_x - $start_x) * $segment_dx + ($target_y - $start_y) * $segment_dy) / $segment_length_squared;
                $clamped_ratio = max(0.0, min(1.0, $projection_ratio));
                $closest_x = $start_x + ($clamped_ratio * $segment_dx);
                $closest_y = $start_y + ($clamped_ratio * $segment_dy);
                $distance_dx = $target_x - $closest_x;
                $distance_dy = $target_y - $closest_y;
            }

            $distance_squared = ($distance_dx * $distance_dx) + ($distance_dy * $distance_dy);
            if ($distance_squared < $shortest_distance_squared) {
                $shortest_distance_squared = $distance_squared;
            }
        }
    }
    return is_finite($shortest_distance_squared) ? sqrt($shortest_distance_squared) : INF;
}

function convert_tile_extent_point_to_lat_lng(
    int $tile_x,
    int $tile_y,
    float $extent_x,
    float $extent_y,
    int $layer_extent
): array {
    $tile_count = 16384.0;
    $global_tile_x = $tile_x + ($extent_x / $layer_extent);
    $global_tile_y = $tile_y + ($extent_y / $layer_extent);

    $longitude = ($global_tile_x / $tile_count) * 360.0 - 180.0;
    $mercator_angle = M_PI * (1.0 - (2.0 * $global_tile_y / $tile_count));
    $latitude = rad2deg(atan(sinh($mercator_angle)));

    return [$latitude, $longitude];
}

function convert_mvt_polygon_to_lat_lng_bounds(
    int $tile_x,
    int $tile_y,
    array $polygon_rings,
    int $layer_extent
): ?array {
    $min_extent_x = INF;
    $max_extent_x = -INF;
    $min_extent_y = INF;
    $max_extent_y = -INF;

    foreach ($polygon_rings as $ring_vertices) {
        foreach ($ring_vertices as $vertex) {
            $vertex_x = (float)$vertex[0];
            $vertex_y = (float)$vertex[1];
            if ($vertex_x < $min_extent_x) {
                $min_extent_x = $vertex_x;
            }
            if ($vertex_x > $max_extent_x) {
                $max_extent_x = $vertex_x;
            }
            if ($vertex_y < $min_extent_y) {
                $min_extent_y = $vertex_y;
            }
            if ($vertex_y > $max_extent_y) {
                $max_extent_y = $vertex_y;
            }
        }
    }

    if (!is_finite($min_extent_x) || !is_finite($max_extent_x)) {
        return null;
    }

    [$north_lat, $west_lng] = convert_tile_extent_point_to_lat_lng($tile_x, $tile_y, $min_extent_x, $min_extent_y, $layer_extent);
    [$south_lat, $east_lng] = convert_tile_extent_point_to_lat_lng($tile_x, $tile_y, $max_extent_x, $max_extent_y, $layer_extent);

    return [
        round(min($south_lat, $north_lat), 6),
        round(max($south_lat, $north_lat), 6),
        round(min($west_lng, $east_lng), 6),
        round(max($west_lng, $east_lng), 6),
    ];
}

function inspect_openfreemap_tile_for_philippines_pin(float $latitude, float $longitude): ?array
{
    $tile_count = 16384.0;
    $exact_tile_x = (($longitude + 180.0) / 360.0) * $tile_count;
    $lat_radians = deg2rad($latitude);
    $exact_tile_y = ((1.0 - log(tan($lat_radians) + 1.0 / cos($lat_radians)) / M_PI) / 2.0) * $tile_count;

    $tile_x = (int)floor($exact_tile_x);
    $tile_y = (int)floor($exact_tile_y);
    $tile_bytes = download_and_cache_openfreemap_zoom14_tile($tile_x, $tile_y);
    if ($tile_bytes === null) {
        return null;
    }

    $tile_width_meters = (40075016.686 * cos($lat_radians)) / $tile_count;
    $layers_of_interest = [
        'landuse' => true,
        'aeroway' => true,
        'transportation' => true,
        'transportation_name' => true,
        'building' => true,
        'poi' => true,
        'place' => true,
    ];

    $hard_restricted_landuse_classes = [
        'military', 'hospital', 'school', 'university', 'college', 'kindergarten', 'prison',
    ];
    $hard_restricted_aeroway_classes = [
        'aerodrome', 'runway', 'apron', 'taxiway', 'helipad',
    ];
    $residential_landuse_classes = [
        'residential', 'suburb', 'quarter', 'neighbourhood',
    ];

    $containing_landuse_classes = [];
    $hard_restricted_hit = null;
    $inside_residential_landuse = false;
    $is_on_building_footprint = false;
    $nearby_roads = [];
    $nearby_road_names = [];
    $nearby_pois = [];
    $nearby_places = [];

    $tile_length = strlen($tile_bytes);
    $tile_cursor = 0;

    while ($tile_cursor < $tile_length) {
        $tile_tag = read_protobuf_varint($tile_bytes, $tile_cursor, $tile_length);
        $tile_field_number = $tile_tag >> 3;
        $tile_wire_type = $tile_tag & 0x07;

        if ($tile_field_number !== 3 || $tile_wire_type !== 2) {
            skip_protobuf_wire_field($tile_bytes, $tile_cursor, $tile_length, $tile_wire_type);
            continue;
        }

        $layer_length = read_protobuf_varint($tile_bytes, $tile_cursor, $tile_length);
        $layer_start = $tile_cursor;
        $layer_end = min($tile_length, $layer_start + $layer_length);
        $tile_cursor = $layer_end;

        $layer_name = '';
        $layer_extent = 4096;
        $layer_keys = [];
        $layer_values = [];
        $feature_byte_ranges = [];

        $layer_cursor = $layer_start;
        while ($layer_cursor < $layer_end) {
            $layer_tag = read_protobuf_varint($tile_bytes, $layer_cursor, $layer_end);
            $layer_field = $layer_tag >> 3;
            $layer_wire = $layer_tag & 0x07;

            if ($layer_field === 1 && $layer_wire === 2) {
                $name_length = read_protobuf_varint($tile_bytes, $layer_cursor, $layer_end);
                $layer_name = substr($tile_bytes, $layer_cursor, $name_length);
                $layer_cursor += $name_length;
                if (!isset($layers_of_interest[$layer_name])) {
                    break;
                }
            } elseif ($layer_field === 2 && $layer_wire === 2) {
                $feature_length = read_protobuf_varint($tile_bytes, $layer_cursor, $layer_end);
                $feature_byte_ranges[] = [$layer_cursor, min($layer_end, $layer_cursor + $feature_length)];
                $layer_cursor += $feature_length;
            } elseif ($layer_field === 3 && $layer_wire === 2) {
                $key_length = read_protobuf_varint($tile_bytes, $layer_cursor, $layer_end);
                $layer_keys[] = substr($tile_bytes, $layer_cursor, $key_length);
                $layer_cursor += $key_length;
            } elseif ($layer_field === 4 && $layer_wire === 2) {
                $value_length = read_protobuf_varint($tile_bytes, $layer_cursor, $layer_end);
                $layer_values[] = decode_mvt_value_message($tile_bytes, $layer_cursor, min($layer_end, $layer_cursor + $value_length));
                $layer_cursor += $value_length;
            } elseif ($layer_field === 5 && $layer_wire === 0) {
                $parsed_extent = read_protobuf_varint($tile_bytes, $layer_cursor, $layer_end);
                if ($parsed_extent > 0) {
                    $layer_extent = $parsed_extent;
                }
            } else {
                skip_protobuf_wire_field($tile_bytes, $layer_cursor, $layer_end, $layer_wire);
            }
        }

        if (!isset($layers_of_interest[$layer_name])) {
            continue;
        }

        $target_extent_x = ($exact_tile_x - $tile_x) * $layer_extent;
        $target_extent_y = ($exact_tile_y - $tile_y) * $layer_extent;
        $meters_per_extent_unit = $tile_width_meters / $layer_extent;

        foreach ($feature_byte_ranges as [$feature_start, $feature_end]) {
            $feature_cursor = $feature_start;
            $feature_type = 0;
            $raw_tag_indices = [];
            $raw_geometry_commands = [];

            while ($feature_cursor < $feature_end) {
                $feature_tag = read_protobuf_varint($tile_bytes, $feature_cursor, $feature_end);
                $feature_field = $feature_tag >> 3;
                $feature_wire = $feature_tag & 0x07;

                if ($feature_field === 2 && $feature_wire === 2) {
                    $packed_length = read_protobuf_varint($tile_bytes, $feature_cursor, $feature_end);
                    $packed_end = min($feature_end, $feature_cursor + $packed_length);
                    while ($feature_cursor < $packed_end) {
                        $raw_tag_indices[] = read_protobuf_varint($tile_bytes, $feature_cursor, $packed_end);
                    }
                } elseif ($feature_field === 3 && $feature_wire === 0) {
                    $feature_type = read_protobuf_varint($tile_bytes, $feature_cursor, $feature_end);
                } elseif ($feature_field === 4 && $feature_wire === 2) {
                    $packed_length = read_protobuf_varint($tile_bytes, $feature_cursor, $feature_end);
                    $packed_end = min($feature_end, $feature_cursor + $packed_length);
                    while ($feature_cursor < $packed_end) {
                        $raw_geometry_commands[] = read_protobuf_varint($tile_bytes, $feature_cursor, $packed_end);
                    }
                } else {
                    skip_protobuf_wire_field($tile_bytes, $feature_cursor, $feature_end, $feature_wire);
                }
            }

            if (empty($raw_geometry_commands)) {
                continue;
            }

            $properties = [];
            $tag_pair_limit = count($raw_tag_indices) - 1;
            for ($tag_index = 0; $tag_index < $tag_pair_limit; $tag_index += 2) {
                $key_name = $layer_keys[$raw_tag_indices[$tag_index]] ?? null;
                if ($key_name !== null) {
                    $properties[$key_name] = $layer_values[$raw_tag_indices[$tag_index + 1]] ?? null;
                }
            }

            if ($layer_name === 'landuse' && $feature_type === 3) {
                $land_class = strtolower(trim((string)($properties['class'] ?? '')));
                if ($land_class === '') {
                    continue;
                }
                $polygon_rings = decode_mvt_geometry_paths($raw_geometry_commands);
                if (is_point_inside_mvt_polygon_rings($target_extent_x, $target_extent_y, $polygon_rings)) {
                    $containing_landuse_classes[] = $land_class;
                    if (in_array($land_class, $hard_restricted_landuse_classes, true) && $hard_restricted_hit === null) {
                        $hard_restricted_hit = [
                            'class' => $land_class,
                            'bounds' => convert_mvt_polygon_to_lat_lng_bounds($tile_x, $tile_y, $polygon_rings, $layer_extent),
                        ];
                    }
                    if (in_array($land_class, $residential_landuse_classes, true)) {
                        $inside_residential_landuse = true;
                    }
                }
            } elseif ($layer_name === 'aeroway' && $feature_type === 3) {
                $aero_class = strtolower(trim((string)($properties['class'] ?? '')));
                if (!in_array($aero_class, $hard_restricted_aeroway_classes, true)) {
                    continue;
                }
                $polygon_rings = decode_mvt_geometry_paths($raw_geometry_commands);
                if (is_point_inside_mvt_polygon_rings($target_extent_x, $target_extent_y, $polygon_rings) && $hard_restricted_hit === null) {
                    $hard_restricted_hit = [
                        'class' => $aero_class,
                        'bounds' => convert_mvt_polygon_to_lat_lng_bounds($tile_x, $tile_y, $polygon_rings, $layer_extent),
                    ];
                }
            } elseif ($layer_name === 'building' && $feature_type === 3 && !$is_on_building_footprint) {
                $polygon_rings = decode_mvt_geometry_paths($raw_geometry_commands);
                if (is_point_inside_mvt_polygon_rings($target_extent_x, $target_extent_y, $polygon_rings)) {
                    $is_on_building_footprint = true;
                }
            } elseif ($layer_name === 'transportation' && $feature_type === 2) {
                $road_paths = decode_mvt_geometry_paths($raw_geometry_commands);
                $distance_units = calculate_shortest_distance_to_polyline_units($target_extent_x, $target_extent_y, $road_paths);
                $distance_meters = (int)round($distance_units * $meters_per_extent_unit);
                if ($distance_meters <= 45) {
                    $nearby_roads[] = [
                        'class' => strtolower(trim((string)($properties['class'] ?? ''))),
                        'subclass' => strtolower(trim((string)($properties['subclass'] ?? ''))),
                        'access' => strtolower(trim((string)($properties['access'] ?? ''))),
                        'service' => strtolower(trim((string)($properties['service'] ?? ''))),
                        'distance_meters' => $distance_meters,
                    ];
                }
            } elseif ($layer_name === 'transportation_name' && ($feature_type === 2 || $feature_type === 1)) {
                $road_name = trim((string)($properties['name:en'] ?? $properties['name'] ?? ''));
                if ($road_name === '') {
                    continue;
                }
                $road_paths = decode_mvt_geometry_paths($raw_geometry_commands);
                if ($feature_type === 2) {
                    $distance_units = calculate_shortest_distance_to_polyline_units($target_extent_x, $target_extent_y, $road_paths);
                } else {
                    $point_coords = $road_paths[0][0] ?? null;
                    $distance_units = is_array($point_coords)
                        ? hypot($target_extent_x - (float)$point_coords[0], $target_extent_y - (float)$point_coords[1])
                        : INF;
                }
                $distance_meters = (int)round($distance_units * $meters_per_extent_unit);
                if ($distance_meters <= 75) {
                    $nearby_road_names[] = [
                        'name' => $road_name,
                        'class' => strtolower(trim((string)($properties['class'] ?? ''))),
                        'distance_meters' => $distance_meters,
                    ];
                }
            } elseif ($layer_name === 'poi' && $feature_type === 1) {
                $poi_name = trim((string)($properties['name:en'] ?? $properties['name'] ?? ''));
                $poi_class = strtolower(trim((string)($properties['class'] ?? '')));
                $poi_subclass = strtolower(trim((string)($properties['subclass'] ?? '')));
                if ($poi_name === '' && $poi_class === '') {
                    continue;
                }
                $poi_paths = decode_mvt_geometry_paths($raw_geometry_commands);
                $point_coords = $poi_paths[0][0] ?? null;
                if (!is_array($point_coords)) {
                    continue;
                }
                $distance_meters = (int)round(
                    hypot($target_extent_x - (float)$point_coords[0], $target_extent_y - (float)$point_coords[1]) * $meters_per_extent_unit
                );
                if ($distance_meters <= 100) {
                    $nearby_pois[] = [
                        'name' => $poi_name,
                        'category' => trim($poi_class . ($poi_subclass !== '' && $poi_subclass !== $poi_class ? ':' . $poi_subclass : '')),
                        'distance_meters' => $distance_meters,
                    ];
                }
            } elseif ($layer_name === 'place' && $feature_type === 1) {
                $place_name = trim((string)($properties['name:en'] ?? $properties['name'] ?? ''));
                $place_class = strtolower(trim((string)($properties['class'] ?? '')));
                if ($place_name === '') {
                    continue;
                }
                $place_paths = decode_mvt_geometry_paths($raw_geometry_commands);
                $point_coords = $place_paths[0][0] ?? null;
                if (!is_array($point_coords)) {
                    continue;
                }
                $distance_meters = (int)round(
                    hypot($target_extent_x - (float)$point_coords[0], $target_extent_y - (float)$point_coords[1]) * $meters_per_extent_unit
                );
                if ($distance_meters <= 700) {
                    $nearby_places[] = [
                        'name' => $place_name,
                        'class' => $place_class,
                        'distance_meters' => $distance_meters,
                    ];
                }
            }
        }
    }

    usort($nearby_roads, static fn (array $first, array $second): int => $first['distance_meters'] <=> $second['distance_meters']);
    usort($nearby_road_names, static fn (array $first, array $second): int => $first['distance_meters'] <=> $second['distance_meters']);
    usort($nearby_pois, static fn (array $first, array $second): int => $first['distance_meters'] <=> $second['distance_meters']);
    usort($nearby_places, static fn (array $first, array $second): int => $first['distance_meters'] <=> $second['distance_meters']);

    $has_public_major_road_at_pin = false;
    $private_access_road_hit = null;
    foreach ($nearby_roads as $road_entry) {
        $road_class = (string)$road_entry['class'];
        $road_access = (string)$road_entry['access'];
        $road_distance = (int)$road_entry['distance_meters'];
        if (
            $road_distance <= 15
            && in_array($road_class, ['motorway', 'trunk', 'primary', 'secondary', 'tertiary'], true)
            && !in_array($road_access, ['private', 'restricted', 'no'], true)
        ) {
            $has_public_major_road_at_pin = true;
        }
        if ($road_distance <= 12 && in_array($road_access, ['private', 'restricted', 'no'], true) && $private_access_road_hit === null) {
            $private_access_road_hit = $road_entry;
        }
    }
    if ($has_public_major_road_at_pin) {
        $private_access_road_hit = null;
    }

    return [
        'source' => 'openfreemap_tile',
        'hard_restricted_hit' => $hard_restricted_hit,
        'private_access_road_hit' => $private_access_road_hit,
        'inside_residential_landuse' => $inside_residential_landuse,
        'is_on_building_footprint' => $is_on_building_footprint,
        'has_public_major_road_at_pin' => $has_public_major_road_at_pin,
        'containing_landuse_classes' => array_values(array_unique($containing_landuse_classes)),
        'nearby_roads' => array_slice($nearby_roads, 0, 6),
        'nearby_road_names' => array_slice($nearby_road_names, 0, 4),
        'nearby_pois' => array_slice($nearby_pois, 0, 8),
        'nearby_places' => array_slice($nearby_places, 0, 6),
    ];
}
