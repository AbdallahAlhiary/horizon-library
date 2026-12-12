# Interface design

How the interface looks and behaves, and why. The code is in
`resources/js`; shared pieces for the library screens are in
`resources/js/components/library`.

## Who uses it, and where

- **Desk staff** at a counter, often with a barcode scanner acting as a
  keyboard. Speed and certainty matter most: scan, see the member's standing,
  lend or return, move on.
- **Members** on their phones, checking what they have out, when it is due,
  where they are in a queue and what they owe.
- **Administrators** occasionally, for staff accounts, lending rules, closed
  days and the audit log.

## Principles

- **The desk is the centre of the product.** Returns need no card. The scan
  fields are large, keep their focus after each action, and submit on Enter,
  which is what a scanner sends. Press `/` anywhere to find a member. A return
  answers the question the librarian has next: was a fine charged, and does
  the copy go back to the shelf or to the hold shelf for someone (with their
  name and card).
- **Standing before the action.** Opening a member shows their loans, overdue
  items, holds, fines and any block before the first scan. A block can be
  overridden only with a written reason, asked for in place.
- **Real states only (D10).** Every refusal is the service's own sentence
  (`RuleViolation`), shown where the action was taken. Success messages say
  what actually happened ("Lent "Dune" to Huda Azar. Due back Mon 14 Dec."),
  and each was checked against the code: a password reset really ends the
  person's sessions, a closed day really moves due dates. The member's page
  says why a renewal is refused instead of offering a button that would fail.
  There are no invented counts, charts or placeholder controls.
- **Colour only for state.** Overdue (red), due soon (amber), ready for
  pickup (green), blocked and suspended. Everything else is type, spacing and
  hairlines on a calm neutral base. No gradients, card grids, decorative
  badges or vanity numbers.
- **Plain dates and money.** Dates in library time, written out ("Thu 3 Dec",
  "9 days overdue"); money as `JOD 1.250` with tabular figures.

## Identity

- **Mark:** a sun half-risen over a horizon line and two shelves, on an ink
  tile. The sun's amber is the only accent outside state colours, used for the
  logo and the marker beside the current page in the navigation.
- **Type:** Public Sans for the interface (a sturdy public-service sans) and
  Newsreader for book titles, so books read as books. Both are variable fonts
  served from the app itself (no font CDN, which the content security policy
  would refuse anyway).
- **Book jackets:** there are no cover images. Each title gets a typographic
  jacket in one of eight bookcloth colours, picked from its title, with its call
  number on a spine label. The sign-in page shows a shelf of the catalogue's
  spines under the rising sun.
- **Palette:** light paper `#f4f5f7` with ink `#1a1f2b` and a dusk-indigo
  primary `#33408f`; a separate dark palette (`#111318` background, `#a3adff`
  primary), not an inversion. Both pass WCAG AA contrast in the axe scans.

## Layout

- Staff get a sidebar grouped by task (Circulation, Collection, Members,
  Administration for administrators only) and a top bar with the member
  lookup. Under 1100 px it starts as an icon rail; on phones it is a sheet.
- Members get a two-link top bar (My library, Catalogue) because that is all
  they need.
- The desk puts the member and the lending column beside Return and Today on
  wide screens (1400 px and up) and stacks them below that.
- Tables turn into stacked rows on phones, with small labels where a heading
  is needed, so nothing scrolls sideways.
- Buttons and fields are at least 44 px on touch screens.

## Motion

Small and functional only: a row that just changed fades from a highlight, the
sign-in shelf rises once, dialogs fade. Everything honours
`prefers-reduced-motion`. CSS transitions were enough, so no animation library
was added.

## Accessibility

Skip link, landmarks and one `h1` per page; every field has a visible label;
refusals and return results are announced (`role="status"` / `aria-live`);
dialogs trap focus, close on Escape and give focus back to the button that
opened them; scan fields only take focus automatically on a desk computer
(fine pointer), so a phone does not jump past the member's details or open the
keyboard. The browser tests run axe (WCAG 2.2 A and AA rules) on every main
screen in light and dark, in Chromium, Firefox and WebKit.

## How it was designed

The design was worked out against real screenshots at 1440, 1280, 768 and
390 px in both themes, reviewed and corrected in rounds, using these design
skills from the author's machine as guidance: premium-frontend (direction,
library choices and its QA checklist), frontend-design, ux-copy,
design-critique, accessibility-review, 21st's UI review and the Motion
reference. Their advice shaped the result; their files are not part of this
repository. Magic UI and Motion components were considered and not used:
the screens did not need anything CSS could not do, and every dependency has
to earn its place. The components come from the starter kit's shadcn/ui set.
