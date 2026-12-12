<?php

namespace App\Models;

use App\Enums\SettlementKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A payment or waiver against a fine. Append-only.
 *
 * @property int $id
 * @property int $fine_id
 * @property SettlementKind $kind
 * @property int $amount_minor
 * @property int $recorded_by
 * @property string|null $note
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

    public function fine(): BelongsTo
    {
        return $this->belongsTo(Fine::class);
    }
}
