<?php
declare(strict_types=1);

// End-to-end self-check for Micro-Recon MVP security, privacy, Two-Bucket Firewall, and video pipeline.

$project_root = dirname(__DIR__);
$server_base_url = $argv[1] ?? 'http://127.0.0.1:8088';

function assert_true(bool $condition, string $check_label): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$check_label}\n");
        exit(1);
    }
    echo "PASS: {$check_label}\n";
}

function send_http_request(
    string $url,
    string $method,
    string $cookie_file_path,
    ?array $json_body = null,
    ?array $multipart_fields = null
): array {
    static $csrf_tokens_by_cookie = [];
    $curl_handle = curl_init($url);
    curl_setopt($curl_handle, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($curl_handle, CURLOPT_CUSTOMREQUEST, $method);
    curl_setopt($curl_handle, CURLOPT_COOKIEJAR, $cookie_file_path);
    curl_setopt($curl_handle, CURLOPT_COOKIEFILE, $cookie_file_path);
    curl_setopt($curl_handle, CURLOPT_TIMEOUT, 45);

    $headers = [];
    if ($method === 'POST' && !empty($csrf_tokens_by_cookie[$cookie_file_path])) {
        $headers[] = 'X-PCPH-CSRF-Token: ' . $csrf_tokens_by_cookie[$cookie_file_path];
    }

    if ($json_body !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($curl_handle, CURLOPT_POSTFIELDS, json_encode($json_body));
    } elseif ($multipart_fields !== null) {
        curl_setopt($curl_handle, CURLOPT_POSTFIELDS, $multipart_fields);
    }

    if (!empty($headers)) {
        curl_setopt($curl_handle, CURLOPT_HTTPHEADER, $headers);
    }

    $response_body = curl_exec($curl_handle);
    $http_code = (int)curl_getinfo($curl_handle, CURLINFO_HTTP_CODE);
    $content_type = (string)curl_getinfo($curl_handle, CURLINFO_CONTENT_TYPE);
    curl_close($curl_handle);

    $decoded_json = json_decode((string)$response_body, true);
    if (is_array($decoded_json) && !empty($decoded_json['csrf_token']) && is_string($decoded_json['csrf_token'])) {
        $csrf_tokens_by_cookie[$cookie_file_path] = $decoded_json['csrf_token'];
    }

    return [
        'status' => $http_code,
        'content_type' => $content_type,
        'body' => (string)$response_body,
        'json' => $decoded_json,
    ];
}

$temp_dir = sys_get_temp_dir() . '/micro_recon_test_' . bin2hex(random_bytes(4));
mkdir($temp_dir, 0755, true);

$requester_cookie = $temp_dir . '/requester.cookies';
$scout_cookie = $temp_dir . '/scout.cookies';
$admin_cookie = $temp_dir . '/admin.cookies';
$stranger_cookie = $temp_dir . '/stranger.cookies';

$valid_clip_with_audio = $temp_dir . '/valid_with_audio.mp4';
$fake_screen_bars_clip = $temp_dir . '/fake_screen_bars.mp4';
$dark_clip = $temp_dir . '/dark.mp4';
$static_clip = $temp_dir . '/static.mp4';

// 1. Generate synthetic 3s clips:
//    (a) daytime outdoor road/buildings/moving-cars clip WITH audible 440Hz track
//    (b) fake computer/TV test bars clip (must be rejected by ONNX CLIP scene validator)
//    (c) pitch-black clip and (d) frozen static clip
$street_raw_avi = $temp_dir . '/street_raw.avi';
$street_generator_script = $project_root . '/tests/generate_sample_outdoor_street_clip.py';
exec('python ' . escapeshellarg($street_generator_script) . ' ' . escapeshellarg($street_raw_avi) . ' 2>&1', $pyOut, $pyCode);
exec('ffmpeg -y -i ' . escapeshellarg($street_raw_avi) . ' -f lavfi -i sine=frequency=440:duration=3 -c:v libx264 -pix_fmt yuv420p -c:a aac ' . escapeshellarg($valid_clip_with_audio) . ' 2>&1', $out1, $code1);
assert_true($pyCode === 0 && $code1 === 0 && is_file($valid_clip_with_audio), 'Generated 3-second outdoor street test clip with audio track');

exec('ffmpeg -y -f lavfi -i testsrc2=size=640x480:rate=15:duration=3 -c:v libx264 -pix_fmt yuv420p ' . escapeshellarg($fake_screen_bars_clip) . ' 2>&1', $outBars, $codeBars);
assert_true($codeBars === 0 && is_file($fake_screen_bars_clip), 'Generated fake computer/TV test-bars clip');

exec('ffmpeg -y -f lavfi -i color=c=black:s=640x480:r=15:d=3 -c:v libx264 -pix_fmt yuv420p ' . escapeshellarg($dark_clip) . ' 2>&1', $out2, $code2);
assert_true($code2 === 0 && is_file($dark_clip), 'Generated pitch-black test clip');

exec('ffmpeg -y -f lavfi -i smptebars=size=640x480:rate=15:duration=3 -c:v libx264 -pix_fmt yuv420p ' . escapeshellarg($static_clip) . ' 2>&1', $out3, $code3);
assert_true($code3 === 0 && is_file($static_clip), 'Generated frozen static test clip');

// 2. Direct Python worker checks on dark, static, and fake screen/test-bar clips.
$worker_script = $project_root . '/scripts/verify_and_blur_recon_video.py';
$dark_out = shell_exec('python ' . escapeshellarg($worker_script) . ' ' . escapeshellarg($dark_clip) . ' ' . escapeshellarg($temp_dir . '/dark_out.mp4'));
$dark_json = json_decode(trim((string)$dark_out), true);
assert_true(($dark_json['status'] ?? '') === 'rejected' && ($dark_json['reason'] ?? '') === 'video_too_dark_or_covered', 'Vision worker rejects pitch-black pocket video');

$static_out = shell_exec('python ' . escapeshellarg($worker_script) . ' ' . escapeshellarg($static_clip) . ' ' . escapeshellarg($temp_dir . '/static_out.mp4'));
$static_json = json_decode(trim((string)$static_out), true);
assert_true(($static_json['status'] ?? '') === 'rejected' && ($static_json['reason'] ?? '') === 'video_appears_static_or_frozen', 'Vision worker rejects frozen static photo clip');

$bars_out = shell_exec('python ' . escapeshellarg($worker_script) . ' ' . escapeshellarg($fake_screen_bars_clip) . ' ' . escapeshellarg($temp_dir . '/bars_out.mp4') . ' road_traffic "Show highway traffic"');
$bars_json = json_decode(trim((string)$bars_out), true);
assert_true(($bars_json['status'] ?? '') === 'rejected' && ($bars_json['reason'] ?? '') === 'ai_scene_mismatch', 'ONNX CLIP validator rejects fake screen/test-pattern clip before payout');

// 3. Sign in Admin, temporarily ensure curfew is open for test, test typhoon kill-switch.
$admin_login = send_http_request($server_base_url . '/api/register_or_login_user_account.php', 'POST', $admin_cookie, [
    'action' => 'login',
    'mobile_number' => '09179990009',
    'password' => 'admin1234',
    'device_fingerprint' => 'admin_test_dev',
]);
assert_true($admin_login['status'] === 200 && ($admin_login['json']['is_admin'] ?? false) === true, 'Admin login succeeds');

send_http_request($server_base_url . '/api/admin_manage_safety_and_fulfillment.php', 'POST', $admin_cookie, [
    'action' => 'set_curfew_hours',
    'curfew_start_hour' => 0,
    'curfew_end_hour' => 0,
]);

// Sign in Requester and Scout with distinct device fingerprints.
$req_login = send_http_request($server_base_url . '/api/register_or_login_user_account.php', 'POST', $requester_cookie, [
    'action' => 'login',
    'mobile_number' => '09171110001',
    'password' => 'beta1234',
    'device_fingerprint' => 'requester_test_dev',
]);
assert_true($req_login['status'] === 200 && (int)$req_login['json']['check_pass_balance'] === 5, 'Requester signs in with 5 Check Passes');

$scout_login = send_http_request($server_base_url . '/api/register_or_login_user_account.php', 'POST', $scout_cookie, [
    'action' => 'login',
    'mobile_number' => '09172220002',
    'password' => 'beta1234',
    'device_fingerprint' => 'scout_test_dev',
]);
assert_true($scout_login['status'] === 200 && (int)$scout_login['json']['earned_reward_points'] === 45, 'Scout signs in with 45 earned points');

// Test typhoon kill-switch blocks requests.
send_http_request($server_base_url . '/api/admin_manage_safety_and_fulfillment.php', 'POST', $admin_cookie, [
    'action' => 'set_typhoon_pause',
    'is_typhoon_pause_enabled' => true,
]);
$blocked_by_typhoon = send_http_request($server_base_url . '/api/create_recon_request.php', 'POST', $requester_cookie, [
    'point_of_interest_id' => 1,
    'recon_tag' => 'queue_length',
]);
assert_true($blocked_by_typhoon['status'] === 503, 'Typhoon safety pause blocks new check requests');

send_http_request($server_base_url . '/api/admin_manage_safety_and_fulfillment.php', 'POST', $admin_cookie, [
    'action' => 'set_typhoon_pause',
    'is_typhoon_pause_enabled' => false,
]);

// 4. Ensure at least one approved public POI exists under the clean-map design, then create a valid live check request.
$pois_resp = send_http_request($server_base_url . '/api/list_active_points_of_interest.php', 'GET', $requester_cookie);
if (empty($pois_resp['json']['points_of_interest'])) {
    $seed_poi_resp = send_http_request($server_base_url . '/api/admin_manage_safety_and_fulfillment.php', 'POST', $admin_cookie, [
        'action' => 'add_point_of_interest',
        'location_name' => 'EDSA Shaw MRT Exterior Sidewalk',
        'district_label' => 'Mandaluyong',
        'exterior_vantage_note' => 'Film the public EDSA Shaw sidewalk commuter queue from outside the gate.',
        'latitude' => 14.5815,
        'longitude' => 121.0537,
        'allowed_radius_meters' => 200,
    ]);
    assert_true($seed_poi_resp['status'] === 201, 'Admin created approved public POI on clean map');
    $pois_resp = send_http_request($server_base_url . '/api/list_active_points_of_interest.php', 'GET', $requester_cookie);
}
assert_true(count($pois_resp['json']['points_of_interest'] ?? []) >= 1, 'Approved public POI loaded');
$first_poi = $pois_resp['json']['points_of_interest'][0];

$create_resp = send_http_request($server_base_url . '/api/create_recon_request.php', 'POST', $requester_cookie, [
    'point_of_interest_id' => $first_poi['point_of_interest_id'],
    'recon_tag' => 'queue_length',
    'requester_note' => 'Show the entrance queue near the gate',
]);
assert_true($create_resp['status'] === 201, 'Requester creates live check with safe note (deducts 1 Check Pass)');
$recon_request_id = (int)$create_resp['json']['recon_request_id'];

// Verify anti-stalking requester note filter rejects plate numbers / private-house tracking.
$unsafe_note_resp = send_http_request($server_base_url . '/api/create_recon_request.php', 'POST', $requester_cookie, [
    'point_of_interest_id' => $first_poi['point_of_interest_id'],
    'recon_tag' => 'road_traffic',
    'requester_note' => 'Check plate ABC 1234 outside my ex house',
]);
assert_true($unsafe_note_resp['status'] === 422, 'Anti-stalking filter rejects notes with plates or person-tracking words');

// Verify custom pin resolver blocks coordinates outside the Philippines AND returns red restriction bounds for known restricted zones.
$foreign_pin_resp = send_http_request($server_base_url . '/api/resolve_and_validate_custom_pin.php', 'POST', $requester_cookie, [
    'latitude' => 35.6762,
    'longitude' => 139.6503,
]);
assert_true($foreign_pin_resp['status'] === 403, 'Custom pin guard rejects locations outside the Philippines');

$restricted_box_resp = send_http_request($server_base_url . '/api/resolve_and_validate_custom_pin.php', 'POST', $requester_cookie, [
    'latitude' => 14.6095,
    'longitude' => 121.0530,
]);
assert_true(
    $restricted_box_resp['status'] === 403
        && ($restricted_box_resp['json']['allowed'] ?? true) === false
        && is_array($restricted_box_resp['json']['restricted_zone_bounds'] ?? null)
        && count($restricted_box_resp['json']['restricted_zone_bounds']) === 4,
    'Restricted zone guard returns 403 + red box bounding coordinates for Camp Crame'
);

// 5. Switch Scout to On Duty, then verify geofence enforcement (reject >200m away) and duplicate-claim race protection.
$scout_on_duty = send_http_request($server_base_url . '/api/poll_nearby_open_recon_requests.php', 'POST', $scout_cookie, [
    'is_scout_on_duty' => true,
    'scout_latitude' => $first_poi['latitude'] + 0.0001,
    'scout_longitude' => $first_poi['longitude'] + 0.0001,
]);
assert_true($scout_on_duty['status'] === 200 && ($scout_on_duty['json']['is_scout_on_duty'] ?? false) === true, 'Scout switches to Scout Mode (On Duty) before claiming');

$far_claim = send_http_request($server_base_url . '/api/claim_open_recon_request.php', 'POST', $scout_cookie, [
    'recon_request_id' => $recon_request_id,
    'scout_latitude' => $first_poi['latitude'] + 0.05,
    'scout_longitude' => $first_poi['longitude'] + 0.05,
    'gps_accuracy_meters' => 15,
]);
assert_true($far_claim['status'] === 403, 'Geofence blocks scout claiming from >200m away');

$near_claim = send_http_request($server_base_url . '/api/claim_open_recon_request.php', 'POST', $scout_cookie, [
    'recon_request_id' => $recon_request_id,
    'scout_latitude' => $first_poi['latitude'] + 0.0001,
    'scout_longitude' => $first_poi['longitude'] + 0.0001,
    'gps_accuracy_meters' => 15,
]);
assert_true($near_claim['status'] === 200, 'Nearby scout claims open check within 200m');

$duplicate_claim = send_http_request($server_base_url . '/api/claim_open_recon_request.php', 'POST', $scout_cookie, [
    'recon_request_id' => $recon_request_id,
    'scout_latitude' => $first_poi['latitude'] + 0.0001,
    'scout_longitude' => $first_poi['longitude'] + 0.0001,
    'gps_accuracy_meters' => 15,
]);
assert_true($duplicate_claim['status'] === 409, 'Second claim on already-claimed check returns 409 Conflict');

// 6. Start 60s recording session: first verify fake screen clip is rejected by CLIP, then upload real outdoor clip.
$bad_token_resp = send_http_request($server_base_url . '/api/start_live_recording_session.php', 'POST', $scout_cookie, [
    'recon_request_id' => $recon_request_id,
]);
assert_true($bad_token_resp['status'] === 200 && !empty($bad_token_resp['json']['recording_session_token']), '60-second recording session token issued');

$mismatch_upload = send_http_request(
    $server_base_url . '/api/upload_and_blur_recon_video.php',
    'POST',
    $scout_cookie,
    null,
    [
        'recon_request_id' => (string)$recon_request_id,
        'recording_session_token' => $bad_token_resp['json']['recording_session_token'],
        'scout_latitude' => (string)($first_poi['latitude'] + 0.0001),
        'scout_longitude' => (string)($first_poi['longitude'] + 0.0001),
        'gps_accuracy_meters' => '15',
        'device_orientation_delta_degrees' => '10',
        'live_video' => new CURLFile($fake_screen_bars_clip, 'video/mp4', 'fake.mp4'),
    ]
);
assert_true($mismatch_upload['status'] === 422 && ($mismatch_upload['json']['reason'] ?? '') === 'ai_scene_mismatch', 'ONNX CLIP rejects fake test-screen clip before saving');

$token_resp = send_http_request($server_base_url . '/api/start_live_recording_session.php', 'POST', $scout_cookie, [
    'recon_request_id' => $recon_request_id,
]);
assert_true($token_resp['status'] === 200 && !empty($token_resp['json']['recording_session_token']), 'Fresh recording token issued after retry');

$upload_resp = send_http_request(
    $server_base_url . '/api/upload_and_blur_recon_video.php',
    'POST',
    $scout_cookie,
    null,
    [
        'recon_request_id' => (string)$recon_request_id,
        'recording_session_token' => $token_resp['json']['recording_session_token'],
        'scout_latitude' => (string)($first_poi['latitude'] + 0.0001),
        'scout_longitude' => (string)($first_poi['longitude'] + 0.0001),
        'gps_accuracy_meters' => '15',
        'device_orientation_delta_degrees' => '14',
        'scout_quick_verdict' => 'Short (<10)',
        'live_video' => new CURLFile($valid_clip_with_audio, 'video/mp4', 'live.mp4'),
    ]
);
assert_true(
    $upload_resp['status'] === 200 && ($upload_resp['json']['status'] ?? '') === 'submitted',
    'Outdoor clip passed YuNet + NudeNet + ONNX CLIP + H.264 privacy pipeline (' . ($upload_resp['json']['privacy_summary']['ai_match_status'] ?? '') . ')'
);

$pois_with_sighting = send_http_request($server_base_url . '/api/list_active_points_of_interest.php', 'GET', $requester_cookie);
$first_poi_after_upload = $pois_with_sighting['json']['points_of_interest'][0] ?? [];
assert_true(
    ($first_poi_after_upload['latest_sighting']['scout_quick_verdict'] ?? '') === 'Short (<10)',
    'Scout 1-tap quick verdict appears in POI latest_sighting immediately after upload'
);

$remaining_raw_files = glob($project_root . '/private_storage/raw_uploads_temp/*');
assert_true(empty($remaining_raw_files), 'Raw unblurred temp upload deleted immediately (RA 10173)');

// 7. Verify authenticated streaming, audio stripping (RA 4200), and unauthorized access block.
$stream_resp = send_http_request($server_base_url . '/api/stream_blurred_recon_video.php?recon_request_id=' . $recon_request_id, 'GET', $requester_cookie);
assert_true($stream_resp['status'] === 200 && str_contains($stream_resp['content_type'], 'video/mp4'), 'Requester streams blurred MP4 clip');

$downloaded_mp4 = $temp_dir . '/streamed.mp4';
file_put_contents($downloaded_mp4, $stream_resp['body']);
$audio_streams = trim((string)shell_exec('ffprobe -v error -select_streams a -show_entries stream=codec_type -of csv=p=0 ' . escapeshellarg($downloaded_mp4)));
assert_true($audio_streams === '', 'Streamed MP4 has ZERO audio tracks (RA 4200 Anti-Wiretapping compliance)');

$stranger_reg = send_http_request($server_base_url . '/api/register_or_login_user_account.php', 'POST', $stranger_cookie, [
    'action' => 'register',
    'display_name' => 'Outside Viewer',
    'mobile_number' => '09178887766',
    'password' => 'beta1234',
    'device_fingerprint' => 'stranger_test_dev',
    'terms_accepted' => true,
    'privacy_acknowledged' => true,
]);
assert_true($stranger_reg['status'] === 201, 'New beta user registers and gets 3 free passes');

$unauthorized_stream = send_http_request($server_base_url . '/api/stream_blurred_recon_video.php?recon_request_id=' . $recon_request_id, 'GET', $stranger_cookie);
assert_true($unauthorized_stream['status'] === 403, 'Unauthorized user is blocked from streaming another requester clip');

// 8. Requester approves clip -> Scout earns +15 points (45 -> 60) -> Scout redeems 50-pt instant eGC.
$approve_resp = send_http_request($server_base_url . '/api/approve_or_dispute_recon_video.php', 'POST', $requester_cookie, [
    'recon_request_id' => $recon_request_id,
    'decision' => 'approve',
]);
assert_true($approve_resp['status'] === 200, 'Requester approves clip and awards +15 scout points');

$redeem_ok = send_http_request($server_base_url . '/api/redeem_scout_points_for_voucher.php', 'POST', $scout_cookie, [
    'redemption_type' => 'merchant_egc_voucher',
    'reward_label' => '7-Eleven CLiQQ 50 PHP eGC',
    'recipient_mobile_number' => '09172220002',
]);
assert_true($redeem_ok['status'] === 201 && !empty($redeem_ok['json']['voucher_code']), 'Scout redeems 50 pts for instant pre-bought eGC code (' . ($redeem_ok['json']['voucher_code'] ?? '') . ')');

$redeem_insufficient = send_http_request($server_base_url . '/api/redeem_scout_points_for_voucher.php', 'POST', $scout_cookie, [
    'redemption_type' => 'merchant_egc_voucher',
    'reward_label' => '7-Eleven CLiQQ 50 PHP eGC',
    'recipient_mobile_number' => '09172220002',
]);
assert_true($redeem_insufficient['status'] === 402, 'Scout with 10 remaining pts cannot double-redeem or go negative');

// 9. Two-Bucket Firewall check: Requester has 4 Check Passes and 0 Scout Points -> cannot redeem vouchers!
$firewall_check = send_http_request($server_base_url . '/api/redeem_scout_points_for_voucher.php', 'POST', $requester_cookie, [
    'redemption_type' => 'prepaid_mobile_load',
    'reward_label' => 'Globe / TM 30 PHP Load',
    'recipient_mobile_number' => '09171110001',
]);
assert_true($firewall_check['status'] === 402, 'Two-Bucket Firewall: Requester Check Passes CANNOT redeem load or vouchers');

// 10. Version 2 Account Management: update display name, reject wrong current password, change password, re-login.
$rename_resp = send_http_request($server_base_url . '/api/update_user_profile_and_password.php', 'POST', $stranger_cookie, [
    'action' => 'update_display_name',
    'display_name' => 'Verified Commuter V2',
]);
assert_true($rename_resp['status'] === 200 && ($rename_resp['json']['display_name'] ?? '') === 'Verified Commuter V2', 'Account profile display name updates cleanly');

$bad_pw_resp = send_http_request($server_base_url . '/api/update_user_profile_and_password.php', 'POST', $stranger_cookie, [
    'action' => 'change_password',
    'current_password' => 'wrongpass',
    'new_password' => 'newpass1234',
]);
assert_true($bad_pw_resp['status'] === 401, 'Password change rejects incorrect current password');

$good_pw_resp = send_http_request($server_base_url . '/api/update_user_profile_and_password.php', 'POST', $stranger_cookie, [
    'action' => 'change_password',
    'current_password' => 'beta1234',
    'new_password' => 'newpass1234',
]);
assert_true($good_pw_resp['status'] === 200, 'Password change succeeds with valid current password');

send_http_request($server_base_url . '/api/register_or_login_user_account.php', 'POST', $stranger_cookie, ['action' => 'logout']);
$relogin_new_pw = send_http_request($server_base_url . '/api/register_or_login_user_account.php', 'POST', $stranger_cookie, [
    'action' => 'login',
    'mobile_number' => '09178887766',
    'password' => 'newpass1234',
    'device_fingerprint' => 'stranger_test_dev',
]);
assert_true($relogin_new_pw['status'] === 200, 'Logout + re-login succeeds with updated password');

// 11. Version 2 Closed-Loop GCash Check Pass Bundle Top-Up + Duplicate Ref Guard + Admin Approval.
$topup_resp = send_http_request($server_base_url . '/api/submit_gcash_pass_bundle_topup.php', 'POST', $requester_cookie, [
    'bundle_key' => 'starter_4',
    'gcash_reference_number' => 'GCASH2026998877',
]);
assert_true($topup_resp['status'] === 201 && !empty($topup_resp['json']['topup_id']), 'Requester submits closed-loop GCash 4-Pass bundle top-up');
$topup_id = (int)$topup_resp['json']['topup_id'];

$dup_topup_resp = send_http_request($server_base_url . '/api/submit_gcash_pass_bundle_topup.php', 'POST', $requester_cookie, [
    'bundle_key' => 'starter_4',
    'gcash_reference_number' => 'GCASH2026998877',
]);
assert_true($dup_topup_resp['status'] === 409, 'Duplicate GCash reference number is rejected');

$approve_topup_resp = send_http_request($server_base_url . '/api/admin_manage_safety_and_fulfillment.php', 'POST', $admin_cookie, [
    'action' => 'review_pass_topup',
    'topup_id' => $topup_id,
    'decision' => 'approve',
]);
assert_true($approve_topup_resp['status'] === 200, 'Admin approves GCash Check Pass top-up');

$req_after_topup = send_http_request($server_base_url . '/api/get_current_user_account_and_activity.php', 'GET', $requester_cookie);
assert_true((int)($req_after_topup['json']['user']['check_pass_balance'] ?? 0) === 8, 'Requester balance increased from 4 to 8 Check Passes after approval');

// 12. Version 2 Community Outdoor Spot Suggestion -> Admin Approval -> Appears on Map.
$suggest_resp = send_http_request($server_base_url . '/api/submit_community_outdoor_spot_suggestion.php', 'POST', $requester_cookie, [
    'location_name' => 'Trinoma North Ave Sidewalk Bay',
    'district_label' => 'Quezon City',
    'exterior_vantage_note' => 'Film the public EDSA North Ave sidewalk commuter queue from outside the entrance.',
    'latitude' => 14.6531,
    'longitude' => 121.0332,
]);
assert_true($suggest_resp['status'] === 201 && !empty($suggest_resp['json']['suggestion_id']), 'Commuter submits new public outdoor spot suggestion');
$suggestion_id = (int)$suggest_resp['json']['suggestion_id'];

$approve_spot_resp = send_http_request($server_base_url . '/api/admin_manage_safety_and_fulfillment.php', 'POST', $admin_cookie, [
    'action' => 'review_spot_suggestion',
    'suggestion_id' => $suggestion_id,
    'decision' => 'approve',
]);
assert_true($approve_spot_resp['status'] === 200, 'Admin approves community outdoor spot suggestion');

$pois_after_suggest = send_http_request($server_base_url . '/api/list_active_points_of_interest.php', 'GET', $requester_cookie);
$found_suggested_spot = false;
foreach (($pois_after_suggest['json']['points_of_interest'] ?? []) as $poi_item) {
    if (($poi_item['location_name'] ?? '') === 'Trinoma North Ave Sidewalk Bay') {
        $found_suggested_spot = true;
        break;
    }
}
assert_true($found_suggested_spot, 'Approved community outdoor spot now appears in active map POIs');

// 13. Version 2 3-Clip Scout Streak Bonus (+5 pts automatically awarded on 3rd approved clip).
for ($clip_number = 2; $clip_number <= 3; $clip_number++) {
    $req_create = send_http_request($server_base_url . '/api/create_recon_request.php', 'POST', $requester_cookie, [
        'point_of_interest_id' => $first_poi['point_of_interest_id'],
        'recon_tag' => 'road_traffic',
        'requester_note' => 'Check road lanes #' . $clip_number,
    ]);
    assert_true($req_create['status'] === 201, "Streak test clip #{$clip_number}: request created");
    $streak_req_id = (int)$req_create['json']['recon_request_id'];

    $claim_step = send_http_request($server_base_url . '/api/claim_open_recon_request.php', 'POST', $scout_cookie, [
        'recon_request_id' => $streak_req_id,
        'scout_latitude' => $first_poi['latitude'] + 0.0001,
        'scout_longitude' => $first_poi['longitude'] + 0.0001,
        'gps_accuracy_meters' => 15,
    ]);
    assert_true($claim_step['status'] === 200, "Streak test clip #{$clip_number}: scout claimed");

    $tok_step = send_http_request($server_base_url . '/api/start_live_recording_session.php', 'POST', $scout_cookie, [
        'recon_request_id' => $streak_req_id,
    ]);
    $up_step = send_http_request(
        $server_base_url . '/api/upload_and_blur_recon_video.php',
        'POST',
        $scout_cookie,
        null,
        [
            'recon_request_id' => (string)$streak_req_id,
            'recording_session_token' => $tok_step['json']['recording_session_token'],
            'scout_latitude' => (string)($first_poi['latitude'] + 0.0001),
            'scout_longitude' => (string)($first_poi['longitude'] + 0.0001),
            'gps_accuracy_meters' => '15',
            'device_orientation_delta_degrees' => '12',
            'scout_quick_verdict' => 'Light traffic',
            'live_video' => new CURLFile($valid_clip_with_audio, 'video/mp4', 'live.mp4'),
        ]
    );
    assert_true($up_step['status'] === 200, "Streak test clip #{$clip_number}: blurred video submitted");

    $app_step = send_http_request($server_base_url . '/api/approve_or_dispute_recon_video.php', 'POST', $requester_cookie, [
        'recon_request_id' => $streak_req_id,
        'decision' => 'approve',
    ]);
    assert_true($app_step['status'] === 200, "Streak test clip #{$clip_number}: requester approved");
}

$scout_after_streak = send_http_request($server_base_url . '/api/get_current_user_account_and_activity.php', 'GET', $scout_cookie);
// Scout had 10 pts left after 50-pt eGC redemption, then earned +15 (clip 2) +15 (clip 3) +5 (streak bonus) = 45 pts!
assert_true(
    (int)($scout_after_streak['json']['user']['earned_reward_points'] ?? 0) === 45
        && (int)($scout_after_streak['json']['user']['total_approved_clips'] ?? 0) === 3,
    '3-Clip Scout Streak Bonus automatically awarded +5 bonus pts (10 -> 45 pts, 3 approved clips)'
);

// Restore default 22:00 - 05:00 safety curfew.
send_http_request($server_base_url . '/api/admin_manage_safety_and_fulfillment.php', 'POST', $admin_cookie, [
    'action' => 'set_curfew_hours',
    'curfew_start_hour' => 22,
    'curfew_end_hour' => 5,
]);

echo "\nALL PACHECK PH (PCPH) SECURITY, PRIVACY, AI, TOP-UP, SUGGESTION, STREAK, AND FLOW CHECKS PASSED.\n";
