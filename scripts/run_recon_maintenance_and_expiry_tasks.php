<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/shared/connect_database_and_load_current_user.php';

run_lightweight_expiry_maintenance($database_connection, $blurred_videos_directory, true);
echo 'Recon maintenance and 24-hour privacy expiry completed at ' . date('Y-m-d H:i:s') . " PHT\n";
