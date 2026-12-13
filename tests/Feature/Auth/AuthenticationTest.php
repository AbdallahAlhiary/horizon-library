<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Laravel\Fortify\Features;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered()
    {
        $response = $this->get(route('login'));

        $response->assertOk();
    }

    public function test_users_can_authenticate_using_the_login_screen()
    {
        $user = User::factory()->create();

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_a_page_the_previous_visitor_asked_for_is_only_used_if_this_role_may_open_it()
    {
        $member = User::factory()->create();
        $librarian = User::factory()->librarian()->create();

        // An administrator page remembered from before: a member starts at home.
        $this->withSession(['url.intended' => url('/admin/audit')])
            ->post(route('login.store'), ['email' => $member->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard'));
        $this->post(route('logout'));

        // A page the librarian may open is kept.
        $this->withSession(['url.intended' => url('/hold-shelf')])
            ->post(route('login.store'), ['email' => $librarian->email, 'password' => 'password'])
            ->assertRedirect(url('/hold-shelf'));
        $this->post(route('logout'));

        // Another site, or an address that is not a page, is never used.
        foreach (['https://elsewhere.example/hold-shelf', url('/no-such-page')] as $intended) {
            $this->withSession(['url.intended' => $intended])
                ->post(route('login.store'), ['email' => $librarian->email, 'password' => 'password'])
                ->assertRedirect(route('dashboard'));
            $this->post(route('logout'));
        }
    }

    public function test_users_with_two_factor_enabled_are_redirected_to_two_factor_challenge()
    {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]);

        $user = User::factory()->withTwoFactor()->create();

        $response = $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertRedirect(route('two-factor.login'));
        $response->assertSessionHas('login.id', $user->id);
        $this->assertGuest();
    }

    public function test_users_can_not_authenticate_with_invalid_password()
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_users_can_logout()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('logout'));

        $response->assertRedirect(route('home'));

        $this->assertGuest();
    }

    public function test_five_wrong_passwords_lock_the_form_for_a_minute()
    {
        $this->freezeSecond();
        $user = User::factory()->create();

        foreach (range(1, 5) as $attempt) {
            $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password'])
                ->assertSessionHasErrors('email');
        }

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'Too many sign-in attempts. Please try again in 60 seconds.']);
        $this->assertGuest();

        $this->travel(61)->seconds();
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
        $this->assertAuthenticated();
    }

    public function test_guessing_from_many_addresses_is_limited_per_account()
    {
        $this->freezeSecond();
        $user = User::factory()->create();

        foreach (range(1, 20) as $attempt) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$attempt}"])
                ->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password'])
                ->assertSessionHasErrors('email');
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])
            ->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'Too many sign-in attempts. Please try again in 60 minutes.']);
        $this->assertGuest();
        $this->postJson(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertTooManyRequests();
    }
}
