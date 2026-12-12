<?php

namespace Database\Factories;

use App\Models\Title;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Title> */
class TitleFactory extends Factory
{
    protected $model = Title::class;

    public function definition(): array
    {
        return [
            'title' => rtrim(fake()->unique()->sentence(3), '.'),
            'publisher' => fake()->company(),
            'published_year' => fake()->numberBetween(1950, 2026),
            'language' => 'en',
        ];
    }
}
