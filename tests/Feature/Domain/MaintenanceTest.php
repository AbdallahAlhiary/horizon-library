<?php

namespace Tests\Feature\Domain;

use App\Domain\Maintenance\MaintenanceRunner;
use App\Enums\HoldStatus;
use App\Models\Hold;
use App\Models\Notice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsLibrary;
use Tests\TestCase;

class MaintenanceTest extends TestCase
{
    use BuildsLibrary, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLibrary();
    }

    public function test_reminders_are_sent_once_however_often_it_runs(): void
    {
        $member = $this->member();
        $this->lend($member, $this->titleWithCopies());
        $runner = app(MaintenanceRunner::class);

        $this->travel(20)->days();                        // due in one day
        $this->assertSame(['expired_holds' => 0, 'due_soon' => 1, 'overdue' => 0], $runner->run());
        $this->assertSame(['expired_holds' => 0, 'due_soon' => 0, 'overdue' => 0], $runner->run());

        $this->travel(3)->days();                         // two days late
        $this->assertSame(1, $runner->run()['overdue']);
        $this->assertSame(0, $runner->run()['overdue']);
        $this->assertSame(2, Notice::query()->where('user_id', $member->id)->count());
    }

    public function test_the_command_expires_holds(): void
    {
        $title = $this->titleWithCopies();
        $member = $this->member();
        $this->lend($this->member(), $title);
        $this->holds()->place($member, $member, $title);
        $this->giveBack($title);
        $this->travel(5)->days();

        $this->artisan('library:maintain')->expectsOutputToContain('Expired 1 holds')->assertSuccessful();

        $this->assertSame(HoldStatus::Expired, Hold::query()->firstOrFail()->status);
    }

    public function test_stale_maintenance_runs_after_the_next_request(): void
    {
        $runner = app(MaintenanceRunner::class);
        $this->assertTrue($runner->isStale());
        $runner->run();
        $this->assertFalse($runner->isStale());

        $this->travel(61)->minutes();
        $this->assertTrue($runner->isStale());

        $this->withoutDefer();   // in production this runs after the response is sent
        $this->get(route('login'))->assertOk();

        $this->assertFalse($runner->isStale());
        $this->assertSame(1, DB::table('maintenance_runs')->count());
    }
}
