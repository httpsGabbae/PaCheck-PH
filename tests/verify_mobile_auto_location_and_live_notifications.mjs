import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

import {
  build_live_notification_feed,
  calculate_geodesic_distance_meters,
  filter_live_notifications,
  resolve_user_close_pin_radius_meters,
} from '../public/web_assets/build_live_notification_feed.js';

const tests_directory = path.dirname(fileURLToPath(import.meta.url));
const public_index_html = readFileSync(path.resolve(tests_directory, '../public/index.html'), 'utf8');
const src_app_ts = readFileSync(
  path.resolve(tests_directory, '../frontend/src/micro_recon_web_application.ts'),
  'utf8'
);

const sample_tag_labels = {
  queue_length: 'Queue',
  street_flood_level: 'Flood',
  store_open_status: 'Open?',
  crowd_density: 'Crowd',
  road_traffic: 'Traffic',
  weather_power: 'Weather',
};

// 1. Radius clamping and geodesic distance sanity
assert.equal(resolve_user_close_pin_radius_meters(null), 500);
assert.equal(resolve_user_close_pin_radius_meters({ preferred_scout_radius_meters: 100 }), 200);
assert.equal(resolve_user_close_pin_radius_meters({ preferred_scout_radius_meters: 2500 }), 1000);
const short_distance_meters = calculate_geodesic_distance_meters(14.5547, 121.0244, 14.5557, 121.0244);
assert.ok(short_distance_meters > 95 && short_distance_meters < 125, `Expected ~111m, got ${short_distance_meters}`);

// 2. Unauthenticated user receives empty feed
assert.deepEqual(
  build_live_notification_feed({
    authenticated: false,
    user: null,
    safety_status: null,
    points_of_interest: [],
    nearby_open_requests: [],
    requester_requests: [],
    scout_assignments: [],
    reward_redemptions: [],
    available_egc_catalog: [],
    account_ledger_entries: [],
    user_gps_fix: null,
    tag_labels: sample_tag_labels,
  }),
  []
);

// 3. Authenticated Off-Duty user with live GPS receives close pins, ready clips, rewards, and safety notices
const live_feed = build_live_notification_feed({
  authenticated: true,
  user: {
    user_id: 42,
    mobile_number: '09171234567',
    display_name: 'Juan',
    check_pass_balance: 3,
    earned_reward_points: 55,
    scout_approved_streak_count: 5,
    total_approved_clips: 5,
    is_scout_on_duty: false,
    preferred_scout_radius_meters: 500,
    is_admin: false,
  },
  safety_status: {
    is_typhoon_pause_enabled: false,
    is_curfew_active: true,
    curfew_start_hour: 22,
    curfew_end_hour: 5,
    server_manila_time: '2026-12-07 23:00:00',
  },
  points_of_interest: [
    {
      point_of_interest_id: 1,
      location_name: 'Ayala Triangle Crossing',
      district_label: 'Makati',
      exterior_vantage_note: 'Public sidewalk',
      latitude: 14.5555,
      longitude: 121.0244,
      allowed_radius_meters: 200,
      nearby_scout_count: 1,
      open_request_count: 2,
      open_requests: [
        {
          recon_request_id: 101,
          recon_tag: 'street_flood_level',
          requester_note: 'Gutter level',
          scout_reward_points: 15,
          request_expires_at: '2026-12-07 23:30:00',
          is_own_request: false,
        },
        {
          recon_request_id: 102,
          recon_tag: 'queue_length',
          requester_note: 'Own request should be excluded',
          scout_reward_points: 15,
          request_expires_at: '2026-12-07 23:30:00',
          is_own_request: true,
        },
      ],
      latest_sighting: null,
      guard_cancellation_count: 0,
    },
    {
      point_of_interest_id: 2,
      location_name: 'Far Cebu Pier',
      district_label: 'Cebu',
      exterior_vantage_note: 'Public port street',
      latitude: 10.3157,
      longitude: 123.8854,
      allowed_radius_meters: 200,
      nearby_scout_count: 0,
      open_request_count: 1,
      open_requests: [
        {
          recon_request_id: 103,
          recon_tag: 'road_traffic',
          requester_note: null,
          scout_reward_points: 15,
          request_expires_at: '2026-12-07 23:30:00',
          is_own_request: false,
        },
      ],
      latest_sighting: null,
      guard_cancellation_count: 0,
    },
  ],
  nearby_open_requests: [],
  requester_requests: [
    {
      recon_request_id: 201,
      point_of_interest_id: 1,
      location_name: 'Ayala Triangle Crossing',
      district_label: 'Makati',
      recon_tag: 'queue_length',
      requester_note: null,
      scout_quick_verdict: 'Short (<10)',
      request_status: 'submitted',
      ai_match_status: 'matched',
      ai_match_score: 0.9,
      ai_match_summary: 'Clear street view',
      created_at: '2026-12-07 22:50:00',
      request_expires_at: '2026-12-07 23:05:00',
      submitted_at: '2026-12-07 22:55:00',
      video_expires_at: '2026-12-08 22:55:00',
      has_playable_video: 1,
    },
  ],
  scout_assignments: [],
  reward_redemptions: [
    {
      redemption_id: 77,
      redemption_type: 'merchant_egc_voucher',
      reward_label: 'GrabFood 50 PHP eGC',
      point_cost: 50,
      recipient_mobile_number: '09171234567',
      fulfillment_status: 'fulfilled',
      external_fulfillment_reference: null,
      created_at: '2026-12-07 20:00:00',
      fulfilled_at: '2026-12-07 20:05:00',
      voucher_code: 'PCPH-50-XYZ',
    },
  ],
  available_egc_catalog: [{ reward_label: 'Coffee 50 PHP eGC', point_cost: 50, available_code_count: 4 }],
  account_ledger_entries: [
    {
      ledger_entry_id: 900,
      bucket_type: 'scout_reward_points',
      entry_type: 'scout_clip_reward',
      amount_delta: 15,
      related_recon_request_id: 199,
      external_payment_reference: null,
      created_at: '2026-12-07 21:00:00',
    },
  ],
  user_gps_fix: { latitude: 14.5547, longitude: 121.0244, accuracy_meters: 18, is_simulated: false },
  tag_labels: sample_tag_labels,
});

const close_pin_items = filter_live_notifications(live_feed, 'close_pin');
assert.equal(close_pin_items.length, 1, 'Only non-own open pin within 500m should appear');
assert.equal(close_pin_items[0].notification_id, 'close_pin:101');

const reward_items = filter_live_notifications(live_feed, 'reward');
assert.ok(reward_items.some((item) => item.notification_id === 'reward_fulfilled:77'));
assert.ok(reward_items.some((item) => item.notification_id === 'reward_ready:egc:50'));
assert.ok(reward_items.some((item) => item.notification_id === 'reward_streak:5'));
assert.ok(reward_items.some((item) => item.notification_id === 'ledger:900'));

const more_items = filter_live_notifications(live_feed, 'more');
assert.ok(more_items.some((item) => item.notification_id === 'clip_ready:201'));
assert.ok(more_items.some((item) => item.notification_id === 'safety:curfew:22_5'));

// 4. Without GPS fix, active open pins show a non-blocking enable-location prompt
const no_gps_feed = build_live_notification_feed({
  authenticated: true,
  user: {
    user_id: 42,
    mobile_number: '09171234567',
    display_name: 'Juan',
    check_pass_balance: 3,
    earned_reward_points: 0,
    scout_approved_streak_count: 0,
    total_approved_clips: 0,
    is_scout_on_duty: false,
    is_admin: false,
  },
  safety_status: null,
  points_of_interest: [
    {
      point_of_interest_id: 1,
      location_name: 'Ayala Triangle Crossing',
      district_label: 'Makati',
      exterior_vantage_note: 'Public sidewalk',
      latitude: 14.5555,
      longitude: 121.0244,
      allowed_radius_meters: 200,
      nearby_scout_count: 1,
      open_request_count: 1,
      open_requests: [
        {
          recon_request_id: 301,
          recon_tag: 'queue_length',
          requester_note: null,
          scout_reward_points: 15,
          request_expires_at: '2026-12-07 23:30:00',
          is_own_request: false,
        },
      ],
      latest_sighting: null,
      guard_cancellation_count: 0,
    },
  ],
  nearby_open_requests: [],
  requester_requests: [],
  scout_assignments: [],
  reward_redemptions: [],
  available_egc_catalog: [],
  account_ledger_entries: [],
  user_gps_fix: null,
  tag_labels: sample_tag_labels,
});
assert.equal(no_gps_feed.length, 1);
assert.equal(no_gps_feed[0].action_type, 'enable_location');

// 5. DOM & wiring invariants in built HTML and app source
assert.ok(public_index_html.includes('id="open_notifications_button"'), 'Top-right notification bell button exists');
assert.ok(public_index_html.includes('id="notification_bell_badge"'), 'Unread notification badge exists');
assert.ok(public_index_html.includes('id="notification_center_sheet"'), 'Notification center sheet exists');
assert.ok(
  public_index_html.includes('id="foreground_location_disclosure_overlay"'),
  'Prominent foreground location disclosure modal exists'
);
assert.ok(src_app_ts.includes('navigator.geolocation.watchPosition'), 'Continuous foreground watchPosition is wired');
assert.ok(
  src_app_ts.includes("document.addEventListener('visibilitychange'"),
  'Foreground-only visibilitychange GPS pause/resume is wired'
);
assert.ok(
  src_app_ts.includes('initialize_automatic_foreground_location_on_workspace_enter()'),
  'Auto-location triggers after authentication instead of racing boot'
);

console.log('PASS: Mobile automatic foreground location & live notification bell tests passed.');
