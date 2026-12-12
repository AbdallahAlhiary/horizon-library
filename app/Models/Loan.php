<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int $copy_id
 * @property int $member_id
 * @property int $issued_by
 * @property CarbonImmutable $loaned_at
 * @property CarbonImmutable $due_on
 * @property int $renewals
 * @property int $fine_per_day_minor
 * @property int $fine_cap_minor
 * @property CarbonImmutable|null $returned_at
 * @property int|null $returned_by
 * @property string|null $override_reason
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class Loan extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'loaned_at' => 'immutable_datetime',
            'due_on' => 'immutable_date',
            'returned_at' => 'immutable_datetime',
            'renewals' => 'integer',
            'fine_per_day_minor' => 'integer',
            'fine_cap_minor' => 'integer',
        ];
    }

    /** @return BelongsTo<Copy, $this> */
    public function copy(): BelongsTo
    {
        return $this->belongsTo(Copy::class);
    }

    /** @return BelongsTo<User, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_id');
    }

    /** @return BelongsTo<User, $this> */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    /** @return HasOne<Fine, $this> */
    public function fine(): HasOne
    {
        return $this->hasOne(Fine::class);
    }

    /**
     * @param  Builder<Loan>  $query
     * @return Builder<Loan>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('returned_at');
    }

    public function isOpen(): bool
    {
        return $this->returned_at === null;
    }
}
