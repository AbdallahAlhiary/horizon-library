# 0001. Laravel with Inertia and React, on PostgreSQL

Date: 2026-12-12. Status: accepted.

## Context

The first version was plain PHP with hand-written SQL, sessions and forms. A
rebuild needs proper authentication, safe concurrent desk work, a maintainable
interface and free hosting.

## Decision

- **Laravel 13** (PHP 8.3+, security fixes until March 2028) for routing,
  sessions, CSRF, validation, the scheduler and Fortify authentication.
- **Inertia with React and TypeScript**, starting from the official Laravel
  React starter kit, so pages are typed components but there is no separate
  API, token handling or CORS to secure.
- **PostgreSQL** for partial unique indexes, deferrable constraint triggers,
  row locks and full-text search. These carry real rules here (ADR 0003).
- Kit features kept: two-factor authentication, password confirmation.
  Removed: public registration, email verification, passkeys, email password
  reset and self-service account deletion, because a library registers its
  members at the desk, the demo sends no mail, and loan history must survive.
- PHPUnit (the kit's default) rather than Pest.

## Consequences

Tests need a real PostgreSQL database; SQLite cannot run the schema. The
frontend follows the kit's structure (Wayfinder route helpers, shadcn/ui
components), which a later stage will restyle.
