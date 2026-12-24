<?php

namespace Tests\Feature;

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/** Each role starts somewhere different: librarians at the desk, administrators at the overview, members in their own library. */
class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_meet_the_welcome_page_and_sign_in_for_the_rest()
    {
        $this->get(route('home'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('welcome')->where('demo', null)->where('shelf', []));
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_the_welcome_page_offers_the_demo_accounts_only_in_demo_mode()
    {
        config(['library.demo_mode' => true, 'library.show_demo_accounts' => true, 'library.demo_password' => 'shown-on-the-page']);

        $this->get(route('home'))->assertInertia(fn (Assert $page) => $page
            ->has('demo.accounts', 3)->where('demo.accounts.0.role', 'Member'));
    }

    public function test_members_start_in_their_library()
    {
        $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertRedirect(route('portal'));
    }

    public function test_librarians_start_at_the_desk_and_administrators_at_the_overview()
    {
        $this->actingAs(User::factory()->librarian()->create())->get(route('home'))->assertRedirect(route('desk'));
        $this->actingAs(User::factory()->admin()->create())->get(route('dashboard'))->assertRedirect(route('overview'));
    }
}
