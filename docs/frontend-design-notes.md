# Frontend design notes

Working notes for the interface stage. Nothing here is built yet beyond the
starter kit's sign-in and settings pages.

## Who uses it, and where

- **Desk staff** at a counter, often with a barcode scanner acting as a
  keyboard. Speed and certainty matter more than anything: scan, see the
  member's standing, lend or return, move on.
- **Members** on their phones, checking what they have out, when it is due,
  where they are in a queue, and what they owe.
- **Administrators** occasionally, for staff accounts, member types and
  closures.

## Principles

- The circulation desk is the centre of the product. Checkout and check-in are
  one screen each, keyboard first: the barcode field always has focus after an
  action, Enter submits, results are announced to screen readers.
- Show standing before the action, not after. When a member is selected, their
  loans, overdue items, fines and any blocks are visible before the scan, and
  an override asks for its reason in place.
- Colour only for state: overdue, ready for pickup, blocked, suspended. The
  rest is typographic hierarchy on a calm, warm neutral base. No gradient
  heroes, card grids, decorative badges or vanity counters.
- Real states only. Every message comes from a real outcome (the `RuleViolation`
  sentences are written for the desk), and nothing is shown that the system
  does not do.
- Dates in library time, written plainly ("due Monday 23 March"), with
  relative hints where helpful ("in 2 days", "3 days late").
- Money always as `JOD 1.250`, right-aligned in tables, monospaced digits.

## Screens, in build order

1. Desk: find member (card number, name or email), checkout, check-in with the
   outcome (fine raised, now on the hold shelf for X).
2. Member record (staff view): loans, holds, fines with pay and waive, account
   actions.
3. Catalogue search and title page: availability per copy, queue length, place
   hold; staff edit title and copies.
4. Member home: my loans with renew, my holds with position and pickup
   deadline, fines, notices.
5. Hold shelf list and overdue list for staff.
6. Administration: staff accounts, member types and fine rules, closures.

## Visual direction to explore

A reading-room feel rather than a dashboard: a serif for titles paired with a
sturdy sans for interface text, generous line height in lists of books, a
restrained palette (ink, paper, one accent), tabular figures for dates and
money. Light and dark themes from the start, both tested for contrast.

## Tools to use when this stage starts

The premium-frontend skill, shadcn/ui components already in the kit, Motion
only for meaningful transitions (a returned item leaving the list, a hold
moving up), and screenshots of every screen at phone and desktop widths in
light and dark, reviewed and iterated before sign-off.
