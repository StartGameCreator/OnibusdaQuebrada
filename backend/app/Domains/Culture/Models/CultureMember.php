<?php

namespace App\Domains\Culture\Models;

use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CultureMember extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $fillable = ['user_id', 'display_name', 'age_band', 'municipality_id', 'terms_accepted_at', 'banned_at', 'ban_reason'];

    protected function casts(): array
    {
        return ['terms_accepted_at' => 'datetime', 'banned_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function adult(): bool
    {
        return $this->age_band === '18+';
    }
}
