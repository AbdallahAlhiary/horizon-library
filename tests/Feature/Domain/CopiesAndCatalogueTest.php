<?php

namespace Tests\Feature\Domain;

use App\Domain\Catalogue\TitleService;
use App\Enums\CopyStatus;
use App\Models\Title;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsLibrary;
use Tests\TestCase;

class CopiesAndCatalogueTest extends TestCase
{
    use BuildsLibrary, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLibrary();
    }

    /** D4: the original let staff mark a copy Borrowed with no loan, or move a loaned copy to another book. */
    public function test_d4_circulation_statuses_cannot_be_set_by_hand(): void
    {
        $title = $this->titleWithCopies();

        $this->assertRule('status_not_manual', fn () => $this->copies()->setStatus($this->librarian, $this->copyOf($title), CopyStatus::OnLoan));
        $this->assertRule('status_not_manual', fn () => $this->copies()->setStatus($this->librarian, $this->copyOf($title), CopyStatus::OnHoldShelf));
    }

    public function test_d4_a_loaned_copy_cannot_change_status_or_title(): void
    {
        $title = $this->titleWithCopies();
        $this->lend($this->member(), $title);
        $other = $this->titleWithCopies();

        $this->assertRule('in_circulation', fn () => $this->copies()->setStatus($this->librarian, $this->copyOf($title), CopyStatus::Lost));
        $this->assertRule('in_circulation', fn () => $this->copies()->moveToTitle($this->librarian, $this->copyOf($title), $other));
    }

    public function test_an_available_copy_can_move_to_another_title(): void
    {
        [$a, $b] = [$this->titleWithCopies(), $this->titleWithCopies()];

        $copy = $this->copies()->moveToTitle($this->librarian, $this->copyOf($a), $b);

        $this->assertSame($b->id, $copy->title_id);
    }

    public function test_barcodes_are_unique(): void
    {
        $title = $this->titleWithCopies();
        $this->copies()->add($this->librarian, $title, 'hl-0001', 'Stacks');

        $this->assertRule('barcode_taken', fn () => $this->copies()->add($this->librarian, $title, 'HL-0001', 'Stacks'));
    }

    public function test_titles_are_searchable_by_words_prefixes_authors_and_isbn(): void
    {
        $service = app(TitleService::class);
        $ddia = $service->create($this->librarian, [
            'isbn13' => '978-1-4493-7332-0', 'title' => 'Designing Data-Intensive Applications', 'publisher' => "O'Reilly Media",
        ], ['Martin Kleppmann'], ['Databases', 'Distributed systems']);
        $service->create($this->librarian, ['title' => 'The Left Hand of Darkness'], ['Ursula K. Le Guin'], ['Science fiction']);

        $this->assertSame([$ddia->id], Title::query()->search('designing data')->pluck('id')->all());
        $this->assertSame([$ddia->id], Title::query()->search('kleppm')->pluck('id')->all());
        $this->assertSame([$ddia->id], Title::query()->search('9781449373320')->pluck('id')->all());
        $this->assertSame([$ddia->id], Title::query()->search('distributed')->pluck('id')->all());
        $this->assertCount(1, Title::query()->search('le guin')->get());
        $this->assertCount(0, Title::query()->search('kleppmann darkness')->get());
        $this->assertCount(2, Title::query()->search('  ')->get());
    }

    public function test_isbn_check_digits_are_verified(): void
    {
        $service = app(TitleService::class);

        $this->assertRule('isbn', fn () => $service->create($this->librarian, ['isbn13' => '9781449373321', 'title' => 'X'], ['A. Author']));
        $service->create($this->librarian, ['isbn13' => '9781449373320', 'title' => 'X'], ['A. Author']);
        $this->assertRule('isbn_taken', fn () => $service->create($this->librarian, ['isbn13' => '9781449373320', 'title' => 'Y'], ['A. Author']));
    }

    public function test_authors_keep_their_credit_order_and_sort_names(): void
    {
        $title = app(TitleService::class)->create($this->librarian, ['title' => 'Database System Concepts'],
            ['Abraham Silberschatz', 'Henry F. Korth', 'S. Sudarshan']);

        $this->assertSame(['Abraham Silberschatz', 'Henry F. Korth', 'S. Sudarshan'], $title->authors()->pluck('name')->all());
        $this->assertSame('le guin, ursula k.', TitleService::sortName('Ursula K. Le Guin'));
        $this->assertSame('van rossum, guido', TitleService::sortName('Guido van Rossum'));
        $this->assertSame('austen, jane', TitleService::sortName('Austen, Jane'));

        app(TitleService::class)->update($this->librarian, $title, ['edition' => '7th'], ['S. Sudarshan', 'Abraham Silberschatz']);
        $this->assertSame(['S. Sudarshan', 'Abraham Silberschatz'], $title->authors()->pluck('name')->all());
    }
}
