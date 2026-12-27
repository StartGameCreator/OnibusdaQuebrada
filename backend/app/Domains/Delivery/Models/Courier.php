<?php

namespace App\Domains\Delivery\Models;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Entregador. Posição: só o último ponto, só enquanto está online (regra 3). */
class Courier extends Model
{
    /** Sem sinal há mais tempo que isto, a posição não vale e o entregador sai da fila de ofertas. */
    public const FRESH_SECONDS = 180;

    protected $table = 'dl_couriers';

    protected $fillable = ['user_id', 'name', 'phone', 'cpf', 'cpf_hash', 'pix_key', 'municipality_id', 'vehicle', 'vehicle_model', 'plate', 'network', 'status', 'review_note', 'approved_at', 'online', 'lat', 'lng', 'seen_at', 'rating_avg', 'rating_count', 'done_count'];

    protected $hidden = ['phone', 'cpf', 'cpf_hash', 'pix_key', 'lat', 'lng'];

    protected function casts(): array
    {
        return ['phone' => 'encrypted', 'cpf' => 'encrypted', 'pix_key' => 'encrypted', 'network' => 'boolean', 'online' => 'boolean', 'lat' => 'float', 'lng' => 'float', 'seen_at' => 'datetime', 'approved_at' => 'datetime', 'rating_avg' => 'integer', 'rating_count' => 'integer', 'done_count' => 'integer'];
    }

    public function hasSignal(): bool
    {
        return $this->online && $this->lat !== null && $this->seen_at !== null && $this->seen_at->gt(now()->subSeconds(self::FRESH_SECONDS));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    public function docs(): HasMany
    {
        return $this->hasMany(CourierDoc::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }

    public function stores(): HasMany
    {
        return $this->hasMany(StoreCourier::class);
    }
}
