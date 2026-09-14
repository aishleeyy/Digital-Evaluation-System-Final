# Participant load test

This uses the actual authenticated registration, card, status, scan and evaluation
APIs. Node 22+ is sufficient; it does not install or launch browsers. Each bot has
a unique device identity and keeps its returned session token.

Run against a separate test deployment. These calls create real records in the
target database. The production event must not be used for disposable testing.

From the project root, on a second laptop connected to the event network:

```sh
node tools/load-test/run.mjs --base-url http://SERVER_IP:8081 --event-id 1 --users 800 --concurrency 100 --rounds 3 --output load-800.json
```

Use the configured test event ID. The base URL excludes `/api`. HTTP is sufficient
for API load tests; real browser QR-camera tests still need the configured HTTPS
certificate. The host must run the production Angular build and a production PHP
server, not `ng serve` or `php artisan serve`.

Repeat with `--concurrency 800` for an all-at-once burst. `--users 800` by itself
does not mean 800 concurrent requests. Read rounds are synchronized stress bursts,
not realistic human browsing. Use `--soak-seconds 120` to add staggered 20–25 second
polling from all registered participants, independent of the initial worker cap.
For event readiness, repeat with a longer soak on the actual Windows laptop/router.

To build a fresh SQLite test fixture (existing files are refused):

```sh
php tools/load-test/prepare.php --database=/absolute/path/new-load-test.sqlite
```

Configure only the isolated test backend to use the returned database path, with
SQLite and its own config cache. The helper creates 24 booths, an open test day,
and evaluation questions. It returns the event ID and a catalog path. Adding
`--catalog PATH` to the runner completes every card using valid normal/wildcard
QRs and submits evaluations before the soak. No prize stock is changed.

The production Docker deployment instead uses MySQL. Repeat the fixture/workload
on a dedicated MySQL test deployment before deploying; the SQLite fixture does not
measure MySQL performance. Do not point the production deployment at the fixture.

Output records request counts, HTTP failures, workflow failures, p50/p95/p99
latencies and unique-code counts. Exit status is nonzero for any workflow failure.
Tokens are held in memory and are not written to the report. Compare both errors
and latency; a zero-error run with long queues is not a fast run.

The saved September 15 measurements used this development Mac, Nginx, PHP 8.5
with 16 workers, and isolated SQLite. They do not certify the old Windows i5,
its Wi-Fi capacity, physical QR scanning, browser rendering, or prize processing.
