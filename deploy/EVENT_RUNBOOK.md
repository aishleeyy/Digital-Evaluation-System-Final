# RSTW 2026 Event Runbook

## Participant URL

Primary camera URL: `https://192.168.1.143:8443`

Offline certificate onboarding: `http://192.168.1.143:8081/offline-setup.html`

Reserve `192.168.1.143` for this Mac in the router's DHCP settings. Connect the
Mac to the router by Ethernet. Participant devices must be on the same LAN and
the Wi-Fi must not use client/AP isolation.

## Services

The production site uses Homebrew Nginx and PHP 8.5 FPM:

```bash
brew services start nginx
brew services start php
brew services list
```

Do not run `ng serve` or `php artisan serve` for the live event.

## Rebuild after application changes

From `des-web`:

```bash
node node_modules/@angular/cli/bin/ng.js build --configuration production --progress=false
```

From `des-api`:

```bash
php artisan optimize
brew services restart php
```

## Health check

Open `https://192.168.1.143:8443` from a phone connected to the event Wi-Fi.

## Before event day

1. Disable sleep on the Mac and keep it connected to power.
2. Use Ethernet between the Mac and router/switch.
3. Use multiple managed access points for hundreds of simultaneous devices.
4. Confirm the DHCP pool supports at least 650 clients.
5. Disable client/AP isolation so phones can reach the local server.
6. Test registration, scanning, evaluation, wheel, and prize claim from real phones.
7. Back up the database before opening registration.

## Database

The application is currently still using optimized SQLite (WAL and a busy
timeout). MySQL is installed and running, but its administrator password is
required before the existing data can be migrated safely. SQLite is acceptable
for continued testing; use MySQL for the 500-participant live event.
