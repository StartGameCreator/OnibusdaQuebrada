<?php

namespace App\Domains\Gambiras\Models;

use Illuminate\Database\Eloquent\Model;

class GambiraReport extends Model
{
    protected $fillable = ['reporter_id', 'gambira_listing_id', 'gambira_chat_id', 'reported_user_id', 'reason', 'details', 'evidence', 'status'];

    protected function casts(): array
    {
        return ['evidence' => 'array'];
    }
}
