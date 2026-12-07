# PaCheck PH (PCPH) — Android-First Native App & SMS OTP Architecture Plan

**Project:** PaCheck PH Android App (Kotlin / Jetpack Compose) + 1:1 Interactive HTML Preview  
**Target Platform:** Android-first (Google Play + optional APK staging) before iOS  
**Target Jurisdiction:** Philippines (default baseline: RA 10173, NPC Circular 2025-01, RA 4200, RA 10962, RA 11967, BSP Circular 1166, NTC / SIM Registration Act RA 11934) + Google Play Policies  
**Date:** 2026-12-02  
**Status:** Locked Plan (Post-Interrogation)

---

## 1. Locked Product & Architecture Decisions

| Decision Area | Locked Choice | Why / Conflict Mitigated |
| :--- | :--- | :--- |
| **Visual Preview Deliverable** | 1:1 Interactive HTML Android App Preview ([pacheck_ph_android_app_preview.html](file:///d:/Apps%20to%20build/PaCheck%20PH%20Mobile/pacheck_ph_android_app_preview.html)) | Opens directly in Chrome/Edge with zero server setup while faithfully matching Android Material 3 ergonomics and PaCheck PH's Civic-Transit design tokens. |
| **Native Stack** | **Kotlin + Jetpack Compose (Material 3)** + **Mapbox Maps SDK for Android** + **CameraX** | Eliminates WebView/Leaflet per-tile billing (unlocks Mapbox's 25,000 free MAU/mo tier), delivers reliable hardware-muted video capture, and avoids thin-wrapper rejection. |
| **Check Pass Billing** | **Web-only top-ups** (GCash QR stays strictly on web; Android app is balance-only with zero in-app checkout or external payment links) | Complies with Google Play Payments Policy without paying the 15%–30% Play Billing fee on closed-loop Check Passes. |
| **Role Scope** | **Unified Consumer App (`Check`, `Earn`, `Rewards`, `Account`)**; Admin stays web-only | Keeps the mobile APK lean and focused while protecting sensitive moderation/error-log surfaces on desktop web. |
| **Native Privacy & Safety Upgrades** | **On-device ML Kit / YuNet face blurring** before upload, **foreground-only Scout Radar + FCM push alerts**, and **instant Block Contributor** | Reduces RA 10173 / NPC Circular 2025-01 server exposure, avoids `ACCESS_BACKGROUND_LOCATION` Play Store rejections, and satisfies UGC safety requirements. |
| **Phone Number Verification** | **6-Digit SMS OTP via Philippine A2P Gateway (Semaphore PH)** + **Android SMS Retriever API** + **Google Play Integrity API** | Costs ~₱0.45–₱0.50/SMS (vs ~\$0.06–\$0.10/SMS on Firebase Phone Auth), auto-fills OTPs with zero `READ_SMS` permission, and blocks SMS-pumping bots. |

---

## 2. How to Verify Users with PH Mobile Numbers (SMS OTP Architecture)

Adding SMS OTP is the right move for PaCheck PH: it blocks duplicate throwaway Scout accounts, ties prepaid-load redemptions to real PH SIMs, and reduces fake clip disputes.

### Recommended Provider & Cost Comparison (Philippines)
1. **Recommended for PH-only launch — Local Philippine A2P Gateway (Semaphore PH or ITEXMO):**
   - **Cost:** ~₱0.45 to ₱0.50 per SMS (prepaid credits, no monthly minimum on Semaphore).
   - **Telco Delivery:** Direct local A2P binds to **Globe, Smart, and DITO** with fast (<10–30s) delivery and lower spam-filter drop rates.
   - **Sender ID:** Register an alphanumeric Sender ID (e.g., `PaCheckPH`) through the gateway. Allow **5–15 business days** for Globe, Smart, and DITO approval under NTC / RA 11934 anti-scam rules. **Never include URLs/links inside OTP SMS messages** (Globe aggressively drops SMS containing links).
2. **Alternative (Higher Cost, Multi-Country) — Firebase Phone Auth:**
   - Requires Blaze pay-as-you-go plan; only 10 free SMS/day project-wide, then roughly **\$0.06–\$0.10+ per SMS** (~₱3.50–₱5.80/SMS) to PH numbers—7× to 11× pricier than Semaphore PH.

### Exact Android OTP Flow (Zero Dangerous Permissions)
1. **Normalize & Validate:** Accept only valid Philippine mobile prefixes (`09XXXXXXXXX` -> `+639XXXXXXXXX`).
2. **Attest Before Sending (Anti-SMS Pumping):**
   - Before calling `/api/auth/request_otp.php`, the Android app fetches a **Google Play Integrity API** token.
   - The PHP backend verifies the Play Integrity verdict, checks rate limits (**max 1 OTP / 60s per number, max 3 OTPs / hour per number, max 5 / hour per IP/device**), and refuses emulator/scripted calls before spending SMS credits.
3. **Generate & Store Hashed OTP:**
   - Generate a cryptographically random 6-digit code (`random_int(100000, 999999)`), store `password_hash($otp_code, PASSWORD_DEFAULT)` in an `otp_verification_challenges` table with a **5-minute TTL** and **max 5 wrong attempts**.
4. **Auto-Read Without `READ_SMS` (Android SMS Retriever API):**
   - Include the app's 11-character signing hash in the SMS body:
     ```text
     Your PaCheck PH verification code is 482916. Valid for 5 mins. Never share this code.
     Fa+9qCX9VSu
     ```
   - Android Play Services (`play-services-auth-api-phone`) delivers **only** that matching SMS directly to PaCheck PH for 1-tap/automatic fill—**never declare `READ_SMS` or `RECEIVE_SMS`** in `AndroidManifest.xml` (Google Play blocks them).
5. **Issue Mobile Bearer Session:**
   - On OTP match, mark `mobile_verified_at` in `user_accounts`, issue a short-lived **access token + rotating refresh token** stored in Android Keystore / EncryptedSharedPreferences, and keep the user signed in (only re-requiring OTP on new devices, password resets, or high-value reward mobile changes).

---

## 3. Native Android Architecture & Backend Upgrades

### Android Modules (Kotlin / Jetpack Compose)
- **Auth & Session Module:** Phone + SMS OTP flow, SMS Retriever listener, Play Integrity attestation, EncryptedSharedPreferences token vault.
- **Map & Check Module:** **Mapbox Maps SDK for Android** (Streets / Satellite styles, emerald available pins, orange private / red restricted overlays, district chips, 3-snap Material 3 BottomSheet).
- **Foreground Scout Radar Module:** `ACCESS_FINE_LOCATION` + `ACCESS_COARSE_LOCATION` **only while on-duty in foreground** (with Android prominent disclosure dialog before enabling) + **Firebase Cloud Messaging (FCM)** push notifications triggered by the backend when a requester pins within 200m of a recently checked-in Scout. **No `ACCESS_BACKGROUND_LOCATION`.**
- **Native 3-Second CameraX Studio:**
  - `AndroidManifest.xml` explicitly **omits `RECORD_AUDIO`** (hardware/OS enforcement of RA 4200 zero-audio capture).
  - Live `CameraX` capture only (no MediaStore/gallery intent).
  - **On-Device Face Blur Pipeline:** ML Kit Face Detection (or bundled YuNet ONNX via ONNX Runtime Mobile) blurs detected faces in real time and bakes the blur onto the recorded 3.5-second MP4 **before upload** so unblurred bystander faces never leave the Scout's phone.
  - Gyroscope heading delta (`Sensor.TYPE_ROTATION_VECTOR`) + luminance frame check + 1-tap `Guard asked me to stop (zero penalty)` button.
- **UGC Clip Player & Safety Controls:** Muted ExoPlayer loop, Approve (+15 pts), Report/Dispute reason sheet, and **instant Block Contributor** (immediately filters blocked Scout IDs locally and persists to backend).
- **Two-Bucket Rewards Wallet:**
  - Check Passes card displays balance + non-expiring RA 10962 notice + web-sync status (**zero buy buttons, zero QR codes, zero external checkout links**).
  - Scout Points card enables Globe/Smart/DITO prepaid load and merchant eGC redemptions.

### Required Backend Adjustments (`PaCheck PH` PHP API)
1. **Token Auth Layer:** Add `mobile_auth_tokens` table + `Authorization: Bearer <token>` support alongside existing PHP web sessions in `shared/connect_database_and_load_current_user.php`.
2. **OTP Endpoints & Table:** Add `otp_verification_challenges` table + `/api/request_sms_otp.php` and `/api/verify_sms_otp.php` (Semaphore PH + Play Integrity verification).
3. **Blocked Contributors Table:** Add `blocked_contributors (blocker_user_id, blocked_user_id, created_at)` + `/api/block_or_unblock_contributor.php` and exclude blocked Scouts from returned clips/requests.
4. **FCM Device Token Registration:** Add `mobile_push_tokens` table + dispatch push notifications when new requests open near active Scouts.
5. **Production Hosting & TLS:** Move from localhost SQLite to HTTPS API hosting (and migrate SQLite -> PostgreSQL/MySQL when concurrent mobile traffic scales beyond single-node WAL limits).

---

## 4. Phased Execution Milestones

- **Phase 1 (Complete in this turn):** Lock Android architecture + build 1:1 interactive HTML Android preview (`pacheck_ph_android_app_preview.html`) covering OTP auth, Map + Check, Foreground Scout Radar + Push Alert, On-Device Face-Blur CameraX Studio, Block Contributor, Web-Synced Rewards Wallet, and Settings.
- **Phase 2 (Backend Readiness & Legal/Telco Clearances):** Register Semaphore PH Sender ID (`PaCheckPH`), start DTI E-Commerce Trustmark (`trustmark.dti.gov.ph`) + legal counsel review (RA 10173/NPC 2025-01, RA 10962, BSP 1166), and add Bearer auth + OTP + Block + FCM endpoints to PHP backend.
- **Phase 3 (Kotlin / Jetpack Compose Build):** Scaffold Android project (`minSdk 26`, `targetSdk 35`), integrate Mapbox Maps SDK, CameraX + ML Kit on-device face blur, SMS Retriever + Play Integrity, and ExoPlayer clip review.
- **Phase 4 (Closed Testing & Play Store Launch):** Run Google Play closed test (12+ testers for 14 days for personal developer accounts), complete Play Console Data Safety & Permissions declarations (confirming no `RECORD_AUDIO`, no `READ_SMS`, no `ACCESS_BACKGROUND_LOCATION`, no in-app digital checkout), and ship v1.0.

---

## 5. Residual Risks & Counsel Sign-Off Checklist

- **Licensed PH Counsel Review Required Before Public Launch:**
  1. Confirm **RA 10173 & NPC Circular No. 2025-01** compliance (DPO registration, Privacy Impact Assessment, bystander notice/on-device masking sufficiency).
  2. Confirm **BSP Circular No. 1166 & RA 10962** treatment of non-expiring web-purchased Check Passes and Scout reward point redemptions.
  3. Confirm **RA 11967 / DTI E-Commerce Trustmark** registration and **BIR/DOLE** handling for Scout prepaid-load/eGC payouts.
  4. Run formal **IPOPHL** trademark clearance on `PaCheck PH` (Classes 9 & 42).
- **Google Play Review Risk:** Ensure the Android app never links out to web GCash checkout inside the app UI (keep copy strictly informational: *"Passes purchased on your web account sync automatically"*).
