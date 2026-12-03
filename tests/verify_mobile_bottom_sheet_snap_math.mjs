import assert from 'node:assert/strict';
import { existsSync, readdirSync, readFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import {
  calculate_keyboard_inset_pixels,
  get_map_popup_layout_options,
  get_next_cycled_snap_state,
  get_snap_heights_for_viewport,
  resolve_next_sheet_snap_state,
  should_dismiss_sheet_on_drag_release,
} from '../public/web_assets/mobile_bottom_sheet_and_modal_focus_controller.js';

const mobile_viewport_height = 844;
const snap_heights = get_snap_heights_for_viewport(mobile_viewport_height);

assert.equal(snap_heights.peek, 148, 'Peek height stays 148px on standard 844px mobile viewport');
assert.equal(snap_heights.half, 439, 'Half height equals 52% of 844px viewport');
assert.equal(snap_heights.expanded, 692, 'Expanded height equals 82% of 844px viewport');

assert.equal(
  resolve_next_sheet_snap_state(160, mobile_viewport_height, 0, 'half'),
  'peek',
  'Releasing near 160px snaps cleanly to peek'
);
assert.equal(
  resolve_next_sheet_snap_state(460, mobile_viewport_height, 0, 'peek'),
  'half',
  'Releasing near 460px snaps cleanly to half'
);
assert.equal(
  resolve_next_sheet_snap_state(680, mobile_viewport_height, 0, 'half'),
  'expanded',
  'Releasing near 680px snaps cleanly to expanded'
);

assert.equal(
  resolve_next_sheet_snap_state(200, mobile_viewport_height, -0.7, 'peek'),
  'half',
  'Fast upward flick from peek promotes to half'
);
assert.equal(
  resolve_next_sheet_snap_state(420, mobile_viewport_height, -0.8, 'half'),
  'expanded',
  'Fast upward flick from half promotes to expanded'
);
assert.equal(
  resolve_next_sheet_snap_state(620, mobile_viewport_height, 0.75, 'expanded'),
  'half',
  'Fast downward flick from expanded drops to half'
);
assert.equal(
  resolve_next_sheet_snap_state(400, mobile_viewport_height, 0.75, 'half'),
  'peek',
  'Fast downward flick from half drops to peek'
);

assert.equal(get_next_cycled_snap_state('peek'), 'half');
assert.equal(get_next_cycled_snap_state('half'), 'expanded');
assert.equal(get_next_cycled_snap_state('expanded'), 'peek');

// Drag-to-dismiss checks
assert.equal(
  should_dismiss_sheet_on_drag_release(148, mobile_viewport_height, 0.8, 'peek'),
  true,
  'Fast downward flick from peek dismisses bottom sheet'
);
assert.equal(
  should_dismiss_sheet_on_drag_release(110, mobile_viewport_height, 0, 'half'),
  true,
  'Dragging below peek threshold dismisses bottom sheet'
);
assert.equal(
  should_dismiss_sheet_on_drag_release(150, mobile_viewport_height, 0.2, 'half'),
  false,
  'Gentle release near peek keeps sheet open at peek'
);

// Virtual keyboard inset calculation checks
assert.equal(calculate_keyboard_inset_pixels(844, 520, 0), 324, 'Computes iOS/Android keyboard height inset');
assert.equal(calculate_keyboard_inset_pixels(844, 844, 0), 0, 'Returns 0 when virtual keyboard is closed');
assert.equal(calculate_keyboard_inset_pixels(844, 860, 0), 0, 'Clamps negative inset safely to 0');

// Responsive Leaflet map popup viewport padding & width checks
const narrow_mobile_popup = get_map_popup_layout_options(360, false);
assert.equal(narrow_mobile_popup.max_width_pixels, 316, 'Mobile popup max width fits cleanly inside 360px viewport');
assert.ok(narrow_mobile_popup.padding_top_left[1] >= 120, 'Mobile popup top padding clears top search + map tools');
assert.ok(narrow_mobile_popup.padding_bottom_right[1] >= 96, 'Mobile popup bottom padding clears mobile tab dock');

const desktop_panel_open_popup = get_map_popup_layout_options(1440, true);
assert.ok(desktop_panel_open_popup.padding_bottom_right[0] >= 400, 'Desktop popup clears open right side panel');
const desktop_panel_hidden_popup = get_map_popup_layout_options(1440, false);
assert.equal(desktop_panel_hidden_popup.padding_bottom_right[0], 24, 'Desktop popup uses compact right padding when panel is hidden');

// Built public artifacts structure checks (mobile dock, quick-request popup, keyboard meta)
const tests_directory = path.dirname(fileURLToPath(import.meta.url));
const web_assets_dir = path.resolve(tests_directory, '../public/web_assets');
const chunks_dir = path.join(web_assets_dir, 'chunks');
const shared_chunk_js = existsSync(chunks_dir)
  ? readdirSync(chunks_dir)
      .filter((name) => name.endsWith('.js') && !name.startsWith('admin_dashboard'))
      .map((name) => readFileSync(path.join(chunks_dir, name), 'utf8'))
      .join('\n')
  : '';
const public_html = readFileSync(path.resolve(tests_directory, '../public/index.html'), 'utf8');
const built_app_js = readFileSync(path.join(web_assets_dir, 'micro_recon_web_application.js'), 'utf8') + '\n' + shared_chunk_js;
const built_styles_css = readFileSync(path.join(web_assets_dir, 'micro_recon_full_page_styles.css'), 'utf8');

assert.ok(public_html.includes('interactive-widget=resizes-content'), 'Built index.html includes mobile keyboard resize viewport directive');
assert.ok(public_html.includes('id="mobile_bottom_tab_dock"'), 'Built index.html includes 1-tap mobile bottom tab dock');
assert.ok(public_html.includes('id="mobile_quick_status_bar"'), 'Built index.html includes mobile quick live status bar');
assert.ok(public_html.includes('id="mobile_quick_scout_duty_button"'), 'Built index.html includes mobile quick Scout duty pill');
assert.ok(public_html.includes('id="mobile_starred_quick_button"'), 'Built index.html includes mobile Starred spots shortcut');
assert.ok(built_app_js.includes('build_quick_request_popup_controls_html'), 'Built JS includes quick-request map popup builder');
assert.ok(built_app_js.includes('data-popup-tag'), 'Built JS renders request category buttons inside map popups');
assert.ok(built_app_js.includes('data-popup-submit-request'), 'Built JS wires 1-tap clip request submit from map popups');
assert.ok(built_app_js.includes('initialize_mobile_visual_viewport_keyboard_tracker'), 'Built JS initializes visualViewport keyboard tracker');
assert.ok(built_styles_css.includes('.mobile_bottom_tab_dock'), 'Built CSS styles mobile bottom tab dock');
assert.ok(built_styles_css.includes('.map_popup_tag_btn'), 'Built CSS styles quick-request popup category buttons');

console.log('PASS: Mobile bottom sheet, keyboard inset, responsive map popup, and built artifact checks passed.');
