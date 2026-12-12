<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $closed_on
 * @property string $reason
 */
class LibraryClosure extends Model
{
    public const UPDATED_AT = null;

    protected $primaryKey = 'closed_on';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];
}
