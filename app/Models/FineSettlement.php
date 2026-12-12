<?php

namespace App\Models;

use App\Enums\SettlementKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $fine_id
 * @property SettlementKind $kind
 * @property int $amount_minor
 * @property int $recorded_by
 * @property string|null $note
 * @property CarbonImmutable $recorded_at
 */
class FineSettlement extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'kind' => SettlementKind::class,
            'amount_minor' => 'integer',
            'recorded_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Fine, $this> */
    public function fine(): BelongsTo
    {
        return $this->belongsTo(Fine::class);
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
