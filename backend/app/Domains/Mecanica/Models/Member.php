<?php

namespace App\Domains\Mecanica\Models;

use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pessoa autorizada a cuidar da oficina. */
class Member extends Model
{
    protected $table = 'me_members';

    protected $fillable = ['workshop_id', 'user_id', 'invited_email', 'role', 'status'];

    public function workshop(): BelongsTo
    {
        return $this->belongsTo(Workshop::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
