<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $copy_id
 * @property int $member_id
 * @property int $issued_by
 * @property Carbon $loaned_at
 * @property Carbon $due_on
 * @property int $renewals
 * @property int $fine_per_day_minor
 * @property int $fine_cap_minor
 * @property Carbon|null $returned_at
 * @property int|null $returned_by
 * @property string|null $override_reason
 */
class Loan extends Model
{
    use HasFactory;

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

    public function copy(): BelongsTo
    {
        return $this->belongsTo(Copy::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_id');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function fine(): HasOne
    {
        return $this->hasOne(Fine::class);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('returned_at');
    }

    public function isOpen(): bool
    {
        return $this->returned_at === null;
    }
}
