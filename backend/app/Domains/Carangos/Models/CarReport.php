<?php

namespace App\Domains\Carangos\Models;

use Illuminate\Database\Eloquent\Model;

class CarReport extends Model
{
    protected $fillable = ['car_listing_id', 'user_id', 'reason', 'details', 'status'];
}
