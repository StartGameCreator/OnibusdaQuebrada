<?php

namespace App\Domains\Carangos\Models;

use Illuminate\Database\Eloquent\Model;

class CarLead extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['car_listing_id', 'user_id', 'name', 'email', 'phone', 'message', 'offer_cents', 'trade_vehicle', 'wants_financing', 'channel', 'read_at'];

    protected function casts(): array
    {
        return ['phone' => 'encrypted', 'wants_financing' => 'boolean', 'read_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
