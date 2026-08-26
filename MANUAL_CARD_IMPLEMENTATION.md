# Manual Card + Admin Management Implementation Analysis

## Existing architecture reused

- **Angular Admin shell/navigation**: `des-web/src/app/admin/dashboard/*`
- **Angular routing**: `des-web/src/app/app.routes.ts`
- **Laravel API routing**: `des-api/routes/api.php`
- **Admin authentication**: `User`, `AdminAuthController`, Sanctum `auth:sanctum`
- **Event Days**: existing `EventDay` model/controller/service and `/api/admin/event-days`
- **Participant identity/code**: `Participant`, `ParticipantCodeService`
- **Bingo Card assignment/progress**: `BingoCard`, `BingoCardBooth`, `BoothAssignmentService`, `BoothProgressService`
- **Evaluation completion**: existing `Evaluation` relationship on `Participant`
- **QR camera scanning**: existing `html5-qrcode` dependency already used by the Bingo scanner
- **RSTW admin visual system**: existing maroon/cream/gold/blue CSS variables, cards, buttons, sidebar, typography

## Existing functionality not duplicated

- No second login system.
- No second admin table. Admin Management uses the existing `users` table and `is_admin` field.
- No second Event Day system.
- No duplicate booth/evaluation progress columns in Manual Card.
- No per-card Authorization QR and no per-admin Authorization QR.

## New backend files

- `app/Models/ManualCard.php`
- `app/Models/AdminAuthorizationQr.php`
- `app/Models/AdminActionAuthorization.php`
- `app/Services/AdminAuthorizationService.php`
- `app/Http/Controllers/Api/ManualCardController.php`
- `app/Http/Controllers/Api/AdminAuthorizationController.php`
- `app/Http/Controllers/Api/AdminManagementController.php`
- `database/migrations/2026_08_25_000002_add_manual_cards_and_admin_authorization.php`

## Modified backend files

- `routes/api.php`
- `app/Models/User.php`
- `app/Models/Participant.php`

## New frontend files

- `src/app/core/admin-authorization.service.ts`
- `src/app/admin/authorization-scanner/*`
- `src/app/admin/manual-cards/*`

## Modified frontend files

- `src/app/app.routes.ts`
- `src/app/admin/dashboard/dashboard.html`
- `src/app/admin/settings/settings.ts`
- `src/app/admin/settings/settings.html`
- `src/app/admin/settings/settings.scss`

## Manual Card data model

Each Manual Card stores only the data that is genuinely specific to the fallback card:

- Event
- Linked participant
- Card Number
- Event Day
- Admin
- Automatic registration timestamp

Booth progress is calculated from the linked participant's existing Bingo Card assignments. Evaluation progress is calculated from the linked participant's existing Evaluation record.

When a Manual Card is created, the backend also creates the compatible participant record and normal Bingo Card assignments. This keeps one progress architecture rather than introducing a fake manual progress field.

Deleting a Manual Card uses soft deletion for the Manual Card management record only. The linked participant, booth progress, and evaluation history are intentionally preserved.

## The ONE shared Authorization QR

The existing project had booth QRs and participant QR scanning but did not contain a suitable shared admin-action Authorization QR. Therefore this extension adds one secure shared Authorization QR source of truth.

Location:

```text
Admin Dashboard → Settings → Authorization QR
```

The server lazily generates one high-entropy authorization value, stores only its SHA-256 hash plus an encrypted recoverable copy, and serves it only to an authenticated admin for display/printing.

The same QR is used for all six protected actions:

- Manual Card Add
- Manual Card Edit
- Manual Card Delete
- Admin Add
- Admin Edit
- Admin Delete

The QR value is not hardcoded in Angular.

## Backend-enforced QR authorization

Scanning the shared QR does not simply set a frontend boolean. Angular sends the decoded value to Laravel. Laravel validates the QR and issues a short-lived, one-time action ticket bound to:

- the signed-in admin
- the requested action
- the target record where applicable
- a two-minute expiration

The actual CRUD request must send that ticket in `X-Admin-Authorization`. Laravel consumes it once. Missing, expired, reused, wrong-action, or wrong-target tickets are rejected with HTTP 403.

## Admin Management behavior

The existing `users` table contains Name, Email, Password, and `is_admin`, so no unrelated Office field was invented.

- Add: Name, Email, Password
- Edit: Name, Email, optional new Password
- Password values/hashes are never returned to the frontend
- Delete is implemented as safe deactivation (`is_admin = false`) so historical Manual Card relationships remain intact
- Current signed-in admin cannot delete itself
- Active admins are loaded dynamically into the Manual Card Admin dropdown

## QR rendering and Plan B preparation

The Settings page renders the shared Authorization QR using the same external QR-image approach already used by the existing booth QR print flow. The supervisor should use **Print Authorization QR before the event** and keep a printed copy at the command/evaluation desk. Backend validation itself remains local.
