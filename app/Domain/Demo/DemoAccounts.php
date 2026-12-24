<?php

namespace App\Domain\Demo;

use App\Domain\RuleViolation;
use App\Models\User;

/**
 * The public demonstration's shared sign-ins.
 *
 * With DEMO_MODE on, the three published accounts cannot be renamed, given a
 * new email or password, put behind two-factor, suspended or demoted, by
 * anyone. Otherwise one visitor could lock the next one out.
 */
final class DemoAccounts
{
    /** The published demo sign-ins, as created by the demo seeder. */
    public const EMAILS = ['member@horizon.test', 'librarian@horizon.test', 'admin@horizon.test'];

    public const MESSAGE = 'Demo accounts stay as they are so every visitor can sign in. The demo resets every day.';

    public static function enabled(): bool
    {
        return (bool) config('library.demo_mode');
    }

    /**
     * What a visitor needs to sign in to the public demo, or null when the
     * accounts are not meant to be listed.
     *
     * @return array{password: string, accounts: list<array{role: string, email: string, name: string}>}|null
     */
    public static function signIn(): ?array
    {
        $password = self::password();
        if (! config('library.show_demo_accounts') || $password === null) {
            return null;
        }

        return [
            'password' => $password,
            'accounts' => [
                ['role' => 'Member', 'email' => 'member@horizon.test', 'name' => 'Layla Nasser'],
                ['role' => 'Librarian', 'email' => 'librarian@horizon.test', 'name' => 'Omar Khalil'],
                ['role' => 'Administrator', 'email' => 'admin@horizon.test', 'name' => 'Rana Haddad'],
            ],
        ];
    }

    /** The seeder's password: DEMO_PASSWORD, or "password" outside production. */
    private static function password(): ?string
    {
        $password = config('library.demo_password');

        return is_string($password) && $password !== '' ? $password : (app()->isProduction() ? null : 'password');
    }

    public static function isProtected(?User $user): bool
    {
        return self::enabled() && $user !== null && in_array(mb_strtolower($user->email), self::EMAILS, true);
    }

    /** @throws RuleViolation */
    public static function assertChangeable(User $user): void
    {
        if (self::isProtected($user)) {
            throw new RuleViolation('demo_account', self::MESSAGE);
        }
    }
}
