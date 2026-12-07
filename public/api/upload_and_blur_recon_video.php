<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_response(['error' => 'Use POST with multipart/form-data to upload a live clip.'], 405);
}

$current_user = require_authenticated_user($database_connection);
require_valid_csrf_and_origin_for_post(false, true);
enforce_sqlite_rate_limit(
    $database_connection,
    'video_upload_user:' . (int)$current_user['user_id'],
    15,
    600,
    'Too many video uploads in a short period. Wait a moment before retrying.'
);
run_lightweight_expiry_maintenance($database_connection, $blurred_videos_directory);
ensure_recon_processing_column_exists($database_connection);

$scout_user_id = (int)$current_user['user_id'];
$is_admin_user = (int)$current_user['is_admin'] === 1;
$recon_request_id = (int)($_POST['recon_request_id'] ?? 0);
$recording_session_token = trim((string)($_POST['recording_session_token'] ?? ''));
$scout_latitude = isset($_POST['scout_latitude']) && is_numeric($_POST['scout_latitude'])
    ? (float)$_POST['scout_latitude']
    : null;
$scout_longitude = isset($_POST['scout_longitude']) && is_numeric($_POST['scout_longitude'])
    ? (float)$_POST['scout_longitude']
    : null;
$gps_accuracy_meters = (int)($_POST['gps_accuracy_meters'] ?? 999);
$orientation_delta = isset($_POST['device_orientation_delta_degrees']) ? (int)$_POST['device_orientation_delta_degrees'] : null;
$raw_quick_verdict = trim((string)($_POST['scout_quick_verdict'] ?? ''));

$allowed_quick_verdicts = [
    'Short (<10)', 'Moderate', 'Long (30+)',
    'Dry', 'Gutter deep', 'Knee+ / Flooded',
    'Open', 'Closed',
    'Light', 'Busy', 'Packed',
    'Light traffic', 'Moderate traffic', 'Heavy traffic',
    'Clear', 'Raining', 'Dark / Outage',
];
$scout_quick_verdict = in_array($raw_quick_verdict, $allowed_quick_verdicts, true) ? $raw_quick_verdict : null;

if ($recon_request_id <= 0 || $recording_session_token === '' || !isset($_FILES['live_video'])) {
    send_json_response(['error' => 'Missing check ID, recording token, or live video payload.'], 422);
}

$uploaded_video = $_FILES['live_video'];
if ((int)$uploaded_video['error'] !== UPLOAD_ERR_OK) {
    send_json_response(['error' => 'Video upload did not complete cleanly. Try recording again.'], 422);
}

$max_upload_bytes = 4 * 1024 * 1024;
if ((int)$uploaded_video['size'] <= 1024 || (int)$uploaded_video['size'] > $max_upload_bytes) {
    send_json_response(['error' => 'Video size must be between 1 KB and 4 MB.'], 422);
}

$tmp_upload_path = (string)$uploaded_video['tmp_name'];
$detected_mime_type = '';
if (function_exists('finfo_open')) {
    $file_info_handle = @finfo_open(FILEINFO_MIME_TYPE);
    if ($file_info_handle !== false) {
        $detected_mime_type = strtolower((string)@finfo_file($file_info_handle, $tmp_upload_path));
        @finfo_close($file_info_handle);
    }
}
$file_magic_header = (string)@file_get_contents($tmp_upload_path, false, null, 0, 16);
$has_mp4_or_webm_magic = (strlen($file_magic_header) >= 8 && substr($file_magic_header, 4, 4) === 'ftyp')
    || str_starts_with($file_magic_header, "\x1A\x45\xDF\xA3");
$allowed_video_mimes = ['video/mp4', 'video/webm', 'video/x-matroska', 'video/quicktime'];
if (!in_array($detected_mime_type, $allowed_video_mimes, true) && !$has_mp4_or_webm_magic) {
    send_json_response(['error' => 'Only valid MP4 or WebM video recordings are accepted.'], 422);
}

$is_local_dev = is_local_development_environment();
// shortcut: allow up to 500m desktop Wi-Fi geolocation accuracy strictly when PCPH_APP_ENV=local; keep strict 100m GPS accuracy in production.
$max_allowed_gps_accuracy_meters = $is_local_dev ? 500 : 100;
if (!$is_admin_user && ($scout_latitude === null || $scout_longitude === null || $gps_accuracy_meters > $max_allowed_gps_accuracy_meters)) {
    send_json_response([
        'error' => "Fresh GPS fix within {$max_allowed_gps_accuracy_meters}m accuracy is required during upload.",
    ], 422);
}

$current_manila_time = date('Y-m-d H:i:s');
$lookup_claim_query = $database_connection->prepare("
    SELECT r.recon_request_id, r.recon_tag, r.requester_note, r.recording_session_token,
           r.recording_token_expires_at, r.claim_expires_at,
           p.latitude, p.longitude, p.allowed_radius_meters
    FROM recon_requests r
    JOIN approved_points_of_interest p ON p.point_of_interest_id = r.point_of_interest_id
    WHERE r.recon_request_id = :recon_request_id
      AND r.claimed_by_scout_id = :scout_user_id
      AND r.request_status = 'claimed'
");
$lookup_claim_query->execute([
    ':recon_request_id' => $recon_request_id,
    ':scout_user_id' => $scout_user_id,
]);
$active_claim = $lookup_claim_query->fetch();

if (!$active_claim || (string)$active_claim['claim_expires_at'] <= $current_manila_time) {
    send_json_response(['error' => 'Claimed check is no longer active or its upload timer expired.'], 409);
}

if (!hash_equals((string)$active_claim['recording_session_token'], $recording_session_token)) {
    send_json_response(['error' => 'Invalid recording session token. Start the live camera again.'], 403);
}

if ((string)$active_claim['recording_token_expires_at'] < $current_manila_time) {
    send_json_response(['error' => '60-second live capture window expired. Record a fresh clip.'], 403);
}

$upload_distance_from_spot_meters = null;
if ($scout_latitude !== null && $scout_longitude !== null) {
    $distance_meters = calculate_distance_in_meters(
        (float)$scout_latitude,
        (float)$scout_longitude,
        (float)$active_claim['latitude'],
        (float)$active_claim['longitude']
    );
    $upload_distance_from_spot_meters = (int)round($distance_meters);
    if (!$is_admin_user && $distance_meters > (int)$active_claim['allowed_radius_meters']) {
        send_json_response(['error' => 'You moved outside the approved spot radius before uploading.'], 403);
    }
}

$unique_file_id = bin2hex(random_bytes(12));
$temporary_raw_video_path = $raw_uploads_directory . '/raw_' . $unique_file_id . '.bin';
$temporary_stderr_log_path = $raw_uploads_directory . '/stderr_' . $unique_file_id . '.log';
$final_blurred_filename = 'recon_' . $recon_request_id . '_' . $unique_file_id . '.mp4';
$final_blurred_video_path = $blurred_videos_directory . '/' . $final_blurred_filename;

if (!move_uploaded_file((string)$uploaded_video['tmp_name'], $temporary_raw_video_path)) {
    if (!copy((string)$uploaded_video['tmp_name'], $temporary_raw_video_path)) {
        send_json_response(['error' => 'Unable to store temporary upload for safety inspection.'], 500);
    }
}

$python_worker_script = $project_root_directory . '/scripts/verify_and_blur_recon_video.py';
$worker_result = null;

// Prevent PHP's 30s default timeout from killing a valid Python ML + FFmpeg privacy pass mid-flight.
@set_time_limit(90);

$database_connection->exec('BEGIN IMMEDIATE');
$mark_processing = $database_connection->prepare("
    UPDATE recon_requests
    SET request_status = 'processing_video',
        processing_started_at = :processing_started_at
    WHERE recon_request_id = :recon_request_id
      AND claimed_by_scout_id = :scout_user_id
      AND request_status = 'claimed'
");
$mark_processing->execute([
    ':processing_started_at' => date('Y-m-d H:i:s'),
    ':recon_request_id' => $recon_request_id,
    ':scout_user_id' => $scout_user_id,
]);
if ($mark_processing->rowCount() !== 1) {
    $database_connection->exec('ROLLBACK');
    if (is_file($temporary_raw_video_path)) {
        @unlink($temporary_raw_video_path);
    }
    send_json_response(['error' => 'Clip is already processing or claim is no longer active.'], 409);
}
$database_connection->exec('COMMIT');
$mark_processing->closeCursor();
$lookup_claim_query->closeCursor();

try {
    // Release SQLite file handle before spawning Python child process so Windows never inherits a DB lock.
    $database_connection = null;

    $command_arguments = [
        'python',
        $python_worker_script,
        $temporary_raw_video_path,
        $final_blurred_video_path,
        (string)$active_claim['recon_tag'],
        (string)($active_claim['requester_note'] ?? ''),
    ];
    $descriptor_spec = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['file', $temporary_stderr_log_path, 'w'],
    ];
    $worker_process = proc_open($command_arguments, $descriptor_spec, $worker_pipes);
    if (!is_resource($worker_process)) {
        throw new RuntimeException('Unable to launch video privacy worker.');
    }

    fclose($worker_pipes[0]);
    $worker_stdout = stream_get_contents($worker_pipes[1]);
    fclose($worker_pipes[1]);
    proc_close($worker_process);

    $worker_result = json_decode(trim((string)$worker_stdout), true);
} finally {
    // Always delete raw unblurred video and stderr scratch file immediately (RA 10173 data minimization).
    if (is_file($temporary_raw_video_path)) {
        @unlink($temporary_raw_video_path);
    }
    if (is_file($temporary_stderr_log_path)) {
        @unlink($temporary_stderr_log_path);
    }
    $database_connection = open_micro_recon_sqlite_connection($sqlite_database_path);
}

if (!is_array($worker_result) || ($worker_result['status'] ?? '') !== 'approved' || !is_file($final_blurred_video_path)) {
    if (is_file($final_blurred_video_path)) {
        @unlink($final_blurred_video_path);
    }

    $rejection_reason = (string)($worker_result['reason'] ?? 'video_safety_check_failed');

    // Immediately suspend account ONLY on confirmed explicit NSFW content detection (never on server filter outages).
    if (str_starts_with($rejection_reason, 'explicit_content_detected')) {
        $suspend_query = $database_connection->prepare('UPDATE user_accounts SET is_account_suspended = 1 WHERE user_id = :user_id');
        $suspend_query->execute([':user_id' => $scout_user_id]);
        revoke_all_mobile_auth_tokens_for_user($database_connection, $scout_user_id, null);
        $reopen_query = $database_connection->prepare("
            UPDATE recon_requests
            SET request_status = 'open', claimed_by_scout_id = NULL, claimed_at = NULL, claim_expires_at = NULL,
                processing_started_at = NULL, recording_session_token = NULL, recording_token_expires_at = NULL
            WHERE recon_request_id = :recon_request_id
        ");
        $reopen_query->execute([':recon_request_id' => $recon_request_id]);
        send_json_response(['error' => 'Clip rejected by safety filter. Account suspended pending review.', 'reason' => $rejection_reason], 403);
    }

    $revert_claim_query = $database_connection->prepare("
        UPDATE recon_requests
        SET request_status = 'claimed', processing_started_at = NULL, recording_session_token = NULL, recording_token_expires_at = NULL
        WHERE recon_request_id = :recon_request_id AND request_status = 'processing_video'
    ");
    $revert_claim_query->execute([':recon_request_id' => $recon_request_id]);

    if ($rejection_reason === 'safety_filter_unavailable') {
        send_json_response([
            'error' => 'Video safety filter is temporarily unavailable. Your clip was discarded safely — please retry shortly.',
            'reason' => $rejection_reason,
        ], 503);
    }

    $friendly_messages = [
        'video_too_dark_or_covered' => 'Clip is too dark or lens is covered. Record again in better light.',
        'video_too_blurry' => 'Clip is too blurry to verify. Hold steady and record again.',
        'video_appears_static_or_frozen' => 'Clip looks like a frozen image. Pan slightly across the public spot.',
        'closeup_person_portrait_not_allowed' => 'Close-up shots of a single person are blocked for privacy. Film the wider public spot instead.',
        'ai_scene_mismatch' => (string)($worker_result['ai_match_summary'] ?? 'Clip does not look like the requested outdoor spot. Please film the actual street or entrance.'),
        'video_duration_out_of_bounds' => 'Clip must be about 3 seconds long.',
    ];

    send_json_response([
        'error' => $friendly_messages[$rejection_reason] ?? 'Clip did not pass safety and quality checks. Record a fresh 3-second clip.',
        'reason' => $rejection_reason,
    ], 422);
}

$submitted_at_time = date('Y-m-d H:i:s');
$video_expires_at = date('Y-m-d H:i:s', time() + 86400);

$ai_match_status = (string)($worker_result['ai_match_status'] ?? 'borderline');
$ai_match_score = isset($worker_result['ai_match_score']) ? (float)$worker_result['ai_match_score'] : null;
$ai_match_summary = (string)($worker_result['ai_match_summary'] ?? '');

$mark_submitted_query = $database_connection->prepare("
    UPDATE recon_requests
    SET request_status = 'submitted',
        blurred_video_filename = :blurred_filename,
        video_expires_at = :video_expires_at,
        scout_quick_verdict = :scout_quick_verdict,
        ai_match_status = :ai_match_status,
        ai_match_score = :ai_match_score,
        ai_match_summary = :ai_match_summary,
        device_orientation_delta_degrees = :orientation_delta,
        recording_distance_meters = :recording_distance_meters,
        processing_started_at = NULL,
        recording_session_token = NULL,
        recording_token_expires_at = NULL,
        submitted_at = :submitted_at
    WHERE recon_request_id = :recon_request_id AND request_status = 'processing_video'
");
$mark_submitted_query->execute([
    ':blurred_filename' => $final_blurred_filename,
    ':video_expires_at' => $video_expires_at,
    ':scout_quick_verdict' => $scout_quick_verdict,
    ':ai_match_status' => $ai_match_status,
    ':ai_match_score' => $ai_match_score,
    ':ai_match_summary' => $ai_match_summary,
    ':orientation_delta' => $orientation_delta,
    ':recording_distance_meters' => $upload_distance_from_spot_meters,
    ':submitted_at' => $submitted_at_time,
    ':recon_request_id' => $recon_request_id,
]);
if ($mark_submitted_query->rowCount() !== 1) {
    if (is_file($final_blurred_video_path)) {
        @unlink($final_blurred_video_path);
    }
    send_json_response(['error' => 'Upload timed out or this check was reassigned while processing. Please retry.'], 409);
}

send_json_response([
    'status' => 'submitted',
    'recon_request_id' => $recon_request_id,
    'video_expires_at' => $video_expires_at,
    'privacy_summary' => [
        'audio_stripped' => true,
        'blurred_face_boxes' => (int)($worker_result['blurred_face_boxes'] ?? 0),
        'nsfw_check' => (string)($worker_result['nsfw_check'] ?? 'passed'),
        'ai_match_status' => $ai_match_status,
        'ai_match_score' => $ai_match_score,
        'ai_match_summary' => $ai_match_summary,
        'duration_seconds' => (float)($worker_result['duration_seconds'] ?? 3.0),
    ],
]);
