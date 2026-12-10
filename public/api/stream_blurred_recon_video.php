<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

function evaluate_blurred_video_stream_access(
    PDO $database_connection,
    array $recon_record,
    int $viewer_user_id,
    bool $viewer_is_admin
): array {
    if ($viewer_user_id <= 0) {
        return ['allowed' => false, 'http_status' => 401, 'error' => 'Please sign in to watch this clip.'];
    }

    $recon_request_id = (int)$recon_record['recon_request_id'];
    $original_requester_id = (int)$recon_record['requester_user_id'];
    $filming_scout_id = isset($recon_record['claimed_by_scout_id']) ? (int)$recon_record['claimed_by_scout_id'] : 0;
    $request_status = (string)($recon_record['request_status'] ?? '');

    $is_owner_or_scout = ($original_requester_id === $viewer_user_id) || ($filming_scout_id === $viewer_user_id);
    $has_paid_unlock = !$viewer_is_admin
        && !$is_owner_or_scout
        && has_user_unlocked_recon_clip($database_connection, $recon_request_id, $viewer_user_id);

    if (!$viewer_is_admin && !$is_owner_or_scout && !$has_paid_unlock) {
        return [
            'allowed' => false,
            'http_status' => 403,
            'error' => 'Unlock this clip for 1 Check Pass to watch it.',
        ];
    }

    // Disputed or removed clips immediately revoke playback for paid unlockers.
    if ($has_paid_unlock && $request_status !== 'approved') {
        return [
            'allowed' => false,
            'http_status' => 403,
            'error' => 'This clip is no longer available because it was flagged for review.',
        ];
    }

    if (!$viewer_is_admin && $filming_scout_id > 0 && $filming_scout_id !== $viewer_user_id) {
        $blocked_ids = load_blocked_user_ids_for_viewer($database_connection, $viewer_user_id);
        if (in_array($filming_scout_id, $blocked_ids, true)) {
            return [
                'allowed' => false,
                'http_status' => 403,
                'error' => 'This clip is hidden because you blocked this contributor.',
            ];
        }
    }

    if ((string)($recon_record['video_expires_at'] ?? '') <= date('Y-m-d H:i:s')) {
        return [
            'allowed' => false,
            'http_status' => 410,
            'error' => 'This clip has expired under the 24-hour privacy rule.',
        ];
    }

    return ['allowed' => true, 'http_status' => 200];
}

if (PHP_SAPI !== 'cli' || realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    $recon_request_id = (int)($_GET['recon_request_id'] ?? 0);
    if ($recon_request_id <= 0) {
        send_json_response(['error' => 'Missing check ID.'], 422);
    }

    // Paid unlock & RA 10173 privacy rule: raw clip playback always requires an authenticated account
    // (no free unauthenticated share_token bypass).
    $current_user = require_authenticated_user($database_connection);
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    run_lightweight_expiry_maintenance($database_connection, $blurred_videos_directory);

    $video_lookup_query = $database_connection->prepare("
        SELECT recon_request_id, requester_user_id, claimed_by_scout_id, request_status,
               blurred_video_filename, video_expires_at
        FROM recon_requests
        WHERE recon_request_id = :recon_request_id
    ");
    $video_lookup_query->execute([':recon_request_id' => $recon_request_id]);
    $recon_record = $video_lookup_query->fetch();

    if (!$recon_record || empty($recon_record['blurred_video_filename'])) {
        send_json_response(['error' => 'Clip not found or already deleted after 24 hours.'], 404);
    }

    $access_decision = evaluate_blurred_video_stream_access(
        $database_connection,
        $recon_record,
        (int)$current_user['user_id'],
        (int)$current_user['is_admin'] === 1
    );
    if (empty($access_decision['allowed'])) {
        send_json_response(
            ['error' => (string)($access_decision['error'] ?? 'You are not allowed to view this clip.')],
            (int)($access_decision['http_status'] ?? 403)
        );
    }

    $safe_filename = basename((string)$recon_record['blurred_video_filename']);
    $video_file_path = $blurred_videos_directory . '/' . $safe_filename;
    if (!is_file($video_file_path)) {
        send_json_response(['error' => 'Clip file has already been deleted.'], 404);
    }

    $total_file_size = filesize($video_file_path);
    if ($total_file_size === false || $total_file_size <= 0) {
        send_json_response(['error' => 'Clip file is unreadable.'], 500);
    }

    header('Content-Type: video/mp4');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Accept-Ranges: bytes');
    header('X-Content-Type-Options: nosniff');

    $range_start = 0;
    $range_end = $total_file_size - 1;

    if (isset($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d+)-(\d*)/', (string)$_SERVER['HTTP_RANGE'], $range_matches)) {
        $range_start = (int)$range_matches[1];
        if ($range_matches[2] !== '') {
            $range_end = min($range_end, (int)$range_matches[2]);
        }
        if ($range_start > $range_end || $range_start >= $total_file_size) {
            http_response_code(416);
            header("Content-Range: bytes */{$total_file_size}");
            exit;
        }
        http_response_code(206);
        header("Content-Range: bytes {$range_start}-{$range_end}/{$total_file_size}");
    }

    $bytes_to_stream = ($range_end - $range_start) + 1;
    header('Content-Length: ' . $bytes_to_stream);

    $file_handle = fopen($video_file_path, 'rb');
    if ($file_handle === false) {
        exit;
    }

    fseek($file_handle, $range_start);
    $remaining_bytes = $bytes_to_stream;
    while ($remaining_bytes > 0 && !feof($file_handle)) {
        $chunk_size = min(8192, $remaining_bytes);
        $buffer = fread($file_handle, $chunk_size);
        if ($buffer === false) {
            break;
        }
        echo $buffer;
        $remaining_bytes -= strlen($buffer);
    }
    fclose($file_handle);
    exit;
}
