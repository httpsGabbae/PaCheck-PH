import type { ReconTag } from './micro_recon_api_types.js';

export type SupportedLanguage = 'en' | 'taglish';
export type VisualThemeMode = 'light' | 'dark';
export type PreferredMapLayer = 'street' | 'satellite';

export const SCOUT_QUICK_VERDICT_OPTIONS: Record<ReconTag, string[]> = {
  queue_length: ['Short (<10)', 'Moderate', 'Long (30+)'],
  street_flood_level: ['Dry', 'Gutter deep', 'Knee+ / Flooded'],
  store_open_status: ['Open', 'Closed'],
  crowd_density: ['Light', 'Busy', 'Packed'],
  road_traffic: ['Light traffic', 'Moderate traffic', 'Heavy traffic'],
  weather_power: ['Clear', 'Raining', 'Dark / Outage'],
};

export interface UiCopyDictionary {
  tab_check: string;
  tab_passes: string;
  tab_earn: string;
  tab_rewards: string;
  tab_account: string;
  tab_admin: string;
  tab_menu: string;
  mode_requester: string;
  mode_scout: string;
  where_am_i: string;
  step_pick_spot: string;
  step_what_to_see: string;
  step_note_label: string;
  request_button: string;
  scout_radar_title: string;
  scout_off_duty: string;
  scout_on_duty: string;
  guard_blocked_btn: string;
  sign_in: string;
  sign_out: string;
  search_placeholder: string;
  zones_button_label: string;
  legend_requestable_label: string;
  legend_restricted_label: string;
  legend_private_label: string;
  popup_what_to_see: string;
  popup_note_placeholder: string;
  popup_open_panel: string;
  popup_directions: string;
  popup_suggest_spot: string;
  popup_checking_safety: string;
  popup_pass_disclosure: string;
  notifications_title: string;
  notifications_mark_all_read: string;
  notifications_empty: string;
  tag_labels: Record<ReconTag, string>;
}

export const UI_COPY_BY_LANGUAGE: Record<SupportedLanguage, UiCopyDictionary> = {
  en: {
    tab_check: 'Check',
    tab_passes: 'Passes',
    tab_earn: 'Radar',
    tab_rewards: 'Rewards',
    tab_account: 'Account',
    tab_admin: 'Admin',
    tab_menu: 'Menu',
    mode_requester: 'Requester',
    mode_scout: 'Scout',
    where_am_i: 'Where am I',
    step_pick_spot: '1. Tap any open public road or street on the map',
    step_what_to_see: '2. What do you want to see?',
    step_note_label: '3. Specific part to film (optional, max 120 chars)',
    request_button: 'Request 3s clip · 1 pass',
    scout_radar_title: 'Scout radar',
    scout_off_duty: 'Off duty',
    scout_on_duty: 'On duty',
    guard_blocked_btn: 'Guard asked me to stop (zero penalty)',
    sign_in: 'Sign in',
    sign_out: 'Sign out',
    search_placeholder: 'Search any PH town, barangay, street, or bridge...',
    zones_button_label: 'Zones',
    legend_requestable_label: 'Open public streets',
    legend_restricted_label: 'Restricted · blocked',
    legend_private_label: 'Residential · gated blocked',
    popup_what_to_see: 'What do you want to see?',
    popup_note_placeholder: 'Optional note (e.g. entrance line or flood gutter)',
    popup_open_panel: 'Panel',
    popup_directions: 'Directions',
    popup_suggest_spot: 'Suggest spot',
    popup_checking_safety: 'Checking public street safety...',
    popup_pass_disclosure: '1 pass · auto-refunds in 15m if unclaimed · Muted, faces blurred, outdoor-only, 24h delete',
    notifications_title: 'Notifications',
    notifications_mark_all_read: 'Mark all read',
    notifications_empty: 'No live updates yet. Nearby open pins, ready clips, and reward updates appear here automatically.',
    tag_labels: {
      queue_length: 'Queue',
      street_flood_level: 'Flood',
      store_open_status: 'Open?',
      crowd_density: 'Crowd',
      road_traffic: 'Traffic',
      weather_power: 'Weather',
    },
  },
  taglish: {
    tab_check: 'PaCheck',
    tab_passes: 'Passes',
    tab_earn: 'Radar',
    tab_rewards: 'Premyo',
    tab_account: 'Account',
    tab_admin: 'Admin',
    tab_menu: 'Menu',
    mode_requester: 'Requester',
    mode_scout: 'Scout',
    where_am_i: 'Nasaan ako',
    step_pick_spot: '1. I-tap ang malinaw na pampublikong kalye sa mapa',
    step_what_to_see: '2. Ano ang gusto mong ipa-check?',
    step_note_label: '3. Specific na parte (optional, max 120 chars)',
    request_button: 'Humiling ng 3s clip · 1 pass',
    scout_radar_title: 'Scout radar',
    scout_off_duty: 'Off duty',
    scout_on_duty: 'On duty',
    guard_blocked_btn: 'Pinigilan ng guard (walang bawas)',
    sign_in: 'Mag-sign in',
    sign_out: 'Mag-logout',
    search_placeholder: 'Maghanap ng bayan, barangay, kalye, o tulay sa PH...',
    zones_button_label: 'Mga sona',
    legend_requestable_label: 'Bukas na pampublikong kalye',
    legend_restricted_label: 'Bawal · restricted',
    legend_private_label: 'Residential · gated bawal',
    popup_what_to_see: 'Ano ang gusto mong ipa-check?',
    popup_note_placeholder: 'Optional na note (hal. pila sa entrance o baha)',
    popup_open_panel: 'Panel',
    popup_directions: 'Direksyon',
    popup_suggest_spot: 'I-suggest',
    popup_checking_safety: 'Sinusuri ang kaligtasan ng kalye...',
    popup_pass_disclosure: '1 pass · balik-pass sa 15m kung walang kumuha · Walang tunog, blurred mukha, outdoor lang, 24h delete',
    notifications_title: 'Mga abiso',
    notifications_mark_all_read: 'Markahang nabasa',
    notifications_empty: 'Wala pang bagong update. Kusang lalabas dito ang malapit na open pins, handang clips, at mga premyo.',
    tag_labels: {
      queue_length: 'Pila',
      street_flood_level: 'Baha',
      store_open_status: 'Bukas?',
      crowd_density: 'Tao',
      road_traffic: 'Trapik',
      weather_power: 'Panahon',
    },
  },
};

export function load_saved_language(): SupportedLanguage {
  const stored = window.localStorage.getItem('pcph_ui_language');
  return stored === 'taglish' ? 'taglish' : 'en';
}

export function save_ui_language(language: SupportedLanguage): void {
  window.localStorage.setItem('pcph_ui_language', language);
}

export function load_sound_alerts_enabled(): boolean {
  return window.localStorage.getItem('pcph_sound_alerts_muted') !== '1';
}

export function save_sound_alerts_enabled(is_enabled: boolean): void {
  window.localStorage.setItem('pcph_sound_alerts_muted', is_enabled ? '0' : '1');
}

export function load_browser_notifications_enabled(): boolean {
  return window.localStorage.getItem('pcph_browser_notifications_enabled') === '1';
}

export function save_browser_notifications_enabled(is_enabled: boolean): void {
  window.localStorage.setItem('pcph_browser_notifications_enabled', is_enabled ? '1' : '0');
}

export function save_session_active_hint(is_authenticated: boolean): void {
  try {
    if (is_authenticated) {
      window.localStorage.setItem('pcph_session_active_hint', '1');
    } else {
      window.localStorage.removeItem('pcph_session_active_hint');
    }
  } catch {
    // Ignore storage write errors in restricted browsing contexts.
  }
}

export function load_saved_theme_mode(): VisualThemeMode {
  const stored_theme = window.localStorage.getItem('pcph_visual_theme_mode');
  return stored_theme === 'dark' ? 'dark' : 'light';
}

export function save_theme_mode(theme_mode: VisualThemeMode): void {
  window.localStorage.setItem('pcph_visual_theme_mode', theme_mode);
}

export function load_saved_map_layer(): PreferredMapLayer {
  const stored_layer = window.localStorage.getItem('pcph_preferred_map_layer');
  return stored_layer === 'satellite' ? 'satellite' : 'street';
}

export function save_map_layer(map_layer: PreferredMapLayer): void {
  window.localStorage.setItem('pcph_preferred_map_layer', map_layer);
}

// Gentle Web Audio chime + mobile vibration for new scout tasks or arrived requester clips.
export function play_gentle_notification_ping(pitch_hz = 740): void {
  if (!load_sound_alerts_enabled()) {
    return;
  }

  try {
    if (typeof navigator.vibrate === 'function') {
      navigator.vibrate([100, 50, 100]);
    }
    const AudioCtx = window.AudioContext || (window as unknown as { webkitAudioContext?: typeof AudioContext }).webkitAudioContext;
    if (!AudioCtx) {
      return;
    }
    const audio_context = new AudioCtx();
    const oscillator = audio_context.createOscillator();
    const gain_node = audio_context.createGain();
    oscillator.type = 'sine';
    oscillator.frequency.setValueAtTime(pitch_hz, audio_context.currentTime);
    oscillator.frequency.exponentialRampToValueAtTime(pitch_hz * 1.25, audio_context.currentTime + 0.14);

    gain_node.gain.setValueAtTime(0.001, audio_context.currentTime);
    gain_node.gain.exponentialRampToValueAtTime(0.11, audio_context.currentTime + 0.02);
    gain_node.gain.exponentialRampToValueAtTime(0.0001, audio_context.currentTime + 0.24);

    oscillator.connect(gain_node);
    gain_node.connect(audio_context.destination);
    oscillator.onended = () => {
      void audio_context.close().catch(() => undefined);
    };
    oscillator.start();
    oscillator.stop(audio_context.currentTime + 0.25);
  } catch {
    // Ignore autoplay blocks prior to first user gesture.
  }
}

export function load_starred_spot_ids(): number[] {
  try {
    const raw = window.localStorage.getItem('pcph_starred_spot_ids');
    const parsed = raw ? (JSON.parse(raw) as unknown) : [];
    return Array.isArray(parsed) ? parsed.filter((id): id is number => typeof id === 'number') : [];
  } catch {
    return [];
  }
}

export function toggle_starred_spot_id(point_of_interest_id: number): number[] {
  const existing = load_starred_spot_ids();
  const next_list = existing.includes(point_of_interest_id)
    ? existing.filter((id) => id !== point_of_interest_id)
    : [point_of_interest_id, ...existing].slice(0, 5);
  window.localStorage.setItem('pcph_starred_spot_ids', JSON.stringify(next_list));
  return next_list;
}

export function load_foreground_location_disclosure_accepted(): boolean {
  try {
    return window.localStorage.getItem('pcph_foreground_location_disclosure_accepted') === '1';
  } catch {
    return false;
  }
}

export function save_foreground_location_disclosure_accepted(is_accepted: boolean): void {
  try {
    if (is_accepted) {
      window.localStorage.setItem('pcph_foreground_location_disclosure_accepted', '1');
    } else {
      window.localStorage.removeItem('pcph_foreground_location_disclosure_accepted');
    }
  } catch {
    // Ignore storage write errors in restricted browsing contexts.
  }
}

export function load_read_notification_ids(): string[] {
  try {
    const raw_ids = window.localStorage.getItem('pcph_read_notification_ids');
    const parsed_ids = raw_ids ? (JSON.parse(raw_ids) as unknown) : [];
    return Array.isArray(parsed_ids)
      ? parsed_ids.filter((item): item is string => typeof item === 'string').slice(-200)
      : [];
  } catch {
    return [];
  }
}

export function save_read_notification_ids(read_ids: Iterable<string>): void {
  try {
    const capped_ids = Array.from(read_ids).slice(-200);
    window.localStorage.setItem('pcph_read_notification_ids', JSON.stringify(capped_ids));
  } catch {
    // Ignore storage write errors in restricted browsing contexts.
  }
}
