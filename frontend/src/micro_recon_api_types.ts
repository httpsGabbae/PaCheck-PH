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

export interface FreshSightingPreview {
  recon_request_id: number;
  location_name: string;
  recon_tag: ReconTag;
  scout_quick_verdict: string;
  is_verdict_locked?: boolean;
  submitted_at: string;
  minutes_ago: number;
  can_watch_video?: boolean;
  already_unlocked?: boolean;
  can_unlock_for_pass?: boolean;
  unlock_pass_cost?: number;
  ai_match_status?: string | null;
}

export interface CustomPinnedLocation {
  latitude: number;
  longitude: number;
  location_name: string;
  district_label: string;
  exterior_vantage_note: string;
  verified_by?: string;
  ai_reason?: string;
  fresh_sighting?: FreshSightingPreview | null;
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
  recon_request_id?: number;
  recon_tag: ReconTag;
  scout_quick_verdict: string;
  is_verdict_locked?: boolean;
  submitted_at: string;
  minutes_ago?: number;
  is_fresh_clip?: boolean;
  can_watch_video?: boolean;
  already_unlocked?: boolean;
  can_unlock_for_pass?: boolean;
  unlock_pass_cost?: number;
  ai_match_status?: string | null;
}

export interface GuestLiveSightingPreview {
  sighting_id: number;
  location_name: string;
  district_label: string;
  approx_latitude: number;
  approx_longitude: number;
  recon_tag: ReconTag;
  scout_quick_verdict: string;
  submitted_at: string;
  minutes_ago: number;
  expires_at: string;
}

export interface ActiveScoutHeatZoneCell {
  cell_id: string;
  center_latitude: number;
  center_longitude: number;
  radius_meters: number;
  activity_level: 'active' | 'busy';
}

export interface SharedSightingPreviewResponse {
  sighting_id: number;
  location_name: string;
  district_label: string;
  recon_tag: ReconTag;
  scout_quick_verdict: string;
  is_verdict_locked?: boolean;
  submitted_at: string;
  minutes_ago: number;
  expires_at: string;
  requires_sign_in_for_video: boolean;
  can_watch_video: boolean;
  already_unlocked?: boolean;
  can_unlock_for_pass?: boolean;
  unlock_pass_cost?: number;
  unlock_window_expired?: boolean;
}

export interface UnlockedClipRecord {
  recon_request_id: number;
  point_of_interest_id: number;
  location_name: string;
  district_label: string;
  recon_tag: ReconTag;
  scout_quick_verdict: string | null;
  request_status: ReconRequestStatus;
  ai_match_status: string | null;
  ai_match_summary: string | null;
  submitted_at: string | null;
  video_expires_at: string | null;
  unlocked_at: string;
  pass_cost_count: number;
  has_playable_video: number;
}

export interface UnlockFreshClipResponse {
  status: 'unlocked' | 'already_unlocked' | 'already_accessible';
  recon_request_id: number;
  location_name: string;
  district_label: string;
  recon_tag: ReconTag;
  scout_quick_verdict: string;
  ai_match_summary: string;
  submitted_at: string;
  video_expires_at: string;
  charged_passes: number;
  scout_reward_points_awarded: number;
  buyer_check_pass_balance: number;
  message: string;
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
  share_coarse_heat_presence?: boolean;
  preferred_scout_radius_meters?: number;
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
  latitude: number;
  longitude: number;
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

export interface BetaAccessConfig {
  is_invite_only_beta_enabled: boolean;
  beta_contact_email: string;
  apk_available: boolean;
  apk_version_label: string;
  apk_sha256_checksum: string;
}

export interface BetaAccessRequestAdminRow {
  request_id: number;
  requester_name: string;
  mobile_number: string;
  email_address: string;
  request_note: string | null;
  request_status: 'pending' | 'approved' | 'rejected' | 'revoked';
  apk_token_expires_at: string | null;
  apk_download_count: number;
  admin_note: string | null;
  created_at: string;
  reviewed_at: string | null;
}

export interface AdminBetaApkConfig extends BetaAccessConfig {
  apk_download_url: string;
  local_apk_exists: boolean;
  local_apk_size_mb: number;
}

export interface LegalDocumentVersionSummary {
  id: number;
  version: string;
  title?: string;
  summary_of_changes?: string;
  effective_at: string;
  published_at?: string;
  status?: 'draft' | 'published' | 'archived';
  requires_reacceptance?: number | boolean;
  url?: string;
}

export interface UserLegalAgreementRecord {
  agreement_id: number;
  terms_version_id: number;
  terms_version: string;
  privacy_version_id: number;
  privacy_version: string;
  accepted_at: string;
  acceptance_method: string;
  client_platform: string;
}

export interface UserOptionalConsentState {
  consent_type: string;
  label: string;
  purpose: string;
  lawful_basis: string;
  consent_status: 'granted' | 'withdrawn' | 'declined';
  is_granted: boolean;
  policy_version: string;
  recorded_at: string | null;
  withdrawn_at: string | null;
}

export interface UserLegalComplianceSnapshot {
  published_terms: LegalDocumentVersionSummary | null;
  published_privacy: LegalDocumentVersionSummary | null;
  requires_reacceptance: boolean;
  latest_agreement: UserLegalAgreementRecord | null;
  agreement_history: UserLegalAgreementRecord[];
  active_consents: UserOptionalConsentState[];
}

export interface AdminLegalComplianceOverview {
  published_terms_id: number;
  published_terms_version: string;
  published_privacy_id: number;
  published_privacy_version: string;
  total_active_regular_users: number;
  users_accepted_latest_count: number;
  users_pending_reacceptance_count: number;
  users_granted_heat_consent_count: number;
  terms_versions: LegalDocumentVersionSummary[];
  privacy_versions: LegalDocumentVersionSummary[];
  recent_agreements: Array<{
    id: number;
    user_id: number;
    display_name: string;
    terms_version: string;
    privacy_version: string;
    accepted_at: string;
    acceptance_method: string;
    client_platform: string;
  }>;
}

export interface AccountActivityResponse {
  authenticated: boolean;
  csrf_token?: string;
  user?: UserAccountSnapshot;
  legal_versions?: {
    terms: LegalDocumentVersionSummary | null;
    privacy: LegalDocumentVersionSummary | null;
  };
  legal_compliance?: UserLegalComplianceSnapshot | null;
  safety_status: SafetyStatus;
  beta_access_config?: BetaAccessConfig;
  available_egc_catalog: AvailableEgcVoucherOption[];
  requester_requests?: ReconRequestRecord[];
  unlocked_clips?: UnlockedClipRecord[];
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

export type DirectionsTravelMode = 'walking' | 'driving' | 'motorcycle';

export interface RouteManeuverStep {
  instruction: string;
  distance_meters: number;
  duration_seconds: number;
  latitude: number;
  longitude: number;
}

export interface DirectionsRouteResponse {
  route_available: boolean;
  provider: 'valhalla_osm' | 'mapbox' | 'fallback_direct';
  fallback_reason?: 'route_exceeds_free_distance_limit' | 'monthly_cap_reached' | 'provider_unavailable';
  travel_mode: DirectionsTravelMode;
  distance_meters: number;
  duration_seconds: number;
  geometry_lat_lng: Array<[number, number]>;
  first_step_instruction: string;
  turn_by_turn_steps: RouteManeuverStep[];
  monthly_quota_remaining: number;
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

export interface AdminOverviewMetrics {
  total_users: number;
  active_scouts_on_duty: number;
  suspended_users: number;
  admin_users: number;
  total_requests: number;
  open_requests: number;
  in_progress_requests: number;
  submitted_requests: number;
  approved_requests: number;
  disputed_requests: number;
  unsafe_cancelled_requests: number;
  expired_requests: number;
  approval_rate_percent: number;
  approved_topup_php_revenue: number;
  pending_topup_count: number;
  pending_spot_suggestion_count: number;
  pending_load_redemption_count: number;
  pending_beta_access_request_count?: number;
  total_passes_in_circulation: number;
  total_reward_points_in_circulation: number;
  available_voucher_count: number;
  claimed_voucher_count: number;
  active_poi_count: number;
  guard_flagged_poi_count: number;
  ai_restricted_zone_count: number;
  ai_private_zone_count: number;
  ai_public_zone_count: number;
  error_logs_24h: number;
  warning_logs_24h: number;
  total_logs_count: number;
  sqlite_file_size_kb: number;
}

export interface AdminDailyRequestPoint {
  iso_date: string;
  date_label: string;
  total_count: number;
  approved_count: number;
  flagged_count: number;
}

export interface AdminRequestTagBreakdownItem {
  tag_key: string;
  tag_label: string;
  count: number;
}

export interface AdminUnsafeCancelReportRow {
  recon_request_id: number;
  recon_tag: string;
  dispute_reason: string | null;
  resolved_at: string | null;
  created_at: string;
  location_name: string;
  district_label: string;
  scout_name: string | null;
}

export interface AdminSystemLogRow {
  log_id: number;
  severity: 'error' | 'warning' | 'info';
  source_component: string;
  event_summary: string;
  detail_context: string | null;
  actor_user_id: number | null;
  client_ip_address: string | null;
  created_at: string;
  actor_display_name: string | null;
  actor_credential: string | null;
}

export interface AdminUserDirectoryRow {
  user_id: number;
  mobile_number: string;
  display_name: string;
  check_pass_balance: number;
  earned_reward_points: number;
  total_approved_clips: number;
  dispute_count_last_30_days: number;
  is_scout_on_duty: number;
  is_account_suspended: number;
  is_admin: number;
  created_at: string;
}

export interface AdminPointOfInterestRow {
  point_of_interest_id: number;
  location_name: string;
  district_label: string;
  latitude: number;
  longitude: number;
  allowed_radius_meters: number;
  guard_cancellation_count: number;
  is_active: number;
}

export interface AdminAiRestrictedZoneRow {
  coordinate_cell_key: string;
  zone_kind: 'public' | 'restricted' | 'private';
  zone_label: string;
  district_label: string;
  reason_text: string;
  latitude: number;
  longitude: number;
  verified_by: string;
  cached_at: string;
}

export interface AdminDashboardResponse {
  generated_at: string;
  overview_metrics: AdminOverviewMetrics;
  daily_request_series: AdminDailyRequestPoint[];
  request_tag_breakdown: AdminRequestTagBreakdownItem[];
  reports_and_queues: {
    disputed_clips: DisputedClipAdminItem[];
    unsafe_cancelled_reports: AdminUnsafeCancelReportRow[];
    pending_pass_topups: PendingTopupAdminItem[];
    pending_spot_suggestions: PendingSpotSuggestionAdminItem[];
    pending_load_redemptions: PendingLoadAdminItem[];
    beta_access_requests?: BetaAccessRequestAdminRow[];
  };
  beta_apk_config?: AdminBetaApkConfig;
  recent_system_logs: AdminSystemLogRow[];
  users_directory: AdminUserDirectoryRow[];
  points_of_interest_directory: AdminPointOfInterestRow[];
  ai_restricted_zones: AdminAiRestrictedZoneRow[];
  safety_status: SafetyStatus;
  legal_compliance_overview?: AdminLegalComplianceOverview;
}
