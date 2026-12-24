<?php

namespace Tests\Feature\Http;

use App\Enums\AccountStatus;
use App\Models\AuditEvent;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsLibrary;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/** In the public demo, nobody can lock the shared accounts. */
class DemoModeTest extends TestCase
{
    use BuildsLibrary, RefreshDatabase;

    private User $demoAdmin;

    private User $demoLibrarian;

    private User $demoMember;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLibrary();
        config(['library.demo_mode' => true]);
        $this->demoAdmin = User::factory()->admin()->create(['email' => 'admin@horizon.test']);
        $this->demoLibrarian = User::factory()->librarian()->create(['email' => 'librarian@horizon.test']);
        $this->demoMember = $this->member(['email' => 'member@horizon.test']);
    }

    public function test_the_desk_offers_real_barcodes_to_visitors_without_a_scanner(): void
    {
        $this->titleWithCopies(2, ['title' => 'Two copies']);
        $out = $this->titleWithCopies(2, ['title' => 'One is out']);
        $this->lend($this->demoMember, $out);

        $this->actingAs($this->demoLibrarian)->get(route('desk'))
            ->assertInertia(fn (Assert $page) => $page->has('suggestions.lend', 1)
                ->where('suggestions.lend.0.note', 'Two copies'));

        config(['library.demo_mode' => false]);
        $this->get(route('desk'))->assertInertia(fn (Assert $page) => $page->where('suggestions', null));
    }

    public function test_a_demo_account_cannot_change_its_own_sign_in(): void
    {
        $before = $this->demoAdmin->password;

        $this->actingAs($this->demoAdmin)
            ->patch(route('profile.update'), ['name' => 'Taken over', 'email' => 'mine@example.com'])
            ->assertRedirect();
        $this->actingAs($this->demoAdmin)
            ->put(route('user-password.update'), [
                'current_password' => 'password',
                'password' => 'Another-password-123!',
                'password_confirmation' => 'Another-password-123!',
            ])->assertRedirect();
        $this->actingAs($this->demoAdmin)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->post(route('two-factor.enable'))
            ->assertRedirect();

        $fresh = $this->demoAdmin->fresh();
        $this->assertSame('admin@horizon.test', $fresh->email);
        $this->assertNotSame('Taken over', $fresh->name);
        $this->assertSame($before, $fresh->password);
        $this->assertNull($fresh->two_factor_secret);
    }

    public function test_nobody_can_suspend_reset_or_demote_a_demo_account(): void
    {
        $this->actingAs($this->demoAdmin)
            ->patch(route('accounts.status', $this->demoLibrarian), ['status' => 'suspended', 'reason' => 'Testing the demo'])
            ->assertSessionHasErrors('rule');
        $this->actingAs($this->demoAdmin)
            ->post(route('accounts.password', $this->demoMember), ['password' => 'Brand-new-pass-123!', 'password_confirmation' => 'Brand-new-pass-123!'])
            ->assertSessionHasErrors('rule');
        $this->actingAs($this->demoAdmin)
            ->patch(route('admin.staff.role', $this->demoLibrarian), ['role' => 'admin'])
            ->assertSessionHasErrors('rule');

        $this->assertSame(AccountStatus::Active, $this->demoLibrarian->fresh()->status);
        $this->assertSame('librarian', $this->demoLibrarian->fresh()->role->value);
        $this->assertTrue(Hash::check('password', $this->demoMember->fresh()->password));
    }

    public function test_other_accounts_in_the_demo_work_as_usual(): void
    {
        $visitorMade = $this->member(['email' => 'visitor@example.com']);

        $this->actingAs($this->demoAdmin)
            ->patch(route('accounts.status', $visitorMade), ['status' => 'suspended', 'reason' => 'Testing the demo'])
            ->assertSessionHasNoErrors();

        $this->assertSame(AccountStatus::Suspended, $visitorMade->fresh()->status);
    }

    public function test_outside_demo_mode_the_same_emails_are_ordinary_accounts(): void
    {
        config(['library.demo_mode' => false]);

        $this->actingAs($this->demoAdmin)
            ->patch(route('accounts.status', $this->demoLibrarian), ['status' => 'suspended', 'reason' => 'Left the library'])
            ->assertSessionHasNoErrors();

        $this->assertSame(AccountStatus::Suspended, $this->demoLibrarian->fresh()->status);
    }

    public function test_many_visitors_can_sign_in_to_a_shared_demo_account(): void
    {
        $this->freezeSecond();

        // Thirty visitors from different machines, some mistyping first: never locked out.
        foreach (range(1, 30) as $visitor) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$visitor}"])
                ->post(route('login.store'), ['email' => 'member@horizon.test', 'password' => 'wrong-password'])
                ->assertSessionHasErrors('email');
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$visitor}"])
                ->post(route('login.store'), ['email' => 'member@horizon.test', 'password' => 'password'])
                ->assertSessionHasNoErrors();
            $this->assertAuthenticatedAs($this->demoMember);
            auth()->logout();
        }

        // One machine guessing quickly is still stopped.
        foreach (range(1, 5) as $attempt) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.9.9'])
                ->post(route('login.store'), ['email' => 'member@horizon.test', 'password' => 'wrong-password']);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.9.9'])
            ->post(route('login.store'), ['email' => 'member@horizon.test', 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_the_demo_audit_log_keeps_no_visitor_addresses(): void
    {
        $this->freezeSecond();
        $this->post(route('login.store'), ['email' => 'member@horizon.test', 'password' => 'password']);
        auth()->logout();
        foreach (range(1, 6) as $_) {
            $this->post(route('login.store'), ['email' => 'someone.real@example.com', 'password' => 'guess']);
        }

        $details = AuditEvent::query()->where('action', 'like', 'auth.%')->pluck('details');
        $this->assertNotEmpty($details);
        foreach ($details as $detail) {
            $this->assertArrayNotHasKey('ip', $detail);
            $this->assertArrayNotHasKey('email', $detail);
        }
        $this->assertTrue(AuditEvent::query()->where('action', 'auth.locked_out')->exists());
    }
}
