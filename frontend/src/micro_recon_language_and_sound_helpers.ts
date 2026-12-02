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
  tab_earn: string;
  tab_rewards: string;
  tab_account: string;
  tab_admin: string;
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
  tag_labels: Record<ReconTag, string>;
}

export const UI_COPY_BY_LANGUAGE: Record<SupportedLanguage, UiCopyDictionary> = {
  en: {
    tab_check: 'Check',
    tab_earn: 'Earn',
    tab_rewards: 'Rewards',
    tab_account: 'Account',
    tab_admin: 'Admin',
    where_am_i: 'Where am I',
    step_pick_spot: '1. Tap any green available area on the map',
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
    legend_requestable_label: 'Available',
    legend_restricted_label: 'Restricted',
    legend_private_label: 'Private',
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
    tab_earn: 'Kumita',
    tab_rewards: 'Premyo',
    tab_account: 'Account',
    tab_admin: 'Admin',
    where_am_i: 'Nasaan ako',
    step_pick_spot: '1. I-tap ang berdeng kalye o lugar sa mapa',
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
    legend_requestable_label: 'Pwede',
    legend_restricted_label: 'Bawal',
    legend_private_label: 'Pribado',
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
