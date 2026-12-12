<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function welcome(Request $request): RedirectResponse
    {
        return $request->user() ? $this->dashboard($request) : redirect()->route('login');
    }

    /** Each role has its own starting page. */
    public function dashboard(Request $request): RedirectResponse
    {
        return redirect()->route($request->user()->isStaff() ? 'desk' : 'portal');
    }
}
