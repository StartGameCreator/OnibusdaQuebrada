<?php

namespace App\Domains\Pros\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/** Configurações do marketplace guardadas no banco (cobrança ligada, limites). */
class ProSetting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    protected function casts(): array
    {
        return ['value' => 'array'];
    }

    public const DEFAULTS = [
        'billing_enabled' => false,          // "gratuito por enquanto": planos, créditos e destaque prontos, mas sem cobrar
        'max_quotes' => 5,                   // propostas por pedido
        'request_days' => 7,                 // validade do pedido
        'sponsored_slots' => 2,              // destaques pagos no topo da busca (identificados)
        'refund_unviewed' => true,           // devolve crédito de proposta nunca vista se o pedido expirar
        'support_contact' => null,           // onde o profissional fala com a equipe para pagar plano/créditos (até haver pagamento online)
    ];

    public static function get(string $key): mixed
    {
        $all = Cache::remember('pros:settings', 300, fn () => static::query()->pluck('value', 'key')->all());

        return array_key_exists($key, $all) ? $all[$key] : (self::DEFAULTS[$key] ?? null);
    }

    public static function allValues(): array
    {
        return array_merge(self::DEFAULTS, Cache::remember('pros:settings', 300, fn () => static::query()->pluck('value', 'key')->all()));
    }

    public static function put(string $key, mixed $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget('pros:settings');
    }
}
