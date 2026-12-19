<?php

namespace App\Domains\Communication\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;

/** Arquivo privado. Nunca tem URL pública: só URL temporária assinada, gerada após checar permissão. */
class MessageAttachment extends Model
{
    protected $fillable = ['uploaded_by', 'kind', 'disk', 'path', 'mime', 'size_bytes', 'duration_s', 'original_name'];

    protected $hidden = ['disk', 'path'];

    public function temporaryUrl(int $minutes = 10): string
    {
        return URL::temporarySignedRoute('api.v1.media.show', now()->addMinutes($minutes), ['attachment' => $this->id]);
    }

    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'mime' => $this->mime,
            'size_bytes' => $this->size_bytes,
            'duration_s' => $this->duration_s,
            'name' => $this->original_name,
            'url' => $this->temporaryUrl(),
        ];
    }
}
