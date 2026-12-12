<?php

namespace Tests\Feature\Http;

use App\Models\Fine;
use App\Models\Hold;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\BuildsLibrary;
use Tests\TestCase;

/**
 * Every application route, requested by a guest and by each role. Routes
 * guarded by role middleware must refuse the wrong roles with 403; routes
 * without a role guard must be on the reviewed list of shared routes, so a
 * new route can never become reachable by accident (audit defect D8).
 */
class RouteRoleMatrixTest extends TestCase
{
    use BuildsLibrary, RefreshDatabase;

    /** Signed-in routes open to every role. Their services decide whose records may be touched. */
    private const SHARED = [
        'dashboard', 'catalogue.index', 'catalogue.show', 'loans.renew', 'holds.store', 'holds.destroy',
        'profile.edit', 'profile.update', 'security.edit', 'user-password.update', 'settings',
        'two-factor.enable', 'two-factor.confirm', 'two-factor.disable', 'two-factor.qr-code',
        'two-factor.secret-key', 'two-factor.recovery-codes', 'two-factor.regenerate-recovery-codes',
        'password.confirm', 'password.confirm.store', 'password.confirmation', 'logout', 'appearance.edit',
    ];

    /** @var array<string, int|string> */
    private array $params = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLibrary();

        $member = $this->member(['name' => 'Matrix Member']);
        $title = $this->titleWithCopies(2);
        $loan = $this->lend($member, $title);
        $this->travel(10)->days();
        $late = $this->lend($this->member(), $this->titleWithCopies(1));
        $this->travel(40)->days();
        $this->circulation()->checkin($this->librarian, $late->copy->barcode);
        $single = $this->titleWithCopies(1);
        $this->lend($this->member(), $single);
        $hold = $this->holds()->place($this->librarian, $this->member(), $single);

        $this->params = [
            'title' => $title->id,
            'copy' => $this->copyOf($title, 2)->id,
            'loan' => $loan->id,
            'hold' => $hold->id,
            'fine' => Fine::query()->firstOrFail()->id,
            'member' => $member->id,
            'user' => $member->id,
            'memberType' => $this->adult->id,
            'date' => now('Asia/Amman')->addDays(5)->toDateString(),
        ];
    }

    /** @return list<LaravelRoute> */
    private function appRoutes(): array
    {
        return array_values(array_filter(Route::getRoutes()->getRoutes(), function (LaravelRoute $route) {
            $action = $route->getActionName();

            return str_starts_with($action, 'App\\Http\\Controllers\\')
                || (in_array('auth', $route->gatherMiddleware(), true) && ! str_contains($action, 'Closure'));
        }));
    }

    private function requiredRole(LaravelRoute $route): ?string
    {
        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'role:')) {
                return substr($middleware, 5);
            }
        }

        return null;
    }

    private function url(LaravelRoute $route): string
    {
        $values = [];
        foreach ($route->parameterNames() as $name) {
            $this->assertArrayHasKey($name, $this->params, "No test value for {{$name}} in {$route->uri()}");
            $values[$name] = $this->params[$name];
        }

        return route($route->getName(), $values);
    }

    private function allows(?string $required, User $user): bool
    {
        return match ($required) {
            'staff' => $user->isStaff(),
            'admin' => $user->isAdmin(),
            'member' => $user->isMember(),
            default => true,
        };
    }

    public function test_every_signed_in_route_has_a_role_decision(): void
    {
        $unreviewed = [];
        foreach ($this->appRoutes() as $route) {
            $auth = in_array('auth', $route->gatherMiddleware(), true);
            if ($auth && $this->requiredRole($route) === null && ! in_array($route->getName() ?? $route->uri(), self::SHARED, true)) {
                $unreviewed[] = $route->getName() ?? $route->uri();
            }
        }

        $this->assertSame([], $unreviewed, 'Signed-in routes with no role guard that are not on the shared list.');
    }

    public function test_guests_are_sent_to_sign_in_from_every_signed_in_route(): void
    {
        foreach ($this->appRoutes() as $route) {
            if (! in_array('auth', $route->gatherMiddleware(), true) || $route->getName() === null) {
                continue;
            }
            $method = $route->methods()[0];
            $this->call($method, $this->url($route))
                ->assertRedirect(route('login'), "{$method} {$route->uri()} should send a guest to sign in");
        }
    }

    public function test_each_role_reaches_exactly_its_own_routes(): void
    {
        $people = [
            'member' => $this->member(['name' => 'Visiting Member']),
            'librarian' => $this->librarian,
            'admin' => $this->admin,
        ];
        $checked = 0;

        foreach ($this->appRoutes() as $route) {
            $required = $this->requiredRole($route);
            if ($required === null || $route->getName() === null) {
                continue;
            }
            foreach ($people as $label => $person) {
                $method = $route->methods()[0];
                $status = $this->actingAs($person)->call($method, $this->url($route))->getStatusCode();
                $where = "{$label}: {$method} {$route->uri()} (role:{$required}) returned {$status}";
                if ($this->allows($required, $person)) {
                    $this->assertNotContains($status, [401, 403, 404, 405, 500], $where);
                } else {
                    $this->assertSame(403, $status, $where);
                }
                $checked++;
            }
        }

        $this->assertGreaterThan(80, $checked);
    }

    public function test_members_cannot_act_on_other_members_records_through_shared_routes(): void
    {
        $other = $this->member();
        $loan = Loan::query()->findOrFail($this->params['loan']);
        $hold = Hold::query()->findOrFail($this->params['hold']);

        $this->actingAs($other)->post(route('loans.renew', $loan))->assertForbidden();
        $this->actingAs($other)->delete(route('holds.destroy', $hold))->assertForbidden();
        $this->assertSame(0, $loan->fresh()->renewals);
        $this->assertSame('waiting', $hold->fresh()->status->value);
    }
}
