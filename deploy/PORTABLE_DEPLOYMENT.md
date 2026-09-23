# Portable Event Deployment

This is the recommended deployment when the final server computer is not yet
known. It runs the same versions and configuration on Windows, macOS, or Linux.
No path, username, or IP address from the development Mac is embedded in the
containers.

## Destination computer

Recommended minimum: modern 4-core CPU, 8 GB RAM, SSD, and Gigabit Ethernet.
Use 16 GB RAM when available. Install Docker Desktop on Windows/macOS or Docker
Engine with the Compose plugin on Linux.

## First launch on Windows

1. Copy the entire `rstw2026` directory to the destination computer.
2. Start Docker Desktop.
3. Open PowerShell in `rstw2026`.
4. Run `powershell -ExecutionPolicy Bypass -File deploy/start-event.ps1`.
5. The first run creates `.env.docker` and secure random local passwords.
6. Edit `EVENT_HOST` in `.env.docker` to the computer's reserved LAN IP.
7. Run the same command again.

The startup creates an offline certificate for `EVENT_HOST`. Enroll each phone
at `http://EVENT_HOST:8081/offline-setup.html`, then open the camera-enabled
event site at `https://EVENT_HOST:8443`.

## First launch on macOS or Linux

1. Copy the entire `rstw2026` directory to the destination computer.
2. Start Docker.
3. Open a terminal in `rstw2026`.
4. Run `sh deploy/start-event.sh`.
5. Edit `EVENT_HOST` in `.env.docker` to the reserved LAN IP.
6. Run the same command again.

The startup creates an offline certificate for `EVENT_HOST`. Enroll each phone
at `http://EVENT_HOST:8081/offline-setup.html`, then open the camera-enabled
event site at `https://EVENT_HOST:8443`.

## Included event data

New Docker installations automatically restore `des-api/database/event-setup/`.
This package includes the current 38 booths (including booth numbers, zones, QR
codes, status, and images), 3 event days, 16 evaluation questions with visit dates
and program filtering, required-booth selection, event settings, and 6 prizes.
The files in the package are configuration data; participant histories, accounts,
sessions, authorization QR secrets, and `.env` passwords are not published.

A new administrator is generated on the destination computer. Read its local login:

```text
docker compose --env-file .env.docker exec api cat storage/app/setup-credentials.txt
```

Startup preserves existing databases and existing administrators. It also restores
missing packaged images when a Docker volume hides the image files from the build.
Do not run the old demo BoothSeeder or EvaluationQuestionSeeder after restoring:
they would replace parts of the shared configuration.

The snapshot preserves the current operational event dates and launch state. The
Date of Visit question uses October 26–28, 2026. Confirm operational event days in
Admin before using the system for a real event.

## Windows development setup without Docker

Install PHP 8.4.1+ with the extensions Composer requests, Composer 2, and a supported
Node version (22.22.3+ in the Node 22 line). Download/clone this repository while
internet is available, then double-click `setup-local.cmd`. This installs locked
PHP/JavaScript dependencies, migrates the database, and restores the bundled data.

If the other laptop already has an incomplete/demo database, open Command Prompt
in the repository and run:

```text
setup-local.cmd -NewCopy
```

This creates a separate SQLite database and saves the previous `.env` alongside it
as `.env.before-shared-<timestamp>`. It does not delete the old database. Close any
running backend before switching databases. The setup then loads the full bundled
configuration into the new copy. Read `des-api/storage/app/setup-credentials.txt`
for its generated administrator login, then run `run-local.cmd` and open
`http://127.0.0.1:4200`. These are development servers; use the production stack for
the event load.

On a fresh macOS/Linux development checkout, run `sh deploy/setup-local.sh`.

## Refresh the shared configuration before another handoff

After changes in Admin, run `php artisan event:export-setup` inside `des-api` and
commit `database/event-setup/` to GitHub. Database edits do not automatically change
Git files. The export includes the current program grouping and booth numbers and
fails if a referenced booth image cannot be found.

## Daily controls

Start or rebuild:

```text
docker compose --env-file .env.docker up -d --build
```

View status:

```text
docker compose --env-file .env.docker ps
```

Stop without deleting data:

```text
docker compose --env-file .env.docker stop
```

Never use `docker compose down -v` during or after the event: `-v` deletes the
MySQL and uploaded-booth-image volumes.

## Network

Reserve the server IP in the router, connect the server by Ethernet, disable
Wi-Fi client isolation, and ensure the DHCP pool is large enough. Multiple
managed access points are required for hundreds of concurrent phones.

The offline CA private key remains in `deploy/certs` on the event server. Never
publish `rstw-offline-ca.key`. If the reserved IP changes, regenerate the server
certificate before onboarding participant devices.

## Existing development data

The portable stack starts with a new MySQL database. Existing SQLite event data
must be migrated or exported before moving to the final computer. Do not treat
copying `database.sqlite` into the container as a MySQL migration.

## September 15 concurrency changes

The API image now starts with a configurable 16-worker PHP-FPM pool
(`PHP_FPM_MAX_CHILDREN` in `.env.docker`). This is a measured starting configuration,
not one worker per participant and not an 800-user hardware guarantee. Nginx
queues registration bursts at 100 requests/second, with up to 1,000 excess requests;
card reads and scan requests are not rate-limited by that queue. Excess arrivals
beyond the queue receive HTTP 429. An 800-person instant arrival can wait roughly
eight seconds for registration even when no errors occur.

Build/pull the containers while internet is available, before moving to the offline
event router. Rebuild to include these changes. Keep the server wired to the router.
Validate the actual Windows laptop with the scripts in `tools/load-test` from a
second laptop; do not interpret development-Mac results as a Wi-Fi capacity test.

For an existing native PHP deployment, refresh its configuration cache after
copying the changes (`php artisan config:cache`) and restart its PHP workers.
SQLite now defaults to IMMEDIATE write transactions. The portable production
stack continues to use MySQL; existing event data is not automatically migrated
from the native SQLite database into Docker.
