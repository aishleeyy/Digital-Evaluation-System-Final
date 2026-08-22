# DES Project — CHECKPOINT 2: Angular Frontend + RSTW Branding

Builds on Checkpoint 1 (DB/backend foundation, confirmed working by you). This checkpoint covers
the Angular frontend work needed to actually use that backend, plus the RSTW re-theme.

## ⚠️ What I could and couldn't verify in this sandbox

- **TypeScript compiles cleanly.** I ran `tsc -p tsconfig.json --noEmit` against the real project
  config after every batch of changes — zero errors, every time, on the final state too. This is
  a genuine check, not a guess.
- **I could NOT run a full `ng build` or `ng serve`.** This sandbox's Node (v22.22.2) is just under
  Angular CLI's minimum (v22.22.3+). This is irrelevant to you — you're already on Node v24.19.0 —
  but it means I haven't watched this actually render in a browser. Please run `npm start` and
  click through it; if anything looks visually broken, tell me exactly what and I'll fix it.
- I do not have network access, so I could not verify the Google Fonts CDN link actually loads
  from your machine (it should — it's a standard `fonts.googleapis.com` embed) or that Poppins
  renders as expected.

## What changed

### Central configuration (req #41, #42)
- `src/environments/environment.ts` / `environment.prod.ts` (wired via `angular.json`
  `fileReplacements`) — the **one place** to change the API base URL for local dev, LAN
  deployment, or production. Every component now imports this instead of hardcoding
  `http://127.0.0.1:8000/api`.
- `src/app/core/event-context.ts` (`EventContextService`) — resolves the active `event_id` from
  the backend once and caches it. Every hardcoded `event_id: 1` across the app (welcome, bingo,
  evaluation, admin overview/participants/booths/rewards/evaluations/settings/event-days/reports)
  now goes through this instead.
- I initially deleted `proxy.conf.json` assuming it was dead, then caught that it's actually wired
  into `angular.json`'s `serve` target — restored it correctly rather than leaving that mistake in.

### New: Admin Participant Lookup + Prize Release (req #7, #8, #36, #37)
`admin/participants/` rebuilt from scratch (the old version expected a response shape — `name`,
`game_status`, `claim_status` — that no longer exists after Checkpoint 1 decoupled the local game
system):
- Prominent "ENTER PARTICIPANT CODE" search that auto-opens a detail panel
- Booth-by-booth status grid (assigned/completed, zone, category, completion timestamp)
- Prize Release area: shows NOT RELEASED/RELEASED state, a **RELEASE PRIZE** button that's only
  enabled once the backend confirms completion (the backend re-validates and locks against
  double-release regardless of what the button shows)
- Caught and fixed a real bug before shipping it: the participant list was about to display the
  raw `registered_event_day_id` foreign key as "Day 47" instead of "Day 1" — now resolves the
  actual day number from `/admin/event-days`.

### New: Event Day Control (req #21, #22, #27)
`admin/event-days/` — new page, new nav link. Open/Close/Archive per day, with the required
"are you sure — Day N data will be preserved" confirmation before archiving. Also added to
`admin/overview/` as a Day 1/2/3/All Days selector filtering every dashboard metric.

### Admin Overview rebuilt (req #35)
Old cards were built entirely around local game spin/win/claim stats that no longer exist post-
Checkpoint-1 decoupling. Replaced with the exact card set from the brief: Total Participants,
Completed Passports, Booth Visits, Prizes Released, Prizes Pending, Evaluations — plus explicit
Game/Evaluation integration connection status (never fake data).

### Admin Settings extended (req #12, #14)
Added the Fixed Category Quotas vs. Flexible Booth Selection toggle, the exact-booth checklist for
flexible mode, and a "always include Teki/Centerpiece" toggle — all backed by the config endpoints
built in Checkpoint 1.

### Admin Reports rebuilt (req #28, #29)
Was a non-functional stub (one button, no click handler, called nothing). Now: Day 1/2/3/All Days
selector + CSV/PDF buttons for all 9 report types the backend supports (participants, booth
visits, booth summary, prize release, daily summary, evaluations, demographics, comments,
rewards).

### Booth image/zone fixes (req #11, #15-17)
Added the missing "No Zone" option to the admin zone dropdown (backend already validated against
it since Checkpoint 1; frontend just didn't offer it). The existing preview/change/remove image
upload UI was already solid and needed no rework.

### Participant-facing prize status (req #9)
Bingo page now shows a "PASSPORT COMPLETE" block with participant code, prize name (or "No
Prize"), and release status once all booths are done — reading the new backend endpoint from
Checkpoint 1, never exposing admin-only fields.

### RSTW branding (req #31-34) — scoped to the Admin Dashboard
Re-reading the brief: Section 31 explicitly scopes the re-theme to the Admin Dashboard, and
Section 33 says "do not overdesign." I applied the actual RSTW palette (pulled directly from the
branding PDF, not guessed) and Roboto typography to the entire admin shell, login page, and every
admin sub-page (Overview, Participants, Booths settings additions, Event Days, Settings, Reports).
The participant-facing Welcome/Bingo/Game/Evaluation pages keep their existing dark "event kiosk"
theme — that wasn't part of the branding requirement, and re-skinning a working UI without being
asked risked regressing something that already works. I did add one small RSTW gold/maroon accent
to the Bingo page's new prize-status card, since that's a genuinely new element I was adding
anyway.

**Agrandir (the primary RSTW typeface) is a licensed commercial font.** I cannot legally source or
redistribute its font files. `--font-display` falls back to Poppins (a similar bold geometric
sans) with clear instructions in `index.html` for DOST to drop in the real Agrandir `.woff2` files
once licensed, at which point it applies everywhere automatically — no further code changes
needed.

### Cleanup (req #50)
- Deleted `src/app/admindashboard/` — a dead, unrouted component that was also seeding a
  hardcoded fake bearer token into `localStorage` on load. Then caught that `app.ts` still had a
  dangling import to it (which would have broken compilation) and fixed that too, removing the
  unused `isAdminMode` field in the same pass.
- Fixed "Tech Your Thoughts" being reused as the Admin Portal's brand identity on the login page —
  that's the participant welcome page's tagline, not an appropriate identity for an admin tool.
  I deliberately left the tagline itself on the actual Welcome page alone, since it may be
  intentional event copy and rewriting it wasn't something I was asked to do or have grounds to
  decide unilaterally.
- Removed a stray pre-filled fake email (`DES@dost3.ph`, matching no seeded account) from the
  login form.

## Explicitly NOT done in this checkpoint
- Local Game/Evaluation participant-facing implementation is still in place (unchanged from
  Checkpoint 1 — removing it is a separate, larger coordinated change, still pending)
- RSTW re-theme of the participant-facing Welcome/Bingo/Game/Evaluation pages (out of the stated
  scope per Section 31, see above)
- Report filter UI beyond the Day selector (Booth/Zone/Category/Completion Status/Prize Status
  filters exist as backend query params but have no dedicated UI yet)
- Real Agrandir typography (licensing, see above)

## How to verify
```bash
cd des-web
npm start
```
Then open http://localhost:4200, click through the participant flow (should be unchanged from
Checkpoint 1's confirmed-working state), and http://localhost:4200/admin/login to see the
RSTW-themed admin portal. Log in with `admin@dost.gov.ph` / `password` and click through Overview,
Participants (try looking up the participant code from your Checkpoint 1 testing), Event Days,
Settings, and Reports.
