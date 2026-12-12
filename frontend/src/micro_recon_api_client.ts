import type {
  AccountActivityResponse,
  ActiveScoutHeatZoneCell,
  AdminDashboardResponse,
  ApprovedPointOfInterest,
  CustomPinValidationResult,
  DirectionsRouteResponse,
  DirectionsTravelMode,
  DisputeReason,
  GuestLiveSightingPreview,
  NearbyOpenReconRequest,
  ReconTag,
  RestrictedZoneBox,
  SharedSightingPreviewResponse,
  UnlockFreshClipResponse,
  UploadVideoResponse,
} from './micro_recon_api_types.js';

export class ApiHttpRequestError extends Error {
  readonly status_code: number;

  constructor(message: string, status_code: number) {
    super(message);
    this.name = 'ApiHttpRequestError';
    this.status_code = status_code;
  }
}

let active_session_csrf_token = '';

function capture_csrf_token_from_payload(payload: unknown): void {
  if (payload && typeof payload === 'object' && 'csrf_token' in payload) {
    const candidate_token = (payload as { csrf_token?: unknown }).csrf_token;
    if (typeof candidate_token === 'string' && candidate_token.trim() !== '') {
      active_session_csrf_token = candidate_token.trim();
    }
  }
}

function build_post_security_headers(include_json_content_type: boolean): Record<string, string> {
  const headers: Record<string, string> = {};
  if (include_json_content_type) {
    headers['Content-Type'] = 'application/json';
  }
  if (active_session_csrf_token !== '') {
    headers['X-PCPH-CSRF-Token'] = active_session_csrf_token;
  }
  return headers;
}

async function send_typed_json_request<ResponseShape>(
  endpoint_url: string,
  http_method: 'GET' | 'POST' = 'GET',
  request_body?: Record<string, unknown>
): Promise<ResponseShape> {
  const fetch_options: RequestInit = {
    method: http_method,
    credentials: 'same-origin',
    headers: http_method === 'POST' ? build_post_security_headers(true) : {},
  };

  if (request_body !== undefined) {
    fetch_options.body = JSON.stringify(request_body);
  } else if (http_method === 'POST') {
    fetch_options.body = '{}';
  }

  const http_response = await fetch(endpoint_url, fetch_options);
  const parsed_body = await http_response
    .json()
    .catch(() => ({ error: 'Server returned an unreadable response.' }));

  capture_csrf_token_from_payload(parsed_body);

  if (!http_response.ok) {
    throw new ApiHttpRequestError(
      typeof parsed_body.error === 'string' ? parsed_body.error : 'Request failed.',
      http_response.status
    );
  }

  return parsed_body as ResponseShape;
}

export function fetch_approved_points_of_interest(): Promise<{
  points_of_interest: ApprovedPointOfInterest[];
  restricted_zones?: RestrictedZoneBox[];
  guest_live_sightings?: GuestLiveSightingPreview[];
  active_scout_heat_zones?: ActiveScoutHeatZoneCell[];
  mapbox_access_token?: string;
}> {
  return send_typed_json_request('/api/list_active_points_of_interest.php');
}

export function fetch_current_account_and_activity(): Promise<AccountActivityResponse> {
  return send_typed_json_request('/api/get_current_user_account_and_activity.php');
}

export function submit_authentication_request(payload: {
  action: 'login' | 'register' | 'logout';
  display_name?: string;
  mobile_number?: string;
  password?: string;
  device_fingerprint?: string;
  terms_accepted?: boolean;
  privacy_acknowledged?: boolean;
  terms_version_id?: number;
  privacy_version_id?: number;
  optional_consents?: Record<string, boolean>;
}): Promise<Record<string, unknown>> {
  return send_typed_json_request('/api/register_or_login_user_account.php', 'POST', payload);
}

export function submit_legal_document_acceptance(payload: {
  terms_accepted: boolean;
  privacy_acknowledged: boolean;
  terms_version_id?: number;
  privacy_version_id?: number;
}): Promise<Record<string, unknown>> {
  return send_typed_json_request('/api/legal_documents_and_consent.php', 'POST', {
    action: 'accept_updated_legal',
    ...payload,
  });
}

export function submit_optional_consent_change(
  consent_type: string,
  consent_granted: boolean
): Promise<Record<string, unknown>> {
  return send_typed_json_request('/api/legal_documents_and_consent.php', 'POST', {
    action: 'update_consent',
    consent_type,
    consent_granted,
  });
}

export async function resolve_and_validate_custom_pin(
  latitude: number,
  longitude: number,
  abort_signal?: AbortSignal
): Promise<CustomPinValidationResult> {
  const http_response = await fetch('/api/resolve_and_validate_custom_pin.php', {
    method: 'POST',
    credentials: 'same-origin',
    headers: build_post_security_headers(true),
    body: JSON.stringify({ latitude, longitude }),
    signal: abort_signal,
  });
  const parsed_body = await http_response
    .json()
    .catch(() => ({ allowed: false, error: 'Could not verify that map location.' }));

  if (http_response.ok && parsed_body.allowed === true) {
    return parsed_body as CustomPinValidationResult;
  }

  if (http_response.status === 429 || http_response.status === 503 || http_response.status === 401) {
    throw new Error(
      typeof parsed_body.error === 'string'
        ? parsed_body.error
        : http_response.status === 429
        ? 'Too many map pin checks. Please wait a moment.'
        : 'Location safety verifier is temporarily unavailable.'
    );
  }

  return {
    allowed: false,
    error: typeof parsed_body.error === 'string' ? parsed_body.error : 'That location is restricted.',
    restricted_zone_kind: parsed_body.restricted_zone_kind === 'private' ? 'private' : 'restricted',
    restricted_zone_label: typeof parsed_body.restricted_zone_label === 'string' ? parsed_body.restricted_zone_label : null,
    restricted_zone_bounds:
      Array.isArray(parsed_body.restricted_zone_bounds) && parsed_body.restricted_zone_bounds.length === 4
        ? (parsed_body.restricted_zone_bounds as [number, number, number, number])
        : null,
    verified_by: typeof parsed_body.verified_by === 'string' ? parsed_body.verified_by : undefined,
  };
}

export function create_live_recon_request(payload: {
  point_of_interest_id?: number;
  custom_latitude?: number;
  custom_longitude?: number;
  recon_tag: ReconTag;
  requester_note?: string;
}): Promise<{
  status: string;
  recon_request_id: number;
  point_of_interest_id: number;
  location_name: string;
  recon_tag: ReconTag;
  requester_note: string | null;
  request_expires_at: string;
}> {
  return send_typed_json_request('/api/create_recon_request.php', 'POST', payload);
}

export function poll_nearby_open_recon_requests(payload: {
  is_scout_on_duty: boolean;
  scout_latitude?: number;
  scout_longitude?: number;
}): Promise<{
  is_scout_on_duty: boolean;
  is_national_admin_radar?: boolean;
  nearby_open_requests: NearbyOpenReconRequest[];
  own_nearby_request_count?: number;
}> {
  return send_typed_json_request('/api/poll_nearby_open_recon_requests.php', 'POST', payload);
}

export function claim_open_recon_request(payload: {
  recon_request_id: number;
  scout_latitude?: number;
  scout_longitude?: number;
  gps_accuracy_meters?: number;
}): Promise<{
  status: string;
  recon_request_id: number;
  location_name: string;
  exterior_vantage_note: string;
  claim_expires_at: string;
}> {
  return send_typed_json_request('/api/claim_open_recon_request.php', 'POST', payload);
}

export function start_live_recording_session(recon_request_id: number): Promise<{
  recording_session_token: string;
  recording_token_expires_at: string;
}> {
  return send_typed_json_request('/api/start_live_recording_session.php', 'POST', {
    recon_request_id,
  });
}

export async function upload_live_recon_video(form_payload: FormData): Promise<UploadVideoResponse> {
  const http_response = await fetch('/api/upload_and_blur_recon_video.php', {
    method: 'POST',
    credentials: 'same-origin',
    headers: build_post_security_headers(false),
    body: form_payload,
  });

  const parsed_body = await http_response
    .json()
    .catch(() => ({ error: 'Video privacy server returned an unexpected response.' }));

  if (!http_response.ok) {
    throw new Error(typeof parsed_body.error === 'string' ? parsed_body.error : 'Clip rejected by privacy filter.');
  }

  return parsed_body as UploadVideoResponse;
}

export function report_unsafe_or_guard_cancellation(recon_request_id: number): Promise<{
  status: string;
  message: string;
}> {
  return send_typed_json_request('/api/report_unsafe_or_guard_block.php', 'POST', {
    recon_request_id,
  });
}

export function submit_clip_approval_or_dispute(payload: {
  recon_request_id: number;
  decision: 'approve' | 'dispute';
  dispute_reason?: DisputeReason;
}): Promise<{ status: string; message: string }> {
  return send_typed_json_request('/api/approve_or_dispute_recon_video.php', 'POST', payload);
}

export function redeem_scout_points_for_reward(payload: {
  redemption_type: 'prepaid_mobile_load' | 'merchant_egc_voucher';
  reward_label: string;
  recipient_mobile_number: string;
}): Promise<{
  status: string;
  redemption_id: number;
  reward_label: string;
  point_cost: number;
  voucher_code?: string;
  message: string;
}> {
  return send_typed_json_request('/api/redeem_scout_points_for_voucher.php', 'POST', payload);
}

export function run_admin_operation(
  payload: Record<string, unknown>
): Promise<Record<string, unknown>> {
  return send_typed_json_request('/api/admin_manage_safety_and_fulfillment.php', 'POST', payload);
}

export function fetch_admin_dashboard_overview_and_logs(): Promise<AdminDashboardResponse> {
  return send_typed_json_request('/api/get_admin_dashboard_overview_and_logs.php');
}

export function update_user_profile_or_password(payload: {
  action: 'update_display_name' | 'change_password' | 'update_heat_presence_preference';
  display_name?: string;
  current_password?: string;
  new_password?: string;
  share_coarse_heat_presence?: boolean;
}): Promise<{ status: string; message: string; display_name?: string; share_coarse_heat_presence?: boolean }> {
  return send_typed_json_request('/api/update_user_profile_and_password.php', 'POST', payload);
}

export function convert_scout_points_to_check_passes(pass_count: number): Promise<{
  status: string;
  passes_added: number;
  points_spent: number;
  check_pass_balance: number;
  earned_reward_points: number;
  message: string;
}> {
  return send_typed_json_request('/api/convert_scout_points_to_check_passes.php', 'POST', {
    pass_count,
  });
}

export function fetch_shared_sighting_preview(sighting_id: number): Promise<SharedSightingPreviewResponse> {
  return send_typed_json_request(
    `/api/get_shared_sighting_preview.php?sighting_id=${encodeURIComponent(String(sighting_id))}`
  );
}

export function unlock_fresh_recon_clip(recon_request_id: number): Promise<UnlockFreshClipResponse> {
  return send_typed_json_request('/api/unlock_fresh_recon_clip.php', 'POST', {
    recon_request_id,
  });
}

export function submit_gcash_pass_bundle_topup(payload: {
  bundle_key: 'starter_4' | 'commuter_10';
  gcash_reference_number: string;
}): Promise<{ status: string; topup_id: number; message: string }> {
  return send_typed_json_request('/api/submit_gcash_pass_bundle_topup.php', 'POST', payload);
}

export function submit_community_outdoor_spot_suggestion(payload: {
  location_name: string;
  district_label: string;
  exterior_vantage_note: string;
  latitude: number;
  longitude: number;
}): Promise<{ status: string; suggestion_id: number; message: string }> {
  return send_typed_json_request('/api/submit_community_outdoor_spot_suggestion.php', 'POST', payload);
}

export function fetch_capped_directions_route(payload: {
  origin_latitude: number;
  origin_longitude: number;
  destination_latitude: number;
  destination_longitude: number;
  travel_mode: DirectionsTravelMode;
}): Promise<DirectionsRouteResponse> {
  return send_typed_json_request('/api/get_capped_directions_route.php', 'POST', payload);
}

export function submit_beta_access_request(payload: {
  requester_name: string;
  mobile_number: string;
  email_address: string;
  request_note?: string;
  privacy_consent_accepted: boolean;
}): Promise<{ status: string; request_id: number; message: string }> {
  return send_typed_json_request('/api/submit_beta_access_request.php', 'POST', payload);
}
