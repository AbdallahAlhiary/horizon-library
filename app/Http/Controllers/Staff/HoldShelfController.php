<?php

namespace App\Http\Controllers\Staff;

use App\Enums\HoldStatus;
use App\Http\Controllers\Controller;
use App\Http\Presenters\Present;
use App\Models\Hold;
use Inertia\Inertia;
use Inertia\Response;

/** Copies waiting on the hold shelf, soonest to expire first. */
class HoldShelfController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('desk/hold-shelf', [
            'holds' => Hold::query()->where('status', HoldStatus::Ready)
                ->with(['title.authors', 'member', 'copy'])->orderBy('expires_at')->get()
                ->map(fn (Hold $h) => Present::hold($h))->all(),
            'waiting' => Hold::query()->where('status', HoldStatus::Waiting)->count(),
        ]);
    }
}
