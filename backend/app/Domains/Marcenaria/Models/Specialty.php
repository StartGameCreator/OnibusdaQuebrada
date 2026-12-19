<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

class Specialty extends Model
{
    protected $table = 'mc_specialties';

    public $timestamps = false;

    protected $fillable = ['slug', 'name', 'icon', 'position'];
}
