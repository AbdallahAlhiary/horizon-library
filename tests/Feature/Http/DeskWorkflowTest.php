<?php

namespace Tests\Feature\Http;

use App\Enums\CopyStatus;
use App\Models\AuditEvent;
use App\Models\Loan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsLibrary;
use Tests\TestCase;

/** The desk through HTTP: what a librarian sees and what each form does. */
class DeskWorkflowTest extends TestCase
{
    use BuildsLibrary, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLibrary();
    }

    public function test_a_card_number_opens_the_member_and_a_name_lists_matches(): void
    {
        $layla = $this->member(['name' => 'Layla Nasser', 'card_number' => '2026000001']);
        $this->member(['name' => 'Layla Haddad']);

        $this->actingAs($this->librarian)->get(route('desk', ['find' => '2026000001']))
            ->assertInertia(fn (Assert $page) => $page->component('desk/index')
                ->where('member.id', $layla->id)
                ->where('member.standing.loans', 0)
                ->where('matches', []));

        $this->get(route('desk', ['find' => 'layla']))
            ->assertInertia(fn (Assert $page) => $page->where('member', null)->has('matches', 2));
    }

    public function test_lending_records_the_loan_and_says_when_it_is_due(): void
    {
        $member = $this->member();
        $title = $this->titleWithCopies(1, ['title' => 'Dune']);

        $this->actingAs($this->librarian)
            ->post(route('desk.checkout'), ['member_id' => $member->id, 'barcode' => strtolower("t{$title->id}-1")])
            ->assertRedirect(route('desk', ['member' => $member->id]))
            ->assertSessionHas('inertia.flash_data.toast.message', fn (string $m) => str_starts_with($m, "Lent \"Dune\" to {$member->name}. Due back "));

        $this->assertSame(CopyStatus::OnLoan, $this->copyOf($title)->status);
    }

    public function test_a_blocked_loan_is_refused_until_a_reason_is_given(): void
    {
        $member = $this->member();
        $old = $this->titleWithCopies(1);
        $this->lend($member, $old);
        $this->travel(30)->days();
        $title = $this->titleWithCopies(1);
        $barcode = "T{$title->id}-1";

        $this->actingAs($this->librarian)->from(route('desk', ['member' => $member->id]))
            ->post(route('desk.checkout'), ['member_id' => $member->id, 'barcode' => $barcode])
            ->assertSessionHasErrors('rule')
            ->assertSessionHas('rule', ['reason' => 'overdue_items', 'overridable' => true]);
        $this->assertSame(1, Loan::query()->open()->count());

        $this->post(route('desk.checkout'), ['member_id' => $member->id, 'barcode' => $barcode, 'override_reason' => 'Returning it tomorrow, agreed'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Returning it tomorrow, agreed', Loan::query()->latest('id')->first()->override_reason);
    }

    public function test_a_late_return_reports_the_fine_and_the_next_hold(): void
    {
        $title = $this->titleWithCopies(1, ['title' => 'Sapiens']);
        $borrower = $this->member();
        $waiting = $this->member(['name' => 'Maha Qasem']);
        $this->lend($borrower, $title);
        $this->holds()->place($waiting, $waiting, $title);
        $this->travel(25)->days();

        $this->actingAs($this->librarian)->from(route('desk'))
            ->post(route('desk.checkin'), ['barcode' => "T{$title->id}-1"])
            ->assertRedirect(route('desk'))
            ->assertSessionHas('inertia.flash_data.checkin', fn (array $c) => $c['title'] === 'Sapiens'
                && $c['days_overdue'] > 0
                && $c['fine'] !== null
                && $c['hold_for']['name'] === 'Maha Qasem');

        $this->assertSame(CopyStatus::OnHoldShelf, $this->copyOf($title)->status);
    }

    public function test_an_unknown_barcode_is_explained(): void
    {
        $this->actingAs($this->librarian)->from(route('desk'))
            ->post(route('desk.checkin'), ['barcode' => 'NOPE-1'])
            ->assertSessionHasErrors(['rule' => 'No copy has the barcode NOPE-1.']);
    }

    public function test_librarians_take_payments_but_only_administrators_waive(): void
    {
        $member = $this->member();
        $title = $this->titleWithCopies(1);
        $this->lend($member, $title);
        $this->travel(30)->days();
        $fine = $this->giveBack($title)->fine;

        $this->actingAs($this->librarian)->post(route('fines.payments.store', $fine), ['amount' => '0.500'])
            ->assertSessionHasNoErrors();
        $this->assertSame($fine->amount_minor - 500, $fine->fresh()->outstandingMinor());

        $this->post(route('admin.fines.waivers.store', $fine), ['amount' => '0.100', 'note' => 'Goodwill'])->assertForbidden();

        $this->actingAs($this->admin)->post(route('admin.fines.waivers.store', $fine), ['amount' => '0.100'])
            ->assertSessionHasErrors('note');
        $this->post(route('admin.fines.waivers.store', $fine), ['amount' => '0.100', 'note' => 'Book was damaged before loan'])
            ->assertSessionHasNoErrors();

        $waiver = AuditEvent::query()->where('action', 'fine.waiver')->sole();
        $this->assertSame($this->admin->id, $waiver->actor_id);
        $this->assertSame('Book was damaged before loan', $waiver->details['note']);
    }

    public function test_payments_must_be_written_as_dinars(): void
    {
        $member = $this->member();
        $title = $this->titleWithCopies(1);
        $this->lend($member, $title);
        $this->travel(30)->days();
        $fine = $this->giveBack($title)->fine;

        $this->actingAs($this->librarian)->post(route('fines.payments.store', $fine), ['amount' => '1,5'])
            ->assertSessionHasErrors(['amount' => 'Enter an amount in dinars, for example 1.250.']);
        $this->post(route('fines.payments.store', $fine), ['amount' => '999.000'])
            ->assertSessionHasErrors('rule');
    }

    public function test_hold_shelf_and_overdue_lists_show_real_records(): void
    {
        $title = $this->titleWithCopies(1);
        $member = $this->member();
        $this->lend($member, $title);
        $this->travel(30)->days();

        $this->actingAs($this->librarian)->get(route('overdue'))
            ->assertInertia(fn (Assert $page) => $page->component('desk/overdue')
                ->has('loans', 1)
                ->where('loans.0.member.id', $member->id));
        $this->get(route('hold-shelf'))
            ->assertInertia(fn (Assert $page) => $page->component('desk/hold-shelf')->has('holds', 0));
    }
}
