# Architecture

One Laravel application serves both the pages and the data they need. React
pages are rendered through Inertia, so there is no separate public API to
secure: every request goes through the same session, CSRF protection and
route guards.

```mermaid
flowchart LR
    browser["Browser<br/>React 19 + TypeScript<br/>(Inertia pages)"]
    subgraph container["Docker container (FrankenPHP, PHP 8.4)"]
        mw["Routes and middleware<br/>sign-in, roles, CSRF,<br/>security headers, rate limits"]
        http["Controllers and presenters<br/>app/Http"]
        domain["Domain services<br/>app/Domain"]
        start["docker/start.sh<br/>preflight, migrate, demo:prepare"]
    end
    subgraph pg["PostgreSQL 18"]
        tables["Tables, constraints<br/>and triggers"]
    end
    browser -- "HTTPS, session cookie" --> mw --> http --> domain
    domain -- "app role: rows only" --> tables
    start -- "owner role: schema" --> tables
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

## Data model

Users hold all three roles; members also have a membership type. Money is
stored in fils (thousandths of a dinar) as integers.

```mermaid
erDiagram
    member_types ||--o{ users : "membership of"
    titles ||--o{ copies : "has"
    titles ||--o{ author_title : ""
    authors ||--o{ author_title : ""
    titles ||--o{ subject_title : ""
    subjects ||--o{ subject_title : ""
    copies ||--o{ loans : "lent as"
    users ||--o{ loans : "borrows"
    titles ||--o{ holds : "queued for"
    users ||--o{ holds : "places"
    copies |o--o{ holds : "set aside for"
    loans |o--o| holds : "fulfils"
    loans ||--o| fines : "late return"
    users ||--o{ fines : "owes"
    fines ||--o{ fine_settlements : "payments and waivers"
    users ||--o{ notices : "receives"
    users |o--o{ audit_events : "acts in"

    loans {
        bigint copy_id
        bigint member_id
        date due_on
        smallint renewals
        int fine_per_day_minor "copied from the rules at checkout"
        int fine_cap_minor "copied from the rules at checkout"
        timestamptz returned_at
    }
    holds {
        bigint title_id
        bigint member_id
        varchar status "waiting, ready, fulfilled, cancelled, expired"
        timestamptz placed_at "queue order"
        timestamptz expires_at
    }
    fine_settlements {
        bigint fine_id
        varchar kind "payment or waiver"
        int amount_minor
        varchar note "required for a waiver"
        bigint recorded_by
    }
```

`library_closures`, `maintenance_runs`, and Laravel's `sessions`, `cache` and
`jobs` tables stand apart. Fines, settlements and audit events are append-only.

## Time

Timestamps are stored in UTC. Business dates (due dates, closures, days late,
pickup deadlines) are worked out in the library's zone, `LIBRARY_TIMEZONE`
(Asia/Amman by default). See [ADR 0005](adr/0005-money-and-dates.md).

## Hosting shape

The container (`Dockerfile`) runs FrankenPHP in classic mode with OPcache. On
start it validates the environment (`app:preflight`), applies migrations as the
schema owner, prepares the demo when `DEMO_MODE` is on, caches configuration
and listens on `$PORT`.
Sessions, cache and the job table live in PostgreSQL, so the container holds
no state and can sleep. The intended free hosting is one Render web service and
a Neon PostgreSQL project; see [ADR 0004](adr/0004-maintenance-that-survives-sleep.md)
for how scheduled work copes with a sleeping host, and
[deployment.md](deployment.md) for the hosting set-up.
