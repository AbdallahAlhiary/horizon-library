<?php

namespace Tests\Feature\Http;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Route;
use PDOException;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class DatabaseOutageTest extends TestCase
{
    use RefreshDatabase;

    private function failWith(string $sqlState): void
    {
        Route::middleware('web')->get('/_outage', function () use ($sqlState) {
            $pdo = new PDOException("SQLSTATE[$sqlState]: connection failure");
            $pdo->errorInfo = [$sqlState, 7, 'connection failure'];

            throw new QueryException('pgsql', 'select 1', [], $pdo);
        });
    }

    public function test_an_unreachable_database_is_a_temporary_503_with_retry_after(): void
    {
        config(['app.debug' => false]);
        $this->failWith('08006');

        $this->get('/_outage')
            ->assertStatus(503)
            ->assertHeader('Retry-After', '30')
            ->assertInertia(fn ($page) => $page->component('error')->where('status', 503));

        $this->getJson('/_outage')
            ->assertStatus(503)
            ->assertHeader('Retry-After', '30')
            ->assertJsonPath('message', 'The library system is briefly unavailable.');
    }

    public function test_a_database_that_is_still_starting_is_also_a_503(): void
    {
        $this->failWith('57P03');

        $this->get('/_outage')->assertStatus(503);
    }

    public function test_other_query_errors_stay_500(): void
    {
        $this->failWith('23505');

        $this->get('/_outage')->assertStatus(500)->assertHeaderMissing('Retry-After');
    }
}
