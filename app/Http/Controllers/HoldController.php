<?php

namespace App\Http\Controllers;

use App\Domain\Circulation\HoldService;
use App\Domain\RuleViolation;
use App\Models\Hold;
use App\Models\Title;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class HoldController extends Controller
{
    /** Members place holds for themselves; staff place them for a member by card number. */
    public function store(Request $request, Title $title, HoldService $holds): RedirectResponse
    {
        $actor = $request->user();
        $member = $actor;
        if ($actor->isStaff()) {
            $data = $request->validate(['card_number' => ['required', 'string', 'max:16']]);
            $member = User::query()->where('card_number', trim($data['card_number']))->first()
                ?? throw new RuleViolation('unknown_card', 'No member has that card number.');
        }

        $hold = $holds->place($actor, $member, $title);
        $position = $hold->queuePosition();
        $who = $actor->is($member) ? 'You are' : "{$member->name} is";

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Hold placed. {$who} number {$position} in the queue for \"{$title->title}\".",
        ]);

        return back();
    }

    public function destroy(Request $request, Hold $hold, HoldService $holds): RedirectResponse
    {
        $hold = $holds->cancel($request->user(), $hold);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Hold on \"{$hold->title->title}\" cancelled."]);

        return back();
    }
}
