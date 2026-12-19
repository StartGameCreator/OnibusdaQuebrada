<?php

namespace App\Domains\Marcenaria\Engine;

/** Estados do pedido (ADR-066) e o estado correspondente do projeto. Pago só por webhook confirmado ou baixa manual permitida. */
final class OrderFlow
{
    public const LABELS = ['awaiting_payment' => 'Aguardando pagamento', 'paid' => 'Pago', 'in_production' => 'Em produção', 'finishing' => 'Em acabamento', 'ready' => 'Pronto',
        'in_transit' => 'Em transporte', 'assembling' => 'Em montagem', 'completed' => 'Concluído', 'cancelled' => 'Cancelado', 'refunded' => 'Estornado'];

    private const NEXT = [
        'awaiting_payment' => ['paid', 'cancelled'],
        'paid' => ['in_production', 'refunded'],
        'in_production' => ['finishing', 'ready'],
        'finishing' => ['ready'],
        'ready' => ['in_transit', 'assembling', 'completed'],
        'in_transit' => ['assembling', 'completed'],
        'assembling' => ['completed'],
    ];

    /** Projeto digital: liberado com o pagamento; vira concluído no primeiro download (antes disso ainda cabe estorno). */
    private const DIGITAL_NEXT = [
        'awaiting_payment' => ['paid', 'cancelled'],
        'paid' => ['completed', 'refunded'],
    ];

    /** Mudanças que a marcenaria faz à mão (pagamento e estorno vêm do Mercado Pago ou da baixa manual). */
    public const MANUAL = ['in_production', 'finishing', 'ready', 'in_transit', 'assembling', 'completed', 'cancelled'];

    public const PROJECT_STATUS = ['awaiting_payment' => 'awaiting_payment', 'paid' => 'payment_approved', 'in_production' => 'in_production', 'finishing' => 'finishing', 'ready' => 'ready_for_delivery',
        'in_transit' => 'in_transit', 'assembling' => 'assembling', 'completed' => 'completed', 'cancelled' => 'cancelled', 'refunded' => 'cancelled'];

    public static function can(string $from, string $to, ?string $kind = null): bool
    {
        return in_array($to, ($kind === 'digital' ? self::DIGITAL_NEXT : self::NEXT)[$from] ?? [], true);
    }

    public static function next(string $from, ?string $kind = null): array
    {
        return ($kind === 'digital' ? self::DIGITAL_NEXT : self::NEXT)[$from] ?? [];
    }

    /** O que a marcenaria pode fazer à mão neste pedido. Digital: só cancelar antes de pagar. */
    public static function manualNext(string $from, ?string $kind = null): array
    {
        $manual = $kind === 'digital' ? ['cancelled'] : self::MANUAL;

        return array_values(array_intersect(self::next($from, $kind), $manual));
    }
}
