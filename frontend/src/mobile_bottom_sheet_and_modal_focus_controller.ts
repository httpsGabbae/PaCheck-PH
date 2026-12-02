export type MobileSheetSnapState = 'peek' | 'half' | 'expanded';

export interface MobileBottomSheetController {
  set_snap_state: (next_state: MobileSheetSnapState) => void;
  get_snap_state: () => MobileSheetSnapState;
  cycle_snap_state: () => MobileSheetSnapState;
  sync_viewport_layout: () => void;
}

const MOBILE_BREAKPOINT_MAX_WIDTH = 860;
const PEEK_HEIGHT_PIXELS = 148;
const HALF_VIEWPORT_RATIO = 0.52;
const EXPANDED_VIEWPORT_RATIO = 0.82;
const FAST_FLICK_VELOCITY_THRESHOLD = 0.45;

export function get_snap_heights_for_viewport(viewport_height_pixels: number): Record<MobileSheetSnapState, number> {
  const safe_viewport_height = Math.max(480, viewport_height_pixels);
  const peek_height = Math.min(PEEK_HEIGHT_PIXELS, Math.round(safe_viewport_height * 0.25));
  const half_height = Math.round(safe_viewport_height * HALF_VIEWPORT_RATIO);
  const expanded_height = Math.round(safe_viewport_height * EXPANDED_VIEWPORT_RATIO);
  return {
    peek: peek_height,
    half: half_height,
    expanded: expanded_height,
  };
}

export function resolve_next_sheet_snap_state(
  released_height_pixels: number,
  viewport_height_pixels: number,
  vertical_velocity_pixels_per_ms: number,
  previous_state: MobileSheetSnapState
): MobileSheetSnapState {
  const snap_heights = get_snap_heights_for_viewport(viewport_height_pixels);

  // Upward flick (negative pointer delta Y) promotes the sheet one step higher
  if (vertical_velocity_pixels_per_ms <= -FAST_FLICK_VELOCITY_THRESHOLD) {
    if (previous_state === 'peek') {
      return 'half';
    }
    return 'expanded';
  }

  // Downward flick (positive pointer delta Y) lowers the sheet one step
  if (vertical_velocity_pixels_per_ms >= FAST_FLICK_VELOCITY_THRESHOLD) {
    if (previous_state === 'expanded') {
      return 'half';
    }
    return 'peek';
  }

  const ordered_states: MobileSheetSnapState[] = ['peek', 'half', 'expanded'];
  let closest_state: MobileSheetSnapState = 'half';
  let smallest_distance = Number.POSITIVE_INFINITY;

  for (const candidate_state of ordered_states) {
    const distance_to_snap = Math.abs(released_height_pixels - snap_heights[candidate_state]);
    if (distance_to_snap < smallest_distance) {
      smallest_distance = distance_to_snap;
      closest_state = candidate_state;
    }
  }

  return closest_state;
}

export function get_next_cycled_snap_state(current_state: MobileSheetSnapState): MobileSheetSnapState {
  if (current_state === 'peek') {
    return 'half';
  }
  if (current_state === 'half') {
    return 'expanded';
  }
  return 'peek';
}

export function initialize_mobile_bottom_sheet_controller(
  sheet_panel_element: HTMLElement,
  drag_handle_button: HTMLButtonElement
): MobileBottomSheetController {
  let active_snap_state: MobileSheetSnapState = 'half';
  let is_dragging_sheet = false;
  let active_pointer_id: number | null = null;
  let drag_start_client_y = 0;
  let drag_start_height_pixels = 0;
  let last_pointer_client_y = 0;
  let last_pointer_timestamp_ms = 0;
  let latest_velocity_px_per_ms = 0;
  let pointer_moved_beyond_tap = false;

  function apply_snap_state(next_state: MobileSheetSnapState): void {
    active_snap_state = next_state;
    sheet_panel_element.dataset.sheetSnap = next_state;
    sheet_panel_element.style.removeProperty('height');
    sheet_panel_element.classList.remove('is_sheet_dragging');

    const accessible_state_label =
      next_state === 'peek'
        ? 'Workspace sheet minimized. Tap or drag up to expand.'
        : next_state === 'expanded'
        ? 'Workspace sheet expanded. Tap or drag down to shrink.'
        : 'Workspace sheet half open. Tap or drag to resize.';
    drag_handle_button.setAttribute('aria-label', accessible_state_label);
  }

  function is_mobile_viewport(): boolean {
    return window.innerWidth <= MOBILE_BREAKPOINT_MAX_WIDTH;
  }

  drag_handle_button.addEventListener('pointerdown', (pointer_event: PointerEvent) => {
    if (!is_mobile_viewport() || pointer_event.button !== 0) {
      return;
    }
    is_dragging_sheet = true;
    pointer_moved_beyond_tap = false;
    active_pointer_id = pointer_event.pointerId;
    drag_start_client_y = pointer_event.clientY;
    last_pointer_client_y = pointer_event.clientY;
    last_pointer_timestamp_ms = pointer_event.timeStamp;
    latest_velocity_px_per_ms = 0;
    drag_start_height_pixels = sheet_panel_element.getBoundingClientRect().height;

    sheet_panel_element.classList.add('is_sheet_dragging');
    drag_handle_button.setPointerCapture(pointer_event.pointerId);
  });

  drag_handle_button.addEventListener('pointermove', (pointer_event: PointerEvent) => {
    if (!is_dragging_sheet || pointer_event.pointerId !== active_pointer_id) {
      return;
    }

    const total_vertical_shift = drag_start_client_y - pointer_event.clientY;
    if (Math.abs(total_vertical_shift) >= 8) {
      pointer_moved_beyond_tap = true;
    }

    const elapsed_ms = Math.max(1, pointer_event.timeStamp - last_pointer_timestamp_ms);
    latest_velocity_px_per_ms = (pointer_event.clientY - last_pointer_client_y) / elapsed_ms;
    last_pointer_client_y = pointer_event.clientY;
    last_pointer_timestamp_ms = pointer_event.timeStamp;

    const snap_heights = get_snap_heights_for_viewport(window.innerHeight);
    const minimum_height = Math.max(110, snap_heights.peek - 24);
    const maximum_height = Math.round(window.innerHeight * 0.88);
    const clamped_height = Math.max(minimum_height, Math.min(maximum_height, drag_start_height_pixels + total_vertical_shift));

    sheet_panel_element.style.height = `${Math.round(clamped_height)}px`;
  });

  function finish_sheet_drag(pointer_event: PointerEvent): void {
    if (!is_dragging_sheet || pointer_event.pointerId !== active_pointer_id) {
      return;
    }
    is_dragging_sheet = false;
    active_pointer_id = null;

    if (drag_handle_button.hasPointerCapture(pointer_event.pointerId)) {
      drag_handle_button.releasePointerCapture(pointer_event.pointerId);
    }

    if (!pointer_moved_beyond_tap) {
      apply_snap_state(get_next_cycled_snap_state(active_snap_state));
      return;
    }

    const final_height_pixels = sheet_panel_element.getBoundingClientRect().height;
    const target_snap_state = resolve_next_sheet_snap_state(
      final_height_pixels,
      window.innerHeight,
      latest_velocity_px_per_ms,
      active_snap_state
    );
    apply_snap_state(target_snap_state);
  }

  drag_handle_button.addEventListener('pointerup', finish_sheet_drag);
  drag_handle_button.addEventListener('pointercancel', finish_sheet_drag);

  // Keyboard activation (Enter / Space) provides non-drag single-action cycling
  drag_handle_button.addEventListener('keydown', (keyboard_event: KeyboardEvent) => {
    if (keyboard_event.key === 'Enter' || keyboard_event.key === ' ') {
      keyboard_event.preventDefault();
      apply_snap_state(get_next_cycled_snap_state(active_snap_state));
    }
  });

  apply_snap_state('half');

  return {
    set_snap_state: (next_state: MobileSheetSnapState) => {
      apply_snap_state(next_state);
    },
    get_snap_state: () => active_snap_state,
    cycle_snap_state: () => {
      const next_state = get_next_cycled_snap_state(active_snap_state);
      apply_snap_state(next_state);
      return next_state;
    },
    sync_viewport_layout: () => {
      if (!is_mobile_viewport()) {
        sheet_panel_element.style.removeProperty('height');
        sheet_panel_element.classList.remove('is_sheet_dragging');
      } else if (!sheet_panel_element.dataset.sheetSnap) {
        apply_snap_state(active_snap_state);
      }
    },
  };
}

const FOCUSABLE_SELECTOR = [
  'a[href]',
  'button:not([disabled])',
  'input:not([disabled]):not([type="hidden"])',
  'select:not([disabled])',
  'textarea:not([disabled])',
  'summary',
  '[tabindex]:not([tabindex="-1"])',
].join(', ');

let trapped_modal_container: HTMLElement | null = null;
let element_focused_before_modal: HTMLElement | null = null;

function list_visible_focusable_elements(container_element: HTMLElement): HTMLElement[] {
  const candidates = Array.from(container_element.querySelectorAll<HTMLElement>(FOCUSABLE_SELECTOR));
  return candidates.filter((candidate) => {
    if (candidate.closest('[hidden]') !== null) {
      return false;
    }
    const computed_style = window.getComputedStyle(candidate);
    return computed_style.display !== 'none' && computed_style.visibility !== 'hidden';
  });
}

function handle_modal_tab_key_trap(keyboard_event: KeyboardEvent): void {
  if (keyboard_event.key !== 'Tab' || !trapped_modal_container) {
    return;
  }

  const focusable_items = list_visible_focusable_elements(trapped_modal_container);
  if (focusable_items.length === 0) {
    keyboard_event.preventDefault();
    return;
  }

  const first_focusable = focusable_items[0];
  const last_focusable = focusable_items[focusable_items.length - 1];
  const current_active = document.activeElement as HTMLElement | null;

  if (keyboard_event.shiftKey) {
    if (!current_active || current_active === first_focusable || !trapped_modal_container.contains(current_active)) {
      keyboard_event.preventDefault();
      last_focusable.focus();
    }
    return;
  }

  if (!current_active || current_active === last_focusable || !trapped_modal_container.contains(current_active)) {
    keyboard_event.preventDefault();
    first_focusable.focus();
  }
}

export function activate_modal_focus_trap(
  dialog_container: HTMLElement,
  preferred_initial_focus?: HTMLElement | null
): void {
  if (!trapped_modal_container) {
    element_focused_before_modal = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    document.addEventListener('keydown', handle_modal_tab_key_trap);
  }
  trapped_modal_container = dialog_container;

  window.requestAnimationFrame(() => {
    if (preferred_initial_focus && preferred_initial_focus.closest('[hidden]') === null) {
      preferred_initial_focus.focus();
      return;
    }
    const focusable_items = list_visible_focusable_elements(dialog_container);
    if (focusable_items.length > 0) {
      focusable_items[0].focus();
    }
  });
}

export function release_modal_focus_trap(): void {
  if (!trapped_modal_container) {
    return;
  }
  trapped_modal_container = null;
  document.removeEventListener('keydown', handle_modal_tab_key_trap);

  if (element_focused_before_modal && document.contains(element_focused_before_modal)) {
    element_focused_before_modal.focus();
  }
  element_focused_before_modal = null;
}
