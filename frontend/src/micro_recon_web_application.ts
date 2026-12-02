import type * as LeafletNamespace from 'leaflet';

declare const L: typeof LeafletNamespace;

import {
  initialize_admin_dashboard_controller,
  type AdminDashboardController,
} from './admin_dashboard_overview_and_logs_panel.js';
import {
  initialize_interactive_philippines_landing_map,
  is_coordinate_inside_philippines_archipelago,
  PHILIPPINES_ARCHIPELAGO_WINDOW_RING,
  PHILIPPINES_VIEWPORT_BOUNDS_PAIR,
  WORLD_OUTER_RING,
  type LandingMapController,
} from './interactive_philippines_landing_map.js';
import {
  claim_open_recon_request,
  create_live_recon_request,
  fetch_approved_points_of_interest,
  fetch_current_account_and_activity,
  poll_nearby_open_recon_requests,
  redeem_scout_points_for_reward,
  report_unsafe_or_guard_cancellation,
  resolve_and_validate_custom_pin,
  run_admin_operation,
  submit_authentication_request,
  submit_clip_approval_or_dispute,
  submit_community_outdoor_spot_suggestion,
  submit_gcash_pass_bundle_topup,
  update_user_profile_or_password,
} from './micro_recon_api_client.js';
import type {
  AccountLedgerEntry,
  AdminOperationalQueues,
  ApprovedPointOfInterest,
  AvailableEgcVoucherOption,
  CustomPinnedLocation,
  DisputeReason,
  GpsCoordinateFix,
  NearbyOpenReconRequest,
  PassBundleTopupRecord,
  ReconRequestRecord,
  ReconTag,
  RestrictedZoneBox,
  RestrictedZoneKind,
  RewardRedemptionRecord,
  SafetyStatus,
  ScoutAssignmentRecord,
  UserAccountSnapshot,
} from './micro_recon_api_types.js';
import {
  load_saved_language,
  load_saved_map_layer,
  load_saved_theme_mode,
  load_sound_alerts_enabled,
  load_starred_spot_ids,
  play_gentle_notification_ping,
  save_map_layer,
  save_sound_alerts_enabled,
  save_theme_mode,
  save_ui_language,
  SCOUT_QUICK_VERDICT_OPTIONS,
  toggle_starred_spot_id,
  UI_COPY_BY_LANGUAGE,
  type PreferredMapLayer,
  type SupportedLanguage,
  type VisualThemeMode,
} from './micro_recon_language_and_sound_helpers.js';
import { LEGAL_AND_SAFETY_DOCUMENTS } from './micro_recon_legal_and_safety_copy.js';
import { LiveCameraCaptureStudio } from './micro_recon_live_camera_studio.js';
import {
  activate_modal_focus_trap,
  initialize_mobile_bottom_sheet_controller,
  release_modal_focus_trap,
  type MobileBottomSheetController,
} from './mobile_bottom_sheet_and_modal_focus_controller.js';

const IS_LOCAL_DEVELOPMENT_HOST = ['localhost', '127.0.0.1'].includes(window.location.hostname);

const PALETTE_WHITE = '#FFFFFF';
const PALETTE_OBSIDIAN = '#111513';
const PALETTE_EMERALD = '#068457';
const PALETTE_ZONE_PRIVATE_ORANGE = '#D97706';
const PALETTE_ZONE_RESTRICTED_RED = '#C81E1E';

const LEDGER_LABELS: Record<string, string> = {
  pass_purchase: 'Check Pass bundle top-up',
  beta_grant: 'Beta Check Pass grant',
  request_hold: 'Live clip request',
  request_refund: 'Pass returned',
  scout_clip_reward: 'Clip approved',
  scout_streak_bonus: '3-Clip Streak Bonus',
  voucher_redemption: 'Reward redeemed',
  redemption_refund: 'Redemption refunded',
};

const PREPAID_LOAD_OPTIONS = [
  { label: 'Globe / TM 30 PHP Load', point_cost: 30 },
  { label: 'Smart / TNT 30 PHP Load', point_cost: 30 },
  { label: 'DITO 30 PHP Load', point_cost: 30 },
  { label: 'Globe / TM 50 PHP Load', point_cost: 50 },
  { label: 'Smart / TNT 50 PHP Load', point_cost: 50 },
];

interface PhotonFeature {
  geometry?: { coordinates?: [number, number] };
  properties?: {
    name?: string;
    street?: string;
    district?: string;
    city?: string;
    county?: string;
    state?: string;
  };
}

type WorkspaceTab = 'requester' | 'scout' | 'rewards' | 'admin';

interface ApplicationState {
  active_tab: WorkspaceTab;
  theme_mode: VisualThemeMode;
  map_layer: PreferredMapLayer;
  mapbox_access_token: string;
  language: SupportedLanguage;
  sound_alerts_enabled: boolean;
  is_workspace_panel_visible: boolean;
  starred_spot_ids: number[];
  authenticated: boolean;
  user: UserAccountSnapshot | null;
  safety_status: SafetyStatus | null;
  points_of_interest: ApprovedPointOfInterest[];
  restricted_zones: RestrictedZoneBox[];
  selected_district: string;
  search_query: string;
  selected_poi_id: number | null;
  custom_pinned_location: CustomPinnedLocation | null;
  is_verifying_custom_pin: boolean;
  selected_recon_tag: ReconTag;
  selected_reward_subtab: 'load' | 'egc' | 'topup' | 'history';
  available_egc_catalog: AvailableEgcVoucherOption[];
  requester_requests: ReconRequestRecord[];
  scout_assignments: ScoutAssignmentRecord[];
  nearby_open_requests: NearbyOpenReconRequest[];
  own_nearby_request_count: number;
  reward_redemptions: RewardRedemptionRecord[];
  pass_topup_requests: PassBundleTopupRecord[];
  account_ledger_entries: AccountLedgerEntry[];
  admin_queues: AdminOperationalQueues | null;
  is_scout_on_duty: boolean;
  auth_mode: 'login' | 'register';
  active_camera_request_id: number | null;
  selected_scout_verdict: string;
  active_review_request_id: number | null;
  known_nearby_task_ids: Set<number>;
  known_submitted_clip_ids: Set<number>;
}

const application_state: ApplicationState = {
  active_tab: 'requester',
  theme_mode: load_saved_theme_mode(),
  map_layer: load_saved_map_layer(),
  mapbox_access_token: '',
  language: load_saved_language(),
  sound_alerts_enabled: load_sound_alerts_enabled(),
  is_workspace_panel_visible: true,
  starred_spot_ids: load_starred_spot_ids(),
  authenticated: false,
  user: null,
  safety_status: null,
  points_of_interest: [],
  restricted_zones: [],
  selected_district: 'All',
  search_query: '',
  selected_poi_id: null,
  custom_pinned_location: null,
  is_verifying_custom_pin: false,
  selected_recon_tag: 'queue_length',
  selected_reward_subtab: 'load',
  available_egc_catalog: [],
  requester_requests: [],
  scout_assignments: [],
  nearby_open_requests: [],
  own_nearby_request_count: 0,
  reward_redemptions: [],
  pass_topup_requests: [],
  account_ledger_entries: [],
  admin_queues: null,
  is_scout_on_duty: false,
  auth_mode: 'login',
  active_camera_request_id: null,
  selected_scout_verdict: '',
  active_review_request_id: null,
  known_nearby_task_ids: new Set<number>(),
  known_submitted_clip_ids: new Set<number>(),
};

let scout_radar_timer_id: number | null = null;
let requester_auto_refresh_timer_id: number | null = null;
let place_search_debounce_id: number | null = null;
let landing_map_controller: LandingMapController | null = null;
let admin_dashboard_controller: AdminDashboardController | null = null;
let mobile_sheet_controller: MobileBottomSheetController | null = null;
let latest_custom_pin_sequence = 0;
let active_pin_abort_controller: AbortController | null = null;
let is_refreshing_application_data = false;
let is_scout_radar_polling = false;
let last_applied_language: SupportedLanguage | null = null;
let cached_browser_gps_fix: { fix: GpsCoordinateFix; captured_at_ms: number } | null = null;
const spot_markers_by_poi_id = new Map<number, LeafletNamespace.CircleMarker>();

function get_copy() {
  return UI_COPY_BY_LANGUAGE[application_state.language];
}

function get_tag_label(tag: ReconTag): string {
  return get_copy().tag_labels[tag] ?? tag;
}

function get_or_create_browser_fingerprint(): string {
  const existing = window.localStorage.getItem('pcph_device_fingerprint');
  if (existing) {
    return existing;
  }
  const created = `dev_${Math.random().toString(36).slice(2)}${Date.now().toString(36)}`;
  window.localStorage.setItem('pcph_device_fingerprint', created);
  return created;
}

function escape_html(raw_value: unknown): string {
  return String(raw_value ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

function get_element<ElementType extends HTMLElement>(element_id: string): ElementType {
  const found_element = document.getElementById(element_id);
  if (!found_element) {
    throw new Error(`Missing required DOM element: ${element_id}`);
  }
  return found_element as ElementType;
}

function show_sonner_toast(message_text: string, is_error = false): void {
  const toast_stack = get_element<HTMLDivElement>('sonner_toast_stack');
  const toast_item = document.createElement('div');
  toast_item.className = is_error ? 'sonner_toast_item is_error' : 'sonner_toast_item';
  toast_item.innerHTML = `<span class="sonner_toast_dot" aria-hidden="true"></span><span>${escape_html(message_text)}</span>`;
  toast_stack.appendChild(toast_item);

  while (toast_stack.children.length > 3) {
    toast_stack.removeChild(toast_stack.firstChild as ChildNode);
  }

  window.setTimeout(() => {
    toast_item.classList.add('is_exiting');
    window.setTimeout(() => toast_item.remove(), 250);
  }, 4200);
}

function format_remaining_minutes(expiry_manila_string: string | null): string {
  if (!expiry_manila_string) {
    return '';
  }
  const iso_manila = expiry_manila_string.replace(' ', 'T') + '+08:00';
  const remaining_ms = new Date(iso_manila).getTime() - Date.now();
  if (Number.isNaN(remaining_ms) || remaining_ms <= 0) {
    return 'Expiring';
  }
  return `${Math.ceil(remaining_ms / 60000)}m left`;
}

function format_minutes_ago(past_manila_string: string): string {
  const iso_manila = past_manila_string.replace(' ', 'T') + '+08:00';
  const elapsed_minutes = Math.max(1, Math.round((Date.now() - new Date(iso_manila).getTime()) / 60000));
  return `${elapsed_minutes}m ago`;
}

function apply_visual_theme(theme_mode: VisualThemeMode): void {
  application_state.theme_mode = theme_mode;
  save_theme_mode(theme_mode);
  document.documentElement.dataset.theme = theme_mode;

  const meta_theme = document.getElementById('meta_theme_color') as HTMLMetaElement | null;
  if (meta_theme) {
    meta_theme.content = theme_mode === 'dark' ? PALETTE_OBSIDIAN : PALETTE_WHITE;
  }

  document.querySelectorAll<HTMLButtonElement>('[data-theme-choice]').forEach((theme_button) => {
    theme_button.classList.toggle('is_active', theme_button.dataset.themeChoice === theme_mode);
  });

  landing_map_controller?.refresh_theme_colors();
  if (application_state.map_layer === 'street') {
    set_active_map_layer('street', false);
  }
  refresh_whole_area_zone_appearance();
}

const FIXED_ADMIN_LOGIN_CREDENTIAL = 'admin';

function sanitize_auth_mobile_or_admin_input(raw_input_value: string, is_register_mode: boolean): string {
  const normalized_lowercase = raw_input_value.trim().toLowerCase();
  if (
    !is_register_mode &&
    normalized_lowercase !== '' &&
    FIXED_ADMIN_LOGIN_CREDENTIAL.startsWith(normalized_lowercase)
  ) {
    return normalized_lowercase;
  }
  return raw_input_value.replace(/\D+/g, '').slice(0, 11);
}

function set_auth_modal_mode(mode: 'login' | 'register'): void {
  application_state.auth_mode = mode;
  const is_register = mode === 'register';

  get_element<HTMLHeadingElement>('auth_modal_heading').textContent = is_register
    ? 'Create your PaCheck PH account'
    : 'Sign in to PaCheck PH';
  get_element<HTMLParagraphElement>('auth_modal_subheading').textContent = is_register
    ? 'Start with 3 free beta Check Passes to verify any public Philippine street.'
    : 'Enter your Philippine mobile number to access the live street map.';
  get_element<HTMLDivElement>('register_name_group').hidden = !is_register;
  get_element<HTMLDivElement>('register_confirm_password_group').hidden = !is_register;
  get_element<HTMLLabelElement>('register_terms_consent_row').hidden = !is_register;
  get_element<HTMLDetailsElement>('auth_forgot_password_help').hidden = is_register;

  const display_name_input = get_element<HTMLInputElement>('auth_display_name_input');
  const confirm_password_input = get_element<HTMLInputElement>('auth_confirm_password_input');
  const auth_mobile_input = get_element<HTMLInputElement>('auth_mobile_input');
  display_name_input.required = is_register;
  confirm_password_input.required = is_register;
  auth_mobile_input.inputMode = is_register ? 'numeric' : 'text';
  auth_mobile_input.value = sanitize_auth_mobile_or_admin_input(auth_mobile_input.value, is_register);

  get_element<HTMLInputElement>('auth_password_input').autocomplete = is_register
    ? 'new-password'
    : 'current-password';
  get_element<HTMLButtonElement>('auth_submit_button').textContent = is_register
    ? 'Create account (3 free passes)'
    : 'Sign in';
  get_element<HTMLButtonElement>('auth_toggle_mode_button').textContent = is_register
    ? 'Back to Sign in'
    : 'Create account';
}

function open_auth_modal(initial_mode: 'login' | 'register'): void {
  set_auth_modal_error('');
  set_auth_modal_mode(initial_mode);
  const auth_overlay = get_element<HTMLDivElement>('auth_modal_overlay');
  auth_overlay.hidden = false;
  document.body.classList.add('has_open_modal');

  const first_input =
    initial_mode === 'register'
      ? get_element<HTMLInputElement>('auth_display_name_input')
      : get_element<HTMLInputElement>('auth_mobile_input');
  activate_modal_focus_trap(auth_overlay, first_input);
}

function close_auth_modal(): void {
  const auth_overlay = get_element<HTMLDivElement>('auth_modal_overlay');
  if (auth_overlay.hidden) {
    return;
  }
  auth_overlay.hidden = true;
  document.body.classList.remove('has_open_modal');
  release_modal_focus_trap();
}

function set_settings_drawer_open(is_open: boolean): void {
  const backdrop = get_element<HTMLDivElement>('settings_drawer_backdrop');
  const trigger = get_element<HTMLButtonElement>('open_settings_drawer_button');
  backdrop.hidden = !is_open;
  trigger.setAttribute('aria-expanded', String(is_open));
  if (is_open) {
    document.body.classList.remove('is_mobile_search_open');
    get_element<HTMLButtonElement>('mobile_search_toggle_button').setAttribute('aria-expanded', 'false');
    activate_modal_focus_trap(
      get_element<HTMLElement>('settings_glass_drawer'),
      get_element<HTMLButtonElement>('close_settings_drawer_button')
    );
  } else {
    release_modal_focus_trap();
  }
}

function set_auth_modal_error(error_message: string): void {
  const error_banner = document.getElementById('auth_modal_error_banner') as HTMLParagraphElement | null;
  if (!error_banner) {
    return;
  }
  const clean_message = error_message.trim();
  error_banner.textContent = clean_message;
  error_banner.hidden = clean_message === '';
}

let last_synced_authenticated_mode: boolean | null = null;
let last_restricted_zones_signature = '';
let latest_place_search_sequence = 0;

function sync_authenticated_view_mode(): void {
  if (last_synced_authenticated_mode === application_state.authenticated) {
    return;
  }
  last_synced_authenticated_mode = application_state.authenticated;

  const landing_shell = get_element<HTMLDivElement>('landing_page_shell');
  const app_workspace = get_element<HTMLDivElement>('main_app_workspace');

  if (application_state.authenticated) {
    landing_shell.hidden = true;
    app_workspace.hidden = false;
    close_auth_modal();
    document.body.classList.remove('view_mode_landing');
    document.body.classList.add('view_mode_app');
    const sync_map_viewport = () => {
      leaflet_map.invalidateSize({ animate: false, pan: false });
      leaflet_map.setView(leaflet_map.getCenter(), leaflet_map.getZoom(), { animate: false });
      position_segmented_thumb();
    };
    window.requestAnimationFrame(() => {
      window.requestAnimationFrame(sync_map_viewport);
    });
    window.setTimeout(sync_map_viewport, 140);
    window.setTimeout(sync_map_viewport, 380);
    return;
  }

  landing_shell.hidden = false;
  app_workspace.hidden = true;
  set_settings_drawer_open(false);
  admin_dashboard_controller?.close_dashboard();
  document.body.classList.remove('view_mode_app', 'is_mobile_search_open');
  document.body.classList.add('view_mode_landing');
  landing_map_controller?.invalidate_layout();
}

function apply_language_copy(): void {
  last_applied_language = application_state.language;
  const copy = get_copy();
  get_element<HTMLInputElement>('spot_search_input').placeholder = copy.search_placeholder;
  get_element<HTMLSpanElement>('locate_me_label').textContent = copy.where_am_i;
  get_element<HTMLButtonElement>('tab_label_check').textContent = copy.tab_check;
  get_element<HTMLButtonElement>('tab_label_earn').textContent = copy.tab_earn;
  get_element<HTMLButtonElement>('tab_label_rewards').textContent = copy.tab_rewards;
  get_element<HTMLButtonElement>('admin_mode_tab_button').textContent = copy.tab_admin;
  get_element<HTMLLabelElement>('label_step_pick_spot').textContent = copy.step_pick_spot;
  get_element<HTMLSpanElement>('label_step_what_to_see').textContent = copy.step_what_to_see;
  get_element<HTMLLabelElement>('label_step_note').textContent = copy.step_note_label;
  get_element<HTMLButtonElement>('create_recon_request_button').textContent = copy.request_button;
  get_element<HTMLHeadingElement>('scout_radar_heading').textContent = copy.scout_radar_title;
  get_element<HTMLSpanElement>('toggle_scout_duty_label').textContent = application_state.is_scout_on_duty
    ? copy.scout_on_duty
    : copy.scout_off_duty;
  get_element<HTMLButtonElement>('camera_guard_cancel_button').textContent = copy.guard_blocked_btn;
  const sign_out_label = document.getElementById('settings_sign_out_label');
  if (sign_out_label) {
    sign_out_label.textContent = copy.sign_out;
  }

  const zones_toggle_label = document.getElementById('mobile_zones_toggle_label');
  if (zones_toggle_label) {
    zones_toggle_label.textContent = copy.zones_button_label;
  }
  const legend_requestable_label = document.getElementById('legend_requestable_label');
  if (legend_requestable_label) {
    legend_requestable_label.textContent = copy.legend_requestable_label;
  }
  const legend_restricted_label = document.getElementById('legend_restricted_label');
  if (legend_restricted_label) {
    legend_restricted_label.textContent = copy.legend_restricted_label;
  }
  const legend_private_label = document.getElementById('legend_private_label');
  if (legend_private_label) {
    legend_private_label.textContent = copy.legend_private_label;
  }

  document.querySelectorAll<HTMLButtonElement>('#drawer_panel_requester .choice_pill[data-tag]').forEach((tag_button) => {
    const tag = tag_button.dataset.tag as ReconTag;
    const label_span = tag_button.querySelector<HTMLSpanElement>('.choice_pill_label');
    if (label_span) {
      label_span.textContent = get_tag_label(tag);
    } else {
      tag_button.textContent = get_tag_label(tag);
    }
  });
  window.requestAnimationFrame(position_segmented_thumb);
}

function position_segmented_thumb(): void {
  const active_tab = document.querySelector<HTMLButtonElement>('#primary_mode_tabs .segmented_tab_button.is_active');
  const thumb = get_element<HTMLDivElement>('segmented_active_thumb');
  if (!active_tab || active_tab.offsetWidth === 0) {
    return;
  }
  thumb.style.width = `${active_tab.offsetWidth}px`;
  thumb.style.transform = `translateX(${active_tab.offsetLeft - 4}px)`;
}

function set_workspace_panel_visibility(is_visible: boolean): void {
  application_state.is_workspace_panel_visible = is_visible;
  document.body.classList.toggle('is_panel_hidden', !is_visible);
  if (is_visible && window.innerWidth <= 860) {
    document.body.classList.remove('is_mobile_search_open');
    get_element<HTMLButtonElement>('mobile_search_toggle_button').setAttribute('aria-expanded', 'false');
    get_element<HTMLDivElement>('search_results_dropdown').hidden = true;
  }
  const toggle_button = get_element<HTMLButtonElement>('toggle_workspace_panel_button');
  const toggle_label = get_element<HTMLSpanElement>('toggle_workspace_panel_label');
  toggle_button.setAttribute('aria-expanded', String(is_visible));
  toggle_label.textContent = is_visible ? 'Hide' : 'Panel';
  if (is_visible) {
    window.requestAnimationFrame(position_segmented_thumb);
  }
}

function switch_active_workspace_tab(target_tab: WorkspaceTab): void {
  application_state.active_tab = target_tab;
  document.querySelectorAll<HTMLButtonElement>('#primary_mode_tabs .segmented_tab_button').forEach((tab_button) => {
    const is_current = tab_button.dataset.tab === target_tab;
    tab_button.classList.toggle('is_active', is_current);
    tab_button.setAttribute('aria-selected', String(is_current));
  });
  (['requester', 'scout', 'rewards', 'admin'] as const).forEach((panel_key) => {
    get_element<HTMLElement>(`drawer_panel_${panel_key}`).hidden = panel_key !== target_tab;
  });
  if (target_tab === 'scout') {
    clear_custom_pin_visuals();
    if (application_state.is_scout_on_duty) {
      void run_scout_radar_poll();
    }
  }
  render_map_and_spot_dropdown();
  set_workspace_panel_visibility(true);
  if (window.innerWidth <= 860 && mobile_sheet_controller?.get_snap_state() === 'peek') {
    mobile_sheet_controller.set_snap_state('half');
  }
  position_segmented_thumb();
}

function switch_reward_subtab(target: 'load' | 'egc' | 'topup' | 'history'): void {
  application_state.selected_reward_subtab = target;
  document.querySelectorAll<HTMLButtonElement>('[data-reward-subtab]').forEach((subtab_button) => {
    subtab_button.classList.toggle('is_active', subtab_button.dataset.rewardSubtab === target);
  });
  (['load', 'egc', 'topup', 'history'] as const).forEach((key) => {
    get_element<HTMLElement>(`reward_subpanel_${key}`).hidden = key !== target;
  });
  get_element<HTMLDivElement>('reward_mobile_wrapper').hidden = target !== 'load' && target !== 'egc';
}

const leaflet_map = L.map('metro_manila_leaflet_map', {
  zoomControl: true,
  minZoom: 6,
  maxZoom: 19,
  maxBounds: L.latLngBounds(PHILIPPINES_VIEWPORT_BOUNDS_PAIR[0], PHILIPPINES_VIEWPORT_BOUNDS_PAIR[1]),
  maxBoundsViscosity: 0.95,
}).setView([14.6042, 121.015], 12);

const MAPBOX_REQUIRED_ATTRIBUTION =
  '&copy; <a href="https://www.mapbox.com/about/maps/" target="_blank" rel="noopener noreferrer">Mapbox</a> &copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">OpenStreetMap</a> · <a href="https://www.mapbox.com/map-feedback/" target="_blank" rel="noopener noreferrer">Improve this map</a>';

let light_street_tile_layer: LeafletNamespace.TileLayer = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
  maxZoom: 19,
  attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">OpenStreetMap</a> contributors',
}).addTo(leaflet_map);

let dark_street_tile_layer: LeafletNamespace.TileLayer = light_street_tile_layer;

let satellite_tile_layer: LeafletNamespace.TileLayer = L.tileLayer(
  'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
  {
    maxZoom: 19,
    attribution: '&copy; Esri World Imagery',
  }
);

let has_upgraded_to_mapbox_tiles = false;

function upgrade_map_tiles_to_mapbox_if_configured(mapbox_token: string): void {
  const clean_token = mapbox_token.trim();
  if (clean_token === '' || has_upgraded_to_mapbox_tiles) {
    return;
  }

  has_upgraded_to_mapbox_tiles = true;
  application_state.mapbox_access_token = clean_token;

  const was_satellite = application_state.map_layer === 'satellite';
  if (leaflet_map.hasLayer(light_street_tile_layer)) {
    leaflet_map.removeLayer(light_street_tile_layer);
  }
  if (leaflet_map.hasLayer(dark_street_tile_layer)) {
    leaflet_map.removeLayer(dark_street_tile_layer);
  }
  if (leaflet_map.hasLayer(satellite_tile_layer)) {
    leaflet_map.removeLayer(satellite_tile_layer);
  }

  light_street_tile_layer = L.tileLayer(
    `https://api.mapbox.com/styles/v1/mapbox/streets-v12/tiles/512/{z}/{x}/{y}@2x?access_token=${encodeURIComponent(clean_token)}`,
    {
      maxZoom: 19,
      tileSize: 512,
      zoomOffset: -1,
      attribution: MAPBOX_REQUIRED_ATTRIBUTION,
    }
  );

  dark_street_tile_layer = L.tileLayer(
    `https://api.mapbox.com/styles/v1/mapbox/dark-v11/tiles/512/{z}/{x}/{y}@2x?access_token=${encodeURIComponent(clean_token)}`,
    {
      maxZoom: 19,
      tileSize: 512,
      zoomOffset: -1,
      attribution: MAPBOX_REQUIRED_ATTRIBUTION,
    }
  );

  satellite_tile_layer = L.tileLayer(
    `https://api.mapbox.com/styles/v1/mapbox/satellite-streets-v12/tiles/512/{z}/{x}/{y}@2x?access_token=${encodeURIComponent(clean_token)}`,
    {
      maxZoom: 19,
      tileSize: 512,
      zoomOffset: -1,
      attribution:
        '&copy; <a href="https://www.mapbox.com/about/maps/" target="_blank" rel="noopener noreferrer">Mapbox</a> &copy; Maxar · <a href="https://www.mapbox.com/map-feedback/" target="_blank" rel="noopener noreferrer">Improve this map</a>',
    }
  );

  set_active_map_layer(was_satellite ? 'satellite' : 'street', false);
}

// Mutually-exclusive whole-area zone panes:
// Inside zoneFillCompositePane (opacity 0.22–0.28), opaque Orange (Private) and Red (Restricted) fills
// completely replace the Green (Available) base wash underneath so zero green bleeds into unavailable zones.
const zone_fill_composite_pane = leaflet_map.createPane('zoneFillCompositePane');
zone_fill_composite_pane.style.zIndex = '340';
zone_fill_composite_pane.style.opacity = '0.22';
zone_fill_composite_pane.style.isolation = 'isolate';

const zone_base_green_pane = leaflet_map.createPane('zoneBaseGreenPane', zone_fill_composite_pane);
zone_base_green_pane.style.zIndex = '1';
zone_base_green_pane.style.pointerEvents = 'none';

const zone_vector_mask_pane = leaflet_map.createPane('zoneVectorMaskPane', zone_fill_composite_pane);
zone_vector_mask_pane.style.zIndex = '2';

const zone_box_fill_pane = leaflet_map.createPane('zoneBoxFillPane', zone_fill_composite_pane);
zone_box_fill_pane.style.zIndex = '3';
zone_box_fill_pane.style.pointerEvents = 'none';

const zone_border_and_click_pane = leaflet_map.createPane('zoneBorderAndClickPane');
zone_border_and_click_pane.style.zIndex = '380';

// Keep clickable spot and open-request pins above every zone layer and non-interactive geofence circle.
const spot_pins_pane = leaflet_map.createPane('spotPinsPane');
spot_pins_pane.style.zIndex = '460';

// Inverse maritime mask hides all foreign countries (Taiwan, China, Vietnam, Malaysia/Borneo, Indonesia)
// while keeping the full Philippine archipelago accessible to every user.
const philippines_workspace_mask_pane = leaflet_map.createPane('philippinesWorkspaceMaskPane');
philippines_workspace_mask_pane.style.zIndex = '370';
philippines_workspace_mask_pane.style.pointerEvents = 'none';

const foreign_countries_workspace_mask = L.polygon(
  [WORLD_OUTER_RING, PHILIPPINES_ARCHIPELAGO_WINDOW_RING],
  {
    pane: 'philippinesWorkspaceMaskPane',
    stroke: false,
    fill: true,
    fillColor: '#7ecff6',
    fillOpacity: 1,
    interactive: false,
  }
).addTo(leaflet_map);

// Whole-Philippines available base polygon inside zoneBaseGreenPane (masked out cleanly by water, private, and restricted areas).
L.polygon(PHILIPPINES_ARCHIPELAGO_WINDOW_RING, {
  pane: 'zoneBaseGreenPane',
  stroke: false,
  fill: true,
  fillColor: PALETTE_EMERALD,
  fillOpacity: 1,
  interactive: false,
}).addTo(leaflet_map);

const restricted_zone_fill_layer_group = L.layerGroup().addTo(leaflet_map);
const restricted_zone_layer_group = L.layerGroup().addTo(leaflet_map);
const marker_layer_group = L.layerGroup().addTo(leaflet_map);
let active_geofence_circle: LeafletNamespace.Circle | null = null;
let custom_pin_marker: LeafletNamespace.CircleMarker | null = null;
let dynamic_restricted_fill_box: LeafletNamespace.Rectangle | null = null;
let dynamic_restricted_box: LeafletNamespace.Rectangle | null = null;
let user_location_marker: LeafletNamespace.Marker | null = null;
let user_accuracy_circle: LeafletNamespace.Circle | null = null;
let scout_radar_ring: LeafletNamespace.Circle | null = null;
let active_route_polyline: LeafletNamespace.Polyline | null = null;

function get_water_mask_fill_color(): string {
  if (application_state.map_layer === 'satellite') {
    return '#0d263d';
  }
  if (!has_upgraded_to_mapbox_tiles) {
    return application_state.theme_mode === 'dark' ? '#1e2429' : '#b7d4df';
  }
  return application_state.theme_mode === 'dark' ? '#1f1f1f' : '#7ecff6';
}

function refresh_whole_area_zone_appearance(): void {
  if (application_state.map_layer === 'satellite') {
    zone_fill_composite_pane.style.opacity = '0.24';
  } else if (application_state.theme_mode === 'dark') {
    zone_fill_composite_pane.style.opacity = '0.28';
  } else {
    zone_fill_composite_pane.style.opacity = '0.22';
  }
  foreign_countries_workspace_mask.setStyle({
    fillColor: get_water_mask_fill_color(),
  });
  const redrawable_vector_layer = whole_map_zone_vector_layer as unknown as { redraw?: () => void } | null;
  redrawable_vector_layer?.redraw?.();
}

function calculate_straight_distance_meters(
  lat_one: number,
  lng_one: number,
  lat_two: number,
  lng_two: number
): number {
  const earth_radius = 6371000;
  const delta_lat = ((lat_two - lat_one) * Math.PI) / 180;
  const delta_lng = ((lng_two - lng_one) * Math.PI) / 180;
  const haversine =
    Math.sin(delta_lat / 2) * Math.sin(delta_lat / 2) +
    Math.cos((lat_one * Math.PI) / 180) *
      Math.cos((lat_two * Math.PI) / 180) *
      Math.sin(delta_lng / 2) *
      Math.sin(delta_lng / 2);
  return earth_radius * 2 * Math.atan2(Math.sqrt(haversine), Math.sqrt(1 - haversine));
}

function update_user_location_on_map(gps_fix: GpsCoordinateFix | null, should_center = false): void {
  if (user_location_marker) {
    leaflet_map.removeLayer(user_location_marker);
    user_location_marker = null;
  }
  if (user_accuracy_circle) {
    leaflet_map.removeLayer(user_accuracy_circle);
    user_accuracy_circle = null;
  }
  if (scout_radar_ring) {
    leaflet_map.removeLayer(scout_radar_ring);
    scout_radar_ring = null;
  }
  if (!gps_fix) {
    return;
  }

  // Users outside the Philippines can still view and request on the PH map without panning away to foreign countries.
  if (!is_coordinate_inside_philippines_archipelago(gps_fix.latitude, gps_fix.longitude)) {
    if (should_center) {
      show_sonner_toast('Your GPS is outside the Philippines — staying on the Philippine map.');
    }
    return;
  }

  user_accuracy_circle = L.circle([gps_fix.latitude, gps_fix.longitude], {
    radius: Math.max(18, Math.min(gps_fix.accuracy_meters, 200)),
    color: PALETTE_EMERALD,
    weight: 1.5,
    fillColor: PALETTE_EMERALD,
    fillOpacity: 0.12,
    interactive: false,
  }).addTo(leaflet_map);

  const location_dot_icon = L.divIcon({
    className: 'you_are_here_marker',
    html: '<span class="you_are_here_pulse"></span><span class="you_are_here_core"></span>',
    iconSize: [18, 18],
    iconAnchor: [9, 9],
  });

  user_location_marker = L.marker([gps_fix.latitude, gps_fix.longitude], {
    icon: location_dot_icon,
    zIndexOffset: 900,
    interactive: false,
  }).addTo(leaflet_map);

  if (application_state.is_scout_on_duty) {
    scout_radar_ring = L.circle([gps_fix.latitude, gps_fix.longitude], {
      radius: 500,
      color: PALETTE_EMERALD,
      weight: 1.5,
      dashArray: '5 5',
      fillColor: PALETTE_EMERALD,
      fillOpacity: 0.06,
      interactive: false,
    }).addTo(leaflet_map);
  }

  if (should_center) {
    leaflet_map.setView([gps_fix.latitude, gps_fix.longitude], Math.max(leaflet_map.getZoom(), 15));
  }
}

function clear_scout_route_on_map(): void {
  if (active_route_polyline) {
    leaflet_map.removeLayer(active_route_polyline);
    active_route_polyline = null;
  }
  get_element<HTMLDivElement>('scout_route_card').hidden = true;
}

async function show_scout_directions_to_spot(
  destination_lat: number,
  destination_lng: number,
  destination_name: string
): Promise<void> {
  clear_scout_route_on_map();

  let origin_fix: GpsCoordinateFix;
  try {
    origin_fix = await get_fresh_gps_fix();
    update_user_location_on_map(origin_fix, false);
  } catch (error) {
    show_sonner_toast(error instanceof Error ? error.message : 'Enable GPS to see directions.', true);
    return;
  }

  const route_card = get_element<HTMLDivElement>('scout_route_card');
  const route_title = get_element<HTMLElement>('scout_route_title');
  const route_summary = get_element<HTMLParagraphElement>('scout_route_summary');
  const route_next_step = get_element<HTMLParagraphElement>('scout_route_next_step');
  const google_maps_link = get_element<HTMLAnchorElement>('scout_route_google_maps_link');

  route_title.textContent = `Directions to ${destination_name}`;
  route_summary.textContent = 'Finding walking route...';
  route_next_step.textContent = '';
  google_maps_link.href = `https://www.google.com/maps/dir/?api=1&origin=${origin_fix.latitude},${origin_fix.longitude}&destination=${destination_lat},${destination_lng}&travelmode=walking`;
  route_card.hidden = false;

  const fallback_meters = Math.round(
    calculate_straight_distance_meters(origin_fix.latitude, origin_fix.longitude, destination_lat, destination_lng)
  );
  const fallback_minutes = Math.max(1, Math.round(fallback_meters / 80));

  try {
    const osrm_url =
      `https://router.project-osrm.org/route/v1/foot/${origin_fix.longitude},${origin_fix.latitude};` +
      `${destination_lng},${destination_lat}?overview=full&geometries=geojson&steps=true`;
    const response = await fetch(osrm_url);
    if (!response.ok) {
      throw new Error('OSRM unavailable');
    }
    const route_json = (await response.json()) as {
      routes?: Array<{
        distance: number;
        duration: number;
        geometry: { coordinates: Array<[number, number]> };
        legs?: Array<{ steps?: Array<{ name?: string; maneuver?: { modifier?: string } }> }>;
      }>;
    };
    const best_route = route_json.routes?.[0];
    if (!best_route || !best_route.geometry?.coordinates?.length) {
      throw new Error('No walking path');
    }

    const lat_lng_path: Array<[number, number]> = best_route.geometry.coordinates.map(([lng, lat]) => [lat, lng]);
    active_route_polyline = L.polyline(lat_lng_path, {
      color: PALETTE_EMERALD,
      weight: 4.5,
      opacity: 0.92,
      lineCap: 'round',
      lineJoin: 'round',
    }).addTo(leaflet_map);

    const route_meters = Math.round(best_route.distance);
    const route_minutes = Math.max(1, Math.round(best_route.duration / 60));
    const distance_label = route_meters >= 1000 ? `${(route_meters / 1000).toFixed(1)} km` : `${route_meters}m`;
    route_summary.textContent = `${distance_label}, about ${route_minutes} min walk`;

    const first_step = best_route.legs?.[0]?.steps?.[0];
    const road_name = first_step?.name ? ` along ${first_step.name}` : '';
    const turn_dir = first_step?.maneuver?.modifier ? ` ${first_step.maneuver.modifier}` : '';
    route_next_step.textContent = `Head${turn_dir}${road_name} toward the pin.`;
    leaflet_map.fitBounds(active_route_polyline.getBounds(), { padding: [70, 70], maxZoom: 17 });
  } catch {
    active_route_polyline = L.polyline(
      [
        [origin_fix.latitude, origin_fix.longitude],
        [destination_lat, destination_lng],
      ],
      {
        color: PALETTE_EMERALD,
        weight: 3.5,
        dashArray: '8 6',
        opacity: 0.88,
      }
    ).addTo(leaflet_map);

    const distance_label = fallback_meters >= 1000 ? `${(fallback_meters / 1000).toFixed(1)} km` : `${fallback_meters}m`;
    route_summary.textContent = `${distance_label} straight line, about ${fallback_minutes} min walk`;
    route_next_step.textContent = 'Follow the dashed emerald guide line or tap Open in Google Maps.';
    leaflet_map.fitBounds(active_route_polyline.getBounds(), { padding: [70, 70], maxZoom: 17 });
  }
}

function set_active_map_layer(layer_mode: PreferredMapLayer, should_persist = false): void {
  application_state.map_layer = layer_mode;
  if (should_persist) {
    save_map_layer(layer_mode);
  }

  const map_element = get_element<HTMLDivElement>('metro_manila_leaflet_map');
  const active_street_layer =
    application_state.theme_mode === 'dark' ? dark_street_tile_layer : light_street_tile_layer;
  const inactive_street_layer =
    application_state.theme_mode === 'dark' ? light_street_tile_layer : dark_street_tile_layer;

  if (layer_mode === 'satellite') {
    if (leaflet_map.hasLayer(light_street_tile_layer)) {
      leaflet_map.removeLayer(light_street_tile_layer);
    }
    if (leaflet_map.hasLayer(dark_street_tile_layer)) {
      leaflet_map.removeLayer(dark_street_tile_layer);
    }
    if (!leaflet_map.hasLayer(satellite_tile_layer)) {
      satellite_tile_layer.addTo(leaflet_map);
    }
    map_element.classList.remove('is_street_layer', 'is_osm_fallback');
    map_element.classList.add('is_satellite_mode');
  } else {
    if (leaflet_map.hasLayer(satellite_tile_layer)) {
      leaflet_map.removeLayer(satellite_tile_layer);
    }
    if (inactive_street_layer !== active_street_layer && leaflet_map.hasLayer(inactive_street_layer)) {
      leaflet_map.removeLayer(inactive_street_layer);
    }
    if (!leaflet_map.hasLayer(active_street_layer)) {
      active_street_layer.addTo(leaflet_map);
    }
    map_element.classList.remove('is_satellite_mode');
    map_element.classList.add('is_street_layer');
    map_element.classList.toggle('is_osm_fallback', !has_upgraded_to_mapbox_tiles);
  }

  document.querySelectorAll<HTMLButtonElement>('[data-map-layer]').forEach((layer_button) => {
    layer_button.classList.toggle('is_active', layer_button.dataset.mapLayer === layer_mode);
  });
  document.querySelectorAll<HTMLButtonElement>('[data-settings-map-layer]').forEach((settings_button) => {
    settings_button.classList.toggle('is_active', settings_button.dataset.settingsMapLayer === layer_mode);
  });
  refresh_whole_area_zone_appearance();
}

function clear_dynamic_restricted_box(): void {
  if (dynamic_restricted_fill_box) {
    leaflet_map.removeLayer(dynamic_restricted_fill_box);
    dynamic_restricted_fill_box = null;
  }
  if (dynamic_restricted_box) {
    leaflet_map.removeLayer(dynamic_restricted_box);
    dynamic_restricted_box = null;
  }
}

function clear_selection_for_blocked_zone(): void {
  clear_custom_pin_visuals();
  application_state.selected_poi_id = null;
  application_state.is_verifying_custom_pin = false;
  if (active_geofence_circle) {
    leaflet_map.removeLayer(active_geofence_circle);
    active_geofence_circle = null;
  }
  get_element<HTMLSelectElement>('spot_dropdown_select').value = '';
  render_selected_spot_details();
}

const ZONE_BORDER_SNAP_MARGIN_DEGREES = 0.00008;

function find_blocking_zone_for_coordinate(latitude: number, longitude: number): RestrictedZoneBox | null {
  let matched_private_zone: RestrictedZoneBox | null = null;
  for (const zone of application_state.restricted_zones) {
    const [south, north, west, east] = zone.bounds;
    if (
      latitude >= south - ZONE_BORDER_SNAP_MARGIN_DEGREES &&
      latitude <= north + ZONE_BORDER_SNAP_MARGIN_DEGREES &&
      longitude >= west - ZONE_BORDER_SNAP_MARGIN_DEGREES &&
      longitude <= east + ZONE_BORDER_SNAP_MARGIN_DEGREES
    ) {
      if (zone.zone_kind === 'restricted') {
        return zone;
      }
      matched_private_zone = zone;
    }
  }
  return matched_private_zone;
}

function open_blocked_zone_popup_at_point(
  latitude: number,
  longitude: number,
  zone_kind: RestrictedZoneKind,
  zone_label: string,
  reason_text: string
): void {
  const is_private = zone_kind === 'private';
  L.popup({ maxWidth: 280 })
    .setLatLng([latitude, longitude])
    .setContent(
      `<div class="map_popup_card">
        <div>
          <span class="status_badge ${is_private ? 'is_private_zone' : 'is_danger'}">${
            is_private ? 'Private Location' : 'Restricted Area (High Risk)'
          }</span>
          <h3 class="map_popup_title" style="margin-top:6px;">${escape_html(zone_label)}</h3>
          <p class="map_popup_subtitle">${escape_html(reason_text)}</p>
        </div>
        <p class="whisper_note">${
          is_private
            ? 'Private residential areas cannot be requested. Tap a green public road or commercial area instead.'
            : 'Requests are blocked inside high-risk restricted zones. Tap a green public street outside this area.'
        }</p>
      </div>`
    )
    .openOn(leaflet_map);
}

function render_restricted_zone_boxes(): void {
  const next_signature = application_state.restricted_zones
    .map((zone) => `${zone.zone_kind}:${zone.label}:${zone.bounds.join(',')}`)
    .join('|');
  if (next_signature === last_restricted_zones_signature) {
    return;
  }
  last_restricted_zones_signature = next_signature;
  restricted_zone_fill_layer_group.clearLayers();
  restricted_zone_layer_group.clearLayers();

  // Render Private (Orange) boxes first and High-Risk Restricted (Red) boxes second so Red always wins overlaps.
  const ordered_zones = [...application_state.restricted_zones].sort((first_zone, second_zone) => {
    const first_rank = first_zone.zone_kind === 'private' ? 0 : 1;
    const second_rank = second_zone.zone_kind === 'private' ? 0 : 1;
    return first_rank - second_rank;
  });

  ordered_zones.forEach((zone) => {
    const [south, north, west, east] = zone.bounds;
    const is_private = zone.zone_kind === 'private';
    const zone_color = is_private ? PALETTE_ZONE_PRIVATE_ORANGE : PALETTE_ZONE_RESTRICTED_RED;
    const rectangle_bounds: [[number, number], [number, number]] = [
      [south, west],
      [north, east],
    ];

    // 1. Opaque replacement fill inside zoneBoxFillPane completely erases Green underneath.
    L.rectangle(rectangle_bounds, {
      pane: 'zoneBoxFillPane',
      stroke: false,
      fill: true,
      fillColor: zone_color,
      fillOpacity: 1,
      interactive: false,
    }).addTo(restricted_zone_fill_layer_group);

    // 2. Slim crisp border + click-blocking hit layer on zoneBorderAndClickPane above all fills.
    const zone_box = L.rectangle(rectangle_bounds, {
      pane: 'zoneBorderAndClickPane',
      color: zone_color,
      weight: is_private ? 0.85 : 0.95,
      opacity: is_private ? 0.82 : 0.9,
      dashArray: is_private ? '4 4' : undefined,
      fill: true,
      fillColor: zone_color,
      fillOpacity: is_private ? 0.04 : 0.08,
    });
    zone_box.bindTooltip(
      `${is_private ? 'Private (Orange)' : 'High-Risk Restricted (Red)'}: ${escape_html(zone.label)}`,
      {
        sticky: true,
        direction: 'top',
      }
    );
    zone_box.on('click', (event: LeafletNamespace.LeafletMouseEvent) => {
      L.DomEvent.stopPropagation(event);
      clear_selection_for_blocked_zone();
      open_blocked_zone_popup_at_point(
        event.latlng.lat,
        event.latlng.lng,
        zone.zone_kind ?? 'restricted',
        zone.label,
        zone.reason
      );
      show_sonner_toast(
        `${zone.label} is a ${is_private ? 'private residential location' : 'high-risk restricted area'}.`,
        true
      );
    });
    zone_box.addTo(restricted_zone_layer_group);
  });
}

function show_dynamic_restricted_zone_box(
  bounds: [number, number, number, number],
  zone_label: string,
  error_reason: string,
  zone_kind: RestrictedZoneKind = 'restricted'
): void {
  clear_dynamic_restricted_box();
  const [south, north, west, east] = bounds;
  const is_private = zone_kind === 'private';
  const zone_color = is_private ? PALETTE_ZONE_PRIVATE_ORANGE : PALETTE_ZONE_RESTRICTED_RED;
  const rectangle_bounds: [[number, number], [number, number]] = [
    [south, west],
    [north, east],
  ];

  dynamic_restricted_fill_box = L.rectangle(rectangle_bounds, {
    pane: 'zoneBoxFillPane',
    stroke: false,
    fill: true,
    fillColor: zone_color,
    fillOpacity: 1,
    interactive: false,
  }).addTo(leaflet_map);

  dynamic_restricted_box = L.rectangle(rectangle_bounds, {
    pane: 'zoneBorderAndClickPane',
    color: zone_color,
    weight: is_private ? 0.85 : 0.95,
    opacity: 0.9,
    dashArray: is_private ? '4 4' : undefined,
    fill: true,
    fillColor: zone_color,
    fillOpacity: is_private ? 0.05 : 0.09,
  })
    .bindTooltip(
      `${is_private ? 'Private' : 'Restricted (High Risk)'}: ${escape_html(zone_label)}`,
      {
        sticky: true,
        direction: 'top',
      }
    )
    .addTo(leaflet_map);

  dynamic_restricted_box.on('click', (event: LeafletNamespace.LeafletMouseEvent) => {
    L.DomEvent.stopPropagation(event);
    clear_selection_for_blocked_zone();
    open_blocked_zone_popup_at_point(event.latlng.lat, event.latlng.lng, zone_kind, zone_label, error_reason);
    show_sonner_toast(error_reason, true);
  });

  const box_center = dynamic_restricted_box.getBounds().getCenter();
  open_blocked_zone_popup_at_point(box_center.lat, box_center.lng, zone_kind, zone_label, error_reason);
}

function clear_custom_pin_visuals(): void {
  if (custom_pin_marker) {
    leaflet_map.removeLayer(custom_pin_marker);
    custom_pin_marker = null;
  }
  application_state.custom_pinned_location = null;
}

async function pin_custom_public_location(latitude: number, longitude: number, should_fly_map = false): Promise<void> {
  if (!is_coordinate_inside_philippines_archipelago(latitude, longitude)) {
    clear_selection_for_blocked_zone();
    show_sonner_toast('Only locations inside the Philippines can be requested.', true);
    return;
  }

  // Never allow pinning or requesting inside any known or AI-discovered restricted/private zone box.
  const blocking_zone = find_blocking_zone_for_coordinate(latitude, longitude);
  if (blocking_zone) {
    clear_selection_for_blocked_zone();
    if (should_fly_map) {
      leaflet_map.setView([latitude, longitude], Math.max(leaflet_map.getZoom(), 16));
    }
    open_blocked_zone_popup_at_point(
      latitude,
      longitude,
      blocking_zone.zone_kind ?? 'restricted',
      blocking_zone.label,
      blocking_zone.reason
    );
    show_sonner_toast(
      `${blocking_zone.label} is a ${blocking_zone.zone_kind === 'private' ? 'private location' : 'high-risk restricted area'}. Tap a green public road instead.`,
      true
    );
    return;
  }

  if (active_pin_abort_controller) {
    active_pin_abort_controller.abort();
  }
  const pin_abort_controller = new AbortController();
  active_pin_abort_controller = pin_abort_controller;
  const current_pin_sequence = ++latest_custom_pin_sequence;

  clear_dynamic_restricted_box();
  application_state.selected_poi_id = null;
  application_state.is_verifying_custom_pin = true;
  if (should_fly_map) {
    leaflet_map.setView([latitude, longitude], Math.max(leaflet_map.getZoom(), 16));
  }

  if (custom_pin_marker) {
    leaflet_map.removeLayer(custom_pin_marker);
  }
  if (active_geofence_circle) {
    leaflet_map.removeLayer(active_geofence_circle);
  }

  custom_pin_marker = L.circleMarker([latitude, longitude], {
    pane: 'spotPinsPane',
    radius: 9,
    color: PALETTE_WHITE,
    weight: 2,
    fillColor: PALETTE_EMERALD,
    fillOpacity: 1,
  }).addTo(leaflet_map);

  active_geofence_circle = L.circle([latitude, longitude], {
    radius: 300,
    color: PALETTE_EMERALD,
    weight: 1,
    dashArray: '4 4',
    fillColor: PALETTE_EMERALD,
    fillOpacity: 0.08,
    interactive: false,
  }).addTo(leaflet_map);

  render_selected_spot_details();

  try {
    const verified = await resolve_and_validate_custom_pin(latitude, longitude, pin_abort_controller.signal);
    if (current_pin_sequence !== latest_custom_pin_sequence) {
      return;
    }
    application_state.is_verifying_custom_pin = false;

    if (!verified.allowed) {
      clear_custom_pin_visuals();
      if (active_geofence_circle) {
        leaflet_map.removeLayer(active_geofence_circle);
        active_geofence_circle = null;
      }
      if (verified.restricted_zone_bounds) {
        const discovered_label =
          verified.restricted_zone_label ??
          (verified.restricted_zone_kind === 'private' ? 'Private Location' : 'Restricted Site');
        show_dynamic_restricted_zone_box(
          verified.restricted_zone_bounds,
          discovered_label,
          verified.error,
          verified.restricted_zone_kind
        );
        const already_exists = application_state.restricted_zones.some((zone) => zone.label === discovered_label);
        if (!already_exists) {
          application_state.restricted_zones.push({
            zone_id: `live_ai_${Date.now()}`,
            zone_kind: verified.restricted_zone_kind,
            label: discovered_label,
            reason: verified.error,
            bounds: verified.restricted_zone_bounds,
          });
          render_restricted_zone_boxes();
        }
      }
      render_selected_spot_details();
      show_sonner_toast(verified.error, true);
      return;
    }

    application_state.custom_pinned_location = {
      latitude: verified.latitude,
      longitude: verified.longitude,
      location_name: verified.location_name,
      district_label: verified.district_label,
      exterior_vantage_note: verified.exterior_vantage_note,
      verified_by: verified.verified_by,
      ai_reason: verified.ai_reason,
    };

    get_element<HTMLInputElement>('suggest_spot_name_input').value = verified.location_name;
    get_element<HTMLInputElement>('suggest_spot_district_input').value = verified.district_label;
    get_element<HTMLInputElement>('suggest_spot_vantage_input').value = verified.exterior_vantage_note;
    get_element<HTMLInputElement>('suggest_spot_lat_input').value = String(verified.latitude);
    get_element<HTMLInputElement>('suggest_spot_lng_input').value = String(verified.longitude);

    get_element<HTMLSelectElement>('spot_dropdown_select').value = '';
    render_selected_spot_details();
    switch_active_workspace_tab('requester');
  } catch (error) {
    if (current_pin_sequence !== latest_custom_pin_sequence) {
      return;
    }
    if (error instanceof DOMException && error.name === 'AbortError') {
      return;
    }
    application_state.is_verifying_custom_pin = false;
    clear_custom_pin_visuals();
    if (active_geofence_circle) {
      leaflet_map.removeLayer(active_geofence_circle);
      active_geofence_circle = null;
    }
    render_selected_spot_details();
    show_sonner_toast(error instanceof Error ? error.message : 'That pin cannot be used.', true);
  }
}

function focus_and_open_spot_on_map(point_of_interest_id: number, latitude: number, longitude: number): void {
  select_point_of_interest(point_of_interest_id, false);
  leaflet_map.setView([latitude, longitude], Math.max(leaflet_map.getZoom(), 15));
  const matched_marker = spot_markers_by_poi_id.get(point_of_interest_id);
  if (matched_marker) {
    matched_marker.openPopup();
  }
}

leaflet_map.on('click', (click_event: LeafletNamespace.LeafletMouseEvent) => {
  if (!application_state.authenticated) {
    return;
  }
  if (application_state.active_tab === 'scout') {
    if (application_state.user?.is_admin) {
      const spots_with_open_requests = application_state.points_of_interest.filter(
        (spot) => spot.open_request_count > 0
      );
      if (spots_with_open_requests.length === 0) {
        show_sonner_toast('No open requests anywhere in the Philippines right now.');
        return;
      }
      let nearest_open_spot = spots_with_open_requests[0];
      let shortest_distance = calculate_straight_distance_meters(
        click_event.latlng.lat,
        click_event.latlng.lng,
        nearest_open_spot.latitude,
        nearest_open_spot.longitude
      );
      for (const candidate_spot of spots_with_open_requests.slice(1)) {
        const candidate_distance = calculate_straight_distance_meters(
          click_event.latlng.lat,
          click_event.latlng.lng,
          candidate_spot.latitude,
          candidate_spot.longitude
        );
        if (candidate_distance < shortest_distance) {
          shortest_distance = candidate_distance;
          nearest_open_spot = candidate_spot;
        }
      }
      focus_and_open_spot_on_map(
        nearest_open_spot.point_of_interest_id,
        nearest_open_spot.latitude,
        nearest_open_spot.longitude
      );
      return;
    }
    show_sonner_toast('In Scout mode, tap an emerald map pin to view and claim open tasks.');
    return;
  }
  void pin_custom_public_location(click_event.latlng.lat, click_event.latlng.lng, false);
});

const RESTRICTED_LANDUSE_CLASSES = new Set([
  'military',
  'hospital',
  'school',
  'university',
  'college',
  'kindergarten',
  'prison',
]);
const PRIVATE_LANDUSE_CLASSES = new Set(['residential', 'suburb', 'quarter', 'neighbourhood']);
const RESTRICTED_AEROWAY_CLASSES = new Set(['aerodrome', 'runway', 'apron', 'taxiway', 'helipad']);
const HIDDEN_VECTOR_STYLE = { fill: false, stroke: false, opacity: 0, fillOpacity: 0, weight: 0 };

let whole_map_zone_vector_layer: LeafletNamespace.Layer | null = null;

async function initialize_whole_map_restricted_vector_layer(): Promise<void> {
  if (whole_map_zone_vector_layer) {
    return;
  }

  const leaflet_any = L as unknown as {
    DomEvent: Record<string, unknown>;
    vectorGrid?: {
      protobuf: (url: string, options: Record<string, unknown>) => LeafletNamespace.Layer;
    };
  };
  if (!leaflet_any.vectorGrid?.protobuf) {
    return;
  }

  if (typeof leaflet_any.DomEvent.fakeStop !== 'function') {
    leaflet_any.DomEvent.fakeStop = leaflet_any.DomEvent._fakeStop ?? (() => true);
  }

  try {
    const tilejson_response = await fetch('https://tiles.openfreemap.org/planet');
    if (!tilejson_response.ok) {
      return;
    }
    const tilejson = (await tilejson_response.json()) as { tiles?: string[]; maxzoom?: number };
    const pbf_url_template = tilejson.tiles?.[0];
    if (!pbf_url_template) {
      return;
    }

    const empty_layer_style: never[] = [];
    const vector_layer = leaflet_any.vectorGrid.protobuf(pbf_url_template, {
      pane: 'zoneVectorMaskPane',
      interactive: true,
      minZoom: 12,
      maxNativeZoom: tilejson.maxzoom ?? 14,
      maxZoom: 19,
      vectorTileLayerStyles: {
        // Mask out oceans, bays, lakes, and rivers so green availability applies strictly to land.
        water: () => ({
          fill: true,
          fillColor: get_water_mask_fill_color(),
          fillOpacity: 1,
          stroke: false,
        }),
        // Whole-area opaque fills inside zoneFillCompositePane completely replace Green underneath (no green bleed).
        landuse: (properties: Record<string, unknown>) => {
          const land_class = String(properties.class ?? '');
          if (RESTRICTED_LANDUSE_CLASSES.has(land_class)) {
            return {
              fill: true,
              fillColor: PALETTE_ZONE_RESTRICTED_RED,
              fillOpacity: 1,
              stroke: true,
              color: PALETTE_ZONE_RESTRICTED_RED,
              weight: 0.85,
              opacity: 1,
            };
          }
          if (PRIVATE_LANDUSE_CLASSES.has(land_class)) {
            return {
              fill: true,
              fillColor: PALETTE_ZONE_PRIVATE_ORANGE,
              fillOpacity: 1,
              stroke: true,
              color: PALETTE_ZONE_PRIVATE_ORANGE,
              weight: 0.75,
              opacity: 1,
            };
          }
          return HIDDEN_VECTOR_STYLE;
        },
        aeroway: (properties: Record<string, unknown>) => {
          const aero_class = String(properties.class ?? '');
          if (RESTRICTED_AEROWAY_CLASSES.has(aero_class)) {
            return {
              fill: true,
              fillColor: PALETTE_ZONE_RESTRICTED_RED,
              fillOpacity: 1,
              stroke: true,
              color: PALETTE_ZONE_RESTRICTED_RED,
              weight: 0.85,
              opacity: 1,
            };
          }
          return HIDDEN_VECTOR_STYLE;
        },
        // Never draw green road-tracing lines; only mark private-access roads in slim Orange.
        transportation: (properties: Record<string, unknown>, zoom: number) => {
          const access = String(properties.access ?? '');
          if (access === 'private' || access === 'no') {
            return {
              stroke: true,
              color: PALETTE_ZONE_PRIVATE_ORANGE,
              weight: zoom >= 15 ? 1.5 : 1.0,
              opacity: 1,
              fill: false,
            };
          }
          return HIDDEN_VECTOR_STYLE;
        },
        aerodrome_label: empty_layer_style,
        boundary: empty_layer_style,
        building: empty_layer_style,
        housenumber: empty_layer_style,
        landcover: empty_layer_style,
        mountain_peak: empty_layer_style,
        park: empty_layer_style,
        place: empty_layer_style,
        poi: empty_layer_style,
        transportation_name: empty_layer_style,
        water_name: empty_layer_style,
        waterway: empty_layer_style,
      },
    });

    // Block clicks directly on shaded Red (Restricted), Orange (Private), or Water vector areas immediately.
    vector_layer.on('click', (vector_click_event: LeafletNamespace.LeafletMouseEvent) => {
      if (!application_state.authenticated) {
        return;
      }
      const clicked_layer = (vector_click_event as unknown as { layer?: { properties?: Record<string, unknown> } }).layer;
      const feature_props = clicked_layer?.properties ?? {};
      const feature_class = String(feature_props.class ?? '');
      const feature_access = String(feature_props.access ?? '');

      if (feature_class === 'ocean' || feature_class === 'sea' || feature_class === 'lake' || feature_class === 'river' || feature_class === 'bay') {
        L.DomEvent.stopPropagation(vector_click_event);
        clear_selection_for_blocked_zone();
        show_sonner_toast('Water area cannot be requested. Tap a green land area instead.', true);
        return;
      }

      const is_red_restricted_click =
        RESTRICTED_LANDUSE_CLASSES.has(feature_class) || RESTRICTED_AEROWAY_CLASSES.has(feature_class);
      const is_orange_private_click =
        PRIVATE_LANDUSE_CLASSES.has(feature_class) || feature_access === 'private' || feature_access === 'no';

      if (is_red_restricted_click || is_orange_private_click) {
        L.DomEvent.stopPropagation(vector_click_event);
        clear_selection_for_blocked_zone();
        const zone_kind: RestrictedZoneKind = is_red_restricted_click ? 'restricted' : 'private';
        const readable_class = feature_class
          ? feature_class.charAt(0).toUpperCase() + feature_class.slice(1).replace(/_/g, ' ')
          : is_red_restricted_click
          ? 'Restricted Site'
          : 'Private Residential Area';
        const reason_text = is_red_restricted_click
          ? `${readable_class} area is unavailable for requests. Tap a green available area instead.`
          : `${readable_class} is a private residential area. Tap a green available area instead.`;
        open_blocked_zone_popup_at_point(
          vector_click_event.latlng.lat,
          vector_click_event.latlng.lng,
          zone_kind,
          readable_class,
          reason_text
        );
        show_sonner_toast(reason_text, true);
      }
    });

    whole_map_zone_vector_layer = vector_layer;
    whole_map_zone_vector_layer.addTo(leaflet_map);
  } catch {
    // Preset restricted/private boxes remain active if vector CDN is unreachable.
  }
}

function get_filtered_points_of_interest(): ApprovedPointOfInterest[] {
  return application_state.points_of_interest.filter((spot) => {
    return (
      application_state.selected_district === 'All' || spot.district_label === application_state.selected_district
    );
  });
}

function select_point_of_interest(point_of_interest_id: number, should_pan_map = false): void {
  clear_custom_pin_visuals();
  application_state.selected_poi_id = point_of_interest_id;
  const selected_spot = application_state.points_of_interest.find(
    (spot) => spot.point_of_interest_id === point_of_interest_id
  );
  if (selected_spot && should_pan_map) {
    leaflet_map.setView([selected_spot.latitude, selected_spot.longitude], Math.max(leaflet_map.getZoom(), 15));
  }
  render_map_and_spot_dropdown();
  render_selected_spot_details();
}

function render_district_pills(): void {
  const district_bar = get_element<HTMLDivElement>('district_chip_strip');
  if (application_state.points_of_interest.length === 0) {
    district_bar.hidden = true;
    district_bar.innerHTML = '';
    return;
  }
  district_bar.hidden = false;
  const unique_districts = Array.from(new Set(application_state.points_of_interest.map((spot) => spot.district_label)));
  const all_districts = ['All', ...unique_districts.slice(0, 7)];
  district_bar.innerHTML = all_districts
    .map(
      (district_name) => `
        <button type="button" class="district_pill ${
          application_state.selected_district === district_name ? 'is_active' : ''
        }" data-district-filter="${escape_html(district_name)}">
          ${escape_html(district_name)}
        </button>
      `
    )
    .join('');
}

function render_starred_spots_strip(): void {
  const strip = get_element<HTMLDivElement>('starred_spots_strip');
  const starred_spots = application_state.starred_spot_ids
    .map((id) => application_state.points_of_interest.find((spot) => spot.point_of_interest_id === id))
    .filter((spot): spot is ApprovedPointOfInterest => Boolean(spot));

  if (starred_spots.length === 0) {
    strip.hidden = true;
    strip.innerHTML = '';
    return;
  }

  strip.hidden = false;
  strip.innerHTML = starred_spots
    .map(
      (spot) => `
        <button type="button" class="starred_spot_chip" data-starred-select-id="${spot.point_of_interest_id}">
          ★ ${escape_html(spot.location_name)}
        </button>
      `
    )
    .join('');
}

function build_spot_popup_html(spot: ApprovedPointOfInterest): string {
  const open_tasks = spot.open_requests ?? [];
  const is_scout_mode = application_state.active_tab === 'scout';

  const sighting_html = spot.latest_sighting
    ? `<div class="requester_note_callout">Last sighting (${escape_html(
        format_minutes_ago(spot.latest_sighting.submitted_at)
      )}): ${escape_html(spot.latest_sighting.scout_quick_verdict)}</div>`
    : '';

  const tasks_section_html =
    open_tasks.length === 0
      ? '<p class="map_popup_subtitle">No open tasks at this spot right now.</p>'
      : `<div class="map_popup_task_list">
          ${open_tasks
            .map(
              (task) => `
                <div class="map_popup_task_row">
                  <div class="map_popup_task_meta">
                    <strong>${escape_html(get_tag_label(task.recon_tag))} (+${task.scout_reward_points} pts)</strong>
                    <span>${escape_html(format_remaining_minutes(task.request_expires_at))}${
                task.requester_note ? ` — "${escape_html(task.requester_note)}"` : ''
              }</span>
                  </div>
                  ${
                    task.is_own_request
                      ? '<span class="status_badge">Your request</span>'
                      : `<button type="button" class="map_popup_claim_btn" data-claim-id="${task.recon_request_id}" data-claim-lat="${spot.latitude}" data-claim-lng="${spot.longitude}">Claim</button>`
                  }
                </div>
              `
            )
            .join('')}
        </div>`;

  const scout_summary =
    spot.nearby_scout_count > 0
      ? `${spot.nearby_scout_count} scout nearby, ${open_tasks.length} open task(s)`
      : `0 scouts nearby, ${open_tasks.length} open task(s)`;

  const bottom_action_html = is_scout_mode
    ? `<button type="button" class="map_popup_request_btn" data-route-lat="${spot.latitude}" data-route-lng="${spot.longitude}" data-route-name="${escape_html(spot.location_name)}">
         Show directions here
       </button>`
    : `<button type="button" class="map_popup_request_btn" data-popup-request-spot-id="${spot.point_of_interest_id}">
         Request 3s clip here
       </button>`;

  return `
    <div class="map_popup_card">
      <div>
        <h3 class="map_popup_title">${escape_html(spot.location_name)}</h3>
        <p class="map_popup_subtitle">${escape_html(spot.district_label)} — ${escape_html(scout_summary)}</p>
      </div>
      ${sighting_html}
      ${tasks_section_html}
      ${bottom_action_html}
    </div>
  `;
}

function render_map_and_spot_dropdown(preserve_open_popup = false): void {
  const filtered_spots = get_filtered_points_of_interest();
  const has_open_map_popup =
    preserve_open_popup && leaflet_map.getContainer().querySelector('.leaflet-popup') !== null;

  if (!has_open_map_popup) {
    marker_layer_group.clearLayers();
    spot_markers_by_poi_id.clear();
    if (active_geofence_circle && !application_state.custom_pinned_location) {
      leaflet_map.removeLayer(active_geofence_circle);
      active_geofence_circle = null;
    }

    // Never render idle black dots on the map; show clean emerald markers only for active/live/selected spots.
    filtered_spots.forEach((spot) => {
      const has_open_tasks = spot.open_request_count > 0;
      const has_scouts_nearby = spot.nearby_scout_count > 0;
      const is_selected = spot.point_of_interest_id === application_state.selected_poi_id;

      if (!is_selected && !has_open_tasks && !has_scouts_nearby) {
        return;
      }

      const pin_marker = L.circleMarker([spot.latitude, spot.longitude], {
        pane: 'spotPinsPane',
        radius: is_selected || has_open_tasks ? 10 : 7.5,
        color: PALETTE_WHITE,
        weight: 2,
        fillColor: PALETTE_EMERALD,
        fillOpacity: 1,
      });

      pin_marker.bindPopup(build_spot_popup_html(spot), {
        maxWidth: 280,
        closeButton: true,
        autoPanPadding: [24, 24],
      });
      pin_marker.on('click', (marker_click_event: LeafletNamespace.LeafletMouseEvent) => {
        L.DomEvent.stopPropagation(marker_click_event);
        clear_custom_pin_visuals();
        application_state.selected_poi_id = spot.point_of_interest_id;
        render_selected_spot_details();
        get_element<HTMLSelectElement>('spot_dropdown_select').value = String(spot.point_of_interest_id);
        if (active_geofence_circle) {
          leaflet_map.removeLayer(active_geofence_circle);
        }
        active_geofence_circle = L.circle([spot.latitude, spot.longitude], {
          radius: spot.allowed_radius_meters,
          color: PALETTE_EMERALD,
          weight: 1,
          dashArray: '4 4',
          fillColor: PALETTE_EMERALD,
          fillOpacity: 0.08,
          interactive: false,
        }).addTo(leaflet_map);
      });
      pin_marker.addTo(marker_layer_group);
      spot_markers_by_poi_id.set(spot.point_of_interest_id, pin_marker);

      if (is_selected) {
        active_geofence_circle = L.circle([spot.latitude, spot.longitude], {
          radius: spot.allowed_radius_meters,
          color: PALETTE_EMERALD,
          weight: 1,
          dashArray: '4 4',
          fillColor: PALETTE_EMERALD,
          fillOpacity: 0.08,
          interactive: false,
        }).addTo(leaflet_map);
      }
    });
  }

  const spot_dropdown = get_element<HTMLSelectElement>('spot_dropdown_select');
  spot_dropdown.hidden = filtered_spots.length === 0;
  if (document.activeElement !== spot_dropdown) {
    spot_dropdown.innerHTML =
      '<option value="">Choose an existing spot or tap map...</option>' +
      filtered_spots
        .map(
          (spot) =>
            `<option value="${spot.point_of_interest_id}" ${
              spot.point_of_interest_id === application_state.selected_poi_id ? 'selected' : ''
            }>${escape_html(spot.location_name)} (${escape_html(spot.district_label)})</option>`
        )
        .join('');
  }

  const simulator_select = get_element<HTMLSelectElement>('localhost_gps_spot_select');
  if (document.activeElement !== simulator_select) {
    const previous_sim = simulator_select.value;
    simulator_select.innerHTML =
      '<option value="">Use real browser GPS</option>' +
      application_state.points_of_interest
        .map((spot) => `<option value="${spot.point_of_interest_id}">${escape_html(spot.location_name)}</option>`)
        .join('');
    if (previous_sim) {
      simulator_select.value = previous_sim;
    }
  }

  render_starred_spots_strip();
}

function render_selected_spot_details(): void {
  const details_box = get_element<HTMLDivElement>('selected_spot_card');
  const submit_button = get_element<HTMLButtonElement>('create_recon_request_button');

  if (application_state.is_verifying_custom_pin) {
    details_box.innerHTML = `
      <div class="pin_skeleton_shimmer" role="status" aria-live="polite">
        <p class="secondary_text">Checking public street safety...</p>
        <div class="pin_skeleton_bar"></div>
        <div class="pin_skeleton_bar is_short"></div>
      </div>
    `;
    submit_button.disabled = true;
    return;
  }

  if (application_state.custom_pinned_location) {
    const custom_pin = application_state.custom_pinned_location;
    const verification_badge = custom_pin.verified_by?.includes('gemini')
      ? '<span class="status_badge is_accent">AI Verified</span>'
      : custom_pin.verified_by?.includes('nominatim') || custom_pin.verified_by?.includes('mapbox')
      ? '<span class="status_badge">Street verified</span>'
      : '';
    details_box.innerHTML = `
      <div class="row_between">
        <div class="spot_meta_line">
          <span class="meta_dot_live"></span>
          <span>${escape_html(custom_pin.location_name)} (${escape_html(custom_pin.district_label)})</span>
        </div>
        ${verification_badge}
      </div>
      ${custom_pin.ai_reason ? `<p class="whisper_note">${escape_html(custom_pin.ai_reason)}</p>` : ''}
      <p class="whisper_note">${escape_html(custom_pin.exterior_vantage_note)}</p>
    `;
    submit_button.disabled = false;
    return;
  }

  const selected_spot = application_state.points_of_interest.find(
    (spot) => spot.point_of_interest_id === application_state.selected_poi_id
  );

  if (!selected_spot) {
    details_box.innerHTML =
      '<p class="secondary_text">Green areas are available for 3-second street checks. Orange (private) and red (restricted) areas are blocked.</p>';
    submit_button.disabled = true;
    return;
  }

  const has_scouts = selected_spot.nearby_scout_count > 0;
  const is_starred = application_state.starred_spot_ids.includes(selected_spot.point_of_interest_id);
  const scout_text = has_scouts
    ? `${selected_spot.nearby_scout_count} scout nearby right now`
    : 'No scout nearby yet — auto-refunds in 15m if unclaimed';

  const sighting_line = selected_spot.latest_sighting
    ? `<p class="whisper_note">Last sighting (${escape_html(
        format_minutes_ago(selected_spot.latest_sighting.submitted_at)
      )}): <strong>${escape_html(selected_spot.latest_sighting.scout_quick_verdict)}</strong></p>`
    : '';

  details_box.innerHTML = `
    <div class="row_between">
      <div class="spot_meta_line">
        <span class="${has_scouts ? 'meta_dot_live' : 'meta_dot_idle'}"></span>
        <span>${escape_html(scout_text)}</span>
      </div>
      <button type="button" class="quiet_text_button" data-toggle-star-id="${selected_spot.point_of_interest_id}">
        ${is_starred ? '★ Starred' : '☆ Star'}
      </button>
    </div>
    ${sighting_line}
    <p class="whisper_note">${escape_html(selected_spot.exterior_vantage_note)}</p>
  `;
  submit_button.disabled = false;
}

function render_header_and_safety(): void {
  const admin_tab = get_element<HTMLButtonElement>('admin_mode_tab_button');
  const safety_ribbon = get_element<HTMLDivElement>('safety_alert_ribbon');

  if (application_state.authenticated && application_state.user) {
    get_element<HTMLElement>('header_pass_balance').textContent = String(application_state.user.check_pass_balance);
    get_element<HTMLElement>('header_points_balance').textContent = String(application_state.user.earned_reward_points);
    get_element<HTMLElement>('rewards_pass_stat').textContent = String(application_state.user.check_pass_balance);
    get_element<HTMLElement>('rewards_points_stat').textContent = String(application_state.user.earned_reward_points);
    admin_tab.hidden = !application_state.user.is_admin;
    admin_dashboard_controller?.set_admin_access_visible(application_state.user.is_admin);

    if (!application_state.user.is_admin && application_state.active_tab === 'admin') {
      switch_active_workspace_tab('requester');
    }

    const reward_mobile_input = get_element<HTMLInputElement>('reward_mobile_number_input');
    if (!reward_mobile_input.value && /^09\d{9}$/.test(application_state.user.mobile_number)) {
      reward_mobile_input.value = application_state.user.mobile_number;
    }

    const streak_banner = get_element<HTMLDivElement>('scout_streak_banner');
    streak_banner.hidden = false;
    const progress_in_cycle = application_state.user.scout_approved_streak_count % 3;
    get_element<HTMLSpanElement>('scout_streak_pill').textContent = `${progress_in_cycle} / 3`;
    get_element<HTMLParagraphElement>('scout_streak_subtitle').textContent =
      progress_in_cycle === 2
        ? '1 more approved clip unlocks +5 bonus Scout Points.'
        : `Total approved clips: ${application_state.user.total_approved_clips}. Every 3rd clip earns +5 bonus pts.`;
  } else {
    admin_tab.hidden = true;
    admin_dashboard_controller?.set_admin_access_visible(false);
    get_element<HTMLElement>('rewards_pass_stat').textContent = '0';
    get_element<HTMLElement>('rewards_points_stat').textContent = '0';
    get_element<HTMLDivElement>('scout_streak_banner').hidden = true;
  }

  get_element<HTMLElement>('localhost_gps_simulator_card').hidden = !IS_LOCAL_DEVELOPMENT_HOST;
  window.requestAnimationFrame(position_segmented_thumb);

  const safety = application_state.safety_status;
  safety_ribbon.classList.remove('is_typhoon_alert', 'is_curfew_alert');
  if (!safety) {
    safety_ribbon.hidden = true;
  } else if (safety.is_typhoon_pause_enabled) {
    safety_ribbon.textContent = 'Typhoon safety pause active — new street requests are halted.';
    safety_ribbon.classList.add('is_typhoon_alert');
    safety_ribbon.hidden = false;
  } else if (safety.is_curfew_active) {
    safety_ribbon.textContent = `Night safety curfew active (${safety.curfew_start_hour}:00–${safety.curfew_end_hour}:00 PHT).`;
    safety_ribbon.classList.add('is_curfew_alert');
    safety_ribbon.hidden = false;
  } else {
    safety_ribbon.hidden = true;
  }
}

function render_requester_clips_list(): void {
  const container = get_element<HTMLDivElement>('requester_checks_list');
  if (!application_state.authenticated || application_state.requester_requests.length === 0) {
    container.innerHTML = '<p class="secondary_text">No clips requested yet.</p>';
    return;
  }

  let newly_arrived = false;
  application_state.requester_requests.forEach((record) => {
    if (record.request_status === 'submitted' && !application_state.known_submitted_clip_ids.has(record.recon_request_id)) {
      if (application_state.known_submitted_clip_ids.size > 0) {
        newly_arrived = true;
      }
      application_state.known_submitted_clip_ids.add(record.recon_request_id);
    }
  });
  if (newly_arrived) {
    play_gentle_notification_ping(880);
    show_sonner_toast('Your live 3-second clip has arrived.');
  }

  container.innerHTML = application_state.requester_requests
    .map((record) => {
      const badge_class =
        record.request_status === 'submitted' || record.request_status === 'approved'
          ? 'is_live'
          : record.request_status === 'open' || record.request_status === 'claimed'
          ? 'is_pending'
          : record.request_status === 'disputed'
          ? 'is_danger'
          : '';

      const status_text =
        record.request_status === 'open'
          ? `Open (${format_remaining_minutes(record.request_expires_at)})`
          : record.ai_match_status === 'ai_verified' && record.request_status === 'submitted'
          ? 'AI Verified'
          : record.request_status;

      const verdict_chip = record.scout_quick_verdict
        ? `<span class="status_badge is_live">${escape_html(record.scout_quick_verdict)}</span>`
        : '';

      const ai_summary_attr = record.ai_match_summary ? escape_html(record.ai_match_summary) : '';
      const watch_button =
        Number(record.has_playable_video) === 1
          ? `<button type="button" class="primary_accent_button compact_pill_button" data-watch-clip-id="${record.recon_request_id}" data-watch-clip-status="${record.request_status}" data-watch-clip-title="${escape_html(record.location_name)}" data-watch-ai-summary="${ai_summary_attr}" data-watch-verdict="${escape_html(record.scout_quick_verdict ?? '')}">Watch clip</button>`
          : '';

      const show_progress_stepper =
        record.request_status === 'open' ||
        record.request_status === 'claimed' ||
        record.request_status === 'submitted';
      const step_one_class = record.request_status === 'open' ? 'is_current' : 'is_done';
      const step_two_class =
        record.request_status === 'claimed'
          ? 'is_current'
          : record.request_status === 'submitted'
          ? 'is_done'
          : '';
      const step_three_class = record.request_status === 'submitted' ? 'is_current' : '';
      const stepper_html = show_progress_stepper
        ? `<div class="request_status_stepper" aria-label="Request progress">
             <span class="request_step_chip ${step_one_class}">1. Open</span>
             <span class="request_step_chip ${step_two_class}">2. Claimed</span>
             <span class="request_step_chip ${step_three_class}">3. Ready</span>
           </div>`
        : '';

      return `
        <div class="item_row_card">
          <div class="row_between">
            <strong class="row_title">${escape_html(record.location_name)}</strong>
            <span class="status_badge ${badge_class}">${escape_html(status_text)}</span>
          </div>
          ${stepper_html}
          ${record.requester_note ? `<p class="whisper_note">Note: "${escape_html(record.requester_note)}"</p>` : ''}
          <div class="row_between">
            <div class="inline_group wrap_group">
              <span class="whisper_note">${escape_html(get_tag_label(record.recon_tag))}</span>
              ${verdict_chip}
            </div>
            ${watch_button}
          </div>
        </div>
      `;
    })
    .join('');
}

function render_scout_view(): void {
  const claimed_wrapper = get_element<HTMLDivElement>('scout_claimed_wrapper');
  const claimed_container = get_element<HTMLDivElement>('scout_claimed_checks_list');
  const nearby_container = get_element<HTMLDivElement>('scout_nearby_open_checks_list');
  const completed_container = get_element<HTMLDivElement>('scout_completed_history_list');

  const active_claims = application_state.scout_assignments.filter((item) => item.request_status === 'claimed');
  claimed_wrapper.hidden = active_claims.length === 0;
  claimed_container.innerHTML = active_claims
    .map(
      (claim) => `
        <div class="item_row_card">
          <div class="row_between">
            <strong class="row_title">${escape_html(claim.location_name)}</strong>
            <span class="status_badge is_pending">${format_remaining_minutes(claim.claim_expires_at)}</span>
          </div>
          ${claim.requester_note ? `<div class="requester_note_callout">Requester note: ${escape_html(claim.requester_note)}</div>` : ''}
          <p class="whisper_note">${escape_html(claim.exterior_vantage_note)}</p>
          <div class="inline_group wrap_group">
            <button type="button" class="primary_accent_button compact_pill_button" data-open-camera-id="${claim.recon_request_id}" data-camera-tag="${claim.recon_tag}" data-camera-vantage="${escape_html(claim.exterior_vantage_note)}" data-camera-note="${escape_html(claim.requester_note ?? '')}">Open camera</button>
            <button type="button" class="secondary_outline_button" data-route-lat="${claim.latitude}" data-route-lng="${claim.longitude}" data-route-name="${escape_html(claim.location_name)}">Directions</button>
            <button type="button" class="secondary_outline_button" data-guard-cancel-id="${claim.recon_request_id}">Guard blocked</button>
          </div>
        </div>
      `
    )
    .join('');

  const is_admin_national_mode = Boolean(application_state.user?.is_admin);
  if (!application_state.is_scout_on_duty) {
    nearby_container.innerHTML = is_admin_national_mode
      ? '<p class="secondary_text">Switch On duty above to scan all open requests nationwide (Admin).</p>'
      : '<p class="secondary_text">Switch On duty above to scan nearby open requests.</p>';
  } else if (application_state.nearby_open_requests.length === 0) {
    nearby_container.innerHTML =
      application_state.own_nearby_request_count > 0
        ? `<p class="secondary_text">${application_state.own_nearby_request_count} open request(s) belong to your account. Use a separate account to claim them.</p>`
        : is_admin_national_mode
        ? '<p class="secondary_text">No open requests anywhere in the Philippines right now. Refreshing every 8s.</p>'
        : '<p class="secondary_text">No open requests nearby. Refreshing every 8s.</p>';
  } else {
    nearby_container.innerHTML = application_state.nearby_open_requests
      .map((open_check) => {
        const distance_badge =
          open_check.distance_meters >= 1000
            ? `${(open_check.distance_meters / 1000).toFixed(1)} km`
            : open_check.distance_meters > 0
            ? `${open_check.distance_meters}m`
            : is_admin_national_mode
            ? 'National'
            : 'Nearby';
        return `
          <div class="item_row_card">
            <div class="row_between">
              <strong class="row_title">${escape_html(open_check.location_name)}</strong>
              <span class="status_badge is_live">${escape_html(distance_badge)}</span>
            </div>
            ${open_check.requester_note ? `<p class="whisper_note">Note: "${escape_html(open_check.requester_note)}"</p>` : ''}
            <div class="row_between">
              <span class="whisper_note">${escape_html(get_tag_label(open_check.recon_tag))} (+${open_check.scout_reward_points} pts)</span>
              <div class="inline_group">
                <button type="button" class="secondary_outline_button" data-focus-poi-id="${open_check.point_of_interest_id}" data-focus-lat="${open_check.latitude}" data-focus-lng="${open_check.longitude}">Locate</button>
                <button type="button" class="primary_accent_button compact_pill_button" data-claim-id="${open_check.recon_request_id}" data-claim-lat="${open_check.latitude}" data-claim-lng="${open_check.longitude}">Claim</button>
              </div>
            </div>
          </div>
        `;
      })
      .join('');
  }

  const past = application_state.scout_assignments.filter((item) => item.request_status !== 'claimed');
  completed_container.innerHTML =
    past.length === 0
      ? '<p class="secondary_text">No completed clips yet.</p>'
      : past
          .slice(0, 6)
          .map(
            (item) => `
              <div class="item_row_card">
                <div class="row_between">
                  <strong class="row_title">${escape_html(item.location_name)}</strong>
                  <span class="status_badge ${item.request_status === 'approved' ? 'is_live' : ''}">${escape_html(item.request_status)}</span>
                </div>
                <span class="whisper_note">${escape_html(get_tag_label(item.recon_tag))} (+${item.scout_reward_points} pts)${
              item.scout_quick_verdict ? ` — ${escape_html(item.scout_quick_verdict)}` : ''
            }</span>
              </div>
            `
          )
          .join('');
}

function render_rewards_view(): void {
  const scout_points = application_state.user?.earned_reward_points ?? 0;

  get_element<HTMLDivElement>('reward_subpanel_load').innerHTML = PREPAID_LOAD_OPTIONS.map(
    (option) => `
      <button type="button" class="reward_option_card" data-redeem-type="prepaid_mobile_load" data-redeem-label="${escape_html(option.label)}" ${
      !application_state.authenticated || scout_points < option.point_cost ? 'disabled' : ''
    }>
        <strong class="row_title">${escape_html(option.label)}</strong>
        <span class="status_badge is_pending">${option.point_cost} pts</span>
      </button>
    `
  ).join('');

  get_element<HTMLDivElement>('reward_subpanel_egc').innerHTML =
    application_state.available_egc_catalog.length === 0
      ? '<p class="secondary_text">Merchant eGCs are currently out of stock. Prepaid load is available.</p>'
      : application_state.available_egc_catalog
          .map(
            (voucher) => `
              <button type="button" class="reward_option_card" data-redeem-type="merchant_egc_voucher" data-redeem-label="${escape_html(voucher.reward_label)}" ${
              !application_state.authenticated || scout_points < Number(voucher.point_cost) ? 'disabled' : ''
            }>
                <span>
                  <strong class="row_title">${escape_html(voucher.reward_label)}</strong><br>
                  <span class="whisper_note">${voucher.available_code_count} instant code(s) left</span>
                </span>
                <span class="status_badge is_live">${voucher.point_cost} pts</span>
              </button>
            `
          )
          .join('');

  get_element<HTMLDivElement>('user_topup_history_list').innerHTML =
    application_state.pass_topup_requests.length === 0
      ? '<p class="secondary_text">No Check Pass top-ups submitted yet.</p>'
      : application_state.pass_topup_requests
          .map(
            (topup) => `
              <div class="item_row_card">
                <div class="row_between">
                  <strong class="row_title">${escape_html(topup.bundle_label)}</strong>
                  <span class="status_badge ${
                    topup.topup_status === 'approved' ? 'is_live' : topup.topup_status === 'rejected' ? 'is_danger' : 'is_pending'
                  }">${escape_html(topup.topup_status)}</span>
                </div>
                <span class="whisper_note">Ref: ${escape_html(topup.gcash_reference_number)} — ${escape_html(topup.created_at)}</span>
              </div>
            `
          )
          .join('');

  get_element<HTMLDivElement>('reward_redemptions_list').innerHTML =
    application_state.reward_redemptions.length === 0
      ? '<p class="secondary_text">No redemptions yet.</p>'
      : application_state.reward_redemptions
          .map(
            (entry) => `
              <div class="item_row_card">
                <div class="row_between">
                  <strong class="row_title">${escape_html(entry.reward_label)}</strong>
                  <span class="status_badge ${entry.fulfillment_status === 'fulfilled' ? 'is_live' : 'is_pending'}">${escape_html(entry.fulfillment_status)}</span>
                </div>
                <span class="whisper_note">${entry.point_cost} pts to ${escape_html(entry.recipient_mobile_number)}</span>
                ${
                  entry.voucher_code
                    ? `<div class="inline_group wrap_group">
                         <span class="code_pill">${escape_html(entry.voucher_code)}</span>
                         <button type="button" class="secondary_outline_button" data-copy-code="${escape_html(entry.voucher_code)}">Copy</button>
                       </div>`
                    : ''
                }
                ${
                  entry.external_fulfillment_reference
                    ? `<span class="whisper_note">Ref: ${escape_html(entry.external_fulfillment_reference)}</span>`
                    : ''
                }
              </div>
            `
          )
          .join('');

  get_element<HTMLDivElement>('account_ledger_list').innerHTML =
    application_state.account_ledger_entries.length === 0
      ? '<p class="secondary_text">No account activity yet.</p>'
      : application_state.account_ledger_entries
          .slice(0, 15)
          .map((entry) => {
            const unit = entry.bucket_type === 'check_pass' ? 'pass' : 'pts';
            const signed = entry.amount_delta > 0 ? `+${entry.amount_delta}` : String(entry.amount_delta);
            return `
              <div class="item_row_card">
                <div class="row_between">
                  <strong class="row_title">${escape_html(LEDGER_LABELS[entry.entry_type] ?? entry.entry_type)}</strong>
                  <span class="status_badge ${entry.amount_delta > 0 ? 'is_live' : ''}">${signed} ${unit}</span>
                </div>
                <span class="whisper_note">${escape_html(entry.created_at)}</span>
              </div>
            `;
          })
          .join('');
}

const SETTINGS_SECTION_COPY: Record<string, { title: string; subtitle: string }> = {
  general: {
    title: 'General',
    subtitle: 'Theme, language, alerts, and default map view.',
  },
  account: {
    title: 'Account',
    subtitle: 'Manage your display name, password, and Scout progress.',
  },
  community: {
    title: 'Suggest a spot',
    subtitle: 'Recommend a public Philippine road or terminal for quick checks.',
  },
  legal: {
    title: 'Safety & legal',
    subtitle: 'Privacy compliance, anti-wiretapping rules, and platform terms.',
  },
};

function switch_settings_section(section_key: string): void {
  const section_meta = SETTINGS_SECTION_COPY[section_key] ?? SETTINGS_SECTION_COPY.general;
  get_element<HTMLHeadingElement>('settings_drawer_heading').textContent = section_meta.title;
  get_element<HTMLParagraphElement>('settings_pane_subtitle').textContent = section_meta.subtitle;

  document.querySelectorAll<HTMLButtonElement>('[data-settings-nav]').forEach((nav_button) => {
    const is_selected = nav_button.dataset.settingsNav === section_key;
    nav_button.classList.toggle('is_active', is_selected);
    if (is_selected) {
      nav_button.setAttribute('aria-current', 'page');
    } else {
      nav_button.removeAttribute('aria-current');
    }
  });

  document.querySelectorAll<HTMLElement>('[data-settings-pane]').forEach((pane_section) => {
    pane_section.hidden = pane_section.dataset.settingsPane !== section_key;
  });
}

function render_settings_drawer_profile(): void {
  if (!application_state.authenticated || !application_state.user) {
    return;
  }

  const display_name = application_state.user.display_name;
  const avatar_letter = display_name.trim().charAt(0).toUpperCase() || 'P';
  const streak_progress = `${application_state.user.scout_approved_streak_count % 3}/3`;

  get_element<HTMLElement>('profile_avatar_initial').textContent = avatar_letter;
  get_element<HTMLElement>('profile_account_avatar_large').textContent = avatar_letter;
  get_element<HTMLElement>('profile_display_name_heading').textContent = display_name;
  get_element<HTMLElement>('profile_account_name_copy').textContent = display_name;
  get_element<HTMLParagraphElement>('profile_mobile_subtitle').textContent = application_state.user.mobile_number;
  get_element<HTMLParagraphElement>('profile_account_mobile_copy').textContent = application_state.user.mobile_number;
  get_element<HTMLSpanElement>('profile_approved_clips_badge').textContent =
    `${application_state.user.total_approved_clips} clip(s)`;
  get_element<HTMLSpanElement>('profile_streak_badge').textContent = `Streak ${streak_progress}`;
  const profile_name_input = get_element<HTMLInputElement>('profile_new_name_input');
  if (document.activeElement !== profile_name_input) {
    profile_name_input.value = display_name;
  }

  const sound_switch = get_element<HTMLButtonElement>('settings_toggle_sound_button');
  sound_switch.classList.toggle('is_on', application_state.sound_alerts_enabled);
  sound_switch.setAttribute('aria-checked', String(application_state.sound_alerts_enabled));

  document.querySelectorAll<HTMLButtonElement>('[data-language-choice]').forEach((lang_button) => {
    lang_button.classList.toggle('is_active', lang_button.dataset.languageChoice === application_state.language);
  });
}

function render_admin_view(): void {
  if (!application_state.user?.is_admin || !application_state.admin_queues || !application_state.safety_status) {
    return;
  }

  const safety = application_state.safety_status;
  get_element<HTMLButtonElement>('admin_toggle_typhoon_button').textContent = safety.is_typhoon_pause_enabled
    ? 'Resume'
    : 'Pause';
  const curfew_start_input = get_element<HTMLInputElement>('admin_curfew_start_input');
  const curfew_end_input = get_element<HTMLInputElement>('admin_curfew_end_input');
  if (document.activeElement !== curfew_start_input) {
    curfew_start_input.value = String(safety.curfew_start_hour);
  }
  if (document.activeElement !== curfew_end_input) {
    curfew_end_input.value = String(safety.curfew_end_hour);
  }

  const pending_topups = application_state.admin_queues.pending_pass_topups ?? [];
  get_element<HTMLDivElement>('admin_pending_topups_list').innerHTML =
    pending_topups.length === 0
      ? '<p class="secondary_text">No pending GCash pass top-ups.</p>'
      : pending_topups
          .map(
            (topup) => `
              <div class="item_row_card">
                <div class="row_between">
                  <strong class="row_title">${escape_html(topup.bundle_label)}</strong>
                  <span class="status_badge is_pending">${escape_html(topup.gcash_reference_number)}</span>
                </div>
                <span class="whisper_note">${escape_html(topup.requester_name)} (${escape_html(topup.mobile_number)})</span>
                <div class="inline_group">
                  <button type="button" class="primary_accent_button compact_pill_button" data-review-topup-id="${topup.topup_id}" data-decision="approve">Approve (+${topup.pass_count})</button>
                  <button type="button" class="accent_outline_button" data-review-topup-id="${topup.topup_id}" data-decision="reject">Reject</button>
                </div>
              </div>
            `
          )
          .join('');

  const pending_suggestions = application_state.admin_queues.pending_spot_suggestions ?? [];
  get_element<HTMLDivElement>('admin_pending_suggestions_list').innerHTML =
    pending_suggestions.length === 0
      ? '<p class="secondary_text">No pending outdoor spot suggestions.</p>'
      : pending_suggestions
          .map(
            (spot) => `
              <div class="item_row_card">
                <div class="row_between">
                  <strong class="row_title">${escape_html(spot.location_name)}</strong>
                  <span class="status_badge">${escape_html(spot.district_label)}</span>
                </div>
                <p class="whisper_note">${escape_html(spot.exterior_vantage_note)}</p>
                <div class="inline_group">
                  <button type="button" class="primary_accent_button compact_pill_button" data-review-suggestion-id="${spot.suggestion_id}" data-decision="approve">Approve to map</button>
                  <button type="button" class="accent_outline_button" data-review-suggestion-id="${spot.suggestion_id}" data-decision="reject">Reject</button>
                </div>
              </div>
            `
          )
          .join('');

  const disputes = application_state.admin_queues.disputed_clips;
  get_element<HTMLDivElement>('admin_disputed_clips_list').innerHTML =
    disputes.length === 0
      ? '<p class="secondary_text">No disputed clips.</p>'
      : disputes
          .map(
            (dispute) => `
              <div class="item_row_card">
                <div class="row_between">
                  <strong class="row_title">#${dispute.recon_request_id} ${escape_html(dispute.location_name)}</strong>
                  <span class="status_badge is_danger">${escape_html(dispute.dispute_reason ?? 'disputed')}</span>
                </div>
                <span class="whisper_note">AI: ${escape_html(dispute.ai_match_status ?? 'n/a')} ${
              dispute.ai_match_score ? `(${Math.round(dispute.ai_match_score * 100)}%)` : ''
            }</span>
                <div class="inline_group wrap_group">
                  <button type="button" class="secondary_outline_button" data-watch-clip-id="${dispute.recon_request_id}" data-watch-clip-status="disputed" data-watch-clip-title="${escape_html(dispute.location_name)}">Watch</button>
                  <button type="button" class="primary_accent_button compact_pill_button" data-resolve-dispute-id="${dispute.recon_request_id}" data-resolution="uphold_scout">Award scout</button>
                  <button type="button" class="accent_outline_button" data-resolve-dispute-id="${dispute.recon_request_id}" data-resolution="refund_requester">Refund</button>
                </div>
              </div>
            `
          )
          .join('');

  const pending_loads = application_state.admin_queues.pending_load_redemptions;
  get_element<HTMLDivElement>('admin_pending_load_list').innerHTML =
    pending_loads.length === 0
      ? '<p class="secondary_text">No pending prepaid load requests.</p>'
      : pending_loads
          .map(
            (item) => `
              <div class="item_row_card">
                <div class="row_between">
                  <strong class="row_title">${escape_html(item.reward_label)}</strong>
                  <span class="status_badge is_pending">${escape_html(item.recipient_mobile_number)}</span>
                </div>
                <span class="whisper_note">${escape_html(item.scout_name)}</span>
                <div class="inline_group">
                  <input type="text" id="panel_load_ref_${item.redemption_id}" class="clean_text_input admin_load_ref_input" placeholder="Telco ref #" aria-label="Telco reference number for ${escape_html(item.recipient_mobile_number)}">
                  <button type="button" class="primary_accent_button compact_pill_button" data-fulfill-load-id="${item.redemption_id}">Mark sent</button>
                </div>
              </div>
            `
          )
          .join('');
}

function sync_requester_auto_refresh(): void {
  const is_waiting = application_state.requester_requests.some(
    (item) => item.request_status === 'open' || item.request_status === 'claimed'
  );
  if (is_waiting && requester_auto_refresh_timer_id === null) {
    requester_auto_refresh_timer_id = window.setInterval(() => {
      if (!document.hidden) {
        void refresh_application_data();
      }
    }, 8000);
  } else if (!is_waiting && requester_auto_refresh_timer_id !== null) {
    window.clearInterval(requester_auto_refresh_timer_id);
    requester_auto_refresh_timer_id = null;
  }
}

async function refresh_application_data(): Promise<void> {
  if (is_refreshing_application_data) {
    return;
  }
  is_refreshing_application_data = true;
  try {
    const [poi_response, account_response] = await Promise.all([
      fetch_approved_points_of_interest(),
      fetch_current_account_and_activity(),
    ]);

    application_state.points_of_interest = poi_response.points_of_interest;
    application_state.restricted_zones = poi_response.restricted_zones ?? [];
    const mapbox_token = poi_response.mapbox_access_token ?? '';
    landing_map_controller?.set_mapbox_token(mapbox_token);
    upgrade_map_tiles_to_mapbox_if_configured(mapbox_token);
    application_state.authenticated = account_response.authenticated;
    application_state.user = account_response.user ?? null;
    application_state.safety_status = account_response.safety_status;
    application_state.available_egc_catalog = account_response.available_egc_catalog;
    application_state.requester_requests = account_response.requester_requests ?? [];
    application_state.scout_assignments = account_response.scout_assignments ?? [];
    application_state.reward_redemptions = account_response.reward_redemptions ?? [];
    application_state.pass_topup_requests = account_response.pass_topup_requests ?? [];
    application_state.account_ledger_entries = account_response.account_ledger_entries ?? [];
    application_state.admin_queues = account_response.admin_queues ?? null;

    if (last_applied_language !== application_state.language) {
      apply_language_copy();
      last_applied_language = application_state.language;
    }
    sync_authenticated_view_mode();
    render_header_and_safety();
    render_district_pills();
    render_restricted_zone_boxes();
    render_map_and_spot_dropdown(true);
    render_selected_spot_details();
    render_requester_clips_list();
    render_scout_view();
    render_rewards_view();
    render_settings_drawer_profile();
    render_admin_view();
    sync_requester_auto_refresh();
  } catch (error) {
    show_sonner_toast(error instanceof Error ? error.message : 'Unable to refresh data.', true);
  } finally {
    is_refreshing_application_data = false;
  }
}

function get_fresh_gps_fix(force_refresh = false): Promise<GpsCoordinateFix> {
  const simulated_spot_id = Number(get_element<HTMLSelectElement>('localhost_gps_spot_select').value || 0);
  if (IS_LOCAL_DEVELOPMENT_HOST && simulated_spot_id > 0) {
    const matched_spot = application_state.points_of_interest.find(
      (spot) => spot.point_of_interest_id === simulated_spot_id
    );
    if (matched_spot) {
      return Promise.resolve({
        latitude: matched_spot.latitude + 0.0001,
        longitude: matched_spot.longitude + 0.0001,
        accuracy_meters: 15,
        is_simulated: true,
      });
    }
  }

  // Reuse recent browser GPS fix (up to 20s old) so Claim, Directions, and Radar feel instant.
  if (!force_refresh && cached_browser_gps_fix && Date.now() - cached_browser_gps_fix.captured_at_ms < 20000) {
    return Promise.resolve(cached_browser_gps_fix.fix);
  }

  return new Promise((resolve, reject) => {
    if (!navigator.geolocation) {
      reject(new Error('GPS geolocation is not supported on this browser.'));
      return;
    }

    let best_fix: GpsCoordinateFix | null = null;
    let settled = false;

    const finish_with_best = () => {
      if (settled) {
        return;
      }
      settled = true;
      navigator.geolocation.clearWatch(watch_id);
      window.clearTimeout(timeout_id);
      if (best_fix) {
        cached_browser_gps_fix = { fix: best_fix, captured_at_ms: Date.now() };
        resolve(best_fix);
      } else {
        reject(new Error('Allow GPS access or pick a spot under "Simulate GPS on localhost".'));
      }
    };

    const watch_id = navigator.geolocation.watchPosition(
      (position) => {
        const candidate_fix: GpsCoordinateFix = {
          latitude: position.coords.latitude,
          longitude: position.coords.longitude,
          accuracy_meters: Math.round(position.coords.accuracy || 50),
          is_simulated: false,
        };
        if (!best_fix || candidate_fix.accuracy_meters < best_fix.accuracy_meters) {
          best_fix = candidate_fix;
        }
        if (candidate_fix.accuracy_meters <= 150) {
          finish_with_best();
        }
      },
      () => finish_with_best(),
      { enableHighAccuracy: true, maximumAge: 15000, timeout: 2500 }
    );

    const timeout_id = window.setTimeout(finish_with_best, 1200);
  });
}

function get_gps_fix_for_admin_or_scout(
  target_latitude?: number,
  target_longitude?: number
): Promise<GpsCoordinateFix> {
  if (application_state.user?.is_admin) {
    if (
      typeof target_latitude === 'number' &&
      typeof target_longitude === 'number' &&
      Number.isFinite(target_latitude) &&
      Number.isFinite(target_longitude)
    ) {
      return Promise.resolve({
        latitude: target_latitude,
        longitude: target_longitude,
        accuracy_meters: 10,
        is_simulated: true,
      });
    }
    if (cached_browser_gps_fix) {
      return Promise.resolve(cached_browser_gps_fix.fix);
    }
    return Promise.resolve({
      latitude: 14.5995,
      longitude: 120.9842,
      accuracy_meters: 10,
      is_simulated: true,
    });
  }
  return get_fresh_gps_fix();
}

async function run_scout_radar_poll(): Promise<void> {
  if (!application_state.authenticated || !application_state.is_scout_on_duty || is_scout_radar_polling) {
    return;
  }
  is_scout_radar_polling = true;
  try {
    const is_admin_user = Boolean(application_state.user?.is_admin);
    let poll_payload: { is_scout_on_duty: boolean; scout_latitude?: number; scout_longitude?: number } = {
      is_scout_on_duty: true,
    };

    if (is_admin_user) {
      if (cached_browser_gps_fix) {
        poll_payload.scout_latitude = cached_browser_gps_fix.fix.latitude;
        poll_payload.scout_longitude = cached_browser_gps_fix.fix.longitude;
      }
      get_element<HTMLParagraphElement>('scout_status_caption').textContent =
        'National Admin Radar — showing all open Philippine requests';
    } else {
      const gps_fix = await get_fresh_gps_fix();
      update_user_location_on_map(gps_fix, false);
      const label = gps_fix.is_simulated ? 'Simulated GPS' : 'GPS locked';
      get_element<HTMLParagraphElement>('scout_status_caption').textContent =
        `Scanning nearby (${label} ±${gps_fix.accuracy_meters}m)`;
      poll_payload.scout_latitude = gps_fix.latitude;
      poll_payload.scout_longitude = gps_fix.longitude;
    }

    const poll_result = await poll_nearby_open_recon_requests(poll_payload);
    application_state.nearby_open_requests = poll_result.nearby_open_requests;
    application_state.own_nearby_request_count = poll_result.own_nearby_request_count ?? 0;

    let found_new_task = false;
    poll_result.nearby_open_requests.forEach((task) => {
      if (!application_state.known_nearby_task_ids.has(task.recon_request_id)) {
        application_state.known_nearby_task_ids.add(task.recon_request_id);
        found_new_task = true;
      }
    });
    if (found_new_task) {
      play_gentle_notification_ping(660);
    }

    render_scout_view();
  } catch (error) {
    application_state.nearby_open_requests = [];
    application_state.own_nearby_request_count = 0;
    update_user_location_on_map(null, false);
    get_element<HTMLParagraphElement>('scout_status_caption').textContent =
      error instanceof Error ? error.message : 'Unable to read GPS.';
    render_scout_view();
  } finally {
    is_scout_radar_polling = false;
  }
}

function stop_scout_radar(): void {
  if (scout_radar_timer_id !== null) {
    window.clearInterval(scout_radar_timer_id);
    scout_radar_timer_id = null;
  }
}

async function search_philippines_places(query_text: string, search_sequence: number): Promise<void> {
  const dropdown = get_element<HTMLDivElement>('search_results_dropdown');
  const trimmed = query_text.trim();
  if (trimmed.length < 3) {
    dropdown.hidden = true;
    dropdown.innerHTML = '';
    return;
  }

  // Prefer Mapbox Forward Geocoding v6 (bounded to the Philippines) when configured, falling back to Photon.
  if (application_state.mapbox_access_token !== '') {
    try {
      const mapbox_search_url =
        `https://api.mapbox.com/search/geocode/v6/forward?q=${encodeURIComponent(trimmed)}` +
        `&country=PH&limit=5&language=en&access_token=${encodeURIComponent(application_state.mapbox_access_token)}`;
      const mapbox_response = await fetch(mapbox_search_url);
      if (search_sequence !== latest_place_search_sequence) {
        return;
      }
      if (mapbox_response.ok) {
        const mapbox_payload = (await mapbox_response.json()) as {
          features?: Array<{
            geometry?: { coordinates?: [number, number] };
            properties?: { name?: string; place_formatted?: string; full_address?: string };
          }>;
        };
        if (search_sequence !== latest_place_search_sequence) {
          return;
        }
        const mapbox_features = mapbox_payload.features ?? [];
        if (mapbox_features.length > 0) {
          dropdown.innerHTML = mapbox_features
            .map((feature) => {
              const coords = feature.geometry?.coordinates;
              if (!coords || coords.length < 2) {
                return '';
              }
              const [lng, lat] = coords;
              const props = feature.properties ?? {};
              const primary = props.name || 'Philippines Location';
              const secondary = props.place_formatted || props.full_address || 'Philippines';
              return `
                <button type="button" class="search_result_row" data-search-lat="${lat}" data-search-lng="${lng}">
                  <strong>${escape_html(primary)}</strong>
                  <span>${escape_html(secondary)}</span>
                </button>
              `;
            })
            .join('');
          dropdown.hidden = dropdown.innerHTML.trim() === '';
          return;
        }
      }
    } catch {
      // Fall through to Photon OSM search below.
    }
  }

  try {
    const url = `https://photon.komoot.io/api/?q=${encodeURIComponent(trimmed)}&bbox=116.5,4.5,127.0,21.5&limit=5`;
    const response = await fetch(url);
    if (!response.ok) {
      dropdown.hidden = true;
      return;
    }
    const payload = (await response.json()) as { features?: PhotonFeature[] };
    const features = payload.features ?? [];
    if (features.length === 0) {
      dropdown.hidden = true;
      return;
    }

    dropdown.innerHTML = features
      .map((feature) => {
        const coords = feature.geometry?.coordinates;
        if (!coords || coords.length < 2) {
          return '';
        }
        const [lng, lat] = coords;
        if (!is_coordinate_inside_philippines_archipelago(lat, lng)) {
          return '';
        }
        const props = feature.properties ?? {};
        const primary = props.name || props.street || props.district || 'Philippines Location';
        const secondary_parts = [props.district, props.city || props.county, props.state].filter(Boolean);
        return `
          <button type="button" class="search_result_row" data-search-lat="${lat}" data-search-lng="${lng}">
            <strong>${escape_html(primary)}</strong>
            <span>${escape_html(secondary_parts.join(', ') || 'Philippines')}</span>
          </button>
        `;
      })
      .join('');
    dropdown.hidden = dropdown.innerHTML.trim() === '';
  } catch {
    dropdown.hidden = true;
  }
}

const CAMERA_RING_CIRCUMFERENCE = 138.23;

const live_camera_studio = new LiveCameraCaptureStudio(
  get_element<HTMLVideoElement>('live_camera_video_preview'),
  {
    get_fresh_gps_fix: () => {
      const active_assignment = application_state.scout_assignments.find(
        (item) => item.recon_request_id === application_state.active_camera_request_id
      );
      return get_gps_fix_for_admin_or_scout(active_assignment?.latitude, active_assignment?.longitude);
    },
    on_lighting_status_change: (status_message, is_warning) => {
      const hud = get_element<HTMLDivElement>('camera_lighting_pill');
      hud.textContent = status_message;
      hud.classList.toggle('is_warning', is_warning);
    },
    on_progress_change: (progress_percent, label_text) => {
      get_element<HTMLDivElement>('camera_progress_container').hidden = false;
      get_element<HTMLDivElement>('camera_progress_fill').style.width = `${progress_percent}%`;
      get_element<HTMLParagraphElement>('camera_progress_label').textContent = label_text;

      const countdown_badge = get_element<HTMLDivElement>('camera_countdown_badge');
      const countdown_ring = document.getElementById('camera_countdown_ring_progress') as SVGCircleElement | null;
      const countdown_label = get_element<HTMLSpanElement>('camera_countdown_seconds_label');
      const is_actively_recording = progress_percent >= 10 && progress_percent <= 72;
      countdown_badge.hidden = !is_actively_recording;
      if (is_actively_recording && countdown_ring) {
        const recording_ratio = Math.max(0, Math.min(1, (progress_percent - 10) / 60));
        countdown_ring.style.strokeDashoffset = String(CAMERA_RING_CIRCUMFERENCE * (1 - recording_ratio));
        const remaining_seconds_match = label_text.match(/(\d+\.\d+s)/);
        countdown_label.textContent = remaining_seconds_match ? remaining_seconds_match[1] : `${Math.round(recording_ratio * 100)}%`;
      }
    },
  }
);

function close_camera_studio_modal(): void {
  live_camera_studio.stop_and_release_camera();
  application_state.active_camera_request_id = null;
  application_state.selected_scout_verdict = '';
  get_element<HTMLDivElement>('camera_progress_container').hidden = true;
  get_element<HTMLDivElement>('camera_countdown_badge').hidden = true;
  const camera_overlay = get_element<HTMLDivElement>('camera_studio_overlay');
  if (!camera_overlay.hidden) {
    camera_overlay.hidden = true;
    release_modal_focus_trap();
  }
}

async function open_camera_studio_modal(
  recon_request_id: number,
  recon_tag: ReconTag,
  vantage_note: string,
  requester_note: string
): Promise<void> {
  application_state.active_camera_request_id = recon_request_id;
  application_state.selected_scout_verdict = '';
  get_element<HTMLParagraphElement>('camera_vantage_note_text').textContent = vantage_note;

  const note_box = get_element<HTMLDivElement>('camera_requester_note_box');
  if (requester_note.trim() !== '') {
    note_box.textContent = `Requester note: ${requester_note}`;
    note_box.hidden = false;
  } else {
    note_box.hidden = true;
  }

  const verdict_options = SCOUT_QUICK_VERDICT_OPTIONS[recon_tag] ?? [];
  get_element<HTMLDivElement>('camera_quick_verdict_strip').innerHTML = verdict_options
    .map(
      (label) =>
        `<button type="button" class="verdict_choice_pill" data-verdict-choice="${escape_html(label)}">${escape_html(label)}</button>`
    )
    .join('');

  get_element<HTMLDivElement>('camera_progress_container').hidden = true;
  get_element<HTMLDivElement>('camera_countdown_badge').hidden = true;
  const camera_overlay = get_element<HTMLDivElement>('camera_studio_overlay');
  camera_overlay.hidden = false;
  activate_modal_focus_trap(camera_overlay, get_element<HTMLButtonElement>('record_live_clip_button'));

  try {
    await live_camera_studio.open_live_camera_preview();
  } catch (error) {
    show_sonner_toast(error instanceof Error ? error.message : 'Camera access failed.', true);
    close_camera_studio_modal();
  }
}

function open_legal_document_modal(doc_key: 'how_it_works' | 'terms' | 'privacy'): void {
  const doc_section = LEGAL_AND_SAFETY_DOCUMENTS[doc_key];
  get_element<HTMLHeadingElement>('legal_doc_heading').textContent = doc_section.title;
  get_element<HTMLParagraphElement>('legal_doc_summary').textContent = doc_section.summary;
  get_element<HTMLUListElement>('legal_doc_bullets').innerHTML = doc_section.bullet_points
    .map((point) => `<li>${escape_html(point)}</li>`)
    .join('');
  const legal_overlay = get_element<HTMLDivElement>('legal_doc_overlay');
  legal_overlay.hidden = false;
  activate_modal_focus_trap(legal_overlay, get_element<HTMLButtonElement>('close_legal_doc_button'));
}

function set_ui_language(target_language: 'en' | 'taglish'): void {
  if (application_state.language === target_language) {
    return;
  }
  application_state.language = target_language;
  save_ui_language(application_state.language);
  apply_language_copy();
  render_settings_drawer_profile();
  render_requester_clips_list();
  render_scout_view();
  render_map_and_spot_dropdown();
}

async function perform_sign_out(): Promise<void> {
  const was_on_duty = application_state.is_scout_on_duty;
  application_state.is_scout_on_duty = false;
  application_state.nearby_open_requests = [];
  application_state.own_nearby_request_count = 0;
  application_state.selected_poi_id = null;
  application_state.selected_district = 'All';
  application_state.search_query = '';
  application_state.known_nearby_task_ids.clear();
  application_state.known_submitted_clip_ids.clear();
  clear_custom_pin_visuals();
  stop_scout_radar();
  clear_scout_route_on_map();
  if (scout_radar_ring) {
    leaflet_map.removeLayer(scout_radar_ring);
    scout_radar_ring = null;
  }
  const scout_toggle_btn = get_element<HTMLButtonElement>('toggle_scout_duty_button');
  scout_toggle_btn.classList.remove('is_on_duty');
  scout_toggle_btn.setAttribute('aria-pressed', 'false');
  get_element<HTMLSpanElement>('toggle_scout_duty_label').textContent = get_copy().scout_off_duty;
  get_element<HTMLParagraphElement>('scout_status_caption').textContent =
    'Go on duty near a spot to earn 15 pts per 3s clip.';
  get_element<HTMLInputElement>('reward_mobile_number_input').value = '';
  get_element<HTMLInputElement>('spot_search_input').value = '';
  get_element<HTMLDivElement>('search_results_dropdown').hidden = true;
  update_user_location_on_map(null, false);
  set_settings_drawer_open(false);
  admin_dashboard_controller?.close_dashboard();
  if (was_on_duty) {
    await poll_nearby_open_recon_requests({ is_scout_on_duty: false }).catch(() => undefined);
  }
  await submit_authentication_request({ action: 'logout' });
  show_sonner_toast('Signed out');
  await refresh_application_data();
  window.scrollTo({ top: 0, behavior: 'smooth' });
}

// Landing Page & Auth Modal Triggers
get_element<HTMLButtonElement>('landing_open_login_button').addEventListener('click', () => open_auth_modal('login'));
get_element<HTMLButtonElement>('landing_open_register_button').addEventListener('click', () => open_auth_modal('register'));
get_element<HTMLButtonElement>('footer_open_login_button').addEventListener('click', () => open_auth_modal('login'));
get_element<HTMLButtonElement>('footer_open_register_button').addEventListener('click', () => open_auth_modal('register'));

document.querySelectorAll<HTMLButtonElement>('[data-open-auth-mode]').forEach((auth_cta_button) => {
  auth_cta_button.addEventListener('click', () => {
    const requested_mode = auth_cta_button.dataset.openAuthMode === 'login' ? 'login' : 'register';
    open_auth_modal(requested_mode);
  });
});

get_element<HTMLButtonElement>('landing_theme_toggle_button').addEventListener('click', () => {
  apply_visual_theme(application_state.theme_mode === 'dark' ? 'light' : 'dark');
});

get_element<HTMLButtonElement>('close_auth_modal_button').addEventListener('click', close_auth_modal);
get_element<HTMLButtonElement>('auth_toggle_mode_button').addEventListener('click', () => {
  set_auth_modal_error('');
  set_auth_modal_mode(application_state.auth_mode === 'login' ? 'register' : 'login');
});

get_element<HTMLButtonElement>('toggle_password_visibility_button').addEventListener('click', () => {
  const password_input = get_element<HTMLInputElement>('auth_password_input');
  const confirm_input = get_element<HTMLInputElement>('auth_confirm_password_input');
  const toggle_button = get_element<HTMLButtonElement>('toggle_password_visibility_button');
  const should_show = password_input.type === 'password';
  password_input.type = should_show ? 'text' : 'password';
  confirm_input.type = should_show ? 'text' : 'password';
  toggle_button.textContent = should_show ? 'Hide' : 'Show';
});

get_element<HTMLInputElement>('auth_mobile_input').addEventListener('input', (input_event) => {
  set_auth_modal_error('');
  const mobile_input = input_event.currentTarget as HTMLInputElement;
  const sanitized_value = sanitize_auth_mobile_or_admin_input(
    mobile_input.value,
    application_state.auth_mode === 'register'
  );
  if (mobile_input.value !== sanitized_value) {
    mobile_input.value = sanitized_value;
  }
});

get_element<HTMLInputElement>('auth_password_input').addEventListener('input', () => set_auth_modal_error(''));

get_element<HTMLFormElement>('authentication_form').addEventListener('submit', async (submit_event) => {
  submit_event.preventDefault();
  set_auth_modal_error('');
  const password_value = get_element<HTMLInputElement>('auth_password_input').value;
  if (application_state.auth_mode === 'register') {
    const confirm_value = get_element<HTMLInputElement>('auth_confirm_password_input').value;
    if (password_value !== confirm_value) {
      const mismatch_msg = 'Passwords do not match. Check both password fields.';
      set_auth_modal_error(mismatch_msg);
      show_sonner_toast(mismatch_msg, true);
      return;
    }
    const has_privacy_consent = get_element<HTMLInputElement>('register_privacy_consent_checkbox').checked;
    const has_terms_consent = get_element<HTMLInputElement>('register_terms_checkbox').checked;
    if (!has_privacy_consent || !has_terms_consent) {
      const consent_msg = 'Please check both the Privacy Notice (RA 10173 / RA 4200) and Terms boxes to continue.';
      set_auth_modal_error(consent_msg);
      show_sonner_toast(consent_msg, true);
      return;
    }
  }

  const auth_submit_button = get_element<HTMLButtonElement>('auth_submit_button');
  if (auth_submit_button.disabled) {
    return;
  }
  auth_submit_button.disabled = true;
  try {
    await submit_authentication_request({
      action: application_state.auth_mode,
      display_name: get_element<HTMLInputElement>('auth_display_name_input').value.trim(),
      mobile_number: get_element<HTMLInputElement>('auth_mobile_input').value.trim(),
      password: password_value,
      device_fingerprint: get_or_create_browser_fingerprint(),
    });
    set_auth_modal_error('');
    get_element<HTMLInputElement>('auth_password_input').value = '';
    get_element<HTMLInputElement>('auth_confirm_password_input').value = '';
    close_auth_modal();
    show_sonner_toast(application_state.auth_mode === 'register' ? 'Account created' : 'Signed in');
    await refresh_application_data();
  } catch (error) {
    const failure_msg = error instanceof Error ? error.message : 'Sign-in failed.';
    set_auth_modal_error(failure_msg);
    show_sonner_toast(failure_msg, true);
  } finally {
    auth_submit_button.disabled = false;
  }
});

// Floating Glass Nav & Hamburger Settings Drawer Controls
get_element<HTMLButtonElement>('open_settings_drawer_button').addEventListener('click', () => {
  set_settings_drawer_open(true);
});
get_element<HTMLButtonElement>('close_settings_drawer_button').addEventListener('click', () => {
  set_settings_drawer_open(false);
});
get_element<HTMLDivElement>('settings_drawer_backdrop').addEventListener('click', (click_event) => {
  if (click_event.target === click_event.currentTarget) {
    set_settings_drawer_open(false);
  }
});

get_element<HTMLButtonElement>('toggle_workspace_panel_button').addEventListener('click', () => {
  set_workspace_panel_visibility(!application_state.is_workspace_panel_visible);
});
get_element<HTMLButtonElement>('hide_right_panel_button').addEventListener('click', () => {
  set_workspace_panel_visibility(false);
});

get_element<HTMLButtonElement>('mobile_search_toggle_button').addEventListener('click', () => {
  const is_now_open = document.body.classList.toggle('is_mobile_search_open');
  get_element<HTMLButtonElement>('mobile_search_toggle_button').setAttribute('aria-expanded', String(is_now_open));
  if (is_now_open) {
    if (window.innerWidth <= 860 && application_state.is_workspace_panel_visible) {
      set_workspace_panel_visibility(false);
    }
    get_element<HTMLInputElement>('spot_search_input').focus();
  } else {
    get_element<HTMLDivElement>('search_results_dropdown').hidden = true;
  }
});

document.querySelectorAll<HTMLButtonElement>('[data-theme-choice]').forEach((theme_button) => {
  theme_button.addEventListener('click', () => {
    apply_visual_theme(theme_button.dataset.themeChoice === 'dark' ? 'dark' : 'light');
  });
});

document.querySelectorAll<HTMLButtonElement>('[data-settings-map-layer]').forEach((settings_layer_button) => {
  settings_layer_button.addEventListener('click', () => {
    set_active_map_layer(
      settings_layer_button.dataset.settingsMapLayer === 'satellite' ? 'satellite' : 'street',
      true
    );
  });
});

document.querySelectorAll<HTMLButtonElement>('[data-settings-nav]').forEach((nav_button) => {
  nav_button.addEventListener('click', () => {
    switch_settings_section(nav_button.dataset.settingsNav ?? 'general');
  });
});

document.querySelectorAll<HTMLButtonElement>('[data-language-choice]').forEach((language_button) => {
  language_button.addEventListener('click', () => {
    set_ui_language(language_button.dataset.languageChoice === 'taglish' ? 'taglish' : 'en');
  });
});

get_element<HTMLButtonElement>('settings_toggle_sound_button').addEventListener('click', () => {
  application_state.sound_alerts_enabled = !application_state.sound_alerts_enabled;
  save_sound_alerts_enabled(application_state.sound_alerts_enabled);
  if (application_state.sound_alerts_enabled) {
    play_gentle_notification_ping(760);
  }
  render_settings_drawer_profile();
});

get_element<HTMLButtonElement>('settings_sign_out_button').addEventListener('click', () => void perform_sign_out());

// Workspace & Map Controls
window.addEventListener('resize', () => {
  mobile_sheet_controller?.sync_viewport_layout();
  window.requestAnimationFrame(() => {
    window.requestAnimationFrame(position_segmented_thumb);
  });
});

get_element<HTMLButtonElement>('mobile_zone_legend_toggle_button').addEventListener('click', () => {
  const legend_pill = get_element<HTMLDivElement>('restricted_legend_pill');
  const toggle_button = get_element<HTMLButtonElement>('mobile_zone_legend_toggle_button');
  const is_now_open = legend_pill.classList.toggle('is_mobile_open');
  toggle_button.setAttribute('aria-expanded', String(is_now_open));
});

get_element<HTMLButtonElement>('quick_buy_passes_link').addEventListener('click', () => {
  switch_active_workspace_tab('rewards');
  switch_reward_subtab('topup');
});

document.querySelectorAll<HTMLButtonElement>('[data-map-layer]').forEach((layer_button) => {
  layer_button.addEventListener('click', () => {
    set_active_map_layer(layer_button.dataset.mapLayer === 'satellite' ? 'satellite' : 'street', true);
  });
});

get_element<HTMLInputElement>('spot_search_input').addEventListener('input', (input_event) => {
  const value = (input_event.target as HTMLInputElement).value;
  application_state.search_query = value;
  const dropdown = get_element<HTMLDivElement>('search_results_dropdown');
  if (place_search_debounce_id !== null) {
    window.clearTimeout(place_search_debounce_id);
  }
  const current_sequence = ++latest_place_search_sequence;
  if (value.trim().length < 3) {
    dropdown.hidden = true;
    dropdown.innerHTML = '';
    return;
  }
  dropdown.innerHTML = '<div class="search_status_row">Searching Philippines...</div>';
  dropdown.hidden = false;
  place_search_debounce_id = window.setTimeout(() => void search_philippines_places(value, current_sequence), 300);
});

get_element<HTMLButtonElement>('locate_me_button').addEventListener('click', async () => {
  try {
    const gps_fix = await get_fresh_gps_fix(true);
    update_user_location_on_map(gps_fix, true);
    if (is_coordinate_inside_philippines_archipelago(gps_fix.latitude, gps_fix.longitude)) {
      show_sonner_toast(
        gps_fix.is_simulated
          ? `Showing simulated location (±${gps_fix.accuracy_meters}m)`
          : `Located you (±${gps_fix.accuracy_meters}m)`
      );
    }
  } catch (error) {
    show_sonner_toast(error instanceof Error ? error.message : 'Unable to locate you.', true);
  }
});

get_element<HTMLButtonElement>('clear_scout_route_button').addEventListener('click', clear_scout_route_on_map);

get_element<HTMLSelectElement>('localhost_gps_spot_select').addEventListener('change', async () => {
  if (application_state.is_scout_on_duty) {
    get_element<HTMLParagraphElement>('scout_status_caption').textContent = 'Updating GPS location...';
  }
  try {
    const gps_fix = await get_fresh_gps_fix();
    update_user_location_on_map(gps_fix, true);
  } catch (error) {
    update_user_location_on_map(null, false);
    if (application_state.is_scout_on_duty) {
      get_element<HTMLParagraphElement>('scout_status_caption').textContent =
        error instanceof Error ? error.message : 'Unable to read GPS.';
    }
  }
  if (application_state.is_scout_on_duty) {
    void run_scout_radar_poll();
  }
});

get_element<HTMLSelectElement>('spot_dropdown_select').addEventListener('change', (change_event) => {
  const chosen_id = Number((change_event.target as HTMLSelectElement).value || 0);
  if (chosen_id > 0) {
    select_point_of_interest(chosen_id, true);
  } else {
    application_state.selected_poi_id = null;
    clear_custom_pin_visuals();
    render_map_and_spot_dropdown();
    render_selected_spot_details();
  }
});

document.querySelectorAll<HTMLButtonElement>('#primary_mode_tabs .segmented_tab_button').forEach((tab_button) => {
  tab_button.addEventListener('click', () => {
    const target_tab = (tab_button.dataset.tab as WorkspaceTab) ?? 'requester';
    switch_active_workspace_tab(target_tab);
  });
});

document.querySelectorAll<HTMLButtonElement>('[data-reward-subtab]').forEach((subtab_button) => {
  subtab_button.addEventListener('click', () => {
    const target = (subtab_button.dataset.rewardSubtab as 'load' | 'egc' | 'topup' | 'history') ?? 'load';
    switch_reward_subtab(target);
  });
});

document.querySelectorAll<HTMLButtonElement>('#drawer_panel_requester .choice_pill').forEach((tag_button) => {
  tag_button.addEventListener('click', () => {
    application_state.selected_recon_tag = (tag_button.dataset.tag as ReconTag) ?? 'queue_length';
    document.querySelectorAll<HTMLButtonElement>('#drawer_panel_requester .choice_pill').forEach((button) => {
      const is_chosen = button === tag_button;
      button.classList.toggle('is_selected', is_chosen);
      button.setAttribute('aria-pressed', String(is_chosen));
    });
  });
});

get_element<HTMLButtonElement>('create_recon_request_button').addEventListener('click', async () => {
  const request_button = get_element<HTMLButtonElement>('create_recon_request_button');
  if (request_button.disabled) {
    return;
  }
  const requester_note = get_element<HTMLInputElement>('requester_note_input').value.trim();
  if (!application_state.custom_pinned_location && !application_state.selected_poi_id) {
    show_sonner_toast('Tap any green available area on the map first.', true);
    return;
  }

  request_button.disabled = true;
  try {
    let created;
    if (application_state.custom_pinned_location) {
      created = await create_live_recon_request({
        custom_latitude: application_state.custom_pinned_location.latitude,
        custom_longitude: application_state.custom_pinned_location.longitude,
        recon_tag: application_state.selected_recon_tag,
        requester_note,
      });
      clear_custom_pin_visuals();
      application_state.selected_poi_id = created.point_of_interest_id;
    } else if (application_state.selected_poi_id) {
      created = await create_live_recon_request({
        point_of_interest_id: application_state.selected_poi_id,
        recon_tag: application_state.selected_recon_tag,
        requester_note,
      });
    } else {
      return;
    }

    get_element<HTMLInputElement>('requester_note_input').value = '';
    show_sonner_toast(`Requested clip at ${created.location_name}`);
    await refresh_application_data();
  } catch (error) {
    show_sonner_toast(error instanceof Error ? error.message : 'Request failed.', true);
  } finally {
    render_selected_spot_details();
  }
});

get_element<HTMLButtonElement>('refresh_all_button').addEventListener('click', () => void refresh_application_data());

get_element<HTMLButtonElement>('toggle_scout_duty_button').addEventListener('click', async () => {
  const toggle_button = get_element<HTMLButtonElement>('toggle_scout_duty_button');
  const label_span = get_element<HTMLSpanElement>('toggle_scout_duty_label');

  if (application_state.is_scout_on_duty) {
    application_state.is_scout_on_duty = false;
    application_state.nearby_open_requests = [];
    application_state.own_nearby_request_count = 0;
    stop_scout_radar();
    clear_scout_route_on_map();
    if (scout_radar_ring) {
      leaflet_map.removeLayer(scout_radar_ring);
      scout_radar_ring = null;
    }
    toggle_button.classList.remove('is_on_duty');
    toggle_button.setAttribute('aria-pressed', 'false');
    label_span.textContent = get_copy().scout_off_duty;
    await poll_nearby_open_recon_requests({ is_scout_on_duty: false }).catch(() => undefined);
    get_element<HTMLParagraphElement>('scout_status_caption').textContent =
      'Go on duty near a spot to earn 15 pts per 3s clip.';
    render_map_and_spot_dropdown();
    render_scout_view();
    return;
  }

  application_state.is_scout_on_duty = true;
  toggle_button.classList.add('is_on_duty');
  toggle_button.setAttribute('aria-pressed', 'true');
  label_span.textContent = get_copy().scout_on_duty;
  render_map_and_spot_dropdown();
  await run_scout_radar_poll();
  stop_scout_radar();
  scout_radar_timer_id = window.setInterval(() => {
    if (!document.hidden) {
      void run_scout_radar_poll();
    }
  }, 8000);
});

get_element<HTMLButtonElement>('record_live_clip_button').addEventListener('click', async () => {
  const request_id = application_state.active_camera_request_id;
  if (!request_id) {
    return;
  }
  const record_button = get_element<HTMLButtonElement>('record_live_clip_button');
  record_button.disabled = true;
  try {
    const result = await live_camera_studio.record_and_upload_live_clip(
      request_id,
      application_state.selected_scout_verdict
    );
    close_camera_studio_modal();
    const ai_note = result.privacy_summary.ai_match_summary || 'Verified & submitted.';
    show_sonner_toast(`${ai_note} (${result.privacy_summary.blurred_face_boxes} face blur boxes)`);
    await refresh_application_data();
  } catch (error) {
    show_sonner_toast(error instanceof Error ? error.message : 'Clip rejected.', true);
    get_element<HTMLDivElement>('camera_progress_container').hidden = true;
  } finally {
    record_button.disabled = false;
  }
});

get_element<HTMLButtonElement>('close_camera_studio_button').addEventListener('click', close_camera_studio_modal);

get_element<HTMLButtonElement>('camera_guard_cancel_button').addEventListener('click', async () => {
  const request_id = application_state.active_camera_request_id;
  close_camera_studio_modal();
  if (!request_id) {
    return;
  }
  try {
    const cancelled = await report_unsafe_or_guard_cancellation(request_id);
    show_sonner_toast(cancelled.message);
    await refresh_application_data();
  } catch (error) {
    show_sonner_toast(error instanceof Error ? error.message : 'Cancel failed.', true);
  }
});

function close_video_review_modal(): void {
  const player = get_element<HTMLVideoElement>('blurred_review_video_player');
  player.pause();
  player.removeAttribute('src');
  const review_overlay = get_element<HTMLDivElement>('video_review_overlay');
  if (!review_overlay.hidden) {
    review_overlay.hidden = true;
    release_modal_focus_trap();
  }
}

function close_legal_document_modal(): void {
  const legal_overlay = get_element<HTMLDivElement>('legal_doc_overlay');
  if (legal_overlay.hidden) {
    return;
  }
  legal_overlay.hidden = true;
  const auth_overlay = get_element<HTMLDivElement>('auth_modal_overlay');
  const settings_backdrop = get_element<HTMLDivElement>('settings_drawer_backdrop');
  if (!auth_overlay.hidden) {
    activate_modal_focus_trap(auth_overlay);
  } else if (!settings_backdrop.hidden) {
    activate_modal_focus_trap(get_element<HTMLElement>('settings_glass_drawer'));
  } else {
    release_modal_focus_trap();
  }
}

get_element<HTMLButtonElement>('close_video_review_button').addEventListener('click', close_video_review_modal);

get_element<HTMLButtonElement>('approve_reviewed_clip_button').addEventListener('click', async () => {
  if (!application_state.active_review_request_id) {
    return;
  }
  const approve_button = get_element<HTMLButtonElement>('approve_reviewed_clip_button');
  approve_button.disabled = true;
  try {
    const response = await submit_clip_approval_or_dispute({
      recon_request_id: application_state.active_review_request_id,
      decision: 'approve',
    });
    close_video_review_modal();
    show_sonner_toast(response.message);
    await refresh_application_data();
  } catch (error) {
    show_sonner_toast(error instanceof Error ? error.message : 'Approval failed.', true);
  } finally {
    approve_button.disabled = false;
  }
});

get_element<HTMLButtonElement>('submit_clip_dispute_button').addEventListener('click', async () => {
  if (!application_state.active_review_request_id) {
    return;
  }
  const dispute_button = get_element<HTMLButtonElement>('submit_clip_dispute_button');
  dispute_button.disabled = true;
  try {
    const reason = get_element<HTMLSelectElement>('dispute_reason_select').value as DisputeReason;
    const response = await submit_clip_approval_or_dispute({
      recon_request_id: application_state.active_review_request_id,
      decision: 'dispute',
      dispute_reason: reason,
    });
    close_video_review_modal();
    show_sonner_toast(response.message);
    await refresh_application_data();
  } catch (error) {
    show_sonner_toast(error instanceof Error ? error.message : 'Report failed.', true);
  } finally {
    dispute_button.disabled = false;
  }
});

get_element<HTMLButtonElement>('close_legal_doc_button').addEventListener('click', close_legal_document_modal);

// Top-Up, Profile, Community Suggestion, & Admin Forms
get_element<HTMLFormElement>('gcash_topup_form').addEventListener('submit', async (submit_event) => {
  submit_event.preventDefault();
  try {
    const bundle_key = get_element<HTMLSelectElement>('topup_bundle_select').value as 'starter_4' | 'commuter_10';
    const gcash_ref = get_element<HTMLInputElement>('topup_gcash_ref_input').value.trim();
    const topup_result = await submit_gcash_pass_bundle_topup({
      bundle_key,
      gcash_reference_number: gcash_ref,
    });
    get_element<HTMLFormElement>('gcash_topup_form').reset();
    show_sonner_toast(topup_result.message);
    await refresh_application_data();
  } catch (error) {
    show_sonner_toast(error instanceof Error ? error.message : 'Top-up failed.', true);
  }
});

get_element<HTMLFormElement>('profile_update_name_form').addEventListener('submit', async (submit_event) => {
  submit_event.preventDefault();
  try {
    const update_result = await update_user_profile_or_password({
      action: 'update_display_name',
      display_name: get_element<HTMLInputElement>('profile_new_name_input').value.trim(),
    });
    show_sonner_toast(update_result.message);
    await refresh_application_data();
  } catch (error) {
    show_sonner_toast(error instanceof Error ? error.message : 'Update failed.', true);
  }
});

get_element<HTMLFormElement>('profile_change_password_form').addEventListener('submit', async (submit_event) => {
  submit_event.preventDefault();
  try {
    const update_result = await update_user_profile_or_password({
      action: 'change_password',
      current_password: get_element<HTMLInputElement>('profile_current_password_input').value,
      new_password: get_element<HTMLInputElement>('profile_new_password_input').value,
    });
    get_element<HTMLFormElement>('profile_change_password_form').reset();
    show_sonner_toast(update_result.message);
  } catch (error) {
    show_sonner_toast(error instanceof Error ? error.message : 'Password change failed.', true);
  }
});

get_element<HTMLFormElement>('community_suggest_spot_form').addEventListener('submit', async (submit_event) => {
  submit_event.preventDefault();
  try {
    const suggestion_result = await submit_community_outdoor_spot_suggestion({
      location_name: get_element<HTMLInputElement>('suggest_spot_name_input').value.trim(),
      district_label: get_element<HTMLInputElement>('suggest_spot_district_input').value.trim(),
      exterior_vantage_note: get_element<HTMLInputElement>('suggest_spot_vantage_input').value.trim(),
      latitude: Number(get_element<HTMLInputElement>('suggest_spot_lat_input').value),
      longitude: Number(get_element<HTMLInputElement>('suggest_spot_lng_input').value),
    });
    get_element<HTMLFormElement>('community_suggest_spot_form').reset();
    show_sonner_toast(suggestion_result.message);
    await refresh_application_data();
  } catch (error) {
    show_sonner_toast(error instanceof Error ? error.message : 'Suggestion failed.', true);
  }
});

get_element<HTMLButtonElement>('admin_toggle_typhoon_button').addEventListener('click', async () => {
  if (!application_state.safety_status) {
    return;
  }
  try {
    await run_admin_operation({
      action: 'set_typhoon_pause',
      is_typhoon_pause_enabled: !application_state.safety_status.is_typhoon_pause_enabled,
    });
    show_sonner_toast('Weather pause updated');
    await refresh_application_data();
  } catch (error) {
    show_sonner_toast(error instanceof Error ? error.message : 'Update failed.', true);
  }
});

get_element<HTMLButtonElement>('admin_save_curfew_button').addEventListener('click', async () => {
  try {
    await run_admin_operation({
      action: 'set_curfew_hours',
      curfew_start_hour: Number(get_element<HTMLInputElement>('admin_curfew_start_input').value),
      curfew_end_hour: Number(get_element<HTMLInputElement>('admin_curfew_end_input').value),
    });
    show_sonner_toast('Curfew hours updated');
    await refresh_application_data();
  } catch (error) {
    show_sonner_toast(error instanceof Error ? error.message : 'Update failed.', true);
  }
});

get_element<HTMLButtonElement>('admin_grant_passes_button').addEventListener('click', async () => {
  try {
    await run_admin_operation({
      action: 'grant_beta_passes',
      mobile_number: get_element<HTMLInputElement>('admin_grant_mobile_input').value.trim(),
      pass_count: Number(get_element<HTMLInputElement>('admin_grant_pass_count_input').value),
    });
    show_sonner_toast('Beta passes granted');
    await refresh_application_data();
  } catch (error) {
    show_sonner_toast(error instanceof Error ? error.message : 'Grant failed.', true);
  }
});

get_element<HTMLFormElement>('admin_add_poi_form').addEventListener('submit', async (submit_event) => {
  submit_event.preventDefault();
  try {
    await run_admin_operation({
      action: 'add_point_of_interest',
      location_name: get_element<HTMLInputElement>('admin_poi_name_input').value.trim(),
      district_label: get_element<HTMLInputElement>('admin_poi_district_input').value.trim(),
      exterior_vantage_note: get_element<HTMLInputElement>('admin_poi_vantage_input').value.trim(),
      latitude: Number(get_element<HTMLInputElement>('admin_poi_lat_input').value),
      longitude: Number(get_element<HTMLInputElement>('admin_poi_lng_input').value),
    });
    get_element<HTMLFormElement>('admin_add_poi_form').reset();
    show_sonner_toast('Approved outdoor spot added');
    await refresh_application_data();
  } catch (error) {
    show_sonner_toast(error instanceof Error ? error.message : 'Could not add spot.', true);
  }
});

get_element<HTMLFormElement>('admin_add_vouchers_form').addEventListener('submit', async (submit_event) => {
  submit_event.preventDefault();
  try {
    const added = await run_admin_operation({
      action: 'add_voucher_codes',
      reward_label: get_element<HTMLInputElement>('admin_voucher_label_input').value.trim(),
      point_cost: Number(get_element<HTMLInputElement>('admin_voucher_cost_input').value),
      voucher_codes_text: get_element<HTMLTextAreaElement>('admin_voucher_codes_textarea').value,
    });
    get_element<HTMLFormElement>('admin_add_vouchers_form').reset();
    show_sonner_toast(`Added ${String(added.inserted_code_count ?? 0)} voucher code(s)`);
    await refresh_application_data();
  } catch (error) {
    show_sonner_toast(error instanceof Error ? error.message : 'Upload failed.', true);
  }
});

// Delegated Interactions
document.addEventListener('click', async (click_event) => {
  const target = click_event.target as HTMLElement | null;
  if (!target) {
    return;
  }

  const verdict_pill = target.closest<HTMLButtonElement>('[data-verdict-choice]');
  if (verdict_pill) {
    const chosen = verdict_pill.dataset.verdictChoice ?? '';
    application_state.selected_scout_verdict = application_state.selected_scout_verdict === chosen ? '' : chosen;
    document.querySelectorAll<HTMLButtonElement>('[data-verdict-choice]').forEach((button) => {
      button.classList.toggle('is_selected', button.dataset.verdictChoice === application_state.selected_scout_verdict);
    });
    return;
  }

  const star_toggle_button = target.closest<HTMLButtonElement>('[data-toggle-star-id]');
  if (star_toggle_button) {
    application_state.starred_spot_ids = toggle_starred_spot_id(Number(star_toggle_button.dataset.toggleStarId));
    render_starred_spots_strip();
    render_selected_spot_details();
    return;
  }

  const starred_select_button = target.closest<HTMLButtonElement>('[data-starred-select-id]');
  if (starred_select_button) {
    select_point_of_interest(Number(starred_select_button.dataset.starredSelectId), true);
    return;
  }

  const search_result_row = target.closest<HTMLButtonElement>('[data-search-lat]');
  if (search_result_row) {
    const lat = Number(search_result_row.dataset.searchLat);
    const lng = Number(search_result_row.dataset.searchLng);
    get_element<HTMLDivElement>('search_results_dropdown').hidden = true;
    document.body.classList.remove('is_mobile_search_open');
    get_element<HTMLButtonElement>('mobile_search_toggle_button').setAttribute('aria-expanded', 'false');
    if (application_state.active_tab === 'scout') {
      leaflet_map.setView([lat, lng], 15);
    } else {
      await pin_custom_public_location(lat, lng, true);
    }
    return;
  }

  if (!target.closest('#floating_search_shell') && !target.closest('#mobile_search_toggle_button')) {
    get_element<HTMLDivElement>('search_results_dropdown').hidden = true;
    document.body.classList.remove('is_mobile_search_open');
    get_element<HTMLButtonElement>('mobile_search_toggle_button').setAttribute('aria-expanded', 'false');
  }

  if (!target.closest('#restricted_legend_pill') && !target.closest('#mobile_zone_legend_toggle_button')) {
    get_element<HTMLDivElement>('restricted_legend_pill').classList.remove('is_mobile_open');
    get_element<HTMLButtonElement>('mobile_zone_legend_toggle_button').setAttribute('aria-expanded', 'false');
  }

  const legal_button = target.closest<HTMLButtonElement>('[data-legal-doc]');
  if (legal_button) {
    open_legal_document_modal(legal_button.dataset.legalDoc as 'how_it_works' | 'terms' | 'privacy');
    return;
  }

  const district_button = target.closest<HTMLButtonElement>('[data-district-filter]');
  if (district_button) {
    application_state.selected_district = district_button.dataset.districtFilter ?? 'All';
    render_district_pills();
    render_map_and_spot_dropdown();
    return;
  }

  const popup_request_button = target.closest<HTMLButtonElement>('[data-popup-request-spot-id]');
  if (popup_request_button) {
    const spot_id = Number(popup_request_button.dataset.popupRequestSpotId);
    leaflet_map.closePopup();
    select_point_of_interest(spot_id, false);
    switch_active_workspace_tab('requester');
    return;
  }

  const route_button = target.closest<HTMLButtonElement>('[data-route-lat]');
  if (route_button) {
    leaflet_map.closePopup();
    await show_scout_directions_to_spot(
      Number(route_button.dataset.routeLat),
      Number(route_button.dataset.routeLng),
      route_button.dataset.routeName ?? 'spot'
    );
    return;
  }

  const focus_spot_button = target.closest<HTMLButtonElement>('[data-focus-poi-id]');
  if (focus_spot_button) {
    const poi_id = Number(focus_spot_button.dataset.focusPoiId);
    const lat = Number(focus_spot_button.dataset.focusLat);
    const lng = Number(focus_spot_button.dataset.focusLng);
    if (poi_id > 0 && Number.isFinite(lat) && Number.isFinite(lng)) {
      focus_and_open_spot_on_map(poi_id, lat, lng);
    }
    return;
  }

  const claim_button = target.closest<HTMLButtonElement>('[data-claim-id]');
  if (claim_button) {
    if (claim_button.disabled) {
      return;
    }
    const original_label = claim_button.textContent ?? 'Claim';
    claim_button.disabled = true;
    claim_button.textContent = 'Claiming...';
    try {
      const target_lat = claim_button.dataset.claimLat !== undefined ? Number(claim_button.dataset.claimLat) : undefined;
      const target_lng = claim_button.dataset.claimLng !== undefined ? Number(claim_button.dataset.claimLng) : undefined;
      const gps_fix = await get_gps_fix_for_admin_or_scout(target_lat, target_lng);
      if (!application_state.user?.is_admin) {
        update_user_location_on_map(gps_fix, false);
      }
      const claimed = await claim_open_recon_request({
        recon_request_id: Number(claim_button.dataset.claimId),
        scout_latitude: gps_fix.latitude,
        scout_longitude: gps_fix.longitude,
        gps_accuracy_meters: gps_fix.accuracy_meters,
      });
      leaflet_map.closePopup();
      show_sonner_toast('Check claimed — 5 minutes to record');
      await refresh_application_data();
      await run_scout_radar_poll();
      switch_active_workspace_tab('scout');

      const claimed_assignment = application_state.scout_assignments.find(
        (item) => item.recon_request_id === claimed.recon_request_id
      );
      if (claimed_assignment) {
        if (application_state.user?.is_admin) {
          leaflet_map.setView([claimed_assignment.latitude, claimed_assignment.longitude], 16);
        } else {
          await show_scout_directions_to_spot(
            claimed_assignment.latitude,
            claimed_assignment.longitude,
            claimed_assignment.location_name
          );
        }
      }
    } catch (error) {
      show_sonner_toast(error instanceof Error ? error.message : 'Claim failed.', true);
    } finally {
      claim_button.disabled = false;
      claim_button.textContent = original_label;
    }
    return;
  }

  const open_camera_button = target.closest<HTMLButtonElement>('[data-open-camera-id]');
  if (open_camera_button) {
    await open_camera_studio_modal(
      Number(open_camera_button.dataset.openCameraId),
      (open_camera_button.dataset.cameraTag as ReconTag) ?? 'queue_length',
      open_camera_button.dataset.cameraVantage ?? '',
      open_camera_button.dataset.cameraNote ?? ''
    );
    return;
  }

  const guard_cancel_button = target.closest<HTMLButtonElement>('[data-guard-cancel-id]');
  if (guard_cancel_button) {
    if (guard_cancel_button.disabled) {
      return;
    }
    guard_cancel_button.disabled = true;
    try {
      const result = await report_unsafe_or_guard_cancellation(Number(guard_cancel_button.dataset.guardCancelId));
      show_sonner_toast(result.message);
      await refresh_application_data();
    } catch (error) {
      show_sonner_toast(error instanceof Error ? error.message : 'Cancel failed.', true);
    } finally {
      guard_cancel_button.disabled = false;
    }
    return;
  }

  const watch_button = target.closest<HTMLButtonElement>('[data-watch-clip-id]');
  if (watch_button) {
    const request_id = Number(watch_button.dataset.watchClipId);
    application_state.active_review_request_id = request_id;
    get_element<HTMLHeadingElement>('video_review_heading').textContent =
      watch_button.dataset.watchClipTitle ?? 'Live clip';
    const ai_summary = watch_button.dataset.watchAiSummary ?? '';
    const verdict = watch_button.dataset.watchVerdict ?? '';
    const summary_parts = [verdict ? `Scout verdict: ${verdict}` : '', ai_summary, 'Muted, faces blurred, 24h TTL'].filter(Boolean);
    get_element<HTMLParagraphElement>('video_review_ai_summary').textContent = summary_parts.join(' — ');
    const player = get_element<HTMLVideoElement>('blurred_review_video_player');
    player.src = `/api/stream_blurred_recon_video.php?recon_request_id=${request_id}&t=${Date.now()}`;
    get_element<HTMLDivElement>('video_review_controls_block').hidden =
      watch_button.dataset.watchClipStatus !== 'submitted';
    const review_overlay = get_element<HTMLDivElement>('video_review_overlay');
    review_overlay.hidden = false;
    activate_modal_focus_trap(review_overlay, get_element<HTMLButtonElement>('close_video_review_button'));
    return;
  }

  const redeem_button = target.closest<HTMLButtonElement>('[data-redeem-type]');
  if (redeem_button) {
    const mobile_number = get_element<HTMLInputElement>('reward_mobile_number_input').value.trim();
    try {
      const redeemed = await redeem_scout_points_for_reward({
        redemption_type: redeem_button.dataset.redeemType as 'prepaid_mobile_load' | 'merchant_egc_voucher',
        reward_label: redeem_button.dataset.redeemLabel ?? '',
        recipient_mobile_number: mobile_number,
      });
      show_sonner_toast(redeemed.voucher_code ? `Redeemed! Code: ${redeemed.voucher_code}` : redeemed.message);
      await refresh_application_data();
    } catch (error) {
      show_sonner_toast(error instanceof Error ? error.message : 'Redemption failed.', true);
    }
    return;
  }

  const copy_button = target.closest<HTMLButtonElement>('[data-copy-code]');
  if (copy_button) {
    const code = copy_button.dataset.copyCode ?? '';
    await navigator.clipboard?.writeText(code).catch(() => undefined);
    show_sonner_toast(`Copied ${code}`);
    return;
  }

  const review_topup_button = target.closest<HTMLButtonElement>('[data-review-topup-id]');
  if (review_topup_button) {
    try {
      await run_admin_operation({
        action: 'review_pass_topup',
        topup_id: Number(review_topup_button.dataset.reviewTopupId),
        decision: review_topup_button.dataset.decision,
      });
      show_sonner_toast('Top-up reviewed');
      await refresh_application_data();
    } catch (error) {
      show_sonner_toast(error instanceof Error ? error.message : 'Review failed.', true);
    }
    return;
  }

  const review_suggestion_button = target.closest<HTMLButtonElement>('[data-review-suggestion-id]');
  if (review_suggestion_button) {
    try {
      await run_admin_operation({
        action: 'review_spot_suggestion',
        suggestion_id: Number(review_suggestion_button.dataset.reviewSuggestionId),
        decision: review_suggestion_button.dataset.decision,
      });
      show_sonner_toast('Spot suggestion reviewed');
      await refresh_application_data();
    } catch (error) {
      show_sonner_toast(error instanceof Error ? error.message : 'Review failed.', true);
    }
    return;
  }

  const resolve_button = target.closest<HTMLButtonElement>('[data-resolve-dispute-id]');
  if (resolve_button) {
    try {
      await run_admin_operation({
        action: 'resolve_dispute',
        recon_request_id: Number(resolve_button.dataset.resolveDisputeId),
        resolution: resolve_button.dataset.resolution,
      });
      show_sonner_toast('Dispute resolved');
      await refresh_application_data();
    } catch (error) {
      show_sonner_toast(error instanceof Error ? error.message : 'Resolve failed.', true);
    }
    return;
  }

  const fulfill_button = target.closest<HTMLButtonElement>('[data-fulfill-load-id]');
  if (fulfill_button) {
    const redemption_id = Number(fulfill_button.dataset.fulfillLoadId);
    const ref_input = document.getElementById(`panel_load_ref_${redemption_id}`) as HTMLInputElement | null;
    const reference_number = ref_input?.value.trim() ?? '';
    if (!reference_number) {
      show_sonner_toast('Enter the telco load reference number first.', true);
      ref_input?.focus();
      return;
    }
    try {
      await run_admin_operation({
        action: 'fulfill_load_redemption',
        redemption_id,
        external_fulfillment_reference: reference_number,
      });
      show_sonner_toast('Prepaid load marked sent');
      await refresh_application_data();
    } catch (error) {
      show_sonner_toast(error instanceof Error ? error.message : 'Update failed.', true);
    }
  }
});

// Close dialogs on backdrop click or Escape key
document.querySelectorAll<HTMLDivElement>('.dialog_backdrop').forEach((backdrop) => {
  backdrop.addEventListener('click', (click_event) => {
    if (click_event.target === backdrop) {
      if (backdrop.id === 'camera_studio_overlay') {
        close_camera_studio_modal();
      } else if (backdrop.id === 'auth_modal_overlay') {
        close_auth_modal();
      } else if (backdrop.id === 'legal_doc_overlay') {
        close_legal_document_modal();
      } else if (backdrop.id === 'video_review_overlay') {
        close_video_review_modal();
      } else {
        backdrop.hidden = true;
      }
    }
  });
});

document.addEventListener('keydown', (key_event) => {
  if (key_event.key !== 'Escape') {
    return;
  }
  close_camera_studio_modal();
  const legal_modal = get_element<HTMLDivElement>('legal_doc_overlay');
  if (!legal_modal.hidden) {
    close_legal_document_modal();
    return;
  }
  const settings_backdrop = get_element<HTMLDivElement>('settings_drawer_backdrop');
  if (!settings_backdrop.hidden) {
    set_settings_drawer_open(false);
    return;
  }
  if (admin_dashboard_controller?.is_dashboard_open()) {
    admin_dashboard_controller.close_dashboard();
    return;
  }
  if (!get_element<HTMLDivElement>('auth_modal_overlay').hidden) {
    close_auth_modal();
    return;
  }
  close_video_review_modal();
});

// Boot PaCheck PH (PCPH)
landing_map_controller = initialize_interactive_philippines_landing_map(() => open_auth_modal('login'));
admin_dashboard_controller = initialize_admin_dashboard_controller({
  get_current_user_id: () => application_state.user?.user_id ?? null,
  show_toast: show_sonner_toast,
  refresh_main_app_state: refresh_application_data,
});
mobile_sheet_controller = initialize_mobile_bottom_sheet_controller(
  get_element<HTMLElement>('right_side_panel'),
  get_element<HTMLButtonElement>('mobile_sheet_snap_button')
);
apply_visual_theme(application_state.theme_mode);
set_active_map_layer(application_state.map_layer, false);
set_workspace_panel_visibility(window.innerWidth > 860);

void refresh_application_data();
void initialize_whole_map_restricted_vector_layer();

if (navigator.permissions && navigator.geolocation) {
  navigator.permissions
    .query({ name: 'geolocation' })
    .then((status) => {
      if (status.state === 'granted' && application_state.authenticated) {
        void get_fresh_gps_fix()
          .then((fix) => update_user_location_on_map(fix, false))
          .catch(() => undefined);
      }
    })
    .catch(() => undefined);
}
