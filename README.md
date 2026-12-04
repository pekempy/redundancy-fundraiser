# Redundancy Fundraiser

Site supporting TroubledMind (Encora developer) facing redundancy. PHP + SQLite,
packaged as a Docker image for deploy on Prelude's server.

Target host: `fundraiser.prelude.chat`.

## Flow

1. `public/index.php` — splash page, links to the picker.
2. `public/select.php` — pick videos, floating bar shows live count/total.
3. `public/checkout.php` — records the submission (email + selections), opens
   PayPal in a new tab with the total pre-filled, shows a confirmation summary
   and the "links within 7 days" note.
4. `public/admin.php` (behind `public/login.php`) — organisers mark donations
   confirmed once seen in PayPal; optionally fires `WEBHOOK_URL` on new
   submissions and confirmations.
5. `scripts/sync_sheet.php` — pulls the video list/prices from the Google Sheet
CSV export hourly (runs inside the container entrypoint). Column order in
the sheet can change; columns are matched by header name (`Master`/`Show`/`Tour`/
`Date`/`NFT Status`/`Cast`/`Notes`/`Language`/`Price`/`Screenshots`/`Encora`).
   Non-English recordings show their language in details and matching flags on cards; the list can be filtered by language.
   `Price` blank defaults to `DEFAULT_PRICE_CENTS`. New rows get a
   `first_seen_at` timestamp; the picker shows a "New in!" badge for 48 hours.

The picker and checkout close at midnight on January 1, 2027 in New York City (America/New_York); the home page counts down to that cutoff.

Admin login has a basic fail2ban: 5 wrong attempts silently locks that IP for
3 hours. The login error message never changes, so a locked-out visitor can't
tell the difference from a wrong password.

## Deploy (Docker)

Prebuilt image (pushed automatically by `.github/workflows/docker-publish.yml`
on every push to `main`): `ghcr.io/pekempy/redundancy-fundraiser:latest`.

```
cp .env.example .env   # fill in values
docker pull ghcr.io/pekempy/redundancy-fundraiser:latest
docker compose up -d   # or: docker run -d -p 8080:80 --env-file .env ghcr.io/pekempy/redundancy-fundraiser:latest
docker compose exec fundraiser php scripts/init_admin.php <username> <password>
```

Building locally instead: `docker compose up -d --build`.

Data (SQLite db + sync logs) persists in the `fundraiser-data`/`fundraiser-logs`
named volumes, independent of image rebuilds.

## Local dev (no Docker)

```
cp .env.example .env
php scripts/sync_sheet.php      # populate the video list once
php -S 127.0.0.1:8080 -t public
php scripts/init_admin.php admin yourpassword
```

Requires PHP's `pdo_sqlite` extension.

## Content TODO

- Decide a real donation-calculation rule beyond flat `$10`/video + sheet `Price` override.
