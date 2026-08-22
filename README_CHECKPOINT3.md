# DES Project — CHECKPOINT 3: Local Game/Evaluation Removal

Builds on Checkpoints 1 (DB/backend foundation) and 2 (Angular frontend + RSTW branding), both
confirmed working by you. This checkpoint executes req #2: removing the local duplicate Game and
Evaluation participant-facing implementation, since both already exist as separate systems that
you'll integrate directly.

## What was deleted

### Backend (`des-api/`)
- `app/Http/Controllers/Api/GameController.php` — deleted
- `app/Http/Controllers/Api/EvaluationController.php` — deleted
- `app/Models/GameSession.php`, `GameAttempt.php`, `Evaluation.php`, `EvaluationAnswer.php`,
  `EvaluationBoothRating.php`, `EvaluationQuestion.php`, `Prize.php` — deleted
- `database/seeders/PrizeSeeder.php` — deleted (was already unrouted/never called, and referenced
  the now-deleted `Prize` model)
- All `/game/*`, `/evaluations/*`, `/admin/questions*`, `/admin/rewards*`, `/admin/evaluations*`
  routes — removed from `routes/api.php`
- `AdminController`: removed `questions()`, `storeQuestion()`, `updateQuestion()`,
  `destroyQuestion()`, `rewards()`, `storeReward()`, `updateReward()`, `destroyReward()` — all were
  local Evaluation-question / prize-wheel-inventory management, now redundant
- `ReportController`: removed the `evaluations`, `demographics`, `comments`, and `rewards` report
  types (they queried the now-deleted local `Evaluation`/`rewards` data)
- `ParticipantController::adminIndex()`: removed the `has_evaluation` field, which queried the
  deleted local `Evaluation` model
- `Participant` model: removed the `evaluation()` and `gameSession()` relations
- `DatabaseSeeder`: removed local evaluation-question seeding

### What was intentionally NOT deleted
Per req #39 ("do not blindly delete production data"), I did **not** write a migration to drop the
underlying `evaluations`, `evaluation_questions`, `evaluation_answers`, `evaluation_booth_ratings`,
`prizes`, `rewards`, `game_sessions`, and `game_attempts` tables. They remain in the schema,
unmapped by any Eloquent model, holding whatever historical data existed. If you're confident
nothing needs that history, a follow-up migration can drop them cleanly — I left that as your call
rather than making it for you.

### Frontend (`des-web/`)
- `src/app/game/` (all six subcomponents: welcome, instructions, arena, victory, spin-the-wheel,
  prize-claim) — deleted
- `src/app/evaluation/` — deleted
- `src/app/admin/rewards/` and `src/app/admin/evaluations/` — deleted (their backend endpoints are
  gone; Game/Evaluation integration **status** is still visible on the Overview page)
- Also found and removed two more already-dead, unrouted leftovers while auditing this:
  `src/app/admin/comments/` and `src/app/admin/demographics/` — same pattern as the
  `admindashboard/` dead component found in Checkpoint 2, never wired into `app.routes.ts`
- `app.routes.ts`: removed every `/game/*`, `/evaluation`, `admin/evaluations`, `admin/rewards`
  route and import
- Admin sidebar nav: removed the Evaluations/Rewards links
- `reports.ts`: removed the `evaluations`/`demographics`/`comments`/`rewards` report cards (their
  backend endpoints no longer exist)
- `bingo.ts`/`bingo.html`: removed `proceedToEvaluation()` and the "Submit Evaluation & Claim
  Prize" button, which pointed at the now-deleted `/evaluation` route. The participant flow now
  ends naturally at the "PASSPORT COMPLETE" + prize-status card built in Checkpoint 1/2 — matching
  req #9's example exactly, which shows completion and prize status with no in-app evaluation step
  ("Waiting for evaluation committee / admin release" already implies evaluation happens
  separately, coordinated by event staff or the external system, not by clicking a button in this
  app).

## What still needs YOUR input to finish the integration

I did not invent an API contract for your actual Game/Evaluation systems, because I don't know
their real shape. What's already built and ready for you to point at them:

- `app/Services/Integrations/GameSystemAdapter.php` and `EvaluationSystemAdapter.php` — set
  `GAME_SYSTEM_API_URL` / `EVALUATION_SYSTEM_API_URL` (+ optional `_API_KEY`) in `.env` and these
  start making real HTTP calls instead of returning "not connected." You will very likely need to
  adjust the exact request/response shape inside these two files to match your real systems' APIs
  — I built them against a reasonable guess (`GET /participants/{code}/result`,
  `GET /summary?event_id=&event_day_id=`), not a confirmed spec.
- The Admin Overview page already renders whatever connection status these adapters report.
- `PrizeReleaseService` already calls `GameSystemAdapter::getResultForParticipant()` to resolve a
  prize name before an admin releases it — once you wire the real URL in, prize names should start
  flowing through automatically.

## Verification

Same sandbox limitations as before: no PHP runtime, no network, so I could not run
`php artisan migrate` or `php artisan test` against this change myself. I did run, and this time
re-ran after every edit:
- A structural brace/paren/bracket balance check across all 63 backend PHP files (clean)
- A backend-wide grep for any remaining reference to every deleted class/route (clean except my
  own explanatory comments)
- `tsc -p tsconfig.json --noEmit` against the real frontend project config (clean, zero errors)

Please run `php artisan migrate` (should be a no-op, no new migrations here) and `php artisan test`,
then click through the app: registration → bingo → passport complete should all still work exactly
as you confirmed in Checkpoint 1, and the admin sidebar should no longer show Evaluations/Rewards.
