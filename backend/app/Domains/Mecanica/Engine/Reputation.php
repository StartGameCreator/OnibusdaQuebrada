<?php

namespace App\Domains\Mecanica\Engine;

/** Contas das avaliações internas e dos indicadores (PHP puro). Nunca recebe nota do Google. */
final class Reputation
{
    public const CRITERIA = ['service' => 'Atendimento', 'quality' => 'Qualidade do serviço', 'deadline' => 'Prazo de entrega', 'organization' => 'Organização', 'value' => 'Custo-benefício'];

    /** Média das cinco notas (1 a 5) em centésimos: 5,5,4,5,4 → 460. */
    public static function score(array $s): int
    {
        $sum = 0;
        foreach (array_keys(self::CRITERIA) as $k) {
            $v = $s[$k] ?? null;
            if (! is_int($v) || $v < 1 || $v > 5) {
                throw new MeError('invalid_score', 'Dê de 1 a 5 estrelas em '.self::CRITERIA[$k].'.');
            }
            $sum += $v;
        }

        return (int) round($sum * 100 / count(self::CRITERIA));
    }

    /** Média das avaliações visíveis em centésimos; sem avaliação não existe nota. */
    public static function average(array $scores): ?int
    {
        return $scores ? (int) round(array_sum($scores) / count($scores)) : null;
    }

    /** Pedidos recebidos ÷ visitas à página, em centésimos de por cento. Sem visita não há taxa. */
    public static function conversion(int $bookings, int $views): ?int
    {
        return $views > 0 ? (int) round($bookings * 10000 / $views) : null;
    }
}
