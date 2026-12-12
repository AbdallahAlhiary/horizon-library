<?php

namespace App\Http\Controllers\Staff;

use App\Domain\Circulation\CirculationService;
use App\Domain\LibraryCalendar;
use App\Domain\Money;
use App\Enums\HoldStatus;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Presenters\MemberRecord;
use App\Models\Hold;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The circulation desk: find a member, lend and take back items. */
class DeskController extends Controller
{
    public function index(Request $request, MemberRecord $records, LibraryCalendar $calendar): Response
    {
        $input = $request->validate([
            'member' => ['nullable', 'integer'],
            'find' => ['nullable', 'string', 'max:120'],
        ]);

        $find = trim($input['find'] ?? '');
        $member = null;
        if (isset($input['member'])) {
            $member = User::query()->where('role', Role::Member)->find((int) $input['member']);
        } elseif ($find !== '' && preg_match('/^\d{8,16}$/', $find)) {
            $member = User::query()->where('role', Role::Member)->where('card_number', $find)->first();
        }

        $today = $calendar->today();

        return Inertia::render('desk/index', [
            'find' => $find,
            'member' => $member ? $records->build($member) : null,
            'matches' => $member === null && $find !== '' ? MemberRecord::search($find) : [],
            'activity' => Loan::query()
                ->where(fn ($q) => $q->where('loaned_at', '>=', $today->utc())->orWhere('returned_at', '>=', $today->utc()))
                ->with(['copy.title', 'member'])
                ->orderByRaw('greatest(loaned_at, coalesce(returned_at, loaned_at)) desc')
                ->limit(8)->get()
                ->map(fn (Loan $loan) => [
                    'id' => $loan->id,
                    'kind' => $loan->returned_at !== null && $loan->returned_at->gte($today) ? 'returned' : 'issued',
                    'title' => $loan->copy->title->title,
                    'barcode' => $loan->copy->barcode,
                    'member' => ['id' => $loan->member_id, 'name' => $loan->member->name],
                    'at' => ($loan->returned_at ?? $loan->loaned_at)->format(DATE_ATOM),
                ])->all(),
            'queues' => [
                'hold_shelf' => Hold::query()->where('status', HoldStatus::Ready)->count(),
                'overdue' => Loan::query()->open()->where('due_on', '<', $today->toDateString())->count(),
            ],
        ]);
    }

    public function checkout(Request $request, CirculationService $circulation, LibraryCalendar $calendar): RedirectResponse
    {
        $data = $request->validate([
            'member_id' => ['required', 'integer'],
            'barcode' => ['required', 'string', 'max:20'],
            'override_reason' => ['nullable', 'string', 'max:200'],
        ], [
            'barcode.required' => 'Scan or type the barcode on the item.',
        ]);

        $member = User::query()->where('role', Role::Member)->findOrFail((int) $data['member_id']);
        $loan = $circulation->checkout($request->user(), $member, $data['barcode'], $data['override_reason'] ?? null);
        $loan->load('copy.title');

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Lent \"{$loan->copy->title->title}\" to {$member->name}. Due back ".$loan->due_on->format('D j M').'.',
        ]);

        return to_route('desk', ['member' => $member->id]);
    }

    public function checkin(Request $request, CirculationService $circulation): RedirectResponse
    {
        $data = $request->validate(['barcode' => ['required', 'string', 'max:20']], [
            'barcode.required' => 'Scan or type the barcode on the item.',
        ]);

        $result = $circulation->checkin($request->user(), $data['barcode']);
        $loan = $result->loan->load(['copy.title', 'member']);
        $ready = $result->nowReadyFor?->load('member');

        Inertia::flash('checkin', [
            'loan_id' => $loan->id,
            'title' => $loan->copy->title->title,
            'barcode' => $loan->copy->barcode,
            'member' => ['id' => $loan->member_id, 'name' => $loan->member->name],
            'days_overdue' => $result->daysOverdue,
            'fine' => $result->fine ? Money::format($result->fine->amount_minor) : null,
            'hold_for' => $ready ? ['id' => $ready->member_id, 'name' => $ready->member->name, 'card_number' => $ready->member->card_number] : null,
        ]);
        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $ready
                ? "Returned. Put \"{$loan->copy->title->title}\" on the hold shelf for {$ready->member->name}."
                : "Returned \"{$loan->copy->title->title}\". It can go back on the shelf.",
        ]);

        return back();
    }
}
