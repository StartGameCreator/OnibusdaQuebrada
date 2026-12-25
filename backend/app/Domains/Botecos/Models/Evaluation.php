<?php

namespace App\Domains\Botecos\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Ficha de avaliação do jurado (ADR-100): imutável e encadeada por HMAC. */
class Evaluation extends Model
{
    protected $table = 'bt_evaluations';

    public $timestamps = false;

    protected $fillable = ['edition_id', 'entry_id', 'visit_id', 'juror_id', 'visited_at', 'presence_confirmed', 'distance_m', 'scores', 'score', 'comment', 'photos', 'prev_hash', 'hash', 'submitted_at', 'voided_at', 'voided_by', 'void_reason'];

    protected function casts(): array
    {
        return ['visited_at' => 'datetime', 'submitted_at' => 'datetime', 'voided_at' => 'datetime', 'presence_confirmed' => 'boolean', 'scores' => 'array', 'photos' => 'array', 'comment' => 'encrypted'];
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class);
    }

    public function juror(): BelongsTo
    {
        return $this->belongsTo(Juror::class);
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    /** Ficha enviada não muda e não se apaga: só pode ser anulada, com motivo, uma vez. */
    protected static function booted(): void
    {
        static::updating(function (Evaluation $e) {
            if ($e->getOriginal('voided_at') !== null || array_diff(array_keys($e->getDirty()), ['voided_at', 'voided_by', 'void_reason'])) {
                throw new LogicException('Avaliação do concurso não pode ser alterada.');
            }
        });
        static::deleting(fn () => throw new LogicException('Avaliação do concurso não pode ser apagada.'));
    }
}
