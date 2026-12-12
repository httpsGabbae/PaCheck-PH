<?php
declare(strict_types=1);

/**
 * Verifies Priority 2–5 end-to-end backend features:
 * - System health + API v1.1 header + hosted Privacy/Terms/Delete pages
 * - Open request cancellation & atomic Check Pass refund + lifecycle timeline
 * - Saved locations CRUD + configurable Scout radar radius (200m / 500m / 1000m)
 * - Multiple viewing angles (independent Scout enforcement)
 * - Restricted-area appeal submission & human admin review
 * - Admin coverage gap analytics, transaction reconciliation, live ops overview
 * - Street coverage heatmap, condition trends, and two-spot comparison
 * - Moderated community & accessibility street updates + PII safety filter + admin moderation
 * - External weather context graceful contract
 */

$base_url = rtrim($argv[1] ?? 'http://127.0.0.1:8080', '/');

function p25_api_call(
    string $method,
    string $url,
    ?array $json_body = null,
    ?string $bearer_token = null
): array {
    $curl = curl_init($url);
    $headers = ['Accept: application/json'];
    if ($bearer_token !== null) {
        $headers[] = 'Authorization: Bearer ' . $bearer_token;
    }
    if ($json_body !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($json_body));
    }
    $response_headers = [];
    curl_setopt($curl, CURLOPT_CUSTOMREQUEST, $method);
    curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($curl, CURLOPT_TIMEOUT, 15);
    curl_setopt($curl, CURLOPT_HEADERFUNCTION, static function ($ch, string $header_line) use (&$response_headers): int {
        $parts = explode(':', $header_line, 2);
        if (count($parts) === 2) {
            $response_headers[strtolower(trim($parts[0]))] = trim($parts[1]);
        }
        return strlen($header_line);
    });
    $raw_response = curl_exec($curl);
    $status_code = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);

    return [
        'status' => $status_code,
        'headers' => $response_headers,
        'raw' => is_string($raw_response) ? $raw_response : '',
        'body' => is_string($raw_response) ? (json_decode($raw_response, true) ?? []) : [],
    ];
}

function assert_p25(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

echo "Running Priority 2–5 full platform verification against {$base_url}...\n";

// 1. Hosted legal pages & System Health API + API version header
foreach (['/privacy.html', '/terms.html', '/delete-account.html'] as $legal_path) {
    $page = p25_api_call('GET', "{$base_url}{$legal_path}");
    assert_p25($page['status'] === 200 && strlen($page['raw']) > 200, "Hosted legal page {$legal_path} must return HTTP 200.");
}

$health_public = p25_api_call('GET', "{$base_url}/api/system_health.php");
assert_p25($health_public['status'] === 200 && ($health_public['body']['status'] ?? '') === 'ok', 'Public system_health.php must return 200 ok.');
assert_p25(($health_public['headers']['x-pcph-api-version'] ?? '') === '1.1', 'X-PCPH-API-Version: 1.1 header must be present.');
assert_p25(!isset($health_public['body']['admin_diagnostics']), 'Public health must not expose admin_diagnostics.');

// 2. Register requester + scout + sign in admin (Bearer)
$rand_a = str_pad((string)random_int(1000000, 9999999), 7, '0', STR_PAD_LEFT);
$rand_b = str_pad((string)random_int(1000000, 9999999), 7, '0', STR_PAD_LEFT);
$req_mobile = '0993' . $rand_a;
$scout_mobile = '0994' . $rand_b;

$req_auth = p25_api_call('POST', "{$base_url}/api/register_or_login_user_account.php", [
    'action' => 'register',
    'mobile_number' => $req_mobile,
    'password' => 'PassWord2026!',
    'display_name' => 'Phase25 Requester',
    'client_type' => 'android_mobile',
    'terms_accepted' => true,
    'privacy_acknowledged' => true,
]);
assert_p25($req_auth['status'] === 201, 'Requester registration should succeed.');
$req_token = (string)$req_auth['body']['mobile_tokens']['access_token'];

$scout_auth = p25_api_call('POST', "{$base_url}/api/register_or_login_user_account.php", [
    'action' => 'register',
    'mobile_number' => $scout_mobile,
    'password' => 'ScoutPass2026!',
    'display_name' => 'Phase25 Scout',
    'client_type' => 'android_mobile',
    'terms_accepted' => true,
    'privacy_acknowledged' => true,
]);
assert_p25($scout_auth['status'] === 201, 'Scout registration should succeed.');
$scout_token = (string)$scout_auth['body']['mobile_tokens']['access_token'];

$admin_auth = p25_api_call('POST', "{$base_url}/api/register_or_login_user_account.php", [
    'action' => 'login',
    'mobile_number' => 'admin',
    'password' => 'Admin123',
    'client_type' => 'android_mobile',
]);
assert_p25($admin_auth['status'] === 200, 'Local admin Bearer login should succeed.');
$admin_token = (string)$admin_auth['body']['mobile_tokens']['access_token'];

$health_admin = p25_api_call('GET', "{$base_url}/api/system_health.php", null, $admin_token);
assert_p25(isset($health_admin['body']['admin_diagnostics']['database_size_bytes']), 'Admin system_health must include diagnostics.');

// 3. Saved locations CRUD & Scout radius settings (seed 2 public spots on a clean DB if fewer than 2 exist)
$pois_resp = p25_api_call('GET', "{$base_url}/api/list_active_points_of_interest.php", null, $req_token);
$pois = $pois_resp['body']['points_of_interest'] ?? [];
if (count($pois) < 2) {
    $starter_public_spots = [
        [
            'location_name' => 'EDSA Shaw Public Sidewalk ' . bin2hex(random_bytes(2)),
            'district_label' => 'Mandaluyong',
            'exterior_vantage_note' => 'Film the public EDSA Shaw sidewalk commuter lane from outside.',
            'latitude' => 14.5815,
            'longitude' => 121.0537,
            'allowed_radius_meters' => 200,
        ],
        [
            'location_name' => 'Fuente Osmena Public Circle ' . bin2hex(random_bytes(2)),
            'district_label' => 'Cebu City',
            'exterior_vantage_note' => 'Film the public sidewalk traffic around Fuente Osmena Circle.',
            'latitude' => 10.3099,
            'longitude' => 123.8931,
            'allowed_radius_meters' => 200,
        ],
    ];
    foreach ($starter_public_spots as $spot) {
        if (count($pois) >= 2) {
            break;
        }
        $seed_resp = p25_api_call('POST', "{$base_url}/api/admin_manage_safety_and_fulfillment.php", array_merge(['action' => 'add_point_of_interest'], $spot), $admin_token);
        assert_p25($seed_resp['status'] === 201, 'Admin seeding public POI on clean DB must succeed.');
        $pois_resp = p25_api_call('GET', "{$base_url}/api/list_active_points_of_interest.php", null, $req_token);
        $pois = $pois_resp['body']['points_of_interest'] ?? [];
    }
}
assert_p25(count($pois) >= 2, 'At least 2 seeded POIs required for comparison & saved location tests.');
$poi_one = $pois[0];
$poi_two = $pois[1];

$bad_saved_coords = p25_api_call('POST', "{$base_url}/api/manage_saved_locations.php", [
    'action' => 'save',
    'label' => 'Invalid Far Pin',
    'district_label' => 'Outside PH',
    'latitude' => 88.5,
    'longitude' => 170.2,
], $req_token);
assert_p25($bad_saved_coords['status'] === 422, 'Saving coordinates outside Philippine bounds must return 422.');

$save_loc = p25_api_call('POST', "{$base_url}/api/manage_saved_locations.php", [
    'action' => 'save',
    'label' => $poi_one['location_name'],
    'district_label' => $poi_one['district_label'],
    'latitude' => $poi_one['latitude'],
    'longitude' => $poi_one['longitude'],
    'point_of_interest_id' => $poi_one['point_of_interest_id'],
], $req_token);
assert_p25($save_loc['status'] === 201 && count($save_loc['body']['saved_locations'] ?? []) === 1, 'Saving favorite location must succeed.');
$saved_id = (int)$save_loc['body']['saved_location_id'];

$del_loc = p25_api_call('POST', "{$base_url}/api/manage_saved_locations.php", [
    'action' => 'delete',
    'saved_location_id' => $saved_id,
], $req_token);
assert_p25($del_loc['status'] === 200 && count($del_loc['body']['saved_locations'] ?? []) === 0, 'Deleting favorite location must succeed.');

$bad_radius = p25_api_call('POST', "{$base_url}/api/update_user_profile_and_password.php", [
    'action' => 'update_scout_radius',
    'preferred_scout_radius_meters' => 777,
], $scout_token);
assert_p25($bad_radius['status'] === 422, 'Unsupported scout radius must be rejected with 422.');

$ok_radius = p25_api_call('POST', "{$base_url}/api/update_user_profile_and_password.php", [
    'action' => 'update_scout_radius',
    'preferred_scout_radius_meters' => 1000,
], $scout_token);
assert_p25($ok_radius['status'] === 200 && (int)($ok_radius['body']['preferred_scout_radius_meters'] ?? 0) === 1000, 'Valid 1000m scout radius must persist.');

// 4. Create open request -> Cancel open request -> verify atomic pass refund + timeline + reputation
$req_create = p25_api_call('POST', "{$base_url}/api/create_recon_request.php", [
    'point_of_interest_id' => $poi_one['point_of_interest_id'],
    'recon_tag' => 'road_traffic',
    'requester_note' => 'Checking corner road flow',
], $req_token);
assert_p25($req_create['status'] === 201, 'Open check creation should return 201.');
$open_req_id = (int)$req_create['body']['recon_request_id'];

$cancel_req = p25_api_call('POST', "{$base_url}/api/cancel_open_recon_request.php", [
    'recon_request_id' => $open_req_id,
], $req_token);
assert_p25($cancel_req['status'] === 200 && (int)($cancel_req['body']['refunded_passes'] ?? 0) === 1, 'Cancelling open check must refund 1 Check Pass.');

$acct_after_cancel = p25_api_call('GET', "{$base_url}/api/get_current_user_account_and_activity.php", null, $req_token);
assert_p25((int)($acct_after_cancel['body']['user']['check_pass_balance'] ?? 0) === 3, 'Cancelled check must restore pass balance to 3.');
assert_p25(!empty($acct_after_cancel['body']['prepaid_load_catalog']), 'Account endpoint must return authoritative prepaid_load_catalog.');
assert_p25(!empty($acct_after_cancel['body']['scout_reputation']['tier_label']), 'Account endpoint must return scout_reputation.');
assert_p25(!empty($acct_after_cancel['body']['requester_requests'][0]['lifecycle_timeline']), 'Requester check must include real lifecycle_timeline.');

// 5. Strict Mode Mutual Exclusion (HTTP 409 rules) + Multiple Viewing Angles (independent Scout enforcement)
$parent_req = p25_api_call('POST', "{$base_url}/api/create_recon_request.php", [
    'point_of_interest_id' => $poi_two['point_of_interest_id'],
    'recon_tag' => 'crowd_density',
    'requester_note' => 'First angle check',
], $req_token);
assert_p25($parent_req['status'] === 201, 'Parent check creation should succeed.');
$parent_id = (int)$parent_req['body']['recon_request_id'];

// Rule 1: Off-duty non-admin Scout MUST be blocked (409) from claiming.
$off_duty_claim = p25_api_call('POST', "{$base_url}/api/claim_open_recon_request.php", [
    'recon_request_id' => $parent_id,
    'scout_latitude' => $poi_two['latitude'],
    'scout_longitude' => $poi_two['longitude'],
    'gps_accuracy_meters' => 15,
], $scout_token);
assert_p25(
    $off_duty_claim['status'] === 409 && str_contains((string)($off_duty_claim['body']['error'] ?? ''), 'Scout Mode'),
    'Off-duty Scout must be blocked (409) from claiming a check (got ' . $off_duty_claim['status'] . ').'
);

// Turn Scout Duty ON so Scout can claim and verify user.is_scout_on_duty === true.
$scout_on_duty = p25_api_call('POST', "{$base_url}/api/poll_nearby_open_recon_requests.php", [
    'is_scout_on_duty' => true,
    'scout_latitude' => $poi_two['latitude'],
    'scout_longitude' => $poi_two['longitude'],
], $scout_token);
assert_p25(
    $scout_on_duty['status'] === 200 && ($scout_on_duty['body']['is_scout_on_duty'] ?? false) === true,
    'Scout switching On Duty must return 200 with is_scout_on_duty=true.'
);

$scout_account_on = p25_api_call('GET', "{$base_url}/api/get_current_user_account_and_activity.php", null, $scout_token);
assert_p25(
    ($scout_account_on['body']['user']['is_scout_on_duty'] ?? false) === true,
    'Account endpoint must report user.is_scout_on_duty=true while Scout Mode is active.'
);

// Rule 2: On-duty Scout MUST be blocked (409) from creating a new street check request.
$on_duty_request = p25_api_call('POST', "{$base_url}/api/create_recon_request.php", [
    'point_of_interest_id' => $poi_one['point_of_interest_id'],
    'recon_tag' => 'road_traffic',
    'requester_note' => 'Should fail while in Scout Mode',
], $scout_token);
assert_p25(
    $on_duty_request['status'] === 409 && str_contains((string)($on_duty_request['body']['error'] ?? ''), 'Requester Mode'),
    'On-duty Scout must be blocked (409) from sending a new street check (got ' . $on_duty_request['status'] . ').'
);

$claim_parent = p25_api_call('POST', "{$base_url}/api/claim_open_recon_request.php", [
    'recon_request_id' => $parent_id,
    'scout_latitude' => $poi_two['latitude'],
    'scout_longitude' => $poi_two['longitude'],
    'gps_accuracy_meters' => 15,
], $scout_token);
assert_p25($claim_parent['status'] === 200, 'On-duty Scout should claim parent request.');

// Rule 3: Scout holding an active claimed check MUST be blocked (409) from turning Off Duty.
$off_duty_while_claimed = p25_api_call('POST', "{$base_url}/api/poll_nearby_open_recon_requests.php", [
    'is_scout_on_duty' => false,
], $scout_token);
assert_p25(
    $off_duty_while_claimed['status'] === 409 && str_contains((string)($off_duty_while_claimed['body']['error'] ?? ''), 'withdraw'),
    'Turning Off Duty while holding an active claimed assignment must return 409 (got ' . $off_duty_while_claimed['status'] . ').'
);

$second_angle_req = p25_api_call('POST', "{$base_url}/api/create_recon_request.php", [
    'parent_request_id' => $parent_id,
    'recon_tag' => 'crowd_density',
    'requester_note' => 'Second independent angle',
], $req_token);
assert_p25($second_angle_req['status'] === 201 && (int)($second_angle_req['body']['parent_request_id'] ?? 0) === $parent_id, 'Companion second-angle request must link parent_request_id.');
$second_angle_id = (int)$second_angle_req['body']['recon_request_id'];

$same_scout_second_claim = p25_api_call('POST', "{$base_url}/api/claim_open_recon_request.php", [
    'recon_request_id' => $second_angle_id,
    'scout_latitude' => $poi_two['latitude'],
    'scout_longitude' => $poi_two['longitude'],
    'gps_accuracy_meters' => 15,
], $scout_token);
assert_p25($same_scout_second_claim['status'] === 403, 'Same Scout must be blocked (403) from claiming companion second viewing angle.');

// Safely withdraw parent claim, then verify turning Off Duty NOW succeeds (200) and flips user.is_scout_on_duty=false.
$withdraw_parent = p25_api_call('POST', "{$base_url}/api/report_unsafe_or_guard_block.php", [
    'recon_request_id' => $parent_id,
    'reason' => 'personal_emergency',
], $scout_token);
assert_p25($withdraw_parent['status'] === 200, 'Safe withdrawal of claimed parent request must succeed.');

$off_duty_after_withdraw = p25_api_call('POST', "{$base_url}/api/poll_nearby_open_recon_requests.php", [
    'is_scout_on_duty' => false,
], $scout_token);
assert_p25(
    $off_duty_after_withdraw['status'] === 200 && ($off_duty_after_withdraw['body']['is_scout_on_duty'] ?? true) === false,
    'Turning Off Duty must succeed (200) after safely withdrawing active claimed check.'
);

$scout_account_off = p25_api_call('GET', "{$base_url}/api/get_current_user_account_and_activity.php", null, $scout_token);
assert_p25(
    ($scout_account_off['body']['user']['is_scout_on_duty'] ?? true) === false,
    'Account endpoint must report user.is_scout_on_duty=false after switching back to Requester Mode.'
);

// Clean up open second angle via cancel
p25_api_call('POST', "{$base_url}/api/cancel_open_recon_request.php", ['recon_request_id' => $second_angle_id], $req_token);

// 6. Restricted Area Appeal (>120 combined chars) + Admin Dashboard Coverage Gaps / Reconciliation / Appeal Review
$appeal_create = p25_api_call('POST', "{$base_url}/api/restricted_area_appeals.php", [
    'latitude' => 14.5551,
    'longitude' => 121.0252,
    'location_label' => 'Ayala Avenue Public Pedestrian Sidewalk Corner',
    'current_classification' => 'uncertain',
    'requester_explanation' => 'This is a wide public pedestrian sidewalk along Ayala Avenue right beside the public crosswalk and bus loading bay outside any private compound.',
], $req_token);
assert_p25($appeal_create['status'] === 201, 'Restricted-area appeal submission (>120 combined chars) should succeed.');
$appeal_id = (int)$appeal_create['body']['appeal_id'];

$admin_dash = p25_api_call('GET', "{$base_url}/api/get_admin_dashboard_overview_and_logs.php", null, $admin_token);
assert_p25($admin_dash['status'] === 200, 'Admin dashboard overview should return 200.');
assert_p25(isset($admin_dash['body']['transaction_reconciliation']['checked_accounts']), 'Admin dashboard must include transaction_reconciliation.');
assert_p25(isset($admin_dash['body']['coverage_gap_analytics']), 'Admin dashboard must include coverage_gap_analytics.');
assert_p25(isset($admin_dash['body']['live_operations_overview']['active_requests']), 'Admin dashboard must include live_operations_overview.');

$review_appeal = p25_api_call('POST', "{$base_url}/api/admin_manage_safety_and_fulfillment.php", [
    'action' => 'review_restricted_area_appeal',
    'appeal_id' => $appeal_id,
    'decision' => 'approved_public',
    'admin_resolution_note' => 'Verified public sidewalk via satellite and street map.',
], $admin_token);
assert_p25($review_appeal['status'] === 200 && ($review_appeal['body']['decision'] ?? '') === 'approved_public', 'Admin restricted-area appeal review must succeed.');

// 7. Street Coverage Heatmap, Trends & Two-Spot Comparison
$compare_resp = p25_api_call(
    'GET',
    "{$base_url}/api/street_coverage_and_trends.php?compare_poi_ids={$poi_one['point_of_interest_id']},{$poi_two['point_of_interest_id']}",
    null,
    $req_token
);
assert_p25($compare_resp['status'] === 200, 'street_coverage_and_trends.php must return 200.');
assert_p25(count($compare_resp['body']['comparison']['spots'] ?? []) === 2, 'Street comparison must return both compared spots.');
assert_p25(!empty($compare_resp['body']['comparison']['simultaneous_disclaimer']), 'Comparison must include non-simultaneous disclaimer.');

// 8. Community & Accessibility Street Updates + PII filter + Report + Admin Moderation
$pii_community_post = p25_api_call('POST', "{$base_url}/api/community_street_updates.php", [
    'action' => 'create',
    'update_category' => 'blocked_sidewalk',
    'location_name' => $poi_one['location_name'],
    'district_label' => $poi_one['district_label'],
    'latitude' => $poi_one['latitude'],
    'longitude' => $poi_one['longitude'],
    'summary_note' => 'Call 09171234567 near plate ABC 1234',
], $req_token);
assert_p25($pii_community_post['status'] === 422, 'Community street update must reject phone numbers/license plates (422).');

$valid_community_post = p25_api_call('POST', "{$base_url}/api/community_street_updates.php", [
    'action' => 'create',
    'update_category' => 'blocked_sidewalk',
    'location_name' => $poi_one['location_name'],
    'district_label' => $poi_one['district_label'],
    'latitude' => $poi_one['latitude'],
    'longitude' => $poi_one['longitude'],
    'summary_note' => 'Construction barriers are blocking the eastbound pedestrian ramp near the main street corner, requiring wheelchair users to detour around the crosswalk.',
    'point_of_interest_id' => $poi_one['point_of_interest_id'],
], $req_token);
assert_p25($valid_community_post['status'] === 201, 'Valid accessibility community observation (>120 combined chars) must succeed.');
$update_id = (int)$valid_community_post['body']['update_id'];

$community_feed = p25_api_call('GET', "{$base_url}/api/community_street_updates.php", null, $scout_token);
assert_p25($community_feed['status'] === 200 && !empty($community_feed['body']['community_updates']), 'Community feed must return active updates.');
assert_p25(($community_feed['body']['community_updates'][0]['is_verified_scout_video'] ?? true) === false, 'Community updates must explicitly set is_verified_scout_video=false.');

// Verify per-user report deduplication: 3 reports from the same Scout must NOT auto-flag/hide the update.
$report_update_1 = p25_api_call('POST', "{$base_url}/api/community_street_updates.php", [
    'action' => 'report',
    'update_id' => $update_id,
], $scout_token);
assert_p25($report_update_1['status'] === 200 && ($report_update_1['body']['already_reported'] ?? true) === false, 'First report of community update must succeed.');

$report_update_2 = p25_api_call('POST', "{$base_url}/api/community_street_updates.php", [
    'action' => 'report',
    'update_id' => $update_id,
], $scout_token);
$report_update_3 = p25_api_call('POST', "{$base_url}/api/community_street_updates.php", [
    'action' => 'report',
    'update_id' => $update_id,
], $scout_token);
assert_p25($report_update_2['status'] === 200 && ($report_update_2['body']['already_reported'] ?? false) === true, 'Duplicate report from same user must be deduplicated.');
assert_p25($report_update_3['status'] === 200 && ($report_update_3['body']['already_reported'] ?? false) === true, 'Third report from same user must remain deduplicated.');

$feed_after_dup_reports = p25_api_call('GET', "{$base_url}/api/community_street_updates.php", null, $scout_token);
$still_visible = array_filter(
    $feed_after_dup_reports['body']['community_updates'] ?? [],
    static fn(array $item): bool => (int)($item['update_id'] ?? 0) === $update_id
);
assert_p25(count($still_visible) === 1, 'Update must stay visible when only 1 unique user reported it repeatedly.');

// 8b. Verify unified mobile prepaid load catalog label is accepted (0 pts -> 402 insufficient points, NOT 422 unknown label)
$mobile_load_label_check = p25_api_call('POST', "{$base_url}/api/redeem_scout_points_for_voucher.php", [
    'redemption_type' => 'prepaid_mobile_load',
    'reward_label' => 'Globe/Smart/DITO 50 PHP Load',
    'recipient_mobile_number' => $scout_mobile,
], $scout_token);
assert_p25(
    $mobile_load_label_check['status'] === 402,
    'Mobile prepaid load label must pass catalog validation (returning 402 for 0 pts, not 422; got ' . $mobile_load_label_check['status'] . ').'
);

$moderate_update = p25_api_call('POST', "{$base_url}/api/admin_manage_safety_and_fulfillment.php", [
    'action' => 'moderate_community_update',
    'update_id' => $update_id,
    'moderation_status' => 'removed',
], $admin_token);
assert_p25($moderate_update['status'] === 200, 'Admin moderation of community update must succeed.');

// 9. External Weather Context contract
$weather_resp = p25_api_call(
    'GET',
    "{$base_url}/api/location_weather_context.php?latitude={$poi_one['latitude']}&longitude={$poi_one['longitude']}",
    null,
    $req_token
);
assert_p25(
    $weather_resp['status'] === 200
        && ($weather_resp['body']['is_external_weather_data'] ?? false) === true
        && !empty($weather_resp['body']['disclaimer']),
    'Weather endpoint must return 200 with is_external_weather_data=true and explicit disclaimer.'
);

// Clean up test accounts
p25_api_call('POST', "{$base_url}/api/delete_user_account.php", ['confirmation_text' => 'DELETE', 'current_password' => 'PassWord2026!'], $req_token);
p25_api_call('POST', "{$base_url}/api/delete_user_account.php", ['confirmation_text' => 'DELETE', 'current_password' => 'ScoutPass2026!'], $scout_token);

echo "PASS: All Priority 2–5 platform APIs, timelines, appeals, analytics, comparison, weather, and community features verified.\n";
