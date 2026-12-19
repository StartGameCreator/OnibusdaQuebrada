<?php

namespace App\Domains\Marcenaria\Engine;

/**
 * Fluxo de caixa da marcenaria (ADR-067), PHP puro, centavos inteiros.
 * Realizado = o que foi pago/recebido (pela data de pagamento); previsto = em aberto (pela data de vencimento).
 * Vencido = em aberto com vencimento antes de hoje.
 */
final class CashFlow
{
    /**
     * @param  list<array{kind: string, amount_cents: int, due_on: string, paid_on: ?string, status: string}>  $tx
     * @param  string  $today  AAAA-MM-DD
     */
    public function summary(array $tx, string $today, string $fromMonth, int $months): array
    {
        $out = [];
        [$y, $m] = array_map('intval', explode('-', $fromMonth));
        for ($i = 0; $i < $months; $i++) {
            $key = sprintf('%04d-%02d', $y + intdiv($m - 1 + $i, 12), (($m - 1 + $i) % 12) + 1);
            $out[$key] = ['month' => $key, 'received' => 0, 'paid' => 0, 'to_receive' => 0, 'to_pay' => 0];
        }
        $overdue = ['receivable' => 0, 'payable' => 0];
        foreach ($tx as $t) {
            if ($t['status'] === 'cancelled') {
                continue;
            }
            $in = $t['kind'] === 'receivable';
            if ($t['status'] === 'paid' && $t['paid_on']) {
                $k = substr($t['paid_on'], 0, 7);
                if (isset($out[$k])) {
                    $out[$k][$in ? 'received' : 'paid'] += $t['amount_cents'];
                }
            } elseif ($t['status'] === 'open') {
                $k = substr($t['due_on'], 0, 7);
                if (isset($out[$k])) {
                    $out[$k][$in ? 'to_receive' : 'to_pay'] += $t['amount_cents'];
                }
                if ($t['due_on'] < $today) {
                    $overdue[$in ? 'receivable' : 'payable'] += $t['amount_cents'];
                }
            }
        }
        $balance = 0;
        foreach ($out as &$row) {
            $row['net_realized'] = $row['received'] - $row['paid'];
            $row['net_projected'] = $row['net_realized'] + $row['to_receive'] - $row['to_pay'];
            $balance += $row['net_projected'];
            $row['balance_projected'] = $balance;
        }

        return ['months' => array_values($out), 'overdue' => $overdue,
            'totals' => ['received' => array_sum(array_column($out, 'received')), 'paid' => array_sum(array_column($out, 'paid')),
                'to_receive' => array_sum(array_column($out, 'to_receive')), 'to_pay' => array_sum(array_column($out, 'to_pay'))]];
    }
}
