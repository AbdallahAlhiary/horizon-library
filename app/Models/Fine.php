<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $loan_id
 * @property int $member_id
 * @property int $amount_minor
 * @property int $days_overdue
 * @property CarbonImmutable $assessed_at
 */
class Fine extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'days_overdue' => 'integer',
            'assessed_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Loan, $this> */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    /** @return BelongsTo<User, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_id');
    }

    /** @return HasMany<FineSettlement, $this> */
    public function settlements(): HasMany
    {
        return $this->hasMany(FineSettlement::class);
    }

    public function outstandingMinor(): int
    {
        return $this->amount_minor - (int) $this->settlements()->sum('amount_minor');
    }
}
