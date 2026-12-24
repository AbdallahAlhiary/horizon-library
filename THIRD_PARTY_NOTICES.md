# Third-party notices

The [MIT licence](LICENSE) covers code written for Horizon Library. These
parts come from others and keep their own terms.

## Laravel React starter kit

The application skeleton (configuration, authentication pages and settings,
UI components under `resources/js/components/ui`, build setup) started from
[laravel/react-starter-kit](https://github.com/laravel/react-starter-kit) at
commit `528c23be248f19a316048a1f8fbe3f74d6c73807`. The kit declares the MIT
licence in its `composer.json`; the repository has no separate licence file at
that commit. Laravel is © Taylor Otwell.

The UI components follow [shadcn/ui](https://ui.shadcn.com) (MIT) and use
[Radix UI](https://www.radix-ui.com) primitives (MIT).

## Fonts

Served from the app's own built assets through the Fontsource packages:

- **Public Sans** (`@fontsource-variable/public-sans`), © 2015 The Public Sans
  Project Authors, SIL Open Font License 1.1.
- **Bricolage Grotesque** (`@fontsource-variable/bricolage-grotesque`), © 2022
  The Bricolage Grotesque Project Authors, SIL Open Font License 1.1.
- **Newsreader** (`@fontsource-variable/newsreader`), © 2020 The Newsreader
  Project Authors, SIL Open Font License 1.1.

The licence texts ship in each package's `LICENSE` file. The fonts are used
unmodified.

## Development and test tools

Not part of the application or the built assets:

- **Playwright** (`@playwright/test`), Apache-2.0, for the browser tests.
- **axe-core** and **@axe-core/playwright**, MPL-2.0, for the accessibility
  scans, used unmodified.

## Installed dependencies

Packages are installed from Composer and npm, not copied into this repository.
Checked on 12 December 2026 from the lock files:

- **PHP (production):** 102 packages, all MIT, BSD-2-Clause, BSD-3-Clause or
  Apache-2.0. Two Nette packages are offered under BSD-3-Clause _or_ GPL;
  this project uses them under BSD-3-Clause.
- **npm (production tree):** mostly MIT, with ISC, Apache-2.0, BSD-3-Clause,
  0BSD, BlueOak-1.0.0 and MIT-or-CC0 (`type-fest`). `lightningcss` (MPL-2.0) is a build-time CSS tool
  used by Tailwind; it is not shipped in the built assets, and it is used
  unmodified.

To re-check: `composer licenses --no-dev` and the `license` fields in
`package-lock.json`.

## Book details in the demo data

Titles, authors, publishers, years and ISBNs in the demo seeder are published
bibliographic facts about real books. No cover images or text from the books
are included.
