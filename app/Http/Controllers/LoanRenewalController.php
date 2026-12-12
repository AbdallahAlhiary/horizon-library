<?php

namespace App\Http\Controllers;

use App\Domain\Circulation\CirculationService;
use App\Models\Loan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class LoanRenewalController extends Controller
{
    public function __invoke(Request $request, Loan $loan, CirculationService $circulation): RedirectResponse
    {
        $loan = $circulation->renew($request->user(), $loan);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Renewed \"{$loan->copy->title->title}\". It is now due on {$loan->due_on->format('l j F')}.",
        ]);

        return back();
    }
}
