<?php

namespace Tests\Feature\Domain;

use App\Enums\CopyStatus;
use App\Models\AuditEvent;
use App\Models\Fine;
use App\Models\LibraryClosure;
use App\Models\Loan;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsLibrary;
use Tests\TestCase;

class CheckoutTest extends TestCase
{
    use BuildsLibrary, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLibrary();
    }

    public function test_lending_a_copy_snapshots_the_rules_and_sets_the_due_date(): void
    {
        $member = $this->member();
        $title = $this->titleWithCopies(1);

        $loan = $this->lend($member, $title);

        $this->assertSame('2026-03-23', $loan->due_on->toDateString());
        $this->assertSame(250, $loan->fine_per_day_minor);
        $this->assertSame(5000, $loan->fine_cap_minor);
        $this->assertSame($this->librarian->id, $loan->issued_by);
        $this->assertCopyStatus(CopyStatus::OnLoan, $title);
        $this->assertTrue(AuditEvent::query()->where('action', 'loan.issued')->where('subject_id', $loan->id)->exists());
    }

    public function test_due_dates_skip_closure_days(): void
    {
        LibraryClosure::query()->create(['closed_on' => '2026-03-23', 'reason' => 'Public holiday']);
        LibraryClosure::query()->create(['closed_on' => '2026-03-24', 'reason' => 'Public holiday']);

        $loan = $this->lend($this->member(), $this->titleWithCopies());

        $this->assertSame('2026-03-25', $loan->due_on->toDateString());
    }

    public function test_barcodes_are_matched_case_insensitively(): void
    {
        $title = $this->titleWithCopies();
        $loan = $this->circulation()->checkout($this->librarian, $this->member(), " t{$title->id}-1 ");

        $this->assertNotNull($loan->id);
    }

    public function test_members_cannot_issue_loans(): void
    {
        $member = $this->member();
        $title = $this->titleWithCopies();

        $this->expectException(AuthorizationException::class);
        $this->circulation()->checkout($member, $member, "T{$title->id}-1");
    }

    public function test_suspended_members_cannot_borrow_even_with_an_override(): void
    {
        $member = $this->member(['status' => 'suspended']);
        $title = $this->titleWithCopies();

        $this->assertRule('account_suspended', fn () => $this->lend($member, $title, override: 'Manager agreed'));
    }

    public function test_staff_accounts_cannot_borrow(): void
    {
        $this->assertRule('not_a_member', fn () => $this->circulation()
            ->checkout($this->librarian, $this->admin, 'T'.$this->titleWithCopies()->id.'-1'));
    }

    public function test_unknown_barcode(): void
    {
        $this->assertRule('unknown_copy', fn () => $this->circulation()->checkout($this->librarian, $this->member(), 'NOPE-1'));
    }

    public function test_a_copy_cannot_be_lent_twice(): void
    {
        $title = $this->titleWithCopies();
        $this->lend($this->member(), $title);

        $this->assertRule('already_on_loan', fn () => $this->lend($this->member(), $title));
    }

    public function test_copies_out_of_service_cannot_be_lent(): void
    {
        $title = $this->titleWithCopies();
        $this->copies()->setStatus($this->librarian, $this->copyOf($title), CopyStatus::InRepair);

        $this->assertRule('not_loanable', fn () => $this->lend($this->member(), $title));
    }

    /** D2: the original let a member borrow nine items while owing JOD 59.50. */
    public function test_d2_loan_limit_blocks_until_overridden_with_a_reason(): void
    {
        $member = $this->member();
        foreach (range(1, 5) as $i) {
            $this->lend($member, $this->titleWithCopies());
        }
        $sixth = $this->titleWithCopies();

        $this->assertRule('loan_limit', fn () => $this->lend($member, $sixth));
        $this->assertRule('override_reason', fn () => $this->lend($member, $sixth, override: 'ok'));

        $loan = $this->lend($member, $sixth, override: 'Exam week, agreed by manager');
        $this->assertSame('Exam week, agreed by manager', $loan->override_reason);
        $audit = AuditEvent::query()->where('action', 'loan.issued')->where('subject_id', $loan->id)->firstOrFail();
        $this->assertSame(['loan_limit'], $audit->details['overridden']);
    }

    public function test_d2_overdue_items_block_new_loans(): void
    {
        $member = $this->member();
        $this->lend($member, $this->titleWithCopies());
        $this->travel(22)->days();

        $this->assertRule('overdue_items', fn () => $this->lend($member, $this->titleWithCopies()));
    }

    public function test_d2_unpaid_fines_at_the_threshold_block_new_loans(): void
    {
        $member = $this->member();
        $title = $this->titleWithCopies();
        $this->lend($member, $title);
        $this->travel(21 + 12)->days();      // 12 days late: 12 x 0.250 = JOD 3.000, the threshold
        $result = $this->giveBack($title);
        $this->assertSame(3000, $result->fine->amount_minor);

        $this->assertRule('fines_owed', fn () => $this->lend($member, $this->titleWithCopies()));

        $this->fines()->recordPayment($this->librarian, $result->fine, 1);
        $loan = $this->lend($member, $this->titleWithCopies());
        $this->assertNull($loan->override_reason);
    }

    public function test_override_reason_is_not_stored_when_nothing_was_overridden(): void
    {
        $loan = $this->lend($this->member(), $this->titleWithCopies(), override: 'Not needed here');

        $this->assertNull($loan->override_reason);
    }

    public function test_rule_changes_do_not_rewrite_existing_loans(): void
    {
        $member = $this->member();
        $title = $this->titleWithCopies();
        $this->lend($member, $title);
        $this->adult->update(['fine_per_day_minor' => 1000, 'fine_cap_minor' => 50000]);
        $this->travel(21 + 4)->days();

        $fine = $this->giveBack($title)->fine;

        $this->assertSame(1000, $fine->amount_minor);     // 4 x 0.250, the rate when it was borrowed
        $this->assertSame(1, Fine::query()->count());
        $this->assertSame(0, Loan::query()->open()->count());
    }
}
