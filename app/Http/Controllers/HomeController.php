<?php

namespace App\Http\Controllers;

use App\Domain\Catalogue\Shelf;
use App\Domain\Demo\DemoAccounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    /** The public front door. Anyone already signed in goes straight to work. */
    public function welcome(Request $request): RedirectResponse|Response
    {
        if ($request->user()) {
            return $this->dashboard($request);
        }

        return Inertia::render('welcome', [
            'shelf' => Shelf::spines(60),
            'demo' => DemoAccounts::signIn(),
        ]);
    }

    /** Each role has its own starting page. */
    public function dashboard(Request $request): RedirectResponse
    {
        $user = $request->user();

        return redirect()->route(match (true) {
            $user->isAdmin() => 'overview',
            $user->isStaff() => 'desk',
            default => 'portal',
        });
    }
}
