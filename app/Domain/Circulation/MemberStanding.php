<?php

namespace App\Domain\Circulation;

use App\Domain\LibraryCalendar;
use App\Domain\Money;
use App\Domain\RuleViolation;
use App\Enums\HoldStatus;
use App\Models\Hold;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** What a member currently owes and holds, and whether that blocks new borrowing. */
final class MemberStanding
{
    public function __construct(private readonly LibraryCalendar $calendar) {}

    public function openLoans(User $member): int
    {
        return Loan::query()->open()->where('member_id', $member->id)->count();
    }

    public function overdueLoans(User $member): int
    {
        return Loan::query()->open()
            ->where('member_id', $member->id)
            ->where('due_on', '<', $this->calendar->today()->toDateString())
            ->count();
    }

    public function openHolds(User $member): int
    {
        return Hold::query()->open()->where('member_id', $member->id)->count();
    }

    public function outstandingFinesMinor(User $member): int
    {
        return (int) DB::table('fines')
            ->where('fines.member_id', $member->id)
            ->selectRaw('coalesce(sum(fines.amount_minor - coalesce((
                SELECT sum(s.amount_minor) FROM fine_settlements s WHERE s.fine_id = fines.id), 0)), 0) AS outstanding')
            ->value('outstanding');
    }

    public function assertActiveMember(User $member): void
    {
        if (! $member->isMember()) {
            throw new RuleViolation('not_a_member', 'Only member accounts can borrow or place holds.');
        }
        if (! $member->isActive()) {
            throw new RuleViolation('account_suspended', "{$member->name}'s account is suspended.");
        }
    }

    /**
     * Reasons the member may not take another item. Each one can be overridden
     * by staff with a written reason; an inactive account cannot.
     *
     * @return list<RuleViolation>
     */
    public function borrowingBlocks(User $member, bool $countingNewLoan = true): array
    {
        $type = $member->memberType;
        $blocks = [];

        if ($countingNewLoan && $this->openLoans($member) >= $type->max_loans) {
            $blocks[] = new RuleViolation('loan_limit',
                "{$member->name} already has {$type->max_loans} items, the limit for {$type->name} members.", true);
        }

        $overdue = $this->overdueLoans($member);
        if ($overdue > 0) {
            $blocks[] = new RuleViolation('overdue_items',
                "{$member->name} has {$overdue} overdue ".($overdue === 1 ? 'item' : 'items').' to return first.', true);
        }

        $owed = $this->outstandingFinesMinor($member);
        if ($owed > 0 && $owed >= $type->block_threshold_minor) {
            $blocks[] = new RuleViolation('fines_owed',
                "{$member->name} owes ".Money::format($owed).' in fines, at or above the '.Money::format($type->block_threshold_minor).' limit.', true);
        }

        return $blocks;
    }

    public function hasWaitingHolds(int $titleId, ?int $exceptMemberId = null): bool
    {
        return Hold::query()
            ->where('title_id', $titleId)
            ->where('status', HoldStatus::Waiting)
            ->when($exceptMemberId, fn ($q) => $q->where('member_id', '<>', $exceptMemberId))
            ->exists();
    }
}
