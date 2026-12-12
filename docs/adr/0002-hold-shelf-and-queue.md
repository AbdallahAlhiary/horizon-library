# 0002. A hold shelf and a strict queue

Date: 2026-12-12. Status: accepted.

## Context

In the first version, marking a reservation "ready" put the copy back on the
open shelf, so anyone could borrow it before the person who reserved it. There
was no queue order and no pickup deadline.

## Decision

- A copy has an explicit status `on_hold_shelf`. Exactly one `ready` hold
  points at it (unique partial index), and only that member can borrow it.
- A hold may only be placed when no copy is on the open shelf.
- Whenever a copy becomes free (returned, a ready hold cancelled or expired, a
  new copy added, a copy back from repair) the service gives it to the first
  waiting hold, ordered by `placed_at` then `id`, skipping suspended members.
- Every queue change locks the title row first. Global lock order: titles,
  copies, users, then holds and loans.
- A ready hold expires at 23:59 library time on the last pickup day.

## Consequences

An available copy and a waiting hold on the same title never exist together,
so checkout does not need to decide who is first. The title lock serialises
all work on one title; that is cheap at library scale. Concurrency tests show
eight desks lending the same copy produce one loan.
