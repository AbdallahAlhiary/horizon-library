# Circulation rules

Rules come from the member's type. The demo has two:

|                        | Adult          | Student        |
| ---------------------- | -------------- | -------------- |
| Loan period            | 21 days        | 14 days        |
| Items at once          | 6              | 8              |
| Renewals per item      | 2              | 3              |
| Open holds             | 5              | 5              |
| Pickup window          | 3 days         | 3 days         |
| Fine per late day      | JOD 0.250      | JOD 0.100      |
| Fine cap per item      | JOD 5.000      | JOD 2.000      |
| Borrowing blocked from | JOD 3.000 owed | JOD 2.000 owed |

Amounts are stored in fils (1 JOD = 1,000 fils).

## Borrowing

A copy can be lent when it is on the open shelf with nobody waiting for the
title, or when it is on the hold shelf for this member (the loan then fulfils
their hold). Copies in repair, lost or withdrawn cannot be lent.

The loan is refused when the member:

| Reason                                  | Can staff override? |
| --------------------------------------- | ------------------- |
| is not a member, or is suspended        | No                  |
| already has the maximum number of items | Yes, with a reason  |
| has any overdue item                    | Yes, with a reason  |
| owes fines at or above their threshold  | Yes, with a reason  |

An override needs at least five characters of explanation. It is stored on the
loan and in the audit log with the rules it overrode.

The due date is today plus the loan period in library time, moved forward past
any closure days. The fine rate and cap are copied onto the loan.

## Renewing

Members renew their own items; staff can renew anyone's. Refused when the item
is overdue, at its renewal limit, someone is waiting for the title, the member
is blocked, or renewing today would not move the due date later. A renewal
gives a fresh loan period from today.

## Returning

The return time is the server's clock. Days late are counted in library time
(an item due on the 23rd and returned at 00:30 on the 24th is one day late).
Days the library was closed are not counted, since nothing could be returned
on them. The fine is days late times the loan's rate, never more than the loan's cap.
The member gets a notice.

The copy then goes to the first waiting member whose account is active, or
back to the open shelf.

## Holds

- Placed only when no copy is on the shelf and at least one copy is in
  circulation (on loan, on the hold shelf or in repair).
- Refused if the member already has the title on loan, already holds it, or is
  at their hold limit.
- Served strictly first come, first served. Suspended members are skipped but
  keep their place.
- A ready hold waits until closing time (23:59 library time) on the last pickup
  day. Then it expires, the member is told, and the copy goes to the next
  member.
- Cancelling a ready hold passes the copy on in the same way.
- New copies, and copies coming back from repair, serve the queue before the
  open shelf.
- If the last copy that could serve the queue is marked lost or withdrawn, or
  moved to another title, the waiting holds are cancelled and each member is
  told why.

## Fines

Librarians record payments. Only administrators can waive an amount, and every
waiver needs a written reason (at least five characters), kept with the waiver
and in the audit log. No payment or waiver can exceed what is outstanding, and
none can be edited or deleted afterwards.

## Copies

Staff can set a copy to available, in repair, lost or withdrawn, but not while
it is on loan or on the hold shelf. A copy in circulation cannot be moved to
another title.

## Accounts

There is no public sign-up. Librarians register and suspend members.
Administrators also create staff, switch staff between librarian and
administrator, and suspend staff. The last active administrator cannot be
suspended or demoted. Suspension signs the person out everywhere.

## Reminders

Each hour (and on wake-up, see ADR 0004) members get a notice when an item is
due within two days and when it becomes overdue. Each notice is sent once.
