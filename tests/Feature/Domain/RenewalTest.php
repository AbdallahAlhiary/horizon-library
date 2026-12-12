<?php

namespace Tests\Feature\Domain;

use App\Models\Loan;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsLibrary;
use Tests\TestCase;

class RenewalTest extends TestCase
{
    use BuildsLibrary, RefreshDatabase;

    private Loan $loan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLibrary();
        $this->loan = $this->lend($this->member(), $this->titleWithCopies());
    }

    public function test_renewal_starts_a_fresh_period_from_today(): void
    {
        $this->travel(10)->days();

        $loan = $this->circulation()->renew($this->loan->member, $this->loan);

        $this->assertSame('2026-04-02', $loan->due_on->toDateString());
        $this->assertSame(1, $loan->renewals);
    }

    public function test_renewing_on_the_day_of_issue_is_refused_as_pointless(): void
    {
        $this->assertRule('renewal_too_early', fn () => $this->circulation()->renew($this->loan->member, $this->loan));
    }

    public function test_renewal_limit(): void
    {
        $this->travel(5)->days();
        $this->circulation()->renew($this->loan->member, $this->loan);
        $this->travel(5)->days();
        $this->circulation()->renew($this->loan->member, $this->loan);
        $this->travel(5)->days();

        $this->assertRule('renewal_limit', fn () => $this->circulation()->renew($this->loan->member, $this->loan));
    }

    public function test_overdue_items_cannot_be_renewed(): void
    {
        $this->travel(22)->days();

        $this->assertRule('overdue', fn () => $this->circulation()->renew($this->librarian, $this->loan));
    }

    public function test_returned_items_cannot_be_renewed(): void
    {
        $this->circulation()->checkin($this->librarian, $this->loan->copy->barcode);

        $this->assertRule('loan_closed', fn () => $this->circulation()->renew($this->librarian, $this->loan));
    }

    public function test_only_the_borrower_or_staff_can_renew(): void
    {
        $this->travel(5)->days();

        $this->expectException(AuthorizationException::class);
        $this->circulation()->renew($this->member(), $this->loan);
    }
}
