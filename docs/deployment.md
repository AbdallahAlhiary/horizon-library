# Deployment

The public demo runs as one Docker web service on Render's free plan, with
PostgreSQL on a free Neon project. Nothing here needs a payment method.
Limits below were checked on 12 December 2026 against
[Render's free plan page](https://render.com/docs/free) and
[Neon's plans page](https://neon.com/docs/introduction/plans); check them again
before deploying, because both change.

## What the container does on start

`docker/start.sh` runs, in order:

1. `php artisan app:preflight` checks the environment and stops the start with a
   clear message if something is unsafe: a missing or malformed `APP_KEY`,
   `APP_DEBUG=true` or a non-HTTPS `APP_URL` in production, insecure session
   cookies, a database that is not PostgreSQL, a demo password under 12
   characters, or a database it cannot reach with either role.
2. `php artisan migrate --database=pgsql_migrations --force` applies new
   migrations as the schema owner. Set `RUN_MIGRATIONS=false` to skip this.
3. `php artisan demo:prepare` (only with `DEMO_MODE=true`) seeds an empty
   database, or rebuilds the demo once it is older than `DEMO_RESET_HOURS`. It
   refuses to touch any database the demo seeder did not create, so pointing a
   demo container at real data stops the start instead of erasing it.
4. Config, route, view and event caches are built, then FrankenPHP serves the
   app on `$PORT` as `www-data`.

`scripts/docker-smoke.sh` checks all of this against the built image: refused
start-ups, migrations as the owner, the app role's limits, headers, assets,
sign-in, restart, a database outage (503 with `Retry-After`, then recovery
without a restart and without signing anyone out), shutdown on SIGTERM, and
that a restart never re-seeds or wipes data. CI runs it on every push.

## Environment variables

| Variable                                         | Value on Render                        | Notes                                                                                       |
| ------------------------------------------------ | -------------------------------------- | ------------------------------------------------------------------------------------------- |
| `APP_KEY`                                        | secret                                 | `php artisan key:generate --show` (`base64:` and 32 bytes). Changing it signs everyone out. |
| `APP_URL`                                        | `https://horizon-library.onrender.com` | Must be HTTPS in production.                                                                |
| `APP_ENV`, `APP_DEBUG`                           | `production`, `false`                  | Preflight refuses debug mode in production.                                                 |
| `TRUST_PROXY`                                    | `true`                                 | Render's proxy sets `X-Forwarded-*`; only the immediate peer is trusted.                    |
| `SESSION_DRIVER`, `SESSION_SECURE_COOKIE`        | `database`, `true`                     | Sessions survive restarts and sleeps.                                                       |
| `CACHE_STORE`                                    | `database`                             | Rate limits survive restarts. The container has no persistent disk.                         |
| `DB_HOST`                                        | secret                                 | Neon's direct host (not the `-pooler` one).                                                 |
| `DB_DATABASE`, `DB_SSLMODE`                      | `horizon`, `require`                   |                                                                                             |
| `DB_USERNAME`, `DB_PASSWORD`                     | `horizon_app`, secret                  | Reads and writes rows only.                                                                 |
| `DB_MIGRATION_USERNAME`, `DB_MIGRATION_PASSWORD` | `horizon_owner`, secret                | Owns the schema; used for migrations and the demo rebuild only.                             |
| `DEMO_MODE`, `DEMO_RESET_HOURS`                  | `true`, `24`                           | See [the demo policy](demo.md).                                                             |
| `DEMO_PASSWORD`                                  | secret, 12+ characters                 | Shown on the sign-in page when `DEMO_SHOW_ACCOUNTS=true`.                                   |
| `LIBRARY_TIMEZONE`                               | `Asia/Amman`                           | Business dates (due dates, closures, fines).                                                |

`render.yaml` lists the same settings, with every secret marked `sync: false`
so Render asks for it instead of storing it in the repository.

## Database (Neon Free)

Create a **separate** Neon project for Horizon Library, in AWS Frankfurt to sit
next to the Render service. Do not reuse another project's database.

1. In the Neon console create the project `horizon-library`, then under
   _Roles_ add `horizon_owner` and under _Databases_ add `horizon` owned by
   `horizon_owner`. Set the compute's maximum size to 0.25 CU.
2. Connect as `horizon_owner` to `horizon` (the console's SQL editor works)
   and create the app role. Neon requires a strong password for roles created
   in SQL; generate one, for example with `openssl rand -base64 24`.

    ```sql
    CREATE ROLE horizon_app LOGIN PASSWORD '<generated>';
    GRANT CONNECT ON DATABASE horizon TO horizon_app;
    REVOKE CREATE ON SCHEMA public FROM PUBLIC;
    ```

3. The first start of the container creates the schema as `horizon_owner`. The
   grant migration then gives `horizon_app` `SELECT`, `INSERT` and `UPDATE` on
   every table, `DELETE` only on the tables that need it (sessions, cache,
   jobs, closures, title links), and nothing on `migrations`. Fines, payments,
   waivers and the audit log are append-only for both roles (triggers), and the
   app role cannot truncate, alter, drop or disable triggers.

Free plan limits that matter here: 100 CU-hours a month per project (about 400
hours at 0.25 CU), 1 GB of storage per project, 5 GB of egress per project, and
the compute suspends after 5 minutes without queries (not configurable). PHP
opens a connection per request and keeps no pool, so the database sleeps
whenever nobody is using the site. If a limit is reached, Neon suspends the
compute until the next month; nothing is deleted, and the app shows its 503
page meanwhile. Each signed-in account can make at most 60 changes a minute,
and the demo is rebuilt daily, so storage stays far below 1 GB.

## Render Free, shared with Ward Admissions

Render gives each workspace **750 free instance hours a month**, shared by all
its free services. Ward Admissions already uses this workspace. A free service
counts hours only while awake; it sleeps after 15 minutes without inbound
traffic and takes about a minute to wake (Ward's measured cold start was about
76 seconds). If the workspace runs out, Render suspends **every** free service
in it, Ward included, until the next month.

| Scenario                               | Hours a month (31 days) |
| -------------------------------------- | ----------------------- |
| Both services awake around the clock   | 1,488 (over the limit)  |
| One awake around the clock, one asleep | 744 (at the limit)      |
| Each awake 8 hours a day               | 496                     |
| Each awake 12 hours a day              | 744                     |

So the two services fit only if neither is kept awake. That means:

- No uptime monitors, cron pingers or keep-alive requests against either
  service. A pinger on one service alone would use the whole allowance.
- `public/robots.txt` disallows crawling, so search engines do not wake the
  demo.
- Maintenance does not need the service awake: overdue holds and reminders are
  caught up on the first request after a sleep (ADR 0004), and the demo rebuild
  happens at start-up when it is due.
- Check _Billing > Free usage_ in the Render dashboard weekly for the first
  month. If combined use heads past about 600 hours, suspend the Horizon
  service for the rest of the month (Ward is the older demo) and look at what
  was keeping it awake.

Other free plan constraints, none of which affect this app: no persistent disk
(sessions, cache and rate limits are in PostgreSQL; logs go to stderr), no
outbound SMTP (the app sends no email), one instance, and Render may restart a
free service at any time (start-up is idempotent).

## First deployment (Stage 5, after approval)

1. Neon: create the project, roles and database as above. Keep the three
   secrets (host, owner password, app password) in a password manager.
2. Render: in the existing workspace, _New > Blueprint_, choose the
   `horizon-library` repository, and review the service it proposes against
   `render.yaml` (free plan, Frankfurt, Docker, auto-deploy off, health check
   `/up`). Fill in the `sync: false` values. Do not change Ward's service.
3. Deploy. Watch the log for `app:preflight` passing, the migrations, and
   `Empty database: seeding the demo library.`
4. Check the live site: sign in with each demo account, borrow and return a
   copy at the desk, and confirm the headers with
   `curl -sI https://<host>/login` (CSP, HSTS, `Secure` cookies).
5. Leave it idle for 20 minutes and open it again to time a cold start.

## Later deployments

Auto-deploy is off. Merge to `main` once CI is green, then use _Manual Deploy >
Deploy latest commit_. Migrations run on start-up. Write migrations so the
previous release still works against the new schema (add columns before using
them, drop them a release later), because Render keeps serving the old
container until the new one passes its health check.

## Rollback

- **Code:** in Render, _Events_, pick the last good deploy and choose
  _Rollback_. Render redeploys that deploy's build without rebuilding, as long
  as it still keeps the build. Otherwise use _Manual Deploy > Deploy a specific
  commit_ with the last good commit. Auto-deploy is off, so nothing replaces it
  until the next manual deploy.
  ([Render rollbacks](https://render.com/docs/rollbacks))
- **Schema:** migrations are not rolled back in production. If a migration is
  wrong, fix it forward with a new migration. `down()` methods exist and CI
  checks they run, but they are for development.
- **Data:** Neon Free keeps 6 hours of history. Restore the branch to a point
  before the problem from _Branches > Restore_, or create a branch at that
  point to inspect it first. For the demo itself, deleting the `demo.seeded`
  row from `maintenance_runs` is not a reset: it makes the start-up refuse the
  database. Free services have no shell, so to rebuild the demo early set
  `DEMO_RESET_HOURS=1`, restart once the last rebuild is an hour old, then set
  it back. Locally, `php artisan demo:prepare --now` does it at once.

## Running the image locally

```sh
docker build -t horizon-library:local .
scripts/docker-smoke.sh horizon-library:local
```

The smoke test starts its own PostgreSQL 18 container with separate owner and
app roles, and removes everything it created when it finishes.
