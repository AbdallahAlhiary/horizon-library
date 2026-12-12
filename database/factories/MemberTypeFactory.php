<?php

namespace Database\Factories;

use App\Models\MemberType;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MemberType> */
class MemberTypeFactory extends Factory
{
    protected $model = MemberType::class;

    public function definition(): array
    {
        return [
            'code' => 'adult',
            'name' => 'Adult',
            'loan_days' => 21,
            'max_loans' => 5,
            'max_renewals' => 2,
            'max_holds' => 5,
            'hold_pickup_days' => 3,
            'fine_per_day_minor' => 250,   // JOD 0.250 a day
            'fine_cap_minor' => 5000,      // JOD 5.000 per item at most
            'block_threshold_minor' => 3000,
        ];
    }
}
