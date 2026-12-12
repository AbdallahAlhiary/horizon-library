<?php

namespace App\Domain\Rules;

use App\Domain\AuditLog;
use App\Domain\Guard;
use App\Domain\LibraryCalendar;
use App\Domain\RuleViolation;
use App\Domain\Transactions;
use App\Models\LibraryClosure;
use App\Models\MemberType;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Lending rules and closed days, which only administrators change. New
 * values apply to loans and holds made from now on: a loan keeps the due
 * date, fine rate and cap it was issued with.
 */
final class LibraryRules
{
    public const EDITABLE = [
        'loan_days', 'max_loans', 'max_renewals', 'max_holds', 'hold_pickup_days',
        'fine_per_day_minor', 'fine_cap_minor', 'block_threshold_minor',
    ];

    public function __construct(
        private readonly AuditLog $audit,
        private readonly LibraryCalendar $calendar,
    ) {}

    /** @param  array<string, int>  $values */
    public function updateMemberType(User $admin, MemberType $type, array $values): MemberType
    {
        Guard::admin($admin);

        return Transactions::run(function () use ($admin, $type, $values) {
            $type = MemberType::query()->lockForUpdate()->findOrFail($type->id);
            $before = $type->only(self::EDITABLE);
            $type->fill(array_intersect_key($values, array_flip(self::EDITABLE)));
            $changes = [];
            foreach ($type->getDirty() as $field => $value) {
                $changes[$field] = ['from' => $before[$field], 'to' => (int) $value];
            }
            if ($changes === []) {
                return $type;
            }
            $type->save();
            $this->audit->record($admin, 'rules.updated', $type, ['changes' => $changes]);

            return $type;
        });
    }

    public function addClosure(User $admin, CarbonImmutable $date, string $reason): LibraryClosure
    {
        Guard::admin($admin);
        $reason = trim($reason);
        if ($date->lt($this->calendar->today())) {
            throw new RuleViolation('closure_in_past', 'A closure must be today or later.');
        }
        if (LibraryClosure::query()->whereKey($date->toDateString())->exists()) {
            throw new RuleViolation('closure_exists', 'The library is already closed on '.$date->format('j F Y').'.');
        }

        return Transactions::run(function () use ($admin, $date, $reason) {
            $closure = LibraryClosure::query()->create(['closed_on' => $date->toDateString(), 'reason' => $reason]);
            $this->audit->write($admin->id, 'closure.added', 'library_closures', null, ['date' => $date->toDateString(), 'reason' => $reason]);

            return $closure;
        });
    }

    public function removeClosure(User $admin, CarbonImmutable $date): void
    {
        Guard::admin($admin);
        if ($date->lt($this->calendar->today())) {
            throw new RuleViolation('closure_in_past', 'Past closures stay on record because late fees were counted with them.');
        }

        Transactions::run(function () use ($admin, $date) {
            $deleted = LibraryClosure::query()->whereKey($date->toDateString())->delete();
            if ($deleted === 0) {
                throw new RuleViolation('closure_missing', 'The library is not closed on that day.');
            }
            $this->audit->write($admin->id, 'closure.removed', 'library_closures', null, ['date' => $date->toDateString()]);
        });
    }
}
