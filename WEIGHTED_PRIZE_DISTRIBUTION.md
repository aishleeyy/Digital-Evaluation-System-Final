# Weighted prize distribution

Prize selection now uses `remaining_quantity × probability_weight` integer tickets. Only active, in-stock prizes with a positive weight enter the participant's current event-day pool. Selection uses PHP `random_int`; probabilities are calculated from current inventory rather than stored as stale percentages.

| Prize | Value tier | Initial weight |
| --- | --- | ---: |
| ₱500 | Grand Prize | 1 |
| ₱100 | High Value | 2 |
| ₱50 | Medium Value | 4 |
| ₱20 | Low Value | 6 |
| Bookmark | Consolation | 8 |
| Thank You | No Prize | 10 |

Other existing physical prizes default to Consolation/8. Quantities are preserved. Weights and value tiers remain independently editable. Admin input accepts whole weights from 1 to 1,000,000. Finite quantities, event-day restrictions, live inventory editing, stale-stock checks, and existing authorization rules remain in effect.

The inventory screen displays tier, weight, remaining stock, drawn count, calculated percentage, and status. The editor previews every outcome before saving. A five-second refresh updates the inventory view; edits and successful draws are reflected immediately in subsequent API calculations. Preview numbers can change while participants spin. Four-decimal display percentages use largest-remainder rounding so each nonempty day pool totals exactly 100%. An empty pool shows zeroes and returns HTTP 409 without consuming a spin.

The draw transaction locks the game session, the event-day pool, and eligible prize rows, then reserves one unit, inserts an audit snapshot, updates the session, and records the release/claim outcome. Admin prize mutations take the same event-day lock. SQLite uses the existing IMMEDIATE transaction configuration and busy timeout; databases with row locking use `lockForUpdate`. Deadlocked draw transactions can retry up to five times. A guarded decrement prevents negative stock. A completed session returns its existing state on retries, and a unique audit constraint permits one draw record per session.

The existing wheel layout and delayed reveal are retained. The animation uses the server's winning slot and its pre-deduction layout, including when the last unit wins. Wheel slots remain a visual layout; their count does not determine the weighted odds.

Each new completed draw is recorded in `prize_draws` with session, participant, prize name, tier, event/day, timestamp, algorithm version, total tickets, and a snapshot of every eligible prize's remaining quantity, weight, tickets, and displayed probability. Inventory edits and archiving do not rewrite or cascade-delete those audit records. Existing game-session history is left intact. Historical configurations from before this update are not fabricated. New-day prize copies and portable configuration preserve the new fields.

## Verification

- Targeted backend: **34 passed, 228 assertions**, including deterministic weighted-ticket boundaries, inventory/status changes, empty pools, history preservation, atomic rollback, live edits, stale inventory handling, day copying, finite Thank You outcomes, and winner workflows.
- Concurrency tests launch three separate PHP HTTP workers against a temporary file-backed SQLite database. Competing participants with one unit produce one success and two HTTP 409 responses. Three simultaneous requests from the same participant produce one deduction and one audit/release record.
- Targeted frontend: **10 passed**, covering prize presets/preview, server-selected wheel animation, evaluation, and manual cards.
- Angular production build: passed.
- Broader backend suite: **97/104 passed**; seven failures remain in existing feedback-report naming, event-day deletion/reopening, stop-state expectations, and a password-based event-day test that conflicts with current QR authorization. These features were not changed to satisfy those older expectations.
- Broader frontend suite: **33/34 passed**; the existing overview test expects a scan identity absent from its rendered journey feed. Overview code was not changed.
- The complete backend run requires a larger PHP test memory budget because workbook tests exhaust the local 128 MB default: `php -d memory_limit=512M vendor/bin/phpunit`.
- Concurrency was executed on SQLite, the local deployment database. MySQL/PostgreSQL row-lock paths were not exercised here.

The migration was applied locally after creating `des-api/storage/app/backups/before-weighted-prizes-20261015164013.sqlite`. All 18 inventory rows retained their initial and remaining quantities. A read-only calculation confirmed 100% totals for each nonempty local pool. No real participant spins were used for verification.

Relevant commands (run backend commands in `des-api`, frontend commands in `des-web`):

```sh
php -d memory_limit=512M vendor/bin/phpunit --filter='WeightedPrizeInventoryTest|ConcurrentWeightedSpinTest|ActivityAndSpinIntegrityTest|LiveOperationsTest|PrizeWinnersTest|AutomaticEventDayTest|test_odds_and_finite_thank_you_inventory'
npm test -- --watch=false --include='src/app/admin/prizes/prizes.spec.ts' --include='src/app/spin/spin.spec.ts' --include='src/app/evaluation/evaluation.spec.ts' --include='src/app/admin/manual-cards/manual-cards.spec.ts'
npm run build
```
