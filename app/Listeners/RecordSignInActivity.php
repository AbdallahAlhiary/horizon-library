<?php

namespace App\Listeners;

use App\Domain\AuditLog;
use App\Domain\Demo\DemoAccounts;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Http\Request;

/**
 * Sign-ins, failures and lockouts go to the audit log with the client IP.
 * In the public demo, where anyone can read the log as the demo administrator,
 * visitors' IP addresses and typed email addresses are left out.
 */
class RecordSignInActivity
{
    public function __construct(private readonly AuditLog $audit, private readonly Request $request) {}

    public function handle(Login|Logout|Failed|Lockout $event): void
    {
        $private = ! DemoAccounts::enabled();
        $ip = $private ? ['ip' => $this->request->ip()] : [];

        match (true) {
            $event instanceof Login => $this->audit->write($this->id($event->user), 'auth.signed_in', 'users', $this->id($event->user), $ip + ['remember' => $event->remember]),
            $event instanceof Logout => $this->audit->write($this->id($event->user), 'auth.signed_out', 'users', $this->id($event->user), $ip),
            $event instanceof Failed => $this->audit->write(null, 'auth.failed', 'users', $this->id($event->user), $ip),
            $event instanceof Lockout => $this->audit->write(null, 'auth.locked_out', 'users', null, $ip + ($private ? [
                'email' => mb_strtolower((string) $event->request->input('email')),
            ] : [])),
        };
    }

    private function id(mixed $user): ?int
    {
        return $user instanceof User ? $user->id : null;
    }
}
