import assert from 'node:assert/strict';
import { existsSync, readdirSync, readFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import {
  build_external_navigation_urls,
  choose_default_travel_mode,
  format_route_distance_and_duration,
  format_short_distance_meters,
} from '../public/web_assets/build_directions_links_and_mode_helpers.js';

// 1. Auto travel-mode selection (Walk <= 1.5km, Drive > 1.5km)
assert.equal(choose_default_travel_mode(450), 'walking', 'Short 450m route defaults to walking');
assert.equal(choose_default_travel_mode(1500), 'walking', 'Exact 1500m cutoff defaults to walking');
assert.equal(choose_default_travel_mode(1501), 'driving', 'Over 1500m route defaults to driving');

// 2. External free deep links WITHOUT browser GPS (must omit origin so phone GPS is used)
const no_gps_links = build_external_navigation_urls({ latitude: 14.5547, longitude: 121.0244 }, 'walking', null);
assert.ok(no_gps_links.google_maps_url.includes('api=1'), 'Google Maps URL includes api=1');
assert.ok(!no_gps_links.google_maps_url.includes('origin='), 'Google Maps URL omits origin when GPS unavailable');
assert.ok(
  no_gps_links.google_maps_url.includes('destination=14.554700,121.024400') &&
    no_gps_links.google_maps_url.includes('travelmode=walking'),
  'Google Maps URL sets destination and walking mode'
);
assert.ok(
  no_gps_links.google_transit_url.includes('travelmode=transit'),
  'Commute link uses Google Maps transit mode'
);
assert.ok(
  no_gps_links.waze_url.startsWith('https://waze.com/ul?ll=14.554700%2C121.024400&navigate=yes'),
  'Waze deep link encodes destination coordinates cleanly'
);

// 3. External deep links WITH known origin (GPS, Place search, or Pick on map)
const driving_with_origin_links = build_external_navigation_urls(
  { latitude: 14.5547, longitude: 121.0244 },
  'driving',
  { latitude: 14.5995, longitude: 120.9842 }
);
assert.ok(
  driving_with_origin_links.google_maps_url.includes('origin=14.599500,120.984200') &&
    driving_with_origin_links.google_maps_url.includes('travelmode=driving'),
  'Google Maps URL includes origin and driving mode when origin is known'
);

const motorcycle_with_origin_links = build_external_navigation_urls(
  { latitude: 14.5547, longitude: 121.0244 },
  'motorcycle',
  { latitude: 14.5995, longitude: 120.9842 }
);
assert.ok(
  motorcycle_with_origin_links.google_maps_url.includes('origin=14.599500,120.984200') &&
    motorcycle_with_origin_links.google_maps_url.includes('travelmode=driving'),
  'Motorcycle mode maps to Google Maps driving mode cleanly'
);

// 4. Short distance and route ETA formatting
assert.equal(format_short_distance_meters(250), '250m');
assert.equal(format_short_distance_meters(1660), '1.7 km');
assert.equal(format_route_distance_and_duration(640, 480, 'walking', false), '8 min walk · 640m');
assert.equal(format_route_distance_and_duration(4200, 720, 'driving', false), '12 min drive · 4.2 km');
assert.equal(format_route_distance_and_duration(3100, 480, 'motorcycle', false), '8 min ride · 3.1 km');
assert.equal(format_route_distance_and_duration(18500, 4500, 'driving', false), '1h 15m drive · 18.5 km');
assert.equal(
  format_route_distance_and_duration(2500, 600, 'driving', true),
  '2.5 km straight line · ~10 min drive'
);

// 5. Verify built artifacts wire keyless Valhalla road routing and contain zero public OSRM / Google Embed API key calls
const tests_directory = path.dirname(fileURLToPath(import.meta.url));
const web_assets_dir = path.resolve(tests_directory, '../public/web_assets');
const chunks_dir = path.join(web_assets_dir, 'chunks');
const shared_chunk_js = existsSync(chunks_dir)
  ? readdirSync(chunks_dir)
      .filter((name) => name.endsWith('.js') && !name.startsWith('admin_dashboard'))
      .map((name) => readFileSync(path.join(chunks_dir, name), 'utf8'))
      .join('\n')
  : '';
const built_app_js = readFileSync(path.join(web_assets_dir, 'micro_recon_web_application.js'), 'utf8') + '\n' + shared_chunk_js;
const built_index_html = readFileSync(path.resolve(tests_directory, '../public/index.html'), 'utf8');

assert.ok(
  !built_app_js.includes('router.project-osrm.org'),
  'Built app no longer calls public OSRM demo server (router.project-osrm.org)'
);
assert.ok(
  !built_app_js.includes('google_maps_embed_api_key'),
  'Built app no longer depends on a Google Maps Embed API key'
);
assert.ok(
  built_app_js.includes('fetch_capped_directions_route') &&
    built_app_js.includes('render_route_turn_steps'),
  'Built app calls the keyless road-routing endpoint and renders turn-by-turn steps'
);
assert.ok(
  !built_index_html.includes('id="google_directions_overlay"') &&
    built_index_html.includes('id="route_origin_search_input"') &&
    built_index_html.includes('id="route_turn_steps_disclosure"') &&
    built_index_html.includes('data-route-mode="motorcycle"') &&
    built_index_html.includes('id="pick_route_origin_button"') &&
    built_index_html.includes('id="scout_route_transit_link"') &&
    built_index_html.includes('id="scout_route_waze_link"'),
  'Built index.html includes Google-Maps-style origin search, turn-by-turn steps, Moto mode, Pick on map, Commute, and Waze links'
);

console.log('PASS: Free keyless road directions, turn-by-turn UI, deep links, and OSRM/Embed removal checks passed.');
