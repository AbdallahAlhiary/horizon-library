<?php

namespace App\Domain\Reports;

use App\Domain\LibraryCalendar;
use App\Enums\HoldStatus;
use App\Models\Hold;
use App\Models\Loan;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The figures behind the staff overview.
 *
 * Every number is counted from the loans, holds, copies and fines themselves
 * when the page is opened; nothing is stored or estimated. Days and hours are
 * the library's local ones, so a loan made at 00:30 in Amman lands on the day
 * the desk would call it.
 */
final class LibraryOverview
{
    /** How far back the history charts reach. */
    public const DAYS = 90;

    public function __construct(private readonly LibraryCalendar $calendar) {}

    /** @return array<string, int> */
    public function today(): array
    {
        $today = $this->calendar->today()->toDateString();
        $loans = DB::table('loans')->whereNull('returned_at')
            ->selectRaw('count(*) as open, count(*) filter (where due_on = ?) as due_today, count(*) filter (where due_on < ?) as overdue', [$today, $today])
            ->first();

        return [
            'open_loans' => (int) $loans->open,
            'due_today' => (int) $loans->due_today,
            'overdue' => (int) $loans->overdue,
            'hold_shelf' => Hold::query()->where('status', HoldStatus::Ready)->count(),
            'waiting' => Hold::query()->where('status', HoldStatus::Waiting)->count(),
        ];
    }

    /**
     * Every item out, by the day it is due back.
     *
     * @return list<array<string, mixed>>
     */
    public function dueBack(): array
    {
        $waiting = Hold::query()->where('status', HoldStatus::Waiting)
            ->selectRaw('title_id, count(*) as waiting')->groupBy('title_id')->pluck('waiting', 'title_id');

        return array_values(Loan::query()->open()->with(['copy.title', 'member'])->orderBy('due_on')->orderBy('id')->get()
            ->map(fn (Loan $loan) => [
                'id' => $loan->id,
                'title' => $loan->copy->title->title,
                'title_id' => $loan->copy->title_id,
                'barcode' => $loan->copy->barcode,
                'member' => ['id' => $loan->member_id, 'name' => $loan->member->name],
                'due_on' => $loan->due_on->toDateString(),
                'waiting' => (int) ($waiting[$loan->copy->title_id] ?? 0),
            ])->all());
    }

    /**
     * Items lent and returned on each of the last DAYS days, quiet days included.
     *
     * @return list<array{day: string, lent: int, returned: int}>
     */
    public function flow(): array
    {
        $lent = $this->perDay('loaned_at');
        $returned = $this->perDay('returned_at');
        $first = $this->firstDay();

        return array_map(function (int $i) use ($first, $lent, $returned) {
            $day = $first->addDays($i)->toDateString();

            return ['day' => $day, 'lent' => (int) ($lent[$day] ?? 0), 'returned' => (int) ($returned[$day] ?? 0)];
        }, range(0, self::DAYS - 1));
    }

    /**
     * Lends and returns by weekday (1 = Monday) and hour, for planning cover.
     *
     * @return list<array{weekday: int, hour: int, count: int}>
     */
    public function rhythm(): array
    {
        $zone = $this->calendar->timezone();
        $since = $this->firstDay()->utc();
        $moments = DB::table('loans')->where('loaned_at', '>=', $since)->selectRaw('loaned_at as at')
            ->unionAll(DB::table('loans')->where('returned_at', '>=', $since)->selectRaw('returned_at as at'));

        return array_values(DB::query()->fromSub($moments, 'moments')
            ->selectRaw('extract(isodow from at at time zone ?)::int as weekday, extract(hour from at at time zone ?)::int as hour, count(*) as count', [$zone, $zone])
            ->groupByRaw('1, 2')->orderByRaw('1, 2')->get()
            ->map(fn (object $r) => ['weekday' => (int) $r->weekday, 'hour' => (int) $r->hour, 'count' => (int) $r->count])->all());
    }

    /**
     * How returns in the period came back.
     *
     * @return array{on_time: int, late: int}
     */
    public function punctuality(): array
    {
        $row = DB::table('loans')->where('returned_at', '>=', $this->firstDay()->utc())
            ->selectRaw('count(*) filter (where (returned_at at time zone ?)::date <= due_on) as on_time, count(*) as total', [$this->calendar->timezone()])
            ->first();

        return ['on_time' => (int) $row->on_time, 'late' => (int) $row->total - (int) $row->on_time];
    }

    /**
     * Copies by where they are now.
     *
     * @return array<string, int>
     */
    public function copies(): array
    {
        return DB::table('copies')->where('status', '<>', 'withdrawn')
            ->selectRaw('status, count(*) as count')->groupBy('status')->pluck('count', 'status')
            ->map(fn ($n) => (int) $n)->all();
    }

    /**
     * The most borrowed titles in the period.
     *
     * @return list<array<string, mixed>>
     */
    public function popular(int $limit = 8): array
    {
        return array_values($this->loansInPeriod()
            ->join('titles', 'titles.id', '=', 'copies.title_id')
            ->selectRaw("titles.id, titles.title, count(*) as loans,
                (select count(*) from copies c where c.title_id = titles.id and c.status not in ('withdrawn', 'lost')) as copies,
                (select count(*) from holds h where h.title_id = titles.id and h.status = 'waiting') as waiting")
            ->groupBy('titles.id', 'titles.title')->orderByDesc('loans')->orderBy('titles.title')->limit($limit)->get()
            ->map(fn (object $r) => [
                'id' => (int) $r->id, 'title' => $r->title, 'loans' => (int) $r->loans,
                'copies' => (int) $r->copies, 'waiting' => (int) $r->waiting,
            ])->all());
    }

    /**
     * Loans by subject in the period. A title with two subjects counts in both.
     *
     * @return list<array{id: int, name: string, loans: int}>
     */
    public function subjects(int $limit = 8): array
    {
        return array_values($this->loansInPeriod()
            ->join('subject_title', 'subject_title.title_id', '=', 'copies.title_id')
            ->join('subjects', 'subjects.id', '=', 'subject_title.subject_id')
            ->selectRaw('subjects.id, subjects.name, count(*) as loans')
            ->groupBy('subjects.id', 'subjects.name')->orderByDesc('loans')->orderBy('subjects.name')->limit($limit)->get()
            ->map(fn (object $r) => ['id' => (int) $r->id, 'name' => $r->name, 'loans' => (int) $r->loans])->all());
    }

    /**
     * What became of the fines charged in the period, in minor units.
     *
     * @return array{charged: int, paid: int, waived: int, outstanding: int}
     */
    public function fines(): array
    {
        $since = $this->firstDay()->utc();
        $charged = (int) DB::table('fines')->where('assessed_at', '>=', $since)->sum('amount_minor');
        $settled = DB::table('fine_settlements')->join('fines', 'fines.id', '=', 'fine_settlements.fine_id')
            ->where('fines.assessed_at', '>=', $since)
            ->selectRaw('fine_settlements.kind, sum(fine_settlements.amount_minor) as amount')
            ->groupBy('fine_settlements.kind')->pluck('amount', 'kind');
        $paid = (int) ($settled['payment'] ?? 0);
        $waived = (int) ($settled['waiver'] ?? 0);

        return ['charged' => $charged, 'paid' => $paid, 'waived' => $waived, 'outstanding' => $charged - $paid - $waived];
    }

    private function firstDay(): CarbonImmutable
    {
        return $this->calendar->today()->subDays(self::DAYS - 1);
    }

    private function loansInPeriod(): Builder
    {
        return DB::table('loans')->join('copies', 'copies.id', '=', 'loans.copy_id')
            ->where('loans.loaned_at', '>=', $this->firstDay()->utc());
    }

    /**
     * @param  'loaned_at'|'returned_at'  $column
     * @return Collection<array-key, mixed>
     */
    private function perDay(string $column): Collection
    {
        return DB::table('loans')->where($column, '>=', $this->firstDay()->utc())
            ->selectRaw("({$column} at time zone ?)::date::text as day, count(*) as count", [$this->calendar->timezone()])
            ->groupByRaw('1')->pluck('count', 'day');
    }
}
