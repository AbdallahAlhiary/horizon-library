# 0004. Maintenance that survives a sleeping host

Date: 2026-12-12. Status: accepted.

## Context

Holds must expire and reminders must go out on time. Free hosting stops the
container after a period without traffic, and nothing runs cron while it
sleeps.

## Decision

- `php artisan library:maintain` expires overdue ready holds and sends due-soon
  and overdue notices. It is scheduled hourly for hosts that run the scheduler.
- `CatchUpMaintenance` middleware checks `maintenance_runs` on each web request.
  If the last run is older than `LIBRARY_MAINTENANCE_INTERVAL` minutes, it runs
  maintenance with `defer()`, after the response is sent.
- A PostgreSQL advisory lock stops two runs overlapping. Each notice has a
  stable key (`overdue:{loan}:{due date}`), so repeated runs never duplicate.
- Expiry compares against stored deadlines, so a late run gives the same result
  as an on-time one.

## Consequences

The first visitor after a long sleep triggers the catch-up without waiting for
it. While nobody visits, holds are not expired; nobody can be affected by that
until someone visits. Reminder notices appear in the app only; there is no
email.
