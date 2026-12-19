<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Mensagem do chamado de suporte (imutável). */
class SupportMessage extends Model
{
    protected $table = 'mc_support_messages';

    public $timestamps = false;

    protected $fillable = ['ticket_id', 'user_id', 'from_platform', 'body', 'created_at'];

    protected function casts(): array
    {
        return ['from_platform' => 'boolean', 'created_at' => 'datetime'];
    }
}
