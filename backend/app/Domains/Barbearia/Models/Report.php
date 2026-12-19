<?php

namespace App\Domains\Barbearia\Models;

use Illuminate\Database\Eloquent\Model;

class Report extends Model
{
    protected $table = 'bb_reports';

    protected $fillable = ['target_type', 'target_id', 'user_id', 'reason', 'details', 'status'];
}
