import assert from 'node:assert/strict';
import { existsSync, readdirSync, readFileSync, statSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const tests_directory = path.dirname(fileURLToPath(import.meta.url));
const public_dir = path.resolve(tests_directory, '../public');
const web_assets_dir = path.join(public_dir, 'web_assets');
const chunks_dir = path.join(web_assets_dir, 'chunks');
const src_app_ts = readFileSync(path.resolve(tests_directory, '../frontend/src/micro_recon_web_application.ts'), 'utf8');

const app_js_path = path.join(web_assets_dir, 'micro_recon_web_application.js');
const styles_css_path = path.join(web_assets_dir, 'micro_recon_full_page_styles.css');
const index_html_path = path.join(public_dir, 'index.html');
const sw_js_path = path.join(public_dir, 'sw.js');

const built_app_js = readFileSync(app_js_path, 'utf8');
const built_styles_css = readFileSync(styles_css_path, 'utf8');
const built_index_html = readFileSync(index_html_path, 'utf8');

// 1. Compressed brand PNG asset budgets (shrunk from 738 KB to ~35 KB total)
const brand_png_files = [
  'pacheck_ph_favicon_icon.png',
  'pacheck_ph_logo_light_surface.png',
  'pacheck_ph_logo_dark_surface.png',
  'pacheck_ph_pin_mark.png',
];
let total_png_bytes = 0;
for (const filename of brand_png_files) {
  const full_path = path.join(web_assets_dir, filename);
  assert.ok(existsSync(full_path), `Brand asset exists in public/web_assets: ${filename}`);
  const png_bytes = readFileSync(full_path);
  const file_bytes = png_bytes.length;
  total_png_bytes += file_bytes;
  assert.ok(file_bytes <= 16 * 1024, `${filename} must be <= 16 KB (got ${file_bytes} bytes)`);
  // Verify PNG header preserves transparency (color type 4/6 alpha channel OR indexed tRNS chunk)
  const png_color_type = png_bytes[25];
  const has_alpha_channel = png_color_type === 4 || png_color_type === 6;
  const has_transparency_chunk = png_bytes.includes(Buffer.from('tRNS', 'ascii'));
  assert.ok(
    has_alpha_channel || has_transparency_chunk,
    `${filename} must preserve PNG transparency (got opaque color type ${png_color_type} without tRNS)`
  );
}
assert.ok(total_png_bytes <= 45 * 1024, `Combined brand PNG payload must be <= 45 KB (got ${total_png_bytes} bytes)`);

// 2. Minified JS/CSS bundle size budgets + lazy-split admin chunk + PWA service worker
const app_js_bytes = statSync(app_js_path).size;
const styles_css_bytes = statSync(styles_css_path).size;
assert.ok(app_js_bytes <= 165 * 1024, `Minified app.js must be <= 165 KB (got ${app_js_bytes} bytes)`);
assert.ok(styles_css_bytes <= 95 * 1024, `Minified styles.css must be <= 95 KB (got ${styles_css_bytes} bytes)`);

assert.ok(existsSync(chunks_dir), 'Code-split chunks directory exists');
const chunk_files = readdirSync(chunks_dir).filter((name) => name.endsWith('.js'));
const has_lazy_admin_chunk = chunk_files.some((name) => name.startsWith('admin_dashboard_overview_and_logs_panel'));
assert.ok(has_lazy_admin_chunk, 'Admin dashboard is code-split into its own lazy chunk');
assert.ok(existsSync(sw_js_path), 'PWA service worker public/sw.js is published');
const sw_source = readFileSync(sw_js_path, 'utf8');
assert.ok(sw_source.includes("pathname.startsWith('/api/')"), 'Service worker strictly bypasses /api/ and private video streams');

// 3. Clean map overlay: zero whole-map green wash or isolation composite pane
assert.ok(!built_app_js.includes('zoneFillCompositePane'), 'Whole-map zoneFillCompositePane is removed');
assert.ok(!built_app_js.includes('zoneBaseGreenPane'), 'Whole-Philippines green base pane is removed');
assert.ok(built_app_js.includes('scoutHeatZonePane'), 'Privacy-safe Scout Heat Zone pane is present');

// 4. Canvas Leaflet & VectorGrid configuration + Leaflet 1.9 fakeStop guard + Canvas zone tap blocking
assert.ok(built_app_js.includes('preferCanvas:!0') || built_app_js.includes('preferCanvas:true'), 'Leaflet maps enable preferCanvas: true');
assert.ok(built_app_js.includes('updateWhenIdle:!0') || built_app_js.includes('updateWhenIdle:true'), 'Tile layers enable updateWhenIdle: true');
assert.ok(built_app_js.includes('updateWhenZooming:!1') || built_app_js.includes('updateWhenZooming:false'), 'Tile layers disable updateWhenZooming');
assert.ok(built_app_js.includes('keepBuffer:1'), 'Tile layers set keepBuffer: 1');
assert.ok(built_app_js.includes('rendererFactory'), 'VectorGrid switches to Canvas tile rendererFactory');
assert.ok(built_app_js.includes('fakeStop'), 'Leaflet 1.9 VectorGrid Canvas click fakeStop polyfill is intact');
assert.ok(built_app_js.includes('IntersectionObserver'), 'Landing map pauses drift with IntersectionObserver when offscreen');

// Verify VectorGrid stops rendering water polygons and blocks Red/Orange clicks cleanly
assert.ok(
  src_app_ts.includes('water: empty_layer_style'),
  'VectorGrid skips rendering water polygons on the client'
);
assert.ok(
  src_app_ts.includes('if (is_red_restricted_click || is_orange_private_click)') &&
    src_app_ts.includes('L.DomEvent.stopPropagation(vector_click_event)'),
  'Canvas VectorGrid click handler stops propagation and blocks Red/Orange taps'
);

// 5. Lazy workspace map initialization strictly after authenticated === true
assert.ok(
  !src_app_ts.includes("const leaflet_map = L.map('metro_manila_leaflet_map'"),
  'Workspace Leaflet map is no longer eagerly created at module top level'
);
assert.ok(
  src_app_ts.includes('if (!application_state.authenticated || !leaflet_map || whole_map_zone_vector_layer'),
  'VectorGrid initialization is strictly gated behind authenticated === true'
);

// 6. Hard-refresh landing flash fix & no eager light/dark logo duplicates
assert.ok(
  built_index_html.includes('is_restoring_app_session') && built_index_html.includes('pcph_session_active_hint'),
  'index.html includes pre-paint session restore guard to stop hard-refresh flash to landing page'
);
assert.ok(
  built_styles_css.includes('html.is_restoring_app_session #landing_page_shell{display:none!important}'),
  'Minified CSS hides landing shell before first paint while restoring an active session'
);
assert.ok(
  !built_index_html.includes('brand_logo_full_light') && !built_index_html.includes('brand_logo_full_dark'),
  'HTML no longer renders duplicate hidden light/dark logo <img> tags simultaneously'
);

// 7. Mobile GPU cleanup: zero mobile backdrop-filter blur, zero OSM invert(), GPU transform sheet
assert.ok(
  built_styles_css.includes('backdrop-filter:none!important') &&
    !built_styles_css.includes('invert(.92)') &&
    !built_styles_css.includes('invert(0.92)'),
  'Mobile GPU blur and full-viewport OSM invert() filters are removed'
);
assert.ok(
  /translateY\(var\(--sheet-snap-offset,\s*0(?:px)?\)\)/.test(built_styles_css),
  'Mobile bottom sheet snaps and drags via GPU-composited translateY instead of height reflow'
);

console.log(
  `PASS: Performance, Canvas VectorGrid, lazy map init, GPU CSS, hard-refresh guard, and compressed asset checks passed (PNGs: ${(total_png_bytes / 1024).toFixed(1)} KB, app.js: ${(app_js_bytes / 1024).toFixed(1)} KB, styles.css: ${(styles_css_bytes / 1024).toFixed(1)} KB).`
);
