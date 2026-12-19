<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Passo registrado na peça pela leitura do QR (cada passo uma vez). */
class PieceEvent extends Model
{
    protected $table = 'mc_piece_events';

    public $timestamps = false;

    protected $fillable = ['piece_id', 'step', 'operation_id', 'user_id', 'note', 'at'];

    protected function casts(): array
    {
        return ['at' => 'datetime'];
    }
}
