<?php

namespace App\Domains\Gambiras\Models;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GambiraProfile extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $fillable = ['user_id', 'display_name', 'municipality_id', 'adult_confirmed_at', 'terms_accepted_at', 'rating', 'ratings_count', 'deals_count', 'banned_at', 'ban_reason'];

    protected function casts(): array
    {
        return ['adult_confirmed_at' => 'datetime', 'terms_accepted_at' => 'datetime', 'banned_at' => 'datetime', 'rating' => 'float'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    /** Selo de confiança: nota, negócios fechados e tempo de casa. */
    public function card(): array
    {
        return [
            'user_id' => $this->user_id,
            'name' => $this->display_name,
            'photo_url' => $this->user?->avatar_url,
            'city' => $this->municipality?->name,
            'rating' => $this->rating !== null ? round($this->rating, 1) : null,
            'ratings_count' => $this->ratings_count,
            'deals_count' => $this->deals_count,
            'member_since' => $this->created_at?->format('m/Y'),
            'new_account' => (bool) $this->created_at?->gt(now()->subDays((int) config('onibus.gambiras.new_account_days'))),
        ];
    }
}
