<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\MemberTypeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property int $loan_days
 * @property int $max_loans
 * @property int $max_renewals
 * @property int $max_holds
 * @property int $hold_pickup_days
 * @property int $fine_per_day_minor
 * @property int $fine_cap_minor
 * @property int $block_threshold_minor
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read int|null $members_count
 */
class MemberType extends Model
{
    /** @use HasFactory<MemberTypeFactory> */
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'loan_days' => 'integer',
            'max_loans' => 'integer',
            'max_renewals' => 'integer',
            'max_holds' => 'integer',
            'hold_pickup_days' => 'integer',
            'fine_per_day_minor' => 'integer',
            'fine_cap_minor' => 'integer',
            'block_threshold_minor' => 'integer',
        ];
    }

    /** @return HasMany<User, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
