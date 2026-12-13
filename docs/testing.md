# Testing

Every check below runs in GitHub Actions on each push to `main` and on pull
requests (`.github/workflows/tests.yml`), on PHP 8.4 and PostgreSQL 18.

## Backend: 188 tests

```sh
php artisan test
```

| Suite                            | What it covers                                                                                                                                                                                                    |
| -------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `tests/Feature/Domain`           | The lending rules through the services: checkout limits and overrides, renewals, returns and capped fines, the holds queue and hold shelf, copies, accounts, maintenance, and the database constraints and roles. |
| `tests/Feature/Http`             | Every page and action through HTTP: the route and role matrix, desk workflows, members and catalogue, the admin workspace, security regressions, demo mode, database outages.                                     |
| `tests/Feature/Auth`, `Settings` | Sign-in, rate limits, lockouts, two-factor, suspension, profile and password settings.                                                                                                                            |
| `tests/Concurrency`              | Real races between forked processes: one copy lent once, simultaneous checkouts against a loan limit, the queue during a return, two administrators demoting each other, simultaneous payments. Needs `pcntl`.    |
| Start-up                         | `PreflightTest` (environment validation) and `DemoPrepareTest` (when the demo may and may not be rebuilt).                                                                                                        |
| `tests/Unit`                     | Money parsing and formatting, and small domain helpers.                                                                                                                                                           |

Tests use PostgreSQL, never SQLite, because the rules live partly in
PostgreSQL triggers and constraints. They connect as a least-privilege role
(`horizon_test_app`, created on first run) and migrate as the owner, exactly as
production does, so a query that needs more rights than the app has fails
here. Set `DB_MIGRATION_USERNAME` and `DB_MIGRATION_PASSWORD` to a role that
can create the schema in `horizon_test`.

Several tests were written by first reproducing a defect of the original
version of this application (`test_d1_` to `test_d9_` in the test names) and checking that it
fails before the fix.

## Static checks

```sh
vendor/bin/phpstan analyse    # level 7, with Larastan
vendor/bin/pint --test        # PHP style
npm run check                 # lint and formatting (Vite+ check)
npm run types:check           # TypeScript, app and browser tests
composer audit && npm audit   # known vulnerabilities
```

## Migrations

CI applies every migration as the owner, rolls them all back, applies them
again, and then seeds the demo as the app role.

## Browser tests: 28 per browser

```sh
php artisan serve &
scripts/e2e.sh                       # Chromium, Firefox and WebKit
scripts/e2e.sh webkit                # one browser
PLAYWRIGHT_IMAGE=mcr.microsoft.com/playwright:v1.65.2-noble scripts/e2e.sh
```

Playwright drives the real app with fresh demo data for each browser. The
tests cover the desk (lending, returns, the hold shelf), payments and waivers,
holds from the member portal, role boundaries through real pages, keyboard-only
use (skip link, dialogs that trap and return focus, the whole desk flow), axe
accessibility scans in light and dark themes, layouts at phone, tablet and
laptop widths, and the content security policy (any violation or console error
fails the test).

All 28 run in all three engines; none are skipped. The skip-link test was
skipped in WebKit during development on the assumption that WebKit does not
tab to links. Playwright's WebKit does: the skip link is the first Tab stop, as
in Chromium and Firefox, and the test now runs there. Desktop Safari itself
only tabs to links with Option-Tab unless "Press Tab to highlight each item" is
turned on; that is a browser setting, and the link is still the first stop for
those users.

## The production image

```sh
docker build -t horizon-library:local .
scripts/docker-smoke.sh horizon-library:local
```

27 checks against the real image and PostgreSQL 18 with separate roles:
refused unsafe start-ups, migrations as the owner, demo seeding, the app role's
limits, security headers, assets and fonts, sign-in, Inertia navigation, CSRF,
restart with data and sessions kept, a database outage and recovery, shutdown
on SIGTERM, start-ups that must not reset data, and the DEMO_RESET_TOKEN
reset in production mode.
