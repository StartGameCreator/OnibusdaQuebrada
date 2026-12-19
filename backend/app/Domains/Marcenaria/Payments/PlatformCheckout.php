<?php

namespace App\Domains\Marcenaria\Payments;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Models\Plan;
use App\Domains\Marcenaria\Models\PlatformCharge;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Marcenaria\Services\ChargeService;
use App\Domains\Marcenaria\Services\PlanService;
use App\Domains\Marcenaria\Services\PlatformSettings;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Cobrança recebida pela própria plataforma (ADR-071): recarga da carteira pré-paga e compra de plano.
 * Checkout Pro criado com o Access Token da aplicação da plataforma (credenciais de produção da conta do Marceneiros,
 * conforme a documentação oficial: "Access Token … utilizado no backend para autenticar as solicitações"), sem split.
 * Confirmação só pelo webhook assinado + GET /v1/payments/{id} com o mesmo token, conferindo referência, valor e moeda.
 * Desligado até MARCENARIA_PLATFORM_CHECKOUT_ENABLED=true e MERCADOPAGO_PLATFORM_ACCESS_TOKEN. NÃO TESTADO com o Mercado Pago real.
 */
class PlatformCheckout
{
    private const API = 'https://api.mercadopago.com';

    public function __construct(private readonly AuditLogger $audit, private readonly PlatformSettings $settings) {}

    public function enabled(): bool
    {
        return (bool) config('onibus.marcenaria.platform_checkout_enabled') && (string) config('services.mercadopago.platform_access_token') !== ''
            && (string) config('services.mercadopago.webhook_secret') !== '';
    }

    private function token(): string
    {
        return (string) config('services.mercadopago.platform_access_token');
    }

    /** O webhook é desta conta? (user_id da notificação = conta da plataforma, quando informada no .env) */
    public function ownsNotification(string $userId): bool
    {
        $mine = (string) config('services.mercadopago.platform_user_id');

        return $this->enabled() && $mine !== '' && $userId === $mine;
    }

    public function topUp(string $ownerType, int $ownerId, int $cents, User $by, string $backPath): array
    {
        $min = (int) ($this->settings->int('wallet_topup_min_cents') ?? 100);
        if ($cents < max(100, $min) || $cents > 10_000_000) {
            throw new TrackingException('amount_invalid', 'Valor mínimo de recarga: R$ '.number_format(max(100, $min) / 100, 2, ',', '.').'.', 422);
        }

        return $this->start(['kind' => 'wallet_topup', 'owner_type' => $ownerType, 'owner_id' => $ownerId, 'amount_cents' => $cents], 'Recarga de crédito — Marceneiros da Quebrada', $by, $backPath);
    }

    public function buyPlan(Workshop $w, Plan $plan, User $by, string $backPath): array
    {
        if (! $plan->active || (int) $plan->price_cents <= 0) {
            throw new TrackingException('plan_invalid', 'Plano não disponível.', 422);
        }

        return $this->start(['kind' => 'plan', 'owner_type' => 'workshop', 'owner_id' => $w->id, 'plan_id' => $plan->id, 'periods' => 1, 'amount_cents' => (int) $plan->price_cents],
            "Plano {$plan->name} — Marceneiros da Quebrada", $by, $backPath);
    }

    private function start(array $data, string $title, User $by, string $backPath): array
    {
        if (! $this->enabled()) {
            throw new TrackingException('checkout_disabled', 'O pagamento pelo site ainda não está ligado. Fale com a equipe do Marceneiros.', 422);
        }
        $c = PlatformCharge::create($data + ['reference' => 'plat_'.Str::uuid(), 'status' => 'pending', 'created_by_user_id' => $by->id]);
        $front = rtrim((string) config('onibus.marceneiro_frontend_url'), '/').$backPath;
        $body = ['items' => [['id' => (string) $c->id, 'title' => mb_substr($title, 0, 250), 'quantity' => 1, 'currency_id' => 'BRL', 'unit_price' => round($c->amount_cents / 100, 2)]],
            'payer' => ['email' => (string) $by->email], 'external_reference' => $c->reference,
            'notification_url' => rtrim((string) config('app.url'), '/').'/api/v1/marceneiro/mercadopago/webhook',
            'back_urls' => ['success' => $front, 'pending' => $front, 'failure' => $front], 'auto_return' => 'approved', 'statement_descriptor' => 'MARCENEIROS'];
        $res = Http::withToken($this->token())->withHeaders(['X-Idempotency-Key' => $c->reference])->timeout(20)->post(self::API.'/checkout/preferences', $body);
        if (! $res->successful() || ! $res->json('id')) {
            $c->update(['status' => 'cancelled']);
            throw new TrackingException('mp_preference', 'O Mercado Pago não abriu o pagamento agora. Tente de novo em instantes.', 502);
        }
        $c->update(['preference_id' => (string) $res->json('id')]);
        $this->audit->log('marcenaria.platform_checkout', $c, ['kind' => $c->kind, 'amount' => $c->amount_cents], $by->id);
        $sandbox = str_starts_with($this->token(), 'TEST-');

        return ['url' => (string) ($sandbox ? ($res->json('sandbox_init_point') ?: $res->json('init_point')) : $res->json('init_point')), 'charge_id' => $c->id];
    }

    public function fetch(string $paymentId): array
    {
        $res = Http::withToken($this->token())->timeout(15)->get(self::API.'/v1/payments/'.rawurlencode($paymentId));
        if (! $res->ok()) {
            throw new TrackingException('mp_payment', 'Não foi possível consultar o pagamento no Mercado Pago.', 502);
        }

        return (array) $res->json();
    }

    /** Aplica o pagamento consultado na API. Idempotente. Pública para teste com dados simulados. */
    public function apply(array $mp): ?PlatformCharge
    {
        $c = PlatformCharge::where('reference', (string) ($mp['external_reference'] ?? ''))->first()
            ?? throw new TrackingException('unknown_payment', 'Cobrança da plataforma sem referência conhecida.', 422);
        $amount = (int) round(((float) ($mp['transaction_amount'] ?? 0)) * 100);
        if ($amount !== (int) $c->amount_cents || ($mp['currency_id'] ?? 'BRL') !== 'BRL') {
            $c->update(['provider_data' => ['mismatch' => true, 'status' => $mp['status'] ?? null, 'amount' => $amount]]);
            throw new TrackingException('amount_mismatch', "Valor do Mercado Pago ({$amount}) diferente da cobrança ({$c->amount_cents}).", 422);
        }
        $status = (string) ($mp['status'] ?? 'pending');

        return DB::transaction(function () use ($c, $mp, $status) {
            $c = PlatformCharge::whereKey($c->id)->lockForUpdate()->first();
            $by = User::find($c->created_by_user_id);
            $slim = array_intersect_key($mp, array_flip(['id', 'status', 'status_detail', 'payment_type_id', 'transaction_amount', 'date_approved', 'live_mode']));
            if ($status === 'approved' && $c->status === 'pending') {
                $c->update(['status' => 'approved', 'approved_at' => now(), 'provider_payment_id' => (string) ($mp['id'] ?? ''), 'provider_data' => $slim]);
                $note = 'Mercado Pago #'.($mp['id'] ?? '');
                if ($c->kind === 'wallet_topup') {
                    app(ChargeService::class)->topUp($c->owner_type, (int) $c->owner_id, (int) $c->amount_cents, 'topup', $note, $by);
                } elseif ($c->kind === 'plan' && ($w = Workshop::find($c->owner_id)) && ($plan = Plan::find($c->plan_id))) {
                    app(PlanService::class)->activate($w, $plan, (int) $c->periods, (int) $c->amount_cents, $note, $by);
                }
            } elseif (in_array($status, ['rejected', 'cancelled'], true) && $c->status === 'pending') {
                $c->update(['status' => 'rejected', 'provider_data' => $slim]);
            } elseif (in_array($status, ['refunded', 'charged_back'], true) && $c->status === 'approved') {
                $c->update(['status' => 'refunded', 'provider_data' => $slim]);
                if ($c->kind === 'wallet_topup') {
                    app(ChargeService::class)->topUp($c->owner_type, (int) $c->owner_id, -(int) $c->amount_cents, 'adjust', 'Estorno Mercado Pago #'.($mp['id'] ?? ''), $by);
                }
                // plano estornado: a equipe decide se cancela (fica no registro de auditoria)
            }
            $this->audit->log('marcenaria.platform_payment_'.$status, $c, ['mp' => (string) ($mp['id'] ?? '')], null);

            return $c;
        });
    }
}
