<?php

namespace App\Domain\Catalogue;

use App\Domain\AuditLog;
use App\Domain\Circulation\HoldService;
use App\Domain\Guard;
use App\Domain\RuleViolation;
use App\Domain\Transactions;
use App\Enums\CopyStatus;
use App\Models\Copy;
use App\Models\Title;
use App\Models\User;
use Illuminate\Database\QueryException;

/**
 * Physical copies. "On loan" and "on hold shelf" follow from loans and holds
 * and can never be set by hand; a copy in circulation can't be moved to
 * another title or taken out of service until it is back.
 */
final class CopyService
{
    public function __construct(
        private readonly HoldService $holds,
        private readonly AuditLog $audit,
    ) {}

    public function add(User $staff, Title $title, string $barcode, string $location, ?string $note = null): Copy
    {
        Guard::staff($staff);
        $barcode = strtoupper(trim($barcode));

        try {
            return Transactions::run(function () use ($staff, $title, $barcode, $location, $note) {
                Title::query()->lockForUpdate()->findOrFail($title->id);
                $copy = Copy::query()->create([
                    'title_id' => $title->id,
                    'barcode' => $barcode,
                    'location' => trim($location),
                    'note' => $note,
                    'status' => CopyStatus::Available,
                ]);
                $copy = Copy::query()->lockForUpdate()->findOrFail($copy->id);
                // A new copy serves anyone already waiting for the title.
                $this->holds->shelveOrAssign($copy);
                $this->audit->record($staff, 'copy.added', $copy, ['barcode' => $barcode]);

                return $copy;
            });
        } catch (QueryException $e) {
            if (Transactions::violates($e, 'copies_barcode_key')) {
                throw new RuleViolation('barcode_taken', "Another copy already has the barcode {$barcode}.");
            }
            throw $e;
        }
    }

    public function setStatus(User $staff, Copy $copy, CopyStatus $status, ?string $note = null): Copy
    {
        Guard::staff($staff);
        if (! in_array($status, CopyStatus::manual(), true)) {
            throw new RuleViolation('status_not_manual', "{$status->label()} is set by lending or holds, not by hand.");
        }

        return Transactions::run(function () use ($staff, $copy, $status, $note) {
            $title = Title::query()->lockForUpdate()->findOrFail($copy->title_id);
            $copy = Copy::query()->lockForUpdate()->findOrFail($copy->id);
            $this->assertNotInCirculation($copy);

            $from = $copy->status;
            $copy->forceFill(['note' => $note ?? $copy->note])->save();
            if ($status === CopyStatus::Available) {
                $this->holds->shelveOrAssign($copy);
            } else {
                $copy->forceFill(['status' => $status])->save();
            }
            $this->audit->record($staff, 'copy.status_changed', $copy, ['from' => $from->value, 'to' => $copy->status->value]);
            $this->holds->releaseIfUnservable($staff, $title);

            return $copy;
        });
    }

    public function moveToTitle(User $staff, Copy $copy, Title $target): Copy
    {
        Guard::staff($staff);

        return Transactions::run(function () use ($staff, $copy, $target) {
            $ids = collect([$copy->title_id, $target->id])->unique()->sort()->values();
            foreach ($ids as $id) {
                Title::query()->lockForUpdate()->findOrFail($id);
            }
            $copy = Copy::query()->lockForUpdate()->findOrFail($copy->id);
            $this->assertNotInCirculation($copy);

            $from = $copy->title_id;
            $copy->forceFill(['title_id' => $target->id])->save();
            if ($copy->status === CopyStatus::Available) {
                $this->holds->shelveOrAssign($copy->refresh());
            }
            $this->audit->record($staff, 'copy.moved', $copy, ['from_title' => $from, 'to_title' => $target->id]);
            $this->holds->releaseIfUnservable($staff, Title::query()->findOrFail($from));

            return $copy;
        });
    }

    private function assertNotInCirculation(Copy $copy): void
    {
        if ($copy->status === CopyStatus::OnLoan) {
            throw new RuleViolation('in_circulation', 'This copy is on loan. Check it in first.');
        }
        if ($copy->status === CopyStatus::OnHoldShelf) {
            throw new RuleViolation('in_circulation', 'This copy is waiting on the hold shelf. Cancel that hold first.');
        }
    }
}
