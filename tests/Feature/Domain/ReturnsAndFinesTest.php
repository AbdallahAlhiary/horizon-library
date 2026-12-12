<?php

namespace Tests\Feature\Domain;

use App\Domain\Circulation\CirculationService;
use App\Enums\CopyStatus;
use App\Models\AuditEvent;
use App\Models\Fine;
use App\Models\LibraryClosure;
use App\Models\Notice;
use Illuminate\Auth\Access\AuthorizationException;
use Tests\Concerns\BuildsLibrary;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class ReturnsAndFinesTest extends TestCase
{
    use BuildsLibrary, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLibrary();
    }

    public function test_on_time_return_has_no_fine_and_shelves_the_copy(): void
    {
        $title = $this->titleWithCopies();
        $this->lend($this->member(), $title);
        $this->travelTo(now()->setTimezone('Asia/Amman')->setDate(2026, 3, 23)->setTime(21, 0));

        $result = $this->giveBack($title);

        $this->assertSame(0, $result->daysOverdue);
        $this->assertNull($result->fine);
        $this->assertNotNull($result->loan->returned_at);
        $this->assertSame($this->librarian->id, $result->loan->returned_by);
        $this->assertCopyStatus(CopyStatus::Available, $title);
    }

    public function test_late_days_are_counted_in_library_time(): void
    {
        $title = $this->titleWithCopies();
        $this->lend($this->member(), $title);
        // 00:30 on the 24th in Amman is still the 23rd in UTC; it is one day late.
        $this->travelTo(now()->setTimezone('Asia/Amman')->setDate(2026, 3, 24)->setTime(0, 30));

        $this->assertSame(1, $this->giveBack($title)->daysOverdue);
    }

    public function test_days_the_library_was_closed_are_not_counted_late(): void
    {
        $title = $this->titleWithCopies();
        $loan = $this->lend($this->member(), $title);
        $this->assertSame('2026-03-23', $loan->due_on->toDateString());
        foreach (['2026-03-20', '2026-03-25', '2026-03-26', '2026-04-30'] as $day) {
            LibraryClosure::query()->create(['closed_on' => $day, 'reason' => 'Closed']);
        }
        // Four calendar days after the due date, two of them closed.
        $this->travelTo(now()->setTimezone('Asia/Amman')->setDate(2026, 3, 27)->setTime(12, 0));

        $result = $this->giveBack($title);

        $this->assertSame(2, $result->daysOverdue);
        $this->assertSame(2 * $loan->fine_per_day_minor, $result->fine->amount_minor);
    }

    /** D3: the original accepted any return date, producing JOD 1,444 for one book. */
    public function test_d3_fines_are_capped_per_item(): void
    {
        $member = $this->member();
        $title = $this->titleWithCopies();
        $this->lend($member, $title);
        $this->travel(21 + 400)->days();

        $result = $this->giveBack($title);

        $this->assertSame(5000, $result->fine->amount_minor);
        $this->assertSame(400, $result->fine->days_overdue);
        $notice = Notice::query()->where('user_id', $member->id)->where('kind', 'fine_assessed')->firstOrFail();
        $this->assertStringContainsString('JOD 5.000', $notice->body);
    }

    public function test_d3_the_return_time_is_always_the_server_clock(): void
    {
        // The service has no way to pass a return date: the signature only takes a barcode.
        $method = new \ReflectionMethod(CirculationService::class, 'checkin');
        $this->assertSame(['staff', 'barcode'], array_map(fn ($p) => $p->getName(), $method->getParameters()));
    }

    public function test_returning_something_that_is_not_out(): void
    {
        $title = $this->titleWithCopies();

        $this->assertRule('not_on_loan', fn () => $this->giveBack($title));
    }

    public function test_members_cannot_check_items_in(): void
    {
        $member = $this->member();
        $title = $this->titleWithCopies();
        $this->lend($member, $title);

        $this->expectException(AuthorizationException::class);
        $this->circulation()->checkin($member, "T{$title->id}-1");
    }

    public function test_payments_and_waivers_never_exceed_the_fine(): void
    {
        $fine = $this->overdueFine(8);   // 8 x 0.250 = 2.000

        $this->fines()->recordPayment($this->librarian, $fine, 1500);
        $this->assertRule('amount', fn () => $this->fines()->recordPayment($this->librarian, $fine, 501));
        $this->assertRule('amount', fn () => $this->fines()->recordPayment($this->librarian, $fine, 0));
        $this->assertRule('waiver_note', fn () => $this->fines()->waive($this->admin, $fine, 500, ' '));
        $this->fines()->waive($this->admin, $fine, 500, 'Book was returned through the drop box on time');

        $this->assertSame(0, $fine->refresh()->outstandingMinor());
    }

    public function test_members_cannot_record_payments(): void
    {
        $fine = $this->overdueFine(4);

        $this->expectException(AuthorizationException::class);
        $this->fines()->recordPayment($fine->member, $fine, 100);
    }

    private function overdueFine(int $days): Fine
    {
        $title = $this->titleWithCopies();
        $this->lend($this->member(), $title);
        $this->travel(21 + $days)->days();

        return $this->giveBack($title)->fine;
    }

    public function test_only_administrators_can_waive_fines(): void
    {
        $fine = $this->overdueFine(4);

        $this->assertThrows(fn () => $this->fines()->waive($this->librarian, $fine, 100, 'Returned through the drop box'), AuthorizationException::class);
        $this->assertSame(1000, $fine->refresh()->outstandingMinor());

        $this->fines()->waive($this->admin, $fine, 100, 'Returned through the drop box');
        $audit = AuditEvent::query()->where('action', 'fine.waiver')->firstOrFail();
        $this->assertSame($this->admin->id, $audit->actor_id);
        $this->assertSame('Returned through the drop box', $audit->details['note']);
    }
}
