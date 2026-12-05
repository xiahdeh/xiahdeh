<?php

namespace Modules\Core\Models;

use Illuminate\Database\Eloquent\Model;

/** Key/value store editable from the admin (split rates, texts, feature switches). */
class Setting extends Model
{
    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['value' => 'json'];
    }
}
