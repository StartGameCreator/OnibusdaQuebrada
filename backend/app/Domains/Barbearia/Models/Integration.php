<?php

namespace App\Domains\Barbearia\Models;

use Illuminate\Database\Eloquent\Model;

class Integration extends Model
{
    protected $table = 'bb_integrations';

    protected $fillable = ['provider', 'store_id', 'access_token', 'scope', 'store_url', 'connected_at', 'last_sync_at', 'last_error', 'products_count'];

    protected $hidden = ['access_token'];

    protected function casts(): array
    {
        return ['access_token' => 'encrypted', 'connected_at' => 'datetime', 'last_sync_at' => 'datetime'];
    }
}
