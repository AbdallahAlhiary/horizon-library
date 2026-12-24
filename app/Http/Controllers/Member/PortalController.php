<?php

namespace App\Http\Controllers\Member;

use App\Domain\Circulation\CirculationService;
use App\Domain\Circulation\MemberStanding;
use App\Domain\LibraryCalendar;
use App\Domain\RuleViolation;
use App\Enums\HoldStatus;
use App\Http\Controllers\Controller;
use App\Http\Presenters\Present;
use App\Models\Fine;
use App\Models\Hold;
use App\Models\Loan;
use App\Models\Notice;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PortalController extends Controller
{
    public function index(Request $request, MemberStanding $standing, LibraryCalendar $calendar, CirculationService $circulation): Response
    {
        $member = $request->user()->load('memberType');

        $loans = Loan::query()->open()->where('member_id', $member->id)
            ->with(['copy.title.authors', 'member.memberType'])->orderBy('due_on')->get();

        return Inertia::render('portal/index', [
            'member' => Present::memberSummary($member),
            'standing' => Present::standing($member, $standing),
            'rules' => [
                'loan_days' => $member->memberType?->loan_days,
                'max_renewals' => $member->memberType?->max_renewals,
                'hold_pickup_days' => $member->memberType?->hold_pickup_days,
                'fine_per_day_minor' => $member->memberType?->fine_per_day_minor,
                'fine_cap_minor' => $member->memberType?->fine_cap_minor,
            ],
            'loans' => $loans->map(fn (Loan $loan) => [
                ...Present::loan($loan, $calendar),
                'renew_refusal' => self::toTheMember($circulation->whyNotRenewable($loan)),
            ])->all(),
            'holds' => Hold::query()->open()->where('member_id', $member->id)
                ->with(['title.authors', 'member', 'copy'])
                ->orderByRaw("status = 'ready' desc")->orderBy('placed_at')->get()
                ->map(fn (Hold $h) => Present::hold($h))->all(),
            'fines' => Fine::query()->where('member_id', $member->id)
                ->with(['loan.copy.title', 'settlements.recorder'])->latest('assessed_at')->limit(20)->get()
                ->map(fn (Fine $f) => Present::fine($f))->all(),
            'history' => Loan::query()->where('member_id', $member->id)->whereNotNull('returned_at')
                ->with(['copy.title.authors'])->latest('returned_at')->limit(10)->get()
                ->map(fn (Loan $l) => Present::loan($l, $calendar))->all(),
            'notices' => Notice::query()->where('user_id', $member->id)->latest()->limit(15)->get()
                ->map(fn (Notice $n) => Present::notice($n))->all(),
            'closedHolds' => Hold::query()->where('member_id', $member->id)
                ->whereIn('status', [HoldStatus::Expired, HoldStatus::Cancelled])
                ->where('closed_at', '>=', now()->subDays(30))
                ->with(['title.authors', 'member', 'copy'])->latest('closed_at')->limit(5)->get()
                ->map(fn (Hold $h) => Present::hold($h))->all(),
        ]);
    }

    /** Refusals are written for the desk; about the member themselves, say it to them. */
    private static function toTheMember(?RuleViolation $refusal): ?string
    {
        return match ($refusal?->reason) {
            'overdue_items' => 'Bring back what is overdue first, then this can be renewed.',
            'fines_owed' => 'Settle your late fees at the desk first, then this can be renewed.',
            default => $refusal?->getMessage(),
        };
    }
}
