<?php

namespace App\Domain\Circulation;

use App\Domain\AuditLog;
use App\Domain\Guard;
use App\Domain\LibraryCalendar;
use App\Domain\Money;
use App\Domain\Notices;
use App\Domain\RuleViolation;
use App\Domain\Transactions;
use App\Enums\CopyStatus;
use App\Enums\HoldStatus;
use App\Enums\NoticeKind;
use App\Models\Copy;
use App\Models\Fine;
use App\Models\Hold;
use App\Models\Loan;
use App\Models\Title;
use App\Models\User;
use Illuminate\Database\QueryException;

/**
 * Checkout, renewal and check-in.
 *
 * Every rule is checked inside the transaction, after the rows it depends on
 * are locked, so two desks working at once see the same truth. Return times
 * are always the server's clock: staff cannot type a date that creates or
 * erases a fine.
 */
final class CirculationService
{
    public function __construct(
        private readonly MemberStanding $standing,
        private readonly HoldService $holds,
        private readonly LibraryCalendar $calendar,
        private readonly Notices $notices,
        private readonly AuditLog $audit,
    ) {}

    /**
     * Lend a copy to a member. Loan limits, overdue items and unpaid fines
     * block the loan unless staff give a reason for overriding them. A copy
     * on the hold shelf can only go to the member it is held for.
     */
    public function checkout(User $staff, User $member, string $barcode, ?string $overrideReason = null): Loan
    {
        Guard::staff($staff);
        $barcode = strtoupper(trim($barcode));
        $overrideReason = trim((string) $overrideReason) ?: null;

        try {
            return Transactions::run(function () use ($staff, $member, $barcode, $overrideReason) {
                $copy = $this->lockCopyByBarcode($barcode);
                $member = User::query()->lockForUpdate()->with('memberType')->findOrFail($member->id);
                $this->standing->assertActiveMember($member);

                $hold = $this->holdToFulfil($copy, $member);

                $blocks = $this->standing->borrowingBlocks($member);
                if ($blocks !== [] && $overrideReason === null) {
                    throw new RuleViolation($blocks[0]->reason,
                        implode(' ', array_map(fn (RuleViolation $b) => $b->getMessage(), $blocks)), true);
                }
                if ($blocks !== [] && mb_strlen($overrideReason) < 5) {
                    throw new RuleViolation('override_reason', 'Give a short reason (at least 5 characters) for the override.', true);
                }

                $type = $member->memberType;
                $loan = Loan::query()->create([
                    'copy_id' => $copy->id,
                    'member_id' => $member->id,
                    'issued_by' => $staff->id,
                    'loaned_at' => now(),
                    'due_on' => $this->calendar->dueDate($type->loan_days)->toDateString(),
                    'fine_per_day_minor' => $type->fine_per_day_minor,
                    'fine_cap_minor' => $type->fine_cap_minor,
                    'override_reason' => $blocks !== [] ? $overrideReason : null,
                ]);
                $copy->forceFill(['status' => CopyStatus::OnLoan])->save();

                if ($hold !== null) {
                    $hold->forceFill(['status' => HoldStatus::Fulfilled, 'loan_id' => $loan->id, 'closed_at' => now()])->save();
                }

                $this->audit->record($staff, 'loan.issued', $loan, array_filter([
                    'copy_id' => $copy->id,
                    'member_id' => $member->id,
                    'hold_id' => $hold?->id,
                    'overridden' => $blocks !== [] ? array_map(fn (RuleViolation $b) => $b->reason, $blocks) : null,
                    'override_reason' => $blocks !== [] ? $overrideReason : null,
                ]));

                return $loan;
            });
        } catch (QueryException $e) {
            if (Transactions::violates($e, 'loans_one_open_per_copy')) {
                throw new RuleViolation('already_on_loan', 'This copy is already on loan.');
            }
            throw $e;
        }
    }

    /**
     * Extend a loan by a fresh loan period. Not allowed when someone is
     * waiting for the title, when the item is overdue, when the renewal limit
     * is reached, or while the member is blocked.
     */
    public function renew(User $actor, Loan $loan): Loan
    {
        Guard::selfOrStaff($actor, $loan->member_id);

        return Transactions::run(function () use ($actor, $loan) {
            $copy = Copy::query()->findOrFail($loan->copy_id);
            Title::query()->lockForUpdate()->findOrFail($copy->title_id);
            Copy::query()->lockForUpdate()->findOrFail($copy->id);
            $member = User::query()->lockForUpdate()->with('memberType')->findOrFail($loan->member_id);
            $loan = Loan::query()->lockForUpdate()->findOrFail($loan->id);

            $this->standing->assertActiveMember($member);
            $refusal = $this->renewalRefusal($loan, $member, $copy);
            if ($refusal !== null) {
                throw $refusal;
            }
            $type = $member->memberType;
            $newDue = $this->calendar->dueDate($type->loan_days);

            $previous = $loan->due_on->toDateString();
            $loan->forceFill(['due_on' => $newDue->toDateString(), 'renewals' => $loan->renewals + 1])->save();
            $this->audit->record($actor, 'loan.renewed', $loan, ['from' => $previous, 'to' => $newDue->toDateString()]);

            return $loan;
        });
    }

    /**
     * Why a renewal would be refused right now, or null when it would go
     * through. Pages use this to explain a missing Renew button; renew()
     * checks the same rules again under locks.
     */
    public function whyNotRenewable(Loan $loan): ?RuleViolation
    {
        $loan->loadMissing(['copy', 'member.memberType']);

        return $this->renewalRefusal($loan, $loan->member, $loan->copy);
    }

    private function renewalRefusal(Loan $loan, User $member, Copy $copy): ?RuleViolation
    {
        if (! $loan->isOpen()) {
            return new RuleViolation('loan_closed', 'This item has already been returned.');
        }
        $type = $member->memberType;
        if ($this->calendar->isOverdue($loan->due_on)) {
            return new RuleViolation('overdue', 'Overdue items cannot be renewed. Please return it to the desk.');
        }
        if ($loan->renewals >= $type->max_renewals) {
            return new RuleViolation('renewal_limit', "This item has been renewed the maximum of {$type->max_renewals} times.");
        }
        if ($this->standing->hasWaitingHolds($copy->title_id)) {
            return new RuleViolation('holds_waiting', 'Another member is waiting for this title, so it cannot be renewed.');
        }
        $blocks = $this->standing->borrowingBlocks($member, countingNewLoan: false);
        if ($blocks !== []) {
            return new RuleViolation($blocks[0]->reason, implode(' ', array_map(fn ($b) => $b->getMessage(), $blocks)));
        }
        if ($this->calendar->dueDate($type->loan_days)->toDateString() <= $loan->due_on->toDateString()) {
            return new RuleViolation('renewal_too_early', 'Renewing today would not move the due date later.');
        }

        return null;
    }

    /**
     * Take a copy back. A late return is fined at the rate in force when the
     * item was borrowed, never more than that loan's cap. The copy then goes
     * to the next member in the queue, or back on the shelf.
     */
    public function checkin(User $staff, string $barcode): CheckinResult
    {
        Guard::staff($staff);
        $barcode = strtoupper(trim($barcode));

        return Transactions::run(function () use ($staff, $barcode) {
            $copy = $this->lockCopyByBarcode($barcode);
            $loan = Loan::query()->open()->where('copy_id', $copy->id)->lockForUpdate()->first();
            if ($loan === null) {
                throw new RuleViolation('not_on_loan', "Copy {$copy->barcode} is not on loan.");
            }
            User::query()->lockForUpdate()->findOrFail($loan->member_id);

            $now = now();
            $loan->forceFill(['returned_at' => $now, 'returned_by' => $staff->id])->save();

            $days = $this->calendar->daysOverdue($loan->due_on, $now);
            $amount = min($days * $loan->fine_per_day_minor, $loan->fine_cap_minor);
            $fine = null;
            if ($amount > 0) {
                $fine = Fine::query()->create([
                    'loan_id' => $loan->id,
                    'member_id' => $loan->member_id,
                    'amount_minor' => $amount,
                    'days_overdue' => $days,
                    'assessed_at' => $now,
                ]);
                $this->notices->send($loan->member_id, NoticeKind::FineAssessed,
                    "\"{$copy->title->title}\" came back {$days} ".($days === 1 ? 'day' : 'days').' late. A fine of '.Money::format($amount).' was added.',
                    "fine_assessed:{$fine->id}");
            }

            $readyFor = $this->holds->shelveOrAssign($copy);

            $this->audit->record($staff, 'loan.returned', $loan, array_filter([
                'copy_id' => $copy->id,
                'days_overdue' => $days ?: null,
                'fine_minor' => $fine?->amount_minor,
                'hold_ready' => $readyFor?->id,
            ]));

            return new CheckinResult($loan, $days, $fine, $readyFor);
        });
    }

    /** Lock a copy (and its title first, to keep the global lock order). */
    private function lockCopyByBarcode(string $barcode): Copy
    {
        $copy = Copy::query()->where('barcode', $barcode)->first();
        if ($copy === null) {
            throw new RuleViolation('unknown_copy', "No copy has the barcode {$barcode}.");
        }
        Title::query()->lockForUpdate()->findOrFail($copy->title_id);
        $locked = Copy::query()->lockForUpdate()->findOrFail($copy->id);
        if ($locked->title_id !== $copy->title_id) {
            // Moved to another title between the read and the lock. Rare; ask to retry.
            throw new RuleViolation('copy_changed', 'This copy was just changed by someone else. Please try again.');
        }

        return $locked;
    }

    /** Which hold, if any, this loan fulfils. Throws when the copy is not free for this member. */
    private function holdToFulfil(Copy $copy, User $member): ?Hold
    {
        switch ($copy->status) {
            case CopyStatus::OnHoldShelf:
                $hold = Hold::query()->where('copy_id', $copy->id)->where('status', HoldStatus::Ready)->lockForUpdate()->firstOrFail();
                if ($hold->member_id !== $member->id) {
                    throw new RuleViolation('held_for_another', 'This copy is on the hold shelf for another member.');
                }

                return $hold;

            case CopyStatus::Available:
                if ($this->standing->hasWaitingHolds($copy->title_id)) {
                    // Should not happen: a copy that becomes free goes to the queue first.
                    throw new RuleViolation('queue_waiting', 'Members are waiting for this title. Check the copy in so it goes to the next in line.');
                }

                return null;

            case CopyStatus::OnLoan:
                throw new RuleViolation('already_on_loan', 'This copy is already on loan.');
            default:
                throw new RuleViolation('not_loanable', "This copy is marked {$copy->status->label()} and cannot be lent.");
        }
    }
}
