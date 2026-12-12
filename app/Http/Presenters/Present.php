<?php

namespace App\Http\Presenters;

use App\Domain\Circulation\MemberStanding;
use App\Domain\LibraryCalendar;
use App\Domain\RuleViolation;
use App\Enums\CopyStatus;
use App\Enums\HoldStatus;
use App\Models\AuditEvent;
use App\Models\Copy;
use App\Models\Fine;
use App\Models\Hold;
use App\Models\Loan;
use App\Models\Notice;
use App\Models\Title;
use App\Models\User;
use DateTimeInterface;

/**
 * Turns models into the plain arrays the pages receive. Only fields a page
 * needs leave the server; nothing here exposes hashes, tokens or settings.
 */
final class Present
{
    public static function time(?DateTimeInterface $at): ?string
    {
        return $at?->format(DATE_ATOM);
    }

    /** @return array<string, mixed> */
    public static function titleSummary(Title $title): array
    {
        $copies = $title->relationLoaded('copies') ? $title->copies : $title->copies()->get();

        return [
            'id' => $title->id,
            'title' => $title->title,
            'subtitle' => $title->subtitle,
            'authors' => $title->authors->pluck('name')->all(),
            'published_year' => $title->published_year,
            'publisher' => $title->publisher,
            'call_number' => $title->call_number,
            'subjects' => $title->relationLoaded('subjects') ? $title->subjects->pluck('name')->all() : [],
            'availability' => self::availability($title, array_values($copies->map(fn (Copy $c) => $c->status)->all())),
        ];
    }

    /**
     * @param  list<CopyStatus>  $statuses
     * @return array<string, int|string>
     */
    public static function availability(Title $title, array $statuses): array
    {
        $count = fn (CopyStatus $s) => count(array_filter($statuses, fn ($x) => $x === $s));
        $available = $count(CopyStatus::Available);
        $circulating = $available + $count(CopyStatus::OnLoan) + $count(CopyStatus::OnHoldShelf) + $count(CopyStatus::InRepair);
        $waiting = $title->waiting_holds_count ?? $title->waitingHolds()->count();

        return [
            'state' => $available > 0 ? 'available' : ($circulating > 0 ? 'holdable' : 'unavailable'),
            'available' => $available,
            'total' => $circulating,
            'waiting' => (int) $waiting,
        ];
    }

    /** @return array<string, mixed> */
    public static function copy(Copy $copy, bool $staff): array
    {
        $data = [
            'id' => $copy->id,
            'barcode' => $copy->barcode,
            'location' => $copy->location,
            'status' => $copy->status->value,
            'status_label' => $copy->status->label(),
        ];
        if ($staff) {
            $loan = $copy->openLoan;
            $data['note'] = $copy->note;
            $data['due_on'] = $loan?->due_on->toDateString();
            $data['borrower'] = $loan ? ['id' => $loan->member_id, 'name' => $loan->member->name] : null;
        } elseif ($copy->status === CopyStatus::OnLoan) {
            $data['due_on'] = $copy->openLoan?->due_on->toDateString();
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public static function loan(Loan $loan, LibraryCalendar $calendar): array
    {
        $copy = $loan->copy;
        $open = $loan->isOpen();

        return [
            'id' => $loan->id,
            'title' => ['id' => $copy->title_id, 'title' => $copy->title->title, 'authors' => $copy->title->authors->pluck('name')->all()],
            'barcode' => $copy->barcode,
            'loaned_at' => self::time($loan->loaned_at),
            'due_on' => $loan->due_on->toDateString(),
            'returned_at' => self::time($loan->returned_at),
            'renewals' => $loan->renewals,
            'days_overdue' => $open ? $calendar->daysOverdue($loan->due_on, now()) : null,
            'accruing_minor' => $open
                ? min($calendar->daysOverdue($loan->due_on, now()) * $loan->fine_per_day_minor, $loan->fine_cap_minor)
                : null,
            'override_reason' => $loan->override_reason,
        ];
    }

    /** @return array<string, mixed> */
    public static function hold(Hold $hold): array
    {
        return [
            'id' => $hold->id,
            'status' => $hold->status->value,
            'title' => ['id' => $hold->title_id, 'title' => $hold->title->title, 'authors' => $hold->title->authors->pluck('name')->all()],
            'member' => ['id' => $hold->member_id, 'name' => $hold->member->name, 'card_number' => $hold->member->card_number],
            'placed_at' => self::time($hold->placed_at),
            'position' => $hold->status === HoldStatus::Waiting ? $hold->queuePosition() : null,
            'ready_at' => self::time($hold->ready_at),
            'expires_at' => self::time($hold->expires_at),
            'barcode' => $hold->status === HoldStatus::Ready ? $hold->copy?->barcode : null,
            'closed_at' => self::time($hold->closed_at),
        ];
    }

    /** @return array<string, mixed> */
    public static function fine(Fine $fine): array
    {
        $loan = $fine->loan;

        return [
            'id' => $fine->id,
            'amount_minor' => $fine->amount_minor,
            'outstanding_minor' => $fine->outstandingMinor(),
            'days_overdue' => $fine->days_overdue,
            'assessed_at' => self::time($fine->assessed_at),
            'title' => $loan->copy->title->title,
            'settlements' => $fine->settlements->map(fn ($s) => [
                'id' => $s->id,
                'kind' => $s->kind->value,
                'amount_minor' => $s->amount_minor,
                'note' => $s->note,
                'recorded_at' => self::time($s->recorded_at),
                'recorded_by' => $s->recorder?->name,
            ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    public static function notice(Notice $notice): array
    {
        return [
            'id' => $notice->id,
            'kind' => $notice->kind->value,
            'body' => $notice->body,
            'read' => $notice->read_at !== null,
            'created_at' => self::time($notice->created_at),
        ];
    }

    /** @return array<string, mixed> */
    public static function memberSummary(User $member): array
    {
        return [
            'id' => $member->id,
            'name' => $member->name,
            'email' => $member->email,
            'card_number' => $member->card_number,
            'status' => $member->status->value,
            'member_type' => $member->memberType?->name,
        ];
    }

    /** @return array<string, mixed> */
    public static function standing(User $member, MemberStanding $standing): array
    {
        $type = $member->memberType;

        return [
            'loans' => $standing->openLoans($member),
            'max_loans' => $type?->max_loans,
            'overdue' => $standing->overdueLoans($member),
            'holds' => $standing->openHolds($member),
            'max_holds' => $type?->max_holds,
            'owed_minor' => $standing->outstandingFinesMinor($member),
            'block_threshold_minor' => $type?->block_threshold_minor,
            'blocks' => $member->isMember() && $member->isActive()
                ? array_map(fn (RuleViolation $b) => ['reason' => $b->reason, 'message' => $b->getMessage()], $standing->borrowingBlocks($member))
                : [],
        ];
    }

    /** @return array<string, mixed> */
    public static function audit(AuditEvent $event): array
    {
        return [
            'id' => $event->id,
            'action' => $event->action,
            'actor' => $event->actor?->name,
            'subject_type' => $event->subject_type,
            'subject_id' => $event->subject_id,
            'details' => $event->details,
            'occurred_at' => self::time($event->occurred_at),
        ];
    }
}
