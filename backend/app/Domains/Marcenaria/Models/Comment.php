<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Comentário interno da equipe em projeto, pedido ou ordem de produção. */
class Comment extends Model
{
    protected $table = 'mc_comments';

    public $timestamps = false;

    protected $fillable = ['workshop_id', 'target_type', 'target_id', 'user_id', 'body', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
