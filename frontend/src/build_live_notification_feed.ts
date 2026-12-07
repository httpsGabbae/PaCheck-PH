import type {
  AccountLedgerEntry,
  ApprovedPointOfInterest,
  AvailableEgcVoucherOption,
  GpsCoordinateFix,
  NearbyOpenReconRequest,
  ReconRequestRecord,
  ReconTag,
  RewardRedemptionRecord,
  SafetyStatus,
  ScoutAssignmentRecord,
  UserAccountSnapshot,
} from './micro_recon_api_types.js';

export type LiveNotificationCategory = 'close_pin' | 'reward' | 'clip_update' | 'safety';
export type LiveNotificationFilter = 'all' | 'close_pin' | 'reward' | 'more';

export type LiveNotificationActionType =
  | 'focus_spot'
  | 'open_earn_tab'
  | 'watch_clip'
  | 'open_rewards_load'
  | 'open_rewards_egc'
  | 'open_rewards_history'
  | 'open_check_tab'
  | 'enable_location';

export interface LiveNotificationItem {
  notification_id: string;
  category: LiveNotificationCategory;
  priority_rank: number;
  title: string;
  detail: string;
  meta_label: string;
  is_urgent: boolean;
  action_type: LiveNotificationActionType;
  point_of_interest_id?: number;
  recon_request_id?: number;
  distance_meters?: number;
}

export interface LiveNotificationSnapshotInput {
  authenticated: boolean;
  user: UserAccountSnapshot | null;
  safety_status: SafetyStatus | null;
  points_of_interest: ApprovedPointOfInterest[];
  nearby_open_requests: NearbyOpenReconRequest[];
  requester_requests: ReconRequestRecord[];
  scout_assignments: ScoutAssignmentRecord[];
  reward_redemptions: RewardRedemptionRecord[];
  available_egc_catalog: AvailableEgcVoucherOption[];
  account_ledger_entries: AccountLedgerEntry[];
  user_gps_fix: GpsCoordinateFix | null;
  tag_labels: Record<ReconTag, string>;
}

const DEFAULT_CLOSE_PIN_RADIUS_METERS = 500;
const MIN_CLOSE_PIN_RADIUS_METERS = 200;
const MAX_CLOSE_PIN_RADIUS_METERS = 1000;
const MINIMUM_PREPAID_LOAD_POINTS = 30;
const CHECK_PASS_CONVERSION_POINTS = 25;

export function calculate_geodesic_distance_meters(
  first_latitude: number,
  first_longitude: number,
  second_latitude: number,
  second_longitude: number
): number {
  const earth_radius_meters = 6371000;
  const delta_latitude_radians = ((second_latitude - first_latitude) * Math.PI) / 180;
  const delta_longitude_radians = ((second_longitude - first_longitude) * Math.PI) / 180;
  const haversine_term =
    Math.sin(delta_latitude_radians / 2) * Math.sin(delta_latitude_radians / 2) +
    Math.cos((first_latitude * Math.PI) / 180) *
      Math.cos((second_latitude * Math.PI) / 180) *
      Math.sin(delta_longitude_radians / 2) *
      Math.sin(delta_longitude_radians / 2);
  return earth_radius_meters * 2 * Math.atan2(Math.sqrt(haversine_term), Math.sqrt(1 - haversine_term));
}

export function resolve_user_close_pin_radius_meters(user: UserAccountSnapshot | null): number {
  const raw_radius = Number(user?.preferred_scout_radius_meters ?? DEFAULT_CLOSE_PIN_RADIUS_METERS);
  if (!Number.isFinite(raw_radius)) {
    return DEFAULT_CLOSE_PIN_RADIUS_METERS;
  }
  return Math.max(MIN_CLOSE_PIN_RADIUS_METERS, Math.min(MAX_CLOSE_PIN_RADIUS_METERS, Math.round(raw_radius)));
}

export function build_live_notification_feed(input: LiveNotificationSnapshotInput): LiveNotificationItem[] {
  if (!input.authenticated || !input.user) {
    return [];
  }

  const notifications: LiveNotificationItem[] = [];
  const close_pin_radius_meters = resolve_user_close_pin_radius_meters(input.user);

  // 1. Safety & curfew notices (highest priority when active)
  if (input.safety_status?.is_typhoon_pause_enabled) {
    notifications.push({
      notification_id: 'safety:typhoon_pause',
      category: 'safety',
      priority_rank: 10,
      title: 'Typhoon safety pause active',
      detail: 'Outdoor street check requests are temporarily paused nationwide for Scout safety.',
      meta_label: 'Safety alert',
      is_urgent: true,
      action_type: 'open_check_tab',
    });
  } else if (input.safety_status?.is_curfew_active) {
    const start_hour = input.safety_status.curfew_start_hour;
    const end_hour = input.safety_status.curfew_end_hour;
    notifications.push({
      notification_id: `safety:curfew:${start_hour}_${end_hour}`,
      category: 'safety',
      priority_rank: 12,
      title: 'Night safety curfew active',
      detail: `Live street checks pause from ${start_hour}:00 to ${end_hour}:00 PHT and resume after curfew.`,
      meta_label: 'Safety notice',
      is_urgent: true,
      action_type: 'open_check_tab',
    });
  }

  // 2. Ready clips awaiting requester review & active Scout claims awaiting recording
  for (const request_record of input.requester_requests) {
    if (request_record.request_status === 'submitted' && Number(request_record.has_playable_video) === 1) {
      const verdict_note = request_record.scout_quick_verdict
        ? `Verdict: ${request_record.scout_quick_verdict}`
        : 'Tap to watch and approve (+15 pts to Scout).';
      notifications.push({
        notification_id: `clip_ready:${request_record.recon_request_id}`,
        category: 'clip_update',
        priority_rank: 20,
        title: `Clip ready: ${request_record.location_name}`,
        detail: verdict_note,
        meta_label: 'Watch clip',
        is_urgent: true,
        action_type: 'watch_clip',
        point_of_interest_id: request_record.point_of_interest_id,
        recon_request_id: request_record.recon_request_id,
      });
    } else if (request_record.request_status === 'claimed') {
      notifications.push({
        notification_id: `clip_claimed:${request_record.recon_request_id}`,
        category: 'clip_update',
        priority_rank: 35,
        title: `Scout heading to ${request_record.location_name}`,
        detail: 'Your 3-second silent street check was claimed and is being recorded.',
        meta_label: 'In progress',
        is_urgent: false,
        action_type: 'open_check_tab',
        point_of_interest_id: request_record.point_of_interest_id,
        recon_request_id: request_record.recon_request_id,
      });
    }
  }

  for (const scout_assignment of input.scout_assignments) {
    if (scout_assignment.request_status === 'claimed') {
      const tag_text = input.tag_labels[scout_assignment.recon_tag] ?? scout_assignment.recon_tag;
      notifications.push({
        notification_id: `scout_claim:${scout_assignment.recon_request_id}`,
        category: 'clip_update',
        priority_rank: 18,
        title: `Finish claimed check: ${scout_assignment.location_name}`,
        detail: `${tag_text} · Record your 3s clip to earn +${scout_assignment.scout_reward_points} pts.`,
        meta_label: 'Record now',
        is_urgent: true,
        action_type: 'open_earn_tab',
        point_of_interest_id: scout_assignment.point_of_interest_id,
        recon_request_id: scout_assignment.recon_request_id,
      });
    }
  }

  // 3. Available close pins (nearby open check requests, even while Off Duty via local GPS + POIs)
  const seen_open_request_ids = new Set<number>();
  const close_pin_entries: Array<{
    recon_request_id: number;
    point_of_interest_id: number;
    location_name: string;
    recon_tag: ReconTag;
    scout_reward_points: number;
    distance_meters: number;
    requester_note: string | null;
  }> = [];

  for (const nearby_request of input.nearby_open_requests) {
    if (seen_open_request_ids.has(nearby_request.recon_request_id)) {
      continue;
    }
    seen_open_request_ids.add(nearby_request.recon_request_id);
    close_pin_entries.push({
      recon_request_id: nearby_request.recon_request_id,
      point_of_interest_id: nearby_request.point_of_interest_id,
      location_name: nearby_request.location_name,
      recon_tag: nearby_request.recon_tag,
      scout_reward_points: nearby_request.scout_reward_points,
      distance_meters: Math.max(0, Math.round(nearby_request.distance_meters)),
      requester_note: nearby_request.requester_note,
    });
  }

  if (input.user_gps_fix) {
    for (const point_of_interest of input.points_of_interest) {
      if (!point_of_interest.open_requests || point_of_interest.open_requests.length === 0) {
        continue;
      }
      const distance_meters = Math.round(
        calculate_geodesic_distance_meters(
          input.user_gps_fix.latitude,
          input.user_gps_fix.longitude,
          point_of_interest.latitude,
          point_of_interest.longitude
        )
      );
      if (distance_meters > close_pin_radius_meters) {
        continue;
      }
      for (const open_task of point_of_interest.open_requests) {
        if (open_task.is_own_request || seen_open_request_ids.has(open_task.recon_request_id)) {
          continue;
        }
        seen_open_request_ids.add(open_task.recon_request_id);
        close_pin_entries.push({
          recon_request_id: open_task.recon_request_id,
          point_of_interest_id: point_of_interest.point_of_interest_id,
          location_name: point_of_interest.location_name,
          recon_tag: open_task.recon_tag,
          scout_reward_points: open_task.scout_reward_points,
          distance_meters,
          requester_note: open_task.requester_note,
        });
      }
    }
  }

  close_pin_entries.sort((first_pin, second_pin) => first_pin.distance_meters - second_pin.distance_meters);

  for (const close_pin of close_pin_entries.slice(0, 6)) {
    const tag_text = input.tag_labels[close_pin.recon_tag] ?? close_pin.recon_tag;
    const distance_label =
      close_pin.distance_meters < 1000
        ? `${close_pin.distance_meters}m away`
        : `${(close_pin.distance_meters / 1000).toFixed(1)} km away`;
    const note_suffix = close_pin.requester_note ? ` · "${close_pin.requester_note}"` : '';
    notifications.push({
      notification_id: `close_pin:${close_pin.recon_request_id}`,
      category: 'close_pin',
      priority_rank: 25 + Math.min(close_pin.distance_meters / 200, 5),
      title: `Close pin available · ${close_pin.location_name}`,
      detail: `${distance_label} · ${tag_text} (+${close_pin.scout_reward_points} pts)${note_suffix}`,
      meta_label: distance_label,
      is_urgent: true,
      action_type: 'focus_spot',
      point_of_interest_id: close_pin.point_of_interest_id,
      recon_request_id: close_pin.recon_request_id,
      distance_meters: close_pin.distance_meters,
    });
  }

  // Helpful nudge if there are open pins on the map but live location is not active yet
  if (!input.user_gps_fix) {
    const total_other_open_pins = input.points_of_interest.reduce(
      (running_count, spot) => running_count + (spot.open_requests ?? []).filter((task) => !task.is_own_request).length,
      0
    );
    if (total_other_open_pins > 0) {
      notifications.push({
        notification_id: 'close_pin:enable_location_prompt',
        category: 'close_pin',
        priority_rank: 55,
        title: `${total_other_open_pins} open pin${total_other_open_pins === 1 ? '' : 's'} active on map`,
        detail: 'Turn on automatic location to see which open checks are within walking distance of you.',
        meta_label: 'Enable GPS',
        is_urgent: false,
        action_type: 'enable_location',
      });
    }
  }

  // 4. Rewards: fulfilled redemptions, unlockable milestones, and recent point/pass credits
  for (const redemption of input.reward_redemptions.slice(0, 4)) {
    if (redemption.fulfillment_status === 'fulfilled') {
      const code_detail = redemption.voucher_code
        ? `Voucher code ready: ${redemption.voucher_code}`
        : `Sent to ${redemption.recipient_mobile_number}.`;
      notifications.push({
        notification_id: `reward_fulfilled:${redemption.redemption_id}`,
        category: 'reward',
        priority_rank: 28,
        title: `Reward fulfilled: ${redemption.reward_label}`,
        detail: code_detail,
        meta_label: 'Fulfilled',
        is_urgent: true,
        action_type: 'open_rewards_history',
      });
    } else if (redemption.fulfillment_status === 'pending') {
      notifications.push({
        notification_id: `reward_pending:${redemption.redemption_id}`,
        category: 'reward',
        priority_rank: 52,
        title: `Reward processing: ${redemption.reward_label}`,
        detail: `Queued for ${redemption.recipient_mobile_number} (${redemption.point_cost} pts).`,
        meta_label: 'Pending',
        is_urgent: false,
        action_type: 'open_rewards_history',
      });
    }
  }

  const current_points = Number(input.user.earned_reward_points ?? 0);
  const lowest_available_egc = input.available_egc_catalog
    .filter((voucher) => voucher.available_code_count > 0)
    .sort((first_voucher, second_voucher) => first_voucher.point_cost - second_voucher.point_cost)[0];

  if (lowest_available_egc && current_points >= lowest_available_egc.point_cost) {
    notifications.push({
      notification_id: `reward_ready:egc:${lowest_available_egc.point_cost}`,
      category: 'reward',
      priority_rank: 40,
      title: `Voucher reward ready (${current_points} pts)`,
      detail: `You can claim ${lowest_available_egc.reward_label} (${lowest_available_egc.point_cost} pts) right now.`,
      meta_label: 'Claim eGC',
      is_urgent: false,
      action_type: 'open_rewards_egc',
    });
  } else if (current_points >= MINIMUM_PREPAID_LOAD_POINTS) {
    notifications.push({
      notification_id: `reward_ready:load:${Math.floor(current_points / 10) * 10}`,
      category: 'reward',
      priority_rank: 42,
      title: `Prepaid load reward unlocked (${current_points} pts)`,
      detail: 'Redeem your Scout Points for Globe, Smart, or DITO prepaid load or convert to Check Passes.',
      meta_label: 'Redeem',
      is_urgent: false,
      action_type: 'open_rewards_load',
    });
  } else if (current_points >= CHECK_PASS_CONVERSION_POINTS) {
    notifications.push({
      notification_id: `reward_ready:pass_convert:${CHECK_PASS_CONVERSION_POINTS}`,
      category: 'reward',
      priority_rank: 44,
      title: `Convert ${CHECK_PASS_CONVERSION_POINTS} pts to 1 Check Pass`,
      detail: `You have ${current_points} Scout Points ready to convert inside Rewards.`,
      meta_label: 'Convert',
      is_urgent: false,
      action_type: 'open_rewards_load',
    });
  }

  const streak_progress = Number(input.user.scout_approved_streak_count ?? 0) % 3;
  if (streak_progress === 2) {
    notifications.push({
      notification_id: `reward_streak:${input.user.total_approved_clips}`,
      category: 'reward',
      priority_rank: 46,
      title: '1 clip away from +5 streak bonus',
      detail: 'Complete 1 more approved street check to unlock +5 bonus Scout Points automatically.',
      meta_label: '2 / 3 streak',
      is_urgent: false,
      action_type: 'open_earn_tab',
    });
  }

  const positive_reward_ledger_entries = input.account_ledger_entries
    .filter(
      (entry) =>
        entry.amount_delta > 0 &&
        (entry.entry_type === 'scout_clip_reward' ||
          entry.entry_type === 'scout_streak_bonus' ||
          entry.entry_type === 'pass_purchase' ||
          entry.entry_type === 'request_refund')
    )
    .slice(0, 3);

  for (const ledger_entry of positive_reward_ledger_entries) {
    const unit_label = ledger_entry.bucket_type === 'check_pass' ? 'Check Pass' : 'pts';
    const heading_text =
      ledger_entry.entry_type === 'scout_streak_bonus'
        ? `3-Clip Streak Bonus (+${ledger_entry.amount_delta} ${unit_label})`
        : ledger_entry.entry_type === 'scout_clip_reward'
          ? `Clip approved (+${ledger_entry.amount_delta} ${unit_label})`
          : ledger_entry.entry_type === 'pass_purchase'
            ? `Check Passes credited (+${ledger_entry.amount_delta})`
            : `Pass refunded (+${ledger_entry.amount_delta})`;
    notifications.push({
      notification_id: `ledger:${ledger_entry.ledger_entry_id}`,
      category: 'reward',
      priority_rank: 58,
      title: heading_text,
      detail: ledger_entry.related_recon_request_id
        ? `Check #${ledger_entry.related_recon_request_id} · ${ledger_entry.created_at}`
        : ledger_entry.created_at,
      meta_label: 'Balance update',
      is_urgent: false,
      action_type: 'open_rewards_history',
    });
  }

  return notifications.sort((first_item, second_item) => first_item.priority_rank - second_item.priority_rank);
}

export function filter_live_notifications(
  notifications: LiveNotificationItem[],
  active_filter: LiveNotificationFilter
): LiveNotificationItem[] {
  if (active_filter === 'all') {
    return notifications;
  }
  if (active_filter === 'more') {
    return notifications.filter((item) => item.category === 'clip_update' || item.category === 'safety');
  }
  return notifications.filter((item) => item.category === active_filter);
}
