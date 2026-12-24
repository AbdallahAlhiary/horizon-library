<?php

namespace App\Http\Middleware;

use App\Domain\LibraryCalendar;
use App\Enums\HoldStatus;
use App\Models\Hold;
use App\Models\Loan;
use App\Models\Notice;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role->value,
                    'role_label' => $user->role->label(),
                    'card_number' => $user->card_number,
                    'two_factor_enabled' => $user->two_factor_confirmed_at !== null,
                ] : null,
                'unread_notices' => $user?->isMember()
                    ? fn () => Notice::query()->where('user_id', $user->id)->whereNull('read_at')->count()
                    : 0,
            ],
            // Counts beside the menu, for staff only.
            'staff_waiting' => $user?->isStaff() ? fn () => [
                'hold_shelf' => Hold::query()->where('status', HoldStatus::Ready)->count(),
                'overdue' => Loan::query()->open()->where('due_on', '<', app(LibraryCalendar::class)->today()->toDateString())->count(),
            ] : null,
            'library' => [
                'timezone' => config('library.timezone'),
                'currency' => config('library.currency'),
                'minor_units' => (int) config('library.currency_minor_units'),
                'demo' => (bool) config('library.demo_mode'),
                // Matches Password::defaults() in AppServiceProvider.
                'password_hint' => app()->isProduction()
                    ? 'At least 12 characters, with upper and lower case letters, a number and a symbol. Passwords found in public breaches are refused.'
                    : 'At least 8 characters.',
            ],
            'rule' => fn () => $request->session()->get('rule'),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
