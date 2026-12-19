<?php

namespace App\Domains\Marcenaria\Erp;

use App\Domains\Marcenaria\Models\Customer;
use App\Domains\Marcenaria\Models\CustomerCredit;
use App\Domains\Marcenaria\Models\Voucher;
use App\Domains\Tracking\Exceptions\TrackingException;

/** Crédito interno do cliente e vale-compra (ADR-075). Sempre dentro de transação do chamador; trava antes de gastar. */
class CreditService
{
    public function balance(int $workshopId, int $customerId): int
    {
        return (int) CustomerCredit::where('workshop_id', $workshopId)->where('customer_id', $customerId)->sum('amount_cents');
    }

    public function add(int $workshopId, int $customerId, int $amount, string $kind, ?int $saleId, ?string $note, ?int $userId): void
    {
        CustomerCredit::create(['workshop_id' => $workshopId, 'customer_id' => $customerId, 'amount_cents' => $amount, 'kind' => $kind, 'pos_sale_id' => $saleId,
            'note' => $note ? mb_substr($note, 0, 300) : null, 'user_id' => $userId, 'created_at' => now()]);
    }

    /** Usa crédito: trava o cliente para dois caixas não gastarem o mesmo saldo. */
    public function spend(int $workshopId, int $customerId, int $amount, int $saleId, int $userId): void
    {
        Customer::where('workshop_id', $workshopId)->whereKey($customerId)->lockForUpdate()->firstOrFail();
        $bal = $this->balance($workshopId, $customerId);
        if ($amount > $bal) {
            throw new TrackingException('insufficient_credit', 'Crédito do cliente insuficiente (saldo '.number_format($bal / 100, 2, ',', '.').').', 422);
        }
        $this->add($workshopId, $customerId, -$amount, 'used', $saleId, null, $userId);
    }

    public function findVoucher(int $workshopId, string $code, bool $lock = false): Voucher
    {
        $q = Voucher::where('workshop_id', $workshopId)->where('code', strtoupper(trim($code)));
        $v = ($lock ? $q->lockForUpdate() : $q)->first() ?? throw new TrackingException('voucher_not_found', 'Vale-compra não encontrado.', 404);
        if ($v->status !== 'active' || $v->balance_cents <= 0) {
            throw new TrackingException('voucher_used', 'Este vale-compra já foi usado ou cancelado.', 422);
        }
        if ($v->expires_on && $v->expires_on->lt(today())) {
            throw new TrackingException('voucher_expired', 'Este vale-compra venceu em '.$v->expires_on->format('d/m/Y').'.', 422);
        }

        return $v;
    }

    public function spendVoucher(int $workshopId, string $code, int $amount): Voucher
    {
        $v = $this->findVoucher($workshopId, $code, true);
        if ($amount > $v->balance_cents) {
            throw new TrackingException('insufficient_voucher', 'O vale tem só '.number_format($v->balance_cents / 100, 2, ',', '.').' de saldo.', 422);
        }
        $left = (int) $v->balance_cents - $amount;
        $v->update(['balance_cents' => $left, 'status' => $left === 0 ? 'used' : 'active']);

        return $v;
    }

    public function restoreVoucher(int $voucherId, int $amount): void
    {
        $v = Voucher::lockForUpdate()->find($voucherId);
        $v?->update(['balance_cents' => (int) $v->balance_cents + $amount, 'status' => 'active']);
    }

    /** Código sem letras que confundem (0/O, 1/I/L). */
    public function issue(int $workshopId, int $amount, ?int $customerId, ?string $expiresOn, ?int $saleId, int $userId): Voucher
    {
        $alphabet = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
        do {
            $code = '';
            for ($i = 0; $i < 10; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
        } while (Voucher::where('workshop_id', $workshopId)->where('code', $code)->exists());

        return Voucher::create(['workshop_id' => $workshopId, 'code' => $code, 'initial_cents' => $amount, 'balance_cents' => $amount, 'customer_id' => $customerId,
            'expires_on' => $expiresOn, 'status' => 'active', 'origin_sale_id' => $saleId, 'created_by' => $userId]);
    }
}
