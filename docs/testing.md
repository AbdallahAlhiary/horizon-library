# Testing

Every check below runs in GitHub Actions on each push to `main` and on pull
requests (`.github/workflows/tests.yml`), on PHP 8.4 and PostgreSQL 18.

## Backend: 199 tests

```sh
php artisan test
```

| Suite                            | What it covers                                                                                                                                                                                                    |
| -------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `tests/Feature/Domain`           | The lending rules through the services: checkout limits and overrides, renewals, returns and capped fines, the holds queue and hold shelf, copies, accounts, maintenance, and the database constraints and roles. |
| `tests/Feature/Http`             | Every page and action through HTTP: the route and role matrix, desk workflows, the overview figures, members, catalogue and quick search, the admin workspace, security regressions, demo mode, database outages. |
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

## Browser tests: 35 per browser

```sh
php artisan serve &
scripts/e2e.sh                       # Chromium, Firefox and WebKit
scripts/e2e.sh webkit                # one browser
PLAYWRIGHT_IMAGE=mcr.microsoft.com/playwright:v1.65.2-noble scripts/e2e.sh
```

Playwright drives the real app with fresh demo data for each browser. Set
`DEMO_MODE=true` and `DEMO_SHOW_ACCOUNTS=true` in `.env` first, so the welcome
page offers its one-press entry. The
tests cover the desk (lending, returns, the hold shelf), payments and waivers,
holds from the member portal, the welcome page's one-press entry, quick search,
the overview charts by keyboard and as tables, the bookshelves, role boundaries through real pages, keyboard-only
use (skip link, dialogs that trap and return focus, the whole desk flow), axe
accessibility scans in light and dark themes, layouts at phone, tablet and
laptop widths, and the content security policy (any violation or console error
fails the test).

All 35 run in all three engines; none are skipped. Desktop Safari only tabs
to links with Option-Tab unless "Press Tab to highlight each item" is turned
on, and WebKit builds differ: Playwright's Linux WebKit tabs to links, its
Windows build keeps Safari's default. The skip-link test first asks the engine
on a bare page whether Tab reaches links. Where it does, the test presses Tab
and expects the skip link; where it does not, it checks that the skip link is
first in the tab order, focuses it, and checks that Enter moves to the content.

### Against the hosted demo

The same suite runs against a deployed copy, signing in with the sign-in
page's demo buttons so it never needs the shared password:

```sh
E2E_BASE_URL=https://horizon-library.onrender.com E2E_DEMO_BUTTONS=1 \
  npx playwright test --project=chromium
```

It lends, returns and records payments, so reset the demo afterwards (see
[the demo policy](demo.md)). The first public release (13 December 2026, 28 tests)
passed there in Chromium and WebKit. Firefox could not be launched on the Windows machine
used for those runs and is covered by CI. The layout tests load every page at
three widths in one test, so their time budget grows with the number of pages.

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
