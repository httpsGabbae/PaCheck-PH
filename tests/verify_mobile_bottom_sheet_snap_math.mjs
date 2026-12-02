import assert from 'node:assert/strict';
import {
  get_next_cycled_snap_state,
  get_snap_heights_for_viewport,
  resolve_next_sheet_snap_state,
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

console.log('PASS: Mobile 3-snap bottom sheet math and tap-cycle assertions passed.');
