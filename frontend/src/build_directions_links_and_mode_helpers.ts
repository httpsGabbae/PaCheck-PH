import type { DirectionsTravelMode } from './micro_recon_api_types.js';

export interface RouteCoordinatePoint {
  latitude: number;
  longitude: number;
}

export interface ExternalNavigationLinks {
  google_maps_url: string;
  google_transit_url: string;
  waze_url: string;
}

const WALKING_DISTANCE_CUTOFF_METERS = 1500;

export function choose_default_travel_mode(straight_distance_meters: number): DirectionsTravelMode {
  if (!Number.isFinite(straight_distance_meters) || straight_distance_meters <= WALKING_DISTANCE_CUTOFF_METERS) {
    return 'walking';
  }
  return 'driving';
}

export function build_external_navigation_urls(
  destination: RouteCoordinatePoint,
  travel_mode: DirectionsTravelMode,
  origin?: RouteCoordinatePoint | null
): ExternalNavigationLinks {
  const destination_pair = `${destination.latitude.toFixed(6)},${destination.longitude.toFixed(6)}`;
  const origin_query_segment =
    origin && Number.isFinite(origin.latitude) && Number.isFinite(origin.longitude)
      ? `&origin=${origin.latitude.toFixed(6)},${origin.longitude.toFixed(6)}`
      : '';
  const google_travel_mode = travel_mode === 'walking' ? 'walking' : 'driving';

  const google_maps_url =
    `https://www.google.com/maps/dir/?api=1${origin_query_segment}` +
    `&destination=${destination_pair}&travelmode=${google_travel_mode}`;

  const google_transit_url =
    `https://www.google.com/maps/dir/?api=1${origin_query_segment}` +
    `&destination=${destination_pair}&travelmode=transit`;

  const waze_url = `https://waze.com/ul?ll=${encodeURIComponent(destination_pair)}&navigate=yes`;

  return {
    google_maps_url,
    google_transit_url,
    waze_url,
  };
}

export function format_short_distance_meters(distance_meters: number): string {
  const safe_meters = Math.max(0, Math.round(distance_meters));
  if (safe_meters >= 1000) {
    return `${(safe_meters / 1000).toFixed(1)} km`;
  }
  return `${safe_meters}m`;
}

export function format_route_distance_and_duration(
  distance_meters: number,
  duration_seconds: number,
  travel_mode: DirectionsTravelMode,
  is_straight_line_estimate = false
): string {
  const safe_minutes = Math.max(1, Math.round(duration_seconds / 60));
  const distance_label = format_short_distance_meters(Math.max(1, distance_meters));
  const mode_word = travel_mode === 'driving' ? 'drive' : travel_mode === 'motorcycle' ? 'ride' : 'walk';
  const duration_label =
    safe_minutes >= 60
      ? `${Math.floor(safe_minutes / 60)}h ${safe_minutes % 60}m ${mode_word}`
      : `${safe_minutes} min ${mode_word}`;

  if (is_straight_line_estimate) {
    return `${distance_label} straight line · ~${duration_label}`;
  }
  return `${duration_label} · ${distance_label}`;
}
