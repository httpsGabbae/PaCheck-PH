<?php
declare(strict_types=1);

/**
 * Philippine Data Privacy (RA 10173 / NPC Circulars 2023-04, 16-03, 2022-04),
 * Electronic Commerce (RA 8792), and Internet Transactions (RA 11967)
 * versioned legal document storage, immutable user agreements, and granular consent helpers.
 */

function get_pacheck_optional_consent_definitions(): array
{
    return [
        'coarse_heat_presence' => [
            'consent_type' => 'coarse_heat_presence',
            'label' => 'Coarse Area-Activity Map Presence',
            'purpose' => 'Include your approximate (~650m grid cell) Scout presence in aggregated public area-activity circles when you are On Duty. Exact GPS coordinates and personal identity are never shown to other users.',
            'lawful_basis' => 'Consent (RA 10173, Sec. 12(a); NPC Circular No. 2023-04)',
            'default_status' => 'declined',
            'is_optional' => true,
        ],
    ];
}

function get_initial_pacheck_terms_v1_html(): string
{
    return <<<'HTML'
<section id="introduction">
  <h2>1. Introduction &amp; Acceptance of Terms</h2>
  <p>Welcome to <strong>PaCheck PH</strong> (operated by <strong>PaCheck PH (Pilot Operator)</strong> — <em>[PLACEHOLDER: Legal Entity Name / DTI or SEC Registration Number]</em>, <em>[PLACEHOLDER: Registered Philippine Business Address]</em>). These Terms and Conditions (&ldquo;Terms&rdquo;) govern your access to and use of the PaCheck PH web application, mobile application, and related services (the &ldquo;Platform&rdquo;).</p>
  <p>PaCheck PH connects <strong>Requesters</strong> who need recent visual information about public outdoor street conditions in the Philippines with nearby contributors (&ldquo;<strong>Scouts</strong>&rdquo;) who capture and upload silent 3-second exterior street clips.</p>
  <p>By affirmatively checking the Terms acceptance box and creating an account, or by accepting updated Terms when prompted, you enter into a binding electronic agreement under the <strong>Electronic Commerce Act of 2000 (Republic Act No. 8792)</strong>. If you do not agree to these Terms, do not register for or use the Platform. Accepting these Terms is distinct from optional data-processing consents, which are managed separately under our <a href="/privacy">Privacy Policy</a>.</p>
</section>

<section id="eligibility">
  <h2>2. Eligibility &amp; Age Requirements</h2>
  <ul>
    <li><strong>Requesters (13–17 years old with Parental/Guardian Consent, or 18+):</strong> Users aged <strong>18 years and older</strong> may register and use Requester Mode independently. Minors aged <strong>13 to 17 years</strong> may use <strong>Requester Mode only</strong> with the verifiable consent and supervision of a parent or legal guardian, who accepts full responsibility for the minor&rsquo;s compliance with these Terms. Children under 13 may not use PaCheck PH.</li>
    <li><strong>Scouts (Strictly 18 Years or Older):</strong> Because Scout Mode involves physically traveling to public streets, operating a mobile camera outdoors, navigating real-world safety hazards, and earning redeemable rewards, <strong>you must be at least 18 years old</strong> and legally capable of entering into contracts under the Civil Code of the Philippines to activate Scout Mode or submit video clips.</li>
    <li><strong>Geographic Scope:</strong> Street check pins and Scout recordings are restricted strictly to public locations within the Republic of the Philippines.</li>
  </ul>
</section>

<section id="registration">
  <h2>3. User Registration &amp; Account Responsibilities</h2>
  <ul>
    <li>You must register using an active 11-digit Philippine mobile number (<code>09XXXXXXXXX</code>) and provide an accurate display name. During closed-beta periods, registration may require prior allowlist approval.</li>
    <li>Each individual should maintain only one active account. Creating duplicate accounts to claim your own requests, farm Check Passes, or manipulate Scout rewards is prohibited and monitored via server-side anti-collusion safeguards.</li>
    <li><strong>Strict Mode Separation:</strong> Users operate in either <em>Requester Mode</em> or <em>Scout Mode</em> at any given time. You cannot submit new requests while On Duty in Scout Mode, cannot claim checks while Off Duty, and cannot exit Scout Mode while holding an active claimed assignment until you upload or safely withdraw it.</li>
  </ul>
</section>

<section id="security">
  <h2>4. Account Security &amp; Unauthorized Access</h2>
  <p>You are responsible for safeguarding your password, SMS verification codes (OTPs), and mobile device sessions. PaCheck PH hashes passwords and mobile session tokens on the server, rotates refresh tokens, and rate-limits failed logins and OTP attempts. Notify us immediately at <a href="mailto:support@pacheck.ph">support@pacheck.ph</a> if you suspect unauthorized access. You are responsible for actions taken through your account prior to notifying us of compromise.</p>
</section>

<section id="acceptable-use">
  <h2>5. Acceptable Use &amp; Public-Street Filming Rules</h2>
  <ul>
    <li><strong>Public Exteriors Only:</strong> Scouts may film only open, publicly accessible outdoor locations (public roads, sidewalks, bridges, commuter queues, open plazas, public storefront exteriors, flood/weather views).</li>
    <li><strong>Silent 3-Second Clips Only:</strong> Audio recording is strictly disabled and stripped on the server in respect of the <strong>Anti-Wiretapping Act (Republic Act No. 4200)</strong> and bystander privacy. Never attempt to upload pre-recorded gallery files or clips with hidden audio.</li>
    <li><strong>Scout Physical Safety First:</strong> Scouts must obey traffic laws, local ordinances, and private security directives. If a guard, property owner, bystander, weather event, or unsafe condition makes filming unsafe, stop immediately and use <strong>Safe Withdrawal</strong> with zero account penalty.</li>
    <li><strong>Weather &amp; Curfew Pauses:</strong> Live requests and Scout claims are automatically paused during administrator-activated typhoon warnings and configured nighttime safety curfew hours (Philippine Standard Time).</li>
  </ul>
</section>

<section id="prohibited">
  <h2>6. Prohibited Activities &amp; Misuse</h2>
  <p>You agree <strong>never</strong> to use PaCheck PH to:</p>
  <ul>
    <li>Enter private property without permission, trespass, or film inside private homes, bedrooms, bathrooms, offices, or gated private compounds;</li>
    <li>Pin or film restricted or sensitive areas including schools, hospitals, military/police camps, embassies, government security facilities, or restricted compounds;</li>
    <li>Stalk, track, harass, intimidate, or single out specific individuals, or submit notes requesting close-up footage of faces, vehicle license plates, phone numbers, or house/unit numbers;</li>
    <li>Upload sexually explicit, violent, misleading, fake/screen-recorded, tampered, or outdated footage;</li>
    <li>Bypass geofencing, spoof GPS coordinates, self-claim requests, collude across devices/networks, scrape platform data, or abuse rate limits and APIs.</li>
  </ul>
</section>

<section id="ugc-ip">
  <h2>7. User-Generated Content &amp; Intellectual Property</h2>
  <ul>
    <li><strong>Your Content:</strong> You retain ownership of street clips, quick verdicts, community street notes, spot suggestions, and restricted-area appeals you submit (&ldquo;User Content&rdquo;). By uploading User Content, you grant PaCheck PH a limited, non-exclusive, royalty-free, worldwide license to process (including automated face-blurring, audio removal, NSFW screening, and scene verification), store for up to 24 hours (for clips) or 12 hours (for community notes), display to authorized viewers/moderators, and delete according to our retention schedule.</li>
    <li><strong>Platform Ownership:</strong> All PaCheck PH software, code, visual design, logos, trademarks, and compiled map overlays remain the exclusive intellectual property of PaCheck PH (Pilot Operator) and its licensors, protected under the <strong>Intellectual Property Code of the Philippines (Republic Act No. 8293)</strong>.</li>
  </ul>
</section>

<section id="passes-rewards">
  <h2>8. Check Passes, Scout Points &amp; Two-Bucket Rules</h2>
  <ul>
    <li><strong>Check Passes (Requester Bucket):</strong> Check Passes are closed-loop, non-withdrawable, non-cash platform credits used solely to request street checks or unlock recent clips. Check Passes cannot be redeemed for cash, prepaid load, or vouchers. Unclaimed requests automatically expire after 15 minutes and refund the Check Pass.</li>
    <li><strong>Scout Reward Points (Scout Bucket):</strong> Eligible adult Scouts (18+) earn points for verified, approved street clips (+15 pts per approved clip, plus automated streak bonuses where active). Points may be converted into Check Passes or redeemed for listed prepaid mobile load or merchant eGC vouchers subject to stock availability, fraud checks, and dispute resolution. Points may be clawed back if an approved clip is validly disputed within the 24-hour review window.</li>
    <li><strong>Pilot vs. Commercial Payments:</strong> During closed-beta / pilot testing, free starter passes and manual GCash bundle verifications (if enabled) are subject to published bundle caps and anti-abuse review. <em>[PLACEHOLDER: Commercial pricing, VAT/BIR receipting, and formal DTI e-commerce disclosures to be finalized with Philippine counsel prior to public paid launch under RA 11967 and RA 7394.]</em></li>
  </ul>
</section>

<section id="availability">
  <h2>9. Service Availability, AI Estimates &amp; Maintenance</h2>
  <p>PaCheck PH is provided on an &ldquo;as is&rdquo; and &ldquo;as available&rdquo; basis. We may pause or maintain the service at any time without liability. Automated restricted-area classifications, AI scene-match summaries, community street notes, and external weather context (Open-Meteo) are <strong>informational estimates only</strong> — they are not legal property determinations, official safety certifications, or guaranteed real-time conditions.</p>
</section>

<section id="suspension">
  <h2>10. Moderation, Reporting, Suspension &amp; Termination</h2>
  <p>Users may report any clip or community note and block any contributor directly inside the app. We may warn, suspend, or permanently terminate accounts that violate these Terms, submit prohibited content, abuse reporting/redemption systems, or endanger Scouts or bystanders. You may permanently delete your account and associated personal data at any time via <a href="/delete-account.html">Account Deletion</a> or in-app settings.</p>
</section>

<section id="third-party">
  <h2>11. Third-Party Services &amp; External Links</h2>
  <p>The Platform integrates or links to third-party services including OpenStreetMap/Nominatim, Mapbox (where enabled), Open-Meteo, Google Gemini (for automated area-classification assistance), Semaphore SMS (for OTP delivery where enabled), Firebase Cloud Messaging, Google Maps, Waze, and Railway cloud hosting. Your use of external links (such as launching Google Maps or Waze navigation) is governed by those third parties&rsquo; own terms and privacy policies.</p>
</section>

<section id="liability">
  <h2>12. Disclaimers &amp; Limitation of Liability</h2>
  <p>To the fullest extent permitted under Philippine law (including the Consumer Act of the Philippines, Republic Act No. 7394, where applicable, which preserves non-waivable statutory consumer rights), PaCheck PH does not warrant uninterrupted availability, Scout presence at every location, or complete accuracy of user-submitted street observations. You assume personal responsibility for your physical safety when traveling outdoors as a Scout or relying on street observations for commute decisions.</p>
</section>

<section id="disputes">
  <h2>13. Internal Redress, Dispute Resolution &amp; Governing Law</h2>
  <ul>
    <li><strong>Internal Redress Mechanism:</strong> For clip disputes, Check Pass/reward issues, restricted-area appeals, or account complaints, submit a report inside the app or email <a href="mailto:support@pacheck.ph">support@pacheck.ph</a>. In alignment with the <strong>Internet Transactions Act of 2023 (Republic Act No. 11967)</strong> internal redress principles, we aim to acknowledge and resolve user disputes within <strong>seven (7) calendar days</strong>.</li>
    <li><strong>Governing Law &amp; Venue:</strong> These Terms are governed by the laws of the <strong>Republic of the Philippines</strong>. Unresolved disputes shall be brought before the appropriate courts or regulatory agencies (such as DTI or NPC, where applicable) in <em>[PLACEHOLDER: City/Municipality, Metro Manila, Philippines]</em>.</li>
  </ul>
</section>

<section id="amendments">
  <h2>14. Amendments &amp; Updates to These Terms</h2>
  <p>We may update these Terms from time to time to reflect operational, legal, or safety changes. Each update is published as a new version with an effective date and summary of changes, while previous versions and your historical acceptance records are preserved. For material changes, we will notify you in-app and require renewed affirmative acceptance before you continue using protected features.</p>
</section>

<section id="contact">
  <h2>15. Contact Information &amp; Support</h2>
  <ul>
    <li><strong>Operator:</strong> PaCheck PH (Pilot Operator) — <em>[PLACEHOLDER: Registered Business / Legal Entity Name]</em></li>
    <li><strong>Support &amp; Redress Email:</strong> <a href="mailto:support@pacheck.ph">support@pacheck.ph</a></li>
    <li><strong>Business Address:</strong> <em>[PLACEHOLDER: Registered Philippine Office Address]</em></li>
    <li><strong>Legal Review Notice:</strong> <em>These Terms are structured for Philippine operations and pilot testing; commercial launch provisions (paid bundles, DTI/BIR merchant details, limitation clauses) should be reviewed by a licensed Philippine lawyer.</em></li>
  </ul>
</section>
HTML;
}

function get_initial_pacheck_privacy_v1_html(): string
{
    return <<<'HTML'
<section id="overview">
  <h2>1. Overview &amp; Personal Information Controller (PIC)</h2>
  <p>This Privacy Policy explains how <strong>PaCheck PH (Pilot Operator)</strong> (<em>[PLACEHOLDER: Legal Entity Name]</em>, <em>[PLACEHOLDER: Registered Philippine Business Address]</em>) collects, uses, stores, shares, and protects personal data when you use the PaCheck PH website and Android mobile app. This Policy is designed in accordance with the <strong>Data Privacy Act of 2012 (Republic Act No. 10173)</strong>, its Implementing Rules and Regulations (IRR), and applicable National Privacy Commission (NPC) circulars — guided by the principles of <strong>transparency, legitimate purpose, and proportionality</strong>.</p>
  <p><strong>Important Distinction (NPC Circular No. 2023-04):</strong> Reading or acknowledging this Privacy Policy is a transparency notice — <strong>it is NOT blanket consent</strong> for all processing. Different features rely on different lawful bases under Sections 12 and 13 of RA 10173, as itemized below. Where processing relies on consent, we ask for it separately and let you withdraw it at any time.</p>
</section>

<section id="data-inventory">
  <h2>2. What Personal Data We Collect, Why, and Our Lawful Basis</h2>
  <p>We collect only the minimum personal information actually required by the features you use:</p>
  <div class="legal_table_wrap">
    <table class="legal_data_table">
      <thead>
        <tr>
          <th>Category &amp; Exact Data Collected</th>
          <th>How Collected</th>
          <th>Purpose</th>
          <th>Lawful Basis (RA 10173)</th>
          <th>Retention Period</th>
        </tr>
      </thead>
      <tbody>
        <tr>
          <td><strong>Account &amp; Identity:</strong> Philippine mobile number (<code>09XXXXXXXXX</code>), display name, salted password hash, mobile verification timestamp.</td>
          <td>Provided directly at registration, SMS OTP verification, or profile update.</td>
          <td>Create and authenticate your account, link requests/rewards, prevent duplicate accounts.</td>
          <td>Contractual necessity (Sec. 12(b)).</td>
          <td>Until you delete your account via in-app settings or <a href="/delete-account.html">Account Deletion</a>.</td>
        </tr>
        <tr>
          <td><strong>Closed-Beta Access Requests:</strong> Name, PH mobile number, email address, optional note, request status, client IP.</td>
          <td>Submitted voluntarily via the closed-beta access request form.</td>
          <td>Review closed-beta allowlist eligibility and deliver private Android APK instructions.</td>
          <td>Consent (Sec. 12(a)) &amp; pre-contractual request (Sec. 12(b)).</td>
          <td>Rejected/revoked requests auto-deleted after <strong>30 days</strong>; unreviewed pending requests after <strong>90 days</strong>.</td>
        </tr>
        <tr>
          <td><strong>Foreground GPS Location (Scouts &amp; Route Preview):</strong> Live latitude, longitude, GPS accuracy meters, configured radar radius (200m / 500m / 1000m).</td>
          <td>Device GPS/browser Geolocation API strictly while the app is open in the foreground (never background tracking).</td>
          <td>Match nearby open street checks, enforce geofence distance checks at claim/upload, preview turn-by-turn routes.</td>
          <td>Contractual necessity for Scout Mode / route features (Sec. 12(b)) &amp; explicit OS permission.</td>
          <td>Live Scout coordinates are overwritten on each poll and cleared from matching when Off Duty; recording distance metadata expires with request history or account deletion.</td>
        </tr>
        <tr>
          <td><strong>Coarse Area-Activity Presence (Optional):</strong> Aggregated ~650m grid-cell activity count (no exact GPS or username shown).</td>
          <td>Derived from foreground Scout radar only if you explicitly enable this optional consent.</td>
          <td>Show Requesters approximate areas where Scouts are active without exposing exact Scout locations.</td>
          <td><strong>Optional Consent</strong> (Sec. 12(a); NPC Circular 2023-04). Toggleable anytime in Settings.</td>
          <td>Real-time ephemeral presence (only while On Duty); consent grant/withdrawal log kept for compliance audit.</td>
        </tr>
        <tr>
          <td><strong>Silent 3-Second Street Video Clips &amp; Notes:</strong> Video-only MP4 (audio stripped <code>-an</code>), on-device &amp; server face-blurred frames, quick verdicts, requester notes, community observations, spot suggestions, restricted-area appeals, saved pins.</td>
          <td>Live camera capture inside the app (no gallery upload) and user form submissions.</td>
          <td>Deliver recent public street visibility, protect bystanders via mandatory face blurring and NSFW/scene validation, maintain map accuracy.</td>
          <td>Contractual necessity (Sec. 12(b)) &amp; legitimate safety/privacy protection interests (Sec. 12(f)).</td>
          <td>Raw unblurred temp uploads deleted <strong>immediately</strong> after processing; blurred clips hard-deleted after <strong>24 hours</strong>; temporary share links expire in 15–180 min; community notes auto-expire after <strong>12 hours</strong>.</td>
        </tr>
        <tr>
          <td><strong>Transactions &amp; Redemptions:</strong> Check Pass &amp; Scout Point ledger entries, manual GCash reference numbers (if used), prepaid load/eGC recipient mobile numbers.</td>
          <td>Generated automatically on check requests/rewards or entered on top-up/redemption forms.</td>
          <td>Maintain accurate Check Pass balances, fulfill Scout rewards, reconcile transactions, prevent fraud.</td>
          <td>Contractual necessity (Sec. 12(b)) &amp; legal/accounting obligations (Sec. 12(c)).</td>
          <td>Recipient mobile numbers redacted upon account deletion; anonymized financial/audit ledger records retained only as required for reconciliation or law.</td>
        </tr>
        <tr>
          <td><strong>Security, Anti-Abuse &amp; Legal Records:</strong> Client IP address (rate limits &amp; anti-collusion), SHA-256 hashed device fingerprint, session/refresh token hashes, FCM push tokens (Android), reports/disputes, contributor block lists, immutable Terms/Privacy version agreements &amp; consent records.</td>
          <td>Collected automatically during API requests, login, consent actions, or safety reports.</td>
          <td>Prevent brute-force attacks, self-claiming/collusion, spam, and harassment; prove lawful electronic agreement versions under RA 8792 &amp; NPC Circular 2023-04.</td>
          <td>Legitimate security interests (Sec. 12(f)) &amp; legal compliance (Sec. 12(c)).</td>
          <td>OTP codes &amp; expired tokens purged after <strong>24h–14 days</strong>; rate-limit windows auto-expire; agreement/consent audit records preserved for legal accountability until account deletion/statutory expiry.</td>
        </tr>
      </tbody>
    </table>
  </div>
</section>

<section id="automated-processing">
  <h2>3. Automated Processing &amp; Bystander Privacy-by-Design</h2>
  <ul>
    <li><strong>Zero Audio Capture:</strong> Audio is never requested on Android and is stripped (<code>-an</code>) on the backend.</li>
    <li><strong>Dual Face Blurring &amp; Fail-Closed Safety:</strong> Clips undergo on-device ML Kit face masking (Android) plus server-side YuNet face blurring, NudeNet NSFW screening, and ONNX CLIP outdoor scene verification. If privacy scanning fails, clips are rejected rather than published unblurred.</li>
    <li><strong>Automated Area Classification:</strong> Map coordinates may be checked against public map tags and optional AI classification (Google Gemini) to prevent pinning private residences, schools, hospitals, or military camps. Automated verdicts are safety estimates — users may submit a <strong>Restricted-Area Appeal</strong> for human administrator review.</li>
    <li><em>Regulatory Note (NPC Circular No. 2022-04):</em> Because automated video screening and area classification affect content acceptance, formal Data Processing System (DPS) and DPO registration on the NPC Registration System (NPCRS) is flagged for review with a qualified DPO/lawyer prior to full public launch.</li>
  </ul>
</section>

<section id="storage-security">
  <h2>4. How We Store &amp; Protect Personal Data</h2>
  <ul>
    <li><strong>Storage Location:</strong> Account records, ledgers, consent logs, and temporary 24-hour blurred clips are stored in private server storage (<code>private_storage/</code>) inside our cloud hosting container volume (Railway), segregated from public web files.</li>
    <li><strong>Technical Safeguards:</strong> HTTPS/TLS encryption in transit, strong password hashing (<code>password_hash</code>), SHA-256 hashed mobile Bearer/refresh tokens with reuse detection, Android Keystore/Tink encrypted token storage on mobile, CSRF + Same-Origin checks on web mutations, strict role-based access control, login/OTP rate limiting, and immutable database triggers protecting historical agreement records from retroactive tampering.</li>
    <li><strong>Access Control:</strong> Only authenticated account owners can access their personal clips and settings. Authorized PaCheck PH administrators can inspect safety reports, disputes, appeals, and system logs strictly for moderation and platform integrity, with administrative actions recorded in audit logs.</li>
    <li><em>Note:</em> No security certification (e.g., ISO 27001 or SOC 2) is claimed for this pilot platform.</li>
  </ul>
</section>

<section id="third-parties">
  <h2>5. Third-Party Service Providers &amp; International Data Transfers</h2>
  <p>We <strong>do not sell</strong> your personal data and <strong>do not run third-party advertising trackers</strong>. To operate the Platform, limited technical data is transmitted to the following providers (some of which operate servers outside the Philippines, such as the United States or Singapore):</p>
  <ul>
    <li><strong>Railway (Cloud Infrastructure Host):</strong> Hosts the application container, SQLite database volume, and 24-hour blurred clips.</li>
    <li><strong>OpenStreetMap / Nominatim &amp; OpenFreeMap (and Mapbox, if enabled):</strong> Receives standard map tile requests and street coordinates for geocoding and routing; no account profile or mobile number is sent.</li>
    <li><strong>Open-Meteo:</strong> Receives rounded street coordinates only to fetch public regional weather estimates.</li>
    <li><strong>Google Gemini API (when configured):</strong> Receives map coordinates and public place labels only to assist restricted-area safety classification; no user identity is transmitted.</li>
    <li><strong>Semaphore SMS PH (when configured):</strong> Receives your Philippine mobile number strictly to deliver 6-digit login/registration OTP codes.</li>
    <li><strong>Google Firebase Cloud Messaging &amp; Play Integrity (Android, when configured):</strong> Delivers push alerts and anti-abuse device attestation tokens.</li>
    <li><strong>unpkg CDN (Web):</strong> Serves open-source Leaflet map JavaScript libraries to web browsers (receives standard browser IP/request headers).</li>
  </ul>
  <p>Where cross-border transfers occur, PaCheck PH applies data minimization (sending coordinates/tokens rather than full user profiles wherever possible) and standard TLS transport encryption.</p>
</section>

<section id="cookies">
  <h2>6. Cookies &amp; Browser Local Storage</h2>
  <p>We use only a strictly necessary session cookie (<code>PHPSESSID</code>) for signed-in web sessions and functional browser <code>localStorage</code> preferences (theme, language, map style, notification mute, starred spots, and anti-collusion device token). We do not use advertising or cross-site tracking cookies. See our full <a href="/cookie-policy">Cookie &amp; Local Storage Policy</a> for the exact list of keys.</p>
</section>

<section id="rights">
  <h2>7. Your Data Privacy Rights Under Philippine Law (RA 10173, Sec. 16)</h2>
  <p>As a data subject in the Philippines, you have the right to:</p>
  <ol>
    <li><strong>Be Informed</strong> about how and why your personal data is collected and processed;</li>
    <li><strong>Object</strong> to processing based on consent or legitimate interest (including withdrawing optional consent at any time in Settings);</li>
    <li><strong>Access</strong> your personal data, active consents, and agreement history;</li>
    <li><strong>Rectify (Correct)</strong> inaccurate or incomplete personal data (e.g., updating your display name in Settings or contacting us);</li>
    <li><strong>Erasure or Blocking</strong> of personal data — exercise directly anytime via <a href="/delete-account.html">Account Deletion</a> or in-app <em>Account &rarr; Delete Account &amp; Data</em>;</li>
    <li><strong>Data Portability</strong> — request a copy of your structured account data by emailing <a href="mailto:support@pacheck.ph">support@pacheck.ph</a>;</li>
    <li><strong>Damages</strong> for inaccurate, incomplete, outdated, false, unlawfully obtained, or unauthorized use of personal data as provided by law; and</li>
    <li><strong>File a Complaint</strong> with our Privacy Contact/DPO or directly with the <strong>National Privacy Commission (NPC)</strong> at <a href="https://privacy.gov.ph" target="_blank" rel="noopener noreferrer">privacy.gov.ph</a>.</li>
  </ol>
</section>

<section id="breach">
  <h2>8. Personal Data Breach Notification (NPC Circular No. 16-03)</h2>
  <p>If a personal data breach occurs involving sensitive personal information or data enabling identity fraud that is likely to pose a real risk of serious harm to affected users, PaCheck PH will contain and investigate the incident immediately and notify both the <strong>National Privacy Commission (NPC)</strong> and affected data subjects within <strong>seventy-two (72) hours</strong> of knowledge or reasonable belief, in accordance with NPC Circular No. 16-03.</p>
</section>

<section id="minors">
  <h2>9. Minors&rsquo; Privacy</h2>
  <p>Users aged 13 to 17 may use Requester Mode only with parental or legal guardian consent. Scout Mode is strictly restricted to individuals aged 18 and older. We do not knowingly collect personal data from children under 13. If you believe a child under 13 has registered, contact <a href="mailto:support@pacheck.ph">support@pacheck.ph</a> for immediate deletion.</p>
</section>

<section id="updates-contact">
  <h2>10. Policy Updates &amp; Privacy Contact / DPO</h2>
  <p>Each update to this Privacy Policy is published as a new version with an effective date and summary of changes, while historical versions remain archived. When changes materially affect how we process your personal data, we will notify you in-app and request renewed acknowledgment or consent where required.</p>
  <ul>
    <li><strong>Privacy Contact / Designated DPO:</strong> <em>[PLACEHOLDER: Designated Data Protection Officer Name]</em></li>
    <li><strong>Privacy &amp; Data Rights Email:</strong> <a href="mailto:support@pacheck.ph">support@pacheck.ph</a> <em>[PLACEHOLDER: Dedicated dpo@pacheck.ph if different]</em></li>
    <li><strong>Business Address:</strong> <em>[PLACEHOLDER: Registered Philippine Office Address]</em></li>
    <li><strong>Review Notice:</strong> <em>This Policy reflects the actual technical data flows of PaCheck PH during pilot operations and should be reviewed by a Philippine privacy lawyer or certified DPO before full commercial launch.</em></li>
  </ul>
</section>
HTML;
}

function get_pacheck_cookie_policy_html(): string
{
    return <<<'HTML'
<section id="cookie-summary">
  <h2>1. Plain-Language Summary</h2>
  <p>PaCheck PH uses <strong>no third-party advertising cookies, no behavioral tracking pixels, and no Google Analytics/Meta Pixel scripts</strong>. We use only one strictly necessary server session cookie for signed-in web accounts plus local browser storage keys that remember your preferences and protect against request self-claiming.</p>
</section>

<section id="cookies-table">
  <h2>2. Cookies Set by PaCheck PH</h2>
  <div class="legal_table_wrap">
    <table class="legal_data_table">
      <thead>
        <tr>
          <th>Name</th>
          <th>Type</th>
          <th>Purpose</th>
          <th>Security Flags &amp; Duration</th>
        </tr>
      </thead>
      <tbody>
        <tr>
          <td><code>PHPSESSID</code></td>
          <td>Strictly Necessary (First-Party)</td>
          <td>Maintains your authenticated web session and CSRF protection token after you sign in.</td>
          <td><code>HttpOnly</code>, <code>SameSite=Lax</code>, <code>Secure</code> over HTTPS. Expires when your browser session ends or on Sign Out.</td>
        </tr>
      </tbody>
    </table>
  </div>
</section>

<section id="local-storage-table">
  <h2>3. Browser Local Storage &amp; Service Worker Cache</h2>
  <p>When you use the PaCheck PH web app, your browser stores the following lightweight entries locally on your device:</p>
  <div class="legal_table_wrap">
    <table class="legal_data_table">
      <thead>
        <tr>
          <th>Storage Key</th>
          <th>Category</th>
          <th>Purpose</th>
        </tr>
      </thead>
      <tbody>
        <tr><td><code>pcph_ui_language</code></td><td>Functional</td><td>Remembers English vs. Taglish interface language choice.</td></tr>
        <tr><td><code>pcph_visual_theme_mode</code></td><td>Functional</td><td>Remembers Light or Dark theme preference.</td></tr>
        <tr><td><code>pcph_preferred_map_layer</code></td><td>Functional</td><td>Remembers Street vs. Satellite map layer selection.</td></tr>
        <tr><td><code>pcph_sound_alerts_muted</code></td><td>Functional</td><td>Remembers whether in-app sound chimes are muted.</td></tr>
        <tr><td><code>pcph_browser_notifications_enabled</code></td><td>Functional</td><td>Remembers your browser notification toggle state.</td></tr>
        <tr><td><code>pcph_starred_spot_ids</code></td><td>Functional</td><td>Caches starred public map spots locally for quick access.</td></tr>
        <tr><td><code>pcph_read_notification_ids</code></td><td>Functional</td><td>Tracks which in-app notification items you have already read.</td></tr>
        <tr><td><code>pcph_foreground_location_disclosure_accepted</code></td><td>Functional</td><td>Remembers that you have seen the foreground-only GPS notice.</td></tr>
        <tr><td><code>pcph_session_active_hint</code></td><td>Functional</td><td>Helps restore signed-in workspace UI cleanly on page load (contains no credentials).</td></tr>
        <tr><td><code>pcph_device_fingerprint</code></td><td>Security / Anti-Fraud</td><td>Random browser-generated ID hashed with SHA-256 on the server to prevent claiming your own street check requests across accounts.</td></tr>
        <tr><td>Service Worker (<code>pacheck-ph-static-v3</code>)</td><td>Performance</td><td>Caches static icons and shell assets only. API responses, personal data, and 24-hour video streams are explicitly excluded from caching.</td></tr>
      </tbody>
    </table>
  </div>
</section>

<section id="manage-cookies">
  <h2>4. How to Control or Clear Storage</h2>
  <p>You can clear cookies and local storage at any time via your browser&rsquo;s Privacy / Site Data settings. Blocking strictly necessary session cookies will prevent web sign-in, while clearing local storage simply resets your theme, language, and interface preferences. For full details on personal data handling, see our <a href="/privacy">Privacy Policy</a>.</p>
</section>
HTML;
}

function ensure_legal_compliance_tables_and_seed_versions(PDO $database_connection): void
{
    static $legal_tables_ready = false;
    if ($legal_tables_ready) {
        return;
    }

    ensure_heat_presence_column_exists($database_connection);

    $database_connection->exec("
        CREATE TABLE IF NOT EXISTS terms_versions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            version TEXT NOT NULL UNIQUE,
            title TEXT NOT NULL,
            summary_of_changes TEXT NOT NULL DEFAULT '',
            content_html TEXT NOT NULL,
            effective_at TEXT NOT NULL,
            published_at TEXT NOT NULL,
            status TEXT NOT NULL DEFAULT 'published' CHECK (status IN ('draft', 'published', 'archived')),
            requires_reacceptance INTEGER NOT NULL DEFAULT 1,
            created_by_admin_id INTEGER NULL
        );

        CREATE TABLE IF NOT EXISTS privacy_versions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            version TEXT NOT NULL UNIQUE,
            title TEXT NOT NULL,
            summary_of_changes TEXT NOT NULL DEFAULT '',
            content_html TEXT NOT NULL,
            effective_at TEXT NOT NULL,
            published_at TEXT NOT NULL,
            status TEXT NOT NULL DEFAULT 'published' CHECK (status IN ('draft', 'published', 'archived')),
            requires_reacceptance INTEGER NOT NULL DEFAULT 1,
            created_by_admin_id INTEGER NULL
        );

        CREATE TABLE IF NOT EXISTS user_agreements (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            terms_version_id INTEGER NOT NULL,
            privacy_version_id INTEGER NOT NULL,
            accepted_at TEXT NOT NULL,
            acceptance_method TEXT NOT NULL,
            client_platform TEXT NOT NULL DEFAULT 'web',
            user_agent_summary TEXT NULL,
            FOREIGN KEY (user_id) REFERENCES user_accounts(user_id) ON DELETE CASCADE,
            FOREIGN KEY (terms_version_id) REFERENCES terms_versions(id),
            FOREIGN KEY (privacy_version_id) REFERENCES privacy_versions(id)
        );
        CREATE INDEX IF NOT EXISTS index_user_agreements_user_accepted
            ON user_agreements (user_id, accepted_at DESC, id DESC);

        CREATE TABLE IF NOT EXISTS consent_records (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            consent_type TEXT NOT NULL,
            purpose TEXT NOT NULL,
            consent_status TEXT NOT NULL CHECK (consent_status IN ('granted', 'withdrawn', 'declined')),
            policy_version TEXT NOT NULL,
            recorded_at TEXT NOT NULL,
            withdrawn_at TEXT NULL,
            FOREIGN KEY (user_id) REFERENCES user_accounts(user_id) ON DELETE CASCADE
        );
        CREATE INDEX IF NOT EXISTS index_consent_records_user_type_id
            ON consent_records (user_id, consent_type, id DESC);

        -- Prevent retroactive tampering with historical legal acceptance records.
        CREATE TRIGGER IF NOT EXISTS prevent_user_agreements_update
        BEFORE UPDATE ON user_agreements
        BEGIN
            SELECT RAISE(ABORT, 'Historical user_agreements records are immutable.');
        END;

        -- Prevent tampering with published/archived legal document content once live.
        CREATE TRIGGER IF NOT EXISTS prevent_published_terms_content_edit
        BEFORE UPDATE OF version, content_html, effective_at, published_at ON terms_versions
        WHEN OLD.status IN ('published', 'archived')
        BEGIN
            SELECT RAISE(ABORT, 'Published or archived terms_versions content cannot be overwritten. Publish a new version instead.');
        END;

        CREATE TRIGGER IF NOT EXISTS prevent_published_privacy_content_edit
        BEFORE UPDATE OF version, content_html, effective_at, published_at ON privacy_versions
        WHEN OLD.status IN ('published', 'archived')
        BEGIN
            SELECT RAISE(ABORT, 'Published or archived privacy_versions content cannot be overwritten. Publish a new version instead.');
        END;
    ");

    $seed_timestamp = '2026-01-01 00:00:00';
    $terms_count = (int)$database_connection->query('SELECT COUNT(*) FROM terms_versions')->fetchColumn();
    if ($terms_count === 0) {
        $database_connection->prepare("
            INSERT INTO terms_versions
                (version, title, summary_of_changes, content_html, effective_at, published_at, status, requires_reacceptance)
            VALUES
                (:version, :title, :summary, :content_html, :effective_at, :published_at, 'published', 1)
        ")->execute([
            ':version' => '1.0.0',
            ':title' => 'PaCheck PH Terms and Conditions',
            ':summary' => 'Initial Philippine-aligned Terms and Conditions covering eligibility (13–17 Requester with parental consent; 18+ Scout), public-street filming rules, Two-Bucket firewall, and 7-day internal redress.',
            ':content_html' => get_initial_pacheck_terms_v1_html(),
            ':effective_at' => $seed_timestamp,
            ':published_at' => $seed_timestamp,
        ]);
    }

    $privacy_count = (int)$database_connection->query('SELECT COUNT(*) FROM privacy_versions')->fetchColumn();
    if ($privacy_count === 0) {
        $database_connection->prepare("
            INSERT INTO privacy_versions
                (version, title, summary_of_changes, content_html, effective_at, published_at, status, requires_reacceptance)
            VALUES
                (:version, :title, :summary, :content_html, :effective_at, :published_at, 'published', 1)
        ")->execute([
            ':version' => '1.0.0',
            ':title' => 'PaCheck PH Privacy Policy',
            ':summary' => 'Initial RA 10173 / NPC Circular 2023-04 Privacy Policy detailing exact data collected, lawful bases per activity, 24-hour clip deletion, 72-hour breach process, and 8 user privacy rights.',
            ':content_html' => get_initial_pacheck_privacy_v1_html(),
            ':effective_at' => $seed_timestamp,
            ':published_at' => $seed_timestamp,
        ]);
    }

    $legal_tables_ready = true;
}

function get_active_published_legal_versions(PDO $database_connection): array
{
    ensure_legal_compliance_tables_and_seed_versions($database_connection);

    $terms_row = $database_connection->query("
        SELECT id, version, title, summary_of_changes, content_html, effective_at, published_at, status, requires_reacceptance
        FROM terms_versions
        WHERE status = 'published'
        ORDER BY id DESC
        LIMIT 1
    ")->fetch();

    $privacy_row = $database_connection->query("
        SELECT id, version, title, summary_of_changes, content_html, effective_at, published_at, status, requires_reacceptance
        FROM privacy_versions
        WHERE status = 'published'
        ORDER BY id DESC
        LIMIT 1
    ")->fetch();

    return [
        'terms' => $terms_row ?: null,
        'privacy' => $privacy_row ?: null,
    ];
}

function summarize_client_user_agent_for_audit(): string
{
    $raw_agent = trim((string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
    if ($raw_agent === '') {
        return 'unknown_client';
    }
    $clean_agent = preg_replace('/[^\x20-\x7E]/', '', $raw_agent) ?? '';
    return substr($clean_agent, 0, 120);
}

function validate_and_resolve_legal_acceptance_payload(
    PDO $database_connection,
    array $request_data
): array {
    $active_versions = get_active_published_legal_versions($database_connection);
    $published_terms = $active_versions['terms'];
    $published_privacy = $active_versions['privacy'];
    if (!$published_terms || !$published_privacy) {
        send_json_response(['error' => 'Published legal documents are temporarily unavailable.'], 503);
    }

    $terms_accepted = ($request_data['terms_accepted'] ?? false) === true;
    $privacy_acknowledged = ($request_data['privacy_acknowledged'] ?? false) === true;
    if (!$terms_accepted || !$privacy_acknowledged) {
        send_json_response([
            'error' => 'You must explicitly accept the Terms and Conditions and acknowledge the Privacy Policy to continue.',
            'missing_legal_acceptance' => true,
        ], 422);
    }

    $submitted_terms_id = isset($request_data['terms_version_id']) && is_numeric($request_data['terms_version_id'])
        ? (int)$request_data['terms_version_id']
        : (int)$published_terms['id'];
    $submitted_privacy_id = isset($request_data['privacy_version_id']) && is_numeric($request_data['privacy_version_id'])
        ? (int)$request_data['privacy_version_id']
        : (int)$published_privacy['id'];

    if ($submitted_terms_id !== (int)$published_terms['id'] || $submitted_privacy_id !== (int)$published_privacy['id']) {
        send_json_response([
            'error' => 'A newer version of the Terms and Conditions or Privacy Policy has been published. Please review and accept the latest version.',
            'latest_terms_version_id' => (int)$published_terms['id'],
            'latest_privacy_version_id' => (int)$published_privacy['id'],
        ], 409);
    }

    return [
        'terms_version_id' => (int)$published_terms['id'],
        'terms_version' => (string)$published_terms['version'],
        'privacy_version_id' => (int)$published_privacy['id'],
        'privacy_version' => (string)$published_privacy['version'],
    ];
}

function record_user_legal_agreement(
    PDO $database_connection,
    int $user_id,
    int $terms_version_id,
    int $privacy_version_id,
    string $acceptance_method,
    string $client_platform,
    string $accepted_at
): int {
    ensure_legal_compliance_tables_and_seed_versions($database_connection);
    $insert_agreement = $database_connection->prepare("
        INSERT INTO user_agreements
            (user_id, terms_version_id, privacy_version_id, accepted_at, acceptance_method, client_platform, user_agent_summary)
        VALUES
            (:user_id, :terms_version_id, :privacy_version_id, :accepted_at, :acceptance_method, :client_platform, :ua_summary)
    ");
    $insert_agreement->execute([
        ':user_id' => $user_id,
        ':terms_version_id' => $terms_version_id,
        ':privacy_version_id' => $privacy_version_id,
        ':accepted_at' => $accepted_at,
        ':acceptance_method' => substr(trim($acceptance_method) ?: 'explicit_checkbox', 0, 60),
        ':client_platform' => in_array($client_platform, ['web', 'android_mobile'], true) ? $client_platform : 'web',
        ':ua_summary' => summarize_client_user_agent_for_audit(),
    ]);
    return (int)$database_connection->lastInsertId();
}

function record_user_optional_consent_change(
    PDO $database_connection,
    int $user_id,
    string $consent_type,
    string $consent_status,
    string $policy_version,
    string $timestamp
): array {
    ensure_legal_compliance_tables_and_seed_versions($database_connection);
    $definitions = get_pacheck_optional_consent_definitions();
    if (!isset($definitions[$consent_type])) {
        throw new InvalidArgumentException('Unsupported consent type.');
    }
    if (!in_array($consent_status, ['granted', 'withdrawn', 'declined'], true)) {
        throw new InvalidArgumentException('Unsupported consent status.');
    }

    $purpose = (string)$definitions[$consent_type]['purpose'];
    $withdrawn_at = ($consent_status === 'withdrawn') ? $timestamp : null;

    $database_connection->prepare("
        INSERT INTO consent_records
            (user_id, consent_type, purpose, consent_status, policy_version, recorded_at, withdrawn_at)
        VALUES
            (:user_id, :consent_type, :purpose, :consent_status, :policy_version, :recorded_at, :withdrawn_at)
    ")->execute([
        ':user_id' => $user_id,
        ':consent_type' => $consent_type,
        ':purpose' => $purpose,
        ':consent_status' => $consent_status,
        ':policy_version' => $policy_version,
        ':recorded_at' => $timestamp,
        ':withdrawn_at' => $withdrawn_at,
    ]);

    if ($consent_type === 'coarse_heat_presence') {
        $share_flag = ($consent_status === 'granted') ? 1 : 0;
        $database_connection->prepare('UPDATE user_accounts SET share_coarse_heat_presence = :flag WHERE user_id = :uid')
            ->execute([':flag' => $share_flag, ':uid' => $user_id]);
    }

    return [
        'consent_type' => $consent_type,
        'consent_status' => $consent_status,
        'policy_version' => $policy_version,
        'recorded_at' => $timestamp,
        'withdrawn_at' => $withdrawn_at,
    ];
}

function build_user_legal_compliance_snapshot(PDO $database_connection, int $user_id, bool $is_admin = false): array
{
    $active = get_active_published_legal_versions($database_connection);
    $published_terms = $active['terms'];
    $published_privacy = $active['privacy'];

    $agreement_history_query = $database_connection->prepare("
        SELECT ua.id, ua.terms_version_id, ua.privacy_version_id, ua.accepted_at,
               ua.acceptance_method, ua.client_platform,
               tv.version AS terms_version, pv.version AS privacy_version
        FROM user_agreements ua
        JOIN terms_versions tv ON tv.id = ua.terms_version_id
        JOIN privacy_versions pv ON pv.id = ua.privacy_version_id
        WHERE ua.user_id = :user_id
        ORDER BY ua.id DESC
        LIMIT 15
    ");
    $agreement_history_query->execute([':user_id' => $user_id]);
    $agreement_history = array_map(static function (array $row): array {
        return [
            'agreement_id' => (int)$row['id'],
            'terms_version_id' => (int)$row['terms_version_id'],
            'terms_version' => (string)$row['terms_version'],
            'privacy_version_id' => (int)$row['privacy_version_id'],
            'privacy_version' => (string)$row['privacy_version'],
            'accepted_at' => (string)$row['accepted_at'],
            'acceptance_method' => (string)$row['acceptance_method'],
            'client_platform' => (string)$row['client_platform'],
        ];
    }, $agreement_history_query->fetchAll());

    $latest_agreement = $agreement_history[0] ?? null;
    $published_terms_id = $published_terms ? (int)$published_terms['id'] : 0;
    $published_privacy_id = $published_privacy ? (int)$published_privacy['id'] : 0;

    $needs_terms = $published_terms && ((int)$published_terms['requires_reacceptance'] === 1)
        && (!$latest_agreement || $latest_agreement['terms_version_id'] !== $published_terms_id);
    $needs_privacy = $published_privacy && ((int)$published_privacy['requires_reacceptance'] === 1)
        && (!$latest_agreement || $latest_agreement['privacy_version_id'] !== $published_privacy_id);

    // Seeded local/system admin accounts do not get locked out of admin operations by user re-acceptance modal.
    $requires_reacceptance = !$is_admin && ($needs_terms || $needs_privacy);

    $consent_history_query = $database_connection->prepare("
        SELECT id, consent_type, purpose, consent_status, policy_version, recorded_at, withdrawn_at
        FROM consent_records
        WHERE user_id = :user_id
        ORDER BY id DESC
        LIMIT 30
    ");
    $consent_history_query->execute([':user_id' => $user_id]);
    $consent_history_rows = $consent_history_query->fetchAll();

    $latest_consent_by_type = [];
    foreach ($consent_history_rows as $c_row) {
        $ctype = (string)$c_row['consent_type'];
        if (!isset($latest_consent_by_type[$ctype])) {
            $latest_consent_by_type[$ctype] = [
                'consent_type' => $ctype,
                'consent_status' => (string)$c_row['consent_status'],
                'policy_version' => (string)$c_row['policy_version'],
                'recorded_at' => (string)$c_row['recorded_at'],
                'withdrawn_at' => $c_row['withdrawn_at'] !== null ? (string)$c_row['withdrawn_at'] : null,
            ];
        }
    }

    $user_heat_query = $database_connection->prepare('SELECT share_coarse_heat_presence FROM user_accounts WHERE user_id = :uid');
    $user_heat_query->execute([':uid' => $user_id]);
    $current_heat_flag = (int)$user_heat_query->fetchColumn() === 1;

    $active_consents = [];
    foreach (get_pacheck_optional_consent_definitions() as $ctype => $def) {
        $latest = $latest_consent_by_type[$ctype] ?? null;
        $effective_status = $latest
            ? $latest['consent_status']
            : ($ctype === 'coarse_heat_presence' && $current_heat_flag ? 'granted' : 'declined');
        $active_consents[] = [
            'consent_type' => $ctype,
            'label' => $def['label'],
            'purpose' => $def['purpose'],
            'lawful_basis' => $def['lawful_basis'],
            'consent_status' => $effective_status,
            'is_granted' => $effective_status === 'granted',
            'policy_version' => $latest ? $latest['policy_version'] : (string)($published_privacy['version'] ?? '1.0.0'),
            'recorded_at' => $latest['recorded_at'] ?? null,
            'withdrawn_at' => $latest['withdrawn_at'] ?? null,
        ];
    }

    return [
        'published_terms' => $published_terms ? [
            'id' => (int)$published_terms['id'],
            'version' => (string)$published_terms['version'],
            'title' => (string)$published_terms['title'],
            'summary_of_changes' => (string)$published_terms['summary_of_changes'],
            'effective_at' => (string)$published_terms['effective_at'],
            'published_at' => (string)$published_terms['published_at'],
            'url' => '/terms',
        ] : null,
        'published_privacy' => $published_privacy ? [
            'id' => (int)$published_privacy['id'],
            'version' => (string)$published_privacy['version'],
            'title' => (string)$published_privacy['title'],
            'summary_of_changes' => (string)$published_privacy['summary_of_changes'],
            'effective_at' => (string)$published_privacy['effective_at'],
            'published_at' => (string)$published_privacy['published_at'],
            'url' => '/privacy',
        ] : null,
        'requires_reacceptance' => $requires_reacceptance,
        'latest_agreement' => $latest_agreement,
        'agreement_history' => $agreement_history,
        'active_consents' => $active_consents,
        'consent_history' => array_map(static function (array $row): array {
            return [
                'id' => (int)$row['id'],
                'consent_type' => (string)$row['consent_type'],
                'consent_status' => (string)$row['consent_status'],
                'policy_version' => (string)$row['policy_version'],
                'recorded_at' => (string)$row['recorded_at'],
                'withdrawn_at' => $row['withdrawn_at'] !== null ? (string)$row['withdrawn_at'] : null,
            ];
        }, $consent_history_rows),
    ];
}

function build_admin_legal_compliance_overview(PDO $database_connection): array
{
    ensure_legal_compliance_tables_and_seed_versions($database_connection);
    $active = get_active_published_legal_versions($database_connection);
    $latest_terms_id = $active['terms'] ? (int)$active['terms']['id'] : 0;
    $latest_privacy_id = $active['privacy'] ? (int)$active['privacy']['id'] : 0;

    $terms_versions = $database_connection->query("
        SELECT id, version, title, summary_of_changes, effective_at, published_at, status, requires_reacceptance
        FROM terms_versions
        ORDER BY id DESC
        LIMIT 25
    ")->fetchAll();

    $privacy_versions = $database_connection->query("
        SELECT id, version, title, summary_of_changes, effective_at, published_at, status, requires_reacceptance
        FROM privacy_versions
        ORDER BY id DESC
        LIMIT 25
    ")->fetchAll();

    $total_regular_users = (int)$database_connection->query("
        SELECT COUNT(*) FROM user_accounts WHERE is_admin = 0 AND is_account_suspended = 0
    ")->fetchColumn();

    $accepted_latest_query = $database_connection->prepare("
        SELECT COUNT(DISTINCT u.user_id)
        FROM user_accounts u
        JOIN (
            SELECT user_id, MAX(id) AS latest_id
            FROM user_agreements
            GROUP BY user_id
        ) latest_map ON latest_map.user_id = u.user_id
        JOIN user_agreements ua ON ua.id = latest_map.latest_id
        WHERE u.is_admin = 0
          AND u.is_account_suspended = 0
          AND ua.terms_version_id = :terms_id
          AND ua.privacy_version_id = :privacy_id
    ");
    $accepted_latest_query->execute([
        ':terms_id' => $latest_terms_id,
        ':privacy_id' => $latest_privacy_id,
    ]);
    $accepted_latest_count = (int)$accepted_latest_query->fetchColumn();
    $pending_reacceptance_count = max(0, $total_regular_users - $accepted_latest_count);

    $granted_heat_consent_count = (int)$database_connection->query("
        SELECT COUNT(*) FROM user_accounts WHERE is_admin = 0 AND is_account_suspended = 0 AND share_coarse_heat_presence = 1
    ")->fetchColumn();

    $recent_agreements = $database_connection->query("
        SELECT ua.id, ua.user_id, u.display_name, tv.version AS terms_version,
               pv.version AS privacy_version, ua.accepted_at, ua.acceptance_method, ua.client_platform
        FROM user_agreements ua
        JOIN user_accounts u ON u.user_id = ua.user_id
        JOIN terms_versions tv ON tv.id = ua.terms_version_id
        JOIN privacy_versions pv ON pv.id = ua.privacy_version_id
        ORDER BY ua.id DESC
        LIMIT 25
    ")->fetchAll();

    return [
        'published_terms_id' => $latest_terms_id,
        'published_terms_version' => (string)($active['terms']['version'] ?? '1.0.0'),
        'published_privacy_id' => $latest_privacy_id,
        'published_privacy_version' => (string)($active['privacy']['version'] ?? '1.0.0'),
        'total_active_regular_users' => $total_regular_users,
        'users_accepted_latest_count' => $accepted_latest_count,
        'users_pending_reacceptance_count' => $pending_reacceptance_count,
        'users_granted_heat_consent_count' => $granted_heat_consent_count,
        'terms_versions' => $terms_versions,
        'privacy_versions' => $privacy_versions,
        'recent_agreements' => $recent_agreements,
    ];
}
