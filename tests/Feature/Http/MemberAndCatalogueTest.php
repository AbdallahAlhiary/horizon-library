<?php

namespace Tests\Feature\Http;

use App\Enums\CopyStatus;
use App\Models\Notice;
use App\Models\Title;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsLibrary;
use Tests\TestCase;

class MemberAndCatalogueTest extends TestCase
{
    use BuildsLibrary, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLibrary();
    }

    public function test_the_portal_shows_only_the_members_own_records_and_explains_renewals(): void
    {
        $me = $this->member(['name' => 'Layla Nasser']);
        $someone = $this->member();
        $mine = $this->titleWithCopies(1, ['title' => 'Mine']);
        $theirs = $this->titleWithCopies(1, ['title' => 'Theirs']);
        $this->lend($me, $mine);
        $this->lend($someone, $theirs);
        $waiter = $this->member();
        $this->holds()->place($waiter, $waiter, $mine);

        $this->actingAs($me)->get(route('portal'))
            ->assertInertia(fn (Assert $page) => $page->component('portal/index')
                ->has('loans', 1)
                ->where('loans.0.title.title', 'Mine')
                ->where('loans.0.renew_refusal', 'Another member is waiting for this title, so it cannot be renewed.')
                ->where('member.id', $me->id)
                ->missing('loans.1'));
    }

    public function test_renewing_from_the_portal_moves_the_due_date(): void
    {
        $me = $this->member();
        $title = $this->titleWithCopies(1);
        $loan = $this->lend($me, $title);
        $this->travel(10)->days();

        $this->actingAs($me)->post(route('loans.renew', $loan))->assertSessionHasNoErrors();
        $this->assertSame(1, $loan->fresh()->renewals);
    }

    public function test_members_place_holds_for_themselves_and_read_refusals_in_their_own_words(): void
    {
        $me = $this->member();
        $title = $this->titleWithCopies(1);
        $this->lend($this->member(), $title);

        $this->actingAs($me)->post(route('holds.store', $title))->assertSessionHasNoErrors();
        $this->post(route('holds.store', $title))->assertSessionHasErrors(['rule' => 'You already have a hold on this title.']);

        $available = $this->titleWithCopies(1);
        $this->post(route('holds.store', $available))
            ->assertSessionHasErrors(['rule' => 'A copy is on the shelf now, so it can be borrowed straight away.']);
    }

    public function test_staff_place_holds_by_card_number(): void
    {
        $member = $this->member(['card_number' => '2026123456']);
        $title = $this->titleWithCopies(1);
        $this->lend($this->member(), $title);

        $this->actingAs($this->librarian)->post(route('holds.store', $title), ['card_number' => '0000000000'])
            ->assertSessionHasErrors(['rule' => 'No member has that card number.']);
        $this->post(route('holds.store', $title), ['card_number' => '2026123456'])->assertSessionHasNoErrors();
        $this->assertSame(1, $member->holds()->count());
    }

    public function test_marking_notices_read_touches_only_my_notices(): void
    {
        $me = $this->member();
        $other = $this->member();
        foreach ([$me, $other] as $u) {
            Notice::query()->create(['user_id' => $u->id, 'kind' => 'overdue', 'body' => 'Late', 'dedupe_key' => "t{$u->id}"]);
        }

        $this->actingAs($me)->post(route('notices.read'));

        $this->assertNotNull(Notice::query()->where('user_id', $me->id)->value('read_at'));
        $this->assertNull(Notice::query()->where('user_id', $other->id)->value('read_at'));
    }

    public function test_catalogue_search_and_availability_are_accurate(): void
    {
        $this->titleWithCopies(2, ['title' => 'The Left Hand of Darkness']);
        $out = $this->titleWithCopies(1, ['title' => 'The Dispossessed']);
        $this->lend($this->member(), $out);

        $this->actingAs($this->member())->get(route('catalogue.index', ['q' => 'darkness']))
            ->assertInertia(fn (Assert $page) => $page->component('catalogue/index')
                ->where('titles.total', 1)
                ->where('titles.data.0.availability.state', 'available')
                ->where('titles.data.0.availability.available', 2));

        $this->get(route('catalogue.index', ['available' => 1]))
            ->assertInertia(fn (Assert $page) => $page->where('titles.total', 1));
    }

    public function test_members_never_see_who_has_a_copy(): void
    {
        $title = $this->titleWithCopies(1);
        $this->lend($this->member(['name' => 'Private Person']), $title);

        $this->actingAs($this->member())->get(route('catalogue.show', $title))
            ->assertInertia(fn (Assert $page) => $page->component('catalogue/show')
                ->missing('title.copies.0.borrower')
                ->missing('title.copies.0.note')
                ->where('queue', null));

        $this->actingAs($this->librarian)->get(route('catalogue.show', $title))
            ->assertInertia(fn (Assert $page) => $page->where('title.copies.0.borrower.name', 'Private Person'));
    }

    public function test_staff_add_and_edit_titles_and_copies(): void
    {
        $this->actingAs($this->librarian)->post(route('titles.store'), [
            'title' => 'A Wizard of Earthsea', 'authors' => ['Ursula K. Le Guin'], 'language' => 'en',
            'isbn13' => '978-0-547-77374-2', 'subjects' => ['Fantasy'],
        ])->assertSessionHasNoErrors();
        $title = Title::query()->where('title', 'A Wizard of Earthsea')->sole();
        $this->assertSame('9780547773742', $title->isbn13);

        $this->post(route('titles.store'), ['title' => 'Bad', 'authors' => ['X'], 'language' => 'en', 'isbn13' => '9780547773743'])
            ->assertSessionHasErrors(['isbn13' => 'This ISBN-13 has a wrong check digit.']);

        $this->put(route('titles.update', $title), ['title' => 'A Wizard of Earthsea', 'subtitle' => 'Earthsea 1', 'authors' => ['Ursula K. Le Guin'], 'language' => 'en'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Earthsea 1', $title->fresh()->subtitle);

        $this->post(route('copies.store', $title), ['barcode' => 'hl-90001', 'location' => 'Fiction'])->assertSessionHasNoErrors();
        $copy = $title->copies()->sole();
        $this->assertSame('HL-90001', $copy->barcode);

        $this->patch(route('copies.update', $copy), ['status' => 'in_repair', 'note' => 'Spine loose'])->assertSessionHasNoErrors();
        $this->assertSame(CopyStatus::InRepair, $copy->fresh()->status);
        $this->patch(route('copies.update', $copy), ['status' => 'on_loan'])->assertSessionHasErrors('status');
    }

    public function test_registering_a_member_checks_card_and_email(): void
    {
        $this->member(['card_number' => '2026999999', 'email' => 'taken@example.test']);

        $this->actingAs($this->librarian)->post(route('members.store'), [
            'name' => 'New Reader', 'email' => 'taken@example.test', 'card_number' => '2026999999',
            'member_type_id' => $this->adult->id, 'password' => 'a-long-password',
        ])->assertSessionHasErrors(['email' => 'An account with this email already exists.', 'card_number' => 'Another member already has this card number.']);

        $this->post(route('members.store'), [
            'name' => 'New Reader', 'email' => 'new@example.test', 'card_number' => '2026888888',
            'member_type_id' => $this->adult->id, 'password' => 'a-long-password',
        ])->assertSessionHasNoErrors();
    }
}
