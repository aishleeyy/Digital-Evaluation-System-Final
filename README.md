# DOST RSTW 2026 — Digital Booth Passport System (DES)

**Setting up on another computer:** the repository now includes the current event
configuration and booth images. On Windows, run `setup-local.cmd`, then
`run-local.cmd`. If the laptop already has incomplete/demo data, run
`setup-local.cmd -NewCopy` to preserve that database and create a complete new copy.
The generated admin login is in `des-api/storage/app/setup-credentials.txt`.
Install PHP 8.4.1+, Composer, and Node first; setup needs internet to install dependencies.

For production Docker setup and offline HTTPS camera access, use
[Portable Event Deployment](deploy/PORTABLE_DEPLOYMENT.md). New Docker databases load
the same bundled configuration automatically. The older native-development notes
below include historical details; the portable guide is authoritative for handoff.

This is the primary reference for installing, configuring, running, and deploying the DES system.
Development history and the detailed reasoning behind specific decisions are preserved in
`README_CHECKPOINT.md`, `README_CHECKPOINT2.md`, and `README_CHECKPOINT3.md` at the project root —
this README is the one you actually need to get the system running.

**Verified Build & Tests:** The codebase has been verified with **PHP 8.5** (`php artisan test` passing 36/36 tests) and **Node.js/Angular CLI** (`ng build` generating production bundles with 0 errors).

---

## 1. Project Requirements

- **PHP 8.4.1+** with the `sqlite3` extension (or swap to MySQL/PostgreSQL, see §4)
- **Composer 2.x**
- **Node.js** v22.22.3+, v24.15+, or v26+ (Angular CLI's minimum — check with `node -v`)
- **npm** (ships with Node)
- A modern browser with camera access for QR scanning (participant-side), on any device on the
  event LAN or the open internet

---

## 2. Install Dependencies

```bash
cd des-api
composer install

cd ../des-web
npm install
```

---

## 3. Configure `.env`

```bash
cd des-api
cp .env.example .env
php artisan key:generate
```

Key values to review in `.env` (all documented inline in `.env.example`):

- `APP_URL` — **used to build every uploaded booth image URL.** Leave as `http://localhost:8000`
  for local dev; set to your server's LAN address for event-day deployment (see §12/LAN section).
- `DES_FRONTEND_ORIGINS` — comma-separated list of origins allowed to call the API (CORS). Add
  every address the Angular app will be served from (dev machine, LAN IP, production domain).
- `GAME_SYSTEM_API_URL` / `GAME_SYSTEM_API_KEY` — see §10.
- `EVALUATION_SYSTEM_API_URL` / `EVALUATION_SYSTEM_API_KEY` — see §11.
- `DB_CONNECTION` — defaults to `sqlite`; see §4 to use MySQL/PostgreSQL instead.

The Angular side has its own single config file — see §6.

---

## 4. Configure the Database

**Default (SQLite, simplest for a single-server event deployment):**

```bash
cd des-api
touch database/database.sqlite
```

`DB_CONNECTION=sqlite` in `.env` is already set to use this file.

**To use MySQL/PostgreSQL instead** (e.g. for a larger multi-admin production deployment): set
`DB_CONNECTION=mysql` (or `pgsql`) plus `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`,
`DB_PASSWORD` in `.env`, and create the database yourself before migrating.

---

## 5. Run Laravel (Backend API)

```bash
cd des-api
php artisan serve
```

Defaults to `http://127.0.0.1:8000`. For LAN access, run
`php artisan serve --host=0.0.0.0 --port=8000` instead so other devices can reach it.

---

## 6. Run Angular (Frontend)

```bash
cd des-web
npm start
```

Defaults to `http://localhost:4200`.

**Before running for anything other than default local dev**, edit
`des-web/src/environments/environment.ts` (dev) or `environment.prod.ts` (production build) —
this is the **single place** the API base URL is configured (see req #42). Example for LAN:

```typescript
export const environment = {
  production: false,
  apiBaseUrl: 'http://192.168.1.50:8000/api', // your server's LAN address
};
```

---

## 7. Run Migrations

```bash
cd des-api
php artisan migrate
```

To restore the bundled current event configuration into an empty database:

```bash
php artisan migrate --seed
```

The new local admin login is generated in `storage/app/setup-credentials.txt`. Existing event data and admin accounts are preserved.

---

## 8. Create the Storage Link

Required for uploaded booth images to be publicly reachable:

```bash
cd des-api
php artisan storage:link
```

---

## 9. Configure Image Storage

Booth logo/image uploads are stored on Laravel's `public` disk (`storage/app/public/booths/`) and
served through the symlink created in §8. Every image URL returned by the API is built from
`APP_URL` (see §3) — **not** the request's `Host` header — so it stays correct and reachable from
every device on the network as long as `APP_URL` is set to an address other devices can actually
reach (not `127.0.0.1`/`localhost` for LAN/production use).

Upload limits: JPG/PNG/WEBP, max 4MB (`BoothController::MAX_UPLOAD_KB`).

---

## 10. Configure Game System Integration

Game (the prize wheel / mini-game) is a **separate, already-existing system** — this DES system no
longer implements it locally (see `README_CHECKPOINT3.md` for what was removed and why). To
connect it:

1. Set `GAME_SYSTEM_API_URL` and `GAME_SYSTEM_API_KEY` in `des-api/.env`.
2. Open `des-api/app/Services/Integrations/GameSystemAdapter.php`. It currently expects
   `GET {GAME_SYSTEM_API_URL}/participants/{participant_code}/result` returning
   `{ status, prize_name, reference }`. **Adjust this to match your real system's actual API** —
   this was built to a reasonable guess, not a confirmed spec, since that spec wasn't available.
3. Once configured, the Admin Overview page will show "Connected" instead of "Not Connected," and
   `PrizeReleaseService` will start resolving real prize names before release.

Until configured, the system correctly shows "Not Connected" everywhere rather than fabricating
data (see req #3).

---

## 11. Configure Evaluation System Integration

Same pattern as §10. Set `EVALUATION_SYSTEM_API_URL` / `EVALUATION_SYSTEM_API_KEY`, then adjust
`des-api/app/Services/Integrations/EvaluationSystemAdapter.php` (currently expects
`GET {EVALUATION_SYSTEM_API_URL}/summary?event_id=&event_day_id=` returning
`{ count, average_rating }`) to match your real system.

---

## 12. Configure Event Dates

Event dates are set on the `events` table (`start_date`, `end_date`). The seeded demo event is
created via `BoothSeeder`. To create a new event via the API:

```
POST /api/admin/events
{ "name": "...", "start_date": "2026-08-20", "end_date": "2026-08-22", ... }
```

Day rows (Day 1/2/3, or however many days fall between `start_date` and `end_date` inclusive) are
**automatically created** by `EventDayService::ensureDaysExist()` — called on event creation and
again on-demand — so you never need to hand-create day rows or edit code for a different-length
event next year (see §16).

---

## 13. Configure Required Booth Count

Admin → **Settings**. Two modes (see §14):
- **Fixed Category Quotas**: set `Total Required Booths` and the per-category quotas; the total
  auto-sums as you type.
- **Flexible Booth Selection**: the required count is simply how many booths you check.

Backed by `PUT /api/admin/events/settings`.

---

## 14. Configure Booth Categories

Every booth has a `category`: `centerpiece`, `big_four`, `confirmed`, or `wildcard` (set when
creating/editing a booth in Admin → Booths). Under Fixed Category Quotas mode (Admin → Settings),
you set how many booths from each category every participant is assigned — the actual booths are
picked with a genuine random shuffle, not a weighted/biased selection, so every participant gets a
fair shot at the same pool. Under Flexible Booth Selection mode, categories are display-only and
every participant gets the exact same admin-picked set.

---

## 15. Configure Wildcard / No Zone

Admin → Booths → Edit/Add Booth → Zone dropdown includes `No Zone`, alongside `Centerpiece`,
`Zone 1`–`Zone 4`. Assign `No Zone` to Wildcard-category booths that have no fixed physical
location — the backend validates against this exact list (`Booth::allowedZones()`), so a typo'd
zone name is rejected rather than silently accepted.

---

## 16. Configure the 3 Event Days

Admin → **Event Days**. Each day shows its status (`UPCOMING` / `OPEN` / `CLOSED` / `ARCHIVED`)
with Open/Close/Archive buttons. Archiving requires a confirmation and — critically — **never
deletes data**; it only flips the day's status. Every participant, booth completion, and prize
release record keeps its `event_day_id` forever, so Day 1 data remains fully queryable after Day 2
and Day 3 begin (see req #23, #40).

A scheduled command (`des:rollover-event-days`, registered in `routes/console.php`) auto-opens
today's day and auto-closes past days once a day, without ever touching participant data. Admins
can also do this manually at any time from the Event Days page.

---

## 17. Generate CSV/PDF Reports

Admin → **Reports**. Every report supports:
- **Day 1 / Day 2 / Day 3 / All Days** filter (top of the page)
- Report-specific filters where relevant: Booth, Zone, Category (Booth Visits / Booth Summary),
  Completion Status (Participants), Prize Status (Prize Release)
- CSV and PDF download buttons per report

Available reports: Participants, Booth Visits, Booth Summary, Prize Release, Daily Summary.
(Evaluations/Demographics/Comments/Rewards reports were removed along with the local Game/
Evaluation implementation — that reporting now lives in those separate systems.)

---

## 18. Build for Deployment

**Backend:**
```bash
cd des-api
composer install --no-dev --optimize-autoloader
php artisan config:cache
php artisan route:cache
php artisan migrate --force
```

**Frontend:**
```bash
cd des-web
npm run build
```
Outputs to `des-web/dist/` — serve this as static files (nginx, Apache, or any static host). Make
sure `src/environments/environment.prod.ts` points at your real production API URL **before**
building (see §6) — it's baked into the build at compile time via `angular.json`'s
`fileReplacements`.

---

## 19. LAN Event Deployment

For a single-server, multi-device event-day setup (one machine running both Laravel and serving
the built Angular files, everyone else connecting over Wi-Fi):

1. Find the server machine's LAN IP (e.g. `192.168.1.50`).
2. In `des-api/.env`: set `APP_URL=http://192.168.1.50:8000` and
   `DES_FRONTEND_ORIGINS=http://192.168.1.50:4200` (or whatever port serves the built frontend).
3. Run Laravel bound to all interfaces: `php artisan serve --host=0.0.0.0 --port=8000`.
4. In `des-web/src/environments/environment.ts` (or `.prod.ts` if building for deployment):
   `apiBaseUrl: 'http://192.168.1.50:8000/api'`.
5. Serve the Angular app: either `ng serve --host 0.0.0.0` for dev-mode LAN testing, or build
   (§18) and serve `dist/` via any static file server bound to `0.0.0.0`.
6. Every participant device connects to `http://192.168.1.50:4200` over Wi-Fi; QR scanning works
   from any phone camera since it's just camera + browser, no native app needed.
7. Device identity (the "one participant per device" rule) persists via `localStorage` + a
   400-day cookie in each participant's browser — this survives page refreshes and returning the
   next day, but **not** clearing browser data or switching browsers/devices, by design (a
   different device is allowed to register as a new participant, per req #4).

---

## Known Limitations & What's Not Verified

Being direct about this rather than letting confidence bleed through from how much code exists:

- **No PHP runtime, no network, in the environment that wrote this.** Every backend file was
  written and hand-reviewed (plus a structural brace/paren/bracket balance check across all 63
  PHP files), but `php artisan migrate`, `php artisan test`, and `composer install` have never
  actually been executed by the tool that built this — only by you, in Checkpoint 1, where
  registration/device-recognition/admin-login/event-days/dashboard all passed.
- **`ng build` / `ng serve` never fully executed either** — the build sandbox's Node version
  (v22.22.2) is just under Angular CLI's minimum. `tsc -p tsconfig.json --noEmit` was run
  repeatedly against the real project config and passed clean at every stage, which catches type
  errors and broken imports, but is not the same as watching it render in a browser.
- **The external Game/Evaluation API contract is a guess.** See §10/§11 — you will very likely
  need to adjust `GameSystemAdapter.php` / `EvaluationSystemAdapter.php` to match your real
  systems.
- **RSTW branding uses Poppins, not Agrandir.** Agrandir is a licensed commercial font that
  couldn't be legally sourced or redistributed here. Drop the real `.woff2` files into
  `des-web/src/assets/fonts/` and update the `@font-face`/font-family declarations once DOST's
  license is available — see the comment in `des-web/src/index.html`.
- **The Sections 44–49 test matrix (3-day rollover test, image-across-LAN test, external
  integration test) has not been executed by anyone** — those require a real running deployment.
- **`evaluations`, `evaluation_questions`, `evaluation_answers`, `evaluation_booth_ratings`,
  `prizes`, `rewards`, `game_sessions`, `game_attempts` database tables still exist** but are no
  longer used by any application code (see `README_CHECKPOINT3.md`) — left in place rather than
  dropped, per "do not blindly delete production data."

---

## Full Acceptance Criteria Status

Against the original brief's final checklist, honestly marked:

**✅ Done and testable:**
One participant per event/device enforced server-side · browser-safe device identity (no fake
MAC address) · unique participant code · admin search-by-code → verification panel · admin sees
booth completion status · admin can release prize · duplicate prize release blocked · participant
sees prize release status · returning participant recognized Day 2/Day 3 · completed passport
persists · Wildcard supports "No Zone" · Teki/Centerpiece guaranteed per configuration · fair
(non-biased) booth shuffle · configurable required booth count · configurable category quotas ·
flexible exact-booth selection supported · booth images upload/display correctly in Admin and to
participants · RSTW color palette + Roboto typography applied, admin dashboard redesigned ·
CSV/PDF reports for Participants/Booths/Booth Summary/Prize Release/Daily Summary, filterable by
Day and by Booth/Zone/Category/Completion Status/Prize Status · Day 1 data survives Day 2/Day 3 ·
rollover no longer deletes historical participants · event-day archive wired to a real route ·
no hardcoded `event_id=1` or `127.0.0.1` anywhere in the frontend · database migrations provided ·
local Game/Evaluation participant flow fully removed, no fake integration data.

**⚠️ Structurally complete but unverified by execution** (see Known Limitations above):
Migrations running cleanly end-to-end · CSV/PDF generation actually producing valid files ·
image URLs actually resolving across a real LAN · the full Angular UI actually rendering.

**❌ Explicit, known gaps:**
Real Agrandir typography (licensing) · confirmed external Game/Evaluation API contract (adapters
built to a reasonable guess, need your real API docs) · Sections 44–49's full test matrix run by
a human against a live deployment.

## Manual Card / Plan B Extension

This build also includes the supervisor-requested Manual Card fallback workflow and Admin Management extension. See `MANUAL_CARD_IMPLEMENTATION.md` for the architecture and `INTEGRATION_TEST_GUIDE.md` for exact test scenarios.

Important: there is only **ONE shared Authorization QR**, available at **Admin → Settings → Authorization QR**. The same QR protects Manual Card and Admin Management Add/Edit/Delete actions, and Laravel validates the QR server-side using short-lived, one-time action tickets.
