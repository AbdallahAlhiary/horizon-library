<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An overdue charge, assessed once when a late item is returned. Append-only.
 *
 * @property int $id
 * @property int $loan_id
 * @property int $member_id
 * @property int $amount_minor
 * @property int $days_overdue
 * @property Carbon $assessed_at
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

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_id');
    }

    public function settlements(): HasMany
    {
        return $this->hasMany(FineSettlement::class);
    }

    public function outstandingMinor(): int
    {
        return $this->amount_minor - (int) $this->settlements()->sum('amount_minor');
    }
}
