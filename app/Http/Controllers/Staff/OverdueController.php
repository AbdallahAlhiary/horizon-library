<?php

namespace App\Http\Controllers\Staff;

use App\Domain\LibraryCalendar;
use App\Http\Controllers\Controller;
use App\Http\Presenters\Present;
use App\Models\Loan;
use Inertia\Inertia;
use Inertia\Response;

/** Every loan past its due date, longest overdue first. */
class OverdueController extends Controller
{
    public function __invoke(LibraryCalendar $calendar): Response
    {
        return Inertia::render('desk/overdue', [
            'loans' => Loan::query()->open()->where('due_on', '<', $calendar->today()->toDateString())
                ->with(['copy.title.authors', 'member'])->orderBy('due_on')->orderBy('id')->get()
                ->map(fn (Loan $loan) => [
                    ...Present::loan($loan, $calendar),
                    'member' => ['id' => $loan->member_id, 'name' => $loan->member->name, 'card_number' => $loan->member->card_number, 'email' => $loan->member->email],
                ])->all(),
        ]);
    }
}
