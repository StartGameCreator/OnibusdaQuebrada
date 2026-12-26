<?php

namespace App\Domains\Mecanica\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Conta Google de uma oficina (Agenda ou Perfil da Empresa). Cada oficina tem a própria autorização. */
class GoogleConnection extends Model
{
    protected $table = 'me_google_connections';

    protected $fillable = ['workshop_id', 'purpose', 'connected_by', 'email', 'email_hash', 'refresh_token', 'access_token', 'access_expires_at', 'scopes', 'calendar_id', 'calendar_name', 'status', 'sync_token', 'last_sync_at', 'last_error'];

    protected function casts(): array
    {
        return ['email' => 'encrypted', 'refresh_token' => 'encrypted', 'access_token' => 'encrypted', 'sync_token' => 'encrypted', 'access_expires_at' => 'datetime', 'last_sync_at' => 'datetime'];
    }

    protected $hidden = ['email', 'email_hash', 'refresh_token', 'access_token', 'sync_token'];

    public function workshop(): BelongsTo
    {
        return $this->belongsTo(Workshop::class);
    }
}
