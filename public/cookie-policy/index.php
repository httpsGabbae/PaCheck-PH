<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';
require_once dirname(__DIR__, 2) . '/shared/render_public_legal_document_page.php';

$active_legal = get_active_published_legal_versions($database_connection);
$privacy = $active_legal['privacy'];

render_public_legal_document_page(
    'PaCheck PH Cookie & Browser Storage Policy',
    '/cookie-policy',
    (string)($privacy['version'] ?? '1.0.0'),
    (string)($privacy['effective_at'] ?? '2026-01-01 00:00:00'),
    'Exact inventory of strictly necessary cookies and local browser storage keys used by PaCheck PH (zero ad/analytics trackers).',
    get_pacheck_cookie_policy_html(),
    [
        'cookie-summary' => '1. Plain-Language Summary',
        'cookies-table' => '2. Cookies Set by PaCheck PH',
        'local-storage-table' => '3. Local Storage & Service Worker',
        'manage-cookies' => '4. How to Control or Clear Storage',
    ]
);
