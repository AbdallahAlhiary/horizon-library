<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Fines\FineService;
use App\Domain\Money;
use App\Http\Controllers\Controller;
use App\Models\Fine;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Forgiving a fine is an administrator's decision, recorded with its reason. */
class FineWaiverController extends Controller
{
    public function __invoke(Request $request, Fine $fine, FineService $fines): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'string', 'regex:/^\d{1,4}(\.\d{1,3})?$/'],
            'note' => ['required', 'string', 'min:5', 'max:300'],
        ], [
            'amount.regex' => 'Enter an amount in dinars, for example 1.250.',
            'note.required' => 'Write down why this amount is being waived.',
            'note.min' => 'Give a reason of at least 5 characters.',
        ]);

        $minor = Money::parse($data['amount']);
        $fines->waive($request->user(), $fine, $minor, $data['note']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Waived '.Money::format($minor).'. The reason is in the audit log.']);

        return back();
    }
}
