let active_session_csrf_token = '';
function capture_csrf_token_from_payload(payload) {
    if (payload && typeof payload === 'object' && 'csrf_token' in payload) {
        const candidate_token = payload.csrf_token;
        if (typeof candidate_token === 'string' && candidate_token.trim() !== '') {
            active_session_csrf_token = candidate_token.trim();
        }
    }
}
function build_post_security_headers(include_json_content_type) {
    const headers = {};
    if (include_json_content_type) {
        headers['Content-Type'] = 'application/json';
    }
    if (active_session_csrf_token !== '') {
        headers['X-PCPH-CSRF-Token'] = active_session_csrf_token;
    }
    return headers;
}
async function send_typed_json_request(endpoint_url, http_method = 'GET', request_body) {
    const fetch_options = {
        method: http_method,
        credentials: 'same-origin',
        headers: http_method === 'POST' ? build_post_security_headers(true) : {},
    };
    if (request_body !== undefined) {
        fetch_options.body = JSON.stringify(request_body);
    }
    else if (http_method === 'POST') {
        fetch_options.body = '{}';
    }
    const http_response = await fetch(endpoint_url, fetch_options);
    const parsed_body = await http_response
        .json()
        .catch(() => ({ error: 'Server returned an unreadable response.' }));
    capture_csrf_token_from_payload(parsed_body);
    if (!http_response.ok) {
        throw new Error(typeof parsed_body.error === 'string' ? parsed_body.error : 'Request failed.');
    }
    return parsed_body;
}
export function fetch_approved_points_of_interest() {
    return send_typed_json_request('/api/list_active_points_of_interest.php');
}
export function fetch_current_account_and_activity() {
    return send_typed_json_request('/api/get_current_user_account_and_activity.php');
}
export function submit_authentication_request(payload) {
    return send_typed_json_request('/api/register_or_login_user_account.php', 'POST', payload);
}
export async function resolve_and_validate_custom_pin(latitude, longitude, abort_signal) {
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
        return parsed_body;
    }
    if (http_response.status === 429 || http_response.status === 503 || http_response.status === 401) {
        throw new Error(typeof parsed_body.error === 'string'
            ? parsed_body.error
            : http_response.status === 429
                ? 'Too many map pin checks. Please wait a moment.'
                : 'Location safety verifier is temporarily unavailable.');
    }
    return {
        allowed: false,
        error: typeof parsed_body.error === 'string' ? parsed_body.error : 'That location is restricted.',
        restricted_zone_kind: parsed_body.restricted_zone_kind === 'private' ? 'private' : 'restricted',
        restricted_zone_label: typeof parsed_body.restricted_zone_label === 'string' ? parsed_body.restricted_zone_label : null,
        restricted_zone_bounds: Array.isArray(parsed_body.restricted_zone_bounds) && parsed_body.restricted_zone_bounds.length === 4
            ? parsed_body.restricted_zone_bounds
            : null,
        verified_by: typeof parsed_body.verified_by === 'string' ? parsed_body.verified_by : undefined,
    };
}
export function create_live_recon_request(payload) {
    return send_typed_json_request('/api/create_recon_request.php', 'POST', payload);
}
export function poll_nearby_open_recon_requests(payload) {
    return send_typed_json_request('/api/poll_nearby_open_recon_requests.php', 'POST', payload);
}
export function claim_open_recon_request(payload) {
    return send_typed_json_request('/api/claim_open_recon_request.php', 'POST', payload);
}
export function start_live_recording_session(recon_request_id) {
    return send_typed_json_request('/api/start_live_recording_session.php', 'POST', {
        recon_request_id,
    });
}
export async function upload_live_recon_video(form_payload) {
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
    return parsed_body;
}
export function report_unsafe_or_guard_cancellation(recon_request_id) {
    return send_typed_json_request('/api/report_unsafe_or_guard_block.php', 'POST', {
        recon_request_id,
    });
}
export function submit_clip_approval_or_dispute(payload) {
    return send_typed_json_request('/api/approve_or_dispute_recon_video.php', 'POST', payload);
}
export function redeem_scout_points_for_reward(payload) {
    return send_typed_json_request('/api/redeem_scout_points_for_voucher.php', 'POST', payload);
}
export function run_admin_operation(payload) {
    return send_typed_json_request('/api/admin_manage_safety_and_fulfillment.php', 'POST', payload);
}
export function fetch_admin_dashboard_overview_and_logs() {
    return send_typed_json_request('/api/get_admin_dashboard_overview_and_logs.php');
}
export function update_user_profile_or_password(payload) {
    return send_typed_json_request('/api/update_user_profile_and_password.php', 'POST', payload);
}
export function submit_gcash_pass_bundle_topup(payload) {
    return send_typed_json_request('/api/submit_gcash_pass_bundle_topup.php', 'POST', payload);
}
export function submit_community_outdoor_spot_suggestion(payload) {
    return send_typed_json_request('/api/submit_community_outdoor_spot_suggestion.php', 'POST', payload);
}
