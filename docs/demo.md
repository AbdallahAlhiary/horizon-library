# The public demo

The demo lets anyone sign in as a member, a librarian or an administrator and
use the whole system. It runs with `DEMO_MODE=true`.

## Accounts and password

| Role          | Email                    |
| ------------- | ------------------------ |
| Administrator | `admin@horizon.test`     |
| Librarian     | `librarian@horizon.test` |
| Member        | `member@horizon.test`    |

All three use the password in `DEMO_PASSWORD`, which is set on the host and is
never committed. With `DEMO_SHOW_ACCOUNTS=true` the welcome and sign-in pages offer the
accounts and the password, with a button that fills them in. Locally, without
`DEMO_PASSWORD`, the seeder uses `password`; in production it refuses to seed
without one.

## What visitors cannot do

- Change a demo account's name, email or password, turn on two-factor
  authentication, suspend it, reset its password or change its role. The
  refusal says why. This holds for every user, the demo administrator
  included, so no visitor can lock the next one out.
- Lock a demo account by failing to sign in. The shared accounts keep only the
  per-machine limit (five attempts a minute), not the hourly per-account one.
- Make more than 60 changes a minute from one account.
- See another visitor's IP address or a mistyped email in the audit log; the
  demo does not record them.

Everything else works as it would for real staff, including lending, returns,
payments, waivers, lending rules and creating accounts, because that is what
the demo is for.

## Data

- People, cards and loans are fictional. Books are real titles with their
  published details; there are no cover images or book text.
- Forms that take personal details (registering a member, adding staff) say
  that the site is public and that entries are erased at the daily reset.
- The demo is rebuilt from the seeder when it is older than `DEMO_RESET_HOURS`
  (24 by default). The check runs when the container starts, which on a free
  host means after a sleep, so the data a visitor sees is never more than a day
  old plus however long the site has been awake.

To reset the demo before then (for example after a visitor has left it in a
confusing state), set `DEMO_RESET_TOKEN` on the host to a value it has not had
before, such as today's date and time. Changing an environment variable
restarts the service on Render, and the next start rebuilds the demo once; the
same value never resets it again.

## A reset cannot touch other data

`php artisan demo:prepare` runs on every start and decides what to do:

| Database state                                                  | Result                        |
| --------------------------------------------------------------- | ----------------------------- |
| `DEMO_MODE` off                                                 | Nothing.                      |
| No users at all                                                 | Seeds the demo.               |
| Has the `demo.seeded` marker and all three demo accounts, fresh | Nothing.                      |
| Same, older than `DEMO_RESET_HOURS`                             | Rebuilds the demo.            |
| Same, with a `DEMO_RESET_TOKEN` value not seen before           | Rebuilds the demo once.       |
| Anything else (real data, a marker missing, an account missing) | Refuses, and the start stops. |

So a demo container pointed at the wrong database by mistake fails to start
rather than erasing it. The rebuild runs as the schema owner, and the app role
could not drop tables even if asked. `DemoPrepareTest` and the image smoke test
check each row of this table.
