<?php

namespace App\Domains\Barbearia\Payments;

use App\Domains\Barbearia\Models\Appointment;
use App\Domains\Barbearia\Models\DepositPayment;
use App\Domains\Barbearia\Models\PaymentAccount;
use App\Domains\Barbearia\Models\Shop;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Mercado Pago das barbearias (ADR-088), no mesmo modelo já documentado no Marceneiros (ADR-066): cada barbearia liga a
 * PRÓPRIA conta por OAuth e o sinal do agendamento é cobrado com o token dela (Checkout Pro); o dinheiro cai direto na
 * barbearia. A confirmação vem da consulta a /v1/payments/{id} depois do webhook assinado — nunca do retorno do navegador.
 * Comissão da plataforma: zero por decisão do responsável (cobranças liberadas por enquanto).
 *
 * NÃO TESTADO contra o Mercado Pago real: fica desligado (onibus.barbearia.checkout_enabled=false) até testar no sandbox.
 */
class BbMercadoPago
{
    private const API = 'https://api.mercadopago.com';

    public function configured(): bool
    {
        return (string) config('services.mercadopago.client_id') !== '' && (string) config('services.mercadopago.client_secret') !== ''
            && (string) config('services.mercadopago.barbearia_redirect_uri') !== '';
    }

    public function checkoutEnabled(): bool
    {
        return (bool) config('onibus.barbearia.checkout_enabled') && $this->configured() && (string) config('services.mercadopago.webhook_secret') !== '';
    }

    /** A barbearia pode cobrar sinal online agora? */
    public function available(Shop $shop): bool
    {
        return $this->checkoutEnabled() && PaymentAccount::where('shop_id', $shop->id)->where('status', 'connected')->exists();
    }

    public function authorizeUrl(Shop $shop, int $userId): string
    {
        if (! $this->configured()) {
            throw new TrackingException('mp_not_configured', 'A ligação com o Mercado Pago ainda não foi ativada pela equipe da plataforma.', 422);
        }
        $state = Crypt::encryptString(json_encode(['s' => $shop->id, 'u' => $userId, 't' => now()->timestamp, 'n' => Str::random(16)]));

        return 'https://auth.mercadopago.com.br/authorization?'.http_build_query(['client_id' => config('services.mercadopago.client_id'), 'response_type' => 'code',
            'platform_id' => 'mp', 'state' => $state, 'redirect_uri' => config('services.mercadopago.barbearia_redirect_uri')]);
    }

    /** @return array{shop_id:int, user_id:int} */
    public function readState(string $state): array
    {
        try {
            $s = json_decode(Crypt::decryptString($state), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw new TrackingException('mp_state', 'Link de ligação inválido. Tente de novo pelo painel.', 422);
        }
        if (now()->timestamp - (int) ($s['t'] ?? 0) > 900) {
            throw new TrackingException('mp_state', 'O link expirou (15 min). Tente de novo pelo painel.', 422);
        }

        return ['shop_id' => (int) $s['s'], 'user_id' => (int) $s['u']];
    }

    public function exchange(int $shopId, string $code): PaymentAccount
    {
        $res = Http::asForm()->timeout(15)->post(self::API.'/oauth/token', ['client_id' => config('services.mercadopago.client_id'),
            'client_secret' => config('services.mercadopago.client_secret'), 'grant_type' => 'authorization_code', 'code' => $code,
            'redirect_uri' => config('services.mercadopago.barbearia_redirect_uri')]);
        if (! $res->ok() || ! $res->json('access_token')) {
            throw new TrackingException('mp_exchange', 'O Mercado Pago não confirmou a ligação. Tente de novo.', 422);
        }

        return PaymentAccount::updateOrCreate(['shop_id' => $shopId], ['provider' => 'mercadopago', 'mp_user_id' => (string) $res->json('user_id'),
            'access_token' => $res->json('access_token'), 'refresh_token' => $res->json('refresh_token'), 'public_key' => $res->json('public_key'),
            'expires_at' => now()->addSeconds((int) ($res->json('expires_in') ?? 0)), 'live_mode' => (bool) $res->json('live_mode'), 'status' => 'connected', 'connected_at' => now()]);
    }

    public function token(PaymentAccount $a): string
    {
        if ($a->status !== 'connected' || ! $a->access_token) {
            throw new TrackingException('mp_not_connected', 'A barbearia ainda não ligou a conta do Mercado Pago.', 422);
        }
        if ($a->expires_at && $a->expires_at->lt(now()->addDays(7)) && $a->refresh_token) {
            $res = Http::asForm()->timeout(15)->post(self::API.'/oauth/token', ['client_id' => config('services.mercadopago.client_id'),
                'client_secret' => config('services.mercadopago.client_secret'), 'grant_type' => 'refresh_token', 'refresh_token' => $a->refresh_token]);
            if ($res->ok() && $res->json('access_token')) {
                $a->update(['access_token' => $res->json('access_token'), 'refresh_token' => $res->json('refresh_token') ?: $a->refresh_token,
                    'expires_at' => now()->addSeconds((int) ($res->json('expires_in') ?? 0))]);
            } elseif ($a->expires_at->isPast()) {
                $a->update(['status' => 'expired']);
                throw new TrackingException('mp_expired', 'A ligação com o Mercado Pago expirou. A barbearia precisa ligar de novo.', 422);
            }
        }

        return (string) $a->access_token;
    }

    public function preference(PaymentAccount $a, Appointment $ap, DepositPayment $p, string $payerEmail): array
    {
        $front = rtrim((string) config('onibus.barbeiros_frontend_url'), '/');
        $body = [
            'items' => [['id' => $ap->code, 'title' => mb_substr('Sinal do horário '.$ap->code.' — '.$ap->shop->name, 0, 250), 'quantity' => 1, 'currency_id' => 'BRL',
                'unit_price' => round($p->amount_cents / 100, 2)]],
            'payer' => ['email' => $payerEmail],
            'external_reference' => $p->idempotency_key,
            'notification_url' => rtrim((string) config('app.url'), '/').'/api/v1/barbeiros/mercadopago/webhook',
            'back_urls' => ['success' => "{$front}/meus-horarios", 'pending' => "{$front}/meus-horarios", 'failure' => "{$front}/meus-horarios"],
            'auto_return' => 'approved',
            'expiration_date_to' => $ap->payment_expires_at?->toIso8601String(),
            'expires' => true,
            'statement_descriptor' => 'BARBEIROS',
        ];
        $res = Http::withToken($this->token($a))->withHeaders(['X-Idempotency-Key' => $p->idempotency_key])->timeout(20)->post(self::API.'/checkout/preferences', $body);
        if (! $res->successful() || ! $res->json('id')) {
            throw new TrackingException('mp_preference', 'O Mercado Pago não abriu o pagamento agora. Tente de novo em instantes.', 502);
        }

        return ['id' => (string) $res->json('id'), 'url' => (string) ($a->live_mode ? $res->json('init_point') : ($res->json('sandbox_init_point') ?: $res->json('init_point')))];
    }

    public function payment(PaymentAccount $a, string $paymentId): array
    {
        $res = Http::withToken($this->token($a))->timeout(15)->get(self::API.'/v1/payments/'.rawurlencode($paymentId));
        if (! $res->ok()) {
            throw new TrackingException('mp_payment', 'Não foi possível consultar o pagamento no Mercado Pago.', 502);
        }

        return (array) $res->json();
    }

    public function refund(PaymentAccount $a, string $paymentId, string $idempotencyKey): array
    {
        $res = Http::withToken($this->token($a))->withHeaders(['X-Idempotency-Key' => $idempotencyKey])->timeout(20)
            ->post(self::API.'/v1/payments/'.rawurlencode($paymentId).'/refunds', (object) []);
        if (! $res->successful()) {
            throw new TrackingException('mp_refund', 'O Mercado Pago não confirmou a devolução. Tente de novo ou devolva pelo painel do Mercado Pago.', 502);
        }

        return (array) $res->json();
    }
}
