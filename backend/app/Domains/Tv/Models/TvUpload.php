<?php

namespace App\Domains\Tv\Models;

use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Vídeo enviado pelo painel ao serviço externo: código e situação, nunca o arquivo. */
class TvUpload extends Model
{
    protected $table = 'tv_uploads';

    protected $fillable = ['code', 'title', 'size_bytes', 'stored_bytes', 'duration_seconds', 'status', 'progress', 'created_by'];

    protected function casts(): array
    {
        return ['size_bytes' => 'integer', 'stored_bytes' => 'integer', 'duration_seconds' => 'integer', 'progress' => 'integer'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
