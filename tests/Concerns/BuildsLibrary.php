<?php

namespace Tests\Concerns;

use App\Domain\Catalogue\CopyService;
use App\Domain\Circulation\CirculationService;
use App\Domain\Circulation\HoldService;
use App\Domain\Fines\FineService;
use App\Domain\RuleViolation;
use App\Enums\CopyStatus;
use App\Models\Copy;
use App\Models\Loan;
use App\Models\MemberType;
use App\Models\Title;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

trait BuildsLibrary
{
    protected User $librarian;

    protected User $admin;

    protected MemberType $adult;

    protected function setUpLibrary(): void
    {
        // A fixed weekday morning in Amman, so due dates are predictable.
        $this->travelTo(CarbonImmutable::parse('2026-03-02 10:00', 'Asia/Amman'));
        $this->adult = MemberType::factory()->create();
        $this->admin = User::factory()->admin()->create(['name' => 'Rana Admin']);
        $this->librarian = User::factory()->librarian()->create(['name' => 'Omar Desk']);
    }

    protected function member(array $attributes = [], ?MemberType $type = null): User
    {
        return User::factory()->ofType($type ?? $this->adult)->create($attributes);
    }

    /** A title with the given number of available copies, barcodes T{id}-1, T{id}-2, ... */
    protected function titleWithCopies(int $copies = 1, array $attributes = []): Title
    {
        $title = Title::factory()->create($attributes);
        for ($i = 1; $i <= $copies; $i++) {
            Copy::factory()->create(['title_id' => $title->id, 'barcode' => "T{$title->id}-{$i}"]);
        }

        return $title;
    }

    protected function copyOf(Title $title, int $n = 1): Copy
    {
        return Copy::query()->where('barcode', "T{$title->id}-{$n}")->firstOrFail();
    }

    protected function circulation(): CirculationService
    {
        return app(CirculationService::class);
    }

    protected function holds(): HoldService
    {
        return app(HoldService::class);
    }

    protected function fines(): FineService
    {
        return app(FineService::class);
    }

    protected function copies(): CopyService
    {
        return app(CopyService::class);
    }

    protected function lend(User $member, Title $title, int $n = 1, ?string $override = null): Loan
    {
        return $this->circulation()->checkout($this->librarian, $member, "T{$title->id}-{$n}", $override);
    }

    protected function giveBack(Title $title, int $n = 1)
    {
        return $this->circulation()->checkin($this->librarian, "T{$title->id}-{$n}");
    }

    protected function assertCopyStatus(CopyStatus $expected, Title $title, int $n = 1): void
    {
        $this->assertSame($expected, $this->copyOf($title, $n)->status);
    }

    /** Run the deferred consistency triggers now (tests never commit). */
    protected function checkConstraints(): void
    {
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');
        DB::statement('SET CONSTRAINTS ALL DEFERRED');
    }

    protected function assertRule(string $reason, callable $action): void
    {
        try {
            $action();
        } catch (RuleViolation $e) {
            $this->assertSame($reason, $e->reason, "Expected rule {$reason}, got {$e->reason}: {$e->getMessage()}");

            return;
        }
        $this->fail("Expected the {$reason} rule to refuse the action.");
    }
}
