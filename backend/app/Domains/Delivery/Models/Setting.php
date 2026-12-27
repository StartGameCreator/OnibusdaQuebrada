<?php

namespace App\Domains\Delivery\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $table = 'dl_settings';

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    protected function casts(): array
    {
        return ['value' => 'array'];
    }
}
