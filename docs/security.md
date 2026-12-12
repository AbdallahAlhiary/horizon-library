# Security

Review of the foundation as of 12 December 2026. The staff and member screens
are not built yet, so this covers authentication, the domain services, the
database and the deployment configuration.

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

This is the permission model the services enforce today. Routes use
`role:staff` and `role:admin` middleware. The services check the
role again (`App\Domain\Guard`), and account changes re-read the actor's role
after taking row locks, so someone demoted a moment ago cannot act on stale
rights.

## Controls in place

**Sign-in**

- No public registration or email password reset; staff create accounts and
  reset passwords at the desk (`AccountService::resetPassword`).
- Suspended accounts are refused after a correct password, and are signed out
  on their next request. Suspension and password resets delete the person's
  sessions and rotate the remember-me token.
- Five attempts a minute per address and IP, and twenty an hour per address
  from anywhere. The wait time is shown on the form.
- Unknown addresses are checked against a dummy hash, so timing does not reveal
  which addresses exist.
- Sign-in, sign-out, failures and lockouts are audited with the client IP.
- Optional two-factor authentication (from the starter kit), with its own rate
  limit. Remember-me issues a real long-lived cookie.
- Sign-out is POST only and CSRF protected.
- Password rules in production (`Password::defaults()`): at least 12
  characters, mixed case, letters, numbers, symbols, and not found in known
  breaches. The settings page uses them; the staff account forms built next
  must use them too, because the services do not check strength.

**Browser**

- Content security policy: `default-src 'self'`, scripts and styles only from
  this origin or with a per-request nonce, `object-src 'none'`,
  `frame-ancestors 'none'`, `form-action 'self'`. No `unsafe-inline`.
- `X-Content-Type-Options`, `X-Frame-Options: DENY`, `Referrer-Policy`,
  `Cross-Origin-Opener-Policy`, a restrictive `Permissions-Policy`, and HSTS
  over HTTPS.
- Session cookies are HTTP-only and SameSite=Lax; set
  `SESSION_SECURE_COOKIE=true` in production.
- `TRUST_PROXY=true` trusts forwarded headers from the immediate peer only, so
  a client cannot forge its IP for the rate limiter.

**Data**

- All queries use bindings. Search input is reduced to letters and digits
  before it reaches `to_tsquery`.
- Business rules are enforced in the database too (ADR 0003): copy status
  consistency, one open loan per copy, the holds state machine, the last
  administrator, append-only fines, settlements and audit events.
- Race conditions are tested with parallel processes: one copy lent once, loan
  limits under simultaneous checkouts, the holds queue during a return, mutual
  admin demotion and simultaneous payments.
- Return dates and fines cannot be supplied by a user; the server's clock is
  the only input.

**Deployment**

- The image runs as `www-data`, with `APP_DEBUG=false`, `expose_php=Off` and
  logs on stderr.
- The demo seeder refuses to run in production without `DEMO_PASSWORD`, and
  refuses to run over existing accounts.
- `composer audit` and `npm audit --omit=dev` reported no known
  vulnerabilities on 12 December 2026.

## Open items

1. **Controller-level authorisation tests.** The route guards and service
   checks are tested, but the staff and member pages do not exist yet. The next
   stage must add a request-level matrix test for every route and role.
2. **Database role.** The app currently connects as the schema owner, which
   could disable triggers. In hosting, migrations should run as the owner and
   the app as a role with only `SELECT, INSERT, UPDATE` (and `DELETE` on
   sessions, cache and jobs).
3. **Two-factor for administrators.** Optional in the public demo so visitors
   can try the administrator account. A real deployment must require it for
   every administrator account.
4. **CSP in the browser.** The policy is covered by tests at header level;
   checking every page in real browsers belongs with the frontend stage.
5. **Container image.** The Dockerfile could not be built in the development
   sandbox (Debian package mirrors are unreachable there); the CI job builds and
   smoke-tests it.
