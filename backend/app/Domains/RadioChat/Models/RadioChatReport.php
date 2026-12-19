<?php

namespace App\Domains\RadioChat\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RadioChatReport extends Model
{
    public const REASONS = ['ofensa', 'assedio', 'conteudo_sexual', 'spam', 'golpe', 'dados_pessoais', 'menor_em_risco', 'outro'];

    protected $fillable = ['radio_chat_message_id', 'reporter_id', 'reason', 'details', 'status', 'reviewed_by'];

    public function message(): BelongsTo
    {
        return $this->belongsTo(RadioChatMessage::class, 'radio_chat_message_id');
    }
}
