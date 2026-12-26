<?php

namespace App\Domains\Tv\Engine;

/** Contas da grade (PHP puro). Horários em segundos Unix. */
final class Guide
{
    /** Situação de um item da grade. "Ao vivo" nunca sai daqui: só uma transmissão com sinal é ao vivo. */
    public static function status(int $now, int $start, int $end, bool $cancelled = false): string
    {
        return match (true) {
            $cancelled => 'cancelled',
            $now < $start => 'scheduled',
            $now < $end => 'on_air',
            default => 'ended',
        };
    }

    /**
     * Primeiro item da lista que ocupa parte do mesmo horário. Encostar (um acaba quando o outro começa) não é conflito.
     *
     * @param  array<int, array{0:int, 1:int}>  $items  id => [início, fim]
     */
    public static function conflict(array $items, int $start, int $end): ?int
    {
        foreach ($items as $id => [$a, $b]) {
            if ($start < $b && $a < $end) {
                return $id;
            }
        }

        return null;
    }

    /** Ponto do vídeo para acompanhar junto com a grade; nulo quando o vídeo já acabou ou ainda não começou. */
    public static function offset(int $now, int $start, int $end, ?int $duration): ?int
    {
        if ($now < $start || $now >= $end) {
            return null;
        }
        $s = $now - $start;

        return $duration !== null && $s >= $duration ? null : $s;
    }
}
