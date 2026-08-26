# RSTW 2026 – Bingo + Evaluation + Spin the Wheel Integration

## What changed

This build keeps the Digital Bingo flow and adds separate Evaluation and Spin-the-Wheel modules that are integrated with the same RSTW admin dashboard and database.

### Participant flow

1. Participant completes the Bingo card.
2. `COMPLETE EVALUATION` appears on the Bingo page.
3. Participant answers the configurable evaluation form.
4. After submission, an Evaluation QR code appears.
5. The participant proceeds to the Evaluation Booth.
6. The QR opens the Spin-the-Wheel page.
7. The wheel shows **generic RSTW labels only** before/during the spin. It does not show prize names or amounts.
8. The server selects a result using the admin-configured weighted probability.
9. Only after the wheel stops:
   - if the participant won an actual prize, the prize name is revealed;
   - if the result is `No Prize`, the participant only sees a thank-you / better-luck-next-time message.
10. The same participant cannot spin a second time.

### Admin additions

- **Evaluations**: view submitted answers and CRUD evaluation questions.
- **Prizes & Wheel**: CRUD prize names, inventory, active status, unlimited inventory, order, and probability weight.
- Probability percentages are calculated automatically from all active, available prize weights.
- High-value prizes can use low weights (example: `₱500 = 1`).
- `No Prize` can use a high weight (example: `50`).
- A prize with zero remaining inventory is automatically removed from the weighted selection unless it is configured as unlimited.
- Participant detail uses the wheel-selected prize; the old hardcoded prize dropdown is removed.

## Important before installing

Back up your current SQLite database first:

```cmd
cd /d "C:\Aishley\DES - Final\DES-Project-Final\des-api"
copy database\database.sqlite database\database-before-eval-spin.sqlite
```

Do **not** run `php artisan migrate:fresh` if you want to preserve your current participants, scans, and progress.

## Localhost configuration

Frontend:

```text
http://localhost:4200
```

Backend:

```text
http://localhost:8000
```

The included Angular `environment.ts` uses:

```text
http://localhost:8000/api
```

Your Laravel `.env` should keep:

```env
APP_URL=http://localhost:8000
DB_CONNECTION=sqlite
DES_FRONTEND_ORIGINS=http://localhost:4200
```

Keep your existing `APP_KEY`. Do not generate a new key when updating an existing installation.

## Backend update

```cmd
cd /d "C:\Aishley\DES - Final\DES-Project-Final\des-api"
composer install
php artisan migrate
php artisan db:seed
php artisan optimize:clear
php artisan serve --host=0.0.0.0 --port=8000
```

Expected migration includes:

```text
2026_08_25_000001_add_flexible_evaluation_and_prize_fields
```

`db:seed` uses `firstOrCreate`, so it adds the default Evaluation/Prize setup without deleting participant progress.

## Frontend update

Open a second CMD:

```cmd
cd /d "C:\Aishley\DES - Final\DES-Project-Final\des-web"
npm install
npm start
```

Open:

```text
http://localhost:4200
```

Admin:

```text
http://localhost:4200/admin/login
```

Default seeded development admin, if unchanged:

```text
Email: admin@dost.gov.ph
Password: password
```

## Recommended test sequence

### A. Admin configuration

1. Sign in to the admin dashboard.
2. Open **Evaluations**.
3. Confirm the seeded questions are shown.
4. Add a temporary test question, edit it, and verify it can be deactivated/deleted.
5. Open **Prizes & Wheel**.
6. Confirm prizes show editable quantity and probability weights.
7. For predictable testing, temporarily make one actual prize very likely or disable other prizes.

### B. Participant evaluation

1. Use a participant whose Bingo is already `10/10`, or complete all Bingo slots.
2. Refresh the Bingo page.
3. Confirm `COMPLETE EVALUATION` appears.
4. Open it and submit the evaluation.
5. Confirm the Evaluation QR appears with the instruction to proceed to the Evaluation Booth.

### C. Local spin test

Because everything is on localhost, the Evaluation completion screen contains an **Open Spin Wheel (Local Test)** button.

1. Click that button.
2. Before spinning, confirm no prize names or amounts are displayed on the wheel.
3. Click **SPIN THE WHEEL**.
4. While the wheel is moving, the prize remains hidden.
5. After the wheel stops:
   - an actual prize is revealed only if the user wins one;
   - a `No Prize` result shows a thank-you message without presenting a prize name as a win.
6. Refresh and try to spin again. The second spin must be blocked.

### D. Admin verification

1. Go to **Evaluations** and confirm the participant response is visible.
2. Go to **Prizes & Wheel** and confirm inventory/selection counts changed.
3. Go to **Participants**, open the participant, and confirm the spin-selected result is shown.
4. Staff can mark an actual prize result as released from the participant detail.
5. The Overview evaluation/prize metrics should update.

## Default seeded example weights

| Result | Example weight |
| --- | ---: |
| ₱500 | 1 |
| ₱100 | 5 |
| ₱50 | 10 |
| Ballpen | 15 |
| Ecobag | 15 |
| Notepad | 20 |
| No Prize | 50 |

These are only starting values. Admin can change/delete/deactivate them and add completely new prizes for future RSTW events.

## Notes

- The weighted draw happens in Laravel, not in the participant browser.
- The initial spin response does not include the prize result. The result becomes available only after the wheel animation reveal delay.
- Existing Wild Card behavior is preserved: a Wild Card can scan any active event booth; the same real booth cannot fill two Wild Cards, but it can still be scanned for its own normal assigned slot.

---

# Manual Card / Plan B Test Guide

The Manual Card module is an additive fallback for physical cards. It uses the existing participant, Bingo progress, Evaluation, Event Day, Admin login, and QR-scanning architecture rather than creating a second event system.

## Additional migration

After updating the project, `php artisan migrate` should also run:

```text
2026_08_25_000002_add_manual_cards_and_admin_authorization
```

This migration adds:

- `manual_cards`
- `admin_authorization_qrs` (one shared authorization QR source of truth)
- `admin_action_authorizations` (short-lived, one-time authorization tickets)

## A. Shared Authorization QR

1. Sign in to Admin.
2. Open **Settings**.
3. Find **Authorization QR**.
4. Confirm there is only ONE shared QR.
5. Click **Print Authorization QR** and keep the printed copy with the event supervisor.
6. This same QR must authorize:
   - Manual Card Add
   - Manual Card Edit
   - Manual Card Delete
   - Admin Add
   - Admin Edit
   - Admin Delete
7. Invalid booth QRs or other QR values must be rejected.
8. A successful scan creates a short-lived, one-time backend authorization ticket. The CRUD endpoint will reject a protected action if the ticket is missing, expired, already used, for another action, or for another target record.

## B. Manual Card page

1. Open **Manual Card** from the Admin sidebar.
2. Confirm the list includes:
   - QR / Participant ID
   - Card No.
   - Event Day
   - Booth Progress
   - Evaluation Progress
   - Registered Date/Time
   - Admin
3. Click **Add Manual Card**.
4. Confirm the Authorization Scanner appears BEFORE the form.
5. Close the scanner and confirm no Manual Card is added.
6. Re-open Add and scan an invalid QR. Confirm it is rejected.
7. Scan the ONE shared Authorization QR from Settings.
8. Confirm the Add form opens only after successful authorization.
9. Create a Manual Card with Card Number, Event Day, and Admin.
10. Confirm Registered Date/Time is created automatically by Laravel.
11. Confirm Booth Progress is not manually editable.
12. Confirm Evaluation Progress is not manually editable.
13. Confirm the linked participant receives a normal RSTW participant code and Bingo Card, so progress continues to use the existing participant/Bingo records if the digital system resumes.
14. Attempt a duplicate Card Number for the same event and confirm validation blocks it.
15. Click **Edit** and confirm QR authorization happens before the Edit form.
16. Change Card Number/Event Day/Admin and save.
17. In Edit, click **Delete**, confirm the warning, and scan the same shared QR for delete authorization.
18. Confirm the Manual Card management row is removed while linked participant, booth progress, and evaluation history are preserved.

## C. Admin Management in Settings

1. Open **Settings → Admin Management**.
2. Click **Add Admin**.
3. Confirm the shared QR scanner opens before the form.
4. Scan the same Authorization QR used by Manual Card.
5. Add an admin using Name, Email, and Password.
6. Confirm the new active admin immediately appears in the Manual Card Admin dropdown.
7. Edit the admin and confirm the same shared QR is required.
8. Leave New Password blank during Edit and confirm the existing password remains unchanged.
9. Delete/deactivate a different admin and confirm the shared QR is required.
10. Confirm the currently signed-in admin cannot delete itself.
11. Confirm historical Manual Card records keep the admin name after deactivation.

## D. Plan B interpretation

- A Manual Card creates a linked RSTW participant record and Bingo Card so the system does not maintain a fake second progress source.
- Booth Progress still comes from the existing `bingo_card_booths` completion records.
- Evaluation Progress still comes from the existing `evaluations` record.
- If the digital booth-scanning workflow is unavailable during the outage, the physical paper card remains the operational source during that outage. The Manual Card page safely records the card registration; it does not invent digital booth completions.
- When the digital workflow is available again, the linked participant record can continue using the same existing progress/evaluation architecture.
