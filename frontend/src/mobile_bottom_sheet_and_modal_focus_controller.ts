export type MobileSheetSnapState = 'peek' | 'half' | 'expanded';

export interface MobileBottomSheetController {
  set_snap_state: (next_state: MobileSheetSnapState) => void;
  get_snap_state: () => MobileSheetSnapState;
  cycle_snap_state: () => MobileSheetSnapState;
  sync_viewport_layout: () => void;
}

export interface MapPopupViewportLayout {
  max_width_pixels: number;
  min_width_pixels: number;
  padding_top_left: [number, number];
  padding_bottom_right: [number, number];
}

const MOBILE_BREAKPOINT_MAX_WIDTH = 860;
const PEEK_HEIGHT_PIXELS = 148;
const HALF_VIEWPORT_RATIO = 0.52;
const EXPANDED_VIEWPORT_RATIO = 0.82;
const FAST_FLICK_VELOCITY_THRESHOLD = 0.45;
const DISMISS_FLICK_VELOCITY_THRESHOLD = 0.65;
const HEADER_DRAG_ACTIVATION_PIXELS = 10;
const KEYBOARD_OPEN_THRESHOLD_PIXELS = 120;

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

export function should_dismiss_sheet_on_drag_release(
  released_height_pixels: number,
  viewport_height_pixels: number,
  vertical_velocity_pixels_per_ms: number,
  previous_state: MobileSheetSnapState
): boolean {
  const snap_heights = get_snap_heights_for_viewport(viewport_height_pixels);
  if (previous_state === 'peek' && vertical_velocity_pixels_per_ms >= DISMISS_FLICK_VELOCITY_THRESHOLD) {
    return true;
  }
  return released_height_pixels <= snap_heights.peek - 28;
}

export function calculate_keyboard_inset_pixels(
  layout_viewport_height: number,
  visual_viewport_height: number,
  visual_viewport_offset_top: number
): number {
  const raw_inset = layout_viewport_height - visual_viewport_height - visual_viewport_offset_top;
  if (!Number.isFinite(raw_inset) || raw_inset <= 0) {
    return 0;
  }
  return Math.round(raw_inset);
}

export function get_map_popup_layout_options(
  viewport_width_pixels: number,
  is_desktop_panel_visible: boolean
): MapPopupViewportLayout {
  const safe_viewport_width = Math.max(320, Math.round(viewport_width_pixels));
  if (safe_viewport_width <= MOBILE_BREAKPOINT_MAX_WIDTH) {
    const max_mobile_width = Math.min(316, safe_viewport_width - 28);
    const min_mobile_width = Math.min(264, max_mobile_width);
    return {
      max_width_pixels: max_mobile_width,
      min_width_pixels: min_mobile_width,
      padding_top_left: [14, 126],
      padding_bottom_right: [14, 102],
    };
  }
  return {
    max_width_pixels: 320,
    min_width_pixels: 276,
    padding_top_left: [24, 92],
    padding_bottom_right: [is_desktop_panel_visible ? 424 : 24, 32],
  };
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

export function initialize_mobile_visual_viewport_keyboard_tracker(): void {
  const visual_viewport = window.visualViewport;
  if (!visual_viewport) {
    return;
  }

  function sync_keyboard_inset(): void {
    const current_viewport = window.visualViewport;
    if (!current_viewport) {
      return;
    }
    const is_mobile_width = window.innerWidth <= MOBILE_BREAKPOINT_MAX_WIDTH;
    const keyboard_inset_pixels = is_mobile_width
      ? calculate_keyboard_inset_pixels(window.innerHeight, current_viewport.height, current_viewport.offsetTop)
      : 0;
    const is_keyboard_open = is_mobile_width && keyboard_inset_pixels >= KEYBOARD_OPEN_THRESHOLD_PIXELS;

    document.documentElement.style.setProperty(
      '--mobile-keyboard-inset',
      is_keyboard_open ? `${keyboard_inset_pixels}px` : '0px'
    );
    document.body.classList.toggle('is_mobile_keyboard_open', is_keyboard_open);
  }

  visual_viewport.addEventListener('resize', sync_keyboard_inset);
  visual_viewport.addEventListener('scroll', sync_keyboard_inset);
  window.addEventListener('resize', sync_keyboard_inset);
  sync_keyboard_inset();
}

export function initialize_mobile_bottom_sheet_controller(
  sheet_panel_element: HTMLElement,
  drag_handle_button: HTMLButtonElement,
  sheet_header_element?: HTMLElement | null,
  on_dismiss_sheet?: () => void
): MobileBottomSheetController {
  let active_snap_state: MobileSheetSnapState = 'half';
  let is_pointer_tracking = false;
  let is_actively_dragging_sheet = false;
  let drag_started_on_handle = false;
  let suppress_next_header_click = false;
  let active_pointer_id: number | null = null;
  let active_drag_target: HTMLElement | null = null;
  let drag_start_client_y = 0;
  let drag_start_visible_height_pixels = 0;
  let drag_full_sheet_height_pixels = 0;
  let latest_drag_translate_y_pixels = 0;
  let last_pointer_client_y = 0;
  let last_pointer_timestamp_ms = 0;
  let latest_velocity_px_per_ms = 0;

  function is_mobile_viewport(): boolean {
    return window.innerWidth <= MOBILE_BREAKPOINT_MAX_WIDTH;
  }

  function measure_full_mobile_sheet_height(): number {
    const snap_heights = get_snap_heights_for_viewport(window.innerHeight);
    const measured_height = sheet_panel_element.offsetHeight;
    return measured_height > 0 ? measured_height : snap_heights.expanded;
  }

  function compute_snap_translate_y_pixels(target_state: MobileSheetSnapState, full_sheet_height: number): number {
    const snap_heights = get_snap_heights_for_viewport(window.innerHeight);
    if (target_state === 'expanded') {
      return 0;
    }
    const target_visible_height = target_state === 'peek' ? snap_heights.peek : snap_heights.half;
    return Math.max(0, Math.round(full_sheet_height - target_visible_height));
  }

  function apply_snap_state(next_state: MobileSheetSnapState): void {
    active_snap_state = next_state;
    sheet_panel_element.dataset.sheetSnap = next_state;
    sheet_panel_element.style.removeProperty('height');
    sheet_panel_element.style.removeProperty('transform');
    sheet_panel_element.classList.remove('is_sheet_dragging');

    if (is_mobile_viewport()) {
      const full_sheet_height = measure_full_mobile_sheet_height();
      const translate_y_pixels = compute_snap_translate_y_pixels(next_state, full_sheet_height);
      sheet_panel_element.style.setProperty('--sheet-snap-offset', `${translate_y_pixels}px`);
    } else {
      sheet_panel_element.style.removeProperty('--sheet-snap-offset');
    }

    const accessible_state_label =
      next_state === 'peek'
        ? 'Workspace sheet minimized. Tap or drag up to expand.'
        : next_state === 'expanded'
        ? 'Workspace sheet expanded. Tap or drag down to shrink.'
        : 'Workspace sheet half open. Tap or drag to resize.';
    drag_handle_button.setAttribute('aria-label', accessible_state_label);
  }

  function begin_sheet_pointer_tracking(
    pointer_event: PointerEvent,
    trigger_element: HTMLElement,
    started_on_handle: boolean
  ): void {
    if (!is_mobile_viewport() || pointer_event.button !== 0) {
      return;
    }
    is_pointer_tracking = true;
    is_actively_dragging_sheet = false;
    drag_started_on_handle = started_on_handle;
    active_pointer_id = pointer_event.pointerId;
    active_drag_target = trigger_element;
    drag_start_client_y = pointer_event.clientY;
    last_pointer_client_y = pointer_event.clientY;
    last_pointer_timestamp_ms = pointer_event.timeStamp;
    latest_velocity_px_per_ms = 0;
    drag_full_sheet_height_pixels = measure_full_mobile_sheet_height();
    const current_snap_offset = compute_snap_translate_y_pixels(active_snap_state, drag_full_sheet_height_pixels);
    latest_drag_translate_y_pixels = current_snap_offset;
    drag_start_visible_height_pixels = Math.max(0, drag_full_sheet_height_pixels - current_snap_offset);

    if (started_on_handle) {
      sheet_panel_element.classList.add('is_sheet_dragging');
      trigger_element.setPointerCapture(pointer_event.pointerId);
    }
  }

  function update_sheet_pointer_drag(pointer_event: PointerEvent): void {
    if (!is_pointer_tracking || pointer_event.pointerId !== active_pointer_id || !active_drag_target) {
      return;
    }

    const total_vertical_shift = drag_start_client_y - pointer_event.clientY;
    const activation_threshold = drag_started_on_handle ? 8 : HEADER_DRAG_ACTIVATION_PIXELS;

    if (!is_actively_dragging_sheet && Math.abs(total_vertical_shift) >= activation_threshold) {
      is_actively_dragging_sheet = true;
      sheet_panel_element.classList.add('is_sheet_dragging');
      if (!drag_started_on_handle && !active_drag_target.hasPointerCapture(pointer_event.pointerId)) {
        active_drag_target.setPointerCapture(pointer_event.pointerId);
      }
    }

    if (!is_actively_dragging_sheet) {
      return;
    }

    const elapsed_ms = Math.max(1, pointer_event.timeStamp - last_pointer_timestamp_ms);
    latest_velocity_px_per_ms = (pointer_event.clientY - last_pointer_client_y) / elapsed_ms;
    last_pointer_client_y = pointer_event.clientY;
    last_pointer_timestamp_ms = pointer_event.timeStamp;

    const snap_heights = get_snap_heights_for_viewport(window.innerHeight);
    const minimum_visible_height = Math.max(72, snap_heights.peek - 56);
    const maximum_visible_height = drag_full_sheet_height_pixels;
    const clamped_visible_height = Math.max(
      minimum_visible_height,
      Math.min(maximum_visible_height, drag_start_visible_height_pixels + total_vertical_shift)
    );
    latest_drag_translate_y_pixels = Math.max(0, Math.round(drag_full_sheet_height_pixels - clamped_visible_height));

    // GPU-composited translateY eliminates layout reflow during 60fps mobile touch dragging.
    sheet_panel_element.style.transform = `translateY(${latest_drag_translate_y_pixels}px)`;
  }

  function finish_sheet_drag(pointer_event: PointerEvent): void {
    if (!is_pointer_tracking || pointer_event.pointerId !== active_pointer_id) {
      return;
    }
    const release_target = active_drag_target;
    const was_dragging = is_actively_dragging_sheet;
    const was_handle_trigger = drag_started_on_handle;

    is_pointer_tracking = false;
    is_actively_dragging_sheet = false;
    active_pointer_id = null;
    active_drag_target = null;

    if (release_target && release_target.hasPointerCapture(pointer_event.pointerId)) {
      release_target.releasePointerCapture(pointer_event.pointerId);
    }

    if (!was_dragging) {
      sheet_panel_element.classList.remove('is_sheet_dragging');
      sheet_panel_element.style.removeProperty('transform');
      if (was_handle_trigger) {
        apply_snap_state(get_next_cycled_snap_state(active_snap_state));
      }
      return;
    }

    if (!was_handle_trigger) {
      suppress_next_header_click = true;
      window.setTimeout(() => {
        suppress_next_header_click = false;
      }, 120);
    }

    const final_height_pixels = Math.max(0, drag_full_sheet_height_pixels - latest_drag_translate_y_pixels);
    if (
      on_dismiss_sheet &&
      should_dismiss_sheet_on_drag_release(
        final_height_pixels,
        window.innerHeight,
        latest_velocity_px_per_ms,
        active_snap_state
      )
    ) {
      apply_snap_state('half');
      on_dismiss_sheet();
      return;
    }

    const target_snap_state = resolve_next_sheet_snap_state(
      final_height_pixels,
      window.innerHeight,
      latest_velocity_px_per_ms,
      active_snap_state
    );
    apply_snap_state(target_snap_state);
  }

  drag_handle_button.addEventListener('pointerdown', (pointer_event: PointerEvent) => {
    begin_sheet_pointer_tracking(pointer_event, drag_handle_button, true);
  });
  drag_handle_button.addEventListener('pointermove', update_sheet_pointer_drag);
  drag_handle_button.addEventListener('pointerup', finish_sheet_drag);
  drag_handle_button.addEventListener('pointercancel', finish_sheet_drag);

  if (sheet_header_element) {
    sheet_header_element.addEventListener('pointerdown', (pointer_event: PointerEvent) => {
      begin_sheet_pointer_tracking(pointer_event, sheet_header_element, false);
    });
    sheet_header_element.addEventListener('pointermove', update_sheet_pointer_drag);
    sheet_header_element.addEventListener('pointerup', finish_sheet_drag);
    sheet_header_element.addEventListener('pointercancel', finish_sheet_drag);
    sheet_header_element.addEventListener(
      'click',
      (click_event: MouseEvent) => {
        if (suppress_next_header_click) {
          click_event.preventDefault();
          click_event.stopPropagation();
          suppress_next_header_click = false;
        }
      },
      true
    );
  }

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
        sheet_panel_element.style.removeProperty('transform');
        sheet_panel_element.style.removeProperty('--sheet-snap-offset');
        sheet_panel_element.classList.remove('is_sheet_dragging');
      } else {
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
