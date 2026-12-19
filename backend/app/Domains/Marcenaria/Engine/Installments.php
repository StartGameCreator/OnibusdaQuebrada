<?php

namespace App\Domains\Marcenaria\Engine;

/**
 * Parcelas e cronogramas de recebimento (ADR-074, seção 11). PHP puro, centavos.
 * A soma das parcelas é SEMPRE igual ao valor parcelado; centavos que sobram vão para as primeiras parcelas.
 */
final class Installments
{
    /** @return list<int> */
    public static function split(int $totalCents, int $n): array
    {
        if ($n < 1 || $n > 48 || $totalCents <= 0) {
            throw new EngineError('invalid_installments', 'Escolha de 1 a 48 parcelas para um valor positivo.');
        }
        $base = intdiv($totalCents, $n);
        $rest = $totalCents - $base * $n;

        return array_map(fn ($i) => $base + ($i < $rest ? 1 : 0), range(0, $n - 1));
    }

    /** Soma meses mantendo o dia (ou o último dia do mês, se não existir: 31/01 + 1 mês = 28 ou 29/02). */
    public static function addMonths(string $date, int $months): string
    {
        $d = new \DateTimeImmutable($date);
        $day = (int) $d->format('d');
        $first = $d->modify('first day of this month')->modify("+{$months} months");
        $last = (int) $first->format('t');

        return $first->setDate((int) $first->format('Y'), (int) $first->format('m'), min($day, $last))->format('Y-m-d');
    }

    /** Parcelas mensais a partir de $firstDue (AAAA-MM-DD). */
    public static function monthly(int $totalCents, int $n, string $firstDue): array
    {
        $out = [];
        foreach (self::split($totalCents, $n) as $i => $amount) {
            $out[] = ['number' => $i + 1, 'due_on' => self::addMonths($firstDue, $i), 'amount_cents' => $amount];
        }

        return $out;
    }

    /**
     * Cronograma por etapas do projeto (ex.: entrada 3.000 / fabricação 2.000 / entrega 3.000).
     * $stages = [['label' => 'Entrada', 'amount_cents' => 300000] | ['label' => 'Entrega', 'rest' => true], ...]
     * Uma etapa pode ser "o restante" (rest). A soma tem de fechar com o total.
     */
    public static function stages(int $totalCents, array $stages): array
    {
        if (! $stages || count($stages) > 12) {
            throw new EngineError('invalid_schedule', 'Informe de 1 a 12 etapas.');
        }
        $rest = array_keys(array_filter($stages, fn ($s) => ! empty($s['rest'])));
        if (count($rest) > 1) {
            throw new EngineError('invalid_schedule', 'Só uma etapa pode ficar com o restante.');
        }
        $fixed = 0;
        foreach ($stages as $s) {
            if (empty($s['rest'])) {
                if ((int) ($s['amount_cents'] ?? 0) <= 0) {
                    throw new EngineError('invalid_schedule', 'Cada etapa precisa de um valor.');
                }
                $fixed += (int) $s['amount_cents'];
            }
        }
        if ($rest) {
            if ($fixed >= $totalCents) {
                throw new EngineError('invalid_schedule', 'As etapas já somam o total; não sobra restante.');
            }
            $stages[$rest[0]]['amount_cents'] = $totalCents - $fixed;
        } elseif ($fixed !== $totalCents) {
            throw new EngineError('schedule_mismatch', 'As etapas somam '.number_format($fixed / 100, 2, ',', '.').', mas o total é '.number_format($totalCents / 100, 2, ',', '.').'.');
        }

        return array_values(array_map(fn ($s) => ['label' => (string) $s['label'], 'amount_cents' => (int) $s['amount_cents'], 'due_on' => $s['due_on'] ?? null, 'trigger' => $s['trigger'] ?? null], $stages));
    }
}
