<?php

namespace Database\Factories;

use App\Enums\CopyStatus;
use App\Models\Copy;
use App\Models\Title;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Copy> */
class CopyFactory extends Factory
{
    protected $model = Copy::class;

    public function definition(): array
    {
        return [
            'title_id' => Title::factory(),
            'barcode' => 'HL-'.fake()->unique()->numerify('######'),
            'location' => 'Main stacks',
            'status' => CopyStatus::Available,
        ];
    }
}
