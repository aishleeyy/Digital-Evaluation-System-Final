# Event integrity changes

- Event setup (booths, prizes, event settings, evaluation questions, and day deletion) is locked only while LIVE. Stopping unlocks setup; relaunching locks it again. Stop/reopen, participant operations, reports, and admin account management remain available.
- Booth deletion archives the record; existing visits, ratings, booth names, and report filters remain available. Activity Log exports record application changes and operation metadata from installation onward. Previously hard-deleted data cannot be reconstructed.
- Records removed from active event workflows are copied to the `event_data_archives` table before deletion. Replaced booth image files are moved to `storage/app/event-data-archive/booths/` and retained. Credentials and session secrets are excluded from snapshots.
- All wheel outcomes have finite quantities. Thank You is a limited no-prize outcome, consumes one unit, and does not require physical prize release. Chance is remaining quantity divided by total remaining active quantities. Displayed wheel segments are decorative; their area does not determine odds. Spins reserve stock transactionally and cannot repeat.
- Settings → Reset System requires a stopped system, the current administrator password, and `RESET ENTIRE SYSTEM`. It deletes all application records and archives, invalidates sessions and QR authorizations, clears uploaded booth images and archived files, and recreates only `admin@dost.gov.ph` with password `DostAdminPass`. Database deletion is transactional; any file-cleanup failure is reported explicitly. It does not reseed event configuration.
- The DOST logo popup shows participant code and a locally generated QR. The admin Participants scanner routes participant QRs to lookup; prize QRs retain their existing verification behavior.
- Dashboard central tendency shows mean, median, and meaningful tied modes for digital participant completed-booth counts (including zero visits), each 1–5 evaluation rating question, and the pooled Evaluation Summary. The day filter selects registration cohorts. Empty samples have no mean/median; samples where every distinct value is equally frequent show no dominant mode.

## Installation

Run `php artisan migrate --force` in `des-api`, clear cached routes, and build `des-web` with `npm run build`. Existing unlimited rows become finite using their stored quantities; zero quantities remain zero. Set the intended Thank You maximum in Prize Management before launching a new event. No maximum is guessed from the old probability weight.

Reset is a user-triggered feature; implementing or migrating this change does not reset existing event records.

- Settings now separates Reset System from Clear Data System. Clear Data removes participant records, scans, evaluations, manual cards, game results, release records, launch/activity history and their archived copies while keeping accounts, sessions for admins, event configuration, event dates, booths/images, prize definitions, evaluation questions and the shared QR. Inventory resets to initial amounts and event days become Upcoming. It requires a stopped system, current password and `CLEAR EVENT DATA`. Reset account credentials are never displayed in either maintenance panel.
