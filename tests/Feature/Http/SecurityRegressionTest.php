<?php

namespace Tests\Feature\Http;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsLibrary;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/** Things that must stay true as the interface grows. */
class SecurityRegressionTest extends TestCase
{
    use BuildsLibrary, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLibrary();
    }

    public function test_pages_carry_a_strict_content_security_policy(): void
    {
        $csp = $this->actingAs($this->librarian)->get(route('desk'))->headers->get('Content-Security-Policy');

        $this->assertStringNotContainsString('unsafe-inline', $csp);
        $this->assertStringNotContainsString('unsafe-eval', $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringContainsString("form-action 'self'", $csp);
    }

    public function test_error_pages_for_unknown_addresses_carry_the_same_headers(): void
    {
        config(['app.debug' => false]);
        $response = $this->get('/no-such-page')->assertNotFound();

        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringNotContainsString('unsafe-inline', $csp);
        $this->assertSame('DENY', $response->headers->get('X-Frame-Options'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        // The page's own scripts carry the policy's nonce, so it still works.
        preg_match("/'nonce-([^']+)'/", $csp, $nonce);
        $this->assertStringContainsString('nonce="'.$nonce[1].'"', (string) $response->getContent());
    }

    public function test_the_shared_user_carries_no_secrets(): void
    {
        $this->actingAs($this->member())->get(route('portal'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('auth.user', fn (Assert $user) => $user
                    ->hasAll(['id', 'name', 'email', 'role', 'role_label', 'card_number', 'two_factor_enabled'])
                    ->missingAll(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])));
    }

    public function test_missing_records_and_refusals_render_the_apps_own_error_page(): void
    {
        config(['app.debug' => false]);

        $this->actingAs($this->member())->get(route('desk'))
            ->assertForbidden()
            ->assertInertia(fn (Assert $page) => $page->component('error')->where('status', 403));
        $this->get('/catalogue/999999')
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page->component('error')->where('status', 404));
    }

    public function test_sign_out_needs_a_post_and_demo_accounts_stay_hidden_unless_enabled(): void
    {
        $this->actingAs($this->member())->get('/logout')->assertStatus(405);

        config(['library.show_demo_accounts' => false]);
        $this->post('/logout');
        $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->component('auth/login')->where('demo', null));
    }

    public function test_cross_site_form_posts_are_refused(): void
    {
        // The framework skips this check under PHPUnit; switch it back on for this test.
        $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $member = $this->member();

        $this->actingAs($this->librarian)
            ->withHeaders(['Sec-Fetch-Site' => 'cross-site', 'Origin' => 'https://evil.example'])
            ->patch(route('accounts.status', $member), ['status' => 'suspended', 'reason' => 'Forged request'])
            ->assertStatus(419);
        $this->assertSame('active', $member->fresh()->status->value);
    }

    public function test_one_account_cannot_flood_the_database_with_changes(): void
    {
        $this->freezeSecond();
        $member = $this->member();

        foreach (range(1, 60) as $_) {
            $this->actingAs($member)->post(route('notices.read'))->assertRedirect();
        }
        $this->actingAs($member)->post(route('notices.read'))->assertTooManyRequests();

        // Reading is not limited, and another account is unaffected.
        $this->actingAs($member)->get(route('portal'))->assertOk();
        $this->actingAs($this->member())->post(route('notices.read'))->assertRedirect();
    }
}
