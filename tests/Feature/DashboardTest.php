<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Each role starts somewhere different: staff at the desk, members in their own library. */
class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_sign_in()
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get(route('home'))->assertRedirect(route('login'));
    }

    public function test_members_start_in_their_library()
    {
        $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertRedirect(route('portal'));
    }

    public function test_staff_start_at_the_desk()
    {
        $this->actingAs(User::factory()->librarian()->create())->get(route('home'))->assertRedirect(route('desk'));
        $this->actingAs(User::factory()->admin()->create())->get(route('dashboard'))->assertRedirect(route('desk'));
    }
}
