<?php

namespace App\Domains\Carangos\Models;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CarAdvertiser extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $fillable = [
        'user_id', 'kind', 'display_name', 'slug', 'cnpj', 'cnpj_verified_at', 'phone', 'whatsapp', 'address', 'hours', 'municipality_id',
        'adult_confirmed_at', 'terms_accepted_at', 'suspended_at', 'suspended_reason', 'maps_url', 'store_lat', 'store_lng', 'cpf', 'cpf_hash',
    ];

    protected $hidden = ['cpf', 'cpf_hash'];

    protected function casts(): array
    {
        return ['phone' => 'encrypted', 'cpf' => 'encrypted', 'whatsapp' => 'boolean', 'store_lat' => 'float', 'store_lng' => 'float', 'cnpj_verified_at' => 'datetime', 'adult_confirmed_at' => 'datetime', 'terms_accepted_at' => 'datetime', 'suspended_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    public function isDealer(): bool
    {
        return $this->kind === 'dealer';
    }

    /** Revenda conferida: CNPJ válido e verificado pela moderação. */
    public function verifiedDealer(): bool
    {
        return $this->kind === 'dealer' && $this->cnpj_verified_at !== null;
    }

    /** Dados públicos. O telefone nunca é impresso na página (só vai no link do WhatsApp). */
    public function publicCard(): array
    {
        $dealer = $this->verifiedDealer();

        return [
            'user_id' => $this->user_id,
            'name' => $this->display_name,
            'kind' => $this->kind,
            'kind_label' => $this->kind === 'dealer' ? 'Revenda' : 'Particular',
            'verified' => $dealer,
            'url_path' => $dealer ? "/revenda/{$this->slug}-{$this->user_id}" : null,
            'address' => $dealer ? $this->address : null,
            'hours' => $dealer ? $this->hours : null,
            // Loja (endereço comercial): link do Google Meu Negócio e ponto exato
            'maps_url' => $this->isDealer() ? $this->maps_url : null,
            'store_point' => $this->isDealer() && $this->store_lat !== null ? ['lat' => $this->store_lat, 'lng' => $this->store_lng] : null,
            'city' => $this->municipality?->name,
            'whatsapp' => $this->whatsapp && filled($this->phone),
            'member_since' => $this->created_at?->format('m/Y'),
            'new_account' => (bool) $this->created_at?->gt(now()->subDays((int) config('onibus.carangos.new_account_days'))),
        ];
    }
}
