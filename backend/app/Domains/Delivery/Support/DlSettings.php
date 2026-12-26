<?php

namespace App\Domains\Delivery\Support;

use App\Domains\Delivery\Models\Setting;
use Illuminate\Support\Facades\Cache;

/** Parâmetros gerais do painel. Aqui ficam só o nome, o padrão operacional e os limites de cada um. */
final class DlSettings
{
    /** chave => [rótulo, padrão, mínimo, máximo, unidade] */
    public const NUMBERS = [
        'pay_minutes' => ['Prazo para pagar pelo site', 30, 10, 120, 'min'],
        'accept_minutes' => ['Prazo para a loja aceitar o pedido', 15, 5, 60, 'min'],
        'offer_seconds' => ['Tempo de cada oferta ao entregador', 60, 30, 300, 's'],
        'offer_batch' => ['Entregadores chamados por vez', 3, 1, 10, ''],
        'offer_radius_km' => ['Distância máxima do entregador até a loja', 8, 1, 30, 'km'],
        'review_days' => ['Prazo para avaliar', 15, 1, 90, 'dias'],
        'refund_days' => ['Prazo para pedir reembolso', 7, 1, 30, 'dias'],
        'max_open_customer' => ['Pedidos em aberto por cliente', 5, 1, 20, ''],
    ];

    /** ledger: a comissão fica anotada no acerto. split: vai junto do pagamento (marketplace_fee), só com conta elegível. */
    public const COMMISSION_MODES = ['ledger' => 'Anotar no acerto da loja', 'split' => 'Separar no pagamento (split do Mercado Pago)'];

    private static function all(): array
    {
        return Cache::remember('dl:settings', 300, fn () => Setting::query()->get()->pluck('value', 'key')->all());
    }

    public static function int(string $key): int
    {
        return (int) (self::all()[$key] ?? self::NUMBERS[$key][1]);
    }

    public static function commissionMode(): string
    {
        return self::all()['commission_mode'] ?? 'ledger';
    }

    public static function values(): array
    {
        $out = ['commission_mode' => self::commissionMode()];
        foreach (array_keys(self::NUMBERS) as $k) {
            $out[$k] = self::int($k);
        }

        return $out;
    }

    public static function set(string $key, mixed $value): void
    {
        Setting::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget('dl:settings');
    }
}
