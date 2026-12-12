<?php

namespace App\Models;

use App\Enums\HoldStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A member's place in the queue for a title.
 *
 * @property int $id
 * @property int $title_id
 * @property int $member_id
 * @property HoldStatus $status
 * @property Carbon $placed_at
 * @property int|null $copy_id
 * @property Carbon|null $ready_at
 * @property Carbon|null $expires_at
 * @property int|null $loan_id
 * @property Carbon|null $closed_at
 */
class Hold extends Model
{
    use HasFactory;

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

    public function title(): BelongsTo
    {
        return $this->belongsTo(Title::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_id');
    }

    public function copy(): BelongsTo
    {
        return $this->belongsTo(Copy::class);
    }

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
