<?php

namespace App\Domain\Fines;

use App\Domain\AuditLog;
use App\Domain\Guard;
use App\Domain\Money;
use App\Domain\RuleViolation;
use App\Domain\Transactions;
use App\Enums\SettlementKind;
use App\Models\Fine;
use App\Models\FineSettlement;
use App\Models\User;

/**
 * Payments and waivers. Fines and settlements are never edited; a mistaken
 * payment is corrected by a waiver with a note, so the
 * history always adds up.
 */
final class FineService
{
    public function __construct(private readonly AuditLog $audit) {}

    public function recordPayment(User $staff, Fine $fine, int $amountMinor): FineSettlement
    {
        Guard::staff($staff);

        return $this->settle($staff, $fine, SettlementKind::Payment, $amountMinor, null);
    }

    /** Only an administrator may forgive an amount; the written reason is kept with the waiver and in the audit log. */
    public function waive(User $admin, Fine $fine, int $amountMinor, string $note): FineSettlement
    {
        Guard::admin($admin);
        $staff = $admin;
        $note = trim($note);
        if (mb_strlen($note) < 5) {
            throw new RuleViolation('waiver_note', 'Explain the waiver in a short note (at least 5 characters).');
        }

        return $this->settle($staff, $fine, SettlementKind::Waiver, $amountMinor, $note);
    }

    private function settle(User $staff, Fine $fine, SettlementKind $kind, int $amountMinor, ?string $note): FineSettlement
    {
        if ($amountMinor <= 0) {
            throw new RuleViolation('amount', 'Enter an amount greater than zero.');
        }

        return Transactions::run(function () use ($staff, $fine, $kind, $amountMinor, $note) {
            $fine = Fine::query()->lockForUpdate()->findOrFail($fine->id);
            $outstanding = $fine->outstandingMinor();
            if ($amountMinor > $outstanding) {
                throw new RuleViolation('amount', 'Only '.Money::format($outstanding).' is outstanding on this fine.');
            }

            $settlement = FineSettlement::query()->create([
                'fine_id' => $fine->id,
                'kind' => $kind,
                'amount_minor' => $amountMinor,
                'recorded_by' => $staff->id,
                'note' => $note,
                'recorded_at' => now(),
            ]);
            $this->audit->record($staff, "fine.{$kind->value}", $fine, ['amount_minor' => $amountMinor, 'note' => $note]);

            return $settlement;
        });
    }
}
