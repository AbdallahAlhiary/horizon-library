<?php

namespace Tests\Feature;

use App\Enums\CopyStatus;
use App\Enums\HoldStatus;
use App\Models\Copy;
use App\Models\Hold;
use App\Models\Loan;
use App\Models\User;
use Database\Seeders\DemoLibrarySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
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

    public function test_it_refuses_to_seed_over_existing_accounts(): void
    {
        User::factory()->create();

        $this->expectException(RuntimeException::class);
        $this->seed(DemoLibrarySeeder::class);
    }
}
