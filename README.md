# Horizon Library

A circulation system for a small library: the catalogue, physical copies,
loans, renewals, returns, a fair holds queue and fines. Members borrow and
reserve; librarians run the desk; administrators manage staff and rules.

Built with Laravel 13, PostgreSQL, and React with TypeScript through Inertia.

> **Status:** the domain and security foundation is in place and tested. The
> staff and member screens are the next piece of work; today the interface is
> sign-in and account settings only.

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
- **Returns** always use the server's clock. A late return is fined per day up
  to the cap for that loan.
- **Fines** are settled by payments, which librarians record, and waivers,
  which only administrators can grant, with a written reason. Neither
  fines nor settlements can be edited or deleted, and settlements can never
  exceed the fine.
- **Copies** move between available, in repair, lost and withdrawn by hand; on
  loan and on the hold shelf follow only from loans and holds.
- **Accounts:** there is no public sign-up. Staff register members; only
  administrators manage staff; the last active administrator cannot be
  suspended or demoted.

The database enforces the same rules (see
[ADR 0003](docs/adr/0003-rules-enforced-in-the-database.md)), and the tests
include real races between parallel processes.

## Running it locally

Requirements: PHP 8.3 or later with `pdo_pgsql`, Composer, Node 22, and
PostgreSQL 16 or later.

```bash
cp .env.example .env              # then fill in DB_USERNAME and DB_PASSWORD
composer install
npm ci
php artisan key:generate
php artisan migrate --seed        # builds the demo library
npm run build
php artisan serve
```

Demo accounts (password `password` locally, or `DEMO_PASSWORD` if set):

| Role          | Email                    |
| ------------- | ------------------------ |
| Administrator | `admin@horizon.test`     |
| Librarian     | `librarian@horizon.test` |
| Member        | `member@horizon.test`    |

People in the demo are fictional. Books are real titles with their published
details.

Time-based upkeep (expiring holds, reminders) runs hourly through the
scheduler, `php artisan schedule:work`, and also after the first request that
finds it more than an hour stale, so a host that sleeps still catches up.

## Tests and checks

```bash
php artisan test              # unit, feature and concurrency tests (needs PostgreSQL)
vendor/bin/phpstan analyse    # static analysis, level 7
vendor/bin/pint --test        # PHP style
npm run check && npm run types:check
```

Tests run against PostgreSQL, using the `horizon_test` database from
`phpunit.xml`. The concurrency tests fork worker processes, so they need the
`pcntl` extension (Linux and macOS).

## Documentation

- [Architecture](docs/architecture.md)
- [Circulation rules](docs/circulation-rules.md)
- [Security](docs/security.md)
- [Decisions](docs/adr/)

## Licence

MIT for the code written for this project, see [LICENSE](LICENSE). Third-party
components keep their own licences, listed in
[THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md).
