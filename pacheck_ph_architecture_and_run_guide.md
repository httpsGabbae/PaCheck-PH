# PaCheck PH (PCPH) — Architecture & Local Run Guide

## Overview

**PaCheck PH (`PCPH`)** is a hyper-local, crowdsourced 3-second silent public street check platform for the Philippines, built with a strict 3-color palette (**PaCheck Emerald `#068457`**, **Obsidian Charcoal `#111513`**, **Crisp White `#FFFFFF`**) across Light and Dark modes.

## Key Capabilities

1. **Flat Real Philippines Map Landing Page:**
   - Top-left `Sign in` and `Create account` buttons, centered navigation links, and top-right **PaCheck PH** logo (`pacheck_ph_logo_light_surface.png` / `pacheck_ph_logo_dark_surface.png`, switching to compact pin mark on mobile) + Light/Dark theme switch.
   - Full-viewport flat, real interactive **Mapbox Philippines map** (`frontend/src/interactive_philippines_landing_map.ts`) rendered via Leaflet with `mapbox/light-v11` (Light) and `mapbox/dark-v11` (Dark) tiles, an inverse maritime mask hiding neighboring countries, gentle continuous panning drift (pauses on user drag), and pulsing emerald city beacons (Baguio, Metro Manila, Iloilo, Cebu, Davao).
   - Multi-band progressive **feathered blur transition** below the map dissolving seamlessly into the scrollable info sections (*How PaCheck PH works*, *Two ways to use PaCheck PH*, *Built for Philippine privacy and safety*) and footer.

2. **Pop-Up Auth Modal with Clean Morphing Labels:**
   - Centered frosted-glass modal with transparent text-only floating labels that morph smoothly upward inside the top of each input on focus or fill (no border box), digit-only PH mobile number (`09XXXXXXXXX`) enforcement with fixed `admin` Sign-in support, and an in-place `Create account` switcher.

3. **After-Login Floating Glass Workspace & Hamburger Settings Drawer:**
   - **Desktop (`> 860px`):** Unified floating frosted-glass **top nav bar** paired with a collapsible glass side panel (`Check`, `Earn`, `Rewards`, `Admin`).
   - **Mobile (`<= 860px`):** Floating frosted-glass nav bar docks at the **bottom** thumb zone with expandable search and collapsible bottom workspace sheet.
   - **Hamburger Settings Drawer:** Slides from the left with Light/Dark appearance, EN/Taglish language, Sound pings, Street/Satellite default layer, Edit display name, Change password, Suggest permanent outdoor spot, Legal modals, and Sign out.

4. **Gemini API + Mapbox Restricted-Area Intelligence:**
   - Secrets live strictly outside `public/` in `private_storage/external_api_keys_config.php` (gitignored; overrideable via `PCPH_GEMINI_API_KEY` and `PCPH_MAPBOX_ACCESS_TOKEN`).
   - Custom pins, requests, and spot suggestions pass through `shared/classify_restricted_area_with_mapbox_and_gemini.php`: preset security zones → 7-day SQLite cache (`ai_restricted_area_cache`) → parallel Mapbox Reverse Geocoding v6 + Mapbox Tilequery (`landuse`, `poi_label`, `building`, `road`) → Gemini (`gemini-flash-lite-latest` with `gemini-3.1-flash-lite-preview` fallback) classification into `public`, `restricted`, or `private`.
   - Signed-in map sessions load **Mapbox Streets v12** & **Satellite Streets v12** tiles, **Mapbox PH Forward Geocoding**, and persistent shaded overlays for Gemini-discovered restricted/private zones.

5. **Admin Command Center Dashboard & Automatic Error Logging:**
   - Accessible to admin accounts (`admin` / `Admin123`) via the floating nav `Dashboard` pill or the `Admin` panel tab (`frontend/src/admin_dashboard_overview_and_logs_panel.ts`, `public/api/get_admin_dashboard_overview_and_logs.php`).
   - Displays live KPI statistics, 7-day check activity chart, request category breakdown, platform telemetry, Typhoon/Curfew safety controls, actionable Reports & Moderation queues, filterable SQLite `system_error_and_event_logs` (auto-capturing API 4xx/5xx responses, uncaught exceptions, and admin audit events), registered users directory (with Suspend/Restore), active outdoor spots (Pause/Enable), and cached Gemini + Mapbox AI zone verdicts.

## Run Locally (Windows PowerShell)

```powershell
& "d:\Apps to build\PaCheck PH\start_local_pacheck_ph_server.ps1"
```

Open `http://127.0.0.1:8080` in Chrome or Edge.

### Starter Seeded Accounts (SQLite)
| Role | Login Credential | Password |
| :--- | :--- | :--- |
| Fixed Admin | `admin` | `Admin123` |
| Requester | `09171110001` | `beta1234` |
| Scout | `09172220002` | `beta1234` |
| Ops Admin (legacy test) | `09179990009` | `admin1234` |

### Rebuild Frontend & Run Verification Suites

```powershell
Set-Location "d:\Apps to build\PaCheck PH\frontend"
npm run build

php "d:\Apps to build\PaCheck PH\database\initialize_micro_recon_sqlite_database.php"
php "d:\Apps to build\PaCheck PH\tests\verify_fixed_admin_account_and_digit_input_guard.php" http://127.0.0.1:8080
php "d:\Apps to build\PaCheck PH\tests\verify_gemini_and_mapbox_restricted_area_detection.php" http://127.0.0.1:8080
php "d:\Apps to build\PaCheck PH\tests\verify_micro_recon_mvp_security_and_flows.php" http://127.0.0.1:8080
```
