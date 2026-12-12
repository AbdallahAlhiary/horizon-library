<?php

namespace App\Http\Controllers\Admin;

use App\Domain\LibraryCalendar;
use App\Domain\Rules\LibraryRules;
use App\Http\Controllers\Controller;
use App\Models\LibraryClosure;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ClosureController extends Controller
{
    public function index(LibraryCalendar $calendar): Response
    {
        $today = $calendar->today()->toDateString();

        return Inertia::render('admin/closures', [
            'today' => $today,
            'upcoming' => LibraryClosure::query()->where('closed_on', '>=', $today)->orderBy('closed_on')->get(['closed_on', 'reason']),
            'past' => LibraryClosure::query()->where('closed_on', '<', $today)->orderByDesc('closed_on')->limit(12)->get(['closed_on', 'reason']),
        ]);
    }

    public function store(Request $request, LibraryRules $rules, LibraryCalendar $calendar): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'min:3', 'max:120'],
        ], ['reason.required' => 'Say why the library is closed, for example a public holiday.']);

        $date = CarbonImmutable::createFromFormat('Y-m-d', $data['date'], $calendar->timezone())->startOfDay();
        $rules->addClosure($request->user(), $date, $data['reason']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Closed on '.$date->format('l j F Y').'. New due dates will skip it.']);

        return back();
    }

    public function destroy(Request $request, string $date, LibraryRules $rules, LibraryCalendar $calendar): RedirectResponse
    {
        $day = CarbonImmutable::createFromFormat('Y-m-d', $date, $calendar->timezone())->startOfDay();
        $rules->removeClosure($request->user(), $day);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'The library is open on '.$day->format('l j F Y').' again.']);

        return back();
    }
}
