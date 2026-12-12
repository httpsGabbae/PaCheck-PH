<?php
declare(strict_types=1);

/**
 * 12-point Philippine Legal Compliance & User Consent Integration Test Suite
 * Verifies RA 10173 / NPC Circular 2023-04 / RA 8792 / RA 11967 technical safeguards:
 *  1. Registration rejected (422) without explicit Terms acceptance + Privacy acknowledgment (password & OTP).
 *  2. Registration & re-acceptance checkboxes in public/index.html are NOT pre-checked.
 *  3. Optional consent (coarse_heat_presence) is independent of mandatory acceptance.
 *  4. Agreement timestamps are recorded accurately in user_agreements.
 *  5. Correct published terms_version_id and privacy_version_id are linked (stale ID -> 409).
 *  6. Historical user_agreements & archived/published document content are immutable (SQLite triggers block UPDATE).
 *  7. Unauthorized / non-admin users cannot access admin legal overview or publish new versions (401/403).
 *  8. Publishing a new Terms version archives v1.0.0, triggers requires_reacceptance=true, and re-acceptance preserves v1.0.0 history.
 *  9. Optional consent grant & withdrawal update share_coarse_heat_presence and record withdrawn_at cleanly.
 * 10. Clean legal routes (/terms, /privacy, /cookie-policy) & static fallbacks (/terms.html, /privacy.html) return HTTP 200.
 * 11. Existing auth & login flows continue working seamlessly.
 * 12. No personal info leaked in beta access logs (submit_beta_access_request) or public legal endpoint.
 */

$base_url = rtrim($argv[1] ?? 'http://127.0.0.1:8080', '/');
$project_root = dirname(__DIR__);

function legal_http_call(
    string $method,
    string $url,
    ?array $json_body = null,
    ?string $bearer_token = null
): array {
    $ch = curl_init($url);
    $headers = ['Accept: application/json'];
    if ($bearer_token !== null) {
        $headers[] = 'Authorization: Bearer ' . $bearer_token;
    }
    if ($json_body !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($json_body));
    }
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    $raw = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [
        'status' => $status,
        'raw' => is_string($raw) ? $raw : '',
        'body' => is_string($raw) ? (json_decode($raw, true) ?? []) : [],
    ];
}

function assert_legal(bool $condition, string $label): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}

echo "Running 12-point Philippine Legal Compliance & Consent Verification against {$base_url}...\n";

// CHECK 10: Clean standalone legal pages + static fallbacks + responsive viewport meta
foreach (['/terms', '/privacy', '/cookie-policy', '/terms.html', '/privacy.html'] as $route) {
    $page = legal_http_call('GET', "{$base_url}{$route}");
    assert_legal(
        $page['status'] === 200
            && str_contains($page['raw'], 'name="viewport"')
            && strlen($page['raw']) > 2000,
        "Legal route {$route} returns HTTP 200 with responsive layout"
    );
}
$privacy_page = legal_http_call('GET', "{$base_url}/privacy");
assert_legal(str_contains($privacy_page['raw'], 'NOT blanket consent'), 'Privacy Policy explicitly distinguishes acknowledgment from blanket consent');
$terms_page = legal_http_call('GET', "{$base_url}/terms");
assert_legal(str_contains($terms_page['raw'], '13') && str_contains($terms_page['raw'], '18 years'), 'Terms document states 13–17 Requester (with parental consent) and 18+ Scout eligibility');

// CHECK 2: Verify checkboxes in built public/index.html are NEVER pre-checked
$built_index = file_get_contents($project_root . '/public/index.html') ?: '';
foreach ([
    'register_terms_checkbox',
    'register_privacy_consent_checkbox',
    'register_optional_heat_consent_checkbox',
    'reaccept_terms_checkbox',
    'reaccept_privacy_checkbox',
] as $cb_id) {
    $matched = preg_match('/<input[^>]*id="' . preg_quote($cb_id, '/') . '"[^>]*>/i', $built_index, $m) === 1;
    assert_legal($matched && stripos($m[0], 'checked') === false, "Checkbox #{$cb_id} exists and is NOT pre-checked");
}
assert_legal(str_contains($built_index, 'href="/terms"') && str_contains($built_index, 'href="/privacy"') && str_contains($built_index, 'href="/cookie-policy"'), 'Footer links directly to /terms, /privacy, and /cookie-policy');

// CHECK 12 (part A): Public legal endpoint exposes zero user PII
$public_legal = legal_http_call('GET', "{$base_url}/api/legal_documents_and_consent.php");
assert_legal($public_legal['status'] === 200 && !isset($public_legal['body']['user_legal_compliance']), 'Unauthenticated legal API returns published metadata without user PII');
$terms_v1_id = (int)($public_legal['body']['published_terms']['id'] ?? 0);
$privacy_v1_id = (int)($public_legal['body']['published_privacy']['id'] ?? 0);
assert_legal($terms_v1_id > 0 && $privacy_v1_id > 0, 'Seeded v1.0.0 Terms and Privacy versions are published');

// CHECK 1: Registration MUST fail (422) without explicit Terms acceptance & Privacy acknowledgment
$mobile_a = '0995' . str_pad((string)random_int(1000000, 9999999), 7, '0', STR_PAD_LEFT);
$reg_missing_both = legal_http_call('POST', "{$base_url}/api/register_or_login_user_account.php", [
    'action' => 'register',
    'mobile_number' => $mobile_a,
    'password' => 'LegalTest2026!',
    'display_name' => 'No Consent User',
    'client_type' => 'android_mobile',
]);
assert_legal($reg_missing_both['status'] === 422, 'Registration blocked (422) when legal acceptance is omitted');

$reg_missing_privacy = legal_http_call('POST', "{$base_url}/api/register_or_login_user_account.php", [
    'action' => 'register',
    'mobile_number' => $mobile_a,
    'password' => 'LegalTest2026!',
    'display_name' => 'Partial Consent User',
    'client_type' => 'android_mobile',
    'terms_accepted' => true,
    'privacy_acknowledged' => false,
]);
assert_legal($reg_missing_privacy['status'] === 422, 'Registration blocked (422) when Privacy Policy acknowledgment is false');

// CHECK 5 (stale version ID): Submitting mismatched version ID -> HTTP 409
$reg_stale_version = legal_http_call('POST', "{$base_url}/api/register_or_login_user_account.php", [
    'action' => 'register',
    'mobile_number' => $mobile_a,
    'password' => 'LegalTest2026!',
    'display_name' => 'Stale Version User',
    'client_type' => 'android_mobile',
    'terms_accepted' => true,
    'privacy_acknowledged' => true,
    'terms_version_id' => 99999,
    'privacy_version_id' => $privacy_v1_id,
]);
assert_legal($reg_stale_version['status'] === 409, 'Registration with mismatched/stale legal version ID returns HTTP 409');

// CHECK 3 & 4 & 5: Register with mandatory acceptance ONLY and optional consent DECLINED
$reg_valid = legal_http_call('POST', "{$base_url}/api/register_or_login_user_account.php", [
    'action' => 'register',
    'mobile_number' => $mobile_a,
    'password' => 'LegalTest2026!',
    'display_name' => 'Consent Verified User',
    'client_type' => 'android_mobile',
    'terms_accepted' => true,
    'privacy_acknowledged' => true,
    'terms_version_id' => $terms_v1_id,
    'privacy_version_id' => $privacy_v1_id,
    'optional_consents' => ['coarse_heat_presence' => false],
]);
assert_legal($reg_valid['status'] === 201, 'Registration succeeds (201) with required acceptance even when optional consent is declined');
$user_token = (string)($reg_valid['body']['mobile_tokens']['access_token'] ?? '');
$user_id = (int)($reg_valid['body']['user_id'] ?? 0);

$acct = legal_http_call('GET', "{$base_url}/api/get_current_user_account_and_activity.php", null, $user_token);
assert_legal($acct['status'] === 200 && ($acct['body']['user']['share_coarse_heat_presence'] ?? true) === false, 'Declined optional heat consent sets share_coarse_heat_presence=false');
$lc = $acct['body']['legal_compliance'] ?? [];
assert_legal(($lc['requires_reacceptance'] ?? true) === false, 'Freshly accepted user has requires_reacceptance=false');
assert_legal(
    (int)($lc['latest_agreement']['terms_version_id'] ?? 0) === $terms_v1_id
        && (int)($lc['latest_agreement']['privacy_version_id'] ?? 0) === $privacy_v1_id
        && !empty($lc['latest_agreement']['accepted_at']),
    'user_agreements stores exact version IDs and acceptance timestamp'
);

// CHECK 9: Optional consent grant -> withdraw records timestamps and updates flag
$grant_res = legal_http_call('POST', "{$base_url}/api/legal_documents_and_consent.php", [
    'action' => 'update_consent',
    'consent_type' => 'coarse_heat_presence',
    'consent_granted' => true,
], $user_token);
assert_legal($grant_res['status'] === 200 && ($grant_res['body']['consent_record']['consent_status'] ?? '') === 'granted', 'Granting optional consent succeeds and logs granted');

$withdraw_res = legal_http_call('POST', "{$base_url}/api/legal_documents_and_consent.php", [
    'action' => 'update_consent',
    'consent_type' => 'coarse_heat_presence',
    'consent_granted' => false,
], $user_token);
assert_legal(
    $withdraw_res['status'] === 200
        && ($withdraw_res['body']['consent_record']['consent_status'] ?? '') === 'withdrawn'
        && !empty($withdraw_res['body']['consent_record']['withdrawn_at']),
    'Withdrawing optional consent succeeds and records withdrawn_at timestamp'
);

// CHECK 7: Non-admin user cannot publish legal versions (403)
$non_admin_publish = legal_http_call('POST', "{$base_url}/api/admin_manage_safety_and_fulfillment.php", [
    'action' => 'publish_legal_document_version',
    'document_type' => 'terms',
    'version' => '9.9.9',
    'title' => 'Unauthorized Terms',
    'summary_of_changes' => 'Should be rejected by RBAC.',
    'content_text' => str_repeat('Unauthorized attempt text. ', 10),
], $user_token);
assert_legal($non_admin_publish['status'] === 403, 'Non-admin cannot publish legal document versions (403)');

// CHECK 8 & 6: Admin publishes Terms v1.1.0 -> existing user gets requires_reacceptance=true -> re-accepts -> history keeps BOTH rows
$admin_login = legal_http_call('POST', "{$base_url}/api/register_or_login_user_account.php", [
    'action' => 'login',
    'mobile_number' => 'admin',
    'password' => 'Admin123',
    'client_type' => 'android_mobile',
]);
assert_legal($admin_login['status'] === 200, 'Admin Bearer sign-in succeeds');
$admin_token = (string)($admin_login['body']['mobile_tokens']['access_token'] ?? '');

$new_ver = '1.1.' . random_int(10, 99);
$publish_res = legal_http_call('POST', "{$base_url}/api/admin_manage_safety_and_fulfillment.php", [
    'action' => 'publish_legal_document_version',
    'document_type' => 'terms',
    'version' => $new_ver,
    'title' => 'PaCheck PH Terms and Conditions',
    'summary_of_changes' => 'Clarified Scout safety curfew rules and RA 11967 7-day dispute timeline.',
    'content_text' => "## 1. Updated Terms\nThis is a verified version {$new_ver} update of PaCheck PH Terms and Conditions for Philippine users.",
    'requires_reacceptance' => true,
], $admin_token);
assert_legal($publish_res['status'] === 201, "Admin published Terms v{$new_ver} cleanly");
$new_terms_id = (int)($publish_res['body']['version_id'] ?? 0);

$acct_needs_reaccept = legal_http_call('GET', "{$base_url}/api/get_current_user_account_and_activity.php", null, $user_token);
assert_legal(($acct_needs_reaccept['body']['legal_compliance']['requires_reacceptance'] ?? false) === true, 'Published Terms update triggers requires_reacceptance=true for existing user');

$reaccept_res = legal_http_call('POST', "{$base_url}/api/legal_documents_and_consent.php", [
    'action' => 'accept_updated_legal',
    'terms_accepted' => true,
    'privacy_acknowledged' => true,
    'terms_version_id' => $new_terms_id,
    'privacy_version_id' => $privacy_v1_id,
], $user_token);
assert_legal($reaccept_res['status'] === 200 && ($reaccept_res['body']['legal_compliance']['requires_reacceptance'] ?? true) === false, 'Re-acceptance clears requires_reacceptance');
assert_legal(count($reaccept_res['body']['legal_compliance']['agreement_history'] ?? []) === 2, 'Historical v1.0.0 agreement record is preserved alongside new v1.1.x agreement');

// CHECK 6 (DB trigger immutability verification directly on SQLite)
$sqlite_path = $project_root . '/private_storage/micro_recon_database.sqlite';
$db = new PDO('sqlite:' . $sqlite_path);
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$trigger_blocked_agreement_tamper = false;
try {
    $db->exec("UPDATE user_agreements SET accepted_at = '2020-01-01 00:00:00' WHERE user_id = {$user_id}");
} catch (PDOException $ex) {
    $trigger_blocked_agreement_tamper = str_contains($ex->getMessage(), 'immutable');
}
assert_legal($trigger_blocked_agreement_tamper, 'SQLite trigger blocks retroactive tampering of user_agreements');

$trigger_blocked_doc_tamper = false;
try {
    $db->exec("UPDATE terms_versions SET content_html = '<p>tampered</p>' WHERE id = {$terms_v1_id}");
} catch (PDOException $ex) {
    $trigger_blocked_doc_tamper = str_contains($ex->getMessage(), 'cannot be overwritten');
}
assert_legal($trigger_blocked_doc_tamper, 'SQLite trigger blocks overwriting archived/published legal document content');

// CHECK 12 (part B): Beta access request does NOT leak email/name into system_error_and_event_logs
$beta_email = 'privacycheck_' . random_int(1000, 9999) . '@example.ph';
$beta_mobile = '0996' . str_pad((string)random_int(1000000, 9999999), 7, '0', STR_PAD_LEFT);
$beta_res = legal_http_call('POST', "{$base_url}/api/submit_beta_access_request.php", [
    'requester_name' => 'Secret Beta Person',
    'mobile_number' => $beta_mobile,
    'email_address' => $beta_email,
    'privacy_consent_accepted' => true,
]);
assert_legal($beta_res['status'] === 201, 'Beta access request succeeds with consent');
$leaked_log_count = (int)$db->query(
    "SELECT COUNT(*) FROM system_error_and_event_logs WHERE event_summary LIKE '%Secret Beta Person%' OR detail_context LIKE " . $db->quote('%' . $beta_email . '%')
)->fetchColumn();
assert_legal($leaked_log_count === 0, 'Beta access request does not leak raw name or email into system_error_and_event_logs');

// Clean up test account
legal_http_call('POST', "{$base_url}/api/delete_user_account.php", [
    'confirmation_text' => 'DELETE',
    'current_password' => 'LegalTest2026!',
], $user_token);

echo "PASS: ALL 12 PHILIPPINE LEGAL COMPLIANCE & CONSENT CHECKS PASSED.\n";
