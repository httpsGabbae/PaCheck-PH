# PaCheck PH — Shared Web & Android API Contract (v1.1)

Every JSON response includes `X-PCPH-API-Version: 1.1` and `Cache-Control: no-store`.

## Authentication & Security Rules
- **Web clients:** HttpOnly, SameSite=Lax PHP session cookie + `X-PCPH-CSRF-Token` header on all state-changing `POST` requests.
- **Android clients:** `Authorization: Bearer <access_token>` (24h TTL) paired with rotating 30-day refresh tokens (`POST /api/refresh_mobile_auth_token.php`). Token replay revokes the entire token family.
- **Expired/Invalid Bearer:** All authenticated GET/POST endpoints — including `get_current_user_account_and_activity.php` and `list_active_points_of_interest.php` — return **HTTP `401`** when an invalid/expired `Authorization: Bearer` header is presented.
- **Content-Type & Origin:** JSON POST endpoints require `Content-Type: application/json` (`415` otherwise) and same-scheme/same-host `Origin` when present (`403` otherwise).

## Endpoint Directory

| Method & Route | Auth / Role | Request Fields | Key Responses & Statuses |
| :--- | :--- | :--- | :--- |
| `POST /api/register_or_login_user_account.php` | Public (`logout`: Auth) | `action` (`login`\|`register`\|`logout`), `mobile_number`, `password` (6–72), `display_name` (register), `client_type` (`web`\|`android_mobile`), `device_label` | `200`/`201` `{status, user_id, display_name, check_pass_balance, earned_reward_points, csrf_token, mobile_tokens?}` |
| `POST /api/request_sms_otp.php` | Public + optional Play Integrity | `mobile_number`, `play_integrity_token?` (bound to `sha256("pacheck_otp:<mobile>:<minute>")`) | `201` `{status:'otp_sent', challenge_id, mobile_number, account_exists, expires_in_seconds:300, resend_cooldown_seconds:60}` (blocks admin accounts) |
| `POST /api/verify_sms_otp.php` | Public | `challenge_id`, `mobile_number`, `otp_code` (6 digits), `display_name?`, `device_label?` | `200`/`201` `{status, user_id, mobile_verified_at, mobile_tokens}` |
| `POST /api/refresh_mobile_auth_token.php` | Public (Refresh token) | `refresh_token`, `device_label?` | `200` `{status:'refreshed', mobile_tokens}` \| `401` (replay revokes family) |
| `POST /api/delete_user_account.php` | Auth (non-admin) | `confirmation_text: "DELETE"`, `current_password?` (required for non-OTP accounts) | `200` `{status:'deleted', message}` — erases PII, unlinks owned clips, revokes tokens |
| `GET /api/get_current_user_account_and_activity.php` | Session / Bearer (Guest allowed without Bearer) | — | `200` `{authenticated, user, scout_reputation, safety_status, prepaid_load_catalog, available_egc_catalog, requester_requests (with lifecycle_timeline & freshness), scout_assignments, reward_redemptions, account_ledger_entries, blocked_contributors, saved_locations}` \| `401` on invalid Bearer |
| `POST /api/update_user_profile_and_password.php` | Auth | `action`: `update_display_name` \| `change_password` \| `update_heat_presence_preference` \| `update_scout_radius` (`200`\|`500`\|`1000`) | `200` `{status, message}` (password change revokes other mobile tokens) |
| `GET/POST /api/manage_saved_locations.php` | Auth | POST: `action` (`save`\|`delete`), `label`, `district_label`, `latitude`, `longitude`, `point_of_interest_id?` \| `saved_location_id` | `200`/`201` `{saved_locations}` |
| `GET/POST /api/block_or_unblock_contributor.php` | Auth | POST: `action` (`block`\|`unblock`), `target_user_id`, `reason_note?` | `200` `{status, blocked_contributors}` |
| `GET /api/list_active_points_of_interest.php` | Session / Bearer (Guest anonymized without Bearer) | — | `200` `{points_of_interest, restricted_zones, active_scout_heat_zones}` \| `401` invalid Bearer \| `403` suspended |
| `POST /api/resolve_and_validate_custom_pin.php` | Auth | `latitude`, `longitude` | `200` `{allowed:true, location_name, district_label, fresh_sighting, nearby_alternative_spots}` \| `403` `{allowed:false, restricted_zone_kind, restricted_zone_bounds}` |
| `POST /api/create_recon_request.php` | Auth | `point_of_interest_id?` \| (`custom_latitude`, `custom_longitude`), `parent_request_id?` (multi-angle), `recon_tag`, `requester_note?` | `201` `{status:'open', recon_request_id, parent_request_id, location_name}` \| `200` deduplicated within 15s \| `402` 0 passes |
| `POST /api/cancel_open_recon_request.php` | Auth (Requester) | `recon_request_id` | `200` `{status:'cancelled', refunded_passes:1}` |
| `POST /api/poll_nearby_open_recon_requests.php` | Auth (Scout) | `is_scout_on_duty`, `scout_latitude?`, `scout_longitude?` | `200` `{is_scout_on_duty, nearby_open_requests}` (filtered by Scout's `preferred_scout_radius_meters`) |
| `POST /api/claim_open_recon_request.php` | Auth (Scout) | `recon_request_id`, `scout_latitude`, `scout_longitude`, `gps_accuracy_meters` | `200` `{status:'claimed', claim_expires_at}` (enforces blocks, anti-collusion, independent multi-angle) |
| `POST /api/start_live_recording_session.php` | Auth (Claimed Scout) | `recon_request_id` | `200` `{recording_session_token, recording_token_expires_at}` |
| `POST /api/upload_and_blur_recon_video.php` | Auth (`multipart/form-data`) | `recon_request_id`, `recording_session_token`, GPS fields, `scout_quick_verdict`, `live_video` (MP4/WebM <=4MB) | `200` `{status:'submitted', video_expires_at, privacy_summary}` |
| `GET /api/stream_blurred_recon_video.php` | Auth OR `?share_token=` | Query: `recon_request_id`, optional `share_token` | `200`/`206` `video/mp4` byte-range stream |
| `POST /api/create_temporary_clip_share_link.php` | Auth (Requester) | `recon_request_id`, `action` (`create`\|`revoke`), `expires_in_minutes` (10–120) | `201` `{share_url, share_stream_path, expires_at}` |
| `POST /api/approve_or_dispute_recon_video.php` | Auth (Requester) | `recon_request_id`, `decision` (`approve`\|`dispute`), `dispute_reason?` | `200` `{status}` (allows reporting both `submitted` and `approved` clips) |
| `POST /api/report_unsafe_or_guard_block.php` | Auth (Claimed Scout) | `recon_request_id`, `reason` (`guard_asked_to_stop`\|`property_owner_objection`\|`unsafe_surroundings`\|`harassment`\|`suspicious_activity`\|`unsafe_weather`\|`poor_network`\|`personal_emergency`) | `200` `{status:'cancelled_unsafe', reason}` — refunds pass, zero Scout penalty |
| `GET/POST /api/restricted_area_appeals.php` | Auth | POST: `latitude`, `longitude`, `location_label`, `current_classification`, `requester_explanation` | `201` `{status:'pending', appeal_id}` |
| `GET /api/street_coverage_and_trends.php` | Auth | Optional `?compare_poi_ids=id1,id2` | `200` `{coverage_heatmap, street_condition_trends, comparison?}` |
| `GET /api/location_weather_context.php` | Auth | `?latitude=<float>&longitude=<float>` | `200` `{weather_available, is_external_weather_data:true, temperature_c, precipitation_mm, weather_label, fetched_at, disclaimer}` |
| `GET/POST /api/community_street_updates.php` | Auth | POST: `action` (`create`\|`report`), location + `update_category` (`blocked_sidewalk`\|`missing_ramp`\|`pedestrian_crossing`\|`flooding_alert`\|`roadwork_obstacle`\|`crowd_update`), `summary_note` | `200`/`201` moderated community observations (separate from verified Scout clips, 12h expiry) |
| `GET /api/system_health.php` | Public (Diagnostics: Admin) | — | `200` `{status:'ok', api_version:'1.1', database_ok, server_manila_time, admin_diagnostics?}` |
| `GET /api/get_admin_dashboard_overview_and_logs.php` | Admin only | — | `200` metrics, queues, `coverage_gap_analytics`, `transaction_reconciliation`, `live_operations_overview`, logs |
| `POST /api/admin_manage_safety_and_fulfillment.php` | Admin only | `action`: safety settings, disputes, `fulfill_load_redemption`, `reject_load_redemption`, `review_restricted_area_appeal`, `manual_resolve_request`, `moderate_community_update`, user suspension, spot active toggle | `200`/`201` audited admin result |
