# PaCheck PH (PCPH) — Architecture & Local Run Guide

## Overview

**PaCheck PH (`PCPH`)** is a hyper-local, crowdsourced 3-second silent public street check platform for the Philippines, built with a strict 3-color palette (**PaCheck Emerald `#068457`**, **Obsidian Charcoal `#111513`**, **Crisp White `#FFFFFF`**) across Light and Dark modes.

## Key Capabilities

1. **Flat Real Philippines Map Landing Page:**
   - Top-left `Sign in` and `Create account` buttons, centered navigation links, and top-right `• PCPH` pill badge + Light/Dark theme switch.
   - Full-viewport flat, real interactive **Mapbox Philippines map** (`frontend/src/interactive_philippines_landing_map.ts`) rendered via Leaflet with `mapbox/light-v11` (Light) and `mapbox/dark-v11` (Dark) tiles, an inverse maritime mask hiding neighboring countries, gentle continuous panning drift (pauses on user drag), and pulsing emerald city beacons (Baguio, Metro Manila, Iloilo, Cebu, Davao).
   - Multi-band progressive **feathered blur transition** below the map dissolving seamlessly into the scrollable info sections (*How PaCheck PH works*, *Two ways to use PaCheck PH*, *Built for Philippine privacy and safety*) and footer.

2. **Pop-Up Auth Modal with Morphing Labels:**
   - Centered frosted-glass modal with floating labels that morph upward to the top border on focus or fill, PH mobile number (`09XXXXXXXXX`) authentication, and an in-place `Create account` switcher.

3. **After-Login Floating Glass Workspace & Hamburger Settings Drawer:**
   - **Desktop (`> 860px`):** Unified floating frosted-glass **top nav bar** paired with a collapsible glass side panel (`Check`, `Earn`, `Rewards`, `Admin`).
   - **Mobile (`<= 860px`):** Floating frosted-glass nav bar docks at the **bottom** thumb zone with expandable search and collapsible bottom workspace sheet.
   - **Hamburger Settings Drawer:** Slides from the left with Light/Dark appearance, EN/Taglish language, Sound pings, Street/Satellite default layer, Edit display name, Change password, Suggest permanent outdoor spot, Legal modals, and Sign out.

4. **Gemini API + Mapbox Restricted-Area Intelligence:**
   - Secrets live strictly outside `public/` in `private_storage/external_api_keys_config.php` (gitignored; overrideable via `PCPH_GEMINI_API_KEY` and `PCPH_MAPBOX_ACCESS_TOKEN`).
   - Custom pins, requests, and spot suggestions pass through `shared/classify_restricted_area_with_mapbox_and_gemini.php`: preset security zones → 7-day SQLite cache (`ai_restricted_area_cache`) → parallel Mapbox Reverse Geocoding v6 + Mapbox Tilequery (`landuse`, `poi_label`, `building`, `road`) → Gemini (`gemini-flash-lite-latest` with `gemini-3.1-flash-lite-preview` fallback) classification into `public`, `restricted`, or `private`.
   - Signed-in map sessions load **Mapbox Streets v12** & **Satellite Streets v12** tiles, **Mapbox PH Forward Geocoding**, and persistent shaded overlays for Gemini-discovered restricted/private zones.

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
php "d:\Apps to build\PaCheck PH\tests\verify_gemini_and_mapbox_restricted_area_detection.php" http://127.0.0.1:8080
php "d:\Apps to build\PaCheck PH\tests\verify_micro_recon_mvp_security_and_flows.php" http://127.0.0.1:8080
```
