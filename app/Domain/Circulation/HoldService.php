<?php

namespace App\Domain\Circulation;

use App\Domain\AuditLog;
use App\Domain\Guard;
use App\Domain\LibraryCalendar;
use App\Domain\Notices;
use App\Domain\RuleViolation;
use App\Domain\Transactions;
use App\Enums\AccountStatus;
use App\Enums\CopyStatus;
use App\Enums\HoldStatus;
use App\Enums\NoticeKind;
use App\Models\Copy;
use App\Models\Hold;
use App\Models\Loan;
use App\Models\Title;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;

/**
 * The holds queue. Holds on a title are served strictly in the order they
 * were placed. A returned copy goes to the hold shelf for the first waiting
 * member whose account is active; nobody else can borrow it while it waits
 * there. Every change to a title's queue locks the title row first, so two
 * desks cannot hand the same copy to two people.
 *
 * Lock order everywhere: titles, then copies, then users, then holds/loans.
 */
final class HoldService
{
    public function __construct(
        private readonly MemberStanding $standing,
        private readonly LibraryCalendar $calendar,
        private readonly Notices $notices,
        private readonly AuditLog $audit,
    ) {}

    public function place(User $actor, User $member, Title $title): Hold
    {
        Guard::selfOrStaff($actor, $member->id);

        try {
            return Transactions::run(function () use ($actor, $member, $title) {
                $title = Title::query()->lockForUpdate()->findOrFail($title->id);
                $member = User::query()->lockForUpdate()->with('memberType')->findOrFail($member->id);
                $this->standing->assertActiveMember($member);
                $type = $member->memberType;
                // Members read these messages about themselves; staff read them about someone else.
                [$who, $has] = $actor->is($member) ? ['You', 'have'] : [$member->name, 'has'];

                $statuses = $title->copies()->pluck('status');
                if ($statuses->contains(CopyStatus::Available)) {
                    throw new RuleViolation('copy_available', 'A copy is on the shelf now, so it can be borrowed straight away.');
                }
                $holdable = [CopyStatus::OnLoan, CopyStatus::OnHoldShelf, CopyStatus::InRepair];
                if (! $statuses->contains(fn (CopyStatus $s) => in_array($s, $holdable, true))) {
                    throw new RuleViolation('not_holdable', 'No copy of this title is in circulation, so it cannot be reserved.');
                }

                $borrowing = Loan::query()->open()
                    ->where('member_id', $member->id)
                    ->whereHas('copy', fn ($q) => $q->where('title_id', $title->id))
                    ->exists();
                if ($borrowing) {
                    throw new RuleViolation('already_borrowing', "{$who} already {$has} a copy of this title on loan.");
                }

                if (Hold::query()->open()->where('member_id', $member->id)->where('title_id', $title->id)->exists()) {
                    throw new RuleViolation('already_holding', "{$who} already {$has} a hold on this title.");
                }

                if ($this->standing->openHolds($member) >= $type->max_holds) {
                    throw new RuleViolation('hold_limit',
                        "{$who} {$has} reached the limit of {$type->max_holds} holds for {$type->name} members.");
                }

                $hold = Hold::query()->create([
                    'title_id' => $title->id,
                    'member_id' => $member->id,
                    'status' => HoldStatus::Waiting,
                    'placed_at' => now(),
                ]);
                $this->audit->record($actor, 'hold.placed', $hold, ['title_id' => $title->id, 'member_id' => $member->id]);

                return $hold;
            });
        } catch (QueryException $e) {
            if (Transactions::violates($e, 'holds_one_open_per_member_title')) {
                throw new RuleViolation('already_holding', "{$member->name} already has a hold on this title.");
            }
            throw $e;
        }
    }

    public function cancel(User $actor, Hold $hold): Hold
    {
        Guard::selfOrStaff($actor, $hold->member_id);

        return Transactions::run(function () use ($actor, $hold) {
            Title::query()->lockForUpdate()->findOrFail($hold->title_id);
            $hold = Hold::query()->lockForUpdate()->findOrFail($hold->id);
            if (! $hold->status->isOpen()) {
                throw new RuleViolation('hold_closed', 'This hold is no longer open.');
            }

            $copy = $hold->copy_id ? Copy::query()->lockForUpdate()->findOrFail($hold->copy_id) : null;
            $hold->forceFill(['status' => HoldStatus::Cancelled, 'copy_id' => $copy?->id, 'closed_at' => now()])->save();
            $this->audit->record($actor, 'hold.cancelled', $hold, ['was_ready' => $copy !== null]);

            if ($copy !== null) {
                $this->shelveOrAssign($copy);
            }

            return $hold;
        });
    }

    /** Close ready holds whose pickup deadline has passed and pass their copies on. */
    public function expireOverdueHolds(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $due = Hold::query()
            ->where('status', HoldStatus::Ready)
            ->where('expires_at', '<', $now)
            ->orderBy('expires_at')
            ->get(['id']);

        $expired = 0;
        foreach ($due as $candidate) {
            $id = $candidate->id;
            $expired += Transactions::run(function () use ($id, $now) {
                $hold = Hold::query()->findOrFail($id);
                Title::query()->lockForUpdate()->findOrFail($hold->title_id);
                $copy = Copy::query()->lockForUpdate()->findOrFail($hold->copy_id);
                $hold = Hold::query()->lockForUpdate()->findOrFail($id);
                if ($hold->status !== HoldStatus::Ready || $hold->expires_at >= $now) {
                    return 0;
                }

                $hold->forceFill(['status' => HoldStatus::Expired, 'closed_at' => $now])->save();
                $this->notices->send($hold->member_id, NoticeKind::HoldExpired,
                    "Your hold on \"{$hold->title->title}\" was not collected in time and has been released.",
                    "hold_expired:{$hold->id}");
                $this->audit->record(null, 'hold.expired', $hold, ['copy_id' => $copy->id]);
                $this->shelveOrAssign($copy);

                return 1;
            });
        }

        return $expired;
    }

    /**
     * When the last copy of a title that could ever reach the hold shelf is
     * lost, withdrawn or moved away, the people still waiting would wait for
     * ever: cancel their holds and tell them. The caller must hold the title lock.
     */
    public function releaseIfUnservable(?User $actor, Title $title): int
    {
        $servable = [CopyStatus::Available, CopyStatus::OnLoan, CopyStatus::OnHoldShelf, CopyStatus::InRepair];
        if (Copy::query()->where('title_id', $title->id)->whereIn('status', $servable)->exists()) {
            return 0;
        }

        $waiting = Hold::query()
            ->where('title_id', $title->id)
            ->where('status', HoldStatus::Waiting)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
        foreach ($waiting as $hold) {
            $hold->forceFill(['status' => HoldStatus::Cancelled, 'closed_at' => now()])->save();
            $this->notices->send($hold->member_id, NoticeKind::HoldCancelled,
                "Your hold on \"{$title->title}\" has been cancelled: the library no longer has a copy it can lend.",
                "hold_cancelled:{$hold->id}");
            $this->audit->record($actor, 'hold.cancelled', $hold, ['reason' => 'no_copies']);
        }

        return $waiting->count();
    }

    /**
     * Give a copy that has just become free to the next member in the queue,
     * or put it back on the open shelf. The caller must hold locks on the
     * title and the copy.
     */
    public function shelveOrAssign(Copy $copy): ?Hold
    {
        $next = Hold::query()
            ->where('holds.title_id', $copy->title_id)
            ->where('holds.status', HoldStatus::Waiting)
            ->whereHas('member', fn ($q) => $q->where('status', AccountStatus::Active))
            ->orderBy('placed_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->first();

        if ($next === null) {
            $copy->forceFill(['status' => CopyStatus::Available])->save();

            return null;
        }

        $pickupDays = $next->member->memberType->hold_pickup_days;
        $next->forceFill([
            'status' => HoldStatus::Ready,
            'copy_id' => $copy->id,
            'ready_at' => now(),
            'expires_at' => $this->calendar->pickupDeadline($pickupDays),
        ])->save();
        $copy->forceFill(['status' => CopyStatus::OnHoldShelf])->save();

        $deadline = $next->expires_at->setTimezone($this->calendar->timezone())->format('l j F');
        $this->notices->send($next->member_id, NoticeKind::HoldReady,
            "\"{$copy->title->title}\" is waiting for you at the desk until closing on {$deadline}.",
            "hold_ready:{$next->id}");
        $this->audit->record(null, 'hold.ready', $next, ['copy_id' => $copy->id]);

        return $next;
    }
}
