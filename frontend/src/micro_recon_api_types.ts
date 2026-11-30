export type ReconTag =
  | 'queue_length'
  | 'street_flood_level'
  | 'store_open_status'
  | 'crowd_density'
  | 'road_traffic'
  | 'weather_power';

export type ReconRequestStatus =
  | 'open'
  | 'claimed'
  | 'processing_video'
  | 'submitted'
  | 'approved'
  | 'disputed'
  | 'expired'
  | 'cancelled_unsafe';

export type DisputeReason =
  | 'wrong_location'
  | 'unusable_or_fake'
  | 'inappropriate_or_privacy';

export interface SpotOpenTaskSummary {
  recon_request_id: number;
  recon_tag: ReconTag;
  requester_note: string | null;
  scout_reward_points: number;
  request_expires_at: string;
  is_own_request: boolean;
}

export interface CustomPinnedLocation {
  latitude: number;
  longitude: number;
  location_name: string;
  district_label: string;
  exterior_vantage_note: string;
  verified_by?: string;
  ai_reason?: string;
}

export type RestrictedZoneKind = 'restricted' | 'private';

export interface RestrictedZoneBox {
  zone_id: string;
  zone_kind?: RestrictedZoneKind;
  label: string;
  reason: string;
  bounds: [number, number, number, number];
}

export type CustomPinValidationResult =
  | (CustomPinnedLocation & { allowed: true })
  | {
      allowed: false;
      error: string;
      restricted_zone_kind: RestrictedZoneKind;
      restricted_zone_label: string | null;
      restricted_zone_bounds: [number, number, number, number] | null;
      verified_by?: string;
    };

export interface LatestSpotSighting {
  recon_tag: ReconTag;
  scout_quick_verdict: string;
  submitted_at: string;
}

export interface ApprovedPointOfInterest {
  point_of_interest_id: number;
  location_name: string;
  district_label: string;
  exterior_vantage_note: string;
  latitude: number;
  longitude: number;
  allowed_radius_meters: number;
  nearby_scout_count: number;
  open_request_count: number;
  open_requests: SpotOpenTaskSummary[];
  latest_sighting: LatestSpotSighting | null;
  guard_cancellation_count: number;
}

export interface SafetyStatus {
  is_typhoon_pause_enabled: boolean;
  is_curfew_active: boolean;
  curfew_start_hour: number;
  curfew_end_hour: number;
  server_manila_time: string;
}

export interface UserAccountSnapshot {
  user_id: number;
  mobile_number: string;
  display_name: string;
  check_pass_balance: number;
  earned_reward_points: number;
  scout_approved_streak_count: number;
  total_approved_clips: number;
  is_scout_on_duty: boolean;
  is_admin: boolean;
  created_at?: string;
}

export interface AvailableEgcVoucherOption {
  reward_label: string;
  point_cost: number;
  available_code_count: number;
}

export interface ReconRequestRecord {
  recon_request_id: number;
  point_of_interest_id: number;
  location_name: string;
  district_label: string;
  recon_tag: ReconTag;
  requester_note: string | null;
  scout_quick_verdict: string | null;
  request_status: ReconRequestStatus;
  ai_match_status: string | null;
  ai_match_score: number | null;
  ai_match_summary: string | null;
  created_at: string;
  request_expires_at: string;
  submitted_at: string | null;
  video_expires_at: string | null;
  has_playable_video: number;
}

export interface ScoutAssignmentRecord {
  recon_request_id: number;
  point_of_interest_id: number;
  location_name: string;
  exterior_vantage_note: string;
  latitude: number;
  longitude: number;
  allowed_radius_meters: number;
  recon_tag: ReconTag;
  requester_note: string | null;
  scout_quick_verdict: string | null;
  request_status: ReconRequestStatus;
  ai_match_status: string | null;
  ai_match_score: number | null;
  scout_reward_points: number;
  claim_expires_at: string | null;
  submitted_at: string | null;
}

export interface NearbyOpenReconRequest {
  recon_request_id: number;
  point_of_interest_id: number;
  location_name: string;
  district_label: string;
  exterior_vantage_note: string;
  recon_tag: ReconTag;
  requester_note: string | null;
  scout_reward_points: number;
  distance_meters: number;
  allowed_radius_meters: number;
  request_expires_at: string;
}

export interface RewardRedemptionRecord {
  redemption_id: number;
  redemption_type: 'prepaid_mobile_load' | 'merchant_egc_voucher';
  reward_label: string;
  point_cost: number;
  recipient_mobile_number: string;
  fulfillment_status: 'pending' | 'fulfilled' | 'rejected';
  external_fulfillment_reference: string | null;
  created_at: string;
  fulfilled_at: string | null;
  voucher_code: string | null;
}

export interface AccountLedgerEntry {
  ledger_entry_id: number;
  bucket_type: 'check_pass' | 'scout_reward_points';
  entry_type: string;
  amount_delta: number;
  related_recon_request_id: number | null;
  external_payment_reference: string | null;
  created_at: string;
}

export interface PassBundleTopupRecord {
  topup_id: number;
  bundle_label: string;
  pass_count: number;
  amount_php: number;
  gcash_reference_number: string;
  topup_status: 'pending' | 'approved' | 'rejected';
  created_at: string;
  reviewed_at: string | null;
}

export interface PendingTopupAdminItem {
  topup_id: number;
  requester_name: string;
  mobile_number: string;
  bundle_label: string;
  pass_count: number;
  amount_php: number;
  gcash_reference_number: string;
  created_at: string;
}

export interface PendingSpotSuggestionAdminItem {
  suggestion_id: number;
  submitted_by_name: string;
  location_name: string;
  district_label: string;
  exterior_vantage_note: string;
  latitude: number;
  longitude: number;
  created_at: string;
}

export interface DisputedClipAdminItem {
  recon_request_id: number;
  location_name: string;
  recon_tag: ReconTag;
  dispute_reason: string | null;
  ai_match_status?: string | null;
  ai_match_score?: number | null;
  submitted_at: string | null;
  requester_name: string;
  scout_name: string | null;
}

export interface PendingLoadAdminItem {
  redemption_id: number;
  scout_name: string;
  reward_label: string;
  point_cost: number;
  recipient_mobile_number: string;
  created_at: string;
}

export interface AdminOperationalQueues {
  disputed_clips: DisputedClipAdminItem[];
  pending_load_redemptions: PendingLoadAdminItem[];
  pending_pass_topups: PendingTopupAdminItem[];
  pending_spot_suggestions: PendingSpotSuggestionAdminItem[];
}

export interface AccountActivityResponse {
  authenticated: boolean;
  user?: UserAccountSnapshot;
  safety_status: SafetyStatus;
  available_egc_catalog: AvailableEgcVoucherOption[];
  requester_requests?: ReconRequestRecord[];
  scout_assignments?: ScoutAssignmentRecord[];
  reward_redemptions?: RewardRedemptionRecord[];
  pass_topup_requests?: PassBundleTopupRecord[];
  account_ledger_entries?: AccountLedgerEntry[];
  admin_queues?: AdminOperationalQueues | null;
}

export interface GpsCoordinateFix {
  latitude: number;
  longitude: number;
  accuracy_meters: number;
  is_simulated: boolean;
}

export interface UploadVideoResponse {
  status: 'submitted';
  recon_request_id: number;
  video_expires_at: string;
  privacy_summary: {
    audio_stripped: boolean;
    blurred_face_boxes: number;
    nsfw_check: string;
    duration_seconds: number;
    ai_match_status: string;
    ai_match_score: number | null;
    ai_match_summary: string;
  };
}
