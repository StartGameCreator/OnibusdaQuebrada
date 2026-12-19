<?php

namespace App\Domains\Meetings\Models;

use Illuminate\Database\Eloquent\Model;

/** Conta Google do jornalista para Agenda/Meet. Tokens criptografados, nunca expostos. */
class GoogleAccount extends Model
{
    protected $fillable = ['user_id', 'email', 'refresh_token', 'access_token', 'access_expires_at', 'scopes'];

    protected $hidden = ['refresh_token', 'access_token'];

    protected function casts(): array
    {
        return ['refresh_token' => 'encrypted', 'access_token' => 'encrypted', 'access_expires_at' => 'datetime'];
    }
}
