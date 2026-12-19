<?php

namespace App\Domains\Barbearia\Models;

use Illuminate\Database\Eloquent\Model;

class Notice extends Model
{
    protected $table = 'bb_notices';

    public $timestamps = false;

    protected $fillable = ['user_id', 'shop_id', 'campaign_id', 'kind', 'title', 'body', 'link', 'read_at', 'created_at'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
