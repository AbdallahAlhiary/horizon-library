# Horizon Library

A circulation system for a small library: the catalogue, physical copies,
loans, renewals, returns, a fair holds queue and fines. Members borrow and
reserve; librarians run the desk; administrators manage staff and rules.

Built with Laravel 13, PostgreSQL, and React with TypeScript through Inertia.

**Live demo: [horizon-library.onrender.com](https://horizon-library.onrender.com)**.
The welcome page lets you walk in as a member, a librarian or an administrator
with one press. The people and loans are fictional and the data is rebuilt at
least once a day. It runs on free hosting, so the first
visit after a quiet spell waits about a minute while the service wakes.

![The staff overview: every book out, lying on the day it is due](docs/screenshots/overview.png)

## Screens

- **Overview** (staff): the library at a glance. Every book that is out lies on
  the day it is due along a horizon, late ones below the line, and each opens
  its borrower. Under it: lending and returns by day or week, the busiest hours,
  most borrowed titles and subjects, where the copies are, and late fees. Every
  figure is counted from the loans when the page opens, and every chart can be
  read by keyboard or as a table.
- **Desk** (librarians and administrators): one screen for the counter. Scan a
  card or type a name, see the member's standing before lending, scan items to
  lend, and scan returns with no card at all. A return says at once whether a
  fine was charged or the copy now goes to the hold shelf, and for whom. Press
  `/` anywhere to find a member.
- **Hold shelf** and **Overdue**: the two lists the desk works through each day.
- **Catalogue**: search by title, author, subject or ISBN, with live
  availability, as covers or as **shelves** in call number order, where a gap
  is a book that is out; each title shows its copies, the holds queue and, for staff,
  copy status changes and new copies.
- **Members**: search, registration, and a full record with loans, holds, fines
  (payments, and waivers for administrators), history and account actions.
- **My library** (members): what is out and when it is due, why a renewal is
  refused, place in each queue, fines, notices and the member's own rules.
- **Quick search** (`Ctrl K` or `⌘ K`): jump to any title or page, and for staff
  any member, from wherever you are.
- **Administration**: staff accounts, lending rules per membership, closed days
  and the audit log.

<p>
  <img src="docs/screenshots/welcome.png" alt="The welcome page, with one-press entry for each role" width="49%">
  <img src="docs/screenshots/shelves.png" alt="The catalogue as bookshelves, with gaps for books on loan" width="49%">
</p>
<p>
  <img src="docs/screenshots/desk.png" alt="The circulation desk with a member open" width="49%">
  <img src="docs/screenshots/title.png" alt="A title with its copies and holds queue, as a librarian sees it" width="49%">
</p>
<p>
  <img src="docs/screenshots/my-library-phone-dark.png" alt="A member's loans, holds, fines and notices on a phone in dark mode" width="26%">
</p>

## What it does

- **Loans** have a due date from the member's type (adult, student, ...), moved
  past days the library is closed. The fine rate and cap in force at checkout
  are stored on the loan, so later rule changes never rewrite history.
- **Limits** block a new loan when the member is at their loan limit, has an
  overdue item, or owes fines at or above their threshold. Staff can override a
  block with a written reason, which is kept with the loan and in the audit log.
  A suspended account can never borrow.
- **Holds** are placed only when no copy is on the shelf and are served strictly
  in the order they were placed. A returned copy goes to the hold shelf for the
  next member in line and nobody else can borrow it. Uncollected holds expire at
  closing time on the last pickup day and the copy passes to the next member.
- **Renewals** are refused while someone is waiting, once an item is overdue, or
  after the renewal limit.
- **Returns** always use the server's clock. A late return is fined for each
  open day it is late, up to the cap for that loan.
- **Fines** are settled by payments, which librarians record, and waivers,
  which only administrators can grant, with a written reason. Neither
  fines nor settlements can be edited or deleted, and settlements can never
  exceed the fine.
- **Copies** move between available, in repair, lost and withdrawn by hand; on
  loan and on the hold shelf follow only from loans and holds. If the last copy
  that could serve a holds queue is lost or withdrawn, the waiting members'
  holds are cancelled and they are told why.
- **Accounts:** there is no public sign-up. Staff register members; only
  administrators manage staff; the last active administrator cannot be
  suspended or demoted.

The database enforces the same rules (see
[ADR 0003](docs/adr/0003-rules-enforced-in-the-database.md)), and the tests
include real races between parallel processes.

## Running it locally

Requirements: PHP 8.3 or later with `pdo_pgsql` (CI and the container use
8.4), Composer, Node 22, and PostgreSQL 16 or later (CI uses 18).

The app connects as a role that can only read and write rows; migrations run
as the schema owner. Locally both can be the same role, but using two catches
queries that need more rights than production allows:

```sql
CREATE ROLE horizon_app LOGIN PASSWORD 'horizon_app';
CREATE DATABASE horizon;            -- owned by your usual superuser or owner role
GRANT CONNECT ON DATABASE horizon TO horizon_app;
```

```bash
cp .env.example .env        # DB_USERNAME/PASSWORD = app role, DB_MIGRATION_* = owner
composer install
npm ci
php artisan key:generate
php artisan migrate --database=pgsql_migrations
php artisan db:seed         # the demo library
npm run build
php artisan serve
```

Demo accounts use the password `password` locally (or `DEMO_PASSWORD` if set).
Set `DEMO_SHOW_ACCOUNTS=true` with `DEMO_MODE=true` to list them on the
sign-in page:

| Role          | Email                    |
| ------------- | ------------------------ |
| Administrator | `admin@horizon.test`     |
| Librarian     | `librarian@horizon.test` |
| Member        | `member@horizon.test`    |

People in the demo are fictional. Books are real titles with their published
details. See [the demo policy](docs/demo.md) for what the public demo protects
and how it resets.

Time-based upkeep (expiring holds, reminders) runs hourly through the
scheduler, `php artisan schedule:work`, and also after the first request that
finds it more than an hour stale, so a host that sleeps still catches up.

## Tests and checks

```bash
php artisan test              # 199 unit, feature and concurrency tests (PostgreSQL)
vendor/bin/phpstan analyse    # static analysis, level 7
vendor/bin/pint --test        # PHP style
npm run check && npm run types:check
scripts/e2e.sh                # 35 browser tests each in Chromium, Firefox and WebKit
scripts/docker-smoke.sh       # 27 checks against the built container image
```

The tests run on PostgreSQL as a least-privilege role, the same way the app
runs in production; the concurrency tests fork processes and need `pcntl`.
GitHub Actions runs all of it on PHP 8.4 and PostgreSQL 18, plus dependency
audits, a migrate, roll back and re-migrate check, and the production image
build. Every role's workflows were checked by hand on it:
lending, renewals, returns with capped fines, the holds queue and hold shelf,
borrowing limits, payments, admin-only waivers, the audit log, role
boundaries and simultaneous checkouts of one copy. Details in
[docs/testing.md](docs/testing.md).

## Deployment

One Docker service (FrankenPHP) and a PostgreSQL database. On start the
container validates its environment, migrates as the schema owner, and
prepares the demo when demo mode is on; it refuses to start rather than reset
data it did not create. The live demo runs on a Render free web service with a
Neon free PostgreSQL database, both in Frankfurt;
[docs/deployment.md](docs/deployment.md) covers the variables, database roles,
free-tier limits, first deployment and rollback.

## Known limitations

- Two-factor authentication is optional, including for administrators, so the
  public demo can be tried. A real deployment should require it for
  administrators; this is not built.
- No email. Notices (holds ready, due soon, overdue) appear in the app only,
  and passwords are reset at the desk.
- One library, one currency (Jordanian dinar, three decimals) and one time
  zone. No branches, transfers or acquisitions.
- No barcode label printing or scanner configuration; a USB scanner that types
  the barcode and presses Enter works with the desk fields.
- On free hosting the first visit after 15 idle minutes waits about a minute
  while the service wakes.
- Payments are recorded, not taken: there is no card processing.

## Documentation

- [Architecture and data model](docs/architecture.md)
- [Circulation rules](docs/circulation-rules.md)
- [Security](docs/security.md)
- [Testing](docs/testing.md)
- [Deployment and rollback](docs/deployment.md)
- [The public demo](docs/demo.md)
- [Interface design](docs/frontend-design-notes.md)
- [Decisions](docs/adr/)

## Licence

MIT for the code written for this project, see [LICENSE](LICENSE). Third-party
components keep their own licences, listed in
[THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md).
