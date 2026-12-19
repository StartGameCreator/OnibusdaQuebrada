<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Aviso na caixa de entrada (marcenaria ou cliente). */
class Notice extends Model
{
    protected $table = 'mc_notifications';

    public $timestamps = false;

    protected $fillable = ['user_id', 'workshop_id', 'event', 'title', 'body', 'link', 'read_at', 'created_at'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
