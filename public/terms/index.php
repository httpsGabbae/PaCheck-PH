<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/connect_database_and_load_current_user.php';
require_once dirname(__DIR__, 2) . '/shared/render_public_legal_document_page.php';

$active_legal = get_active_published_legal_versions($database_connection);
$terms = $active_legal['terms'];

render_public_legal_document_page(
    (string)($terms['title'] ?? 'PaCheck PH Terms and Conditions'),
    '/terms',
    (string)($terms['version'] ?? '1.0.0'),
    (string)($terms['effective_at'] ?? '2026-01-01 00:00:00'),
    (string)($terms['summary_of_changes'] ?? ''),
    (string)($terms['content_html'] ?? get_initial_pacheck_terms_v1_html()),
    [
        'introduction' => '1. Introduction & Acceptance',
        'eligibility' => '2. Eligibility & Age Rules',
        'registration' => '3. Account Responsibilities',
        'security' => '4. Account Security',
        'acceptable-use' => '5. Public-Street Filming Rules',
        'prohibited' => '6. Prohibited Activities',
        'ugc-ip' => '7. Content & Intellectual Property',
        'passes-rewards' => '8. Check Passes & Scout Points',
        'availability' => '9. Service Availability & AI Estimates',
        'suspension' => '10. Moderation & Termination',
        'third-party' => '11. Third-Party Services',
        'liability' => '12. Disclaimers & Liability',
        'disputes' => '13. Redress & Philippine Law',
        'amendments' => '14. Amendments & Updates',
        'contact' => '15. Contact Information',
    ]
);
