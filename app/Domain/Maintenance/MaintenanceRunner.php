<?php

namespace App\Domain\Maintenance;

use App\Domain\Circulation\HoldService;
use App\Domain\LibraryCalendar;
use App\Domain\Notices;
use App\Enums\NoticeKind;
use App\Models\Loan;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Time-based upkeep: expire uncollected holds and remind members about due
 * and overdue items. Safe to run at any moment and any number of times; an
 * advisory lock keeps two runs from overlapping and notice keys stop
 * duplicates. On free hosting the app sleeps and cron does not fire, so the
 * first request after a stale period also triggers a run (see ADR 0004).
 */
final class MaintenanceRunner
{
    private const LOCK_KEY = 7_311_204;

    private const TASK = 'circulation';

    public function __construct(
        private readonly HoldService $holds,
        private readonly LibraryCalendar $calendar,
        private readonly Notices $notices,
    ) {}

    public function isStale(): bool
    {
        $last = DB::table('maintenance_runs')->where('task', self::TASK)->value('last_run_at');
        $minutes = (int) config('library.maintenance_interval_minutes', 60);

        return $last === null || CarbonImmutable::parse($last)->lt(CarbonImmutable::now()->subMinutes($minutes));
    }

    /** @return array{expired_holds: int, due_soon: int, overdue: int}|null null when another run holds the lock */
    public function run(): ?array
    {
        if (! DB::selectOne('SELECT pg_try_advisory_lock(?) AS ok', [self::LOCK_KEY])->ok) {
            return null;
        }

        try {
            $now = CarbonImmutable::now();
            $result = [
                'expired_holds' => $this->holds->expireOverdueHolds($now),
                'due_soon' => $this->remindDueSoon(),
                'overdue' => $this->remindOverdue(),
            ];
            DB::table('maintenance_runs')->upsert(
                [['task' => self::TASK, 'last_run_at' => $now]], ['task'], ['last_run_at']);

            return $result;
        } finally {
            DB::selectOne('SELECT pg_advisory_unlock(?)', [self::LOCK_KEY]);
        }
    }

    private function remindDueSoon(): int
    {
        $today = $this->calendar->today();
        $sent = 0;
        Loan::query()->open()->with('copy.title')
            ->whereBetween('due_on', [$today->toDateString(), $today->addDays((int) config('library.due_soon_days'))->toDateString()])
            ->chunkById(200, function ($loans) use (&$sent) {
                foreach ($loans as $loan) {
                    $when = $loan->due_on->format('l j F');
                    $sent += (int) $this->notices->send($loan->member_id, NoticeKind::DueSoon,
                        "\"{$loan->copy->title->title}\" is due back on {$when}.",
                        "due_soon:{$loan->id}:{$loan->due_on->toDateString()}");
                }
            });

        return $sent;
    }

    private function remindOverdue(): int
    {
        $today = $this->calendar->today();
        $sent = 0;
        Loan::query()->open()->with('copy.title')
            ->where('due_on', '<', $today->toDateString())
            ->chunkById(200, function ($loans) use (&$sent) {
                foreach ($loans as $loan) {
                    $sent += (int) $this->notices->send($loan->member_id, NoticeKind::Overdue,
                        "\"{$loan->copy->title->title}\" was due on {$loan->due_on->format('j F')}. Please return it; a fine builds up for each late day.",
                        "overdue:{$loan->id}:{$loan->due_on->toDateString()}");
                }
            });

        return $sent;
    }
}
