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
  Charts are drawn only from the library's own loans, and say so when there
  is nothing to draw.
- **One idea, drawn everywhere.** A loan is a book that will come back over
  the horizon. The overview lays every open loan on the day it is due, with the
  sun at today and late books under the line; the welcome page stands the
  collection in front of the same sunrise.
- **Colour has a job.** Working screens stay calm: overdue (red), due soon
  (amber), ready for pickup (green), blocked and suspended. The sky, the
  bookcloth and the covers carry the character.
- **Books look like books.** Shelves stand in call number order with real gaps
  for what is out, and the same title always has the same cloth, height and
  cover drawing.
- **Plain dates and money.** Dates in library time, written out ("Thu 3 Dec",
  "9 days overdue"); money as `JOD 1.250` with tabular figures.

## Identity

- **Mark:** a sun half-risen over a horizon line and two shelves, on an ink
  tile. The sun's amber is used for the logo, the horizon and the marker beside the current
  page in the navigation.
- **Type:** Bricolage Grotesque for headings and large figures, Public Sans for
  the interface, and Newsreader for book titles, so books read as books. All
  are variable fonts served from the app itself (no font CDN, which the content
  security policy would refuse anyway).
- **Book covers:** there are no cover images. Each title gets a cover in one of
  nine bookcloth colours with one of eight drawings, picked from its title, and
  its call number on a label. On a title page the cover becomes a book that
  turns with the pointer.
- **Palette:** a night-indigo frame around cool paper, one indigo for actions,
  and amber kept for the sun and the current page. Dark is a palette of its
  own, not an inversion. Both pass WCAG AA contrast in the axe scans, and a
  switch in the top bar remembers the choice.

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

Motion explains where things are: books land on their due day from left to
right, the sun comes up once, a cover travels from the catalogue to its title
page, a book slides out of the shelf under the pointer, and a row that just
changed fades from a highlight. It is all CSS and the browser's own view
transitions, so no animation library was added, and everything honours
`prefers-reduced-motion`.

## Charts

Two series colours, checked for contrast and colour-vision deficiency in each
theme: indigo `#4450c4` and amber `#c8741a` on light, `#7a84ec` and `#c67a22`
on dark. Every chart has a sentence that says what it shows; the bar chart
answers the pointer and the arrow keys, and can switch to a table.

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
repository. Motion was tried and removed: the screens did not need anything CSS
could not do, and every dependency has to earn its place. The components come from the starter kit's shadcn/ui set.
