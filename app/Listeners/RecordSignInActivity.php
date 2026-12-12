<?php

namespace App\Listeners;

use App\Domain\AuditLog;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Http\Request;

/** Sign-ins, failures and lockouts go to the audit log with the client IP. */
class RecordSignInActivity
{
    public function __construct(private readonly AuditLog $audit, private readonly Request $request) {}

    public function handle(Login|Logout|Failed|Lockout $event): void
    {
        $ip = ['ip' => $this->request->ip()];

        match (true) {
            $event instanceof Login => $this->audit->write($this->id($event->user), 'auth.signed_in', 'users', $this->id($event->user), $ip + ['remember' => $event->remember]),
            $event instanceof Logout => $this->audit->write($this->id($event->user), 'auth.signed_out', 'users', $this->id($event->user), $ip),
            $event instanceof Failed => $this->audit->write(null, 'auth.failed', 'users', $this->id($event->user), $ip),
            $event instanceof Lockout => $this->audit->write(null, 'auth.locked_out', 'users', null, $ip + [
                'email' => mb_strtolower((string) $event->request->input('email')),
            ]),
        };
    }

    private function id(mixed $user): ?int
    {
        return $user instanceof User ? $user->id : null;
    }
}
