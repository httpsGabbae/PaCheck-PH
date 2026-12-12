<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';
require_once dirname(__DIR__, 2) . '/shared/render_public_legal_document_page.php';

$active_legal = get_active_published_legal_versions($database_connection);
$privacy = $active_legal['privacy'];

render_public_legal_document_page(
    (string)($privacy['title'] ?? 'PaCheck PH Privacy Policy'),
    '/privacy',
    (string)($privacy['version'] ?? '1.0.0'),
    (string)($privacy['effective_at'] ?? '2026-01-01 00:00:00'),
    (string)($privacy['summary_of_changes'] ?? ''),
    (string)($privacy['content_html'] ?? get_initial_pacheck_privacy_v1_html()),
    [
        'overview' => '1. Overview & Data Controller',
        'data-inventory' => '2. Data Collected, Purpose & Lawful Basis',
        'automated-processing' => '3. Automated Processing & Face Blurring',
        'storage-security' => '4. Storage & Security Safeguards',
        'third-parties' => '5. Third Parties & Transfers',
        'cookies' => '6. Cookies & Local Storage',
        'rights' => '7. Your Rights Under RA 10173',
        'breach' => '8. 72-Hour Data Breach Notification',
        'minors' => '9. Minors Privacy',
        'updates-contact' => '10. Updates & Privacy Contact / DPO',
    ]
);
