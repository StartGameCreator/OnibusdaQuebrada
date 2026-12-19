<?php

namespace App\Domains\Tracking\Models;

use App\Domains\Fleet\Models\Vehicle;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Rastreador físico embarcado. Autentica com "Bearer odqt_{id}.{segredo}".
 * As posições só entram em uma operação ativa do veículo (linha e sentido
 * informados pelo motorista no app) — o rastreador nunca "adivinha" a linha.
 */
class TrackerDevice extends Model
{
    public const TOKEN_PREFIX = 'odqt_';

    protected $fillable = ['vehicle_id', 'label', 'identifier', 'token_hash', 'is_active', 'last_seen_at', 'accepted_samples', 'rejected_batches', 'created_by'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'last_seen_at' => 'datetime'];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /** Gera um novo segredo, grava o hash e devolve o token em texto (exibido uma única vez). */
    public function issueToken(): string
    {
        $secret = Str::random(48);
        $this->forceFill(['token_hash' => hash('sha256', $secret)])->save();

        return self::TOKEN_PREFIX.$this->id.'.'.$secret;
    }

    /** Resolve o rastreador a partir do token; null se inválido ou inativo. */
    public static function fromToken(?string $token): ?self
    {
        if (! $token || ! preg_match('/^'.self::TOKEN_PREFIX.'(\d+)\.([A-Za-z0-9]{48})$/', $token, $m)) {
            return null;
        }
        $device = self::where('id', (int) $m[1])->where('is_active', true)->first();

        return $device && hash_equals($device->token_hash, hash('sha256', $m[2])) ? $device : null;
    }
}
