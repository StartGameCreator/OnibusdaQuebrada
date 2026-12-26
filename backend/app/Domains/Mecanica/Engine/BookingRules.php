<?php

namespace App\Domains\Mecanica\Engine;

use App\Domains\Barbearia\Engine\BbError;
use App\Domains\Barbearia\Engine\Slots;

/** Regras de agenda da oficina (PHP puro): valores padrão, limites e validação do que o painel envia. */
final class BookingRules
{
    /** campo => [padrão, mínimo, máximo] */
    public const NUMBERS = [
        'step_min' => [30, 15, 120],            // de quanto em quanto tempo aparece um horário
        'buffer_min' => [0, 0, 180],            // intervalo entre agendamentos
        'min_notice_hours' => [12, 0, 720],     // antecedência mínima
        'max_days' => [30, 1, 180],             // até quantos dias à frente
        'capacity' => [1, 1, 50],               // carros atendidos ao mesmo tempo
        'cancel_hours' => [12, 0, 168],         // até quando o cliente cancela pelo site
    ];

    /** Semana, almoço, números e limite diário já validados. Semana vazia (null) usa o horário de funcionamento. */
    public static function normalize(array $in): array
    {
        $out = [];
        foreach (self::NUMBERS as $k => [$default, $min, $max]) {
            $v = $in[$k] ?? $default;
            if (! is_numeric($v) || (int) $v < $min || (int) $v > $max) {
                throw new MeError('invalid_rule', "Valor fora do limite em {$k}: use de {$min} a {$max}.");
            }
            $out[$k] = (int) $v;
        }
        $daily = $in['daily_limit'] ?? null;
        if ($daily !== null && $daily !== '' && (! is_numeric($daily) || (int) $daily < 1 || (int) $daily > 200)) {
            throw new MeError('invalid_rule', 'O limite de agendamentos por dia vai de 1 a 200.');
        }
        $out['daily_limit'] = $daily === null || $daily === '' ? null : (int) $daily;
        $out['auto_confirm'] = (bool) ($in['auto_confirm'] ?? false);
        try {
            $out['week'] = is_array($in['week'] ?? null) ? Slots::normalizeWeek($in['week']) : null;
            $out['lunch'] = null;
            if (is_array($in['lunch'] ?? null) && count($in['lunch']) === 2) {
                [$a, $b] = [Slots::toMin((string) $in['lunch'][0]), Slots::toMin((string) $in['lunch'][1])];
                if ($a >= $b) {
                    throw new MeError('invalid_rule', 'O almoço precisa começar antes de terminar.');
                }
                $out['lunch'] = [Slots::fmt($a), Slots::fmt($b)];
            }
        } catch (BbError $e) {
            throw new MeError($e->key, $e->getMessage());
        }

        return $out;
    }
}
