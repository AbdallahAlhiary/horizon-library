<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Money;
use App\Domain\Rules\LibraryRules;
use App\Http\Controllers\Controller;
use App\Models\MemberType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MemberTypeController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/rules', [
            'types' => MemberType::query()->withCount('members')->orderBy('name')->get()
                ->map(fn (MemberType $t) => [
                    'id' => $t->id,
                    'code' => $t->code,
                    'name' => $t->name,
                    'members' => $t->members_count ?? 0,
                    ...$t->only(LibraryRules::EDITABLE),
                ])->all(),
        ]);
    }

    public function update(Request $request, MemberType $memberType, LibraryRules $rules): RedirectResponse
    {
        $money = ['required', 'string', 'regex:/^\d{1,4}(\.\d{1,3})?$/'];
        $data = $request->validate([
            'loan_days' => ['required', 'integer', 'between:1,180'],
            'max_loans' => ['required', 'integer', 'between:1,100'],
            'max_renewals' => ['required', 'integer', 'between:0,20'],
            'max_holds' => ['required', 'integer', 'between:0,50'],
            'hold_pickup_days' => ['required', 'integer', 'between:1,30'],
            'fine_per_day' => $money,
            'fine_cap' => $money,
            'block_threshold' => $money,
        ], [
            'fine_per_day.regex' => 'Enter an amount like 0.100.',
            'fine_cap.regex' => 'Enter an amount like 2.000.',
            'block_threshold.regex' => 'Enter an amount like 3.000.',
        ]);

        $values = [
            ...collect($data)->only(['loan_days', 'max_loans', 'max_renewals', 'max_holds', 'hold_pickup_days'])->map(fn ($v) => (int) $v)->all(),
            'fine_per_day_minor' => Money::parse($data['fine_per_day']),
            'fine_cap_minor' => Money::parse($data['fine_cap']),
            'block_threshold_minor' => Money::parse($data['block_threshold']),
        ];
        $rules->updateMemberType($request->user(), $memberType, $values);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Rules for {$memberType->name} members are saved. Loans already out keep their terms."]);

        return back();
    }
}
