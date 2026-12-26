<?php

namespace App\Domains\Delivery\Engine;

/**
 * Taxa de entrega e ganho do entregador (PHP puro). Distância é estimada: linha reta × fator de rua, arredondada para
 * cima de 100 em 100 m, sempre mostrada como estimativa. Regra da loja:
 * {mode: fixed|distance|zones, radius_km, base_cents, included_km, per_km_cents, min_cents, free_over_cents, extra: {from, to, cents}}
 */
final class Freight
{
    /** Ruas não são linha reta: fator usual em área urbana. */
    public const ROAD_FACTOR = 1.3;

    /** Velocidade média de moto na cidade, com paradas, para estimar o trajeto. */
    private const KMH = 22;

    public const MODES = ['fixed' => 'Valor único', 'distance' => 'Por distância', 'zones' => 'Por bairro'];

    public static function road(float $straightMeters): int
    {
        return (int) (ceil($straightMeters * self::ROAD_FACTOR / 100) * 100);
    }

    public static function minutes(int $meters): int
    {
        return (int) ceil($meters / 1000 / self::KMH * 60) + 5;   // + 5 min para sair da loja e entregar
    }

    public static function normalize(array $f): array
    {
        $int = fn (string $k, int $max) => max(0, min($max, (int) ($f[$k] ?? 0)));
        $mode = (string) ($f['mode'] ?? 'fixed');
        if (! isset(self::MODES[$mode])) {
            throw new DlError('invalid_freight', 'Escolha como a taxa de entrega é calculada.');
        }
        $extra = null;
        if (! empty($f['extra']['cents'])) {
            foreach (['from', 'to'] as $k) {
                if (! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) ($f['extra'][$k] ?? ''))) {
                    throw new DlError('invalid_freight', 'Informe o horário do adicional no formato HH:MM.');
                }
            }
            $extra = ['from' => $f['extra']['from'], 'to' => $f['extra']['to'], 'cents' => max(0, min(5000, (int) $f['extra']['cents']))];
        }

        return ['mode' => $mode, 'radius_km' => max(0.5, min(60, round((float) ($f['radius_km'] ?? 5), 1))), 'base_cents' => $int('base_cents', 20000), 'included_km' => max(0, min(60, round((float) ($f['included_km'] ?? 0), 1))),
            'per_km_cents' => $int('per_km_cents', 5000), 'min_cents' => $int('min_cents', 20000), 'free_over_cents' => ! empty($f['free_over_cents']) ? $int('free_over_cents', 10000000) : null, 'extra' => $extra];
    }

    /** Horário dentro da faixa, inclusive a que vira a madrugada (22:00–02:00). */
    public static function inWindow(string $now, string $from, string $to): bool
    {
        return $from <= $to ? ($now >= $from && $now < $to) : ($now >= $from || $now < $to);
    }

    /**
     * @param  array  $f  regra normalizada
     * @param  int  $meters  distância estimada
     * @param  ?array  $zone  {fee_cents, blocked} do bairro do cliente
     * @param  array  $limits  limites da cidade {min_cents, max_cents, max_radius_km}
     * @return int taxa em centavos
     */
    public static function fee(array $f, int $meters, ?array $zone, int $itemsCents, string $now, array $limits = []): int
    {
        if ($zone && $zone['blocked']) {
            throw new DlError('zone_blocked', 'Esta loja não entrega neste bairro.');
        }
        $radius = min($f['radius_km'], ! empty($limits['max_radius_km']) ? (float) $limits['max_radius_km'] : INF);
        if ($meters > $radius * 1000) {
            throw new DlError('out_of_area', 'Este endereço fica fora da área de entrega da loja.');
        }
        if ($f['mode'] === 'zones' && ! $zone) {
            throw new DlError('out_of_area', 'Esta loja ainda não entrega neste bairro.');
        }
        if ($f['free_over_cents'] !== null && $itemsCents >= $f['free_over_cents']) {
            return 0;
        }
        $fee = match ($f['mode']) {
            'zones' => $zone['fee_cents'],
            'distance' => $f['base_cents'] + (int) round(max(0, $meters / 1000 - $f['included_km']) * $f['per_km_cents']),
            default => $f['base_cents'],
        };
        if ($f['extra'] && self::inWindow($now, $f['extra']['from'], $f['extra']['to'])) {
            $fee += $f['extra']['cents'];
        }
        $fee = $f['mode'] === 'distance' ? max($fee, $f['min_cents']) : $fee;
        if ($fee > 0) {
            // Limites da cidade valem para quem cobra; entrega grátis continua podendo
            $fee = max($fee, (int) ($limits['min_cents'] ?? 0));
            $fee = ! empty($limits['max_cents']) ? min($fee, (int) $limits['max_cents']) : $fee;
        }

        return $fee;
    }

    /** Ganho do entregador da rede, pela regra da cidade. Sem regra não há valor: a loja não consegue chamar a rede. */
    public static function courierPay(?array $rule, int $meters): ?int
    {
        if (! $rule || (empty($rule['base_cents']) && empty($rule['per_km_cents']))) {
            return null;
        }

        return max((int) ($rule['min_cents'] ?? 0), (int) ($rule['base_cents'] ?? 0) + (int) round($meters / 1000 * (int) ($rule['per_km_cents'] ?? 0)));
    }
}
