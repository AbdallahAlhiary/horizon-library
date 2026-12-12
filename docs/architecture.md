# Architecture

One Laravel application serves both the pages and the data they need. React
pages are rendered through Inertia, so there is no separate public API to
secure: every request goes through the same session, CSRF protection and
route guards.

```
Browser ── HTTPS ── FrankenPHP (Laravel 13, PHP 8.4) ── PostgreSQL
                        │
                        ├── routes + middleware   sign-in, roles, headers, catch-up
                        ├── app/Domain            the library rules
                        └── resources/js          React + TypeScript pages (Inertia)
```

## Layers

| Layer    | Where                 | Job                                                                                                       |
| -------- | --------------------- | --------------------------------------------------------------------------------------------------------- |
| HTTP     | `routes/`, `app/Http` | Authenticate, check the role, validate input, call one service, render a page. No business rules.         |
| Domain   | `app/Domain`          | Every rule about lending, holds, fines, copies and accounts. Each public method is one transaction.       |
| Models   | `app/Models`          | Eloquent mappings and simple queries. Services write with `forceFill`, so models carry no fillable lists. |
| Database | `database/migrations` | Tables plus the constraints and triggers that make bad states impossible.                                 |

The services check roles themselves (`App\Domain\Guard`), so a controller that
forgets its policy still cannot let a member issue a loan.

## HTTP layer

Controllers are grouped by who uses them: `Http/Controllers` (catalogue,
holds, renewals, home redirect), `Member` (My library, notices), `Staff`
(desk, members, accounts, payments, hold shelf, overdue, titles, copies) and
`Admin` (staff, waivers, lending rules, closed days, audit log). Each one
validates, calls a single service method and redirects back with a short
message; read pages are shaped by presenters in `Http/Presenters` so the
React side gets exactly the fields it shows and nothing private.
`HandleInertiaRequests` shares only the signed-in user's id, name, email, role
and card number, plus library settings (time zone, currency, password hint).
Errors 403, 404, 405, 429, 500 and 503 render the app's own error page; an
expired form (419) returns to the page with a message.

Routes are named and checked by `RouteRoleMatrixTest`; the front end calls
them through generated Wayfinder helpers, so a renamed route fails the type
check instead of a click.

## Domain services

- `Circulation\CirculationService`: checkout, renewal, check-in.
- `Circulation\HoldService`: placing and cancelling holds, the queue, expiry.
- `Circulation\MemberStanding`: loan, overdue, hold and fine counts that drive blocks.
- `Fines\FineService`: payments and waivers.
- `Catalogue\TitleService`, `Catalogue\CopyService`: catalogue records and copies.
- `Accounts\AccountService`: members, staff, roles, suspension.
- `Rules\LibraryRules`: lending rules per membership and closed days, audited.
- `Maintenance\MaintenanceRunner`: hold expiry and reminders.
- `LibraryCalendar`, `Money`, `AuditLog`, `Notices`, `Transactions`: shared helpers.

A refused rule throws `RuleViolation` with a machine-readable reason and a
sentence for the desk. The exception handler returns it to the form as a
validation error, or as a 422 JSON body.

## Transactions and locks

`Transactions::run()` wraps each service call. It defers the consistency
triggers while the work runs, forces them to run before returning, and retries
deadlocks and serialization failures up to three times.

Rows are locked in one order everywhere: **titles, then copies, then users,
then holds and loans**. Locking the title serialises its holds queue; locking
the member serialises their loan count. See
[ADR 0002](adr/0002-hold-shelf-and-queue.md).

## Time

Timestamps are stored in UTC. Business dates (due dates, closures, days late,
pickup deadlines) are worked out in the library's zone, `LIBRARY_TIMEZONE`
(Asia/Amman by default). See [ADR 0005](adr/0005-money-and-dates.md).

## Hosting shape

The container (`Dockerfile`) runs FrankenPHP in classic mode with OPcache. On
start it caches configuration, applies migrations and listens on `$PORT`.
Sessions, cache and the job table live in PostgreSQL, so the container holds
no state and can sleep. The intended free hosting is one Render web service and
a Neon PostgreSQL project; see [ADR 0004](adr/0004-maintenance-that-survives-sleep.md)
for how scheduled work copes with a sleeping host.
