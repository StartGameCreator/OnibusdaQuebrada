<?php

namespace App\Domains\Barbearia\Engine;

/** Regras de sinal e cancelamento configuradas pela barbearia (PHP puro). */
final class Policy
{
    /** Sinal: none | percent (bp) | full. */
    public static function deposit(int $totalCents, string $mode, int $bp = 0): int
    {
        return match ($mode) {
            'none' => 0,
            'full' => $totalCents,
            'percent' => min($totalCents, intdiv($totalCents * max(0, min(10000, $bp)), 10000)),
            default => throw new BbError('invalid_deposit', 'Regra de sinal inválida.'),
        };
    }

    /** O cliente pode cancelar sozinho até $windowHours antes; depois só a barbearia. */
    public static function customerCanCancel(int $startTs, int $nowTs, int $windowHours): bool
    {
        return $nowTs <= $startTs - max(0, $windowHours) * 3600;
    }

    /** Sinal devolvido quando o cliente cancela no prazo ou a barbearia cancela. */
    public static function refundOnCancel(bool $byShop, bool $inWindow): bool
    {
        return $byShop || $inWindow;
    }
}
