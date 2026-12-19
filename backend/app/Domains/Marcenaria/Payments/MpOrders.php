<?php

namespace App\Domains\Marcenaria\Payments;

/**
 * Regras puras da API de Orders do Mercado Pago usadas no PDV (ADR-075). PHP puro, testado sem Laravel.
 * Documentação oficial consultada em 14/12/2026:
 *  - Pix (Checkout Transparente, Orders): POST /v1/orders, type "online", processing_mode "automatic", total_amount,
 *    external_reference, transactions.payments[].payment_method {id "pix", type "bank_transfer"}, payer.email obrigatório;
 *    validade do Pix entre 30 minutos e 30 dias (ISO 8601). Resposta traz qr_code, qr_code_base64 e ticket_url;
 *    até pagar fica status "action_required" / "waiting_transfer".
 *  - Point (modo PDV): POST /v1/orders, type "point", external_reference (até 64: letras, números, - e _ ; sem dado pessoal),
 *    transactions.payments[].amount com 2 casas ("10.00"), config.point.terminal_id exatamente como na listagem,
 *    print_on_terminal "seller_ticket"|"no_ticket", config.payment_method.default_type debit_card|credit_card|voucher_card|qr,
 *    expiration_time entre PT30S e PT3H (padrão 15 min).
 *  - Status da order: created, at_terminal, processed (processed|accredited|partially_refunded), action_required
 *    (no Point: conferir no terminal — "esse status não será modificado"), failed, canceled, expired, refunded.
 *  - Toda criação/cancelamento/estorno leva X-Idempotency-Key; confirmação só pela notificação (tópico order) + GET /v1/orders/{id}.
 */
final class MpOrders
{
    public static function money(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function cents(string|int|float|null $v): int
    {
        return (int) round(((float) $v) * 100);
    }

    /** Referência sem dado pessoal: pdv-{id da cobrança}-{aleatório}. */
    public static function reference(int $chargeId, string $random): string
    {
        return substr('pdv-'.$chargeId.'-'.preg_replace('/[^A-Za-z0-9]/', '', $random), 0, 64);
    }

    public static function pointBody(string $ref, int $cents, string $terminalId, ?string $defaultType, bool $printTicket, string $description): array
    {
        $body = ['type' => 'point', 'external_reference' => $ref, 'expiration_time' => 'PT15M', 'description' => mb_substr($description, 0, 150),
            'transactions' => ['payments' => [['amount' => self::money($cents)]]],
            'config' => ['point' => ['terminal_id' => $terminalId, 'print_on_terminal' => $printTicket ? 'seller_ticket' : 'no_ticket']]];
        if (in_array($defaultType, ['debit_card', 'credit_card', 'voucher_card', 'qr'], true)) {
            $body['config']['payment_method'] = ['default_type' => $defaultType];
        }

        return $body;
    }

    public static function pixBody(string $ref, int $cents, string $payerEmail, int $minutes = 30): array
    {
        $minutes = max(30, min(60 * 24 * 30, $minutes));

        return ['type' => 'online', 'processing_mode' => 'automatic', 'external_reference' => $ref, 'total_amount' => self::money($cents),
            'transactions' => ['payments' => [['amount' => self::money($cents), 'payment_method' => ['id' => 'pix', 'type' => 'bank_transfer'], 'expiration_time' => 'PT'.$minutes.'M']]],
            'payer' => ['email' => $payerEmail]];
    }

    /**
     * Estado da cobrança a partir da order devolvida pela API. Confere referência e valor; qualquer divergência é erro
     * (nunca aprova). needs_check = Point em action_required: conferir no visor da maquininha.
     *
     * @return array{status: string, detail: ?string, payment_id: ?string, error: ?string}
     */
    public static function state(array $order, int $expectedCents, string $expectedRef, string $method): array
    {
        $out = ['status' => 'pending', 'detail' => $order['status_detail'] ?? null, 'payment_id' => isset($order['transactions']['payments'][0]['id']) ? (string) $order['transactions']['payments'][0]['id'] : null, 'error' => null];
        if (($order['external_reference'] ?? null) !== $expectedRef) {
            return ['status' => 'error', 'error' => 'Referência diferente da cobrança.'] + $out;
        }
        $amount = isset($order['total_amount']) ? self::cents($order['total_amount']) : self::cents($order['transactions']['payments'][0]['amount'] ?? 0);
        if ($amount !== $expectedCents) {
            return ['status' => 'error', 'error' => 'Valor diferente da cobrança.'] + $out;
        }
        $s = (string) ($order['status'] ?? '');
        $d = (string) ($order['status_detail'] ?? '');
        $out['status'] = match (true) {
            $s === 'processed' => 'approved',
            $s === 'refunded' => 'refunded',
            $s === 'canceled' => 'cancelled',
            $s === 'expired' => 'expired',
            $s === 'failed' => 'failed',
            $s === 'action_required' && $method === 'point' && $d === 'action_required' => 'needs_check',
            default => 'pending', // created, at_terminal, action_required/waiting_transfer, waiting_payment, waiting_capture
        };

        return $out;
    }

    /** Dados do Pix para mostrar no PDV. */
    public static function pixData(array $order): array
    {
        $pm = $order['transactions']['payments'][0]['payment_method'] ?? [];

        return ['qr_code' => $pm['qr_code'] ?? null, 'qr_code_base64' => $pm['qr_code_base64'] ?? null, 'ticket_url' => $pm['ticket_url'] ?? null];
    }
}
