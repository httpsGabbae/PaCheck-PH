import type * as LeafletNamespace from 'leaflet';

declare const L: typeof LeafletNamespace;

import type { AdminDashboardController } from './admin_dashboard_overview_and_logs_panel.js';
import {
  initialize_interactive_philippines_landing_map,
  is_coordinate_inside_philippines_archipelago,
  PHILIPPINES_ARCHIPELAGO_WINDOW_RING,
  PHILIPPINES_VIEWPORT_BOUNDS_PAIR,
  WORLD_OUTER_RING,
  type LandingMapController,
} from './interactive_philippines_landing_map.js';
import {
  build_external_navigation_urls,
  choose_default_travel_mode,
  format_route_distance_and_duration,
  format_short_distance_meters,
} from './build_directions_links_and_mode_helpers.js';
import {
  build_live_notification_feed,
  filter_live_notifications,
  resolve_user_close_pin_radius_meters,
  type LiveNotificationFilter,
  type LiveNotificationItem,
} from './build_live_notification_feed.js';
import {
  ApiHttpRequestError,
  claim_open_recon_request,
  convert_scout_points_to_check_passes,
  create_live_recon_request,
  fetch_approved_points_of_interest,
  fetch_capped_directions_route,
  fetch_current_account_and_activity,
  fetch_shared_sighting_preview,
  poll_nearby_open_recon_requests,
  redeem_scout_points_for_reward,
  report_unsafe_or_guard_cancellation,
  resolve_and_validate_custom_pin,
  run_admin_operation,
  submit_authentication_request,
  submit_beta_access_request,
  submit_clip_approval_or_dispute,
  submit_community_outdoor_spot_suggestion,
  submit_gcash_pass_bundle_topup,
  unlock_fresh_recon_clip,
  update_user_profile_or_password,
} from './micro_recon_api_client.js';
import type {
  AccountLedgerEntry,
  ActiveScoutHeatZoneCell,
  AdminOperationalQueues,
  ApprovedPointOfInterest,
  AvailableEgcVoucherOption,
  BetaAccessConfig,
  CustomPinnedLocation,
  DirectionsTravelMode,
  DisputeReason,
  GpsCoordinateFix,
  GuestLiveSightingPreview,
  LegalDocumentVersionSummary,
  UserLegalComplianceSnapshot,
  NearbyOpenReconRequest,
  PassBundleTopupRecord,
  ReconRequestRecord,
  ReconTag,
  RestrictedZoneBox,
  RestrictedZoneKind,
  RewardRedemptionRecord,
  SafetyStatus,
  ScoutAssignmentRecord,
  SharedSightingPreviewResponse,
  UnlockedClipRecord,
  UserAccountSnapshot,
} from './micro_recon_api_types.js';
import {
  load_browser_notifications_enabled,
  load_foreground_location_disclosure_accepted,
  load_read_notification_ids,
  load_saved_language,
  load_saved_map_layer,
  load_saved_theme_mode,
  load_sound_alerts_enabled,
  load_starred_spot_ids,
  play_gentle_notification_ping,
  save_browser_notifications_enabled,
  save_foreground_location_disclosure_accepted,
  save_map_layer,
  save_read_notification_ids,
  save_session_active_hint,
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
  get_map_popup_layout_options,
  initialize_mobile_bottom_sheet_controller,
  initialize_mobile_visual_viewport_keyboard_tracker,
  release_modal_focus_trap,
  type MobileBottomSheetController,
} from './mobile_bottom_sheet_and_modal_focus_controller.js';

const IS_LOCAL_DEVELOPMENT_HOST = ['localhost', '127.0.0.1'].includes(window.location.hostname);
const IS_TOUCH_COARSE_POINTER = window.matchMedia('(pointer: coarse)').matches;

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
type AppWorkspaceMode = 'requester' | 'scout';

interface ApplicationState {
  active_tab: WorkspaceTab;
  theme_mode: VisualThemeMode;
  map_layer: PreferredMapLayer;
  mapbox_access_token: string;
  language: SupportedLanguage;
  sound_alerts_enabled: boolean;
  browser_notifications_enabled: boolean;
  is_workspace_panel_visible: boolean;
  starred_spot_ids: number[];
  authenticated: boolean;
  user: UserAccountSnapshot | null;
  legal_versions: { terms: LegalDocumentVersionSummary | null; privacy: LegalDocumentVersionSummary | null } | null;
  legal_compliance: UserLegalComplianceSnapshot | null;
  safety_status: SafetyStatus | null;
  beta_access_config: BetaAccessConfig | null;
  points_of_interest: ApprovedPointOfInterest[];
  restricted_zones: RestrictedZoneBox[];
  guest_live_sightings: GuestLiveSightingPreview[];
  active_scout_heat_zones: ActiveScoutHeatZoneCell[];
  selected_district: string;
  search_query: string;
  selected_poi_id: number | null;
  custom_pinned_location: CustomPinnedLocation | null;
  is_verifying_custom_pin: boolean;
  selected_recon_tag: ReconTag;
  selected_reward_subtab: 'load' | 'egc' | 'topup' | 'history';
  available_egc_catalog: AvailableEgcVoucherOption[];
  requester_requests: ReconRequestRecord[];
  unlocked_clips: UnlockedClipRecord[];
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
  browser_notifications_enabled: load_browser_notifications_enabled(),
  is_workspace_panel_visible: false,
  starred_spot_ids: load_starred_spot_ids(),
  authenticated: false,
  user: null,
  legal_versions: null,
  legal_compliance: null,
  safety_status: null,
  beta_access_config: null,
  points_of_interest: [],
  restricted_zones: [],
  guest_live_sightings: [],
  active_scout_heat_zones: [],
  selected_district: 'All',
  search_query: '',
  selected_poi_id: null,
  custom_pinned_location: null,
  is_verifying_custom_pin: false,
  selected_recon_tag: 'queue_length',
  selected_reward_subtab: 'load',
  available_egc_catalog: [],
  requester_requests: [],
  unlocked_clips: [],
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
let requester_auto_refresh_interval_ms = 0;
let active_foreground_gps_watch_id: number | null = null;
let active_foreground_gps_watch_is_coarse = false;
let live_user_gps_fix: GpsCoordinateFix | null = null;
let has_auto_centered_on_live_gps = false;
let active_notification_filter: LiveNotificationFilter = 'all';
let latest_live_notifications: LiveNotificationItem[] = [];
let has_seeded_live_notifications = false;
const read_notification_ids = new Set<string>(load_read_notification_ids());
const known_live_notification_ids = new Set<string>();
let place_search_debounce_id: number | null = null;
let landing_map_controller: LandingMapController | null = null;
let admin_dashboard_controller: AdminDashboardController | null = null;
let admin_dashboard_load_promise: Promise<AdminDashboardController | null> | null = null;
let mobile_sheet_controller: MobileBottomSheetController | null = null;
let service_worker_registration: ServiceWorkerRegistration | null = null;
let latest_custom_pin_sequence = 0;
let active_pin_abort_controller: AbortController | null = null;
let is_refreshing_application_data = false;
let is_scout_radar_polling = false;
let is_switching_app_mode = false;
let has_synced_initial_server_mode = false;
let mode_transition_fade_timer_id: number | null = null;
let mode_transition_hide_timer_id: number | null = null;
let mode_transition_complete_callback: (() => void) | null = null;
let last_applied_language: SupportedLanguage | null = null;
let cached_browser_gps_fix: { fix: GpsCoordinateFix; captured_at_ms: number } | null = null;
const spot_markers_by_poi_id = new Map<number, LeafletNamespace.CircleMarker>();
const dirty_workspace_tabs = new Set<WorkspaceTab>();
const last_rendered_signatures: Record<string, string> = {};
let active_shared_sighting_preview: SharedSightingPreviewResponse | null = null;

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
  const normalized_message = message_text.trim();
  // Replace any existing identical or active error toast so banners never stack over the map.
  Array.from(toast_stack.children).forEach((existing_node) => {
    const existing_el = existing_node as HTMLElement;
    if (existing_el.dataset.toastText === normalized_message || (is_error && existing_el.classList.contains('is_error'))) {
      existing_el.remove();
    }
  });

  const toast_item = document.createElement('div');
  toast_item.className = is_error ? 'sonner_toast_item is_error' : 'sonner_toast_item';
  toast_item.dataset.toastText = normalized_message;
  toast_item.innerHTML = `<span class="sonner_toast_dot" aria-hidden="true"></span><span>${escape_html(normalized_message)}</span>`;
  toast_stack.appendChild(toast_item);

  while (toast_stack.children.length > 2) {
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

function sync_theme_reactive_brand_logos(theme_mode: VisualThemeMode): void {
  document.querySelectorAll<HTMLImageElement>('img.brand_logo_theme_reactive').forEach((logo_image) => {
    const target_src =
      theme_mode === 'dark' ? logo_image.dataset.logoDark : logo_image.dataset.logoLight;
    if (target_src && logo_image.getAttribute('src') !== target_src) {
      logo_image.setAttribute('src', target_src);
    }
  });
}

function apply_visual_theme(theme_mode: VisualThemeMode): void {
  application_state.theme_mode = theme_mode;
  save_theme_mode(theme_mode);
  document.documentElement.dataset.theme = theme_mode;

  const meta_theme = document.getElementById('meta_theme_color') as HTMLMetaElement | null;
  if (meta_theme) {
    meta_theme.content = theme_mode === 'dark' ? PALETTE_OBSIDIAN : PALETTE_WHITE;
  }

  sync_theme_reactive_brand_logos(theme_mode);

  document.querySelectorAll<HTMLButtonElement>('[data-theme-choice]').forEach((theme_button) => {
    theme_button.classList.toggle('is_active', theme_button.dataset.themeChoice === theme_mode);
  });

  landing_map_controller?.refresh_theme_colors();
  if (leaflet_map && application_state.map_layer === 'street') {
    set_active_map_layer('street', false);
  }
  refresh_whole_area_zone_appearance();
}

function sanitize_auth_mobile_or_admin_input(raw_input_value: string, is_register_mode: boolean): string {
  if (is_register_mode) {
    return raw_input_value.replace(/\D+/g, '').slice(0, 11);
  }
  return raw_input_value.replace(/[^a-zA-Z0-9._-]/g, '').slice(0, 32);
}

function set_auth_modal_mode(mode: 'login' | 'register'): void {
  application_state.auth_mode = mode;
  const is_register = mode === 'register';

  get_element<HTMLHeadingElement>('auth_modal_heading').textContent = is_register
    ? 'Create your PaCheck PH account'
    : 'Sign in to PaCheck PH';
  get_element<HTMLParagraphElement>('auth_modal_subheading').textContent = is_register
    ? 'New pilot accounts start with 3 free Check Passes.'
    : 'Enter your Philippine mobile number or username to open the map.';
  get_element<HTMLDivElement>('register_name_group').hidden = !is_register;
  get_element<HTMLDivElement>('register_confirm_password_group').hidden = !is_register;
  get_element<HTMLLabelElement>('register_terms_consent_row').hidden = !is_register;
  get_element<HTMLDetailsElement>('auth_forgot_password_help').hidden = is_register;

  const display_name_input = get_element<HTMLInputElement>('auth_display_name_input');
  const confirm_password_input = get_element<HTMLInputElement>('auth_confirm_password_input');
  const auth_mobile_input = get_element<HTMLInputElement>('auth_mobile_input');
  const auth_mobile_label = get_element<HTMLLabelElement>('auth_mobile_input_label');
  display_name_input.required = is_register;
  confirm_password_input.required = is_register;
  auth_mobile_input.inputMode = is_register ? 'numeric' : 'text';
  auth_mobile_input.maxLength = is_register ? 11 : 32;
  auth_mobile_label.textContent = is_register
    ? 'PH mobile number (09XXXXXXXXX)'
    : 'Mobile number or username';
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

function set_beta_request_feedback(error_message: string, success_message = ''): void {
  const error_banner = get_element<HTMLParagraphElement>('beta_request_error_banner');
  const success_banner = get_element<HTMLParagraphElement>('beta_request_success_banner');
  error_banner.textContent = error_message;
  error_banner.hidden = error_message === '';
  success_banner.textContent = success_message;
  success_banner.hidden = success_message === '';
}

function open_beta_access_request_modal(): void {
  close_auth_modal();
  set_beta_request_feedback('');
  const modal_overlay = get_element<HTMLDivElement>('beta_access_request_overlay');
  modal_overlay.hidden = false;
  document.body.classList.add('has_open_modal');
  activate_modal_focus_trap(modal_overlay, get_element<HTMLInputElement>('beta_request_name_input'));
}

function close_beta_access_request_modal(): void {
  const modal_overlay = get_element<HTMLDivElement>('beta_access_request_overlay');
  if (modal_overlay.hidden) {
    return;
  }
  modal_overlay.hidden = true;
  document.body.classList.remove('has_open_modal');
  release_modal_focus_trap();
}

function sync_beta_access_and_apk_ui(): void {
  const config = application_state.beta_access_config;
  const is_invite_only = config?.is_invite_only_beta_enabled ?? true;
  const contact_email = config?.beta_contact_email || 'support@pacheck.ph';
  const apk_version = config?.apk_version_label || '1.0.0-beta';
  const apk_available = config?.apk_available ?? false;
  const apk_sha256 = config?.apk_sha256_checksum || '';

  const register_header_btn = get_element<HTMLButtonElement>('landing_open_register_button');
  const request_header_btn = get_element<HTMLButtonElement>('landing_open_request_access_button');
  register_header_btn.hidden = is_invite_only;
  request_header_btn.hidden = false;

  const hero_primary_cta = get_element<HTMLButtonElement>('landing_hero_primary_cta');
  if (is_invite_only) {
    hero_primary_cta.textContent = 'Request beta access';
    hero_primary_cta.dataset.openAuthMode = 'beta_request';
  } else {
    hero_primary_cta.textContent = 'Check a street';
    hero_primary_cta.dataset.openAuthMode = 'register';
  }

  const mailto_link = get_element<HTMLAnchorElement>('beta_request_mailto_link');
  mailto_link.href = `mailto:${encodeURIComponent(contact_email)}?subject=${encodeURIComponent('PaCheck PH Beta Access & Android APK')}`;

  const apk_hint = get_element<HTMLParagraphElement>('settings_android_apk_hint');
  const apk_download_link = get_element<HTMLAnchorElement>('settings_download_android_apk_link');
  if (apk_available) {
    apk_hint.textContent = apk_sha256
      ? `Version ${apk_version} · SHA-256: ${apk_sha256.slice(0, 12)}...`
      : `Version ${apk_version} · Direct Android APK for approved beta testers.`;
    apk_download_link.textContent = 'Download APK';
    apk_download_link.classList.remove('is_disabled');
  } else {
    apk_hint.textContent = `Build ${apk_version} is being prepared. Contact ${contact_email} if you need an updated APK.`;
    apk_download_link.textContent = 'Check APK';
  }
}

function set_settings_drawer_open(is_open: boolean): void {
  const backdrop = get_element<HTMLDivElement>('settings_drawer_backdrop');
  const trigger = get_element<HTMLButtonElement>('open_settings_drawer_button');
  const mobile_menu_trigger = document.getElementById('mobile_dock_menu_button') as HTMLButtonElement | null;
  backdrop.hidden = !is_open;
  trigger.setAttribute('aria-expanded', String(is_open));
  mobile_menu_trigger?.setAttribute('aria-expanded', String(is_open));
  mobile_menu_trigger?.classList.toggle('is_active', is_open);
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

async function ensure_admin_dashboard_controller_loaded(): Promise<AdminDashboardController | null> {
  if (!application_state.user?.is_admin) {
    return null;
  }
  if (admin_dashboard_controller) {
    return admin_dashboard_controller;
  }
  if (!admin_dashboard_load_promise) {
    admin_dashboard_load_promise = import('./admin_dashboard_overview_and_logs_panel.js')
      .then((admin_module) => {
        admin_dashboard_controller = admin_module.initialize_admin_dashboard_controller({
          get_current_user_id: () => application_state.user?.user_id ?? null,
          show_toast: show_sonner_toast,
          refresh_main_app_state: refresh_application_data,
        });
        admin_dashboard_controller.set_admin_access_visible(Boolean(application_state.user?.is_admin));
        return admin_dashboard_controller;
      })
      .catch(() => {
        admin_dashboard_load_promise = null;
        return null;
      });
  }
  return admin_dashboard_load_promise;
}

function ensure_landing_map_initialized(): LandingMapController {
  if (!landing_map_controller) {
    landing_map_controller = initialize_interactive_philippines_landing_map(() => open_auth_modal('login'));
    if (application_state.mapbox_access_token !== '') {
      landing_map_controller.set_mapbox_token(application_state.mapbox_access_token);
    }
  }
  return landing_map_controller;
}

function sync_authenticated_view_mode(): void {
  save_session_active_hint(application_state.authenticated);
  const was_restoring_session = document.documentElement.classList.contains('is_restoring_app_session');
  document.documentElement.classList.remove('is_restoring_app_session');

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
    const workspace_map = ensure_workspace_leaflet_map_initialized();
    void initialize_whole_map_restricted_vector_layer();
    if (application_state.user?.is_admin) {
      void ensure_admin_dashboard_controller_loaded();
    }
    const sync_map_viewport = () => {
      workspace_map.invalidateSize({ animate: false, pan: false });
      workspace_map.setView(workspace_map.getCenter(), workspace_map.getZoom(), { animate: false });
      mobile_sheet_controller?.sync_viewport_layout();
      position_segmented_thumb();
    };
    window.requestAnimationFrame(() => {
      window.requestAnimationFrame(sync_map_viewport);
    });
    window.setTimeout(sync_map_viewport, 140);
    window.setTimeout(sync_map_viewport, 380);
    void initialize_automatic_foreground_location_on_workspace_enter();
    return;
  }

  stop_automatic_foreground_location_tracking();
  live_user_gps_fix = null;
  has_auto_centered_on_live_gps = false;
  has_seeded_live_notifications = false;
  known_live_notification_ids.clear();
  set_notification_center_open(false);
  close_foreground_location_disclosure_modal();
  sync_requester_auto_refresh();

  landing_shell.hidden = false;
  app_workspace.hidden = true;
  set_settings_drawer_open(false);
  admin_dashboard_controller?.close_dashboard();
  document.body.classList.remove('view_mode_app', 'is_mobile_search_open');
  document.body.classList.add('view_mode_landing');
  const active_landing_map = ensure_landing_map_initialized();
  active_landing_map.invalidate_layout();
  active_landing_map.render_guest_live_sightings(application_state.guest_live_sightings);
  if (was_restoring_session) {
    show_sonner_toast('Session expired — please sign in again.');
  }
}

function apply_language_copy(): void {
  last_applied_language = application_state.language;
  const copy = get_copy();
  get_element<HTMLInputElement>('spot_search_input').placeholder = copy.search_placeholder;
  get_element<HTMLSpanElement>('locate_me_label').textContent = copy.where_am_i;
  get_element<HTMLButtonElement>('tab_label_check').textContent = copy.tab_check;
  get_element<HTMLButtonElement>('tab_label_earn').textContent = copy.tab_earn;
  const wallet_tab_label = application_state.is_scout_on_duty ? copy.tab_rewards : copy.tab_passes;
  get_element<HTMLButtonElement>('tab_label_rewards').textContent = wallet_tab_label;
  get_element<HTMLButtonElement>('admin_mode_tab_button').textContent = copy.tab_admin;
  get_element<HTMLSpanElement>('mobile_dock_check_label').textContent = copy.tab_check;
  get_element<HTMLSpanElement>('mobile_dock_earn_label').textContent = copy.tab_earn;
  get_element<HTMLSpanElement>('mobile_dock_rewards_label').textContent = wallet_tab_label;
  get_element<HTMLSpanElement>('mobile_dock_admin_label').textContent = copy.tab_admin;
  get_element<HTMLSpanElement>('mobile_dock_menu_label').textContent = copy.tab_menu;
  document.querySelectorAll<HTMLButtonElement>('[data-switch-app-mode="requester"] .mode_switcher_option_label').forEach((el) => {
    el.textContent = copy.mode_requester;
  });
  document.querySelectorAll<HTMLButtonElement>('[data-switch-app-mode="scout"] .mode_switcher_option_label').forEach((el) => {
    el.textContent = copy.mode_scout;
  });
  get_element<HTMLLabelElement>('label_step_pick_spot').textContent = copy.step_pick_spot;
  get_element<HTMLSpanElement>('label_step_what_to_see').textContent = copy.step_what_to_see;
  get_element<HTMLLabelElement>('label_step_note').textContent = copy.step_note_label;
  get_element<HTMLButtonElement>('create_recon_request_button').textContent = copy.request_button;
  get_element<HTMLHeadingElement>('scout_radar_heading').textContent = copy.scout_radar_title;
  get_element<HTMLSpanElement>('toggle_scout_duty_label').textContent = application_state.is_scout_on_duty
    ? copy.scout_on_duty
    : copy.scout_off_duty;
  get_element<HTMLSpanElement>('mobile_quick_scout_duty_label').textContent = application_state.is_scout_on_duty
    ? copy.scout_on_duty
    : 'Scout';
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
  const notifications_heading = document.getElementById('notification_center_heading');
  if (notifications_heading) {
    notifications_heading.textContent = copy.notifications_title;
  }
  const mark_all_read_button = document.getElementById('mark_all_notifications_read_button');
  if (mark_all_read_button) {
    mark_all_read_button.textContent = copy.notifications_mark_all_read;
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
    get_element<HTMLDivElement>('mobile_starred_quick_popover').hidden = true;
    get_element<HTMLButtonElement>('mobile_starred_quick_button').setAttribute('aria-expanded', 'false');
  }
  const toggle_button = get_element<HTMLButtonElement>('toggle_workspace_panel_button');
  const toggle_label = get_element<HTMLSpanElement>('toggle_workspace_panel_label');
  toggle_button.setAttribute('aria-expanded', String(is_visible));
  toggle_label.textContent = is_visible ? 'Hide' : 'Workspace';
  sync_mobile_dock_and_quick_bars();
  if (is_visible) {
    window.requestAnimationFrame(position_segmented_thumb);
  }
}

function set_selected_recon_tag(next_tag: ReconTag): void {
  application_state.selected_recon_tag = next_tag;
  document.querySelectorAll<HTMLButtonElement>('#drawer_panel_requester .choice_pill[data-tag]').forEach((button) => {
    const is_chosen = button.dataset.tag === next_tag;
    button.classList.toggle('is_selected', is_chosen);
    button.setAttribute('aria-pressed', String(is_chosen));
  });
  document.querySelectorAll<HTMLButtonElement>('[data-popup-tag]').forEach((popup_tag_button) => {
    const is_chosen = popup_tag_button.dataset.popupTag === next_tag;
    popup_tag_button.classList.toggle('is_selected', is_chosen);
    popup_tag_button.setAttribute('aria-pressed', String(is_chosen));
  });
}

function sync_mobile_dock_and_quick_bars(): void {
  const is_admin_account = Boolean(application_state.authenticated && application_state.user?.is_admin);
  get_element<HTMLButtonElement>('mobile_dock_admin_button').hidden = !is_admin_account;

  document.querySelectorAll<HTMLButtonElement>('[data-mobile-dock-tab]').forEach((dock_button) => {
    const tab_key = dock_button.dataset.mobileDockTab as WorkspaceTab;
    const is_active_panel_tab = application_state.is_workspace_panel_visible && application_state.active_tab === tab_key;
    dock_button.classList.toggle('is_active', is_active_panel_tab);
    dock_button.setAttribute('aria-expanded', String(is_active_panel_tab));
  });

  const submitted_ready_clips = application_state.requester_requests.filter(
    (record) => record.request_status === 'submitted' && Number(record.has_playable_video) === 1
  );
  const waiting_open_requests = application_state.requester_requests.filter(
    (record) => record.request_status === 'open' || record.request_status === 'claimed'
  );
  const check_badge = get_element<HTMLSpanElement>('mobile_dock_check_badge');
  const check_badge_count = submitted_ready_clips.length > 0 ? submitted_ready_clips.length : waiting_open_requests.length;
  check_badge.textContent = String(check_badge_count);
  check_badge.hidden = check_badge_count === 0;
  check_badge.classList.toggle('is_ready', submitted_ready_clips.length > 0);

  const active_scout_claims = application_state.scout_assignments.filter(
    (item) => item.request_status === 'claimed' || item.request_status === 'processing_video'
  );
  const scout_badge = get_element<HTMLSpanElement>('mobile_dock_scout_badge');
  const scout_badge_count = active_scout_claims.length + application_state.nearby_open_requests.length;
  scout_badge.textContent = String(scout_badge_count);
  scout_badge.hidden = scout_badge_count === 0;
  scout_badge.classList.toggle('is_ready', active_scout_claims.length > 0);
  get_element<HTMLSpanElement>('mobile_dock_scout_live_dot').hidden =
    !application_state.is_scout_on_duty || scout_badge_count > 0;

  const quick_scout_button = get_element<HTMLButtonElement>('mobile_quick_scout_duty_button');
  quick_scout_button.hidden = true;
  quick_scout_button.classList.toggle('is_on_duty', application_state.is_scout_on_duty);
  quick_scout_button.setAttribute('aria-pressed', String(application_state.is_scout_on_duty));
  get_element<HTMLSpanElement>('mobile_quick_scout_duty_label').textContent = application_state.is_scout_on_duty
    ? get_copy().scout_on_duty
    : 'Scout';

  const admin_badge = get_element<HTMLSpanElement>('mobile_dock_admin_badge');
  const pending_admin_count =
    (application_state.admin_queues?.disputed_clips.length ?? 0) +
    (application_state.admin_queues?.pending_pass_topups?.length ?? 0) +
    (application_state.admin_queues?.pending_spot_suggestions?.length ?? 0) +
    (application_state.admin_queues?.pending_load_redemptions.length ?? 0);
  admin_badge.textContent = String(pending_admin_count);
  admin_badge.hidden = !is_admin_account || pending_admin_count === 0;

  const status_bar = get_element<HTMLDivElement>('mobile_quick_status_bar');
  if (!application_state.authenticated || application_state.is_workspace_panel_visible) {
    status_bar.hidden = true;
    status_bar.innerHTML = '';
    return;
  }

  // Strictly scope mobile quick status bar to the active role (Ready-Clip Banner handles ready clips in Scout Mode).
  if (application_state.is_scout_on_duty) {
    if (active_scout_claims.length > 0) {
      const active_claim = active_scout_claims[0];
      status_bar.innerHTML = `
        <div class="mobile_status_bar_copy">
          <span class="meta_dot_live" aria-hidden="true"></span>
          <span class="mobile_status_bar_text">Claimed: <strong>${escape_html(active_claim.location_name)}</strong> (${escape_html(format_remaining_minutes(active_claim.claim_expires_at))})</span>
        </div>
        <div class="inline_group">
          <button type="button" class="secondary_outline_button mobile_status_bar_btn"
            data-route-lat="${active_claim.latitude}"
            data-route-lng="${active_claim.longitude}"
            data-route-name="${escape_html(active_claim.location_name)}">
            Route
          </button>
          <button type="button" class="primary_accent_button mobile_status_bar_btn"
            data-open-camera-id="${active_claim.recon_request_id}"
            data-camera-tag="${active_claim.recon_tag}"
            data-camera-vantage="${escape_html(active_claim.exterior_vantage_note)}"
            data-camera-note="${escape_html(active_claim.requester_note ?? '')}">
            Camera
          </button>
        </div>
      `;
      status_bar.hidden = false;
      return;
    }
    status_bar.hidden = true;
    status_bar.innerHTML = '';
    return;
  }

  if (submitted_ready_clips.length > 0) {
    const ready_clip = submitted_ready_clips[0];
    const ai_summary_attr = ready_clip.ai_match_summary ? escape_html(ready_clip.ai_match_summary) : '';
    status_bar.innerHTML = `
      <div class="mobile_status_bar_copy">
        <span class="meta_dot_live" aria-hidden="true"></span>
        <span class="mobile_status_bar_text">Clip ready: <strong>${escape_html(ready_clip.location_name)}</strong></span>
      </div>
      <button type="button" class="primary_accent_button mobile_status_bar_btn"
        data-watch-clip-id="${ready_clip.recon_request_id}"
        data-watch-clip-status="${ready_clip.request_status}"
        data-watch-clip-title="${escape_html(ready_clip.location_name)}"
        data-watch-ai-summary="${ai_summary_attr}"
        data-watch-verdict="${escape_html(ready_clip.scout_quick_verdict ?? '')}">
        Watch clip
      </button>
    `;
    status_bar.hidden = false;
    return;
  }

  if (waiting_open_requests.length > 0) {
    const active_request = waiting_open_requests[0];
    const state_prefix = active_request.request_status === 'claimed' ? 'Scout filming' : 'Waiting';
    status_bar.innerHTML = `
      <div class="mobile_status_bar_copy">
        <span class="meta_dot_idle" aria-hidden="true"></span>
        <span class="mobile_status_bar_text">${state_prefix}: <strong>${escape_html(active_request.location_name)}</strong> (${escape_html(format_remaining_minutes(active_request.request_expires_at))})</span>
      </div>
      <button type="button" class="secondary_outline_button mobile_status_bar_btn" data-popup-open-panel="requester">
        View
      </button>
    `;
    status_bar.hidden = false;
    return;
  }

  status_bar.hidden = true;
  status_bar.innerHTML = '';
}

function flush_dirty_workspace_tab(target_tab: WorkspaceTab): void {
  if (!dirty_workspace_tabs.has(target_tab)) {
    return;
  }
  dirty_workspace_tabs.delete(target_tab);
  if (target_tab === 'requester') {
    render_requester_clips_list(true);
  } else if (target_tab === 'scout') {
    render_scout_view(true);
  } else if (target_tab === 'rewards') {
    render_rewards_view(true);
  } else if (target_tab === 'admin') {
    render_admin_view(true);
  }
}

function get_active_app_mode(): AppWorkspaceMode {
  return application_state.is_scout_on_duty ? 'scout' : 'requester';
}

function find_active_blocking_scout_assignment(): ScoutAssignmentRecord | undefined {
  return application_state.scout_assignments.find(
    (item) => item.request_status === 'claimed' || item.request_status === 'processing_video'
  );
}

function find_ready_requester_clip(): ReconRequestRecord | undefined {
  const submitted_ready = application_state.requester_requests.find(
    (record) => record.request_status === 'submitted' && Number(record.has_playable_video) === 1
  );
  if (submitted_ready) {
    return submitted_ready;
  }
  return application_state.requester_requests.find((record) => Number(record.has_playable_video) === 1);
}

function show_mode_switch_status_banner(message: string): void {
  const banner = get_element<HTMLDivElement>('mode_switch_status_banner');
  get_element<HTMLSpanElement>('mode_switch_status_banner_text').textContent = message;
  banner.hidden = false;
}

function hide_mode_switch_status_banner(): void {
  get_element<HTMLDivElement>('mode_switch_status_banner').hidden = true;
}

function render_scout_ready_clip_banner(): void {
  const ready_banner = get_element<HTMLDivElement>('scout_ready_clip_banner');
  if (!application_state.authenticated || !application_state.is_scout_on_duty) {
    ready_banner.hidden = true;
    return;
  }
  const ready_clip = find_ready_requester_clip();
  if (!ready_clip) {
    ready_banner.hidden = true;
    return;
  }
  get_element<HTMLSpanElement>('scout_ready_clip_banner_text').textContent =
    'Your street clip is ready — Switch to Requester Mode to watch';
  ready_banner.hidden = false;
}

function dismiss_mode_transition_overlay(): void {
  if (mode_transition_fade_timer_id !== null) {
    window.clearTimeout(mode_transition_fade_timer_id);
    mode_transition_fade_timer_id = null;
  }
  if (mode_transition_hide_timer_id !== null) {
    window.clearTimeout(mode_transition_hide_timer_id);
    mode_transition_hide_timer_id = null;
  }
  const overlay = get_element<HTMLDivElement>('mode_transition_overlay');
  overlay.classList.remove('is_exiting');
  overlay.hidden = true;
  const pending_callback = mode_transition_complete_callback;
  mode_transition_complete_callback = null;
  pending_callback?.();
}

function play_mode_transition_overlay(target_mode: AppWorkspaceMode, on_complete?: () => void): void {
  dismiss_mode_transition_overlay();
  if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    on_complete?.();
    return;
  }
  const overlay = get_element<HTMLDivElement>('mode_transition_overlay');
  const headline = get_element<HTMLElement>('mode_transition_headline');
  overlay.dataset.transitionMode = target_mode;
  headline.textContent =
    target_mode === 'scout'
      ? 'Scout Mode Active · Radar On'
      : 'Requester Mode · Tap Any Street';
  mode_transition_complete_callback = on_complete ?? null;
  overlay.classList.remove('is_exiting');
  overlay.hidden = false;
  void overlay.offsetWidth;

  mode_transition_fade_timer_id = window.setTimeout(() => {
    overlay.classList.add('is_exiting');
  }, 520);
  mode_transition_hide_timer_id = window.setTimeout(() => {
    dismiss_mode_transition_overlay();
  }, 650);
}

function sync_mode_switcher_controls(): void {
  const active_mode = get_active_app_mode();
  const is_scout = active_mode === 'scout';
  get_element<HTMLDivElement>('main_app_workspace').dataset.appMode = active_mode;

  document.querySelectorAll<HTMLDivElement>('[data-mode-switcher-pill]').forEach((switcher_pill) => {
    switcher_pill.dataset.activeMode = active_mode;
    switcher_pill.classList.toggle('is_busy', is_switching_app_mode);
    switcher_pill.querySelectorAll<HTMLButtonElement>('[data-switch-app-mode]').forEach((mode_button) => {
      const is_selected = mode_button.dataset.switchAppMode === active_mode;
      mode_button.classList.toggle('is_active', is_selected);
      mode_button.setAttribute('aria-checked', String(is_selected));
      mode_button.disabled = is_switching_app_mode;
    });
  });

  const duty_toggle_button = get_element<HTMLButtonElement>('toggle_scout_duty_button');
  duty_toggle_button.classList.toggle('is_on_duty', is_scout);
  duty_toggle_button.setAttribute('aria-pressed', String(is_scout));
  duty_toggle_button.disabled = is_switching_app_mode;
  get_element<HTMLSpanElement>('toggle_scout_duty_label').textContent = is_scout
    ? get_copy().scout_on_duty
    : get_copy().scout_off_duty;

  const mode_hint = document.getElementById('settings_app_mode_hint');
  if (mode_hint) {
    mode_hint.textContent = is_scout
      ? 'Scout Mode active: scan nearby open checks and earn points. Request submission is disabled until you switch back.'
      : 'Requester Mode active: tap any public street to request a 3-second clip. Switch to Scout Mode to go On Duty.';
  }
}

function apply_strict_mode_navigation_and_panels(preferred_tab?: WorkspaceTab): void {
  const is_scout = application_state.is_scout_on_duty;
  const is_admin = Boolean(application_state.authenticated && application_state.user?.is_admin);
  const copy = get_copy();

  get_element<HTMLButtonElement>('tab_label_check').hidden = is_scout;
  get_element<HTMLButtonElement>('tab_label_earn').hidden = !is_scout;
  get_element<HTMLButtonElement>('admin_mode_tab_button').hidden = !is_admin;
  const wallet_label = is_scout ? copy.tab_rewards : copy.tab_passes;
  get_element<HTMLButtonElement>('tab_label_rewards').textContent = wallet_label;

  const mobile_requester_btn = document.querySelector<HTMLButtonElement>('[data-mobile-dock-tab="requester"]');
  const mobile_scout_btn = document.querySelector<HTMLButtonElement>('[data-mobile-dock-tab="scout"]');
  if (mobile_requester_btn) {
    mobile_requester_btn.hidden = is_scout;
  }
  if (mobile_scout_btn) {
    mobile_scout_btn.hidden = !is_scout;
  }
  get_element<HTMLSpanElement>('mobile_dock_rewards_label').textContent = wallet_label;
  get_element<HTMLButtonElement>('mobile_dock_admin_button').hidden = !is_admin;

  // Scope Wallet / Rewards panel strictly to Check Passes (Requester) vs Scout Rewards (Scout).
  const pass_card = document.getElementById('rewards_pass_stat_card');
  const points_card = document.getElementById('rewards_points_stat_card');
  const convert_card = document.getElementById('convert_points_to_pass_card');
  if (pass_card) {
    pass_card.hidden = is_scout;
  }
  if (points_card) {
    points_card.hidden = !is_scout;
  }
  if (convert_card) {
    convert_card.hidden = !is_scout;
  }
  document.querySelectorAll<HTMLButtonElement>('[data-reward-subtab]').forEach((subtab_button) => {
    const key = subtab_button.dataset.rewardSubtab;
    if (key === 'load' || key === 'egc') {
      subtab_button.hidden = !is_scout;
    } else if (key === 'topup') {
      subtab_button.hidden = is_scout;
    }
  });
  if (!is_scout && (application_state.selected_reward_subtab === 'load' || application_state.selected_reward_subtab === 'egc')) {
    switch_reward_subtab('topup');
  } else if (is_scout && application_state.selected_reward_subtab === 'topup') {
    switch_reward_subtab('load');
  }

  let resolved_tab: WorkspaceTab = preferred_tab ?? application_state.active_tab;
  if (resolved_tab === 'admin' && !is_admin) {
    resolved_tab = is_scout ? 'scout' : 'requester';
  }
  if (is_scout && resolved_tab === 'requester') {
    resolved_tab = 'scout';
  } else if (!is_scout && resolved_tab === 'scout') {
    resolved_tab = 'requester';
  }

  application_state.active_tab = resolved_tab;
  document.querySelectorAll<HTMLButtonElement>('#primary_mode_tabs .segmented_tab_button').forEach((tab_button) => {
    const is_current = tab_button.dataset.tab === resolved_tab && !tab_button.hidden;
    tab_button.classList.toggle('is_active', is_current);
    tab_button.setAttribute('aria-selected', String(is_current));
  });
  (['requester', 'scout', 'rewards', 'admin'] as const).forEach((panel_key) => {
    get_element<HTMLElement>(`drawer_panel_${panel_key}`).hidden = panel_key !== resolved_tab;
  });

  sync_mode_switcher_controls();
  render_scout_ready_clip_banner();
  sync_mobile_dock_and_quick_bars();
  flush_dirty_workspace_tab(resolved_tab);
  window.requestAnimationFrame(position_segmented_thumb);
}

function switch_active_workspace_tab(target_tab: WorkspaceTab): void {
  const is_scout = application_state.is_scout_on_duty;
  const resolved_tab: WorkspaceTab =
    target_tab === 'requester' && is_scout
      ? 'scout'
      : target_tab === 'scout' && !is_scout
      ? 'requester'
      : target_tab === 'admin' && !application_state.user?.is_admin
      ? is_scout
        ? 'scout'
        : 'requester'
      : target_tab;

  apply_strict_mode_navigation_and_panels(resolved_tab);
  if (resolved_tab === 'scout') {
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

const MAPBOX_REQUIRED_ATTRIBUTION =
  '&copy; <a href="https://www.mapbox.com/about/maps/" target="_blank" rel="noopener noreferrer">Mapbox</a> &copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">OpenStreetMap</a> · <a href="https://www.mapbox.com/map-feedback/" target="_blank" rel="noopener noreferrer">Improve this map</a>';

const PERFORMANCE_TILE_OPTIONS: LeafletNamespace.TileLayerOptions = {
  maxZoom: 19,
  updateWhenIdle: true,
  updateWhenZooming: false,
  keepBuffer: 1,
};

let leaflet_map: LeafletNamespace.Map | null = null;
let light_street_tile_layer: LeafletNamespace.TileLayer | null = null;
let dark_street_tile_layer: LeafletNamespace.TileLayer | null = null;
let satellite_tile_layer: LeafletNamespace.TileLayer | null = null;
let foreign_countries_workspace_mask: LeafletNamespace.Polygon | null = null;
let scout_heat_zone_layer_group: LeafletNamespace.LayerGroup | null = null;
let restricted_zone_layer_group: LeafletNamespace.LayerGroup | null = null;
let marker_layer_group: LeafletNamespace.LayerGroup | null = null;
let has_upgraded_to_mapbox_tiles = false;
let active_geofence_circle: LeafletNamespace.Circle | null = null;
let custom_pin_marker: LeafletNamespace.CircleMarker | null = null;
let user_location_marker: LeafletNamespace.Marker | null = null;
let user_accuracy_circle: LeafletNamespace.Circle | null = null;
let scout_radar_ring: LeafletNamespace.Circle | null = null;
let active_route_polyline: LeafletNamespace.Polyline | null = null;

function ensure_workspace_leaflet_map_initialized(): LeafletNamespace.Map {
  if (leaflet_map) {
    return leaflet_map;
  }

  const created_map = L.map('metro_manila_leaflet_map', {
    preferCanvas: true,
    zoomControl: false,
    minZoom: 6,
    maxZoom: 19,
    maxBounds: L.latLngBounds(PHILIPPINES_VIEWPORT_BOUNDS_PAIR[0], PHILIPPINES_VIEWPORT_BOUNDS_PAIR[1]),
    maxBoundsViscosity: 0.95,
  }).setView([14.6042, 121.015], 12);
  L.control.zoom({ position: 'bottomright' }).addTo(created_map);

  light_street_tile_layer = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
    ...PERFORMANCE_TILE_OPTIONS,
    attribution:
      '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">OpenStreetMap</a> contributors',
  });
  dark_street_tile_layer = light_street_tile_layer;
  satellite_tile_layer = L.tileLayer(
    'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
    {
      ...PERFORMANCE_TILE_OPTIONS,
      attribution: '&copy; Esri World Imagery',
    }
  );

  // Clean unshaded public map panes: no whole-map green overlay or isolation composite pane.
  const scout_heat_zone_pane = created_map.createPane('scoutHeatZonePane');
  scout_heat_zone_pane.style.zIndex = '335';
  scout_heat_zone_pane.style.pointerEvents = 'none';

  const zone_vector_mask_pane = created_map.createPane('zoneVectorMaskPane');
  zone_vector_mask_pane.style.zIndex = '340';

  const philippines_workspace_mask_pane = created_map.createPane('philippinesWorkspaceMaskPane');
  philippines_workspace_mask_pane.style.zIndex = '370';
  philippines_workspace_mask_pane.style.pointerEvents = 'none';

  const zone_border_and_click_pane = created_map.createPane('zoneBorderAndClickPane');
  zone_border_and_click_pane.style.zIndex = '380';
  zone_border_and_click_pane.style.pointerEvents = 'none';

  // Decorative overlayPane shapes (GPS accuracy, radar ring, geofence, route) must never block taps to zoneVectorMaskPane below.
  const default_overlay_pane = created_map.getPane('overlayPane');
  if (default_overlay_pane) {
    default_overlay_pane.style.pointerEvents = 'none';
  }

  const spot_pins_pane = created_map.createPane('spotPinsPane');
  spot_pins_pane.style.zIndex = '460';
  spot_pins_pane.style.pointerEvents = 'none';

  zone_boxes_svg_renderer = L.svg({ pane: 'zoneBorderAndClickPane' });
  spot_pins_svg_renderer = L.svg({ pane: 'spotPinsPane' });

  foreign_countries_workspace_mask = L.polygon([WORLD_OUTER_RING, PHILIPPINES_ARCHIPELAGO_WINDOW_RING], {
    pane: 'philippinesWorkspaceMaskPane',
    stroke: false,
    fill: true,
    fillColor: get_water_mask_fill_color(),
    fillOpacity: 1,
    interactive: false,
  }).addTo(created_map);

  scout_heat_zone_layer_group = L.layerGroup().addTo(created_map);
  restricted_zone_layer_group = L.layerGroup().addTo(created_map);
  marker_layer_group = L.layerGroup().addTo(created_map);
  leaflet_map = created_map;

  created_map.on('popupopen', (popup_event: LeafletNamespace.PopupEvent) => {
    const popup_element = popup_event.popup.getElement();
    if (popup_element) {
      L.DomEvent.disableScrollPropagation(popup_element);
    }
  });

  created_map.on('click', handle_workspace_map_click);

  if (application_state.mapbox_access_token !== '') {
    upgrade_map_tiles_to_mapbox_if_configured(application_state.mapbox_access_token);
  } else {
    set_active_map_layer(application_state.map_layer, false);
  }

  return created_map;
}

function upgrade_map_tiles_to_mapbox_if_configured(mapbox_token: string): void {
  const clean_token = mapbox_token.trim();
  if (clean_token === '') {
    return;
  }
  application_state.mapbox_access_token = clean_token;
  if (!leaflet_map || has_upgraded_to_mapbox_tiles) {
    return;
  }

  has_upgraded_to_mapbox_tiles = true;

  const was_satellite = application_state.map_layer === 'satellite';
  if (light_street_tile_layer && leaflet_map.hasLayer(light_street_tile_layer)) {
    leaflet_map.removeLayer(light_street_tile_layer);
  }
  if (dark_street_tile_layer && leaflet_map.hasLayer(dark_street_tile_layer)) {
    leaflet_map.removeLayer(dark_street_tile_layer);
  }
  if (satellite_tile_layer && leaflet_map.hasLayer(satellite_tile_layer)) {
    leaflet_map.removeLayer(satellite_tile_layer);
  }

  light_street_tile_layer = L.tileLayer(
    `https://api.mapbox.com/styles/v1/mapbox/streets-v12/tiles/512/{z}/{x}/{y}@2x?access_token=${encodeURIComponent(clean_token)}`,
    {
      ...PERFORMANCE_TILE_OPTIONS,
      tileSize: 512,
      zoomOffset: -1,
      attribution: MAPBOX_REQUIRED_ATTRIBUTION,
    }
  );

  dark_street_tile_layer = L.tileLayer(
    `https://api.mapbox.com/styles/v1/mapbox/dark-v11/tiles/512/{z}/{x}/{y}@2x?access_token=${encodeURIComponent(clean_token)}`,
    {
      ...PERFORMANCE_TILE_OPTIONS,
      tileSize: 512,
      zoomOffset: -1,
      attribution: MAPBOX_REQUIRED_ATTRIBUTION,
    }
  );

  satellite_tile_layer = L.tileLayer(
    `https://api.mapbox.com/styles/v1/mapbox/satellite-streets-v12/tiles/512/{z}/{x}/{y}@2x?access_token=${encodeURIComponent(clean_token)}`,
    {
      ...PERFORMANCE_TILE_OPTIONS,
      tileSize: 512,
      zoomOffset: -1,
      attribution:
        '&copy; <a href="https://www.mapbox.com/about/maps/" target="_blank" rel="noopener noreferrer">Mapbox</a> &copy; Maxar · <a href="https://www.mapbox.com/map-feedback/" target="_blank" rel="noopener noreferrer">Improve this map</a>',
    }
  );

  set_active_map_layer(was_satellite ? 'satellite' : 'street', false);
}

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
  if (!leaflet_map) {
    return;
  }
  foreign_countries_workspace_mask?.setStyle({
    fillColor: get_water_mask_fill_color(),
  });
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
  live_user_gps_fix = gps_fix;
  const locate_button = document.getElementById('locate_me_button');
  if (locate_button) {
    locate_button.classList.toggle('is_tracking_live', Boolean(gps_fix && active_foreground_gps_watch_id !== null));
  }
  if (!leaflet_map) {
    return;
  }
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
    if (application_state.authenticated) {
      render_live_notification_center(false);
    }
    return;
  }

  // Users outside the Philippines can still view and request on the PH map without panning away to foreign countries.
  if (!is_coordinate_inside_philippines_archipelago(gps_fix.latitude, gps_fix.longitude)) {
    if (should_center) {
      show_sonner_toast('Your GPS is outside the Philippines — staying on the Philippine map.');
    }
    if (application_state.authenticated) {
      render_live_notification_center(false);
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
    has_auto_centered_on_live_gps = true;
    leaflet_map.setView([gps_fix.latitude, gps_fix.longitude], Math.max(leaflet_map.getZoom(), 15));
  }

  if (application_state.authenticated) {
    render_live_notification_center(true);
  }
}

interface ActiveRouteContext {
  destination_lat: number;
  destination_lng: number;
  destination_name: string;
  origin_lat: number | null;
  origin_lng: number | null;
  origin_label: string;
  origin_source: 'gps' | 'manual_map' | 'manual_search' | null;
  travel_mode: DirectionsTravelMode;
  has_user_picked_mode: boolean;
}

let active_route_context: ActiveRouteContext | null = null;
let active_route_casing_polyline: LeafletNamespace.Polyline | null = null;
let active_route_origin_marker: LeafletNamespace.Marker | null = null;
let active_route_destination_marker: LeafletNamespace.Marker | null = null;
let is_picking_route_origin = false;
let latest_route_request_sequence = 0;
let route_origin_search_debounce_id: number | null = null;
let latest_route_origin_search_sequence = 0;

function create_route_endpoint_icon(badge_letter: 'A' | 'B', is_origin: boolean): LeafletNamespace.DivIcon {
  return L.divIcon({
    className: 'route_map_endpoint_wrapper',
    html: `<span class="route_map_endpoint_pin ${is_origin ? 'is_origin' : 'is_destination'}">${badge_letter}</span>`,
    iconSize: [24, 24],
    iconAnchor: [12, 12],
  });
}

function clear_route_map_layers_only(): void {
  if (!leaflet_map) {
    return;
  }
  if (active_route_casing_polyline) {
    leaflet_map.removeLayer(active_route_casing_polyline);
    active_route_casing_polyline = null;
  }
  if (active_route_polyline) {
    leaflet_map.removeLayer(active_route_polyline);
    active_route_polyline = null;
  }
  if (active_route_origin_marker) {
    leaflet_map.removeLayer(active_route_origin_marker);
    active_route_origin_marker = null;
  }
  if (active_route_destination_marker) {
    leaflet_map.removeLayer(active_route_destination_marker);
    active_route_destination_marker = null;
  }
}

function sync_route_mode_and_external_links(): void {
  if (!active_route_context) {
    return;
  }
  const active_mode = active_route_context.travel_mode;
  document.querySelectorAll<HTMLButtonElement>('[data-route-mode]').forEach((mode_button) => {
    const is_selected = mode_button.dataset.routeMode === active_mode;
    mode_button.classList.toggle('is_active', is_selected);
    mode_button.setAttribute('aria-pressed', String(is_selected));
  });

  const origin_point =
    active_route_context.origin_lat !== null && active_route_context.origin_lng !== null
      ? {
          latitude: active_route_context.origin_lat,
          longitude: active_route_context.origin_lng,
        }
      : null;

  const external_links = build_external_navigation_urls(
    {
      latitude: active_route_context.destination_lat,
      longitude: active_route_context.destination_lng,
    },
    active_mode,
    origin_point
  );

  const google_maps_link = get_element<HTMLAnchorElement>('scout_route_google_maps_link');
  google_maps_link.href = external_links.google_maps_url;
  google_maps_link.textContent =
    active_mode === 'driving' ? 'Google Maps (Drive)' : active_mode === 'motorcycle' ? 'Google Maps (Moto)' : 'Google Maps';
  get_element<HTMLAnchorElement>('scout_route_transit_link').href = external_links.google_transit_url;
  get_element<HTMLAnchorElement>('scout_route_waze_link').href = external_links.waze_url;
}

function set_picking_route_origin_mode(is_active: boolean): void {
  is_picking_route_origin = is_active;
  document.body.classList.toggle('is_picking_route_origin', is_active);
  const pick_button = get_element<HTMLButtonElement>('pick_route_origin_button');
  pick_button.classList.toggle('is_active', is_active);
  pick_button.textContent = is_active ? 'Cancel' : 'Map';
  if (is_active) {
    leaflet_map?.closePopup();
    get_element<HTMLDivElement>('route_origin_results_dropdown').hidden = true;
    get_element<HTMLParagraphElement>('scout_route_next_step').textContent =
      'Tap anywhere on the Philippine map to drop Start pin A.';
  }
}

function render_route_turn_steps(
  steps: Array<{ instruction: string; distance_meters: number; latitude: number; longitude: number }>
): void {
  const disclosure = get_element<HTMLDetailsElement>('route_turn_steps_disclosure');
  const summary = get_element<HTMLElement>('route_turn_steps_summary');
  const steps_list = get_element<HTMLOListElement>('route_turn_steps_list');

  if (steps.length === 0) {
    disclosure.hidden = true;
    disclosure.open = false;
    steps_list.innerHTML = '';
    return;
  }

  summary.textContent = `Turn-by-turn steps (${steps.length})`;
  steps_list.innerHTML = steps
    .map((step, index) => {
      const distance_tag = step.distance_meters > 0 ? format_short_distance_meters(step.distance_meters) : 'Arrive';
      return `
        <li>
          <button type="button" class="route_turn_step_btn"
            data-route-step-lat="${step.latitude}"
            data-route-step-lng="${step.longitude}">
            <span>${index + 1}. ${escape_html(step.instruction)}</span>
            <span class="route_turn_step_dist">${escape_html(distance_tag)}</span>
          </button>
        </li>
      `;
    })
    .join('');
  disclosure.hidden = false;
}

function clear_scout_route_on_map(): void {
  latest_route_request_sequence += 1;
  active_route_context = null;
  set_picking_route_origin_mode(false);
  clear_route_map_layers_only();
  render_route_turn_steps([]);
  get_element<HTMLInputElement>('route_origin_search_input').value = '';
  get_element<HTMLDivElement>('route_origin_results_dropdown').hidden = true;
  get_element<HTMLDivElement>('scout_route_card').hidden = true;
}

function get_route_map_fit_bounds_options(): LeafletNamespace.FitBoundsOptions {
  if (window.innerWidth <= 860) {
    return {
      paddingTopLeft: [28, 290],
      paddingBottomRight: [28, 108],
      maxZoom: 17,
    };
  }
  return {
    paddingTopLeft: [460, 108],
    paddingBottomRight: [application_state.is_workspace_panel_visible ? 428 : 48, 60],
    maxZoom: 17,
  };
}

async function calculate_and_render_active_route(): Promise<void> {
  const route_context = active_route_context;
  if (!route_context || route_context.origin_lat === null || route_context.origin_lng === null || !leaflet_map) {
    return;
  }
  const active_map = leaflet_map;

  const current_route_sequence = ++latest_route_request_sequence;
  const origin_lat: number = route_context.origin_lat;
  const origin_lng: number = route_context.origin_lng;
  const route_summary = get_element<HTMLSpanElement>('scout_route_summary');
  const route_next_step = get_element<HTMLParagraphElement>('scout_route_next_step');

  sync_route_mode_and_external_links();
  route_summary.textContent =
    route_context.travel_mode === 'driving'
      ? 'Routing drive...'
      : route_context.travel_mode === 'motorcycle'
      ? 'Routing moto...'
      : 'Routing walk...';
  route_next_step.textContent = '';
  render_route_turn_steps([]);

  clear_route_map_layers_only();
  active_route_origin_marker = L.marker([origin_lat, origin_lng], {
    pane: 'spotPinsPane',
    icon: create_route_endpoint_icon('A', true),
    interactive: false,
  }).addTo(active_map);

  active_route_destination_marker = L.marker([route_context.destination_lat, route_context.destination_lng], {
    pane: 'spotPinsPane',
    icon: create_route_endpoint_icon('B', false),
    interactive: false,
  }).addTo(active_map);

  const fallback_meters = Math.round(
    calculate_straight_distance_meters(origin_lat, origin_lng, route_context.destination_lat, route_context.destination_lng)
  );
  const fallback_seconds = Math.max(
    60,
    Math.round(
      fallback_meters /
        (route_context.travel_mode === 'walking' ? 1.3 : route_context.travel_mode === 'motorcycle' ? 8.0 : 6.5)
    )
  );

  try {
    const route_result = await fetch_capped_directions_route({
      origin_latitude: origin_lat,
      origin_longitude: origin_lng,
      destination_latitude: route_context.destination_lat,
      destination_longitude: route_context.destination_lng,
      travel_mode: route_context.travel_mode,
    });

    if (current_route_sequence !== latest_route_request_sequence || !active_route_context) {
      return;
    }

    const is_road_route = route_result.route_available && route_result.geometry_lat_lng.length >= 2;
    if (is_road_route) {
      active_route_casing_polyline = L.polyline(route_result.geometry_lat_lng, {
        color: PALETTE_WHITE,
        weight: 8,
        opacity: 0.85,
        lineCap: 'round',
        lineJoin: 'round',
      }).addTo(active_map);
    }

    active_route_polyline = L.polyline(route_result.geometry_lat_lng, {
      color: PALETTE_EMERALD,
      weight: is_road_route ? 4.8 : 3.5,
      dashArray: is_road_route ? undefined : '8 6',
      opacity: is_road_route ? 0.96 : 0.88,
      lineCap: 'round',
      lineJoin: 'round',
    }).addTo(active_map);

    route_summary.textContent = format_route_distance_and_duration(
      route_result.distance_meters,
      route_result.duration_seconds,
      route_result.travel_mode,
      !is_road_route
    );

    if (is_road_route) {
      route_next_step.textContent =
        route_result.first_step_instruction !== ''
          ? `Next: ${route_result.first_step_instruction}`
          : 'Follow the emerald road route or tap Google Maps / Waze for voice turn-by-turn.';
      render_route_turn_steps(route_result.turn_by_turn_steps ?? []);
    } else if (route_result.fallback_reason === 'route_exceeds_free_distance_limit') {
      route_next_step.textContent = 'Trip is over 150 km — tap Google Maps, Commute, or Waze for long-distance routing.';
      render_route_turn_steps([]);
    } else {
      route_next_step.textContent = 'Free road router is busy — tap Google Maps, Commute, or Waze for turn-by-turn.';
      render_route_turn_steps([]);
    }

    active_map.fitBounds(active_route_polyline.getBounds(), get_route_map_fit_bounds_options());
  } catch {
    if (current_route_sequence !== latest_route_request_sequence || !active_route_context) {
      return;
    }
    active_route_polyline = L.polyline(
      [
        [origin_lat, origin_lng],
        [route_context.destination_lat, route_context.destination_lng],
      ],
      {
        color: PALETTE_EMERALD,
        weight: 3.5,
        dashArray: '8 6',
        opacity: 0.88,
      }
    ).addTo(active_map);

    route_summary.textContent = format_route_distance_and_duration(
      fallback_meters,
      fallback_seconds,
      route_context.travel_mode,
      true
    );
    route_next_step.textContent = 'Could not reach the road router right now — open Google Maps, Commute, or Waze.';
    render_route_turn_steps([]);
    active_map.fitBounds(active_route_polyline.getBounds(), get_route_map_fit_bounds_options());
  }
}

function apply_manual_route_origin(latitude: number, longitude: number, origin_label = 'Picked map start'): void {
  if (!active_route_context) {
    return;
  }
  if (!is_coordinate_inside_philippines_archipelago(latitude, longitude)) {
    show_sonner_toast('Pick a starting point inside the Philippines.', true);
    return;
  }
  set_picking_route_origin_mode(false);
  active_route_context.origin_lat = latitude;
  active_route_context.origin_lng = longitude;
  active_route_context.origin_label = origin_label;
  active_route_context.origin_source = origin_label === 'Picked map start' ? 'manual_map' : 'manual_search';
  get_element<HTMLInputElement>('route_origin_search_input').value = origin_label;
  get_element<HTMLDivElement>('route_origin_results_dropdown').hidden = true;

  if (!active_route_context.has_user_picked_mode) {
    const straight_distance = calculate_straight_distance_meters(
      latitude,
      longitude,
      active_route_context.destination_lat,
      active_route_context.destination_lng
    );
    active_route_context.travel_mode = choose_default_travel_mode(straight_distance);
  }
  void calculate_and_render_active_route();
}

async function search_route_origin_places(query_text: string, search_sequence: number): Promise<void> {
  const dropdown = get_element<HTMLDivElement>('route_origin_results_dropdown');
  const trimmed = query_text.trim();
  if (trimmed.length < 2) {
    dropdown.hidden = true;
    dropdown.innerHTML = '';
    return;
  }

  try {
    const url = `https://photon.komoot.io/api/?q=${encodeURIComponent(trimmed)}&bbox=116.5,4.5,127.0,21.5&limit=5`;
    const response = await fetch(url);
    if (search_sequence !== latest_route_origin_search_sequence || !response.ok) {
      return;
    }
    const payload = (await response.json()) as { features?: PhotonFeature[] };
    const features = payload.features ?? [];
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
          <button type="button" class="search_result_row"
            data-route-origin-lat="${lat}"
            data-route-origin-lng="${lng}"
            data-route-origin-label="${escape_html(primary)}">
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

async function resolve_gps_and_build_active_route(force_gps_refresh = false): Promise<void> {
  if (!active_route_context) {
    return;
  }
  const current_route_sequence = ++latest_route_request_sequence;
  const route_summary = get_element<HTMLSpanElement>('scout_route_summary');
  const route_next_step = get_element<HTMLParagraphElement>('scout_route_next_step');

  route_summary.textContent = 'Checking GPS...';
  route_next_step.textContent = 'Type a start place above, tap Map to pick start A, or open Google Maps / Waze.';

  try {
    const origin_fix = await get_fresh_gps_fix(force_gps_refresh);
    if (current_route_sequence !== latest_route_request_sequence || !active_route_context) {
      return;
    }
    update_user_location_on_map(origin_fix, false);

    if (!is_coordinate_inside_philippines_archipelago(origin_fix.latitude, origin_fix.longitude)) {
      route_summary.textContent = 'GPS outside PH';
      route_next_step.textContent = 'Type any Philippine starting place above or tap Map to pick Start pin A.';
      return;
    }

    active_route_context.origin_lat = origin_fix.latitude;
    active_route_context.origin_lng = origin_fix.longitude;
    active_route_context.origin_label = origin_fix.is_simulated ? 'Simulated GPS' : 'Your GPS location';
    active_route_context.origin_source = 'gps';
    get_element<HTMLInputElement>('route_origin_search_input').value = active_route_context.origin_label;

    if (!active_route_context.has_user_picked_mode) {
      const straight_distance = calculate_straight_distance_meters(
        origin_fix.latitude,
        origin_fix.longitude,
        active_route_context.destination_lat,
        active_route_context.destination_lng
      );
      active_route_context.travel_mode = choose_default_travel_mode(straight_distance);
    }

    await calculate_and_render_active_route();
  } catch (error) {
    if (current_route_sequence !== latest_route_request_sequence || !active_route_context) {
      return;
    }
    route_summary.textContent = 'Set Start A';
    const error_detail = error instanceof Error ? error.message : 'Browser GPS unavailable.';
    route_next_step.textContent = `${error_detail} Type a start place above, tap Map, or open Google Maps / Waze.`;
  }
}

async function show_scout_directions_to_spot(
  destination_lat: number,
  destination_lng: number,
  destination_name: string
): Promise<void> {
  clear_route_map_layers_only();
  set_picking_route_origin_mode(false);
  render_route_turn_steps([]);

  if (window.innerWidth <= 860 && application_state.is_workspace_panel_visible) {
    set_workspace_panel_visibility(false);
  }

  active_route_context = {
    destination_lat,
    destination_lng,
    destination_name,
    origin_lat: null,
    origin_lng: null,
    origin_label: '',
    origin_source: null,
    travel_mode: 'walking',
    has_user_picked_mode: false,
  };

  const active_map = ensure_workspace_leaflet_map_initialized();
  active_route_destination_marker = L.marker([destination_lat, destination_lng], {
    pane: 'spotPinsPane',
    icon: create_route_endpoint_icon('B', false),
    interactive: false,
  }).addTo(active_map);

  get_element<HTMLElement>('scout_route_title').textContent = destination_name;
  get_element<HTMLInputElement>('route_origin_search_input').value = '';
  get_element<HTMLDivElement>('route_origin_results_dropdown').hidden = true;
  sync_route_mode_and_external_links();
  get_element<HTMLDivElement>('scout_route_card').hidden = false;

  await resolve_gps_and_build_active_route(false);
}

function set_active_map_layer(layer_mode: PreferredMapLayer, should_persist = false): void {
  application_state.map_layer = layer_mode;
  if (should_persist) {
    save_map_layer(layer_mode);
  }

  document.querySelectorAll<HTMLButtonElement>('[data-map-layer]').forEach((layer_button) => {
    layer_button.classList.toggle('is_active', layer_button.dataset.mapLayer === layer_mode);
  });
  document.querySelectorAll<HTMLButtonElement>('[data-settings-map-layer]').forEach((settings_button) => {
    settings_button.classList.toggle('is_active', settings_button.dataset.settingsMapLayer === layer_mode);
  });

  if (!leaflet_map || !light_street_tile_layer || !dark_street_tile_layer || !satellite_tile_layer) {
    return;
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
  refresh_whole_area_zone_appearance();
}

function clear_selection_for_blocked_zone(): void {
  if (active_pin_abort_controller) {
    active_pin_abort_controller.abort();
    active_pin_abort_controller = null;
  }
  latest_custom_pin_sequence++;
  clear_custom_pin_visuals();
  application_state.selected_poi_id = null;
  application_state.is_verifying_custom_pin = false;
  if (active_geofence_circle && leaflet_map) {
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

function create_responsive_leaflet_popup_options(): LeafletNamespace.PopupOptions {
  const layout = get_map_popup_layout_options(window.innerWidth, application_state.is_workspace_panel_visible);
  return {
    maxWidth: layout.max_width_pixels,
    minWidth: layout.min_width_pixels,
    closeButton: true,
    autoPan: true,
    autoPanPaddingTopLeft: L.point(layout.padding_top_left[0], layout.padding_top_left[1]),
    autoPanPaddingBottomRight: L.point(layout.padding_bottom_right[0], layout.padding_bottom_right[1]),
  };
}

function build_custom_pin_loading_popup_html(): string {
  const copy = get_copy();
  return `
    <div class="map_popup_card is_compact_preview">
      <div class="pin_skeleton_shimmer" role="status" aria-live="polite">
        <span class="status_badge">Checking spot</span>
        <p class="secondary_text" style="margin-top:4px;">${escape_html(copy.popup_checking_safety)}</p>
        <div class="pin_skeleton_bar"></div>
        <div class="pin_skeleton_bar is_short"></div>
      </div>
    </div>
  `;
}

function build_fresh_sighting_callout_html(options: {
  recon_request_id?: number;
  location_name: string;
  recon_tag: ReconTag;
  scout_quick_verdict: string;
  age_label: string;
  is_fresh_clip: boolean;
  can_watch_video?: boolean;
  already_unlocked?: boolean;
  can_unlock_for_pass?: boolean;
  unlock_pass_cost?: number;
  near_location_hint?: string;
}): string {
  const clip_id = options.recon_request_id ?? 0;
  const tag_label = get_tag_label(options.recon_tag);
  const location_caption = options.near_location_hint
    ? `${tag_label} near ${options.near_location_hint}`
    : tag_label;

  if (options.can_watch_video && clip_id > 0) {
    const watch_label = options.already_unlocked ? 'Watch unlocked clip' : 'Watch clip';
    return `<div class="fresh_sighting_callout">
      <strong>Checked ${escape_html(options.age_label)} · ${escape_html(options.scout_quick_verdict)}</strong>
      <span>${escape_html(location_caption)}</span>
      <div class="fresh_sighting_callout_actions">
        <button type="button" class="primary_accent_button compact_pill_button"
          data-watch-clip-id="${clip_id}"
          data-watch-clip-status="approved"
          data-watch-clip-title="${escape_html(options.location_name)}"
          data-watch-verdict="${escape_html(options.scout_quick_verdict)}">
          ${escape_html(watch_label)}
        </button>
      </div>
    </div>`;
  }

  if (options.is_fresh_clip && options.can_unlock_for_pass && clip_id > 0) {
    const pass_cost = options.unlock_pass_cost ?? 1;
    return `<div class="fresh_sighting_callout">
      <strong>Fresh 3s clip · ${escape_html(options.age_label)}</strong>
      <span>${escape_html(location_caption)} — unlock to view the clip and verdict.</span>
      <div class="fresh_sighting_callout_actions">
        <button type="button" class="primary_accent_button compact_pill_button"
          data-unlock-clip-id="${clip_id}"
          data-unlock-clip-title="${escape_html(options.location_name)}">
          Unlock &amp; Watch · ${pass_cost} pass
        </button>
        <span class="fresh_sighting_callout_hint">Scout earns +15 pts</span>
      </div>
    </div>`;
  }

  if (options.is_fresh_clip) {
    return `<div class="fresh_sighting_callout">
      <strong>Fresh 3s clip · ${escape_html(options.age_label)}</strong>
      <span>${escape_html(location_caption)}</span>
    </div>`;
  }

  return `<div class="requester_note_callout">Checked ${escape_html(
    options.age_label
  )} — unlock window closed; request a fresh clip if you need a new check.</div>`;
}

function open_unlocked_clip_video_modal(clip_details: {
  recon_request_id: number;
  location_name: string;
  scout_quick_verdict: string;
  ai_match_summary?: string;
}): void {
  application_state.active_review_request_id = clip_details.recon_request_id;
  get_element<HTMLHeadingElement>('video_review_heading').textContent = clip_details.location_name;
  const summary_parts = [
    clip_details.scout_quick_verdict ? `Scout verdict: ${clip_details.scout_quick_verdict}` : '',
    clip_details.ai_match_summary ?? '',
    'Muted, faces blurred, 24h TTL',
  ].filter(Boolean);
  get_element<HTMLParagraphElement>('video_review_ai_summary').textContent = summary_parts.join(' — ');
  const player = get_element<HTMLVideoElement>('blurred_review_video_player');
  player.src = `/api/stream_blurred_recon_video.php?recon_request_id=${clip_details.recon_request_id}&t=${Date.now()}`;
  get_element<HTMLDivElement>('video_review_controls_block').hidden = true;
  get_element<HTMLButtonElement>('share_reviewed_clip_link_button').hidden = false;
  const review_overlay = get_element<HTMLDivElement>('video_review_overlay');
  review_overlay.hidden = false;
  activate_modal_focus_trap(review_overlay, get_element<HTMLButtonElement>('close_video_review_button'));
}

function build_custom_pin_popup_html(custom_pin: CustomPinnedLocation): string {
  const copy = get_copy();
  const verification_badge = custom_pin.verified_by?.includes('gemini')
    ? '<span class="status_badge is_accent">AI Verified</span>'
    : custom_pin.verified_by?.includes('nominatim') || custom_pin.verified_by?.includes('mapbox')
    ? '<span class="status_badge">Street verified</span>'
    : '<span class="status_badge is_live">Public spot</span>';

  const fresh_sighting = custom_pin.fresh_sighting;
  const fresh_callout_html = fresh_sighting
    ? build_fresh_sighting_callout_html({
        recon_request_id: fresh_sighting.recon_request_id,
        location_name: fresh_sighting.location_name,
        recon_tag: fresh_sighting.recon_tag,
        scout_quick_verdict: fresh_sighting.scout_quick_verdict,
        age_label: `${Math.max(1, fresh_sighting.minutes_ago)}m ago`,
        is_fresh_clip: true,
        can_watch_video: fresh_sighting.can_watch_video,
        already_unlocked: fresh_sighting.already_unlocked,
        can_unlock_for_pass: fresh_sighting.can_unlock_for_pass,
        unlock_pass_cost: fresh_sighting.unlock_pass_cost,
        near_location_hint: fresh_sighting.location_name,
      })
    : '';

  return `
    <div class="map_popup_card is_compact_preview">
      <div class="map_popup_header_block">
        <div class="map_popup_badge_row">${verification_badge}</div>
        <h3 class="map_popup_title">${escape_html(custom_pin.location_name)}</h3>
        <p class="map_popup_subtitle">${escape_html(custom_pin.district_label)}</p>
      </div>
      ${fresh_callout_html}
      <div class="map_popup_secondary_actions">
        <button type="button" class="map_popup_action_btn"
          data-route-lat="${custom_pin.latitude}"
          data-route-lng="${custom_pin.longitude}"
          data-route-name="${escape_html(custom_pin.location_name)}">
          ${escape_html(copy.popup_directions)}
        </button>
        <button type="button" class="map_popup_action_btn" data-popup-suggest-spot="true">
          ${escape_html(copy.popup_suggest_spot)}
        </button>
      </div>
    </div>
  `;
}

function open_blocked_zone_popup_at_point(
  latitude: number,
  longitude: number,
  zone_kind: RestrictedZoneKind,
  zone_label: string,
  reason_text: string
): void {
  if (!leaflet_map) {
    return;
  }
  const is_private = zone_kind === 'private';
  L.popup(create_responsive_leaflet_popup_options())
    .setLatLng([latitude, longitude])
    .setContent(
      `<div class="map_popup_card is_blocked_zone ${is_private ? 'is_private' : 'is_restricted'}">
        <div class="map_popup_header_block">
          <div class="map_popup_badge_row">
            <span class="status_badge ${is_private ? 'is_private_zone' : 'is_danger'}">${
              is_private ? 'Private Location' : 'Restricted Area'
            }</span>
          </div>
          <h3 class="map_popup_title" style="margin-top:4px;">${escape_html(zone_label)}</h3>
          <p class="map_popup_subtitle">${escape_html(reason_text)}</p>
        </div>
        <p class="whisper_note">${
          is_private
            ? 'Gated subdivisions, private roads, and residential lots cannot be requested. Tap an open public street instead.'
            : 'Requests are blocked inside restricted areas. Tap an open public street outside this boundary.'
        }</p>
      </div>`
    )
    .openOn(leaflet_map);
}

function render_active_scout_heat_zones(): void {
  if (!leaflet_map || !scout_heat_zone_layer_group) {
    return;
  }
  const next_signature = application_state.active_scout_heat_zones
    .map((cell) => `${cell.cell_id}:${cell.activity_level}`)
    .join('|');
  if (next_signature === last_rendered_signatures.heat_zones) {
    return;
  }
  last_rendered_signatures.heat_zones = next_signature;
  scout_heat_zone_layer_group.clearLayers();

  // Privacy-safe k >= 3 ~1 km halos (non-interactive; never exposes exact Scout GPS).
  application_state.active_scout_heat_zones.forEach((cell) => {
    L.circle([cell.center_latitude, cell.center_longitude], {
      pane: 'scoutHeatZonePane',
      radius: cell.radius_meters,
      stroke: false,
      fill: true,
      fillColor: PALETTE_EMERALD,
      fillOpacity: cell.activity_level === 'busy' ? 0.18 : 0.12,
      interactive: false,
    }).addTo(scout_heat_zone_layer_group as LeafletNamespace.LayerGroup);
  });
}

function render_restricted_zone_boxes(): void {
  if (!leaflet_map || !restricted_zone_layer_group) {
    return;
  }
  const next_signature = application_state.restricted_zones
    .map((zone) => `${zone.zone_kind}:${zone.label}:${zone.bounds.join(',')}`)
    .join('|');
  if (next_signature === last_restricted_zones_signature) {
    return;
  }
  last_restricted_zones_signature = next_signature;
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

    // Direct ~0.24 shading on Orange/Red zones only (no whole-map green wash underneath).
    const zone_box = L.rectangle(rectangle_bounds, {
      pane: 'zoneBorderAndClickPane',
      renderer: zone_boxes_svg_renderer ?? undefined,
      color: zone_color,
      weight: is_private ? 1 : 1.1,
      opacity: is_private ? 0.78 : 0.86,
      dashArray: is_private ? '4 4' : undefined,
      fill: true,
      fillColor: zone_color,
      fillOpacity: 0.24,
    });
    if (!IS_TOUCH_COARSE_POINTER) {
      zone_box.bindTooltip(
        `${is_private ? 'Private (Orange)' : 'High-Risk Restricted (Red)'}: ${escape_html(zone.label)}`,
        {
          sticky: true,
          direction: 'top',
        }
      );
    }
    zone_box.on('click', (event: LeafletNamespace.LeafletMouseEvent) => {
      L.DomEvent.stopPropagation(event);
      if (is_picking_route_origin && active_route_context) {
        apply_manual_route_origin(event.latlng.lat, event.latlng.lng);
        return;
      }
      clear_selection_for_blocked_zone();
      open_blocked_zone_popup_at_point(
        event.latlng.lat,
        event.latlng.lng,
        zone.zone_kind ?? 'restricted',
        zone.label,
        zone.reason
      );
    });
    zone_box.addTo(restricted_zone_layer_group as LeafletNamespace.LayerGroup);
  });
}

function clear_custom_pin_visuals(): void {
  if (custom_pin_marker && leaflet_map) {
    leaflet_map.removeLayer(custom_pin_marker);
    custom_pin_marker = null;
  }
  application_state.custom_pinned_location = null;
}

async function pin_custom_public_location(latitude: number, longitude: number, should_fly_map = false): Promise<void> {
  const active_map = ensure_workspace_leaflet_map_initialized();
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
      active_map.setView([latitude, longitude], Math.max(active_map.getZoom(), 16));
    }
    open_blocked_zone_popup_at_point(
      latitude,
      longitude,
      blocking_zone.zone_kind ?? 'restricted',
      blocking_zone.label,
      blocking_zone.reason
    );
    return;
  }

  if (active_pin_abort_controller) {
    active_pin_abort_controller.abort();
  }
  const pin_abort_controller = new AbortController();
  active_pin_abort_controller = pin_abort_controller;
  const current_pin_sequence = ++latest_custom_pin_sequence;

  application_state.selected_poi_id = null;
  application_state.is_verifying_custom_pin = true;
  if (should_fly_map) {
    active_map.setView([latitude, longitude], Math.max(active_map.getZoom(), 16));
  }

  if (custom_pin_marker) {
    active_map.removeLayer(custom_pin_marker);
  }
  if (active_geofence_circle) {
    active_map.removeLayer(active_geofence_circle);
  }

  custom_pin_marker = L.circleMarker([latitude, longitude], {
    pane: 'spotPinsPane',
    renderer: spot_pins_svg_renderer ?? undefined,
    radius: 9,
    color: PALETTE_WHITE,
    weight: 2,
    fillColor: PALETTE_EMERALD,
    fillOpacity: 1,
  }).addTo(active_map);

  custom_pin_marker
    .bindPopup(build_custom_pin_loading_popup_html(), create_responsive_leaflet_popup_options())
    .openPopup();

  custom_pin_marker.on('click', (marker_click_event: LeafletNamespace.LeafletMouseEvent) => {
    L.DomEvent.stopPropagation(marker_click_event);
    if (application_state.custom_pinned_location && custom_pin_marker) {
      custom_pin_marker.setPopupContent(build_custom_pin_popup_html(application_state.custom_pinned_location));
      custom_pin_marker.openPopup();
    }
  });

  active_geofence_circle = L.circle([latitude, longitude], {
    radius: 300,
    color: PALETTE_EMERALD,
    weight: 1,
    dashArray: '4 4',
    fillColor: PALETTE_EMERALD,
    fillOpacity: 0.08,
    interactive: false,
  }).addTo(active_map);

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
        active_map.removeLayer(active_geofence_circle);
        active_geofence_circle = null;
      }
      const blocked_zone_kind: RestrictedZoneKind =
        verified.restricted_zone_kind === 'private' ? 'private' : 'restricted';
      const blocked_zone_label =
        verified.restricted_zone_label ??
        (blocked_zone_kind === 'private' ? 'Private Location' : 'Restricted Area');
      // Show only the clean inline popup at the tapped spot — never stamp overlapping square boxes over real map shapes.
      open_blocked_zone_popup_at_point(
        latitude,
        longitude,
        blocked_zone_kind,
        blocked_zone_label,
        verified.error
      );
      render_selected_spot_details();
      if (verified.verified_by === 'service_unavailable') {
        show_sonner_toast(verified.error, true);
      }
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
      fresh_sighting: verified.fresh_sighting ?? null,
    };

    get_element<HTMLInputElement>('suggest_spot_name_input').value = verified.location_name;
    get_element<HTMLInputElement>('suggest_spot_district_input').value = verified.district_label;
    get_element<HTMLInputElement>('suggest_spot_vantage_input').value = verified.exterior_vantage_note;
    get_element<HTMLInputElement>('suggest_spot_lat_input').value = String(verified.latitude);
    get_element<HTMLInputElement>('suggest_spot_lng_input').value = String(verified.longitude);

    get_element<HTMLSelectElement>('spot_dropdown_select').value = '';
    switch_active_workspace_tab('requester');
    set_workspace_panel_visibility(true);
    if (window.innerWidth <= 860) {
      mobile_sheet_controller?.set_snap_state('half');
    }
    render_selected_spot_details();

    if (custom_pin_marker) {
      custom_pin_marker.setPopupContent(build_custom_pin_popup_html(application_state.custom_pinned_location));
      if (!custom_pin_marker.isPopupOpen()) {
        custom_pin_marker.openPopup();
      } else {
        custom_pin_marker.getPopup()?.update();
      }
    }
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
      active_map.removeLayer(active_geofence_circle);
      active_geofence_circle = null;
    }
    render_selected_spot_details();
    show_sonner_toast(error instanceof Error ? error.message : 'That pin cannot be used.', true);
  }
}

function focus_and_open_spot_on_map(point_of_interest_id: number, latitude: number, longitude: number): void {
  const active_map = ensure_workspace_leaflet_map_initialized();
  select_point_of_interest(point_of_interest_id, false);
  active_map.setView([latitude, longitude], Math.max(active_map.getZoom(), 15));
  const matched_marker = spot_markers_by_poi_id.get(point_of_interest_id);
  const matched_spot = application_state.points_of_interest.find(
    (spot) => spot.point_of_interest_id === point_of_interest_id
  );
  if (matched_marker) {
    if (matched_spot) {
      matched_marker.setPopupContent(build_spot_popup_html(matched_spot));
    }
    matched_marker.openPopup();
  }
}

function handle_workspace_map_click(click_event: LeafletNamespace.LeafletMouseEvent): void {
  if (!application_state.authenticated) {
    return;
  }
  const original_target = click_event.originalEvent?.target as HTMLElement | null;
  if (original_target?.closest('.leaflet-popup')) {
    return;
  }
  if (is_picking_route_origin && active_route_context) {
    apply_manual_route_origin(click_event.latlng.lat, click_event.latlng.lng);
    return;
  }
  if (application_state.is_scout_on_duty) {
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
    show_sonner_toast('Scout Mode active — tap an emerald pin to claim open checks, or switch to Requester Mode to request a clip.');
    return;
  }
  void pin_custom_public_location(click_event.latlng.lat, click_event.latlng.lng, false);
}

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

let whole_map_zone_vector_layer: LeafletNamespace.Layer | null = null;
let is_initializing_vector_layer = false;
let has_patched_canvas_tile_click = false;
let zone_boxes_svg_renderer: LeafletNamespace.SVG | null = null;
let spot_pins_svg_renderer: LeafletNamespace.SVG | null = null;

function patch_vectorgrid_canvas_tile_click_for_overzoom(): void {
  if (has_patched_canvas_tile_click) {
    return;
  }
  const leaflet_canvas_tile_proto = (
    L as unknown as {
      Canvas?: {
        Tile?: {
          prototype?: {
            _onClick?: (dom_event: MouseEvent) => void;
          };
        };
      };
    }
  ).Canvas?.Tile?.prototype;
  if (!leaflet_canvas_tile_proto) {
    return;
  }
  has_patched_canvas_tile_click = true;

  // Leaflet.VectorGrid Canvas tiles break hit-testing above maxNativeZoom (zoom 15-19) and drop clicks on empty tile pixels.
  // Scaling via the canvas bounding box fixes zoom 15-19 taps and forwards non-blocking pixels cleanly to the map.
  leaflet_canvas_tile_proto._onClick = function (
    this: {
      _container?: HTMLCanvasElement;
      _size?: { x: number; y: number };
      _layers?: Record<
        string,
        {
          options?: { interactive?: boolean };
          properties?: Record<string, unknown>;
          _containsPoint?: (tile_point: LeafletNamespace.Point) => boolean;
        }
      >;
      _map?: {
        _draggableMoved: (layer: unknown) => boolean;
      };
      _fireEvent: (layers: unknown[] | false, dom_event: MouseEvent) => void;
    },
    dom_event: MouseEvent
  ): void {
    if (!this._container || !this._size || !this._map) {
      return;
    }
    if (dom_event.type !== 'click') {
      this._fireEvent(false, dom_event);
      return;
    }
    const tile_rect = this._container.getBoundingClientRect();
    if (tile_rect.width <= 0 || tile_rect.height <= 0) {
      this._fireEvent(false, dom_event);
      return;
    }
    const tile_local_point = L.point(
      ((dom_event.clientX - tile_rect.left) * this._size.x) / tile_rect.width,
      ((dom_event.clientY - tile_rect.top) * this._size.y) / tile_rect.height
    );

    let matched_restricted_layer: unknown = null;
    let matched_private_road_layer: unknown = null;

    const tile_layers = this._layers ?? {};
    for (const layer_key of Object.keys(tile_layers)) {
      const candidate_layer = tile_layers[layer_key];
      if (
        !candidate_layer?.options?.interactive ||
        typeof candidate_layer._containsPoint !== 'function' ||
        !candidate_layer._containsPoint(tile_local_point) ||
        this._map._draggableMoved(candidate_layer)
      ) {
        continue;
      }
      const feature_props = candidate_layer.properties ?? {};
      const feature_class = String(feature_props.class ?? '');
      const feature_access = String(feature_props.access ?? '');
      if (RESTRICTED_LANDUSE_CLASSES.has(feature_class) || RESTRICTED_AEROWAY_CLASSES.has(feature_class)) {
        matched_restricted_layer = candidate_layer;
        break;
      }
      if (feature_access === 'private' || feature_access === 'no') {
        matched_private_road_layer = candidate_layer;
      }
    }

    const blocking_layer = matched_restricted_layer ?? matched_private_road_layer;
    if (blocking_layer) {
      const dom_event_any = L.DomEvent as unknown as { fakeStop?: (ev: MouseEvent) => void };
      dom_event_any.fakeStop?.(dom_event);
      this._fireEvent([blocking_layer], dom_event);
    } else {
      this._fireEvent(false, dom_event);
    }
  };
}

async function initialize_whole_map_restricted_vector_layer(): Promise<void> {
  if (!application_state.authenticated || !leaflet_map || whole_map_zone_vector_layer || is_initializing_vector_layer) {
    return;
  }
  is_initializing_vector_layer = true;

  const leaflet_any = L as unknown as {
    DomEvent: Record<string, unknown>;
    canvas?: { tile?: unknown };
    vectorGrid?: {
      protobuf: (url: string, options: Record<string, unknown>) => LeafletNamespace.Layer;
    };
  };
  if (!leaflet_any.vectorGrid?.protobuf) {
    is_initializing_vector_layer = false;
    return;
  }

  // Required for Leaflet 1.9 + Leaflet.VectorGrid Canvas tile clicks (prevents fakeStop TypeError).
  if (typeof leaflet_any.DomEvent.fakeStop !== 'function') {
    leaflet_any.DomEvent.fakeStop =
      leaflet_any.DomEvent._fakeStop ??
      ((dom_event: { _stopped?: boolean }) => {
        if (dom_event) {
          dom_event._stopped = true;
        }
        return true;
      });
  }
  patch_vectorgrid_canvas_tile_click_for_overzoom();

  try {
    const tilejson_response = await fetch('https://tiles.openfreemap.org/planet');
    if (!tilejson_response.ok || !leaflet_map) {
      is_initializing_vector_layer = false;
      return;
    }
    const tilejson = (await tilejson_response.json()) as { tiles?: string[]; maxzoom?: number };
    const pbf_url_template = tilejson.tiles?.[0];
    if (!pbf_url_template || !leaflet_map) {
      is_initializing_vector_layer = false;
      return;
    }

    const empty_layer_style: never[] = [];
    const vector_options: Record<string, unknown> = {
      pane: 'zoneVectorMaskPane',
      interactive: true,
      minZoom: 12,
      maxNativeZoom: tilejson.maxzoom ?? 14,
      maxZoom: 19,
      updateWhenIdle: true,
      updateWhenZooming: false,
      keepBuffer: 1,
      vectorTileLayerStyles: {
        // Skip rendering water polygons on the client (server + cached water checks remain active).
        water: empty_layer_style,
        landuse: (properties: Record<string, unknown>) => {
          const land_class = String(properties.class ?? '');
          if (RESTRICTED_LANDUSE_CLASSES.has(land_class)) {
            return {
              fill: true,
              fillColor: PALETTE_ZONE_RESTRICTED_RED,
              fillOpacity: 0.24,
              stroke: true,
              color: PALETTE_ZONE_RESTRICTED_RED,
              weight: 0.85,
              opacity: 0.74,
            };
          }
          if (PRIVATE_LANDUSE_CLASSES.has(land_class)) {
            return {
              fill: true,
              fillColor: PALETTE_ZONE_PRIVATE_ORANGE,
              fillOpacity: 0.24,
              stroke: true,
              color: PALETTE_ZONE_PRIVATE_ORANGE,
              weight: 0.75,
              opacity: 0.68,
            };
          }
          return empty_layer_style;
        },
        aeroway: (properties: Record<string, unknown>) => {
          const aero_class = String(properties.class ?? '');
          if (RESTRICTED_AEROWAY_CLASSES.has(aero_class)) {
            return {
              fill: true,
              fillColor: PALETTE_ZONE_RESTRICTED_RED,
              fillOpacity: 0.24,
              stroke: true,
              color: PALETTE_ZONE_RESTRICTED_RED,
              weight: 0.85,
              opacity: 0.74,
            };
          }
          return empty_layer_style;
        },
        transportation: (properties: Record<string, unknown>, zoom: number) => {
          const access = String(properties.access ?? '');
          if (access === 'private' || access === 'no') {
            return {
              stroke: true,
              color: PALETTE_ZONE_PRIVATE_ORANGE,
              weight: zoom >= 15 ? 1.5 : 1.0,
              opacity: 0.78,
              fill: false,
            };
          }
          return empty_layer_style;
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
    };
    if (leaflet_any.canvas?.tile) {
      vector_options.rendererFactory = leaflet_any.canvas.tile;
    }

    const vector_layer = leaflet_any.vectorGrid.protobuf(pbf_url_template, vector_options);

    // Block clicks directly on shaded Red (Restricted) or Orange (Private) Canvas vector tiles immediately.
    vector_layer.on('click', (vector_click_event: LeafletNamespace.LeafletMouseEvent) => {
      if (!application_state.authenticated) {
        return;
      }
      if (is_picking_route_origin && active_route_context) {
        L.DomEvent.stopPropagation(vector_click_event);
        apply_manual_route_origin(vector_click_event.latlng.lat, vector_click_event.latlng.lng);
        return;
      }
      const clicked_layer = (vector_click_event as unknown as { layer?: { properties?: Record<string, unknown> } }).layer;
      const feature_props = clicked_layer?.properties ?? {};
      const feature_class = String(feature_props.class ?? '');
      const feature_access = String(feature_props.access ?? '');

      const is_red_restricted_click =
        RESTRICTED_LANDUSE_CLASSES.has(feature_class) || RESTRICTED_AEROWAY_CLASSES.has(feature_class);
      // Hard-block private-access roads immediately on tap; open barangay streets inside general residential shading are verified by the server.
      const is_orange_private_click = feature_access === 'private' || feature_access === 'no';

      if (is_red_restricted_click || is_orange_private_click) {
        L.DomEvent.stopPropagation(vector_click_event);
        clear_selection_for_blocked_zone();
        const zone_kind: RestrictedZoneKind = is_red_restricted_click ? 'restricted' : 'private';
        const readable_class = is_red_restricted_click
          ? feature_class
            ? feature_class.charAt(0).toUpperCase() + feature_class.slice(1).replace(/_/g, ' ')
            : 'Restricted Site'
          : 'Private Access Road';
        const reason_text = is_red_restricted_click
          ? `${readable_class} area is unavailable for requests. Tap an open public street instead.`
          : 'Private or gated access road cannot be requested. Tap an open public street instead.';
        open_blocked_zone_popup_at_point(
          vector_click_event.latlng.lat,
          vector_click_event.latlng.lng,
          zone_kind,
          readable_class,
          reason_text
        );
      }
    });

    whole_map_zone_vector_layer = vector_layer;
    whole_map_zone_vector_layer.addTo(leaflet_map);
  } catch {
    // Preset restricted/private boxes remain active if vector CDN is unreachable.
  } finally {
    is_initializing_vector_layer = false;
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
  if (selected_spot && should_pan_map && leaflet_map) {
    leaflet_map.setView([selected_spot.latitude, selected_spot.longitude], Math.max(leaflet_map.getZoom(), 15));
  }
  render_map_and_spot_dropdown();
  render_selected_spot_details();
}

function render_district_pills(): void {
  const district_bar = get_element<HTMLDivElement>('district_chip_strip');
  const unique_districts = Array.from(new Set(application_state.points_of_interest.map((spot) => spot.district_label)));
  const signature = `${application_state.selected_district}|${unique_districts.slice(0, 7).join(',')}`;
  if (signature === last_rendered_signatures.districts) {
    return;
  }
  last_rendered_signatures.districts = signature;

  if (application_state.points_of_interest.length === 0) {
    district_bar.hidden = true;
    district_bar.innerHTML = '';
    return;
  }
  district_bar.hidden = false;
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
  const mobile_starred_button = get_element<HTMLButtonElement>('mobile_starred_quick_button');
  const mobile_starred_count = get_element<HTMLSpanElement>('mobile_starred_quick_count');
  const mobile_starred_popover = get_element<HTMLDivElement>('mobile_starred_quick_popover');

  const starred_spots = application_state.starred_spot_ids
    .map((id) => application_state.points_of_interest.find((spot) => spot.point_of_interest_id === id))
    .filter((spot): spot is ApprovedPointOfInterest => Boolean(spot));

  const signature = starred_spots.map((spot) => `${spot.point_of_interest_id}:${spot.location_name}`).join('|');
  if (signature === last_rendered_signatures.starred) {
    return;
  }
  last_rendered_signatures.starred = signature;

  if (starred_spots.length === 0) {
    strip.hidden = true;
    strip.innerHTML = '';
    mobile_starred_button.hidden = true;
    mobile_starred_button.setAttribute('aria-expanded', 'false');
    mobile_starred_popover.hidden = true;
    mobile_starred_popover.innerHTML = '';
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

  mobile_starred_count.textContent = String(starred_spots.length);
  mobile_starred_button.hidden = false;
  mobile_starred_popover.innerHTML = starred_spots
    .map(
      (spot) => `
        <button type="button" class="mobile_starred_popover_row"
          data-mobile-starred-id="${spot.point_of_interest_id}"
          data-mobile-starred-lat="${spot.latitude}"
          data-mobile-starred-lng="${spot.longitude}">
          <strong>★ ${escape_html(spot.location_name)}</strong>
          <span>${escape_html(spot.district_label)}</span>
        </button>
      `
    )
    .join('');
}

function build_spot_popup_html(spot: ApprovedPointOfInterest): string {
  const open_tasks = spot.open_requests ?? [];
  const is_active_scout_mode = application_state.is_scout_on_duty;
  const is_starred = application_state.starred_spot_ids.includes(spot.point_of_interest_id);

  const is_fresh_sighting = Boolean(spot.latest_sighting?.is_fresh_clip);
  const sighting_age_label = spot.latest_sighting
    ? typeof spot.latest_sighting.minutes_ago === 'number'
      ? `${Math.max(1, spot.latest_sighting.minutes_ago)}m ago`
      : format_minutes_ago(spot.latest_sighting.submitted_at)
    : '';
  // Strictly hide Requester sighting unlock UI in Scout Mode and hide Scout claim UI in Requester Mode.
  const sighting_html =
    !is_active_scout_mode && spot.latest_sighting
      ? build_fresh_sighting_callout_html({
          recon_request_id: spot.latest_sighting.recon_request_id,
          location_name: spot.location_name,
          recon_tag: spot.latest_sighting.recon_tag,
          scout_quick_verdict: spot.latest_sighting.scout_quick_verdict,
          age_label: sighting_age_label,
          is_fresh_clip: is_fresh_sighting,
          can_watch_video: spot.latest_sighting.can_watch_video,
          already_unlocked: spot.latest_sighting.already_unlocked,
          can_unlock_for_pass: spot.latest_sighting.can_unlock_for_pass,
          unlock_pass_cost: spot.latest_sighting.unlock_pass_cost,
        })
      : '';

  const tasks_section_html = !is_active_scout_mode
    ? ''
    : open_tasks.length === 0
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
      ? `${spot.nearby_scout_count} scout nearby · ${open_tasks.length} open`
      : `0 scouts nearby · ${open_tasks.length} open`;

  const bottom_section_html = is_active_scout_mode
    ? `<div class="map_popup_secondary_actions">
         <button type="button" class="map_popup_action_btn" data-route-lat="${spot.latitude}" data-route-lng="${spot.longitude}" data-route-name="${escape_html(spot.location_name)}">
           Directions
         </button>
       </div>`
    : `<div class="map_popup_secondary_actions">
         <button type="button" class="map_popup_action_btn" data-route-lat="${spot.latitude}" data-route-lng="${spot.longitude}" data-route-name="${escape_html(spot.location_name)}">
           Directions
         </button>
         <button type="button" class="map_popup_action_btn" data-toggle-star-id="${spot.point_of_interest_id}" data-popup-star-button="true">
           ${is_starred ? '★ Starred' : '☆ Star'}
         </button>
       </div>`;

  return `
    <div class="map_popup_card is_compact_preview">
      <div class="map_popup_header_block">
        <h3 class="map_popup_title">${escape_html(spot.location_name)}</h3>
        <p class="map_popup_subtitle">${escape_html(spot.district_label)} — ${escape_html(scout_summary)}</p>
      </div>
      ${sighting_html}
      ${tasks_section_html}
      ${bottom_section_html}
    </div>
  `;
}

function render_map_and_spot_dropdown(preserve_open_popup = false): void {
  const filtered_spots = get_filtered_points_of_interest();
  if (leaflet_map && marker_layer_group) {
    const active_map = leaflet_map;
    const active_markers = marker_layer_group;
    const has_open_map_popup =
      preserve_open_popup && active_map.getContainer().querySelector('.leaflet-popup') !== null;

    if (!has_open_map_popup) {
      active_markers.clearLayers();
      spot_markers_by_poi_id.clear();
      if (active_geofence_circle && !application_state.custom_pinned_location) {
        active_map.removeLayer(active_geofence_circle);
        active_geofence_circle = null;
      }

      // Never render idle black dots on the map; show clean emerald markers only for active/live/selected spots.
      filtered_spots.forEach((spot) => {
        const has_open_tasks = spot.open_request_count > 0;
        const has_scouts_nearby = spot.nearby_scout_count > 0;
        const has_fresh_clip = Boolean(spot.latest_sighting?.is_fresh_clip);
        const is_selected = spot.point_of_interest_id === application_state.selected_poi_id;

        if (!is_selected && !has_open_tasks && !has_scouts_nearby && !has_fresh_clip) {
          return;
        }

        const pin_marker = L.circleMarker([spot.latitude, spot.longitude], {
          pane: 'spotPinsPane',
          renderer: spot_pins_svg_renderer ?? undefined,
          radius: is_selected || has_open_tasks ? 10 : 7.5,
          color: PALETTE_WHITE,
          weight: 2,
          fillColor: PALETTE_EMERALD,
          fillOpacity: 1,
        });

        pin_marker.bindPopup(build_spot_popup_html(spot), create_responsive_leaflet_popup_options());
        pin_marker.on('click', (marker_click_event: LeafletNamespace.LeafletMouseEvent) => {
          L.DomEvent.stopPropagation(marker_click_event);
          clear_custom_pin_visuals();
          application_state.selected_poi_id = spot.point_of_interest_id;
          if (!application_state.is_scout_on_duty) {
            switch_active_workspace_tab('requester');
            set_workspace_panel_visibility(true);
            if (window.innerWidth <= 860) {
              mobile_sheet_controller?.set_snap_state('half');
            }
          }
          render_selected_spot_details();
          get_element<HTMLSelectElement>('spot_dropdown_select').value = String(spot.point_of_interest_id);
          pin_marker.setPopupContent(build_spot_popup_html(spot));
          if (active_geofence_circle) {
            active_map.removeLayer(active_geofence_circle);
          }
          active_geofence_circle = L.circle([spot.latitude, spot.longitude], {
            radius: spot.allowed_radius_meters,
            color: PALETTE_EMERALD,
            weight: 1,
            dashArray: '4 4',
            fillColor: PALETTE_EMERALD,
            fillOpacity: 0.08,
            interactive: false,
          }).addTo(active_map);
        });
        pin_marker.addTo(active_markers);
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
          }).addTo(active_map);
        }
      });
    }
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
    const fresh_block = custom_pin.fresh_sighting
      ? build_fresh_sighting_callout_html({
          recon_request_id: custom_pin.fresh_sighting.recon_request_id,
          location_name: custom_pin.fresh_sighting.location_name,
          recon_tag: custom_pin.fresh_sighting.recon_tag,
          scout_quick_verdict: custom_pin.fresh_sighting.scout_quick_verdict,
          age_label: `${Math.max(1, custom_pin.fresh_sighting.minutes_ago)}m ago`,
          is_fresh_clip: true,
          can_watch_video: custom_pin.fresh_sighting.can_watch_video,
          already_unlocked: custom_pin.fresh_sighting.already_unlocked,
          can_unlock_for_pass: custom_pin.fresh_sighting.can_unlock_for_pass,
          unlock_pass_cost: custom_pin.fresh_sighting.unlock_pass_cost,
          near_location_hint: custom_pin.fresh_sighting.location_name,
        })
      : '';
    details_box.innerHTML = `
      <div class="row_between">
        <div class="spot_meta_line">
          <span class="meta_dot_live"></span>
          <span>${escape_html(custom_pin.location_name)} (${escape_html(custom_pin.district_label)})</span>
        </div>
        ${verification_badge}
      </div>
      ${fresh_block}
      ${custom_pin.ai_reason ? `<p class="whisper_note">${escape_html(custom_pin.ai_reason)}</p>` : ''}
      <div class="inline_group">
        <button type="button" class="quiet_text_button"
          data-route-lat="${custom_pin.latitude}"
          data-route-lng="${custom_pin.longitude}"
          data-route-name="${escape_html(custom_pin.location_name)}">
          Directions
        </button>
      </div>
    `;
    submit_button.disabled = false;
    return;
  }

  const selected_spot = application_state.points_of_interest.find(
    (spot) => spot.point_of_interest_id === application_state.selected_poi_id
  );

  if (!selected_spot) {
    details_box.innerHTML =
      '<p class="secondary_text">Tap any open public road or barangay street to request a 3-second clip. Gated subdivisions, private lots, and red restricted areas are blocked.</p>';
    submit_button.disabled = true;
    return;
  }

  const has_scouts = selected_spot.nearby_scout_count > 0;
  const is_starred = application_state.starred_spot_ids.includes(selected_spot.point_of_interest_id);
  const scout_text = has_scouts
    ? `${selected_spot.nearby_scout_count} scout nearby right now`
    : 'No scout nearby yet — auto-refunds in 15m if unclaimed';

  const sighting_age_text = selected_spot.latest_sighting
    ? typeof selected_spot.latest_sighting.minutes_ago === 'number'
      ? `${Math.max(1, selected_spot.latest_sighting.minutes_ago)}m ago`
      : format_minutes_ago(selected_spot.latest_sighting.submitted_at)
    : '';
  const sighting_line = selected_spot.latest_sighting
    ? build_fresh_sighting_callout_html({
        recon_request_id: selected_spot.latest_sighting.recon_request_id,
        location_name: selected_spot.location_name,
        recon_tag: selected_spot.latest_sighting.recon_tag,
        scout_quick_verdict: selected_spot.latest_sighting.scout_quick_verdict,
        age_label: sighting_age_text,
        is_fresh_clip: Boolean(selected_spot.latest_sighting.is_fresh_clip),
        can_watch_video: selected_spot.latest_sighting.can_watch_video,
        already_unlocked: selected_spot.latest_sighting.already_unlocked,
        can_unlock_for_pass: selected_spot.latest_sighting.can_unlock_for_pass,
        unlock_pass_cost: selected_spot.latest_sighting.unlock_pass_cost,
      })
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
    const sheet_pass_balance = document.getElementById('sheet_pass_balance');
    if (sheet_pass_balance) {
      sheet_pass_balance.textContent = String(application_state.user.check_pass_balance);
    }
    const sheet_points_balance = document.getElementById('sheet_points_balance');
    if (sheet_points_balance) {
      sheet_points_balance.textContent = String(application_state.user.earned_reward_points);
    }
    get_element<HTMLElement>('rewards_pass_stat').textContent = String(application_state.user.check_pass_balance);
    get_element<HTMLElement>('rewards_points_stat').textContent = String(application_state.user.earned_reward_points);
    admin_tab.hidden = !application_state.user.is_admin;
    const nav_admin_launch = document.getElementById('open_admin_dashboard_nav_button') as HTMLButtonElement | null;
    if (nav_admin_launch) {
      nav_admin_launch.hidden = !application_state.user.is_admin;
    }
    if (application_state.user.is_admin && !admin_dashboard_controller) {
      void ensure_admin_dashboard_controller_loaded();
    } else {
      admin_dashboard_controller?.set_admin_access_visible(application_state.user.is_admin);
    }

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

function dispatch_browser_alert_notification(title: string, body: string): void {
  if (!application_state.browser_notifications_enabled || typeof Notification === 'undefined') {
    return;
  }
  if (Notification.permission !== 'granted') {
    return;
  }
  const options: NotificationOptions = {
    body,
    icon: '/web_assets/pacheck_ph_favicon_icon.png',
    badge: '/web_assets/pacheck_ph_pin_mark.png',
  };
  if (service_worker_registration && typeof service_worker_registration.showNotification === 'function') {
    void service_worker_registration.showNotification(title, options).catch(() => undefined);
    return;
  }
  try {
    new Notification(title, options);
  } catch {
    // Ignore notification errors in restricted mobile browser tabs.
  }
}

function render_requester_clips_list(force_render = false): void {
  let newly_arrived_spot_name = '';
  application_state.requester_requests.forEach((record) => {
    if (record.request_status === 'submitted' && !application_state.known_submitted_clip_ids.has(record.recon_request_id)) {
      if (application_state.known_submitted_clip_ids.size > 0) {
        newly_arrived_spot_name = record.location_name;
      }
      application_state.known_submitted_clip_ids.add(record.recon_request_id);
    }
  });
  if (newly_arrived_spot_name !== '') {
    play_gentle_notification_ping(880);
    show_sonner_toast('Your live 3-second clip has arrived.');
    dispatch_browser_alert_notification(
      'PaCheck PH — Live clip ready',
      `Your 3-second clip for ${newly_arrived_spot_name} is ready to view.`
    );
  }

  if (!force_render && application_state.active_tab !== 'requester') {
    dirty_workspace_tabs.add('requester');
    return;
  }

  const requester_signature = JSON.stringify({
    auth: application_state.authenticated,
    lang: application_state.language,
    items: application_state.requester_requests.map((item) => [
      item.recon_request_id,
      item.request_status,
      item.has_playable_video,
      item.scout_quick_verdict,
      item.ai_match_status,
      item.request_expires_at,
    ]),
    unlocked: application_state.unlocked_clips.map((item) => [
      item.recon_request_id,
      item.request_status,
      item.has_playable_video,
      item.unlocked_at,
    ]),
  });
  if (!force_render && requester_signature === last_rendered_signatures.requester) {
    return;
  }
  last_rendered_signatures.requester = requester_signature;

  const container = get_element<HTMLDivElement>('requester_checks_list');
  const unlocked_section = get_element<HTMLDivElement>('unlocked_clips_section');
  const unlocked_list = get_element<HTMLDivElement>('unlocked_clips_list');

  if (!application_state.authenticated || application_state.unlocked_clips.length === 0) {
    unlocked_section.hidden = true;
    unlocked_list.innerHTML = '';
  } else {
    unlocked_section.hidden = false;
    unlocked_list.innerHTML = application_state.unlocked_clips
      .map((clip) => {
        const verdict_chip = clip.scout_quick_verdict
          ? `<span class="status_badge is_live">${escape_html(clip.scout_quick_verdict)}</span>`
          : '';
        const status_badge =
          Number(clip.has_playable_video) === 1
            ? '<span class="status_badge is_live">Unlocked</span>'
            : '<span class="status_badge">Expired</span>';
        const watch_button =
          Number(clip.has_playable_video) === 1
            ? `<button type="button" class="primary_accent_button compact_pill_button" data-watch-clip-id="${clip.recon_request_id}" data-watch-clip-status="approved" data-watch-clip-title="${escape_html(clip.location_name)}" data-watch-ai-summary="${escape_html(clip.ai_match_summary ?? '')}" data-watch-verdict="${escape_html(clip.scout_quick_verdict ?? '')}">Watch clip</button>`
            : '';
        return `
          <div class="item_row_card">
            <div class="row_between">
              <strong class="row_title">${escape_html(clip.location_name)}</strong>
              ${status_badge}
            </div>
            <div class="row_between">
              <div class="inline_group wrap_group">
                <span class="whisper_note">${escape_html(get_tag_label(clip.recon_tag))}</span>
                ${verdict_chip}
              </div>
              <div class="inline_group">${watch_button}</div>
            </div>
          </div>
        `;
      })
      .join('');
  }

  if (!application_state.authenticated || application_state.requester_requests.length === 0) {
    container.innerHTML = '<p class="secondary_text">No clips requested yet.</p>';
    return;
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
      const share_button =
        record.request_status === 'approved' &&
        Number(record.has_playable_video) === 1
          ? `<button type="button" class="secondary_outline_button" data-share-sighting-id="${record.recon_request_id}" data-share-sighting-name="${escape_html(record.location_name)}">Share 24h</button>`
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
            <div class="inline_group">
              ${share_button}
              ${watch_button}
            </div>
          </div>
        </div>
      `;
    })
    .join('');
}

function render_scout_view(force_render = false): void {
  if (!force_render && application_state.active_tab !== 'scout') {
    dirty_workspace_tabs.add('scout');
    return;
  }

  const scout_signature = JSON.stringify({
    lang: application_state.language,
    duty: application_state.is_scout_on_duty,
    admin: Boolean(application_state.user?.is_admin),
    own: application_state.own_nearby_request_count,
    claims: application_state.scout_assignments.map((item) => [
      item.recon_request_id,
      item.request_status,
      item.claim_expires_at,
      item.scout_quick_verdict,
    ]),
    nearby: application_state.nearby_open_requests.map((item) => [
      item.recon_request_id,
      item.distance_meters,
      item.request_expires_at,
    ]),
  });
  if (!force_render && scout_signature === last_rendered_signatures.scout) {
    return;
  }
  last_rendered_signatures.scout = scout_signature;

  const claimed_wrapper = get_element<HTMLDivElement>('scout_claimed_wrapper');
  const claimed_container = get_element<HTMLDivElement>('scout_claimed_checks_list');
  const nearby_container = get_element<HTMLDivElement>('scout_nearby_open_checks_list');
  const completed_container = get_element<HTMLDivElement>('scout_completed_history_list');

  const active_claims = application_state.scout_assignments.filter(
    (item) => item.request_status === 'claimed' || item.request_status === 'processing_video'
  );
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

  const past = application_state.scout_assignments.filter(
    (item) => item.request_status !== 'claimed' && item.request_status !== 'processing_video'
  );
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

function render_rewards_view(force_render = false): void {
  if (!force_render && application_state.active_tab !== 'rewards') {
    dirty_workspace_tabs.add('rewards');
    return;
  }

  const scout_points = application_state.user?.earned_reward_points ?? 0;
  const rewards_signature = JSON.stringify({
    auth: application_state.authenticated,
    pts: scout_points,
    egc: application_state.available_egc_catalog,
    topups: application_state.pass_topup_requests.map((item) => [item.topup_id, item.topup_status]),
    redemptions: application_state.reward_redemptions.map((item) => [item.redemption_id, item.fulfillment_status]),
    ledger: application_state.account_ledger_entries.slice(0, 15).map((item) => item.ledger_entry_id),
  });
  if (!force_render && rewards_signature === last_rendered_signatures.rewards) {
    return;
  }
  last_rendered_signatures.rewards = rewards_signature;

  const convert_one_btn = document.getElementById('convert_1_pass_button') as HTMLButtonElement | null;
  const convert_two_btn = document.getElementById('convert_2_passes_button') as HTMLButtonElement | null;
  if (convert_one_btn) {
    convert_one_btn.disabled = !application_state.authenticated || scout_points < 25;
  }
  if (convert_two_btn) {
    convert_two_btn.disabled = !application_state.authenticated || scout_points < 50;
  }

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
            const entry_label =
              entry.external_payment_reference === 'points_to_check_pass_conversion'
                ? 'Scout Points → Check Pass'
                : entry.external_payment_reference === 'clip_unlock_purchase'
                ? 'Clip unlocked'
                : entry.external_payment_reference === 'clip_unlock_royalty'
                ? 'Clip unlock reward'
                : LEDGER_LABELS[entry.entry_type] ?? entry.entry_type;
            return `
              <div class="item_row_card">
                <div class="row_between">
                  <strong class="row_title">${escape_html(entry_label)}</strong>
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

  const notifications_switch = document.getElementById('settings_toggle_notifications_button') as HTMLButtonElement | null;
  if (notifications_switch) {
    const permission_granted = typeof Notification !== 'undefined' && Notification.permission === 'granted';
    const alerts_active = application_state.browser_notifications_enabled && permission_granted;
    notifications_switch.classList.toggle('is_on', alerts_active);
    notifications_switch.setAttribute('aria-checked', String(alerts_active));
  }

  const heat_switch = document.getElementById('settings_toggle_heat_presence_button') as HTMLButtonElement | null;
  if (heat_switch) {
    const heat_enabled = application_state.user.share_coarse_heat_presence !== false;
    heat_switch.classList.toggle('is_on', heat_enabled);
    heat_switch.setAttribute('aria-checked', String(heat_enabled));
  }

  document.querySelectorAll<HTMLButtonElement>('[data-language-choice]').forEach((lang_button) => {
    lang_button.classList.toggle('is_active', lang_button.dataset.languageChoice === application_state.language);
  });
}

function render_admin_view(force_render = false): void {
  if (!application_state.user?.is_admin || !application_state.admin_queues || !application_state.safety_status) {
    return;
  }
  if (!force_render && application_state.active_tab !== 'admin') {
    dirty_workspace_tabs.add('admin');
    return;
  }
  const admin_signature = JSON.stringify({
    safety: application_state.safety_status,
    queues: application_state.admin_queues,
  });
  if (!force_render && admin_signature === last_rendered_signatures.admin) {
    return;
  }
  last_rendered_signatures.admin = admin_signature;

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
  if (!application_state.authenticated) {
    if (requester_auto_refresh_timer_id !== null) {
      window.clearInterval(requester_auto_refresh_timer_id);
      requester_auto_refresh_timer_id = null;
      requester_auto_refresh_interval_ms = 0;
    }
    return;
  }

  const is_waiting_for_clip = application_state.requester_requests.some(
    (item) => item.request_status === 'open' || item.request_status === 'claimed'
  );
  const desired_interval_ms = is_waiting_for_clip ? 8000 : 15000;

  if (requester_auto_refresh_timer_id !== null && requester_auto_refresh_interval_ms === desired_interval_ms) {
    return;
  }
  if (requester_auto_refresh_timer_id !== null) {
    window.clearInterval(requester_auto_refresh_timer_id);
  }
  requester_auto_refresh_interval_ms = desired_interval_ms;
  requester_auto_refresh_timer_id = window.setInterval(() => {
    if (!document.hidden && application_state.authenticated) {
      void refresh_application_data();
    }
  }, desired_interval_ms);
}

function open_foreground_location_disclosure_modal(): void {
  const disclosure_overlay = get_element<HTMLDivElement>('foreground_location_disclosure_overlay');
  if (!disclosure_overlay.hidden) {
    return;
  }
  disclosure_overlay.hidden = false;
  activate_modal_focus_trap(disclosure_overlay, get_element<HTMLButtonElement>('accept_location_disclosure_button'));
}

function close_foreground_location_disclosure_modal(): void {
  const disclosure_overlay = get_element<HTMLDivElement>('foreground_location_disclosure_overlay');
  if (disclosure_overlay.hidden) {
    return;
  }
  disclosure_overlay.hidden = true;
  release_modal_focus_trap();
}

function stop_automatic_foreground_location_tracking(): void {
  if (active_foreground_gps_watch_id !== null && navigator.geolocation) {
    navigator.geolocation.clearWatch(active_foreground_gps_watch_id);
    active_foreground_gps_watch_id = null;
    active_foreground_gps_watch_is_coarse = false;
  }
  const locate_button = document.getElementById('locate_me_button');
  if (locate_button) {
    locate_button.classList.remove('is_tracking_live');
  }
}

function start_foreground_geolocation_watch(use_coarse_fallback = false): void {
  if (!application_state.authenticated || document.hidden || !navigator.geolocation) {
    return;
  }
  if (!window.isSecureContext && !IS_LOCAL_DEVELOPMENT_HOST) {
    return;
  }
  if (active_foreground_gps_watch_id !== null) {
    navigator.geolocation.clearWatch(active_foreground_gps_watch_id);
    active_foreground_gps_watch_id = null;
  }
  active_foreground_gps_watch_is_coarse = use_coarse_fallback;
  active_foreground_gps_watch_id = navigator.geolocation.watchPosition(
    (position) => {
      if (!application_state.authenticated || document.hidden) {
        stop_automatic_foreground_location_tracking();
        return;
      }
      const simulated_spot_id = Number(get_element<HTMLSelectElement>('localhost_gps_spot_select').value || 0);
      if (IS_LOCAL_DEVELOPMENT_HOST && simulated_spot_id > 0) {
        return;
      }
      const fresh_fix: GpsCoordinateFix = {
        latitude: position.coords.latitude,
        longitude: position.coords.longitude,
        accuracy_meters: Math.max(1, Math.round(position.coords.accuracy || 50)),
        is_simulated: false,
      };
      cached_browser_gps_fix = { fix: fresh_fix, captured_at_ms: Date.now() };
      const should_auto_center = !has_auto_centered_on_live_gps;
      update_user_location_on_map(fresh_fix, should_auto_center);
    },
    (watch_error) => {
      if (watch_error.code === 1) {
        stop_automatic_foreground_location_tracking();
        return;
      }
      // Fall back to coarse network/Wi-Fi location when high-accuracy GPS times out indoors or on mobile cold start.
      if (!active_foreground_gps_watch_is_coarse) {
        start_foreground_geolocation_watch(true);
      }
    },
    {
      enableHighAccuracy: !use_coarse_fallback,
      timeout: use_coarse_fallback ? 15000 : 10000,
      maximumAge: use_coarse_fallback ? 30000 : 8000,
    }
  );
  const locate_button = document.getElementById('locate_me_button');
  if (locate_button && live_user_gps_fix) {
    locate_button.classList.add('is_tracking_live');
  }
}

async function start_automatic_foreground_location_tracking(should_center_on_first_fix = true): Promise<void> {
  if (!application_state.authenticated || document.hidden) {
    return;
  }
  if (!navigator.geolocation && !IS_LOCAL_DEVELOPMENT_HOST) {
    return;
  }
  if (!window.isSecureContext && !IS_LOCAL_DEVELOPMENT_HOST) {
    return;
  }

  try {
    const initial_fix = await get_fresh_gps_fix(false);
    const should_center_now = should_center_on_first_fix && !has_auto_centered_on_live_gps;
    update_user_location_on_map(initial_fix, should_center_now);
  } catch {
    // Watch below will still catch a fix if the GPS chip wakes up seconds later.
  }

  if (navigator.geolocation && (window.isSecureContext || IS_LOCAL_DEVELOPMENT_HOST)) {
    start_foreground_geolocation_watch(false);
  }
}

async function initialize_automatic_foreground_location_on_workspace_enter(): Promise<void> {
  if (!application_state.authenticated || document.hidden) {
    return;
  }
  const simulated_spot_id = Number(get_element<HTMLSelectElement>('localhost_gps_spot_select').value || 0);
  if (IS_LOCAL_DEVELOPMENT_HOST && simulated_spot_id > 0) {
    await start_automatic_foreground_location_tracking(true);
    return;
  }
  if (!navigator.geolocation || (!window.isSecureContext && !IS_LOCAL_DEVELOPMENT_HOST)) {
    return;
  }

  let permission_state: 'granted' | 'denied' | 'prompt' | 'unknown' = 'unknown';
  if (navigator.permissions && typeof navigator.permissions.query === 'function') {
    try {
      const permission_status = await navigator.permissions.query({ name: 'geolocation' });
      permission_state = permission_status.state;
    } catch {
      permission_state = 'unknown';
    }
  }

  if (permission_state === 'granted') {
    save_foreground_location_disclosure_accepted(true);
    await start_automatic_foreground_location_tracking(true);
    return;
  }
  if (permission_state === 'denied') {
    return;
  }
  if (load_foreground_location_disclosure_accepted()) {
    await start_automatic_foreground_location_tracking(true);
    return;
  }
  const was_dismissed_this_session = window.sessionStorage.getItem('pcph_location_disclosure_dismissed') === '1';
  if (!was_dismissed_this_session) {
    window.setTimeout(() => {
      if (application_state.authenticated && !document.hidden && !load_foreground_location_disclosure_accepted()) {
        open_foreground_location_disclosure_modal();
      }
    }, 450);
  }
}

function set_notification_center_open(is_open: boolean): void {
  const backdrop = get_element<HTMLDivElement>('notification_center_backdrop');
  const bell_button = get_element<HTMLButtonElement>('open_notifications_button');
  const close_button = get_element<HTMLButtonElement>('close_notifications_button');

  backdrop.hidden = !is_open;
  bell_button.classList.toggle('is_open', is_open);
  bell_button.setAttribute('aria-expanded', String(is_open));

  if (is_open) {
    render_live_notification_center(false);
    activate_modal_focus_trap(backdrop, close_button);
    if (application_state.authenticated && !document.hidden) {
      void refresh_application_data();
    }
  } else {
    release_modal_focus_trap();
  }
}

function render_live_notification_center(allow_new_alert_effects = true): void {
  const bell_badge = get_element<HTMLSpanElement>('notification_bell_badge');
  const bell_button = get_element<HTMLButtonElement>('open_notifications_button');
  const list_container = get_element<HTMLDivElement>('notification_center_list');
  const location_status_row = get_element<HTMLDivElement>('notification_location_status_row');

  if (!application_state.authenticated || !application_state.user) {
    latest_live_notifications = [];
    bell_badge.hidden = true;
    bell_badge.textContent = '0';
    list_container.innerHTML = '';
    location_status_row.innerHTML = '';
    return;
  }

  latest_live_notifications = build_live_notification_feed({
    authenticated: application_state.authenticated,
    user: application_state.user,
    safety_status: application_state.safety_status,
    points_of_interest: application_state.points_of_interest,
    nearby_open_requests: application_state.nearby_open_requests,
    requester_requests: application_state.requester_requests,
    scout_assignments: application_state.scout_assignments,
    reward_redemptions: application_state.reward_redemptions,
    available_egc_catalog: application_state.available_egc_catalog,
    account_ledger_entries: application_state.account_ledger_entries,
    user_gps_fix: live_user_gps_fix,
    tag_labels: get_copy().tag_labels,
  });

  const unread_notifications = latest_live_notifications.filter(
    (item) => !read_notification_ids.has(item.notification_id)
  );
  const unread_count = unread_notifications.length;
  bell_badge.hidden = unread_count === 0;
  bell_badge.textContent = unread_count > 9 ? '9+' : String(unread_count);
  bell_button.setAttribute(
    'aria-label',
    unread_count > 0 ? `Open notifications (${unread_count} unread)` : 'Open notifications'
  );

  const newly_arrived_unread: LiveNotificationItem[] = [];
  for (const notification of latest_live_notifications) {
    if (!known_live_notification_ids.has(notification.notification_id)) {
      known_live_notification_ids.add(notification.notification_id);
      if (has_seeded_live_notifications && !read_notification_ids.has(notification.notification_id)) {
        newly_arrived_unread.push(notification);
      }
    }
  }
  has_seeded_live_notifications = true;

  if (allow_new_alert_effects && newly_arrived_unread.length > 0) {
    bell_button.classList.remove('has_new_alert');
    void bell_button.offsetWidth;
    bell_button.classList.add('has_new_alert');

    const urgent_arrival = newly_arrived_unread.find(
      (item) => item.is_urgent && item.category !== 'clip_update'
    );
    if (urgent_arrival) {
      play_gentle_notification_ping(urgent_arrival.category === 'close_pin' ? 780 : 840);
      show_sonner_toast(`${urgent_arrival.title} — ${urgent_arrival.meta_label}`);
    }
  }

  const close_pin_radius = resolve_user_close_pin_radius_meters(application_state.user);
  if (live_user_gps_fix) {
    const is_in_ph = is_coordinate_inside_philippines_archipelago(
      live_user_gps_fix.latitude,
      live_user_gps_fix.longitude
    );
    location_status_row.innerHTML = is_in_ph
      ? `<span>Live GPS active (±${live_user_gps_fix.accuracy_meters}m) · Close pins within ${close_pin_radius}m</span>`
      : `<span>GPS outside PH · Close-pin radius ${close_pin_radius}m</span>`;
  } else {
    location_status_row.innerHTML = `
      <span>Auto-location paused · Enable GPS for close-pin alerts</span>
      <button type="button" class="quiet_text_button" data-notification-enable-gps="1">Enable</button>
    `;
  }

  const filtered_items = filter_live_notifications(latest_live_notifications, active_notification_filter);
  if (filtered_items.length === 0) {
    list_container.innerHTML = `<p class="notification_empty_state">${escape_html(get_copy().notifications_empty)}</p>`;
    return;
  }

  list_container.innerHTML = filtered_items
    .map((item) => {
      const is_unread = !read_notification_ids.has(item.notification_id);
      const dot_class =
        item.category === 'reward'
          ? 'is_reward'
          : item.category === 'safety'
            ? 'is_safety'
            : '';
      return `
        <button type="button" class="notification_item_card${is_unread ? ' is_unread' : ''}"
          data-notification-id="${escape_html(item.notification_id)}">
          <span class="notification_cat_dot ${dot_class}" aria-hidden="true"></span>
          <span class="notification_item_body">
            <span class="notification_item_top_row">
              <span class="notification_item_title">${escape_html(item.title)}</span>
              <span class="notification_item_meta">${escape_html(item.meta_label)}</span>
            </span>
            <p class="notification_item_detail">${escape_html(item.detail)}</p>
          </span>
        </button>
      `;
    })
    .join('');
}

function open_requester_clip_review_by_id(recon_request_id: number): boolean {
  const matched_clip = application_state.requester_requests.find(
    (record) => record.recon_request_id === recon_request_id && Number(record.has_playable_video) === 1
  );
  if (!matched_clip) {
    return false;
  }
  application_state.active_review_request_id = matched_clip.recon_request_id;
  get_element<HTMLHeadingElement>('video_review_heading').textContent = matched_clip.location_name;
  const summary_parts = [
    matched_clip.scout_quick_verdict ? `Scout verdict: ${matched_clip.scout_quick_verdict}` : '',
    matched_clip.ai_match_summary ?? '',
    'Muted, faces blurred, 24h TTL',
  ].filter(Boolean);
  get_element<HTMLParagraphElement>('video_review_ai_summary').textContent = summary_parts.join(' — ');
  const player = get_element<HTMLVideoElement>('blurred_review_video_player');
  player.src = `/api/stream_blurred_recon_video.php?recon_request_id=${matched_clip.recon_request_id}&t=${Date.now()}`;
  get_element<HTMLDivElement>('video_review_controls_block').hidden = matched_clip.request_status !== 'submitted';
  const review_overlay = get_element<HTMLDivElement>('video_review_overlay');
  review_overlay.hidden = false;
  activate_modal_focus_trap(review_overlay, get_element<HTMLButtonElement>('close_video_review_button'));
  return true;
}

function handle_notification_item_action(notification_id: string): void {
  const matched_item = latest_live_notifications.find((item) => item.notification_id === notification_id);
  if (!matched_item) {
    return;
  }
  read_notification_ids.add(matched_item.notification_id);
  save_read_notification_ids(read_notification_ids);
  set_notification_center_open(false);
  render_live_notification_center(false);

  switch (matched_item.action_type) {
    case 'focus_spot':
      if (matched_item.point_of_interest_id) {
        select_point_of_interest(matched_item.point_of_interest_id, true);
      }
      if (application_state.is_scout_on_duty) {
        set_workspace_panel_visibility(true);
        switch_active_workspace_tab('scout');
      }
      break;
    case 'watch_clip':
      if (application_state.is_scout_on_duty) {
        void switch_workspace_app_mode('requester', {
          auto_watch_clip_id: matched_item.recon_request_id,
          open_workspace_panel: true,
        });
      } else if (!matched_item.recon_request_id || !open_requester_clip_review_by_id(matched_item.recon_request_id)) {
        set_workspace_panel_visibility(true);
        switch_active_workspace_tab('requester');
      }
      break;
    case 'open_earn_tab':
      if (application_state.is_scout_on_duty) {
        set_workspace_panel_visibility(true);
        switch_active_workspace_tab('scout');
      } else {
        void switch_workspace_app_mode('scout', { open_workspace_panel: true });
      }
      break;
    case 'open_rewards_load':
      set_workspace_panel_visibility(true);
      switch_active_workspace_tab('rewards');
      if (application_state.is_scout_on_duty) {
        switch_reward_subtab('load');
      }
      break;
    case 'open_rewards_egc':
      set_workspace_panel_visibility(true);
      switch_active_workspace_tab('rewards');
      if (application_state.is_scout_on_duty) {
        switch_reward_subtab('egc');
      }
      break;
    case 'open_rewards_history':
      set_workspace_panel_visibility(true);
      switch_active_workspace_tab('rewards');
      switch_reward_subtab('history');
      break;
    case 'enable_location':
      if (load_foreground_location_disclosure_accepted()) {
        void start_automatic_foreground_location_tracking(true);
      } else {
        open_foreground_location_disclosure_modal();
      }
      break;
    case 'open_check_tab':
    default:
      if (application_state.is_scout_on_duty) {
        void switch_workspace_app_mode('requester', { open_workspace_panel: true });
      } else {
        set_workspace_panel_visibility(true);
        switch_active_workspace_tab('requester');
      }
      break;
  }
}

function render_landing_guest_sightings_banner(): void {
  const bar = document.getElementById('landing_guest_sightings_bar') as HTMLDivElement | null;
  const label = document.getElementById('landing_guest_sightings_label') as HTMLSpanElement | null;
  if (!bar || !label) {
    return;
  }
  const count = application_state.guest_live_sightings.length;
  if (application_state.authenticated || count === 0) {
    bar.hidden = true;
    return;
  }
  const latest = application_state.guest_live_sightings[0];
  label.textContent = `${count} recent PH sighting${count === 1 ? '' : 's'} on map · Latest: ${latest.location_name} (${latest.minutes_ago}m ago)`;
  bar.hidden = false;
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
    application_state.guest_live_sightings = poi_response.guest_live_sightings ?? [];
    application_state.active_scout_heat_zones = poi_response.active_scout_heat_zones ?? [];
    const mapbox_token = poi_response.mapbox_access_token ?? '';
    application_state.mapbox_access_token = mapbox_token.trim();
    application_state.authenticated = account_response.authenticated;
    application_state.user = account_response.user ?? null;
    application_state.legal_versions = account_response.legal_versions ?? application_state.legal_versions;
    application_state.legal_compliance = account_response.legal_compliance ?? null;
    if (account_response.authenticated && account_response.legal_compliance) {
      void import('./legal_reacceptance_and_consent_controller.js').then((mod) => {
        mod.render_and_sync_legal_compliance_ui(application_state.legal_compliance, {
          show_toast: show_sonner_toast,
          refresh_app_state: refresh_application_data,
          sign_out_user: perform_sign_out,
        });
      });
    }
    application_state.safety_status = account_response.safety_status;
    application_state.beta_access_config = account_response.beta_access_config ?? null;
    sync_beta_access_and_apk_ui();
    application_state.available_egc_catalog = account_response.available_egc_catalog;
    application_state.requester_requests = account_response.requester_requests ?? [];
    application_state.unlocked_clips = account_response.unlocked_clips ?? [];
    application_state.scout_assignments = account_response.scout_assignments ?? [];
    application_state.reward_redemptions = account_response.reward_redemptions ?? [];
    application_state.pass_topup_requests = account_response.pass_topup_requests ?? [];
    application_state.account_ledger_entries = account_response.account_ledger_entries ?? [];
    application_state.admin_queues = account_response.admin_queues ?? null;

    if (!is_switching_app_mode) {
      const server_scout_on_duty = Boolean(account_response.authenticated && account_response.user?.is_scout_on_duty);
      const mode_changed_from_server =
        !has_synced_initial_server_mode || application_state.is_scout_on_duty !== server_scout_on_duty;
      application_state.is_scout_on_duty = server_scout_on_duty;
      if (account_response.authenticated) {
        has_synced_initial_server_mode = true;
      }
      if (mode_changed_from_server) {
        if (server_scout_on_duty) {
          start_scout_radar_loop();
          void run_scout_radar_poll();
        } else {
          stop_scout_radar();
          application_state.nearby_open_requests = [];
          application_state.own_nearby_request_count = 0;
        }
      }
    }

    if (last_applied_language !== application_state.language) {
      apply_language_copy();
      last_applied_language = application_state.language;
    }
    sync_authenticated_view_mode();
    if (application_state.authenticated) {
      upgrade_map_tiles_to_mapbox_if_configured(mapbox_token);
      render_header_and_safety();
      apply_strict_mode_navigation_and_panels();
      render_district_pills();
      render_active_scout_heat_zones();
      render_restricted_zone_boxes();
      render_map_and_spot_dropdown(true);
      render_selected_spot_details();
      render_requester_clips_list();
      render_scout_view();
      render_rewards_view();
      render_settings_drawer_profile();
      render_admin_view();
      sync_mobile_dock_and_quick_bars();
      render_live_notification_center(true);
      sync_requester_auto_refresh();
    } else {
      has_synced_initial_server_mode = false;
      hide_mode_switch_status_banner();
      render_scout_ready_clip_banner();
      landing_map_controller?.set_mapbox_token(mapbox_token);
      landing_map_controller?.render_guest_live_sightings(application_state.guest_live_sightings);
      render_landing_guest_sightings_banner();
    }
  } catch (error) {
    show_sonner_toast(error instanceof Error ? error.message : 'Unable to refresh data.', true);
  } finally {
    is_refreshing_application_data = false;
  }
}

function request_single_browser_position(
  enable_high_accuracy: boolean,
  timeout_ms: number,
  maximum_age_ms: number
): Promise<GpsCoordinateFix> {
  return new Promise((resolve, reject) => {
    navigator.geolocation.getCurrentPosition(
      (position) => {
        resolve({
          latitude: position.coords.latitude,
          longitude: position.coords.longitude,
          accuracy_meters: Math.round(position.coords.accuracy || 50),
          is_simulated: false,
        });
      },
      (geo_error) => reject(geo_error),
      {
        enableHighAccuracy: enable_high_accuracy,
        timeout: timeout_ms,
        maximumAge: maximum_age_ms,
      }
    );
  });
}

async function get_fresh_gps_fix(force_refresh = false): Promise<GpsCoordinateFix> {
  const simulated_spot_id = Number(get_element<HTMLSelectElement>('localhost_gps_spot_select').value || 0);
  if (IS_LOCAL_DEVELOPMENT_HOST && simulated_spot_id > 0) {
    const matched_spot = application_state.points_of_interest.find(
      (spot) => spot.point_of_interest_id === simulated_spot_id
    );
    if (matched_spot) {
      return {
        latitude: matched_spot.latitude + 0.0001,
        longitude: matched_spot.longitude + 0.0001,
        accuracy_meters: 15,
        is_simulated: true,
      };
    }
  }

  // Reuse recent browser GPS fix (up to 20s old) so Claim, Directions, and Radar feel instant.
  if (!force_refresh && cached_browser_gps_fix && Date.now() - cached_browser_gps_fix.captured_at_ms < 20000) {
    return cached_browser_gps_fix.fix;
  }

  if (!navigator.geolocation) {
    throw new Error('GPS geolocation is not supported on this browser.');
  }

  if (!window.isSecureContext && !IS_LOCAL_DEVELOPMENT_HOST) {
    throw new Error('Browser GPS requires HTTPS on this address.');
  }

  try {
    const high_accuracy_fix = await request_single_browser_position(true, 8000, 30000);
    cached_browser_gps_fix = { fix: high_accuracy_fix, captured_at_ms: Date.now() };
    return high_accuracy_fix;
  } catch (first_error) {
    const error_code =
      first_error && typeof first_error === 'object' && 'code' in first_error
        ? Number((first_error as { code: number }).code)
        : 0;

    if (error_code === 1) {
      throw new Error('Location permission is blocked in your browser.');
    }

    // Retry with coarse network/Wi-Fi location when high-accuracy GPS times out on laptops or indoors.
    try {
      const coarse_network_fix = await request_single_browser_position(false, 6000, 60000);
      cached_browser_gps_fix = { fix: coarse_network_fix, captured_at_ms: Date.now() };
      return coarse_network_fix;
    } catch {
      throw new Error(
        IS_LOCAL_DEVELOPMENT_HOST
          ? 'Could not get browser GPS fix. Allow location or pick a spot under "Simulate GPS on localhost".'
          : 'Could not get a GPS lock right now. Check that device location is turned on.'
      );
    }
  }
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

    let first_new_task_name = '';
    poll_result.nearby_open_requests.forEach((task) => {
      if (!application_state.known_nearby_task_ids.has(task.recon_request_id)) {
        application_state.known_nearby_task_ids.add(task.recon_request_id);
        if (first_new_task_name === '') {
          first_new_task_name = task.location_name;
        }
      }
    });
    if (first_new_task_name !== '') {
      play_gentle_notification_ping(660);
      dispatch_browser_alert_notification(
        'PaCheck PH — New nearby Scout check',
        `Open 3s check near ${first_new_task_name} (+15 Scout Points).`
      );
    }

    render_scout_view();
    sync_mobile_dock_and_quick_bars();
    render_live_notification_center(true);
  } catch (error) {
    application_state.nearby_open_requests = [];
    application_state.own_nearby_request_count = 0;
    update_user_location_on_map(null, false);
    get_element<HTMLParagraphElement>('scout_status_caption').textContent =
      error instanceof Error ? error.message : 'Unable to read GPS.';
    render_scout_view();
    sync_mobile_dock_and_quick_bars();
    render_live_notification_center(false);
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

function start_scout_radar_loop(): void {
  stop_scout_radar();
  scout_radar_timer_id = window.setInterval(() => {
    if (!document.hidden && application_state.authenticated && application_state.is_scout_on_duty) {
      void run_scout_radar_poll();
    }
  }, 8000);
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
  has_synced_initial_server_mode = false;
  dismiss_mode_transition_overlay();
  hide_mode_switch_status_banner();
  render_scout_ready_clip_banner();
  application_state.nearby_open_requests = [];
  application_state.own_nearby_request_count = 0;
  application_state.selected_poi_id = null;
  application_state.selected_district = 'All';
  application_state.search_query = '';
  application_state.known_nearby_task_ids.clear();
  application_state.known_submitted_clip_ids.clear();
  clear_custom_pin_visuals();
  leaflet_map?.closePopup();
  stop_scout_radar();
  clear_scout_route_on_map();
  if (scout_radar_ring && leaflet_map) {
    leaflet_map.removeLayer(scout_radar_ring);
    scout_radar_ring = null;
  }
  save_session_active_hint(false);
  const scout_toggle_btn = get_element<HTMLButtonElement>('toggle_scout_duty_button');
  scout_toggle_btn.classList.remove('is_on_duty');
  scout_toggle_btn.setAttribute('aria-pressed', 'false');
  get_element<HTMLSpanElement>('toggle_scout_duty_label').textContent = get_copy().scout_off_duty;
  get_element<HTMLParagraphElement>('scout_status_caption').textContent =
    'Go on duty near a spot to earn 15 pts per 3s clip.';
  get_element<HTMLInputElement>('reward_mobile_number_input').value = '';
  get_element<HTMLInputElement>('spot_search_input').value = '';
  get_element<HTMLDivElement>('search_results_dropdown').hidden = true;
  stop_automatic_foreground_location_tracking();
  live_user_gps_fix = null;
  has_auto_centered_on_live_gps = false;
  set_notification_center_open(false);
  close_foreground_location_disclosure_modal();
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
get_element<HTMLButtonElement>('landing_open_request_access_button').addEventListener('click', () =>
  open_beta_access_request_modal()
);
get_element<HTMLButtonElement>('landing_open_register_button').addEventListener('click', () =>
  open_auth_modal('register')
);
get_element<HTMLButtonElement>('landing_hero_apk_request_button').addEventListener('click', () =>
  open_beta_access_request_modal()
);
get_element<HTMLButtonElement>('footer_open_login_button').addEventListener('click', () => open_auth_modal('login'));
get_element<HTMLButtonElement>('footer_open_request_access_button').addEventListener('click', () =>
  open_beta_access_request_modal()
);
get_element<HTMLButtonElement>('footer_open_register_button').addEventListener('click', () =>
  open_auth_modal('register')
);
get_element<HTMLButtonElement>('auth_open_request_access_button').addEventListener('click', () =>
  open_beta_access_request_modal()
);
get_element<HTMLButtonElement>('close_beta_request_modal_button').addEventListener(
  'click',
  close_beta_access_request_modal
);
get_element<HTMLButtonElement>('beta_request_go_register_button').addEventListener('click', () => {
  close_beta_access_request_modal();
  open_auth_modal('register');
});

get_element<HTMLInputElement>('beta_request_mobile_input').addEventListener('input', (input_event) => {
  const input_el = input_event.currentTarget as HTMLInputElement;
  input_el.value = input_el.value.replace(/\D+/g, '').slice(0, 11);
});

get_element<HTMLFormElement>('beta_access_request_form').addEventListener('submit', async (submit_event) => {
  submit_event.preventDefault();
  set_beta_request_feedback('');

  const requester_name = get_element<HTMLInputElement>('beta_request_name_input').value.trim();
  const mobile_number = get_element<HTMLInputElement>('beta_request_mobile_input').value.replace(/\D+/g, '');
  const email_address = get_element<HTMLInputElement>('beta_request_email_input').value.trim();
  const request_note = get_element<HTMLInputElement>('beta_request_note_input').value.trim();
  const privacy_consent_accepted = get_element<HTMLInputElement>('beta_request_privacy_checkbox').checked;

  if (!/^09\d{9}$/.test(mobile_number)) {
    set_beta_request_feedback('Enter a valid 11-digit Philippine mobile number starting with 09.');
    return;
  }
  if (!privacy_consent_accepted) {
    set_beta_request_feedback('Please check the RA 10173 privacy consent box before sending your request.');
    return;
  }

  const submit_button = get_element<HTMLButtonElement>('beta_request_submit_button');
  submit_button.disabled = true;
  submit_button.textContent = 'Sending request...';
  try {
    const response = await submit_beta_access_request({
      requester_name,
      mobile_number,
      email_address,
      request_note,
      privacy_consent_accepted,
    });
    set_beta_request_feedback('', response.message);
    show_sonner_toast('Beta access request sent');
    get_element<HTMLFormElement>('beta_access_request_form').reset();
  } catch (error) {
    set_beta_request_feedback(error instanceof Error ? error.message : 'Could not send access request.');
  } finally {
    submit_button.disabled = false;
    submit_button.textContent = 'Send access request';
  }
});

get_element<HTMLButtonElement>('open_admin_dashboard_panel_button').addEventListener('click', async () => {
  if (!admin_dashboard_controller && application_state.user?.is_admin) {
    const controller = await ensure_admin_dashboard_controller_loaded();
    await controller?.open_dashboard('overview');
  }
});

const nav_admin_button_el = document.getElementById('open_admin_dashboard_nav_button') as HTMLButtonElement | null;
nav_admin_button_el?.addEventListener('click', async () => {
  if (!admin_dashboard_controller && application_state.user?.is_admin) {
    const controller = await ensure_admin_dashboard_controller_loaded();
    await controller?.open_dashboard('overview');
  }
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
    const is_reg = application_state.auth_mode === 'register';
    const opt_heat_cb = document.getElementById('register_optional_heat_consent_checkbox') as HTMLInputElement | null;
    await submit_authentication_request({
      action: application_state.auth_mode,
      display_name: get_element<HTMLInputElement>('auth_display_name_input').value.trim(),
      mobile_number: get_element<HTMLInputElement>('auth_mobile_input').value.trim(),
      password: password_value,
      device_fingerprint: get_or_create_browser_fingerprint(),
      ...(is_reg
        ? {
            terms_accepted: get_element<HTMLInputElement>('register_terms_checkbox').checked,
            privacy_acknowledged: get_element<HTMLInputElement>('register_privacy_consent_checkbox').checked,
            terms_version_id: application_state.legal_versions?.terms?.id,
            privacy_version_id: application_state.legal_versions?.privacy?.id,
            optional_consents: { coarse_heat_presence: Boolean(opt_heat_cb?.checked) },
          }
        : {}),
    });
    set_auth_modal_error('');
    save_session_active_hint(true);
    get_element<HTMLInputElement>('auth_password_input').value = '';
    get_element<HTMLInputElement>('auth_confirm_password_input').value = '';
    close_auth_modal();
    show_sonner_toast(application_state.auth_mode === 'register' ? 'Account created' : 'Signed in');
    await refresh_application_data();
    await open_shared_sighting_preview_from_url();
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

get_element<HTMLButtonElement>('account_status_cluster').addEventListener('click', () => {
  switch_active_workspace_tab('rewards');
  const pass_balance = application_state.user?.check_pass_balance ?? 0;
  if (!application_state.is_scout_on_duty && pass_balance <= 0) {
    switch_reward_subtab('topup');
  }
});

document.querySelectorAll<HTMLButtonElement>('[data-mobile-dock-tab]').forEach((dock_tab_button) => {
  dock_tab_button.addEventListener('click', () => {
    const requested_tab = (dock_tab_button.dataset.mobileDockTab as WorkspaceTab) ?? 'requester';
    if (application_state.is_workspace_panel_visible && application_state.active_tab === requested_tab) {
      set_workspace_panel_visibility(false);
      return;
    }
    leaflet_map?.closePopup();
    switch_active_workspace_tab(requested_tab);
    if (window.innerWidth <= 860 && mobile_sheet_controller?.get_snap_state() === 'peek') {
      mobile_sheet_controller.set_snap_state('half');
    }
  });
});

get_element<HTMLButtonElement>('mobile_dock_menu_button').addEventListener('click', () => {
  set_settings_drawer_open(true);
});

get_element<HTMLButtonElement>('mobile_starred_quick_button').addEventListener('click', () => {
  const starred_popover = get_element<HTMLDivElement>('mobile_starred_quick_popover');
  const starred_toggle = get_element<HTMLButtonElement>('mobile_starred_quick_button');
  const should_open = starred_popover.hidden;
  starred_popover.hidden = !should_open;
  starred_toggle.setAttribute('aria-expanded', String(should_open));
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

get_element<HTMLButtonElement>('settings_toggle_notifications_button').addEventListener('click', async () => {
  if (typeof Notification === 'undefined') {
    show_sonner_toast('Browser alerts require a supported browser (on iOS, install to Home Screen first).', true);
    return;
  }
  if (application_state.browser_notifications_enabled && Notification.permission === 'granted') {
    application_state.browser_notifications_enabled = false;
    save_browser_notifications_enabled(false);
    render_settings_drawer_profile();
    show_sonner_toast('Browser alerts paused');
    return;
  }
  const permission_result = await Notification.requestPermission();
  if (permission_result === 'granted') {
    application_state.browser_notifications_enabled = true;
    save_browser_notifications_enabled(true);
    render_settings_drawer_profile();
    show_sonner_toast('Browser & PWA alerts enabled');
    dispatch_browser_alert_notification('PaCheck PH alerts enabled', 'We will notify you when clips arrive or nearby checks open.');
  } else {
    application_state.browser_notifications_enabled = false;
    save_browser_notifications_enabled(false);
    render_settings_drawer_profile();
    show_sonner_toast('Notifications were blocked in browser settings.', true);
  }
});

get_element<HTMLButtonElement>('settings_toggle_heat_presence_button').addEventListener('click', async () => {
  if (!application_state.authenticated || !application_state.user) {
    return;
  }
  const next_enabled = application_state.user.share_coarse_heat_presence === false;
  try {
    const updated = await update_user_profile_or_password({
      action: 'update_heat_presence_preference',
      share_coarse_heat_presence: next_enabled,
    });
    application_state.user.share_coarse_heat_presence = Boolean(updated.share_coarse_heat_presence);
    render_settings_drawer_profile();
    show_sonner_toast(updated.message);
  } catch (error) {
    show_sonner_toast(error instanceof Error ? error.message : 'Could not update heat zone preference.', true);
  }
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
    save_foreground_location_disclosure_accepted(true);
    const gps_fix = await get_fresh_gps_fix(true);
    update_user_location_on_map(gps_fix, true);
    if (navigator.geolocation && (window.isSecureContext || IS_LOCAL_DEVELOPMENT_HOST)) {
      start_foreground_geolocation_watch(false);
    }
    if (is_coordinate_inside_philippines_archipelago(gps_fix.latitude, gps_fix.longitude)) {
      show_sonner_toast(
        gps_fix.is_simulated
          ? `Showing simulated location (±${gps_fix.accuracy_meters}m)`
          : `Live location active (±${gps_fix.accuracy_meters}m)`
      );
    }
  } catch (error) {
    show_sonner_toast(error instanceof Error ? error.message : 'Unable to locate you.', true);
  }
});

get_element<HTMLButtonElement>('open_notifications_button').addEventListener('click', () => {
  const is_currently_open = !get_element<HTMLDivElement>('notification_center_backdrop').hidden;
  set_notification_center_open(!is_currently_open);
});

get_element<HTMLButtonElement>('close_notifications_button').addEventListener('click', () => {
  set_notification_center_open(false);
});

get_element<HTMLDivElement>('notification_center_backdrop').addEventListener('click', (click_event) => {
  if (click_event.target === click_event.currentTarget) {
    set_notification_center_open(false);
  }
});

get_element<HTMLButtonElement>('mark_all_notifications_read_button').addEventListener('click', () => {
  latest_live_notifications.forEach((item) => read_notification_ids.add(item.notification_id));
  save_read_notification_ids(read_notification_ids);
  render_live_notification_center(false);
});

document.querySelectorAll<HTMLButtonElement>('[data-notification-filter]').forEach((filter_button) => {
  filter_button.addEventListener('click', () => {
    active_notification_filter = (filter_button.dataset.notificationFilter as LiveNotificationFilter) ?? 'all';
    document.querySelectorAll<HTMLButtonElement>('[data-notification-filter]').forEach((chip) => {
      const is_active = chip.dataset.notificationFilter === active_notification_filter;
      chip.classList.toggle('is_active', is_active);
      chip.setAttribute('aria-selected', String(is_active));
    });
    render_live_notification_center(false);
  });
});

get_element<HTMLDivElement>('notification_center_list').addEventListener('click', (click_event) => {
  const target_card = (click_event.target as HTMLElement).closest<HTMLButtonElement>('[data-notification-id]');
  if (target_card?.dataset.notificationId) {
    handle_notification_item_action(target_card.dataset.notificationId);
  }
});

get_element<HTMLDivElement>('notification_location_status_row').addEventListener('click', (click_event) => {
  const enable_gps_button = (click_event.target as HTMLElement).closest<HTMLButtonElement>(
    '[data-notification-enable-gps]'
  );
  if (enable_gps_button) {
    set_notification_center_open(false);
    if (load_foreground_location_disclosure_accepted()) {
      void start_automatic_foreground_location_tracking(true);
    } else {
      open_foreground_location_disclosure_modal();
    }
  }
});

get_element<HTMLButtonElement>('accept_location_disclosure_button').addEventListener('click', () => {
  save_foreground_location_disclosure_accepted(true);
  close_foreground_location_disclosure_modal();
  void start_automatic_foreground_location_tracking(true);
});

get_element<HTMLButtonElement>('dismiss_location_disclosure_button').addEventListener('click', () => {
  try {
    window.sessionStorage.setItem('pcph_location_disclosure_dismissed', '1');
  } catch {
    // Ignore storage errors in restricted browsing contexts.
  }
  close_foreground_location_disclosure_modal();
});

get_element<HTMLDivElement>('foreground_location_disclosure_overlay').addEventListener('click', (click_event) => {
  if (click_event.target === click_event.currentTarget) {
    try {
      window.sessionStorage.setItem('pcph_location_disclosure_dismissed', '1');
    } catch {
      // Ignore storage errors in restricted browsing contexts.
    }
    close_foreground_location_disclosure_modal();
  }
});

get_element<HTMLButtonElement>('clear_scout_route_button').addEventListener('click', clear_scout_route_on_map);

get_element<HTMLButtonElement>('pick_route_origin_button').addEventListener('click', () => {
  if (!active_route_context) {
    return;
  }
  set_picking_route_origin_mode(!is_picking_route_origin);
});

get_element<HTMLButtonElement>('retry_route_gps_button').addEventListener('click', () => {
  set_picking_route_origin_mode(false);
  void resolve_gps_and_build_active_route(true);
});

get_element<HTMLInputElement>('route_origin_search_input').addEventListener('input', (input_event) => {
  const value = (input_event.target as HTMLInputElement).value;
  const dropdown = get_element<HTMLDivElement>('route_origin_results_dropdown');
  if (route_origin_search_debounce_id !== null) {
    window.clearTimeout(route_origin_search_debounce_id);
  }
  const current_sequence = ++latest_route_origin_search_sequence;
  if (value.trim().length < 2) {
    dropdown.hidden = true;
    dropdown.innerHTML = '';
    return;
  }
  dropdown.innerHTML = '<div class="search_status_row">Searching PH starting spots...</div>';
  dropdown.hidden = false;
  route_origin_search_debounce_id = window.setTimeout(
    () => void search_route_origin_places(value, current_sequence),
    280
  );
});

document.querySelectorAll<HTMLButtonElement>('[data-route-mode]').forEach((mode_button) => {
  mode_button.addEventListener('click', () => {
    if (!active_route_context) {
      return;
    }
    const raw_mode = mode_button.dataset.routeMode;
    const chosen_mode: DirectionsTravelMode =
      raw_mode === 'driving' ? 'driving' : raw_mode === 'motorcycle' ? 'motorcycle' : 'walking';
    if (active_route_context.travel_mode === chosen_mode && active_route_context.has_user_picked_mode) {
      return;
    }
    active_route_context.travel_mode = chosen_mode;
    active_route_context.has_user_picked_mode = true;
    sync_route_mode_and_external_links();
    if (active_route_context.origin_lat !== null && active_route_context.origin_lng !== null) {
      void calculate_and_render_active_route();
    }
  });
});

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
    set_selected_recon_tag((tag_button.dataset.tag as ReconTag) ?? 'queue_length');
  });
});

async function submit_recon_request_for_selection(
  trigger_button: HTMLButtonElement,
  custom_note_override?: string
): Promise<void> {
  if (trigger_button.disabled) {
    return;
  }
  if (application_state.is_scout_on_duty) {
    const mode_block_message =
      'You are currently in Scout Mode. Switch back to Requester Mode before sending a new street check.';
    show_mode_switch_status_banner(mode_block_message);
    show_sonner_toast(mode_block_message, true);
    return;
  }
  const panel_note_input = get_element<HTMLInputElement>('requester_note_input');
  const requester_note = (custom_note_override ?? panel_note_input.value).trim();
  if (!application_state.custom_pinned_location && !application_state.selected_poi_id) {
    show_sonner_toast('Tap any clear public area on the map first.', true);
    return;
  }

  const original_button_label = trigger_button.textContent ?? get_copy().request_button;
  trigger_button.disabled = true;
  trigger_button.textContent = 'Requesting...';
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

    panel_note_input.value = '';
    leaflet_map?.closePopup();
    show_sonner_toast(`Requested clip at ${created.location_name}`);
    await refresh_application_data();
  } catch (error) {
    const error_message = error instanceof Error ? error.message : 'Request failed.';
    if (error instanceof ApiHttpRequestError && error.status_code === 409) {
      show_mode_switch_status_banner(error_message);
      void refresh_application_data();
    }
    show_sonner_toast(error_message, true);
  } finally {
    trigger_button.textContent = original_button_label;
    trigger_button.disabled = false;
    render_selected_spot_details();
  }
}

get_element<HTMLButtonElement>('create_recon_request_button').addEventListener('click', () => {
  void submit_recon_request_for_selection(get_element<HTMLButtonElement>('create_recon_request_button'));
});

get_element<HTMLButtonElement>('refresh_all_button').addEventListener('click', () => void refresh_application_data());

async function acquire_gps_fix_for_scout_mode_entry(): Promise<GpsCoordinateFix | null> {
  if (application_state.user?.is_admin) {
    return cached_browser_gps_fix?.fix ?? null;
  }

  const simulated_spot_id = Number(get_element<HTMLSelectElement>('localhost_gps_spot_select').value || 0);
  if (IS_LOCAL_DEVELOPMENT_HOST && simulated_spot_id > 0) {
    return get_fresh_gps_fix(false);
  }

  if (navigator.permissions && typeof navigator.permissions.query === 'function') {
    try {
      const geo_permission = await navigator.permissions.query({ name: 'geolocation' });
      if (geo_permission.state === 'denied') {
        throw new Error(
          'Location access is required for Scout Mode so we can match nearby street checks. Enable location in your browser settings and try again.'
        );
      }
    } catch (permission_error) {
      if (permission_error instanceof Error && permission_error.message.includes('Location access is required')) {
        throw permission_error;
      }
    }
  }

  try {
    return await get_fresh_gps_fix(false);
  } catch (gps_error) {
    const gps_error_text = gps_error instanceof Error ? gps_error.message : 'Location access is required for Scout Mode.';
    const is_permission_denied =
      gps_error_text.toLowerCase().includes('permission') || gps_error_text.toLowerCase().includes('blocked');
    if (is_permission_denied) {
      throw new Error(
        'Location access was denied. Staying in Requester Mode — allow browser location to turn Scout Mode On Duty.'
      );
    }
    // Localhost convenience fallback when testing on a laptop without hardware GPS (never bypasses explicit denial).
    if (IS_LOCAL_DEVELOPMENT_HOST && application_state.points_of_interest.length > 0) {
      const fallback_spot = application_state.points_of_interest[0];
      return {
        latitude: fallback_spot.latitude + 0.0001,
        longitude: fallback_spot.longitude + 0.0001,
        accuracy_meters: 15,
        is_simulated: true,
      };
    }
    throw new Error(
      'Could not verify your live location for Scout Mode. Enable device location and try again.'
    );
  }
}

async function switch_workspace_app_mode(
  target_mode: AppWorkspaceMode,
  options?: { auto_watch_clip_id?: number; open_workspace_panel?: boolean }
): Promise<boolean> {
  if (!application_state.authenticated || !application_state.user || is_switching_app_mode) {
    return false;
  }

  if (get_active_app_mode() === target_mode) {
    if (options?.auto_watch_clip_id && target_mode === 'requester') {
      open_requester_clip_review_by_id(options.auto_watch_clip_id);
    }
    return true;
  }

  is_switching_app_mode = true;
  sync_mode_switcher_controls();
  hide_mode_switch_status_banner();

  try {
    if (target_mode === 'scout') {
      const gps_fix = await acquire_gps_fix_for_scout_mode_entry();
      const poll_payload: { is_scout_on_duty: boolean; scout_latitude?: number; scout_longitude?: number } = {
        is_scout_on_duty: true,
      };
      if (gps_fix) {
        poll_payload.scout_latitude = gps_fix.latitude;
        poll_payload.scout_longitude = gps_fix.longitude;
      }

      const poll_result = await poll_nearby_open_recon_requests(poll_payload);
      application_state.is_scout_on_duty = true;
      application_state.user.is_scout_on_duty = true;
      application_state.nearby_open_requests = poll_result.nearby_open_requests;
      application_state.own_nearby_request_count = poll_result.own_nearby_request_count ?? 0;

      clear_custom_pin_visuals();
      leaflet_map?.closePopup();
      set_settings_drawer_open(false);

      if (gps_fix) {
        update_user_location_on_map(gps_fix, false);
        if (!gps_fix.is_simulated && navigator.geolocation && (window.isSecureContext || IS_LOCAL_DEVELOPMENT_HOST)) {
          start_foreground_geolocation_watch(false);
        }
        const fix_label = gps_fix.is_simulated ? 'Simulated GPS' : 'GPS locked';
        get_element<HTMLParagraphElement>('scout_status_caption').textContent =
          `Scanning nearby (${fix_label} ±${gps_fix.accuracy_meters}m)`;
      } else if (application_state.user.is_admin) {
        get_element<HTMLParagraphElement>('scout_status_caption').textContent =
          'National Admin Radar — showing all open Philippine requests';
      }

      start_scout_radar_loop();
      apply_strict_mode_navigation_and_panels('scout');
      render_map_and_spot_dropdown();
      render_scout_view(true);
      set_workspace_panel_visibility(true);
      if (window.innerWidth <= 860 && mobile_sheet_controller?.get_snap_state() === 'peek') {
        mobile_sheet_controller.set_snap_state('half');
      }
      play_mode_transition_overlay('scout');
      return true;
    }

    // Switching Scout -> Requester: block while user holds an active claimed or processing_video assignment.
    const active_claim = find_active_blocking_scout_assignment();
    if (active_claim) {
      const claim_block_message =
        `Finish uploading or use Safe Withdrawal ("Guard blocked") for ${active_claim.location_name} before switching back to Requester Mode.`;
      show_mode_switch_status_banner(claim_block_message);
      show_sonner_toast(claim_block_message, true);
      set_settings_drawer_open(false);
      apply_strict_mode_navigation_and_panels('scout');
      set_workspace_panel_visibility(true);
      return false;
    }

    await poll_nearby_open_recon_requests({ is_scout_on_duty: false });

    application_state.is_scout_on_duty = false;
    application_state.user.is_scout_on_duty = false;
    application_state.nearby_open_requests = [];
    application_state.own_nearby_request_count = 0;
    stop_scout_radar();
    stop_automatic_foreground_location_tracking();
    clear_scout_route_on_map();
    leaflet_map?.closePopup();
    if (scout_radar_ring && leaflet_map) {
      leaflet_map.removeLayer(scout_radar_ring);
      scout_radar_ring = null;
    }
    get_element<HTMLParagraphElement>('scout_status_caption').textContent =
      'Go on duty near a spot to earn 15 pts per 3s clip.';
    set_settings_drawer_open(false);
    apply_strict_mode_navigation_and_panels('requester');
    render_map_and_spot_dropdown();
    render_requester_clips_list(true);
    if (options?.open_workspace_panel) {
      set_workspace_panel_visibility(true);
    }

    const clip_id_to_watch = options?.auto_watch_clip_id;
    play_mode_transition_overlay('requester', () => {
      if (clip_id_to_watch) {
        if (!open_requester_clip_review_by_id(clip_id_to_watch)) {
          set_workspace_panel_visibility(true);
        }
      }
    });
    return true;
  } catch (error) {
    const failure_message =
      error instanceof Error ? error.message : 'Unable to switch mode right now.';
    show_mode_switch_status_banner(failure_message);
    show_sonner_toast(failure_message, true);
    if (error instanceof ApiHttpRequestError && error.status_code === 409) {
      set_settings_drawer_open(false);
      void refresh_application_data();
    }
    return false;
  } finally {
    is_switching_app_mode = false;
    sync_mode_switcher_controls();
  }
}

document.querySelectorAll<HTMLButtonElement>('[data-switch-app-mode]').forEach((mode_button) => {
  mode_button.addEventListener('click', () => {
    const requested_mode: AppWorkspaceMode =
      mode_button.dataset.switchAppMode === 'scout' ? 'scout' : 'requester';
    void switch_workspace_app_mode(requested_mode);
  });
});

get_element<HTMLButtonElement>('toggle_scout_duty_button').addEventListener('click', () => {
  void switch_workspace_app_mode(application_state.is_scout_on_duty ? 'requester' : 'scout');
});

get_element<HTMLButtonElement>('mobile_quick_scout_duty_button').addEventListener('click', () => {
  void switch_workspace_app_mode(application_state.is_scout_on_duty ? 'requester' : 'scout');
});

get_element<HTMLButtonElement>('scout_ready_clip_switch_button').addEventListener('click', () => {
  const ready_clip = find_ready_requester_clip();
  void switch_workspace_app_mode('requester', {
    auto_watch_clip_id: ready_clip?.recon_request_id,
    open_workspace_panel: true,
  });
});

get_element<HTMLButtonElement>('dismiss_mode_switch_banner_button').addEventListener('click', hide_mode_switch_status_banner);
get_element<HTMLDivElement>('mode_transition_overlay').addEventListener('click', dismiss_mode_transition_overlay);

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
    hide_mode_switch_status_banner();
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

function close_shared_sighting_modal(): void {
  const shared_overlay = get_element<HTMLDivElement>('shared_sighting_overlay');
  if (shared_overlay.hidden) {
    return;
  }
  shared_overlay.hidden = true;
  active_shared_sighting_preview = null;
  release_modal_focus_trap();
}

async function share_24h_sighting_link(sighting_id: number, location_name: string): Promise<void> {
  const share_url = `${window.location.origin}/?sighting=${encodeURIComponent(String(sighting_id))}`;
  const share_title = `PaCheck PH — 24h Street Sighting (${location_name})`;
  try {
    if (typeof navigator.share === 'function') {
      await navigator.share({
        title: share_title,
        text: `Recent public street check at ${location_name} (auto-expires after 24h):`,
        url: share_url,
      });
      return;
    }
  } catch {
    // Fall back to clipboard copy if user dismisses native share sheet.
  }
  try {
    await navigator.clipboard?.writeText(share_url);
    show_sonner_toast('Copied clip link — recipients pay 1 Check Pass within 15m to unlock');
  } catch {
    show_sonner_toast(`Share link: ${share_url}`);
  }
}

async function open_shared_sighting_preview_from_url(): Promise<void> {
  const query_params = new URLSearchParams(window.location.search);
  const raw_sighting_id = query_params.get('sighting');
  if (!raw_sighting_id || !/^\d+$/.test(raw_sighting_id)) {
    return;
  }
  const sighting_id = Number(raw_sighting_id);
  try {
    const preview = await fetch_shared_sighting_preview(sighting_id);
    active_shared_sighting_preview = preview;
    get_element<HTMLSpanElement>('shared_sighting_age_badge').textContent =
      preview.minutes_ago < 60
        ? `Checked ${Math.max(1, preview.minutes_ago)}m ago`
        : `Checked ${Math.round(preview.minutes_ago / 60)}h ago`;
    get_element<HTMLHeadingElement>('shared_sighting_heading').textContent = preview.location_name;
    get_element<HTMLParagraphElement>('shared_sighting_district_text').textContent = preview.district_label;
    get_element<HTMLElement>('shared_sighting_tag_value').textContent = get_tag_label(preview.recon_tag);
    get_element<HTMLElement>('shared_sighting_verdict_value').textContent = preview.scout_quick_verdict;
    get_element<HTMLParagraphElement>('shared_sighting_expiry_note').textContent = preview.can_watch_video
      ? `Auto-deletes at ${preview.expires_at} PHT (RA 10173).`
      : preview.can_unlock_for_pass
      ? `Unlock within 15 minutes for 1 Check Pass (Scout earns +15 pts). Auto-deletes at ${preview.expires_at} PHT.`
      : `The 15-minute unlock window for this clip has ended. Request a fresh clip on the map instead.`;

    const primary_cta = get_element<HTMLButtonElement>('shared_sighting_primary_cta');
    primary_cta.textContent = preview.can_watch_video
      ? 'Watch blurred 3s clip'
      : preview.can_unlock_for_pass
      ? application_state.authenticated
        ? `Unlock & Watch · ${preview.unlock_pass_cost ?? 1} pass`
        : `Sign in to unlock · ${preview.unlock_pass_cost ?? 1} pass`
      : application_state.authenticated
      ? 'Open live Philippines map'
      : 'Sign in to request a fresh clip';

    const shared_overlay = get_element<HTMLDivElement>('shared_sighting_overlay');
    shared_overlay.hidden = false;
    activate_modal_focus_trap(shared_overlay, get_element<HTMLButtonElement>('close_shared_sighting_button'));
  } catch (error) {
    show_sonner_toast(
      error instanceof Error ? error.message : 'This 24-hour sighting link has expired.',
      true
    );
  }
}

get_element<HTMLButtonElement>('close_video_review_button').addEventListener('click', close_video_review_modal);
get_element<HTMLButtonElement>('close_shared_sighting_button').addEventListener('click', close_shared_sighting_modal);

get_element<HTMLButtonElement>('share_reviewed_clip_link_button').addEventListener('click', () => {
  if (!application_state.active_review_request_id) {
    return;
  }
  const clip_title = get_element<HTMLHeadingElement>('video_review_heading').textContent ?? 'Public spot';
  void share_24h_sighting_link(application_state.active_review_request_id, clip_title);
});

get_element<HTMLButtonElement>('shared_sighting_primary_cta').addEventListener('click', async () => {
  const preview = active_shared_sighting_preview;
  if (!preview) {
    close_shared_sighting_modal();
    return;
  }
  if (preview.can_watch_video) {
    close_shared_sighting_modal();
    open_unlocked_clip_video_modal({
      recon_request_id: preview.sighting_id,
      location_name: preview.location_name,
      scout_quick_verdict: preview.scout_quick_verdict,
    });
    return;
  }
  if (!application_state.authenticated) {
    close_shared_sighting_modal();
    open_auth_modal('login');
    return;
  }
  if (preview.can_unlock_for_pass) {
    const primary_cta = get_element<HTMLButtonElement>('shared_sighting_primary_cta');
    if (primary_cta.disabled) {
      return;
    }
    primary_cta.disabled = true;
    try {
      const unlocked = await unlock_fresh_recon_clip(preview.sighting_id);
      close_shared_sighting_modal();
      show_sonner_toast(unlocked.message);
      open_unlocked_clip_video_modal({
        recon_request_id: unlocked.recon_request_id,
        location_name: unlocked.location_name,
        scout_quick_verdict: unlocked.scout_quick_verdict,
        ai_match_summary: unlocked.ai_match_summary,
      });
      await refresh_application_data();
    } catch (error) {
      show_sonner_toast(error instanceof Error ? error.message : 'Could not unlock this clip.', true);
    } finally {
      primary_cta.disabled = false;
    }
    return;
  }
  close_shared_sighting_modal();
});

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

// Sync note text typed inside a map popup with the workspace panel note input
document.addEventListener('input', (input_event) => {
  const target = input_event.target as HTMLElement | null;
  if (target instanceof HTMLInputElement && target.dataset.popupNoteInput === 'true') {
    get_element<HTMLInputElement>('requester_note_input').value = target.value;
  }
});

document.addEventListener('keydown', (key_event) => {
  const target = key_event.target as HTMLElement | null;
  if (key_event.key === 'Enter' && target instanceof HTMLInputElement && target.dataset.popupNoteInput === 'true') {
    key_event.preventDefault();
    target.blur();
  }
});

// Delegated Interactions
document.addEventListener('click', async (click_event) => {
  const target = click_event.target as HTMLElement | null;
  if (!target) {
    return;
  }

  const open_auth_button = target.closest<HTMLButtonElement>('[data-open-auth-mode]');
  if (open_auth_button && !application_state.authenticated) {
    if (open_auth_button.dataset.openAuthMode === 'beta_request') {
      open_beta_access_request_modal();
      return;
    }
    const requested_mode = open_auth_button.dataset.openAuthMode === 'login' ? 'login' : 'register';
    open_auth_modal(requested_mode);
    return;
  }

  const convert_passes_button = target.closest<HTMLButtonElement>('[data-convert-points-passes]');
  if (convert_passes_button) {
    if (convert_passes_button.disabled) {
      return;
    }
    const requested_passes = Number(convert_passes_button.dataset.convertPointsPasses ?? 1);
    convert_passes_button.disabled = true;
    try {
      const converted = await convert_scout_points_to_check_passes(requested_passes);
      show_sonner_toast(converted.message);
      await refresh_application_data();
    } catch (error) {
      show_sonner_toast(error instanceof Error ? error.message : 'Point conversion failed.', true);
    } finally {
      convert_passes_button.disabled = false;
    }
    return;
  }

  const unlock_clip_button = target.closest<HTMLButtonElement>('[data-unlock-clip-id]');
  if (unlock_clip_button) {
    if (unlock_clip_button.disabled) {
      return;
    }
    const target_clip_id = Number(unlock_clip_button.dataset.unlockClipId ?? 0);
    if (target_clip_id <= 0) {
      return;
    }
    unlock_clip_button.disabled = true;
    const original_label = unlock_clip_button.textContent ?? 'Unlock & Watch · 1 pass';
    unlock_clip_button.textContent = 'Unlocking...';
    try {
      const unlocked = await unlock_fresh_recon_clip(target_clip_id);
      show_sonner_toast(unlocked.message);
      leaflet_map?.closePopup();
      open_unlocked_clip_video_modal({
        recon_request_id: unlocked.recon_request_id,
        location_name: unlocked.location_name,
        scout_quick_verdict: unlocked.scout_quick_verdict,
        ai_match_summary: unlocked.ai_match_summary,
      });
      if (application_state.custom_pinned_location?.fresh_sighting?.recon_request_id === target_clip_id) {
        application_state.custom_pinned_location.fresh_sighting = {
          ...application_state.custom_pinned_location.fresh_sighting,
          scout_quick_verdict: unlocked.scout_quick_verdict,
          is_verdict_locked: false,
          can_watch_video: true,
          already_unlocked: true,
          can_unlock_for_pass: false,
        };
      }
      await refresh_application_data();
    } catch (error) {
      show_sonner_toast(error instanceof Error ? error.message : 'Could not unlock this clip.', true);
    } finally {
      unlock_clip_button.disabled = false;
      unlock_clip_button.textContent = original_label;
    }
    return;
  }

  const share_sighting_button = target.closest<HTMLButtonElement>('[data-share-sighting-id]');
  if (share_sighting_button) {
    const sighting_id = Number(share_sighting_button.dataset.shareSightingId ?? 0);
    const spot_name = share_sighting_button.dataset.shareSightingName ?? 'Public spot';
    if (sighting_id > 0) {
      await share_24h_sighting_link(sighting_id, spot_name);
    }
    return;
  }

  const popup_tag_button = target.closest<HTMLButtonElement>('[data-popup-tag]');
  if (popup_tag_button) {
    set_selected_recon_tag((popup_tag_button.dataset.popupTag as ReconTag) ?? 'queue_length');
    return;
  }

  const popup_submit_button = target.closest<HTMLButtonElement>('[data-popup-submit-request]');
  if (popup_submit_button) {
    const popup_card = popup_submit_button.closest('.map_popup_card');
    const popup_note_input = popup_card?.querySelector<HTMLInputElement>('[data-popup-note-input]');
    await submit_recon_request_for_selection(popup_submit_button, popup_note_input?.value);
    return;
  }

  const popup_open_panel_button = target.closest<HTMLButtonElement>('[data-popup-open-panel]');
  if (popup_open_panel_button) {
    const requested_tab = (popup_open_panel_button.dataset.popupOpenPanel as WorkspaceTab) ?? 'requester';
    leaflet_map?.closePopup();
    switch_active_workspace_tab(requested_tab);
    return;
  }

  const popup_buy_passes_button = target.closest<HTMLButtonElement>('[data-popup-buy-passes]');
  if (popup_buy_passes_button) {
    leaflet_map?.closePopup();
    switch_active_workspace_tab('rewards');
    switch_reward_subtab('topup');
    return;
  }

  const popup_suggest_button = target.closest<HTMLButtonElement>('[data-popup-suggest-spot]');
  if (popup_suggest_button) {
    leaflet_map?.closePopup();
    switch_settings_section('community');
    set_settings_drawer_open(true);
    return;
  }

  const popup_reveal_request_button = target.closest<HTMLButtonElement>('[data-popup-reveal-request]');
  if (popup_reveal_request_button) {
    if (application_state.is_scout_on_duty) {
      show_sonner_toast('Switch to Requester Mode to send a new street check.', true);
      return;
    }
    const spot_id = Number(popup_reveal_request_button.dataset.popupRevealRequest);
    const matched_spot = application_state.points_of_interest.find((spot) => spot.point_of_interest_id === spot_id);
    if (matched_spot) {
      application_state.selected_poi_id = spot_id;
      switch_active_workspace_tab('requester');
      set_workspace_panel_visibility(true);
      if (window.innerWidth <= 860) {
        mobile_sheet_controller?.set_snap_state('half');
      }
      render_selected_spot_details();
    }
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
    const toggled_spot_id = Number(star_toggle_button.dataset.toggleStarId);
    application_state.starred_spot_ids = toggle_starred_spot_id(toggled_spot_id);
    const is_now_starred = application_state.starred_spot_ids.includes(toggled_spot_id);
    if (star_toggle_button.dataset.popupStarButton === 'true') {
      star_toggle_button.textContent = is_now_starred ? '★ Starred' : '☆ Star';
    }
    render_starred_spots_strip();
    render_selected_spot_details();
    return;
  }

  const starred_select_button = target.closest<HTMLButtonElement>('[data-starred-select-id]');
  if (starred_select_button) {
    const spot_id = Number(starred_select_button.dataset.starredSelectId);
    const matched_spot = application_state.points_of_interest.find((spot) => spot.point_of_interest_id === spot_id);
    if (matched_spot) {
      focus_and_open_spot_on_map(spot_id, matched_spot.latitude, matched_spot.longitude);
    } else {
      select_point_of_interest(spot_id, true);
    }
    return;
  }

  const mobile_starred_row = target.closest<HTMLButtonElement>('[data-mobile-starred-id]');
  if (mobile_starred_row) {
    const spot_id = Number(mobile_starred_row.dataset.mobileStarredId);
    const spot_lat = Number(mobile_starred_row.dataset.mobileStarredLat);
    const spot_lng = Number(mobile_starred_row.dataset.mobileStarredLng);
    get_element<HTMLDivElement>('mobile_starred_quick_popover').hidden = true;
    get_element<HTMLButtonElement>('mobile_starred_quick_button').setAttribute('aria-expanded', 'false');
    if (spot_id > 0 && Number.isFinite(spot_lat) && Number.isFinite(spot_lng)) {
      focus_and_open_spot_on_map(spot_id, spot_lat, spot_lng);
    }
    return;
  }

  const route_origin_row = target.closest<HTMLButtonElement>('[data-route-origin-lat]');
  if (route_origin_row) {
    const origin_lat = Number(route_origin_row.dataset.routeOriginLat);
    const origin_lng = Number(route_origin_row.dataset.routeOriginLng);
    const origin_label = route_origin_row.dataset.routeOriginLabel ?? 'Selected start';
    if (Number.isFinite(origin_lat) && Number.isFinite(origin_lng)) {
      apply_manual_route_origin(origin_lat, origin_lng, origin_label);
    }
    return;
  }

  const route_step_button = target.closest<HTMLButtonElement>('[data-route-step-lat]');
  if (route_step_button) {
    const step_lat = Number(route_step_button.dataset.routeStepLat);
    const step_lng = Number(route_step_button.dataset.routeStepLng);
    if (Number.isFinite(step_lat) && Number.isFinite(step_lng) && leaflet_map) {
      leaflet_map.setView([step_lat, step_lng], Math.max(leaflet_map.getZoom(), 17));
    }
    return;
  }

  if (!target.closest('#route_origin_search_shell')) {
    get_element<HTMLDivElement>('route_origin_results_dropdown').hidden = true;
  }

  const search_result_row = target.closest<HTMLButtonElement>('[data-search-lat]');
  if (search_result_row) {
    const lat = Number(search_result_row.dataset.searchLat);
    const lng = Number(search_result_row.dataset.searchLng);
    get_element<HTMLDivElement>('search_results_dropdown').hidden = true;
    document.body.classList.remove('is_mobile_search_open');
    get_element<HTMLButtonElement>('mobile_search_toggle_button').setAttribute('aria-expanded', 'false');
    if (application_state.is_scout_on_duty && leaflet_map) {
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

  if (!target.closest('#mobile_starred_quick_popover') && !target.closest('#mobile_starred_quick_button')) {
    get_element<HTMLDivElement>('mobile_starred_quick_popover').hidden = true;
    get_element<HTMLButtonElement>('mobile_starred_quick_button').setAttribute('aria-expanded', 'false');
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
    leaflet_map?.closePopup();
    select_point_of_interest(spot_id, false);
    switch_active_workspace_tab('requester');
    return;
  }

  const route_button = target.closest<HTMLButtonElement>('[data-route-lat]');
  if (route_button) {
    leaflet_map?.closePopup();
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
    if (!application_state.is_scout_on_duty && !application_state.user?.is_admin) {
      const off_duty_message = 'Switch to Scout Mode (On Duty) before claiming a street check.';
      show_mode_switch_status_banner(off_duty_message);
      show_sonner_toast(off_duty_message, true);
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
      leaflet_map?.closePopup();
      show_sonner_toast('Check claimed — 5 minutes to record');
      await refresh_application_data();
      await run_scout_radar_poll();
      switch_active_workspace_tab('scout');

      const claimed_assignment = application_state.scout_assignments.find(
        (item) => item.recon_request_id === claimed.recon_request_id
      );
      if (claimed_assignment) {
        if (application_state.user?.is_admin) {
          leaflet_map?.setView([claimed_assignment.latitude, claimed_assignment.longitude], 16);
        } else {
          await show_scout_directions_to_spot(
            claimed_assignment.latitude,
            claimed_assignment.longitude,
            claimed_assignment.location_name
          );
        }
      }
    } catch (error) {
      const claim_error_message = error instanceof Error ? error.message : 'Claim failed.';
      if (error instanceof ApiHttpRequestError && error.status_code === 409) {
        show_mode_switch_status_banner(claim_error_message);
        void refresh_application_data();
      }
      show_sonner_toast(claim_error_message, true);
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
      hide_mode_switch_status_banner();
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
    get_element<HTMLButtonElement>('share_reviewed_clip_link_button').hidden =
      watch_button.dataset.watchClipStatus !== 'approved';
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
      } else if (backdrop.id === 'beta_access_request_overlay') {
        close_beta_access_request_modal();
      } else if (backdrop.id === 'legal_doc_overlay') {
        close_legal_document_modal();
      } else if (backdrop.id === 'video_review_overlay') {
        close_video_review_modal();
      } else if (backdrop.id === 'shared_sighting_overlay') {
        close_shared_sighting_modal();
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
  if (!get_element<HTMLDivElement>('mode_transition_overlay').hidden) {
    dismiss_mode_transition_overlay();
    return;
  }
  if (is_picking_route_origin) {
    set_picking_route_origin_mode(false);
    return;
  }
  close_camera_studio_modal();
  const shared_modal = get_element<HTMLDivElement>('shared_sighting_overlay');
  if (!shared_modal.hidden) {
    close_shared_sighting_modal();
    return;
  }
  const legal_modal = get_element<HTMLDivElement>('legal_doc_overlay');
  if (!legal_modal.hidden) {
    close_legal_document_modal();
    return;
  }
  const notification_backdrop = get_element<HTMLDivElement>('notification_center_backdrop');
  if (!notification_backdrop.hidden) {
    set_notification_center_open(false);
    return;
  }
  const location_disclosure = get_element<HTMLDivElement>('foreground_location_disclosure_overlay');
  if (!location_disclosure.hidden) {
    close_foreground_location_disclosure_modal();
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
  if (!get_element<HTMLDivElement>('beta_access_request_overlay').hidden) {
    close_beta_access_request_modal();
    return;
  }
  close_video_review_modal();
});

// Boot PaCheck PH (PCPH) — lazy map init ensures Landing & Workspace maps never run simultaneously.
if (!document.documentElement.classList.contains('is_restoring_app_session')) {
  ensure_landing_map_initialized();
}
mobile_sheet_controller = initialize_mobile_bottom_sheet_controller(
  get_element<HTMLElement>('right_side_panel'),
  get_element<HTMLButtonElement>('mobile_sheet_snap_button'),
  get_element<HTMLElement>('workspace_sheet_header'),
  () => set_workspace_panel_visibility(false)
);
initialize_mobile_visual_viewport_keyboard_tracker();
apply_visual_theme(application_state.theme_mode);
set_active_map_layer(application_state.map_layer, false);
// Open cleanly map-first on both desktop and mobile; panels slide in when tapping a spot, search, or tab.
set_workspace_panel_visibility(false);

if ('serviceWorker' in navigator) {
  window.addEventListener('load', () => {
    navigator.serviceWorker
      .register('/sw.js')
      .then((registration) => {
        service_worker_registration = registration;
      })
      .catch(() => undefined);
  });
}

void refresh_application_data().then(() => {
  void open_shared_sighting_preview_from_url();
});

// Strictly foreground-only GPS & live bell refresh: pause GPS when backgrounded and immediately sync on return.
document.addEventListener('visibilitychange', () => {
  if (document.hidden) {
    stop_automatic_foreground_location_tracking();
    return;
  }
  if (application_state.authenticated) {
    void refresh_application_data();
    if (application_state.is_scout_on_duty && load_foreground_location_disclosure_accepted()) {
      void start_automatic_foreground_location_tracking(false);
    }
  }
});

window.addEventListener('online', () => {
  if (application_state.authenticated && !document.hidden) {
    void refresh_application_data();
  }
});
