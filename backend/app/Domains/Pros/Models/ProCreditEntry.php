<?php

namespace App\Domains\Pros\Models;

use Illuminate\Database\Eloquent\Model;

class ProCreditEntry extends Model
{
    protected $fillable = ['pro_profile_id', 'delta', 'balance_after', 'reason', 'ref', 'note', 'created_by'];
}
