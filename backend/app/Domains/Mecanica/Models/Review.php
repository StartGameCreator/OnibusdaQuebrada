<?php

namespace App\Domains\Mecanica\Models;

use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Avaliação feita dentro do Da Quebrada (nunca do Google). */
class Review extends Model
{
    protected $table = 'me_reviews';

    protected $fillable = ['workshop_id', 'user_id', 'booking_id', 'service_score', 'quality_score', 'deadline_score', 'organization_score', 'value_score', 'score', 'comment', 'reply', 'replied_at', 'status'];

    protected function casts(): array
    {
        return ['replied_at' => 'datetime', 'score' => 'integer', 'service_score' => 'integer', 'quality_score' => 'integer', 'deadline_score' => 'integer', 'organization_score' => 'integer', 'value_score' => 'integer'];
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
