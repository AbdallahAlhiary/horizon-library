<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $closed_on
 * @property string $reason
 * @property CarbonImmutable $created_at
 */
class LibraryClosure extends Model
{
    public const UPDATED_AT = null;

    protected $primaryKey = 'closed_on';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];
}
