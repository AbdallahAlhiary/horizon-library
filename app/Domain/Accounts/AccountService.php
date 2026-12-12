<?php

namespace App\Domain\Accounts;

use App\Domain\AuditLog;
use App\Domain\Demo\DemoAccounts;
use App\Domain\Guard;
use App\Domain\RuleViolation;
use App\Domain\Transactions;
use App\Enums\AccountStatus;
use App\Enums\Role;
use App\Models\MemberType;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Member and staff accounts. Staff register members (there is no public
 * sign-up); only administrators manage staff. The last active administrator
 * cannot be suspended or demoted, here or directly in the database.
 */
final class AccountService
{
    public function __construct(private readonly AuditLog $audit) {}

    public function registerMember(User $staff, string $name, string $email, string $password, string $cardNumber, MemberType $type): User
    {
        Guard::staff($staff);

        return $this->uniqueGuard(fn () => Transactions::run(function () use ($staff, $name, $email, $password, $cardNumber, $type) {
            $user = (new User)->forceFill([
                'name' => trim($name),
                'email' => Str::lower(trim($email)),
                'password' => $password,
                'role' => Role::Member,
                'status' => AccountStatus::Active,
                'card_number' => $cardNumber,
                'member_type_id' => $type->id,
            ]);
            $user->save();
            $this->audit->record($staff, 'account.member_registered', $user, ['member_type' => $type->code]);

            return $user;
        }));
    }

    public function createStaff(User $admin, string $name, string $email, string $password, Role $role): User
    {
        Guard::admin($admin);
        if (! $role->isStaff()) {
            throw new RuleViolation('role', 'Staff accounts are librarians or administrators.');
        }

        return $this->uniqueGuard(fn () => Transactions::run(function () use ($admin, $name, $email, $password, $role) {
            $user = (new User)->forceFill([
                'name' => trim($name),
                'email' => Str::lower(trim($email)),
                'password' => $password,
                'role' => $role,
                'status' => AccountStatus::Active,
            ]);
            $user->save();
            $this->audit->record($admin, 'account.staff_created', $user, ['role' => $role->value]);

            return $user;
        }));
    }

    /** Switch a staff account between librarian and administrator. */
    public function changeStaffRole(User $admin, User $user, Role $role): User
    {
        Guard::admin($admin);
        DemoAccounts::assertChangeable($user);
        if (! $role->isStaff() || ! $user->isStaff()) {
            throw new RuleViolation('role', 'Only staff accounts change between librarian and administrator.');
        }

        return Transactions::run(function () use ($admin, $user, $role) {
            $user = $this->lockWithAdmins($user);
            Guard::admin(User::query()->findOrFail($admin->id));   // still an admin now that the rows are locked
            if ($user->role === $role) {
                return $user;
            }
            $this->assertAnotherAdminRemains($user, staysAdmin: $role === Role::Admin);
            $from = $user->role;
            $user->forceFill(['role' => $role])->save();
            $this->audit->record($admin, 'account.role_changed', $user, ['from' => $from->value, 'to' => $role->value]);

            return $user;
        });
    }

    /**
     * Suspend or reactivate an account. Suspension signs the person out
     * everywhere. Librarians may suspend members; only administrators may
     * change staff accounts.
     */
    public function setStatus(User $actor, User $user, AccountStatus $status, ?string $reason = null): User
    {
        Guard::staff($actor);
        DemoAccounts::assertChangeable($user);
        if ($user->isStaff() && ! $actor->isAdmin()) {
            throw new AuthorizationException('Only an administrator can change a staff account.');
        }

        return Transactions::run(function () use ($actor, $user, $status, $reason) {
            $user = $this->lockWithAdmins($user);
            $fresh = User::query()->findOrFail($actor->id);
            Guard::staff($fresh);
            if ($user->isStaff() && ! $fresh->isAdmin()) {
                throw new AuthorizationException('Only an administrator can change a staff account.');
            }
            if ($user->status === $status) {
                return $user;
            }
            if ($status === AccountStatus::Suspended) {
                $this->assertAnotherAdminRemains($user, staysAdmin: false);
            }
            $user->forceFill(['status' => $status, 'remember_token' => Str::random(60)])->save();
            if ($status === AccountStatus::Suspended) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }
            $this->audit->record($actor, $status === AccountStatus::Suspended ? 'account.suspended' : 'account.reactivated',
                $user, array_filter(['reason' => $reason ? trim($reason) : null]));

            return $user;
        });
    }

    /**
     * Set a new password at the desk (the app sends no email). Librarians may
     * do this for members; staff passwords need an administrator. The person
     * is signed out everywhere.
     */
    public function resetPassword(User $actor, User $user, string $password): User
    {
        Guard::staff($actor);
        DemoAccounts::assertChangeable($user);
        if ($user->isStaff() && ! $actor->isAdmin()) {
            throw new AuthorizationException('Only an administrator can reset a staff password.');
        }

        return Transactions::run(function () use ($actor, $user, $password) {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $this->audit->record($actor, 'account.password_reset', $user);

            return $user;
        });
    }

    /** Lock the target and every active administrator, so two admins can't demote each other at once. */
    private function lockWithAdmins(User $user): User
    {
        User::query()->where('role', Role::Admin)->where('status', AccountStatus::Active)
            ->orderBy('id')->lockForUpdate()->pluck('id');

        return User::query()->lockForUpdate()->findOrFail($user->id);
    }

    private function assertAnotherAdminRemains(User $user, bool $staysAdmin): void
    {
        if ($staysAdmin || $user->role !== Role::Admin || $user->status !== AccountStatus::Active) {
            return;
        }
        $others = User::query()->where('role', Role::Admin)->where('status', AccountStatus::Active)
            ->where('id', '<>', $user->id)->count();
        if ($others === 0) {
            throw new RuleViolation('last_admin', 'This is the only active administrator. Make another administrator first.');
        }
    }

    private function uniqueGuard(\Closure $work): User
    {
        try {
            return $work();
        } catch (QueryException $e) {
            if (Transactions::violates($e, 'users_email_unique')) {
                throw new RuleViolation('email_taken', 'An account with this email address already exists.');
            }
            if (Transactions::violates($e, 'users_card_number_key')) {
                throw new RuleViolation('card_taken', 'Another member already has this library card number.');
            }
            throw $e;
        }
    }
}
