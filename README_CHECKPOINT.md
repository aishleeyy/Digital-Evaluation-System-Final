# DES Project — CHECKPOINT 1: Database & Backend Foundation

**This is not the final deliverable.** Per your instruction, this is a checkpoint after the
database/backend foundation phase, for you to review before the Angular frontend and RSTW
branding work begins.

## ⚠️ Important: this backend has NOT been executed/tested in my sandbox

My working environment has **no PHP runtime and no network access** (no `composer install`, no
`php artisan migrate`, no `php artisan test`). Every file below was written and carefully
hand-reviewed (including a structural brace/paren balance pass across all 73 touched/added PHP
files), but I could not actually run it. Before you rely on it, please run, in `des-api/`:

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan test        # if you want to run the existing test suite against the new schema
php artisan serve
```

If `migrate` throws anything, that's exactly the kind of issue I'd normally catch myself with
`php artisan migrate` in a sandbox — please paste me the error and I'll fix it immediately.

## What changed in this checkpoint (backend only — frontend untouched so far)

### Database (`des-api/database/migrations/2026_08_21_*.php`) — 8 new migrations, no data loss
- `booth_requirement_mode` + `centerpiece_always_included` on `events`
- `event_required_booths` pivot (Flexible Booth Selection mode)
- `event_days` table — proper relational Day 1/2/3 status (UPCOMING/OPEN/CLOSED/ARCHIVED),
  replacing the old JSON-snapshot-only `event_day_archives` approach
- `participant_devices` — browser-safe device identity (SHA-256 hash of a client-generated UUID,
  never a fake MAC address), unique per `(event_id, device_identifier_hash)`
- `participant_code` (unique per event, case-insensitive lookup) + `registered_event_day_id` on
  `participants`
- `event_day_id` on `bingo_card_booths` (which day a booth was actually completed on)
- `image_url` on `booths`, alongside the existing `logo_url` (see image-field audit below)
- `prize_releases` — dedicated audit table (participant, event, event_day, prize name/reference,
  status, released_at, released_by_admin_id), decoupled from the local game system

### Services (`des-api/app/Services/`)
- `DeviceIdentityService` — find-or-register a participant by device UUID, race-safe
- `ParticipantCodeService` — short human-readable codes (e.g. `HQ5P4P`), no ambiguous characters
- `EventDayService` — open/close/archive days; **archiving never deletes data**, only flips status
- `BoothAssignmentService` — rewritten: configurable Fixed Quotas / Flexible Selection modes,
  guaranteed Centerpiece/Teki inclusion, genuine random shuffle (no more weighted-by-usage bias)
- `BoothProgressService`, `PrizeReleaseService` (row-locked, idempotent, one release per
  participant, gated on booth completion)
- `Integrations/GameSystemAdapter`, `Integrations/EvaluationSystemAdapter` — config-driven via
  `GAME_SYSTEM_API_URL` / `EVALUATION_SYSTEM_API_URL`; return `connected: false` and never
  fabricate data when unconfigured

### Controllers
- `ParticipantController` — rewritten around device identity + returning-user recognition +
  admin lookup-by-code + participant-facing prize status (no admin-only fields exposed)
- `ScanController::complete` — **server is now authoritative**: validates the booth is actually
  assigned to the participant (previously trusted `expected_booth_id` blindly), is idempotent on
  re-scans ("already completed", no duplicate record), and tags completions with the event day
- `BoothController` — standardized `logo_url`/`image_url` response shape, file type/size
  validation, zone/category validated against an explicit allow-list (including "No Zone"), image
  URLs built from `APP_URL` (LAN-safe, never localhost-hardcoded)
- `EventController` — Flexible Booth Selection endpoints, new event auto-creates its day rows
- New `EventDayController` (open/close/archive), new `PrizeController` (release, with 409 on
  duplicate release or incomplete passport)
- `AdminController::dashboard` — rewritten for Day 1/2/3/All-Days filtering, prize
  released/pending counts, and Game/Evaluation integration status (removed a dead, unrouted
  duplicate day-archive method I found while auditing)
- `ReportController` — added `event_day_id`/`day` filtering to every report, added `participant_code`
  to relevant reports, added `booth-summary`, `prize-release`, and `daily-summary` report types,
  lightly RSTW-branded the generated PDF (maroon header, full report overhaul is a frontend-phase item)

### Other
- `RolloverEventDays` console command — **the destructive
  `Participant::where('event_id', $event->id)->delete()` line is gone.** It now only
  auto-opens/auto-closes day status; admins can also do this manually via `EventDayController`.
- `.env.example`, `config/cors.php`, `config/services.php` — LAN-configurable CORS origins,
  `GAME_SYSTEM_API_URL`/`EVALUATION_SYSTEM_API_URL`/keys, `APP_URL` documented as the source of
  every image URL.
- `routes/api.php` — all of the above wired up. Local `/game/*` and `/evaluation` routes were
  **deliberately left in place** (not yet removed) because the Angular frontend still calls them
  directly — removing them now would break the currently-working flow before the frontend switches
  to the integration adapters. That removal is planned together with the frontend phase.

## Explicitly NOT done yet (next phases, per your acceptance criteria list)
- Angular frontend: nothing has been touched yet (device UUID generation/storage, participant
  code UI, admin dashboard, event-day controls, prize release UI, image upload UI, hardcoded
  `event_id`/API base URL removal, report filters)
- RSTW branding (Agrandir/Roboto, color palette, full dashboard redesign)
- Removing the local Game/Evaluation *participant-facing* implementation (kept alive for now, see
  above)
- Report filter UI (backend supports the filters now; no UI calls them yet)

## Files touched
See `CHANGED_FILES.txt` in this ZIP for the exact list.
