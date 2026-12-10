<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';

// Strict RA 10173 public share headers: prevent search-engine indexing and third-party CDN caching beyond 24h expiry.
if (PHP_SAPI !== 'cli') {
    header('X-Robots-Tag: noindex, nofollow, noarchive');
    header('Pragma: no-cache');
}

function build_shared_sighting_preview_result(
    PDO $database_connection,
    int $sighting_id,
    int $viewer_user_id = 0,
    bool $viewer_is_admin = false
): array {
    if ($sighting_id <= 0) {
        return ['http_status' => 422, 'payload' => ['error' => 'Provide a valid sighting ID.']];
    }

    $lookup_query = $database_connection->prepare("
        SELECT r.recon_request_id, r.requester_user_id, r.claimed_by_scout_id, r.recon_tag,
               r.scout_quick_verdict, r.request_status, r.submitted_at, r.video_expires_at,
               r.blurred_video_filename, p.location_name, p.district_label
        FROM recon_requests r
        JOIN approved_points_of_interest p ON p.point_of_interest_id = r.point_of_interest_id
        WHERE r.recon_request_id = :sighting_id
        LIMIT 1
    ");
    $lookup_query->execute([':sighting_id' => $sighting_id]);
    $sighting_row = $lookup_query->fetch();

    if (!$sighting_row) {
        return ['http_status' => 404, 'payload' => ['error' => 'Sighting link not found.']];
    }

    $status_value = (string)$sighting_row['request_status'];
    $submitted_at = (string)($sighting_row['submitted_at'] ?? '');
    $video_expires_at = (string)($sighting_row['video_expires_at'] ?? '');
    $current_manila_time = date('Y-m-d H:i:s');
    $cutoff_24h_time = date('Y-m-d H:i:s', time() - 86400);

    $original_requester_id = (int)$sighting_row['requester_user_id'];
    $filming_scout_id = isset($sighting_row['claimed_by_scout_id']) ? (int)$sighting_row['claimed_by_scout_id'] : 0;
    $is_owner_or_scout_or_admin =
        $viewer_user_id > 0 &&
        ($viewer_is_admin || $original_requester_id === $viewer_user_id || $filming_scout_id === $viewer_user_id);

    $is_shareable_status = $is_owner_or_scout_or_admin
        ? in_array($status_value, ['submitted', 'approved'], true)
        : $status_value === 'approved';
    $is_expired =
        $submitted_at === '' ||
        $submitted_at <= $cutoff_24h_time ||
        ($video_expires_at !== '' && $video_expires_at <= $current_manila_time);

    if (!$is_shareable_status || $is_expired) {
        return [
            'http_status' => 410,
            'payload' => ['error' => 'This sighting link has expired or is not yet approved for sharing.'],
        ];
    }

    $submitted_epoch = strtotime($submitted_at) ?: time();
    $minutes_ago = max(1, (int)round((time() - $submitted_epoch) / 60));
    $has_playable_video = !empty($sighting_row['blurred_video_filename']) && $video_expires_at > $current_manila_time;

    $already_unlocked =
        $viewer_user_id > 0 &&
        !$is_owner_or_scout_or_admin &&
        $status_value === 'approved' &&
        has_user_unlocked_recon_clip($database_connection, $sighting_id, $viewer_user_id);

    $can_watch_video = $has_playable_video && ($is_owner_or_scout_or_admin || $already_unlocked);
    $is_within_unlock_window =
        $status_value === 'approved' &&
        $has_playable_video &&
        is_recon_clip_within_fresh_unlock_window($submitted_at);
    $can_unlock_for_pass = !$can_watch_video && $is_within_unlock_window;
    $is_verdict_locked = !$can_watch_video;

    // Strictly return anonymized metadata; quick verdict stays hidden until viewer owns or unlocks the clip.
    return [
        'http_status' => 200,
        'payload' => [
            'sighting_id' => (int)$sighting_row['recon_request_id'],
            'location_name' => (string)$sighting_row['location_name'],
            'district_label' => (string)$sighting_row['district_label'],
            'recon_tag' => (string)$sighting_row['recon_tag'],
            'scout_quick_verdict' => $is_verdict_locked
                ? 'Unlock clip to view'
                : (string)($sighting_row['scout_quick_verdict'] ?? 'Street checked'),
            'is_verdict_locked' => $is_verdict_locked,
            'submitted_at' => $submitted_at,
            'minutes_ago' => $minutes_ago,
            'expires_at' => $video_expires_at !== '' ? $video_expires_at : date('Y-m-d H:i:s', $submitted_epoch + 86400),
            'requires_sign_in_for_video' => true,
            'can_watch_video' => $can_watch_video,
            'already_unlocked' => $already_unlocked,
            'can_unlock_for_pass' => $can_unlock_for_pass,
            'unlock_pass_cost' => 1,
            'unlock_window_expired' => !$can_watch_video && !$is_within_unlock_window,
        ],
    ];
}

if (PHP_SAPI !== 'cli' || realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        send_json_response(['error' => 'Use GET to preview a 24-hour sighting link.'], 405);
    }

    $viewer_user_id = (int)(resolve_authenticated_user_id_from_session_or_bearer($database_connection) ?? 0);
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    $viewer_is_admin = false;
    if ($viewer_user_id > 0) {
        $admin_check = $database_connection->prepare('SELECT is_admin FROM user_accounts WHERE user_id = :user_id');
        $admin_check->execute([':user_id' => $viewer_user_id]);
        $viewer_is_admin = (int)$admin_check->fetchColumn() === 1;
    }

    $sighting_id = isset($_GET['sighting_id']) ? (int)$_GET['sighting_id'] : 0;
    $preview_result = build_shared_sighting_preview_result(
        $database_connection,
        $sighting_id,
        $viewer_user_id,
        $viewer_is_admin
    );
    send_json_response($preview_result['payload'], (int)$preview_result['http_status']);
}
