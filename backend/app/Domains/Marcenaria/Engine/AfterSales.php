<?php

namespace App\Domains\Marcenaria\Engine;

use DateTimeImmutable;

/**
 * Pós-venda (ADR-080, seção 31): garantia pela data, custo do atendimento e o termo de conclusão com código de conferência.
 * PHP puro. A cobertura é só uma sugestão pela data — quem decide se o caso está coberto é a marcenaria.
 */
final class AfterSales
{
    /** @return array{covered: bool, days_left: ?int, reason: string} */
    public static function warranty(?string $startsOn, ?string $endsOn, string $date): array
    {
        if (! $startsOn || ! $endsOn) {
            return ['covered' => false, 'days_left' => null, 'reason' => 'Sem garantia registrada para este pedido.'];
        }
        if ($date < $startsOn) {
            return ['covered' => false, 'days_left' => null, 'reason' => 'Data anterior ao início da garantia.'];
        }
        $left = (int) (new DateTimeImmutable($date))->diff(new DateTimeImmutable($endsOn))->format('%r%a');

        return $left >= 0 ? ['covered' => true, 'days_left' => $left, 'reason' => "Dentro da garantia (faltam {$left} dia(s))."]
            : ['covered' => false, 'days_left' => $left, 'reason' => 'Garantia terminou em '.implode('/', array_reverse(explode('-', $endsOn))).'.'];
    }

    /** Peças (null = sem preço) + minutos × custo/hora + deslocamento + extras. Sem preço → incompleto, nunca estimado. */
    public static function cost(array $partsCents, int $minutes, ?int $hourlyCents, int $travelCents, int $extraCents): array
    {
        $complete = ! in_array(null, $partsCents, true);
        $parts = (int) array_sum(array_map(fn ($v) => $v ?? 0, $partsCents));
        $labor = 0;
        if ($minutes > 0) {
            if ($hourlyCents === null) {
                $complete = false;
            } else {
                $labor = intdiv($minutes * $hourlyCents + 59, 60);
            }
        }

        return ['parts' => $parts, 'labor' => $labor, 'travel' => max(0, $travelCents), 'extra' => max(0, $extraCents), 'total' => $parts + $labor + max(0, $travelCents) + max(0, $extraCents), 'complete' => $complete];
    }

    /** Termo de conclusão: texto com os dados do aceite e código (sha256) para conferência. */
    public static function term(string $company, string $orderCode, string $kindLabel, string $name, ?string $docMasked, string $at, int $volumes, array $pending): array
    {
        $text = "Termo de conclusão — {$kindLabel}\nPedido {$orderCode} · {$company}\n"
            ."Recebido e conferido por {$name}".($docMasked ? " ({$docMasked})" : '')." em {$at}.\n"
            .($volumes ? "Volumes entregues: {$volumes}.\n" : '')
            .($pending ? 'Pendências registradas: '.implode('; ', $pending).".\n" : "Sem pendências.\n")
            .'O cliente declara que conferiu o serviço no estado em que foi entregue; defeitos de fabricação seguem a garantia.';

        return ['text' => $text, 'hash' => hash('sha256', $text)];
    }
}
