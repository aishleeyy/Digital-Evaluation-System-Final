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

## Normal controls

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
