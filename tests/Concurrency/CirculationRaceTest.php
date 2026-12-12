<?php

namespace Tests\Concurrency;

use App\Domain\Accounts\AccountService;
use App\Domain\Circulation\CirculationService;
use App\Domain\Circulation\HoldService;
use App\Domain\Fines\FineService;
use App\Enums\HoldStatus;
use App\Enums\Role;
use App\Models\Fine;
use App\Models\Hold;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CirculationRaceTest extends RaceTestCase
{
    public function test_eight_desks_lending_one_copy_produce_one_loan(): void
    {
        $title = $this->titleWithCopies(1);
        $members = collect(range(1, 8))->map(fn () => $this->member());

        $outcomes = $this->race($members->map(fn (User $m) => fn () => app(CirculationService::class)
            ->checkout($this->librarian, $m, "T{$title->id}-1") ? 'lent' : '')->all());

        $this->assertNoErrors($outcomes);
        $this->assertSame(1, count(array_keys($outcomes, 'lent')));
        $this->assertSame(7, count(array_keys($outcomes, 'refused:already_on_loan')));
        $this->assertSame(1, Loan::query()->count());
    }

    public function test_simultaneous_loans_to_one_member_respect_the_limit(): void
    {
        $member = $this->member();
        foreach (range(1, 4) as $i) {
            $this->lend($member, $this->titleWithCopies());
        }
        $titles = collect(range(1, 6))->map(fn () => $this->titleWithCopies());

        $outcomes = $this->race($titles->map(fn ($t) => fn () => app(CirculationService::class)
            ->checkout($this->librarian, $member, "T{$t->id}-1") ? 'lent' : '')->all());

        $this->assertNoErrors($outcomes);
        $this->assertSame(1, count(array_keys($outcomes, 'lent')));
        $this->assertSame(5, Loan::query()->open()->where('member_id', $member->id)->count());
    }

    public function test_holds_placed_together_while_the_copy_comes_back_keep_one_queue(): void
    {
        $title = $this->titleWithCopies(1);
        $this->lend($this->member(), $title);
        $members = collect(range(1, 6))->map(fn () => $this->member());

        $workers = $members->map(fn (User $m) => fn () => app(HoldService::class)->place($m, $m, $title) ? 'held' : '')->all();
        $workers[] = fn () => app(CirculationService::class)->checkin($this->librarian, "T{$title->id}-1") ? 'returned' : '';
        $outcomes = $this->race($workers);

        $this->assertNoErrors($outcomes);
        $this->assertContains('returned', $outcomes);
        $held = count(array_keys($outcomes, 'held'));
        $this->assertSame($held, Hold::query()->count());
        // Holds placed after the return found the copy on the shelf and were refused, never queued behind it.
        $this->assertSame(count($members) - $held, count(array_keys($outcomes, 'refused:copy_available')));
        $ready = Hold::query()->where('status', HoldStatus::Ready)->get();
        $this->assertLessThanOrEqual(1, $ready->count());
        if ($ready->count() === 1) {
            $first = Hold::query()->orderBy('placed_at')->orderBy('id')->first();
            $this->assertSame($first->id, $ready->first()->id, 'the earliest hold gets the copy');
        }
    }

    public function test_two_admins_demoting_each_other_leave_one_admin(): void
    {
        $other = app(AccountService::class)->createStaff($this->admin, 'Second Admin', 'second@example.test', 'a-long-password', Role::Admin);
        $a = $this->admin;

        $outcomes = $this->race([
            fn () => app(AccountService::class)->changeStaffRole($a, $other, Role::Librarian) ? 'demoted' : '',
            fn () => app(AccountService::class)->changeStaffRole($other, $a, Role::Librarian) ? 'demoted' : '',
        ]);

        $this->assertNoErrors($outcomes);
        $this->assertSame(1, User::query()->where('role', 'admin')->where('status', 'active')->count());
        // Whoever goes second has just lost admin rights, so the request is denied.
        $this->assertEqualsCanonicalizing(['demoted', 'denied'], $outcomes);
    }

    public function test_simultaneous_payments_never_overpay_a_fine(): void
    {
        $title = $this->titleWithCopies();
        $this->lend($this->member(), $title);
        DB::table('loans')->update(['due_on' => now()->subDays(10)->toDateString(), 'loaned_at' => now()->subDays(31)]);
        $fine = $this->giveBack($title)->fine;     // 10 x 0.250 = 2.500

        $outcomes = $this->race(array_fill(0, 6, fn () => app(FineService::class)
            ->recordPayment($this->librarian, $fine, 1000) ? 'paid' : ''));

        $this->assertNoErrors($outcomes);
        $this->assertSame(2, count(array_keys($outcomes, 'paid')));
        $this->assertSame(500, Fine::query()->find($fine->id)->outstandingMinor());
    }
}
