<?php

namespace Tests\Feature;

use App\Domain\RuleViolation;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RuleViolationResponseTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Route::middleware('web')->post('/_test/refuse', fn () => throw new RuleViolation('loan_limit', 'At the limit.', true));
    }

    public function test_forms_get_the_message_back_as_a_validation_error()
    {
        $this->from('/somewhere')->post('/_test/refuse', ['barcode' => 'X1'])
            ->assertRedirect('/somewhere')
            ->assertSessionHasErrors(['rule' => 'At the limit.'])
            ->assertSessionHas('rule', ['reason' => 'loan_limit', 'overridable' => true])
            ->assertSessionHasInput('barcode', 'X1');
    }

    public function test_json_clients_get_a_422_with_the_reason()
    {
        $this->postJson('/_test/refuse')
            ->assertStatus(422)
            ->assertExactJson(['message' => 'At the limit.', 'reason' => 'loan_limit', 'overridable' => true]);
    }
}
