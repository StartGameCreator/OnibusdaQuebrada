<?php

namespace App\Domains\Billing\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Advertising\Models\AdvertisingCampaign;
use App\Domains\Billing\Models\Invoice;
use App\Domains\Billing\Models\Payment;
use App\Domains\Billing\Models\Subscription;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Integrations\Payments\PaymentGateway;
use Illuminate\Support\Facades\DB;

/** Cobrança de campanhas: assinatura do plano → fatura → cobrança no provedor → confirmação por webhook. */
final class BillingService
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly AuditLogger $audit,
    ) {}

    public function checkout(AdvertisingCampaign $campaign, string $method): Payment
    {
        $campaign->loadMissing(['plan', 'advertiser']);
        if (! in_array($campaign->status, ['draft', 'pending_payment'], true)) {
            throw new TrackingException('campaign_not_payable', 'Esta campanha não está aguardando pagamento.', 409);
        }
        if ($campaign->advertiser->status !== 'approved') {
            throw new TrackingException('advertiser_not_approved', 'O cadastro do anunciante ainda não foi aprovado.', 403);
        }
        if (! $campaign->creatives()->exists()) {
            throw new TrackingException('no_creatives', 'Envie ao menos uma peça antes de pagar.', 422);
        }

        return DB::transaction(function () use ($campaign, $method) {
            $invoice = Invoice::where('advertising_campaign_id', $campaign->id)->where('status', 'open')->first();
            if (! $invoice) {
                $sub = Subscription::create([
                    'advertiser_id' => $campaign->advertiser_id,
                    'advertising_campaign_id' => $campaign->id,
                    'advertising_plan_id' => $campaign->advertising_plan_id,
                    'starts_on' => $campaign->starts_on,
                    'ends_on' => $campaign->ends_on,
                ]);
                $invoice = Invoice::create([
                    'advertiser_id' => $campaign->advertiser_id,
                    'subscription_id' => $sub->id,
                    'advertising_campaign_id' => $campaign->id,
                    'description' => "Plano {$campaign->plan->name} — campanha \"{$campaign->name}\" ({$campaign->starts_on->format('d/m/Y')} a {$campaign->ends_on->format('d/m/Y')})",
                    'amount_cents' => $campaign->plan->price_cents, // valor vem do plano cadastrado no painel
                    'due_on' => now()->addDays(3)->toDateString(),
                ]);
            }

            $charge = $this->gateway->createCharge($invoice, $campaign->advertiser, $method);
            $payment = Payment::create([
                ...$charge,
                'invoice_id' => $invoice->id,
                'provider' => $this->gateway->name(),
                'method' => $method,
                'amount_cents' => $invoice->amount_cents,
            ]);
            $campaign->update(['status' => 'pending_payment']);
            $this->audit->log('billing.checkout', $invoice, ['method' => $method, 'provider' => $this->gateway->name()]);

            return $payment;
        });
    }

    /** Aplica o resultado do pagamento (webhook ou simulação no sandbox). Idempotente. */
    public function applyStatus(Payment $payment, string $status): void
    {
        DB::transaction(function () use ($payment, $status) {
            $payment->refresh();
            if ($payment->status === $status) {
                return;
            }
            $payment->update(['status' => $status, 'confirmed_at' => $status === 'confirmed' ? now() : $payment->confirmed_at]);
            $invoice = $payment->invoice;

            if ($status === 'confirmed') {
                $invoice->update(['status' => 'paid', 'paid_at' => now()]);
                Subscription::whereKey($invoice->subscription_id)->update(['status' => 'active']);
                $invoice->campaign?->update(['status' => 'pending_review']); // pago → revisão das peças
            } elseif ($status === 'refunded') {
                $invoice->update(['status' => 'refunded']);
                $invoice->campaign?->update(['status' => 'paused']);
            }
            $this->audit->log('billing.payment.'.$status, $payment, ['invoice_id' => $invoice->id]);
        });
    }
}
