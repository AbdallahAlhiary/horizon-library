<?php

namespace App\Domain;

use App\Models\LibraryClosure;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Business dates in the library's own time zone.
 *
 * Due dates and pickup deadlines never fall on a day the library is closed:
 * they move forward to the next open day. Days the library was closed are
 * not counted as days late, since nothing could be returned on them.
 */
final class LibraryCalendar
{
    public function timezone(): string
    {
        return (string) config('library.timezone');
    }

    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now($this->timezone())->startOfDay();
    }

    public function localDate(DateTimeInterface $moment): CarbonImmutable
    {
        return CarbonImmutable::instance($moment)->setTimezone($this->timezone())->startOfDay();
    }

    /** The first open day on or after the given date. */
    public function nextOpenDay(CarbonImmutable $date): CarbonImmutable
    {
        $date = $date->startOfDay();
        $closed = LibraryClosure::query()
            ->where('closed_on', '>=', $date->toDateString())
            ->where('closed_on', '<=', $date->addDays(60)->toDateString())
            ->pluck('closed_on')
            ->map(fn ($d) => (string) $d)
            ->flip();

        for ($i = 0; $i < 60 && $closed->has($date->toDateString()); $i++) {
            $date = $date->addDay();
        }

        return $date;
    }

    public function dueDate(int $loanDays): CarbonImmutable
    {
        return $this->nextOpenDay($this->today()->addDays($loanDays));
    }

    /** Pickup deadline: closing time (end of day) of the last pickup day, as a UTC instant. */
    public function pickupDeadline(int $pickupDays): CarbonImmutable
    {
        return $this->nextOpenDay($this->today()->addDays($pickupDays))->endOfDay()->utc();
    }

    /** Whole open days late if the item comes back at the given moment (0 when on time). */
    public function daysOverdue(DateTimeInterface $dueOn, DateTimeInterface $at): int
    {
        $due = CarbonImmutable::parse(CarbonImmutable::instance($dueOn)->toDateString(), $this->timezone());
        $returned = $this->localDate($at);

        $days = (int) $due->diffInDays($returned, false);
        if ($days <= 0) {
            return 0;
        }

        $closed = LibraryClosure::query()
            ->where('closed_on', '>', $due->toDateString())
            ->where('closed_on', '<=', $returned->toDateString())
            ->count();

        return max(0, $days - $closed);
    }

    public function isOverdue(DateTimeInterface $dueOn): bool
    {
        return $this->daysOverdue($dueOn, CarbonImmutable::now()) > 0;
    }
}
