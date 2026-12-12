# Security

Final pre-release review, 12 December 2026. It covers sign-in, roles, the
lending rules, money, the database, the browser, the container and the public
demo. Each control below is covered by an automated test unless it says
otherwise.

## Who can do what

| Action                                     | Member | Librarian      | Administrator  |
| ------------------------------------------ | ------ | -------------- | -------------- |
| Search the catalogue                       | ✓      | ✓              | ✓              |
| Place or cancel own holds, renew own loans | ✓      | ✓ (for anyone) | ✓ (for anyone) |
| Issue and return loans, overrides          |        | ✓              | ✓              |
| Record payments                            |        | ✓              | ✓              |
| Waive fines (with a written reason)        |        |                | ✓              |
| Catalogue and copies                       |        | ✓              | ✓              |
| Register, suspend or reset members         |        | ✓              | ✓              |
| Create, suspend, reset or change staff     |        |                | ✓              |
| Lending rules, closed days, audit log      |        |                | ✓              |

Routes use `role:staff` and `role:admin` middleware, and every domain service
checks the role again (`App\Domain\Guard`), so a controller that forgot its
middleware still could not let a member issue a loan. Account changes re-read
the actor's role after taking row locks, so someone demoted a moment ago cannot
act on stale rights. `RouteRoleMatrixTest` lists every named route with the
roles allowed to use it, fails when a new route has no decision, and tries each
role, guests, and members acting on other members' records.

## Sign-in and sessions

- No public registration and no email password reset: staff create accounts
  and reset passwords at the desk. Resets and suspensions delete the person's
  sessions and rotate the remember-me token.
- Passwords in production: at least 12 characters, mixed case, a number, a
  symbol, and not in known breaches (`Password::defaults()`), hashed with
  bcrypt. Unknown addresses are checked against a dummy hash so timing does not
  reveal which accounts exist.
- Rate limits: five sign-in attempts a minute per address and IP, and twenty an
  hour per address from anywhere. In the public demo the three shared accounts
  keep only the per-machine limit, because their password is published and an
  hourly cap would let one visitor lock out everyone. Two-factor codes have
  their own limit. Any signed-in account can make at most 60 changes a minute;
  reading is not limited.
- Sessions are stored in PostgreSQL, HTTP-only, `SameSite=Lax`, `Secure` in
  production (preflight refuses to start without it), and expire after 120
  minutes without use. Sign-out is a CSRF-protected POST. Every state-changing
  request needs the CSRF token; a missing token returns 419.
- Sign-ins, sign-outs, failures and lockouts are audited, with the client IP
  outside the demo.
- Two-factor authentication is optional. It stays optional in the public demo
  so visitors can try the administrator account. **A real deployment must
  require it for every administrator**, for example with middleware on the
  admin routes that sends an administrator without two-factor to the security
  settings page. This is not built.

## Lending, holds and money

- Return dates and fines never come from the user; the server's clock is the
  only input. Days late count open days only, and every fine is capped per
  item at the rate and cap stored on the loan when it was issued.
- A copy on the hold shelf can be lent only to the member it is held for. The
  queue is strictly first come, first served. When the last copy that could
  serve a queue is lost, withdrawn or moved, the waiting holds are cancelled and
  each member is told.
- Payments: librarians and administrators; the amount must be greater than zero
  and never more than what is outstanding, checked under a row lock.
- Waivers: administrators only, in the routes and in `FineService`, with a
  written reason of at least five characters, kept with the waiver and in the
  audit log. Librarians get 403 from the route and a refusal from the service.
- Fines, payments, waivers and audit events are append-only: triggers refuse
  updates and deletes.
- Concurrency is tested with real parallel processes: one copy lent once, loan
  limits under simultaneous checkouts, the holds queue during a return, two
  administrators demoting each other, and simultaneous payments that would
  together exceed the fine.

## Database

- Business rules are also constraints and triggers (ADR 0003): copy status
  matches loans and holds, one open loan per copy, the holds state machine,
  the last active administrator, append-only money and audit tables.
- Two roles. The schema owner runs migrations and the demo rebuild only. The
  app role has `SELECT`, `INSERT` and `UPDATE` on tables, `DELETE` only on
  sessions, cache, jobs, closed days and title links, and nothing on
  `migrations`. It cannot truncate, alter, drop or create tables, or disable
  triggers. The tests run as a separate app role too, so a query that needs
  more than these rights fails in CI.
- All queries use bindings. Search input is reduced to letters and digits
  before it reaches `to_tsquery`.
- An unreachable database gives a 503 page with `Retry-After`, and the app
  recovers on its own when the database returns, without signing anyone out.

## Browser

- Content security policy: `default-src 'self'`; scripts and styles only from
  this origin or with a per-request nonce; `object-src 'none'`,
  `frame-ancestors 'none'`, `form-action 'self'`, `base-uri 'self'`. No
  `unsafe-inline`. Two UI libraries add `<style>` elements at run time; a small
  nonce'd script gives them the page's nonce. The browser tests load pages as
  every role and fail on any policy violation or console error.
- `X-Content-Type-Options`, `X-Frame-Options: DENY`, `Referrer-Policy`,
  `Cross-Origin-Opener-Policy`, a restrictive `Permissions-Policy`, and HSTS
  over HTTPS. No `X-Powered-By`.
- Pages receive only the fields they show (presenters in `Http/Presenters`).
  Shared props carry the signed-in user's id, name, email, role and card
  number, plus library settings, and nothing else.

## Container

- Runs as `www-data`, with `APP_DEBUG=false`, `expose_php=Off`, OPcache and
  logs on stderr. `.env` and unknown paths return 404.
- `app:preflight` refuses to start with a missing or malformed key, debug mode,
  a non-HTTPS URL, insecure cookies, a non-PostgreSQL database, a weak demo
  password, or a database it cannot reach.
- `TRUST_PROXY=true` trusts forwarded headers from the immediate peer only, so
  a client cannot forge its IP for the rate limiter.
- Start-up never resets data it did not create (see [the demo policy](demo.md)).

## The public demo

See [demo.md](demo.md). In short: the three shared accounts cannot be renamed,
re-passworded, put behind two-factor, suspended or demoted by anyone; the data
is fictional and rebuilt daily; forms that take personal details say so; and
the audit log keeps no visitor IP addresses or typed email addresses.

## Checks run for this review

- `composer audit` and `npm audit`: no known vulnerabilities (12 December 2026).
  Both run in CI on every push.
- `gitleaks` over the whole git history: no secrets.
- The repository and its history were searched for personal data and course
  material before the first push.
- PHPStan level 7 with Larastan: no errors.

## Known gaps

1. Administrator two-factor is optional (see above).
2. There is no self-service password reset by email, by design; a person who
   forgets their password asks at the desk.
3. In the demo, anything a visitor does as the demo administrator is visible to
   the next visitor until the daily rebuild.
