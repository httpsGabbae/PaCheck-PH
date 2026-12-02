const PHILIPPINE_HERO_SPOTS = [
    { city_label: 'Baguio', sample_verdict: 'Session Rd · Clear', latitude: 16.4023, longitude: 120.596 },
    { city_label: 'Metro Manila', sample_verdict: 'EDSA Ortigas · Short queue', latitude: 14.5875, longitude: 121.0567 },
    { city_label: 'Iloilo', sample_verdict: 'Diversion Rd · Dry', latitude: 10.7202, longitude: 122.5621 },
    { city_label: 'Cebu', sample_verdict: 'IT Park · Moderate line', latitude: 10.3304, longitude: 123.9064 },
    { city_label: 'Davao', sample_verdict: 'Roxas Ave · Light traffic', latitude: 7.0731, longitude: 125.6128 },
];
// Ocean mask colors matching Mapbox and free OpenStreetMap street tiles in Light/Dark modes
const LIGHT_OCEAN_MASK_HEX = '#dbdbdc';
const DARK_OCEAN_MASK_HEX = '#1f1f1f';
const OSM_LIGHT_OCEAN_MASK_HEX = '#b7d4df';
const OSM_DARK_OCEAN_MASK_HEX = '#1e2429';
// Inverse polygon mask: covers the entire world except the Philippine archipelago maritime window,
// cleanly hiding China/Hainan, Vietnam, Taiwan, Malaysia/Borneo, Indonesia, and distant sea labels.
export const WORLD_OUTER_RING = [
    [85, -180],
    [85, 180],
    [-85, 180],
    [-85, -180],
];
export const PHILIPPINES_ARCHIPELAGO_WINDOW_RING = [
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
export const PHILIPPINES_VIEWPORT_BOUNDS_PAIR = [
    [4.45, 116.2],
    [21.35, 127.4],
];
export function is_coordinate_inside_philippines_archipelago(latitude, longitude) {
    let is_inside = false;
    const vertex_count = PHILIPPINES_ARCHIPELAGO_WINDOW_RING.length;
    for (let current_index = 0, previous_index = vertex_count - 1; current_index < vertex_count; previous_index = current_index++) {
        const [current_lat, current_lng] = PHILIPPINES_ARCHIPELAGO_WINDOW_RING[current_index];
        const [previous_lat, previous_lng] = PHILIPPINES_ARCHIPELAGO_WINDOW_RING[previous_index];
        const crosses_latitude = (current_lat > latitude) !== (previous_lat > latitude);
        if (crosses_latitude) {
            const intersect_longitude = ((previous_lng - current_lng) * (latitude - current_lat)) / (previous_lat - current_lat) + current_lng;
            if (longitude < intersect_longitude) {
                is_inside = !is_inside;
            }
        }
    }
    return is_inside;
}
export function initialize_interactive_philippines_landing_map(on_request_login_click) {
    const map_container = document.getElementById('landing_ph_real_map');
    if (!map_container) {
        return {
            set_mapbox_token: () => undefined,
            refresh_theme_colors: () => undefined,
            invalidate_layout: () => undefined,
        };
    }
    const prefers_reduced_motion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const is_mobile_viewport = window.innerWidth <= 760;
    const base_center_lat = 12.45;
    const base_center_lng = 122.1;
    const initial_zoom = is_mobile_viewport ? 5.85 : 6.45;
    const philippines_bounds = L.latLngBounds([4.5, 115.8], [21.3, 127.8]);
    const landing_map = L.map(map_container, {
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
    const foreign_country_mask_polygon = L.polygon([WORLD_OUTER_RING, PHILIPPINES_ARCHIPELAGO_WINDOW_RING], {
        pane: 'philippines_only_mask_pane',
        stroke: false,
        fillColor: LIGHT_OCEAN_MASK_HEX,
        fillOpacity: 1,
        interactive: false,
    }).addTo(landing_map);
    let current_mapbox_token = '';
    let active_tile_layer = null;
    function apply_real_map_tile_layer() {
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
            active_tile_layer = L.tileLayer(`https://api.mapbox.com/styles/v1/${style_id}/tiles/512/{z}/{x}/{y}@2x?access_token=${encodeURIComponent(current_mapbox_token)}`, {
                maxZoom: 18,
                tileSize: 512,
                zoomOffset: -1,
                attribution: '&copy; <a href="https://www.mapbox.com/about/maps/" target="_blank" rel="noopener noreferrer">Mapbox</a> &copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">OpenStreetMap</a> · <a href="https://www.mapbox.com/map-feedback/" target="_blank" rel="noopener noreferrer">Improve this map</a>',
            }).addTo(landing_map);
        }
        else {
            active_tile_layer = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 18,
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">OpenStreetMap</a> contributors',
            }).addTo(landing_map);
        }
    }
    // Real geographic pulsing emerald city pins across the Philippines
    PHILIPPINE_HERO_SPOTS.forEach((spot) => {
        const pulse_icon = L.divIcon({
            className: 'hero_real_map_pin_wrapper',
            html: '<span class="hero_real_pin_ripple"></span><span class="hero_real_pin_core"></span>',
            iconSize: [20, 20],
            iconAnchor: [10, 10],
        });
        const marker = L.marker([spot.latitude, spot.longitude], { icon: pulse_icon }).addTo(landing_map);
        marker.bindTooltip(`<strong>${spot.city_label}</strong><br>${spot.sample_verdict}<br><span style="opacity:0.75">Tap to sign in and check live</span>`, {
            direction: 'top',
            offset: [0, -10],
            className: 'hero_real_map_tooltip',
        });
        marker.on('click', () => on_request_login_click());
    });
    // Gentle continuous flat drift strictly centered over the Philippines (pauses on user drag)
    let user_is_interacting = false;
    let resume_drift_timeout_id = null;
    let drift_phase_radians = 0;
    let last_frame_timestamp = 0;
    function pause_ambient_drift() {
        user_is_interacting = true;
        if (resume_drift_timeout_id !== null) {
            window.clearTimeout(resume_drift_timeout_id);
            resume_drift_timeout_id = null;
        }
    }
    function schedule_resume_drift() {
        if (resume_drift_timeout_id !== null) {
            window.clearTimeout(resume_drift_timeout_id);
        }
        resume_drift_timeout_id = window.setTimeout(() => {
            user_is_interacting = false;
        }, 5500);
    }
    landing_map.on('dragstart zoomstart', pause_ambient_drift);
    landing_map.on('dragend zoomend', schedule_resume_drift);
    let ambient_drift_frame_id = null;
    function start_ambient_drift_if_visible() {
        if (prefers_reduced_motion || ambient_drift_frame_id !== null) {
            return;
        }
        const landing_shell = document.getElementById('landing_page_shell');
        if (landing_shell && landing_shell.hidden) {
            return;
        }
        last_frame_timestamp = 0;
        ambient_drift_frame_id = window.requestAnimationFrame(animate_gentle_flat_map_drift);
    }
    function animate_gentle_flat_map_drift(timestamp_ms) {
        ambient_drift_frame_id = null;
        if (prefers_reduced_motion) {
            return;
        }
        const landing_shell = document.getElementById('landing_page_shell');
        const is_landing_visible = landing_shell ? !landing_shell.hidden : true;
        if (!is_landing_visible) {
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
    apply_real_map_tile_layer();
    start_ambient_drift_if_visible();
    return {
        set_mapbox_token: (mapbox_access_token) => {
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
    };
}
