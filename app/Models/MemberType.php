<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Loan rules for a group of members (for example undergraduates or staff).
 *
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
 */
class MemberType extends Model
{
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

    public function members(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
