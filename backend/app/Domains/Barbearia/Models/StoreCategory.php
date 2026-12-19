<?php

namespace App\Domains\Barbearia\Models;

use Illuminate\Database\Eloquent\Model;

class StoreCategory extends Model
{
    protected $table = 'bb_store_categories';

    protected $fillable = ['remote_id', 'parent_remote_id', 'name', 'handle'];
}
