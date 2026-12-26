<?php

namespace App\Domains\Mecanica\Models;

use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Denúncia de oficina, avaliação, foto ou vídeo, com cópia do conteúdo. */
class Report extends Model
{
    protected $table = 'me_reports';

    protected $fillable = ['workshop_id', 'target', 'target_id', 'user_id', 'reason', 'note', 'snapshot', 'status', 'decided_by', 'decided_at'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    public function workshop(): BelongsTo
    {
        return $this->belongsTo(Workshop::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
