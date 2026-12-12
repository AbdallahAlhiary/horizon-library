# 0003. Rules enforced in the database as well

Date: 2026-12-12. Status: accepted.

## Context

The first version let staff set a copy to "Borrowed" with no loan, move a
loaned copy to another book, enter return dates that produced huge fines, and
deactivate the only administrator. Application checks alone had not been
enough.

## Decision

The services enforce every rule, and PostgreSQL enforces the ones whose
violation would corrupt data:

- CHECK constraints for value ranges, ISBN and barcode formats, member fields,
  and the fields each hold state must have.
- Partial unique indexes: one open loan per copy, one open hold per member and
  title, one ready hold per copy.
- Deferred constraint triggers, checked at the end of the transaction: a copy
  is `on_loan` exactly when it has an open loan and `on_hold_shelf` exactly when
  a ready hold names it; at least one active administrator remains.
- A trigger stops a copy in circulation changing title.
- Fines, settlements and audit events are append-only, and settlements cannot
  exceed their fine.

`Transactions::run()` defers the triggers while a service works and forces
them before it returns, so a violation surfaces as an exception in the service
rather than at commit (and also inside test transactions, which never commit).

## Consequences

The schema is plain SQL in one migration rather than the schema builder. Model
property types are written by hand because static analysis cannot read the SQL.
A database owner can still disable triggers; production should run the app as
a role that does not own the tables (planned for the hosting stage).
