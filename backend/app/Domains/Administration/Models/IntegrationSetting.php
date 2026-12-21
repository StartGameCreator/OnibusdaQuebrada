<?php

namespace App\Domains\Administration\Models;

use Illuminate\Database\Eloquent\Model;

/** Uma chave de integração salva pelo painel (ver IntegrationSettings). O valor nunca sai em texto pela API. */
class IntegrationSetting extends Model
{
    protected $fillable = ['key', 'value', 'updated_by'];

    protected $hidden = ['value'];

    protected function casts(): array
    {
        return ['value' => 'encrypted'];
    }
}
