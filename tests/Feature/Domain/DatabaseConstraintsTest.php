<?php

namespace Tests\Feature\Domain;

use App\Models\Fine;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsLibrary;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * The rules hold even if application code is bypassed. Each test writes
 * straight to the tables the way a buggy script or a hand-edited row would.
 */
class DatabaseConstraintsTest extends TestCase
{
    use BuildsLibrary, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLibrary();
    }

    public function test_a_copy_cannot_be_marked_on_loan_without_a_loan(): void
    {
        $title = $this->titleWithCopies();

        $this->expectDatabaseRefusal('open loan = f');
        DB::table('copies')->where('id', $this->copyOf($title)->id)->update(['status' => 'on_loan']);
        $this->checkConstraints();
    }

    public function test_a_loaned_copy_cannot_be_put_back_on_the_shelf(): void
    {
        $title = $this->titleWithCopies();
        $this->lend($this->member(), $title);

        $this->expectDatabaseRefusal('open loan = t');
        DB::table('copies')->where('id', $this->copyOf($title)->id)->update(['status' => 'available']);
        $this->checkConstraints();
    }

    public function test_a_loaned_copy_cannot_move_title(): void
    {
        $title = $this->titleWithCopies();
        $this->lend($this->member(), $title);
        $other = $this->titleWithCopies();

        $this->expectDatabaseRefusal('cannot change title');
        DB::table('copies')->where('id', $this->copyOf($title)->id)->update(['title_id' => $other->id]);
    }

    public function test_two_open_loans_for_one_copy_are_impossible(): void
    {
        $title = $this->titleWithCopies();
        $loan = $this->lend($this->member(), $title);

        $this->expectDatabaseRefusal('loans_one_open_per_copy');
        DB::table('loans')->insert(collect($loan->getAttributes())->except(['id'])->all());
    }

    public function test_fines_and_audit_history_are_append_only(): void
    {
        $title = $this->titleWithCopies();
        $this->lend($this->member(), $title);
        $this->travel(30)->days();
        $fine = $this->giveBack($title)->fine;

        // The app role may update rows in general, so the trigger is what stops this.
        try {
            DB::transaction(fn () => DB::table('fines')->where('id', $fine->id)->update(['amount_minor' => 1]));
            $this->fail('History change was accepted.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('append-only', $e->getMessage());
        }

        // Deleting history is not even granted to the app role.
        foreach ([
            fn () => DB::table('fines')->where('id', $fine->id)->delete(),
            fn () => DB::table('audit_events')->delete(),
        ] as $attempt) {
            try {
                DB::transaction($attempt);
                $this->fail('History change was accepted.');
            } catch (QueryException $e) {
                $this->assertSame('42501', $e->getCode(), $e->getMessage());
            }
        }
        $this->assertSame(2250, Fine::query()->find($fine->id)->amount_minor);
    }

    public function test_even_the_schema_owner_cannot_delete_history(): void
    {
        $owner = DB::connection('pgsql_migrations');
        $owner->beginTransaction();
        try {
            $owner->table('audit_events')->insert(['action' => 'test', 'subject_type' => 'test']);
            $owner->table('audit_events')->where('action', 'test')->delete();
            $this->fail('The owner deleted an audit event.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('append-only', $e->getMessage());
        } finally {
            $owner->rollBack();
            $owner->disconnect();
        }
    }

    public function test_the_app_role_cannot_change_the_schema_or_bypass_triggers(): void
    {
        $this->assertNotSame(
            config('database.connections.pgsql.username'),
            config('database.connections.pgsql_migrations.username'),
            'Tests must run with a separate app role.',
        );

        foreach ([
            'TRUNCATE audit_events',
            'ALTER TABLE fines DISABLE TRIGGER fines_append_only',
            'DROP TABLE loans',
            'CREATE TABLE intruder (id int)',
            'DELETE FROM migrations',
        ] as $sql) {
            try {
                DB::transaction(fn () => DB::statement($sql));
                $this->fail("The app role was allowed: {$sql}");
            } catch (QueryException $e) {
                $this->assertSame('42501', $e->getCode(), $sql.': '.$e->getMessage());
            }
        }
    }

    public function test_settlements_cannot_exceed_the_fine_even_directly(): void
    {
        $title = $this->titleWithCopies();
        $this->lend($this->member(), $title);
        $this->travel(25)->days();
        $fine = $this->giveBack($title)->fine;

        $this->expectDatabaseRefusal('exceeds');
        DB::table('fine_settlements')->insert([
            'fine_id' => $fine->id, 'kind' => 'payment', 'amount_minor' => $fine->amount_minor + 1, 'recorded_by' => $this->librarian->id,
        ]);
    }

    public function test_a_ready_hold_must_name_a_copy_and_a_deadline(): void
    {
        $title = $this->titleWithCopies();
        $member = $this->member();

        $this->expectDatabaseRefusal('holds_check');
        DB::table('holds')->insert(['title_id' => $title->id, 'member_id' => $member->id, 'status' => 'ready']);
    }

    public function test_members_need_a_card_and_type(): void
    {
        $this->expectDatabaseRefusal('users_member_fields');
        DB::table('users')->insert(['name' => 'X', 'email' => 'x@example.test', 'password' => 'x', 'role' => 'member']);
    }

    private function expectDatabaseRefusal(string $message): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage($message);
    }
}
