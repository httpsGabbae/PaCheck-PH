import type * as LeafletNamespace from 'leaflet';
import type { GuestLiveSightingPreview } from './micro_recon_api_types.js';

declare const L: typeof LeafletNamespace;

export interface PhilippineCityPin {
  city_label: string;
  latitude: number;
  longitude: number;
}

const PHILIPPINE_HERO_CITIES: PhilippineCityPin[] = [
  { city_label: 'Baguio', latitude: 16.4023, longitude: 120.596 },
  { city_label: 'Metro Manila', latitude: 14.5875, longitude: 121.0567 },
  { city_label: 'Iloilo', latitude: 10.7202, longitude: 122.5621 },
  { city_label: 'Cebu', latitude: 10.3304, longitude: 123.9064 },
  { city_label: 'Davao', latitude: 7.0731, longitude: 125.6128 },
];

// Ocean mask colors matching Mapbox and free OpenStreetMap street tiles in Light/Dark modes
const LIGHT_OCEAN_MASK_HEX = '#dbdbdc';
const DARK_OCEAN_MASK_HEX = '#1f1f1f';
const OSM_LIGHT_OCEAN_MASK_HEX = '#b7d4df';
const OSM_DARK_OCEAN_MASK_HEX = '#1e2429';

// Inverse polygon mask: covers the entire world except the Philippine archipelago maritime window,
// cleanly hiding China/Hainan, Vietnam, Taiwan, Malaysia/Borneo, Indonesia, and distant sea labels.
export const WORLD_OUTER_RING: [number, number][] = [
  [85, -180],
  [85, 180],
  [-85, 180],
  [-85, -180],
];

export const PHILIPPINES_ARCHIPELAGO_WINDOW_RING: [number, number][] = [
  [21.25, 119.65],
  [21.25, 122.85],
  [19.2, 123.8],
  [15.8, 124.6],
  [12.7, 126.1],
  [9.2, 127.0],
  [6.6, 126.9],
  [5.75, 126.3],
  [5.05, 125.1],
  [4.5, 120.4],
  [4.52, 119.0],
  [6.05, 118.55],
  [7.32, 117.55],
  [7.52, 116.72],
  [8.45, 116.82],
  [10.45, 118.15],
  [12.35, 119.35],
  [14.25, 119.5],
  [16.55, 119.45],
  [18.8, 119.7],
];

export const PHILIPPINES_VIEWPORT_BOUNDS_PAIR: [[number, number], [number, number]] = [
  [4.45, 116.2],
  [21.35, 127.4],
];

export function is_coordinate_inside_philippines_archipelago(latitude: number, longitude: number): boolean {
  let is_inside = false;
  const vertex_count = PHILIPPINES_ARCHIPELAGO_WINDOW_RING.length;
  for (let current_index = 0, previous_index = vertex_count - 1; current_index < vertex_count; previous_index = current_index++) {
    const [current_lat, current_lng] = PHILIPPINES_ARCHIPELAGO_WINDOW_RING[current_index];
    const [previous_lat, previous_lng] = PHILIPPINES_ARCHIPELAGO_WINDOW_RING[previous_index];

    const crosses_latitude = (current_lat > latitude) !== (previous_lat > latitude);
    if (crosses_latitude) {
      const intersect_longitude =
        ((previous_lng - current_lng) * (latitude - current_lat)) / (previous_lat - current_lat) + current_lng;
      if (longitude < intersect_longitude) {
        is_inside = !is_inside;
      }
    }
  }
  return is_inside;
}

export interface LandingMapController {
  set_mapbox_token: (mapbox_access_token: string) => void;
  refresh_theme_colors: () => void;
  invalidate_layout: () => void;
  render_guest_live_sightings: (sightings: GuestLiveSightingPreview[]) => void;
}

function escape_landing_html(raw_text: string): string {
  return raw_text
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

export function initialize_interactive_philippines_landing_map(
  on_request_login_click: () => void
): LandingMapController {
  const map_container = document.getElementById('landing_ph_real_map') as HTMLDivElement | null;
  if (!map_container) {
    return {
      set_mapbox_token: () => undefined,
      refresh_theme_colors: () => undefined,
      invalidate_layout: () => undefined,
      render_guest_live_sightings: () => undefined,
    };
  }

  const prefers_reduced_motion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const is_touch_coarse_pointer = window.matchMedia('(pointer: coarse)').matches;
  const is_mobile_viewport = window.innerWidth <= 860;
  const base_center_lat = 12.45;
  const base_center_lng = 122.1;
  const initial_zoom = is_mobile_viewport ? 5.85 : 6.45;

  const philippines_bounds = L.latLngBounds([4.5, 115.8], [21.3, 127.8]);

  const landing_map = L.map(map_container, {
    preferCanvas: true,
    center: [base_center_lat, base_center_lng],
    zoom: initial_zoom,
    minZoom: 5.5,
    maxZoom: 14,
    zoomSnap: 0.25,
    zoomControl: false,
    scrollWheelZoom: false,
    doubleClickZoom: true,
    attributionControl: true,
    maxBounds: philippines_bounds,
    maxBoundsViscosity: 0.9,
  });

  // Dedicated mask pane sits above base map tiles (z=200) and below markers/tooltips (z=600)
  const foreign_country_mask_pane = landing_map.createPane('philippines_only_mask_pane');
  foreign_country_mask_pane.style.zIndex = '350';
  foreign_country_mask_pane.style.pointerEvents = 'none';

  const foreign_country_mask_polygon = L.polygon(
    [WORLD_OUTER_RING, PHILIPPINES_ARCHIPELAGO_WINDOW_RING],
    {
      pane: 'philippines_only_mask_pane',
      stroke: false,
      fillColor: LIGHT_OCEAN_MASK_HEX,
      fillOpacity: 1,
      interactive: false,
    }
  ).addTo(landing_map);

  const guest_sightings_layer_group = L.layerGroup().addTo(landing_map);
  let last_guest_sightings_signature = '';

  let current_mapbox_token = '';
  let active_tile_layer: LeafletNamespace.TileLayer | null = null;

  function apply_real_map_tile_layer(): void {
    const is_dark_theme = document.documentElement.dataset.theme === 'dark';
    const is_using_osm_tiles = current_mapbox_token === '';

    map_container?.classList.toggle('is_osm_fallback', is_using_osm_tiles);

    foreign_country_mask_polygon.setStyle({
      fillColor: is_using_osm_tiles
        ? is_dark_theme
          ? OSM_DARK_OCEAN_MASK_HEX
          : OSM_LIGHT_OCEAN_MASK_HEX
        : is_dark_theme
        ? DARK_OCEAN_MASK_HEX
        : LIGHT_OCEAN_MASK_HEX,
    });

    if (active_tile_layer) {
      landing_map.removeLayer(active_tile_layer);
      active_tile_layer = null;
    }

    if (!is_using_osm_tiles) {
      const style_id = is_dark_theme ? 'mapbox/dark-v11' : 'mapbox/light-v11';
      active_tile_layer = L.tileLayer(
        `https://api.mapbox.com/styles/v1/${style_id}/tiles/512/{z}/{x}/{y}@2x?access_token=${encodeURIComponent(current_mapbox_token)}`,
        {
          maxZoom: 18,
          tileSize: 512,
          zoomOffset: -1,
          updateWhenIdle: true,
          updateWhenZooming: false,
          keepBuffer: 1,
          attribution:
            '&copy; <a href="https://www.mapbox.com/about/maps/" target="_blank" rel="noopener noreferrer">Mapbox</a> &copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">OpenStreetMap</a> · <a href="https://www.mapbox.com/map-feedback/" target="_blank" rel="noopener noreferrer">Improve this map</a>',
        }
      ).addTo(landing_map);
    } else {
      active_tile_layer = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 18,
        updateWhenIdle: true,
        updateWhenZooming: false,
        keepBuffer: 1,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">OpenStreetMap</a> contributors',
      }).addTo(landing_map);
    }
  }

  // Clickable city markers across the Philippines (no fake status labels)
  PHILIPPINE_HERO_CITIES.forEach((city_pin) => {
    const pulse_icon = L.divIcon({
      className: 'hero_real_map_pin_wrapper',
      html: '<span class="hero_real_pin_ripple"></span><span class="hero_real_pin_core"></span>',
      iconSize: [20, 20],
      iconAnchor: [10, 10],
    });

    const marker = L.marker([city_pin.latitude, city_pin.longitude], { icon: pulse_icon }).addTo(landing_map);
    if (!is_touch_coarse_pointer) {
      marker.bindTooltip(
        `<strong>${city_pin.city_label}</strong><br><span style="opacity:0.78">Sign in to check</span>`,
        {
          direction: 'top',
          offset: [0, -10],
          className: 'hero_real_map_tooltip',
        }
      );
    }
    marker.on('click', () => on_request_login_click());
  });

  function render_guest_live_sightings(sightings: GuestLiveSightingPreview[]): void {
    const signature = sightings
      .map((item) => `${item.sighting_id}:${item.minutes_ago}:${item.scout_quick_verdict}`)
      .join('|');
    if (signature === last_guest_sightings_signature) {
      return;
    }
    last_guest_sightings_signature = signature;
    guest_sightings_layer_group.clearLayers();

    sightings.forEach((sighting) => {
      const marker = L.circleMarker([sighting.approx_latitude, sighting.approx_longitude], {
        radius: 8,
        color: '#FFFFFF',
        weight: 2,
        fillColor: '#068457',
        fillOpacity: 0.96,
      });

      const age_label = sighting.minutes_ago < 60
        ? `Checked ${Math.max(1, sighting.minutes_ago)}m ago`
        : `Checked ${Math.round(sighting.minutes_ago / 60)}h ago`;

      marker.bindPopup(
        `<div class="map_popup_card">
          <div class="map_popup_header_block">
            <span class="status_badge is_live">${escape_landing_html(age_label)}</span>
            <h3 class="map_popup_title" style="margin-top:4px;">${escape_landing_html(sighting.location_name)}</h3>
            <p class="map_popup_subtitle">${escape_landing_html(sighting.district_label)} · ${escape_landing_html(sighting.scout_quick_verdict)}</p>
          </div>
          <p class="whisper_note">Anonymized public sighting preview (RA 10173). Sign in to request live checks or earn as a Scout.</p>
          <button type="button" class="primary_accent_button full_button map_popup_submit_btn" data-open-auth-mode="login">
            Sign in to check or earn
          </button>
        </div>`,
        { maxWidth: 280, minWidth: 220, closeButton: true }
      );
      marker.addTo(guest_sightings_layer_group);
    });
  }

  // Gentle continuous flat drift strictly on desktop when hero is visible in viewport (never on mobile <= 860px)
  let user_is_interacting = false;
  let is_hero_in_viewport = true;
  let resume_drift_timeout_id: number | null = null;
  let drift_phase_radians = 0;
  let last_frame_timestamp = 0;

  function is_drift_allowed_now(): boolean {
    if (prefers_reduced_motion || window.innerWidth <= 860 || !is_hero_in_viewport) {
      return false;
    }
    const landing_shell = document.getElementById('landing_page_shell');
    return !(landing_shell && landing_shell.hidden);
  }

  function pause_ambient_drift(): void {
    user_is_interacting = true;
    if (resume_drift_timeout_id !== null) {
      window.clearTimeout(resume_drift_timeout_id);
      resume_drift_timeout_id = null;
    }
  }

  function schedule_resume_drift(): void {
    if (resume_drift_timeout_id !== null) {
      window.clearTimeout(resume_drift_timeout_id);
    }
    resume_drift_timeout_id = window.setTimeout(() => {
      user_is_interacting = false;
    }, 5500);
  }

  landing_map.on('dragstart zoomstart', pause_ambient_drift);
  landing_map.on('dragend zoomend', schedule_resume_drift);

  let ambient_drift_frame_id: number | null = null;

  function stop_ambient_drift(): void {
    if (ambient_drift_frame_id !== null) {
      window.cancelAnimationFrame(ambient_drift_frame_id);
      ambient_drift_frame_id = null;
    }
    last_frame_timestamp = 0;
  }

  function start_ambient_drift_if_visible(): void {
    if (!is_drift_allowed_now() || ambient_drift_frame_id !== null) {
      return;
    }
    last_frame_timestamp = 0;
    ambient_drift_frame_id = window.requestAnimationFrame(animate_gentle_flat_map_drift);
  }

  function animate_gentle_flat_map_drift(timestamp_ms: number): void {
    ambient_drift_frame_id = null;
    if (!is_drift_allowed_now()) {
      last_frame_timestamp = 0;
      return;
    }

    if (last_frame_timestamp > 0 && !user_is_interacting) {
      const delta_seconds = Math.min(0.05, (timestamp_ms - last_frame_timestamp) / 1000);
      drift_phase_radians += delta_seconds * 0.22;

      const drift_lng_step = Math.cos(drift_phase_radians) * 0.22;
      const drift_lat_step = Math.sin(drift_phase_radians * 0.7) * 0.12;
      landing_map.panBy([drift_lng_step, drift_lat_step], { animate: false, noMoveStart: true });
    }

    last_frame_timestamp = timestamp_ms;
    ambient_drift_frame_id = window.requestAnimationFrame(animate_gentle_flat_map_drift);
  }

  const landing_hero_section = document.getElementById('landing_hero_section');
  if (landing_hero_section && typeof IntersectionObserver !== 'undefined') {
    const hero_visibility_observer = new IntersectionObserver(
      (entries) => {
        is_hero_in_viewport = entries.some((entry) => entry.isIntersecting);
        if (is_hero_in_viewport) {
          start_ambient_drift_if_visible();
        } else {
          stop_ambient_drift();
        }
      },
      { threshold: 0.05 }
    );
    hero_visibility_observer.observe(landing_hero_section);
  }

  window.addEventListener('resize', () => {
    if (window.innerWidth <= 860) {
      stop_ambient_drift();
    } else {
      start_ambient_drift_if_visible();
    }
  });

  apply_real_map_tile_layer();
  start_ambient_drift_if_visible();

  return {
    set_mapbox_token: (mapbox_access_token: string) => {
      const clean_token = mapbox_access_token.trim();
      if (clean_token === '' || clean_token === current_mapbox_token) {
        return;
      }
      current_mapbox_token = clean_token;
      apply_real_map_tile_layer();
    },
    refresh_theme_colors: () => {
      apply_real_map_tile_layer();
    },
    invalidate_layout: () => {
      window.requestAnimationFrame(() => {
        landing_map.invalidateSize({ animate: false });
        start_ambient_drift_if_visible();
      });
    },
    render_guest_live_sightings,
  };
}
