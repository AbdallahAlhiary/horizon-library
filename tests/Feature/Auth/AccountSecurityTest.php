<?php

namespace Tests\Feature\Auth;

use App\Models\AuditEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AccountSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_suspended_accounts_cannot_sign_in()
    {
        $user = User::factory()->suspended()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'This account is suspended. Please speak to the library desk.']);
        $this->assertGuest();
    }

    public function test_a_wrong_password_on_a_suspended_account_gives_the_usual_error()
    {
        $user = User::factory()->suspended()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'nope'])
            ->assertSessionHasErrors(['email' => __('auth.failed')]);
    }

    public function test_sign_in_ignores_email_case()
    {
        $user = User::factory()->create(['email' => 'reader@example.test']);

        $this->post(route('login.store'), ['email' => 'Reader@Example.TEST', 'password' => 'password']);

        $this->assertAuthenticatedAs($user);
    }

    public function test_suspension_takes_effect_on_the_next_request()
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('catalogue.index'))->assertOk();

        $user->forceFill(['status' => 'suspended'])->save();

        $this->get(route('catalogue.index'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    /** D9: the original showed a "Remember me" box that did nothing. */
    public function test_d9_remember_me_issues_a_long_lived_cookie()
    {
        $user = User::factory()->create();

        $response = $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password', 'remember' => 'on']);

        $response->assertCookie(auth()->guard('web')->getRecallerName());
        $this->assertNotNull($user->refresh()->remember_token);
    }

    public function test_sign_out_only_accepts_post()
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/logout')->assertMethodNotAllowed();
        $this->assertAuthenticated();
    }

    public function test_there_is_no_public_registration()
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register', ['name' => 'X', 'email' => 'x@example.test', 'password' => 'password'])->assertNotFound();
    }

    public function test_there_is_no_email_password_reset()
    {
        $this->get('/forgot-password')->assertNotFound();
    }

    public function test_pages_send_security_headers()
    {
        $response = $this->get(route('login'));

        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-[A-Za-z0-9]+'/", $csp);
        $this->assertStringNotContainsString('unsafe-inline', $csp);
        $this->assertStringContainsString('nonce="', $response->getContent());
    }

    public function test_role_guard()
    {
        Route::middleware(['web', 'auth', 'role:staff'])->get('/_test/staff', fn () => 'staff');
        Route::middleware(['web', 'auth', 'role:admin'])->get('/_test/admin', fn () => 'admin');

        $member = User::factory()->create();
        $librarian = User::factory()->librarian()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($member)->get('/_test/staff')->assertForbidden();
        $this->actingAs($librarian)->get('/_test/staff')->assertOk();
        $this->actingAs($librarian)->get('/_test/admin')->assertForbidden();
        $this->actingAs($admin)->get('/_test/admin')->assertOk();
    }

    public function test_sign_ins_failures_and_lockouts_are_audited()
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong']);
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
        $this->post(route('logout'));
        foreach (range(1, 6) as $i) {
            $this->post(route('login.store'), ['email' => 'nobody@example.test', 'password' => 'wrong']);
        }

        $actions = AuditEvent::query()->orderBy('id')->pluck('action')->all();
        $this->assertSame(['auth.failed', 'auth.signed_in', 'auth.signed_out'], array_slice($actions, 0, 3));
        $this->assertContains('auth.locked_out', $actions);
        $this->assertSame($user->id, AuditEvent::query()->where('action', 'auth.signed_in')->value('actor_id'));
    }
}
