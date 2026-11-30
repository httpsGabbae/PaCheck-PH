<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Manila');

$project_root_directory = dirname(__DIR__);
$private_storage_directory = $project_root_directory . '/private_storage';
$raw_uploads_directory = $private_storage_directory . '/raw_uploads_temp';
$blurred_videos_directory = $private_storage_directory . '/blurred_recon_videos';
$sqlite_database_path = $private_storage_directory . '/micro_recon_database.sqlite';

foreach ([$private_storage_directory, $raw_uploads_directory, $blurred_videos_directory] as $required_directory) {
    if (!is_dir($required_directory)) {
        mkdir($required_directory, 0750, true);
    }
}

$database_connection = new PDO('sqlite:' . $sqlite_database_path);
$database_connection->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$database_connection->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$database_connection->exec('PRAGMA journal_mode = WAL;');
$database_connection->exec('PRAGMA busy_timeout = 5000;');
$database_connection->exec('PRAGMA foreign_keys = ON;');

$database_connection->exec("
CREATE TABLE IF NOT EXISTS user_accounts (
    user_id INTEGER PRIMARY KEY AUTOINCREMENT,
    mobile_number TEXT NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    display_name TEXT NOT NULL,
    check_pass_balance INTEGER NOT NULL DEFAULT 0,
    earned_reward_points INTEGER NOT NULL DEFAULT 0,
    scout_approved_streak_count INTEGER NOT NULL DEFAULT 0,
    total_approved_clips INTEGER NOT NULL DEFAULT 0,
    is_scout_on_duty INTEGER NOT NULL DEFAULT 0,
    last_known_latitude REAL NULL,
    last_known_longitude REAL NULL,
    last_location_updated_at TEXT NULL,
    last_ip_address TEXT NULL,
    device_fingerprint_hash TEXT NULL,
    dispute_count_last_30_days INTEGER NOT NULL DEFAULT 0,
    is_account_suspended INTEGER NOT NULL DEFAULT 0,
    is_admin INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS approved_points_of_interest (
    point_of_interest_id INTEGER PRIMARY KEY AUTOINCREMENT,
    location_name TEXT NOT NULL UNIQUE,
    district_label TEXT NOT NULL,
    exterior_vantage_note TEXT NOT NULL,
    latitude REAL NOT NULL,
    longitude REAL NOT NULL,
    allowed_radius_meters INTEGER NOT NULL DEFAULT 200,
    guard_cancellation_count INTEGER NOT NULL DEFAULT 0,
    is_active INTEGER NOT NULL DEFAULT 1
);

CREATE TABLE IF NOT EXISTS recon_requests (
    recon_request_id INTEGER PRIMARY KEY AUTOINCREMENT,
    requester_user_id INTEGER NOT NULL,
    claimed_by_scout_id INTEGER NULL,
    point_of_interest_id INTEGER NOT NULL,
    recon_tag TEXT NOT NULL CHECK (recon_tag IN ('queue_length', 'street_flood_level', 'store_open_status', 'crowd_density', 'road_traffic', 'weather_power')),
    requester_note TEXT NULL,
    request_status TEXT NOT NULL DEFAULT 'open' CHECK (request_status IN ('open', 'claimed', 'processing_video', 'submitted', 'approved', 'disputed', 'expired', 'cancelled_unsafe')),
    pass_cost_count INTEGER NOT NULL DEFAULT 1,
    scout_reward_points INTEGER NOT NULL DEFAULT 15,
    recording_session_token TEXT NULL,
    recording_token_expires_at TEXT NULL,
    blurred_video_filename TEXT NULL,
    video_expires_at TEXT NULL,
    scout_quick_verdict TEXT NULL,
    ai_match_status TEXT NULL,
    ai_match_score REAL NULL,
    ai_match_summary TEXT NULL,
    scout_claim_latitude REAL NULL,
    scout_claim_longitude REAL NULL,
    scout_gps_accuracy_meters INTEGER NULL,
    device_orientation_delta_degrees INTEGER NULL,
    dispute_reason TEXT NULL,
    created_at TEXT NOT NULL,
    request_expires_at TEXT NOT NULL,
    claimed_at TEXT NULL,
    claim_expires_at TEXT NULL,
    submitted_at TEXT NULL,
    resolved_at TEXT NULL,
    FOREIGN KEY (requester_user_id) REFERENCES user_accounts(user_id),
    FOREIGN KEY (claimed_by_scout_id) REFERENCES user_accounts(user_id),
    FOREIGN KEY (point_of_interest_id) REFERENCES approved_points_of_interest(point_of_interest_id)
);

CREATE INDEX IF NOT EXISTS index_open_recon_requests ON recon_requests (request_status, request_expires_at);
CREATE INDEX IF NOT EXISTS index_claimed_recon_requests ON recon_requests (request_status, claim_expires_at);

CREATE TABLE IF NOT EXISTS account_activity_ledger (
    ledger_entry_id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    bucket_type TEXT NOT NULL CHECK (bucket_type IN ('check_pass', 'scout_reward_points')),
    entry_type TEXT NOT NULL CHECK (entry_type IN ('pass_purchase', 'beta_grant', 'request_hold', 'request_refund', 'scout_clip_reward', 'scout_streak_bonus', 'voucher_redemption', 'redemption_refund')),
    amount_delta INTEGER NOT NULL,
    related_recon_request_id INTEGER NULL,
    external_payment_reference TEXT NULL,
    created_at TEXT NOT NULL,
    FOREIGN KEY (user_id) REFERENCES user_accounts(user_id)
);

CREATE TABLE IF NOT EXISTS manual_pass_bundle_topups (
    topup_id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    bundle_label TEXT NOT NULL,
    pass_count INTEGER NOT NULL,
    amount_php INTEGER NOT NULL,
    gcash_reference_number TEXT NOT NULL UNIQUE,
    topup_status TEXT NOT NULL DEFAULT 'pending' CHECK (topup_status IN ('pending', 'approved', 'rejected')),
    reviewed_by_admin_id INTEGER NULL,
    created_at TEXT NOT NULL,
    reviewed_at TEXT NULL,
    FOREIGN KEY (user_id) REFERENCES user_accounts(user_id)
);

CREATE TABLE IF NOT EXISTS community_spot_suggestions (
    suggestion_id INTEGER PRIMARY KEY AUTOINCREMENT,
    submitted_by_user_id INTEGER NOT NULL,
    location_name TEXT NOT NULL,
    district_label TEXT NOT NULL,
    exterior_vantage_note TEXT NOT NULL,
    latitude REAL NOT NULL,
    longitude REAL NOT NULL,
    suggestion_status TEXT NOT NULL DEFAULT 'pending' CHECK (suggestion_status IN ('pending', 'approved', 'rejected')),
    reviewed_by_admin_id INTEGER NULL,
    created_at TEXT NOT NULL,
    reviewed_at TEXT NULL,
    FOREIGN KEY (submitted_by_user_id) REFERENCES user_accounts(user_id)
);

CREATE TABLE IF NOT EXISTS reward_voucher_inventory (
    voucher_inventory_id INTEGER PRIMARY KEY AUTOINCREMENT,
    reward_label TEXT NOT NULL,
    point_cost INTEGER NOT NULL,
    voucher_code TEXT NOT NULL UNIQUE,
    claimed_by_scout_id INTEGER NULL,
    claimed_at TEXT NULL,
    FOREIGN KEY (claimed_by_scout_id) REFERENCES user_accounts(user_id)
);

CREATE INDEX IF NOT EXISTS index_available_vouchers ON reward_voucher_inventory (reward_label, claimed_by_scout_id);

CREATE TABLE IF NOT EXISTS reward_redemption_requests (
    redemption_id INTEGER PRIMARY KEY AUTOINCREMENT,
    scout_user_id INTEGER NOT NULL,
    redemption_type TEXT NOT NULL CHECK (redemption_type IN ('prepaid_mobile_load', 'merchant_egc_voucher')),
    reward_label TEXT NOT NULL,
    point_cost INTEGER NOT NULL,
    recipient_mobile_number TEXT NOT NULL,
    voucher_inventory_id INTEGER NULL,
    fulfillment_status TEXT NOT NULL DEFAULT 'pending' CHECK (fulfillment_status IN ('pending', 'fulfilled', 'rejected')),
    external_fulfillment_reference TEXT NULL,
    created_at TEXT NOT NULL,
    fulfilled_at TEXT NULL,
    FOREIGN KEY (scout_user_id) REFERENCES user_accounts(user_id),
    FOREIGN KEY (voucher_inventory_id) REFERENCES reward_voucher_inventory(voucher_inventory_id)
);

CREATE TABLE IF NOT EXISTS system_safety_settings (
    setting_key TEXT PRIMARY KEY,
    setting_value TEXT NOT NULL,
    updated_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS ai_restricted_area_cache (
    coordinate_cell_key TEXT PRIMARY KEY,
    latitude REAL NOT NULL,
    longitude REAL NOT NULL,
    is_allowed INTEGER NOT NULL,
    zone_kind TEXT NOT NULL CHECK (zone_kind IN ('public', 'restricted', 'private')),
    zone_label TEXT NOT NULL,
    district_label TEXT NOT NULL,
    reason_text TEXT NOT NULL,
    south_lat REAL NULL,
    north_lat REAL NULL,
    west_lng REAL NULL,
    east_lng REAL NULL,
    verified_by TEXT NOT NULL,
    cached_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS system_error_and_event_logs (
    log_id INTEGER PRIMARY KEY AUTOINCREMENT,
    severity TEXT NOT NULL CHECK (severity IN ('error', 'warning', 'info')),
    source_component TEXT NOT NULL,
    event_summary TEXT NOT NULL,
    detail_context TEXT NULL,
    actor_user_id INTEGER NULL,
    client_ip_address TEXT NULL,
    created_at TEXT NOT NULL
);

CREATE INDEX IF NOT EXISTS index_system_logs_created ON system_error_and_event_logs (created_at DESC);
CREATE INDEX IF NOT EXISTS index_system_logs_severity ON system_error_and_event_logs (severity, created_at DESC);
");

// Safe v1 -> v2 column upgrades when re-running against an existing SQLite file.
$existing_user_columns = array_column($database_connection->query('PRAGMA table_info(user_accounts)')->fetchAll(), 'name');
if (!in_array('scout_approved_streak_count', $existing_user_columns, true)) {
    $database_connection->exec('ALTER TABLE user_accounts ADD COLUMN scout_approved_streak_count INTEGER NOT NULL DEFAULT 0');
}
if (!in_array('total_approved_clips', $existing_user_columns, true)) {
    $database_connection->exec('ALTER TABLE user_accounts ADD COLUMN total_approved_clips INTEGER NOT NULL DEFAULT 0');
}
$existing_request_columns = array_column($database_connection->query('PRAGMA table_info(recon_requests)')->fetchAll(), 'name');
if (!in_array('scout_quick_verdict', $existing_request_columns, true)) {
    $database_connection->exec('ALTER TABLE recon_requests ADD COLUMN scout_quick_verdict TEXT NULL');
}

$current_manila_time = date('Y-m-d H:i:s');

$default_safety_settings = [
    ['is_typhoon_pause_enabled', '0'],
    ['curfew_start_hour', '22'],
    ['curfew_end_hour', '5'],
    ['max_passes_per_account', '20'],
];

$insert_setting_query = $database_connection->prepare("
    INSERT OR IGNORE INTO system_safety_settings (setting_key, setting_value, updated_at)
    VALUES (:setting_key, :setting_value, :updated_at)
");

foreach ($default_safety_settings as [$setting_key, $setting_value]) {
    $insert_setting_query->execute([
        ':setting_key' => $setting_key,
        ':setting_value' => $setting_value,
        ':updated_at' => $current_manila_time,
    ]);
}

$approved_public_locations = [
    ['UST Espana Gate 2 Sidewalk', 'U-Belt Manila', 'Film from the public Espana Blvd sidewalk facing the gate queue and street gutter.', 14.609500, 120.989600, 200],
    ['LRT-2 Recto Station South Entrance', 'U-Belt Manila', 'Film from the public street sidewalk facing the entrance stairs and commuter line.', 14.603400, 120.983500, 200],
    ['Morayta Footbridge & P. Paredes Corner', 'U-Belt Manila', 'Film street flood depth and pedestrian crossing from the public corner sidewalk.', 14.604200, 120.988500, 200],
    ['LTO East Avenue Main Public Gate', 'Quezon City', 'Film the exterior public sidewalk line outside the gate only; do not enter the compound.', 14.644800, 121.045400, 200],
    ['MRT-3 Ayala Station Northbound Entry', 'Makati CBD', 'Film the exterior commuter line from the public EDSA/Ayala sidewalk.', 14.549100, 121.028100, 200],
    ['BGC High Street Central Amphitheater Walk', 'BGC Taguig', 'Film open public walkway crowd density or rain conditions from the pedestrian strip.', 14.550800, 121.050100, 200],
    ['DFA Aseana Exterior Sidewalk Queue', 'Paranaque', 'Film from Macapagal Blvd public sidewalk only; stay outside security barricades.', 14.525600, 120.990400, 200],
    ['SM North EDSA Skygarden Jeepney Bay', 'Quezon City', 'Film open-air commuter queue from the public walkway outside the terminal.', 14.656500, 121.030500, 200],
];

$insert_location_query = $database_connection->prepare("
    INSERT OR IGNORE INTO approved_points_of_interest
        (location_name, district_label, exterior_vantage_note, latitude, longitude, allowed_radius_meters, is_active)
    VALUES
        (:location_name, :district_label, :exterior_vantage_note, :latitude, :longitude, :allowed_radius_meters, 1)
");

foreach ($approved_public_locations as $location_row) {
    $insert_location_query->execute([
        ':location_name' => $location_row[0],
        ':district_label' => $location_row[1],
        ':exterior_vantage_note' => $location_row[2],
        ':latitude' => $location_row[3],
        ':longitude' => $location_row[4],
        ':allowed_radius_meters' => $location_row[5],
    ]);
}

$demo_accounts = [
    ['09171110001', 'beta1234', 'Bea Requester (Beta)', 5, 0, 0],
    ['09172220002', 'beta1234', 'Marco Scout (Beta)', 2, 45, 0],
    ['09179990009', 'admin1234', 'Ops Admin', 10, 0, 1],
    ['admin', 'Admin123', 'PaCheck PH Admin', 20, 0, 1],
];

$insert_user_query = $database_connection->prepare("
    INSERT OR IGNORE INTO user_accounts
        (mobile_number, password_hash, display_name, check_pass_balance, earned_reward_points, is_admin, created_at)
    VALUES
        (:mobile_number, :password_hash, :display_name, :check_pass_balance, :earned_reward_points, :is_admin, :created_at)
");

foreach ($demo_accounts as $account_row) {
    $insert_user_query->execute([
        ':mobile_number' => $account_row[0],
        ':password_hash' => password_hash($account_row[1], PASSWORD_DEFAULT),
        ':display_name' => $account_row[2],
        ':check_pass_balance' => $account_row[3],
        ':earned_reward_points' => $account_row[4],
        ':is_admin' => $account_row[5],
        ':created_at' => $current_manila_time,
    ]);
}

// Keep the fixed admin account active with admin privileges and its configured password on re-init.
$ensure_fixed_admin_query = $database_connection->prepare("
    UPDATE user_accounts
    SET password_hash = :password_hash,
        is_admin = 1,
        is_account_suspended = 0
    WHERE mobile_number = 'admin'
");
$ensure_fixed_admin_query->execute([
    ':password_hash' => password_hash('Admin123', PASSWORD_DEFAULT),
]);

$starter_beta_vouchers = [
    ['7-Eleven CLiQQ 50 PHP eGC', 50, 'BETA-711-50-A101'],
    ['7-Eleven CLiQQ 50 PHP eGC', 50, 'BETA-711-50-A102'],
    ['7-Eleven CLiQQ 50 PHP eGC', 50, 'BETA-711-50-A103'],
    ['Jollibee 50 PHP eGC', 50, 'BETA-JFC-50-B201'],
    ['Jollibee 50 PHP eGC', 50, 'BETA-JFC-50-B202'],
    ['Jollibee 50 PHP eGC', 50, 'BETA-JFC-50-B203'],
    ['GrabFood 100 PHP eGC', 100, 'BETA-GRB-100-C301'],
    ['GrabFood 100 PHP eGC', 100, 'BETA-GRB-100-C302'],
];

$insert_voucher_query = $database_connection->prepare("
    INSERT OR IGNORE INTO reward_voucher_inventory (reward_label, point_cost, voucher_code)
    VALUES (:reward_label, :point_cost, :voucher_code)
");

foreach ($starter_beta_vouchers as $voucher_row) {
    $insert_voucher_query->execute([
        ':reward_label' => $voucher_row[0],
        ':point_cost' => $voucher_row[1],
        ':voucher_code' => $voucher_row[2],
    ]);
}

$existing_log_count = (int)$database_connection->query('SELECT COUNT(*) FROM system_error_and_event_logs')->fetchColumn();
if ($existing_log_count === 0) {
    $seed_boot_log = $database_connection->prepare("
        INSERT INTO system_error_and_event_logs (severity, source_component, event_summary, detail_context, created_at)
        VALUES ('info', 'database_init', 'PaCheck PH SQLite database and admin console initialized', 'All tables, safety defaults, and seeded accounts verified.', :created_at)
    ");
    $seed_boot_log->execute([':created_at' => $current_manila_time]);
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    echo "Micro-Recon SQLite database ready at: {$sqlite_database_path}\n";
}
