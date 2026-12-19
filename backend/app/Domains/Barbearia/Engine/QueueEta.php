<?php

namespace App\Domains\Barbearia\Engine;

/**
 * Estimativa de espera da fila por ordem de chegada (PHP puro). Cada barbeiro ativo tem "livre em N minutos";
 * cada pessoa da fila vai para o barbeiro que fica livre primeiro (ou para o preferido, se escolheu).
 * É estimativa: a tela diz "cerca de".
 */
final class QueueEta
{
    /**
     * @param  array<int,int>  $freeIn  member_id => minutos até ficar livre (0 = livre)
     * @param  list<array{duration:int, member_id:?int}>  $waiting  em ordem de chegada
     * @return list<?int> minutos estimados para cada posição (null se não há barbeiro atendendo)
     */
    public static function estimate(array $freeIn, array $waiting): array
    {
        if (! $freeIn) {
            return array_fill(0, count($waiting), null);
        }
        $free = array_map(fn ($v) => max(0, (int) $v), $freeIn);
        $out = [];
        foreach ($waiting as $w) {
            $pref = $w['member_id'] ?? null;
            if ($pref !== null && isset($free[$pref])) {
                $m = $pref;
            } else {
                asort($free);
                $m = array_key_first($free);
            }
            $out[] = $free[$m];
            $free[$m] += max(5, (int) $w['duration']);
        }

        return $out;
    }
}
