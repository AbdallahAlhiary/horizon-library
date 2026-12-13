<?php

namespace Tests\Feature\Http;

use App\Enums\AccountStatus;
use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\LibraryClosure;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsLibrary;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class AdminWorkspaceTest extends TestCase
{
    use BuildsLibrary, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLibrary();
    }

    public function test_rule_changes_apply_to_new_loans_only_and_are_audited(): void
    {
        $member = $this->member();
        $title = $this->titleWithCopies(2);
        $before = $this->lend($member, $title);

        $this->actingAs($this->admin)->put(route('admin.rules.update', $this->adult), [
            'loan_days' => 7, 'max_loans' => 6, 'max_renewals' => 2, 'max_holds' => 5, 'hold_pickup_days' => 3,
            'fine_per_day' => '0.500', 'fine_cap' => '4.000', 'block_threshold' => '3.000',
        ])->assertSessionHasNoErrors();

        $after = $this->lend($member, $title, 2);
        $this->assertSame(500, $after->fine_per_day_minor);
        $this->assertNotSame(500, $before->fresh()->fine_per_day_minor);
        $event = AuditEvent::query()->where('action', 'rules.updated')->sole();
        $this->assertSame(7, $event->details['changes']['loan_days']['to']);
    }

    public function test_rule_values_outside_the_allowed_range_are_refused(): void
    {
        $this->actingAs($this->admin)->put(route('admin.rules.update', $this->adult), [
            'loan_days' => 0, 'max_loans' => 6, 'max_renewals' => 2, 'max_holds' => 5, 'hold_pickup_days' => 3,
            'fine_per_day' => '-1', 'fine_cap' => '4.000', 'block_threshold' => '3.000',
        ])->assertSessionHasErrors(['loan_days', 'fine_per_day']);
    }

    public function test_closures_move_due_dates_and_past_ones_cannot_be_removed(): void
    {
        $tomorrow = now('Asia/Amman')->addDay()->toDateString();
        $this->actingAs($this->admin)->post(route('admin.closures.store'), ['date' => $tomorrow, 'reason' => 'Stocktake'])
            ->assertSessionHasNoErrors();
        $this->post(route('admin.closures.store'), ['date' => $tomorrow, 'reason' => 'Again'])->assertSessionHasErrors('rule');
        $this->post(route('admin.closures.store'), ['date' => now('Asia/Amman')->subDay()->toDateString(), 'reason' => 'Late'])
            ->assertSessionHasErrors(['rule' => 'A closure must be today or later.']);

        $this->delete(route('admin.closures.destroy', $tomorrow))->assertSessionHasNoErrors();
        $this->assertSame(0, LibraryClosure::query()->count());
        $this->assertSame(2, AuditEvent::query()->where('action', 'like', 'closure.%')->count());
    }

    public function test_staff_accounts_and_the_last_administrator_rule(): void
    {
        $this->actingAs($this->admin)->post(route('admin.staff.store'), [
            'name' => 'Dana Saleh', 'email' => 'dana@example.test', 'role' => 'librarian', 'password' => 'a-long-password',
        ])->assertSessionHasNoErrors();
        $dana = User::query()->where('email', 'dana@example.test')->sole();
        $this->assertSame(Role::Librarian, $dana->role);

        $this->patch(route('admin.staff.role', $this->admin), ['role' => 'librarian'])->assertSessionHasErrors('rule');
        $this->patch(route('accounts.status', $this->admin), ['status' => 'suspended', 'reason' => 'Testing it'])->assertSessionHasErrors('rule');

        $this->patch(route('admin.staff.role', $dana), ['role' => 'admin'])->assertSessionHasNoErrors();
        $this->assertSame(Role::Admin, $dana->fresh()->role);
    }

    public function test_librarians_cannot_change_staff_accounts_even_through_shared_desk_routes(): void
    {
        $this->actingAs($this->librarian)
            ->patch(route('accounts.status', $this->admin), ['status' => 'suspended', 'reason' => 'Not allowed'])
            ->assertForbidden();
        $this->post(route('accounts.password', $this->admin), ['password' => 'x-new-password', 'password_confirmation' => 'x-new-password'])
            ->assertForbidden();
        $this->assertSame(AccountStatus::Active, $this->admin->fresh()->status);
    }

    public function test_suspending_needs_a_reason_and_signs_the_member_out(): void
    {
        $member = $this->member();

        $this->actingAs($this->librarian)->patch(route('accounts.status', $member), ['status' => 'suspended'])
            ->assertSessionHasErrors(['reason' => 'Say why the account is being suspended.']);
        $this->patch(route('accounts.status', $member), ['status' => 'suspended', 'reason' => 'Card reported stolen'])
            ->assertSessionHasNoErrors();
        $this->assertSame(AccountStatus::Suspended, $member->fresh()->status);
    }

    public function test_the_audit_log_names_people_and_books(): void
    {
        $member = $this->member(['name' => 'Huda Azar']);
        $title = $this->titleWithCopies(1, ['title' => 'Dune']);
        $this->lend($member, $title);

        $this->actingAs($this->admin)->get(route('admin.audit', ['area' => 'loan']))
            ->assertInertia(fn (Assert $page) => $page->component('admin/audit')
                ->where('events.data.0.action', 'loan.issued')
                ->where('events.data.0.subject', 'Dune to Huda Azar')
                ->where('events.data.0.details.member', 'Huda Azar')
                ->missing('events.data.0.details.member_id'));

        $this->giveBack($title);
        $this->actingAs($this->admin)->get(route('admin.audit', ['area' => 'loan']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('events.data.0.action', 'loan.returned')
                ->where('events.data.0.subject', 'Dune from Huda Azar'));
    }
}
