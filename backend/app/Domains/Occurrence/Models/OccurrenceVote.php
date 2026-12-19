<?php

namespace App\Domains\Occurrence\Models;

use Illuminate\Database\Eloquent\Model;

class OccurrenceVote extends Model
{
    protected $fillable = ['occurrence_id', 'user_id', 'vote'];
}
