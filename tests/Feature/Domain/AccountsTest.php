<?php

namespace Tests\Feature\Domain;

use App\Domain\Accounts\AccountService;
use App\Enums\AccountStatus;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\BuildsLibrary;
use Tests\TestCase;

class AccountsTest extends TestCase
{
    use BuildsLibrary, RefreshDatabase;

    private AccountService $accounts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLibrary();
        $this->accounts = app(AccountService::class);
    }

    /** D5: the original let the only administrator deactivate or demote themselves. */
    public function test_d5_the_last_administrator_cannot_be_suspended_or_demoted(): void
    {
        $this->assertRule('last_admin', fn () => $this->accounts->setStatus($this->admin, $this->admin, AccountStatus::Suspended));
        $this->assertRule('last_admin', fn () => $this->accounts->changeStaffRole($this->admin, $this->admin, Role::Librarian));

        $second = $this->accounts->createStaff($this->admin, 'Lina Second', 'lina@example.test', 'a-long-password', Role::Admin);
        $this->accounts->changeStaffRole($second, $this->admin, Role::Librarian);
        $this->assertSame(Role::Librarian, $this->admin->refresh()->role);
    }

    public function test_d5_the_database_also_refuses_to_lose_the_last_admin(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('at least one active administrator');

        DB::table('users')->where('id', $this->admin->id)->update(['status' => 'suspended']);
        $this->checkConstraints();
    }

    public function test_librarians_manage_members_but_not_staff(): void
    {
        $member = $this->accounts->registerMember($this->librarian, 'Sami Reader', 'Sami@Example.test', 'a-long-password', '20260001', $this->adult);
        $this->assertSame('sami@example.test', $member->email);

        $this->accounts->setStatus($this->librarian, $member, AccountStatus::Suspended, 'Card reported stolen');
        $this->assertSame(AccountStatus::Suspended, $member->refresh()->status);

        $this->assertThrows(fn () => $this->accounts->setStatus($this->librarian, $this->admin, AccountStatus::Suspended), AuthorizationException::class);
        $this->assertThrows(fn () => $this->accounts->createStaff($this->librarian, 'X', 'x@example.test', 'a-long-password', Role::Admin), AuthorizationException::class);
    }

    public function test_suspension_ends_existing_sessions(): void
    {
        $member = $this->member();
        DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $member->id, 'payload' => '', 'last_activity' => time()]);

        $this->accounts->setStatus($this->librarian, $member, AccountStatus::Suspended);

        $this->assertSame(0, DB::table('sessions')->where('user_id', $member->id)->count());
    }

    public function test_duplicate_email_and_card_are_reported_plainly(): void
    {
        $this->accounts->registerMember($this->librarian, 'A', 'a@example.test', 'a-long-password', '20260001', $this->adult);

        $this->assertRule('email_taken', fn () => $this->accounts->registerMember($this->librarian, 'B', 'A@example.test', 'a-long-password', '20260002', $this->adult));
        $this->assertRule('card_taken', fn () => $this->accounts->registerMember($this->librarian, 'B', 'b@example.test', 'a-long-password', '20260001', $this->adult));
    }

    public function test_members_cannot_become_staff_through_a_role_change(): void
    {
        $this->assertRule('role', fn () => $this->accounts->changeStaffRole($this->admin, $this->member(), Role::Librarian));
    }

    public function test_passwords_are_hashed(): void
    {
        $member = $this->accounts->registerMember($this->librarian, 'A', 'a@example.test', 'a-long-password', '20260001', $this->adult);

        $this->assertNotSame('a-long-password', User::query()->find($member->id)->getAuthPassword());
    }

    public function test_desk_password_reset(): void
    {
        $member = $this->member();
        DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $member->id, 'payload' => '', 'last_activity' => time()]);

        $this->accounts->resetPassword($this->librarian, $member, 'a-brand-new-password');

        $this->assertTrue(Hash::check('a-brand-new-password', $member->refresh()->password));
        $this->assertSame(0, DB::table('sessions')->where('user_id', $member->id)->count());
        $this->assertThrows(fn () => $this->accounts->resetPassword($this->librarian, $this->admin, 'x-new-password'), AuthorizationException::class);
        $this->assertThrows(fn () => $this->accounts->resetPassword($member, $member, 'x-new-password'), AuthorizationException::class);
    }
}
