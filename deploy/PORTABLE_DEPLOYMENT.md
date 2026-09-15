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

## Initialize a new installation

After the containers start for the first time, run these commands from `rstw2026`
to create the demo administrator, event, booths, prizes, and updated evaluation form:

```text
docker compose --env-file .env.docker exec api php artisan db:seed --force
docker compose --env-file .env.docker exec api php artisan db:seed --class=EvaluationQuestionSeeder --force
```

Use these commands only for a new database: the seeders reset the demo admin's
password and replace evaluation question configuration. The initial demo login is
`admin@dost.gov.ph` / `password`; change it before sharing the event network.
In Admin, confirm the event dates, open the appropriate event day, and start the
event before trying participant registration. The seeded event dates are demo
dates; evaluation choices currently use the approved temporary October 1–3, 2026
schedule. Existing participant records and uploaded images are not included in Git.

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
