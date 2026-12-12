<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Accounts\AccountService;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Presenters\Present;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class StaffController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('admin/staff', [
            'staff' => User::query()->whereIn('role', [Role::Librarian, Role::Admin])->orderByRaw("role = 'admin' desc")->orderBy('name')->get()
                ->map(fn (User $u) => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'role' => $u->role->value,
                    'role_label' => $u->role->label(),
                    'status' => $u->status->value,
                    'two_factor' => $u->two_factor_confirmed_at !== null,
                    'is_me' => $u->is($request->user()),
                    'joined_at' => Present::time($u->created_at),
                ])->all(),
        ]);
    }

    public function store(Request $request, AccountService $accounts): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:254', Rule::unique('users', 'email')],
            'role' => ['required', Rule::in([Role::Librarian->value, Role::Admin->value])],
            'password' => ['required', 'string', Password::defaults()],
        ], ['email.unique' => 'An account with this email already exists.']);

        $user = $accounts->createStaff($request->user(), $data['name'], $data['email'], $data['password'], Role::from($data['role']));

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$user->name} can now sign in as {$user->role->label()}."]);

        return back();
    }

    public function role(Request $request, User $user, AccountService $accounts): RedirectResponse
    {
        $data = $request->validate(['role' => ['required', Rule::in([Role::Librarian->value, Role::Admin->value])]]);

        $user = $accounts->changeStaffRole($request->user(), $user, Role::from($data['role']));

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$user->name} is now {$user->role->label()}."]);

        return back();
    }
}
