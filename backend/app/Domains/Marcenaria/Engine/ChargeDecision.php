<?php

namespace App\Domains\Marcenaria\Engine;

/**
 * Decide se um uso de serviço de segundo nível é cobrado e de quem (ADR-070). PHP puro.
 * Regra desligada ou sem preço = liberado. Franquia do mês (regra ou plano, vale a maior) = liberado.
 * Quem paga: "workshop" → carteira da marcenaria; "customer" → entra no próximo orçamento do projeto
 * ("order") ou, sem projeto, na carteira do cliente. Carteira sem saldo bloqueia.
 */
final class ChargeDecision
{
    /**
     * @param  array{enabled:bool, payer:string, price_cents:?int, free_quota_month:?int}  $rule
     * @param  bool  $hasProject  há projeto com cliente para levar a cobrança ao orçamento
     */
    public static function decide(array $rule, int $usedThisMonth, ?int $planQuota, bool $hasProject, int $walletBalance): array
    {
        $price = max(0, (int) ($rule['price_cents'] ?? 0));
        if (! ($rule['enabled'] ?? false) || $price === 0) {
            return ['mode' => 'free', 'amount_cents' => 0, 'payer' => $rule['payer'] ?? 'workshop', 'reason' => 'Liberado'];
        }
        $quota = max((int) ($rule['free_quota_month'] ?? 0), (int) ($planQuota ?? 0));
        $payer = $rule['payer'] === 'customer' ? 'customer' : 'workshop';
        if ($usedThisMonth < $quota) {
            return ['mode' => 'quota', 'amount_cents' => 0, 'payer' => $payer, 'reason' => 'Dentro da franquia do mês ('.($usedThisMonth + 1)." de {$quota})"];
        }
        if ($payer === 'customer' && $hasProject) {
            return ['mode' => 'order', 'amount_cents' => $price, 'payer' => $payer, 'reason' => 'Entra no próximo orçamento do projeto'];
        }
        if ($walletBalance >= $price) {
            return ['mode' => 'wallet', 'amount_cents' => $price, 'payer' => $payer, 'reason' => 'Descontado da carteira'];
        }

        return ['mode' => 'blocked', 'amount_cents' => $price, 'payer' => $payer, 'reason' => 'Saldo insuficiente na carteira'];
    }
}
