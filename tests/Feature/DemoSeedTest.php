<?php

namespace Tests\Feature;

use App\Enums\CopyStatus;
use App\Enums\HoldStatus;
use App\Models\Copy;
use App\Models\Hold;
use App\Models\Loan;
use App\Models\User;
use Database\Seeders\DemoLibrarySeeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class DemoSeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_always_shows_each_circulation_state(): void
    {
        $this->seed(DemoLibrarySeeder::class);
        DB::statement('SET CONSTRAINTS ALL IMMEDIATE');

        $today = now()->setTimezone('Asia/Amman')->toDateString();
        $this->assertTrue(Loan::query()->open()->where('due_on', '<', $today)->exists(), 'an overdue loan');
        $this->assertTrue(Loan::query()->open()->whereBetween('due_on', [$today, now()->addDays(2)->toDateString()])->exists(), 'a loan due soon');
        $this->assertSame(1, Hold::query()->where('status', HoldStatus::Ready)->count());
        $this->assertSame(2, Hold::query()->where('status', HoldStatus::Waiting)->count());
        $this->assertSame(1, Copy::query()->where('status', CopyStatus::OnHoldShelf)->count());
        $this->assertSame(1000, DB::table('fines')->sum('amount_minor') - DB::table('fine_settlements')->sum('amount_minor'));
        $this->assertSame(1, User::query()->where('role', 'admin')->count());
        $this->assertTrue(User::query()->where('email', 'member@horizon.test')->exists());
    }

    public function test_the_history_never_contradicts_itself(): void
    {
        $this->seed(DemoLibrarySeeder::class);

        $twice = DB::table('loans')->join('copies', 'copies.id', '=', 'loans.copy_id')
            ->groupBy('member_id', 'title_id')->havingRaw('count(*) > 1')->select('member_id', 'title_id')->get();
        $this->assertCount(0, $twice, 'nobody borrows the same title twice');

        $overlaps = DB::table('loans as a')->join('loans as b', fn ($j) => $j->on('a.copy_id', '=', 'b.copy_id')->on('a.id', '<', 'b.id'))
            ->whereRaw('tstzrange(a.loaned_at, a.returned_at) && tstzrange(b.loaned_at, b.returned_at)')->count();
        $this->assertSame(0, $overlaps, 'no copy is in two places at once');
        $this->assertSame(0, DB::table('loans')->where('returned_at', '>', now())->count());
        $this->assertGreaterThan(150, DB::table('loans')->whereNotNull('returned_at')->count(), 'enough history for the charts');
    }

    public function test_a_demo_rebuilt_at_night_still_shows_a_library_open_by_day(): void
    {
        $this->travelTo('2026-12-23 23:40:00'); // 02:40 in Amman
        $this->seed(DemoLibrarySeeder::class);

        $hours = DB::table('loans')->selectRaw("extract(hour from loaned_at at time zone 'Asia/Amman')::int as hour")->distinct()->pluck('hour');
        $this->assertGreaterThanOrEqual(9, $hours->min());
        $this->assertLessThanOrEqual(18, $hours->max());
        $this->assertSame(0, DB::table('loans')->where('loaned_at', '>', now())->count());
    }

    public function test_it_refuses_to_seed_over_existing_accounts(): void
    {
        User::factory()->create();

        $this->expectException(RuntimeException::class);
        $this->seed(DemoLibrarySeeder::class);
    }
}
