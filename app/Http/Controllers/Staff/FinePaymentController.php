<?php

namespace App\Http\Controllers\Staff;

use App\Domain\Fines\FineService;
use App\Domain\Money;
use App\Http\Controllers\Controller;
use App\Models\Fine;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class FinePaymentController extends Controller
{
    public function __invoke(Request $request, Fine $fine, FineService $fines): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'string', 'regex:/^\d{1,4}(\.\d{1,3})?$/'],
        ], ['amount.regex' => 'Enter an amount in dinars, for example 1.250.']);

        $minor = Money::parse($data['amount']);
        $fines->recordPayment($request->user(), $fine, $minor);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Payment of '.Money::format($minor).' recorded.']);

        return back();
    }
}
