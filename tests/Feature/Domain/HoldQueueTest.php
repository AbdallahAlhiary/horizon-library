<?php

namespace Tests\Feature\Domain;

use App\Enums\CopyStatus;
use App\Enums\HoldStatus;
use App\Enums\NoticeKind;
use App\Models\Hold;
use App\Models\Notice;
use Illuminate\Auth\Access\AuthorizationException;
use Tests\Concerns\BuildsLibrary;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class HoldQueueTest extends TestCase
{
    use BuildsLibrary, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLibrary();
    }

    public function test_holds_are_only_placed_when_no_copy_is_on_the_shelf(): void
    {
        $title = $this->titleWithCopies(2);
        $this->lend($this->member(), $title, 1);

        $this->assertRule('copy_available', fn () => $this->holds()->place($this->librarian, $this->member(), $title));
    }

    public function test_titles_with_no_copy_in_circulation_cannot_be_held(): void
    {
        $title = $this->titleWithCopies(1);
        $this->copies()->setStatus($this->librarian, $this->copyOf($title), CopyStatus::Withdrawn);

        $this->assertRule('not_holdable', fn () => $this->holds()->place($this->librarian, $this->member(), $title));
    }

    /** D1: in the original a "Ready" reservation put the copy back to Available, so anyone could take it. */
    public function test_d1_a_returned_copy_waits_on_the_hold_shelf_for_the_first_in_line(): void
    {
        $title = $this->titleWithCopies(1);
        [$borrower, $first, $second, $walkIn] = [$this->member(), $this->member(), $this->member(), $this->member()];
        $this->lend($borrower, $title);
        $this->holds()->place($first, $first, $title);
        $this->travel(1)->minutes();
        $this->holds()->place($second, $second, $title);

        $result = $this->giveBack($title);

        $this->assertSame($first->id, $result->nowReadyFor->member_id);
        $this->assertCopyStatus(CopyStatus::OnHoldShelf, $title);
        $this->assertRule('held_for_another', fn () => $this->lend($walkIn, $title));
        $this->assertRule('held_for_another', fn () => $this->lend($second, $title));

        $loan = $this->lend($first, $title);
        $hold = Hold::query()->where('member_id', $first->id)->firstOrFail();
        $this->assertSame(HoldStatus::Fulfilled, $hold->status);
        $this->assertSame($loan->id, $hold->loan_id);
        $this->assertSame(1, Hold::query()->where('member_id', $second->id)->firstOrFail()->queuePosition());
    }

    public function test_the_member_is_told_when_their_hold_is_ready(): void
    {
        $title = $this->titleWithCopies(1);
        $member = $this->member();
        $this->lend($this->member(), $title);
        $this->holds()->place($member, $member, $title);

        $this->giveBack($title);

        $notice = Notice::query()->where('user_id', $member->id)->firstOrFail();
        $this->assertSame(NoticeKind::HoldReady, $notice->kind);
        $this->assertStringContainsString('until closing on Thursday 5 March', $notice->body);
    }

    public function test_suspended_members_are_skipped_but_keep_their_place(): void
    {
        $title = $this->titleWithCopies(1);
        [$first, $second] = [$this->member(), $this->member()];
        $this->lend($this->member(), $title);
        $this->holds()->place($first, $first, $title);
        $this->travel(1)->minutes();
        $this->holds()->place($second, $second, $title);
        $first->forceFill(['status' => 'suspended'])->save();

        $this->assertSame($second->id, $this->giveBack($title)->nowReadyFor->member_id);
        $this->assertSame(HoldStatus::Waiting, Hold::query()->where('member_id', $first->id)->firstOrFail()->status);
    }

    /** D6: the original allowed a cancelled reservation to become Ready again and never expired one. */
    public function test_d6_uncollected_holds_expire_and_the_copy_moves_on(): void
    {
        $title = $this->titleWithCopies(1);
        [$first, $second] = [$this->member(), $this->member()];
        $this->lend($this->member(), $title);
        $this->holds()->place($first, $first, $title);
        $this->travel(1)->minutes();
        $this->holds()->place($second, $second, $title);
        $this->giveBack($title);

        $this->travelTo(now()->setTimezone('Asia/Amman')->setDate(2026, 3, 5)->setTime(23, 0));
        $this->assertSame(0, $this->holds()->expireOverdueHolds());
        $this->travelTo(now()->setTimezone('Asia/Amman')->setDate(2026, 3, 6)->setTime(0, 1));
        $this->assertSame(1, $this->holds()->expireOverdueHolds());

        $this->assertSame(HoldStatus::Expired, Hold::query()->where('member_id', $first->id)->firstOrFail()->status);
        $this->assertSame(HoldStatus::Ready, Hold::query()->where('member_id', $second->id)->firstOrFail()->status);
        $this->assertTrue(Notice::query()->where('user_id', $first->id)->where('kind', 'hold_expired')->exists());
        $this->assertSame(0, $this->holds()->expireOverdueHolds(), 'running again changes nothing');
    }

    public function test_d6_closed_holds_cannot_be_reopened(): void
    {
        $title = $this->titleWithCopies(1);
        $member = $this->member();
        $this->lend($this->member(), $title);
        $hold = $this->holds()->place($member, $member, $title);
        $this->holds()->cancel($member, $hold);

        $this->assertRule('hold_closed', fn () => $this->holds()->cancel($member, $hold));
        $this->giveBack($title);
        $this->assertCopyStatus(CopyStatus::Available, $title);
    }

    public function test_cancelling_a_ready_hold_passes_the_copy_to_the_next_member(): void
    {
        $title = $this->titleWithCopies(1);
        [$first, $second] = [$this->member(), $this->member()];
        $this->lend($this->member(), $title);
        $hold = $this->holds()->place($first, $first, $title);
        $this->travel(1)->minutes();
        $this->holds()->place($second, $second, $title);
        $this->giveBack($title);

        $this->holds()->cancel($first, $hold->refresh());

        $this->assertSame(HoldStatus::Ready, Hold::query()->where('member_id', $second->id)->firstOrFail()->status);
        $this->assertCopyStatus(CopyStatus::OnHoldShelf, $title);
    }

    public function test_cancelling_the_last_ready_hold_returns_the_copy_to_the_shelf(): void
    {
        $title = $this->titleWithCopies(1);
        $member = $this->member();
        $this->lend($this->member(), $title);
        $hold = $this->holds()->place($member, $member, $title);
        $this->giveBack($title);

        $this->holds()->cancel($this->librarian, $hold->refresh());

        $this->assertCopyStatus(CopyStatus::Available, $title);
    }

    /** D7: the original let a member reserve a title they already had on loan. */
    public function test_d7_members_cannot_hold_a_title_they_are_borrowing(): void
    {
        $title = $this->titleWithCopies(1);
        $member = $this->member();
        $this->lend($member, $title);

        $this->assertRule('already_borrowing', fn () => $this->holds()->place($member, $member, $title));
    }

    public function test_one_open_hold_per_member_and_title(): void
    {
        $title = $this->titleWithCopies(1);
        $member = $this->member();
        $this->lend($this->member(), $title);
        $this->holds()->place($member, $member, $title);

        $this->assertRule('already_holding', fn () => $this->holds()->place($member, $member, $title));
    }

    public function test_hold_limit(): void
    {
        $this->adult->update(['max_holds' => 2]);
        $member = $this->member();
        $titles = collect(range(1, 3))->map(function () {
            $title = $this->titleWithCopies(1);
            $this->lend($this->member(), $title);

            return $title;
        });
        $this->holds()->place($member, $member, $titles[0]);
        $this->holds()->place($member, $member, $titles[1]);

        $this->assertRule('hold_limit', fn () => $this->holds()->place($member, $member, $titles[2]));
    }

    public function test_members_cannot_place_or_cancel_holds_for_someone_else(): void
    {
        $title = $this->titleWithCopies(1);
        [$member, $other] = [$this->member(), $this->member()];
        $this->lend($this->member(), $title);
        $hold = $this->holds()->place($other, $other, $title);

        $this->assertThrows(fn () => $this->holds()->place($member, $other, $title), AuthorizationException::class);
        $this->assertThrows(fn () => $this->holds()->cancel($member, $hold), AuthorizationException::class);
    }

    public function test_renewal_is_refused_while_someone_is_waiting(): void
    {
        $title = $this->titleWithCopies(1);
        $borrower = $this->member();
        $loan = $this->lend($borrower, $title);
        $waiting = $this->member();
        $this->holds()->place($waiting, $waiting, $title);

        $this->assertRule('holds_waiting', fn () => $this->circulation()->renew($borrower, $loan));
    }

    public function test_a_new_copy_goes_straight_to_the_queue(): void
    {
        $title = $this->titleWithCopies(1);
        $member = $this->member();
        $this->lend($this->member(), $title);
        $this->holds()->place($member, $member, $title);

        $copy = $this->copies()->add($this->librarian, $title, 'NEW-0001', 'New arrivals');

        $this->assertSame(CopyStatus::OnHoldShelf, $copy->refresh()->status);
        $this->assertSame(HoldStatus::Ready, Hold::query()->where('member_id', $member->id)->firstOrFail()->status);
    }

    public function test_a_repaired_copy_goes_to_the_queue_before_the_shelf(): void
    {
        $title = $this->titleWithCopies(2);
        $this->copies()->setStatus($this->librarian, $this->copyOf($title, 2), CopyStatus::InRepair);
        $this->lend($this->member(), $title, 1);
        $member = $this->member();
        $this->holds()->place($member, $member, $title);

        $this->copies()->setStatus($this->librarian, $this->copyOf($title, 2), CopyStatus::Available);

        $this->assertCopyStatus(CopyStatus::OnHoldShelf, $title, 2);
    }

    public function test_holds_are_cancelled_and_members_told_when_the_last_lendable_copy_goes(): void
    {
        $title = $this->titleWithCopies(2);
        $this->copies()->setStatus($this->librarian, $this->copyOf($title, 1), CopyStatus::InRepair);
        $this->lend($this->member(), $title, 2);
        [$first, $second] = [$this->member(), $this->member()];
        $this->holds()->place($first, $first, $title);
        $this->holds()->place($second, $second, $title);

        // A copy is still on loan: the queue stays.
        $this->copies()->setStatus($this->librarian, $this->copyOf($title, 1), CopyStatus::Withdrawn);
        $this->assertSame(2, Hold::query()->where('status', HoldStatus::Waiting)->count());

        // The loaned copy comes back and goes to the first in line; then it is lost from the shelf.
        $this->giveBack($title, 2);
        $this->holds()->cancel($first, Hold::query()->where('member_id', $first->id)->firstOrFail());
        $this->assertSame(HoldStatus::Ready, Hold::query()->where('member_id', $second->id)->firstOrFail()->status);
        $this->holds()->cancel($this->librarian, Hold::query()->where('member_id', $second->id)->firstOrFail());
        $third = $this->member();
        $this->copies()->setStatus($this->librarian, $this->copyOf($title, 2), CopyStatus::InRepair);
        $this->holds()->place($third, $third, $title);
        $this->copies()->setStatus($this->librarian, $this->copyOf($title, 2), CopyStatus::Lost);

        $hold = Hold::query()->where('member_id', $third->id)->firstOrFail();
        $this->assertSame(HoldStatus::Cancelled, $hold->status);
        $this->assertNotNull($hold->closed_at);
        $this->assertDatabaseHas('notices', ['user_id' => $third->id, 'kind' => 'hold_cancelled']);
        $this->assertDatabaseHas('audit_events', ['action' => 'hold.cancelled', 'subject_id' => $hold->id]);
    }

    public function test_moving_the_only_copy_away_cancels_the_waiting_holds(): void
    {
        $title = $this->titleWithCopies(1);
        $this->copies()->setStatus($this->librarian, $this->copyOf($title), CopyStatus::InRepair);
        $member = $this->member();
        $this->holds()->place($member, $member, $title);

        $this->copies()->moveToTitle($this->librarian, $this->copyOf($title), $this->titleWithCopies(1));

        $this->assertSame(HoldStatus::Cancelled, Hold::query()->where('member_id', $member->id)->firstOrFail()->status);
        $this->assertDatabaseHas('notices', ['user_id' => $member->id, 'kind' => 'hold_cancelled']);
    }
}
