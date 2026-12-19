<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

class UserTour extends Model
{
    protected $table = 'mc_user_tours';

    protected $fillable = ['user_id', 'tour', 'status', 'version'];
}
