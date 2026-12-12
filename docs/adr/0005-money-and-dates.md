# 0005. Money in minor units, dates in library time

Date: 2026-12-12. Status: accepted.

## Decision

- Amounts are integers in the currency's minor unit: fils for the Jordanian
  dinar (three decimal places). No floating point anywhere. `Money::format()`
  turns 1600 into `JOD 1.600`.
- Fine rules live on the member type and are copied onto each loan at checkout.
  A fine is `min(days late × rate, cap)` for that loan.
- Timestamps are `timestamptz` and the application runs in UTC. Due dates,
  closures, days late and pickup deadlines use `LIBRARY_TIMEZONE`
  (Asia/Amman by default) through `LibraryCalendar`.
- Due dates and pickup deadlines skip dates listed in `library_closures`.
  Days late count open days only: closures after the due date are left out.

## Consequences

Changing a member type's rules affects new loans only. Changing the time zone
setting moves future date calculations only; stored instants are unaffected.
