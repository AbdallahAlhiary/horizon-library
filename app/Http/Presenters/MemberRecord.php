<?php

namespace App\Http\Presenters;

use App\Domain\Circulation\CirculationService;
use App\Domain\Circulation\MemberStanding;
use App\Domain\LibraryCalendar;
use App\Enums\Role;
use App\Models\Fine;
use App\Models\Hold;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Everything the desk and the member page show about one member. */
final class MemberRecord
{
    public function __construct(
        private readonly MemberStanding $standing,
        private readonly LibraryCalendar $calendar,
        private readonly CirculationService $circulation,
    ) {}

    /** @return array<string, mixed> */
    public function build(User $member): array
    {
        $member->loadMissing('memberType');

        return [
            ...Present::memberSummary($member),
            'standing' => Present::standing($member, $this->standing),
            'loans' => Loan::query()->open()->where('member_id', $member->id)
                ->with(['copy.title.authors', 'member.memberType'])->orderBy('due_on')->get()
                ->map(fn (Loan $loan) => [
                    ...Present::loan($loan, $this->calendar),
                    'renew_refusal' => $this->circulation->whyNotRenewable($loan)?->getMessage(),
                ])->all(),
            'holds' => Hold::query()->open()->where('member_id', $member->id)
                ->with(['title.authors', 'member', 'copy'])
                ->orderByRaw("status = 'ready' desc")->orderBy('placed_at')->get()
                ->map(fn (Hold $h) => Present::hold($h))->all(),
            'fines' => Fine::query()->where('member_id', $member->id)
                ->with(['loan.copy.title', 'settlements.recorder'])->latest('assessed_at')->get()
                ->map(fn (Fine $f) => Present::fine($f))
                ->sortByDesc(fn (array $f) => $f['outstanding_minor'] > 0)->values()->all(),
        ];
    }

    /**
     * Members matching a name, email or card number.
     *
     * @return list<array<string, mixed>>
     */
    public static function search(string $terms, int $limit = 8): array
    {
        $terms = trim($terms);
        if ($terms === '') {
            return [];
        }
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($terms)).'%';

        return array_values(User::query()->where('role', Role::Member)->with('memberType')
            ->where(fn (Builder $q) => $q->whereRaw('lower(name) like ?', [$like])
                ->orWhereRaw('lower(email) like ?', [$like])
                ->orWhere('card_number', 'like', $like))
            ->orderBy('name')->limit($limit)->get()
            ->map(fn (User $u) => Present::memberSummary($u))->all());
    }
}
