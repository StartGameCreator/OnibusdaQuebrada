<?php

namespace App\Domains\Marcenaria\Engine;

/**
 * Proposta comercial (ADR-079, seção 14). PHP puro.
 * Hash do conteúdo (JSON canônico, chaves ordenadas) para provar o que foi aprovado; cronograma de pagamento por etapa
 * em pontos-base (soma 100%), com valores em centavos que somam exatamente o total (sobra vai para a primeira etapa).
 */
final class Proposal
{
    public const TRIGGERS = ['approval' => 'Na aprovação', 'production' => 'No início da produção', 'delivery' => 'Na entrega', 'completion' => 'Na conclusão (montagem)', 'date' => 'Em data combinada'];

    private static function canon(mixed $v): mixed
    {
        if (is_array($v)) {
            if (! array_is_list($v)) {
                ksort($v);
            }

            return array_map([self::class, 'canon'], $v);
        }

        return $v;
    }

    public static function hash(array $content): string
    {
        return hash('sha256', json_encode(self::canon($content), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION));
    }

    /**
     * @param  list<array{label: string, bp: int, trigger: string, due_days?: int, due_on?: ?string}>  $stages
     * @return list<array{label: string, bp: int, trigger: string, due_days: int, due_on: ?string, amount_cents: int}>
     */
    public static function schedule(int $total, array $stages): array
    {
        if (! $stages) {
            throw new EngineError('empty_schedule', 'Informe ao menos uma etapa de pagamento.');
        }
        if (count($stages) > 12) {
            throw new EngineError('too_many_stages', 'No máximo 12 etapas de pagamento.');
        }
        $sum = 0;
        foreach ($stages as $s) {
            if (($s['bp'] ?? 0) <= 0 || ! isset(self::TRIGGERS[$s['trigger'] ?? ''])) {
                throw new EngineError('bad_stage', 'Cada etapa precisa de um percentual positivo e de um momento de cobrança válido.');
            }
            if ($s['trigger'] === 'date' && empty($s['due_on'])) {
                throw new EngineError('bad_stage', 'Etapa "em data combinada" precisa da data.');
            }
            $sum += (int) $s['bp'];
        }
        if ($sum !== 10000) {
            throw new EngineError('schedule_not_100', 'As etapas precisam somar 100% (somam '.number_format($sum / 100, 2, ',', '').'%).');
        }
        $out = [];
        $acc = 0;
        foreach ($stages as $s) {
            $amount = intdiv($total * (int) $s['bp'], 10000);
            $acc += $amount;
            $out[] = ['label' => mb_substr(trim($s['label']) ?: 'Parcela', 0, 80), 'bp' => (int) $s['bp'], 'trigger' => $s['trigger'], 'due_days' => max(0, (int) ($s['due_days'] ?? 0)),
                'due_on' => $s['trigger'] === 'date' ? $s['due_on'] : null, 'amount_cents' => $amount];
        }
        $out[0]['amount_cents'] += $total - $acc;

        return $out;
    }

    /** CPF/CNPJ só com dígitos → máscara que esconde o meio (para mostrar e guardar junto do hash). */
    public static function maskDocument(string $digits): ?string
    {
        $d = preg_replace('/\D/', '', $digits);

        return match (strlen($d)) {
            11 => '***.'.substr($d, 3, 3).'.'.substr($d, 6, 3).'-**',
            14 => substr($d, 0, 2).'.***.***/'.substr($d, 8, 4).'-**',
            default => null,
        };
    }
}
