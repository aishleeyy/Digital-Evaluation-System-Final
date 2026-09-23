# Event integrity changes

- Event setup (booths, prizes, event settings, evaluation questions, and day deletion) is locked only while LIVE. Stopping unlocks setup; relaunching locks it again. Stop/reopen, participant operations, reports, and admin account management remain available. Reset starts a new configuration.
- Booth deletion archives the record; existing visits, ratings, booth names, and report filters remain available. Activity Log exports record application changes and operation metadata from installation onward. Previously hard-deleted data cannot be reconstructed.
- All wheel outcomes have finite quantities. Thank You is a limited no-prize outcome, consumes one unit, and does not require physical prize release. Chance is remaining quantity divided by total remaining active quantities. Displayed wheel segments are decorative; their area does not determine odds. Spins reserve stock transactionally and cannot repeat.
- Settings → Reset Everything requires the signed-in admin password and the exact phrase `RESET EVERYTHING`. It deletes event setup, participant records, evaluations, visits, prize results, authorization QR records, and activity history, plus referenced booth uploads. Admin accounts remain. A configuration marker prevents bundled setup from returning automatically after restart.
- The DOST logo popup shows participant code and a locally generated QR. The admin Participants scanner routes participant QRs to lookup; prize QRs retain their existing verification behavior.
- Dashboard central tendency shows mean, median, and all tied modes for digital participant completed-booth counts (including zero visits), and for each 1–5 evaluation rating question. The day filter selects registration cohorts. Empty samples have no mean/median; non-repeating samples have no mode.

## Installation

Run `php artisan migrate --force` in `des-api`, clear cached routes, and build `des-web` with `npm run build`. Existing unlimited rows become finite using their stored quantities; zero quantities remain zero. Set the intended Thank You maximum in Prize Management before launching a new event. No maximum is guessed from the old probability weight.

Reset is a user-triggered feature; implementing or migrating this change does not reset existing event records.
