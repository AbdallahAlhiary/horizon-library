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
