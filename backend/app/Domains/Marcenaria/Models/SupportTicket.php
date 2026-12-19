<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Chamado de suporte da marcenaria para a plataforma. */
class SupportTicket extends Model
{
    protected $table = 'mc_support_tickets';

    protected $fillable = ['workshop_id', 'user_id', 'code', 'category', 'subject', 'status', 'priority', 'last_message_at'];

    protected static function booted(): void
    {
        static::created(function (self $m) {
            if (! $m->code) {
                $m->code = 'SP-'.str_pad((string) $m->id, 6, '0', STR_PAD_LEFT);
                $m->saveQuietly();
            }
        });
    }

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime'];
    }
}
