<?php

namespace App\Providers;

use App\Domain\Demo\DemoAccounts;
use App\Enums\AccountStatus;
use App\Http\Responses\SignedInResponse;
use App\Models\Title;
use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(LoginResponse::class, SignedInResponse::class);
        $this->app->singleton(TwoFactorLoginResponse::class, SignedInResponse::class);
    }

    public function boot(): void
    {
        $this->configureAuthentication();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Suspended accounts cannot sign in. The suspension message is only shown
     * after a correct password, so it reveals nothing to someone guessing.
     */
    private function configureAuthentication(): void
    {
        Fortify::authenticateUsing(function (Request $request): ?User {
            $user = User::query()->where('email', Str::lower((string) $request->input('email')))->first();

            // Hash even when the address is unknown, so response time does not reveal which addresses exist.
            $hash = $user->password ?? self::dummyHash();
            if (! Hash::check((string) $request->input('password'), $hash) || $user === null) {
                return null;
            }

            if ($user->status !== AccountStatus::Active) {
                throw ValidationException::withMessages([
                    Fortify::username() => 'This account is suspended. Please speak to the library desk.',
                ]);
            }

            return $user;
        });
    }

    /**
     * Show the wait on the sign-in form like any other error, and record the lockout.
     *
     * @param  array<string, string>  $headers
     */
    private function lockedOut(Request $request, array $headers): never
    {
        event(new Lockout($request));
        $seconds = (int) ($headers['Retry-After'] ?? 60);

        $wait = $seconds <= 90 ? "{$seconds} seconds" : ((int) ceil($seconds / 60)).' minutes';

        throw ValidationException::withMessages([
            Fortify::username() => "Too many sign-in attempts. Please try again in {$wait}.",
        ])->status(429);
    }

    private static function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make(Str::random(32));
    }

    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/login', [
            'status' => $request->session()->get('status'),
            // Titles and call numbers only: the same facts printed on the spines in the building.
            'shelf' => Title::query()->whereNotNull('call_number')->orderBy('call_number')->limit(14)
                ->get(['id', 'title', 'call_number'])
                ->map(fn (Title $t) => ['id' => $t->id, 'title' => $t->title, 'call_number' => $t->call_number])->all(),
            'demo' => config('library.show_demo_accounts') && $this->demoPassword() !== null ? [
                'password' => $this->demoPassword(),
                'accounts' => [
                    ['role' => 'Member', 'email' => 'member@horizon.test', 'name' => 'Layla Nasser'],
                    ['role' => 'Librarian', 'email' => 'librarian@horizon.test', 'name' => 'Omar Khalil'],
                    ['role' => 'Administrator', 'email' => 'admin@horizon.test', 'name' => 'Rana Haddad'],
                ],
            ] : null,
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/two-factor-challenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/confirm-password'));
    }

    /**
     * Five attempts a minute per address and IP stops quick guessing from one
     * machine; twenty an hour per address stops slow guessing spread over
     * many machines. The wait time is shown on the form.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request) {
            $email = Str::transliterate(Str::lower((string) $request->input(Fortify::username())));

            $perMachine = Limit::perMinute(5)->by('ip:'.$email.'|'.$request->ip())->response($this->lockedOut(...));

            // The public demo's shared accounts have published passwords, so an hourly cap
            // per account protects nothing and would let one visitor lock out everyone.
            if (DemoAccounts::enabled() && in_array($email, DemoAccounts::EMAILS, true)) {
                return [$perMachine];
            }

            return [
                $perMachine,
                Limit::perHour(20)->by('account:'.$email)->response($this->lockedOut(...)),
            ];
        });
    }

    /** The seeder's password: DEMO_PASSWORD, or "password" outside production. */
    private function demoPassword(): ?string
    {
        $password = config('library.demo_password');

        return is_string($password) && $password !== '' ? $password : (app()->isProduction() ? null : 'password');
    }
}
