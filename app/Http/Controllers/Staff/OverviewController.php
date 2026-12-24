<?php

namespace App\Http\Controllers\Staff;

use App\Domain\Reports\LibraryOverview;
use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

/** The library at a glance: what is due, how busy it is and what is borrowed. */
class OverviewController extends Controller
{
    public function __invoke(LibraryOverview $overview): Response
    {
        return Inertia::render('overview/index', [
            'today' => $overview->today(),
            'dueBack' => $overview->dueBack(),
            'flow' => $overview->flow(),
            'rhythm' => $overview->rhythm(),
            'punctuality' => $overview->punctuality(),
            'copies' => $overview->copies(),
            'popular' => $overview->popular(),
            'subjects' => $overview->subjects(),
            'fines' => $overview->fines(),
        ]);
    }
}
