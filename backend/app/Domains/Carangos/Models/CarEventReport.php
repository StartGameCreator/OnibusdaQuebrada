<?php

namespace App\Domains\Carangos\Models;

use Illuminate\Database\Eloquent\Model;

class CarEventReport extends Model
{
    protected $fillable = ['car_event_id', 'user_id', 'reason', 'details', 'status'];
}
