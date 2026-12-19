<?php

namespace App\Domains\Marcenaria\Engine;

/** Conferência de caixa (ADR-074): contagem por cédula/moeda e diferença contra o esperado. PHP puro, centavos. */
final class CashCount
{
    /** Cédulas e moedas do Real em circulação, em centavos. */
    public const DENOMINATIONS = [20000, 10000, 5000, 2000, 1000, 500, 200, 100, 50, 25, 10, 5, 1];

    /** @param array<int|string, int> $counts denominação em centavos => quantidade */
    public static function total(array $counts): int
    {
        $sum = 0;
        foreach ($counts as $d => $n) {
            if (! in_array((int) $d, self::DENOMINATIONS, true) || (int) $n < 0 || (int) $n > 100000) {
                throw new EngineError('invalid_count', 'Contagem de cédulas ou moedas inválida.');
            }
            $sum += (int) $d * (int) $n;
        }

        return $sum;
    }

    /** Dinheiro esperado na gaveta = soma dos movimentos em dinheiro (abertura, vendas, suprimentos, sangrias, trocos…). */
    public static function expected(array $movements): int
    {
        return array_sum(array_map(fn ($m) => ($m['method'] ?? 'cash') === 'cash' ? (int) $m['amount_cents'] : 0, $movements));
    }

    /** Resultado do fechamento: sobra, falta ou confere. Diferença exige justificativa (o serviço cobra). */
    public static function close(int $expected, int $counted): array
    {
        $diff = $counted - $expected;

        return ['expected_cents' => $expected, 'counted_cents' => $counted, 'difference_cents' => $diff, 'status' => $diff === 0 ? 'ok' : ($diff > 0 ? 'over' : 'short')];
    }

    /** Resumo por forma de pagamento (relatório do operador/terminal). */
    public static function byMethod(array $movements): array
    {
        $out = [];
        foreach ($movements as $m) {
            $k = $m['method'] ?? 'cash';
            $out[$k] = ($out[$k] ?? 0) + (int) $m['amount_cents'];
        }
        ksort($out);

        return $out;
    }
}
