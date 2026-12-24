<?php

namespace Tests\Feature\Http;

use App\Domain\Reports\LibraryOverview;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsLibrary;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/** The overview counts what happened, and only that. */
class OverviewTest extends TestCase
{
    use BuildsLibrary, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLibrary();
    }

    public function test_the_figures_match_the_loans_holds_and_fines_behind_them(): void
    {
        $this->travelTo('2026-06-01 09:00:00');
        $late = $this->titleWithCopies(1, ['title' => 'Late']);
        $back = $this->titleWithCopies(1, ['title' => 'Back']);
        $wanted = $this->titleWithCopies(1, ['title' => 'Wanted']);
        $reader = $this->member();
        $this->lend($reader, $late);
        $this->lend($reader, $back);
        $this->travel(5)->days();
        $this->giveBack($back);
        $other = $this->member();
        $this->travel(20)->days();
        $this->lend($other, $wanted);
        $waiter = $this->member();
        $this->holds()->place($waiter, $waiter, $wanted);

        $this->actingAs($this->librarian)->get(route('overview'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('overview/index')
                ->where('today.open_loans', 2)
                ->where('today.overdue', 1)
                ->where('today.waiting', 1)
                ->has('dueBack', 2)
                ->where('dueBack.0.title', 'Late')
                ->where('dueBack.1.waiting', 1)
                ->has('flow', LibraryOverview::DAYS)
                ->where('flow', fn ($days) => $days->sum('lent') === 3 && $days->sum('returned') === 1)
                ->where('punctuality', ['on_time' => 1, 'late' => 0])
                ->where('rhythm', fn ($cells) => $cells->sum('count') === 4));
    }

    public function test_an_evening_loan_counts_on_the_librarys_own_day(): void
    {
        // 22:30 UTC on the 1st is already the 2nd in Amman.
        $this->travelTo('2026-06-01 22:30:00');
        $this->lend($this->member(), $this->titleWithCopies(1));

        $flow = collect(app(LibraryOverview::class)->flow())->keyBy('day');
        $this->assertSame(1, $flow['2026-06-02']['lent']);
        $this->assertSame(0, $flow['2026-06-01']['lent']);
    }

    public function test_it_is_quiet_on_the_first_day(): void
    {
        $this->actingAs($this->librarian)->get(route('overview'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('today.open_loans', 0)->where('dueBack', []));
    }

    public function test_members_cannot_open_it(): void
    {
        $this->actingAs($this->member())->get(route('overview'))->assertForbidden();
    }
}
