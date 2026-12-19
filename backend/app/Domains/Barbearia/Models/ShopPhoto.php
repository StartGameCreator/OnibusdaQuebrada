<?php

namespace App\Domains\Barbearia\Models;

use Illuminate\Database\Eloquent\Model;

class ShopPhoto extends Model
{
    protected $table = 'bb_shop_photos';

    protected $fillable = ['shop_id', 'path', 'widths', 'placeholder', 'position'];

    protected function casts(): array
    {
        return ['widths' => 'array'];
    }
}
