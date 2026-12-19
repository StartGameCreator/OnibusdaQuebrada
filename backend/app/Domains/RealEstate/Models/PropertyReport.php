<?php

namespace App\Domains\RealEstate\Models;

use Illuminate\Database\Eloquent\Model;

class PropertyReport extends Model
{
    protected $fillable = ['property_id', 'user_id', 'reason', 'details', 'status'];
}
