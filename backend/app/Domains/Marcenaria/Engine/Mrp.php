<?php

namespace App\Domains\Marcenaria\Engine;

use DateTimeImmutable;

/**
 * MRP (ADR-077, seção 21): necessidade bruta e líquida de um item, por data, cruzando estoque livre, reservas do próprio
 * projeto, pedidos de compra em aberto (pela data prevista) e prazo do fornecedor. PHP puro; datas no formato Y-m-d.
 *
 * Atende as necessidades na ordem da data: primeiro a reserva do próprio projeto, depois o estoque livre (saldo menos todas
 * as reservas), depois os pedidos de compra na ordem de chegada; o que faltar precisa ser comprado e só chega em hoje + prazo.
 * Atraso = dias entre a data da necessidade e a data em que o material estará disponível.
 */
final class Mrp
{
    private static function days(string $a, string $b): int
    {
        return (int) (new DateTimeImmutable($a))->diff(new DateTimeImmutable($b))->format('%r%a');
    }

    private static function add(string $d, int $n): string
    {
        return (new DateTimeImmutable($d))->modify(($n >= 0 ? '+' : '').$n.' days')->format('Y-m-d');
    }

    private static function round(float $q, bool $integer): float
    {
        return $integer ? (float) ceil($q - 1e-9) : ceil($q * 1000 - 1e-6) / 1000;
    }

    /**
     * @param  list<array{ref: string, date: string, qty: float, reserved?: float}>  $demands
     * @param  list<array{ref: string, date: string, qty: float}>  $receipts  pedidos de compra em aberto (saldo a receber)
     */
    public static function item(array $demands, float $onHand, float $reservedTotal, array $receipts, ?int $leadDays, string $today, bool $integer): array
    {
        usort($demands, fn ($a, $b) => $a['date'] <=> $b['date']);
        usort($receipts, fn ($a, $b) => $a['date'] <=> $b['date']);
        $free = max(0.0, $onHand - $reservedTotal);
        $freeStart = $free;
        $rem = array_map(fn ($r) => (float) $r['qty'], $receipts);
        $arrival = $leadDays !== null ? self::add($today, $leadDays) : null;
        $short = 0.0;
        $orderBy = null;
        $rows = [];
        foreach ($demands as $d) {
            $need = (float) $d['qty'];
            $own = min($need, (float) ($d['reserved'] ?? 0));
            $need -= $own;
            $fromStock = min($need, $free);
            $free -= $fromStock;
            $need -= $fromStock;
            $avail = $today;
            $fromOrders = 0.0;
            foreach ($receipts as $i => $r) {
                if ($need <= 1e-9) {
                    break;
                }
                if ($rem[$i] <= 1e-9) {
                    continue;
                }
                $t = min($need, $rem[$i]);
                $rem[$i] -= $t;
                $need -= $t;
                $fromOrders += $t;
                $avail = max($avail, max($r['date'], $today));
            }
            $missing = $need > 1e-9 ? $need : 0.0;
            $buyBy = null;
            if ($missing > 0) {
                $short += $missing;
                $avail = $arrival !== null ? max($avail, $arrival) : null;
                if ($leadDays !== null) {
                    $buyBy = self::add($d['date'], -$leadDays);
                    $orderBy = $orderBy === null ? $buyBy : min($orderBy, $buyBy);
                }
            }
            $rows[] = ['ref' => $d['ref'], 'date' => $d['date'], 'qty' => (float) $d['qty'], 'from_reserved' => $own, 'from_stock' => $fromStock, 'from_orders' => $fromOrders,
                'missing' => $missing, 'available_on' => $avail, 'delay_days' => $avail === null ? null : max(0, self::days($d['date'], $avail)), 'buy_by' => $buyBy];
        }

        return ['gross' => array_sum(array_map(fn ($d) => (float) $d['qty'], $demands)), 'on_hand' => $onHand, 'reserved' => $reservedTotal, 'free' => $freeStart,
            'on_order' => array_sum(array_map(fn ($r) => (float) $r['qty'], $receipts)), 'net' => self::round($short, $integer), 'order_by' => $orderBy,
            'late_order' => $orderBy !== null && $orderBy < $today, 'lead_days' => $leadDays, 'demands' => $rows,
            'delayed' => array_values(array_filter($rows, fn ($r) => $r['delay_days'] === null || $r['delay_days'] > 0))];
    }
}
