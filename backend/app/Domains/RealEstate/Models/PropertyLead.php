<?php

namespace App\Domains\RealEstate\Models;

use Illuminate\Database\Eloquent\Model;

class PropertyLead extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['property_id', 'user_id', 'name', 'email', 'phone', 'message', 'channel', 'read_at'];

    protected function casts(): array
    {
        return ['phone' => 'encrypted', 'read_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
