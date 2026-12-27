<?php

namespace App\Domains\Delivery\Models;

use App\Domains\Geolocation\Models\Municipality;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Endereço do cliente: rua, número, referência e ponto ficam criptografados. */
class Address extends Model
{
    protected $table = 'dl_addresses';

    protected $fillable = ['user_id', 'label', 'street', 'number', 'complement', 'reference', 'neighborhood', 'municipality_id', 'zip', 'point', 'is_main'];

    protected function casts(): array
    {
        return ['street' => 'encrypted', 'number' => 'encrypted', 'complement' => 'encrypted', 'reference' => 'encrypted', 'point' => 'encrypted', 'is_main' => 'boolean'];
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    /** @return array{lat:float, lng:float} */
    public function latLng(): array
    {
        [$lat, $lng] = array_map(floatval(...), explode(',', $this->point));

        return ['lat' => $lat, 'lng' => $lng];
    }

    /** Fotografia que vai para o pedido. */
    public function snapshot(): array
    {
        return $this->only(['label', 'street', 'number', 'complement', 'reference', 'neighborhood', 'zip']) + ['city' => $this->municipality?->name, 'uf' => $this->municipality?->uf] + $this->latLng();
    }
}
