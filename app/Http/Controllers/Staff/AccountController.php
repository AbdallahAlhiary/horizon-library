<?php

namespace App\Http\Controllers\Staff;

use App\Domain\Accounts\AccountService;
use App\Enums\AccountStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;

/** Suspend, reactivate and reset passwords. The service decides who may change whom. */
class AccountController extends Controller
{
    public function status(Request $request, User $user, AccountService $accounts): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::enum(AccountStatus::class)],
            'reason' => ['required_if:status,suspended', 'nullable', 'string', 'min:5', 'max:200'],
        ], [
            'reason.required_if' => 'Say why the account is being suspended.',
            'reason.min' => 'Give a reason of at least 5 characters.',
        ]);

        $status = AccountStatus::from($data['status']);
        $accounts->setStatus($request->user(), $user, $status, $data['reason'] ?? null);

        Inertia::flash('toast', ['type' => 'success', 'message' => $status === AccountStatus::Suspended
            ? "{$user->name}'s account is suspended and signed out everywhere."
            : "{$user->name}'s account is active again."]);

        return back();
    }

    public function password(Request $request, User $user, AccountService $accounts): RedirectResponse
    {
        $data = $request->validate([
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
        ]);

        $accounts->resetPassword($request->user(), $user, $data['password']);

        Inertia::flash('toast', ['type' => 'success', 'message' => "New password set for {$user->name}. Give it to them in person; they are signed out everywhere."]);

        return back();
    }
}
