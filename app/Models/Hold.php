<?php

namespace App\Models;

use App\Enums\HoldStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $title_id
 * @property int $member_id
 * @property HoldStatus $status
 * @property CarbonImmutable $placed_at
 * @property int|null $copy_id
 * @property CarbonImmutable|null $ready_at
 * @property CarbonImmutable|null $expires_at
 * @property int|null $loan_id
 * @property CarbonImmutable|null $closed_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class Hold extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => HoldStatus::class,
            'placed_at' => 'immutable_datetime',
            'ready_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Title, $this> */
    public function title(): BelongsTo
    {
        return $this->belongsTo(Title::class);
    }

    /** @return BelongsTo<User, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_id');
    }

    /** @return BelongsTo<Copy, $this> */
    public function copy(): BelongsTo
    {
        return $this->belongsTo(Copy::class);
    }

    /**
     * @param  Builder<Hold>  $query
     * @return Builder<Hold>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', [HoldStatus::Waiting, HoldStatus::Ready]);
    }

    /** 1-based position among waiting holds for the title, or null when not waiting. */
    public function queuePosition(): ?int
    {
        if ($this->status !== HoldStatus::Waiting) {
            return null;
        }

        return 1 + static::query()
            ->where('title_id', $this->title_id)
            ->where('status', HoldStatus::Waiting)
            ->where(fn (Builder $q) => $q
                ->where('placed_at', '<', $this->placed_at)
                ->orWhere(fn (Builder $q) => $q->where('placed_at', $this->placed_at)->where('id', '<', $this->id)))
            ->count();
    }
}
