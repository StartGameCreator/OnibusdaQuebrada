<?php

namespace App\Domains\RealEstate\Models;

use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PropertyAdvertiser extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $fillable = ['user_id', 'kind', 'display_name', 'creci', 'creci_verified_at', 'phone', 'whatsapp', 'logo_path', 'suspended_at'];

    protected function casts(): array
    {
        return ['phone' => 'encrypted', 'whatsapp' => 'boolean', 'creci_verified_at' => 'datetime', 'suspended_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Dados públicos (o telefone só vai para o link do WhatsApp, nunca impresso na página). */
    public function publicCard(): array
    {
        return [
            'name' => $this->display_name,
            'kind' => $this->kind,
            'creci' => $this->creci,
            'creci_verified' => (bool) $this->creci_verified_at,
            'whatsapp' => $this->whatsapp && filled($this->phone),
            'member_since' => $this->created_at?->format('Y'),
        ];
    }
}
