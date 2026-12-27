<?php

namespace App\Domains\Delivery\Payments;

use App\Domains\Delivery\Models\Order;
use App\Domains\Delivery\Models\Payment;
use App\Domains\Delivery\Models\PaymentAccount;
use App\Domains\Delivery\Models\Store;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Mercado Pago do Delivery Food (ADR-107), no modelo já usado no Marceneiros (ADR-066) e no Barbeiros (ADR-088): cada loja
 * liga a PRÓPRIA conta por OAuth e o pedido é cobrado com o token dela (Checkout Pro). O dinheiro cai na conta da loja.
 *
 * Documentação oficial consultada em 26/12/2026 (Split de Pagamentos 1:1, Integrar checkout, Webhooks):
 * - split exige conta de vendedor com identificação nível 6 (KYC 6) e autorização OAuth de cada loja;
 * - a comissão vai em marketplace_fee, uma por preferência; o Mercado Pago desconta primeiro a tarifa dele;
 * - a página diz que o split 1:1 usa saldo entre contas Mercado Pago e não aceita transferência de outra instituição:
 *   confirmar no sandbox quais meios (Pix de outro banco, cartão) funcionam antes de ligar o split. Por isso o padrão
 *   é anotar a comissão no acerto da loja (DlSettings::commissionMode = ledger) e não enviar marketplace_fee.
 *
 * NÃO TESTADO contra o Mercado Pago real: desligado (onibus.delivery.checkout_enabled=false) até o teste no sandbox.
 */
class DlMercadoPago
{
    private const API = 'https://api.mercadopago.com';

    public function configured(): bool
    {
        return (string) config('services.mercadopago.client_id') !== '' && (string) config('services.mercadopago.client_secret') !== '' && (string) config('services.mercadopago.delivery_redirect_uri') !== '';
    }

    public function checkoutEnabled(): bool
    {
        return (bool) config('onibus.delivery.checkout_enabled') && $this->configured() && (string) config('services.mercadopago.webhook_secret') !== '';
    }

    /** Esta loja pode cobrar pelo site agora? */
    public function available(Store $s): bool
    {
        return $s->online_payment && $this->checkoutEnabled() && $this->account($s->id) !== null;
    }

    public function account(int $storeId): ?PaymentAccount
    {
        return PaymentAccount::where('store_id', $storeId)->where('status', 'connected')->first();
    }

    // ------------------------------------------------------------------ ligação da conta (OAuth)

    public function authorizeUrl(Store $s, int $userId): string
    {
        if (! $this->configured()) {
            throw new TrackingException('mp_not_configured', 'A ligação com o Mercado Pago ainda não foi ativada pela equipe da plataforma.', 422);
        }
        $nonce = Str::random(32);
        Cache::put("dl:mp:state:{$nonce}", $s->id, now()->addMinutes(15));
        $state = Crypt::encryptString((string) json_encode(['s' => $s->id, 'u' => $userId, 'n' => $nonce]));

        return 'https://auth.mercadopago.com.br/authorization?'.http_build_query(['client_id' => config('services.mercadopago.client_id'), 'response_type' => 'code', 'platform_id' => 'mp', 'state' => $state, 'redirect_uri' => config('services.mercadopago.delivery_redirect_uri')]);
    }

    /** O state vale uma vez só e por 15 minutos. @return array{store_id:int, user_id:int} */
    public function readState(string $state): array
    {
        try {
            $s = json_decode(Crypt::decryptString($state), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw new TrackingException('mp_state', 'Link de ligação inválido. Tente de novo pelo painel.', 422);
        }
        if (Cache::pull('dl:mp:state:'.($s['n'] ?? '')) !== $s['s']) {
            throw new TrackingException('mp_state', 'O link expirou ou já foi usado. Tente de novo pelo painel.', 422);
        }

        return ['store_id' => (int) $s['s'], 'user_id' => (int) $s['u']];
    }

    public function exchange(int $storeId, string $code, int $userId): PaymentAccount
    {
        $res = $this->oauth(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => config('services.mercadopago.delivery_redirect_uri')]);
        if (! $res->ok() || ! $res->json('access_token') || ! $res->json('user_id')) {
            throw new TrackingException('mp_exchange', 'O Mercado Pago não confirmou a ligação. Tente de novo.', 422);
        }

        return PaymentAccount::updateOrCreate(['store_id' => $storeId], ['mp_user_id' => (string) $res->json('user_id'), 'access_token' => $res->json('access_token'), 'refresh_token' => $res->json('refresh_token'), 'public_key' => $res->json('public_key'),
            'expires_at' => now()->addSeconds((int) ($res->json('expires_in') ?? 0)), 'live_mode' => (bool) $res->json('live_mode'), 'status' => 'connected', 'connected_at' => now(), 'connected_by' => $userId]);
    }

    private function oauth(array $body): Response
    {
        return Http::asForm()->timeout(15)->post(self::API.'/oauth/token', ['client_id' => config('services.mercadopago.client_id'), 'client_secret' => config('services.mercadopago.client_secret')] + $body);
    }

    /** Token válido da loja; renova quando faltam menos de 7 dias. Uma renovação por vez: o refresh_token é de uso único. */
    public function token(PaymentAccount $a): string
    {
        if ($a->status !== 'connected' || ! $a->access_token) {
            throw new TrackingException('mp_not_connected', 'A loja ainda não ligou a conta do Mercado Pago.', 422);
        }
        if (! $a->expires_at || $a->expires_at->gt(now()->addDays(7)) || ! $a->refresh_token) {
            return (string) $a->access_token;
        }

        return Cache::lock("dl:mp:refresh:{$a->id}", 30)->block(20, function () use ($a) {
            $a->refresh();
            if ($a->expires_at->gt(now()->addDays(7))) {
                return (string) $a->access_token;
            }
            $res = $this->oauth(['grant_type' => 'refresh_token', 'refresh_token' => $a->refresh_token]);
            if ($res->ok() && $res->json('access_token')) {
                $a->update(['access_token' => $res->json('access_token'), 'refresh_token' => $res->json('refresh_token') ?: $a->refresh_token, 'expires_at' => now()->addSeconds((int) ($res->json('expires_in') ?? 0))]);
            } elseif ($a->expires_at->isPast()) {
                $a->update(['status' => 'expired']);
                throw new TrackingException('mp_expired', 'A ligação com o Mercado Pago venceu. A loja precisa ligar de novo.', 422);
            }

            return (string) $a->access_token;
        });
    }

    // ------------------------------------------------------------------ cobrança

    /** Preferência do Checkout Pro criada com o token da loja. Boleto fica fora: o pedido não espera compensação. */
    public function preference(PaymentAccount $a, Order $o, Payment $p, ?string $email): array
    {
        $front = rtrim((string) config('onibus.delivery_frontend_url'), '/')."/pedido/{$o->code}";
        $body = ['items' => [['id' => $o->code, 'title' => mb_substr("Pedido {$o->code}, {$o->store->name}", 0, 250), 'quantity' => 1, 'currency_id' => 'BRL', 'unit_price' => round($p->amount_cents / 100, 2)]],
            'external_reference' => $p->idempotency_key, 'notification_url' => rtrim((string) config('app.url'), '/').'/api/v1/delivery/mercadopago/webhook',
            'back_urls' => ['success' => $front, 'pending' => $front, 'failure' => $front], 'auto_return' => 'approved', 'payment_methods' => ['excluded_payment_types' => [['id' => 'ticket']]],
            'expires' => true, 'expiration_date_to' => $o->expires_at->copy()->tz('America/Sao_Paulo')->format('Y-m-d\TH:i:s.vP'), 'statement_descriptor' => 'DELIVERYFOOD'];
        $email && $body['payer'] = ['email' => $email];
        $p->fee_cents > 0 && $body['marketplace_fee'] = round($p->fee_cents / 100, 2);
        $res = Http::withToken($this->token($a))->withHeaders(['X-Idempotency-Key' => $p->idempotency_key])->timeout(20)->post(self::API.'/checkout/preferences', $body);
        if (! $res->successful() || ! $res->json('id')) {
            throw new TrackingException('mp_preference', 'O Mercado Pago não abriu o pagamento agora. Tente de novo em instantes.', 502);
        }

        return ['id' => (string) $res->json('id'), 'url' => (string) ($a->live_mode ? $res->json('init_point') : ($res->json('sandbox_init_point') ?: $res->json('init_point')))];
    }

    private function get(PaymentAccount $a, string $path, array $query = []): array
    {
        $res = Http::withToken($this->token($a))->timeout(15)->get(self::API.$path, $query);
        if (! $res->ok()) {
            throw new TrackingException('mp_payment', 'Não foi possível consultar o Mercado Pago agora.', 502);
        }

        return (array) $res->json();
    }

    public function payment(PaymentAccount $a, string $id): array
    {
        return $this->get($a, '/v1/payments/'.rawurlencode($id));
    }

    /** Pagamentos de uma cobrança, para conferir quando o aviso não chega. */
    public function search(PaymentAccount $a, string $reference): array
    {
        return (array) ($this->get($a, '/v1/payments/search', ['external_reference' => $reference, 'sort' => 'date_created', 'criteria' => 'desc'])['results'] ?? []);
    }

    /** @return string[] pagamentos citados numa contestação */
    public function chargebackPayments(PaymentAccount $a, string $id): array
    {
        return array_map(strval(...), array_filter((array) ($this->get($a, '/v1/chargebacks/'.rawurlencode($id))['payments'] ?? []), is_scalar(...)));
    }

    /** Devolução total, pela conta da loja. */
    public function refund(PaymentAccount $a, string $paymentId, string $key): void
    {
        $res = Http::withToken($this->token($a))->withHeaders(['X-Idempotency-Key' => $key])->timeout(20)->post(self::API.'/v1/payments/'.rawurlencode($paymentId).'/refunds', (object) []);
        if (! $res->successful()) {
            throw new TrackingException('mp_refund', 'O Mercado Pago não aceitou a devolução: '.mb_substr((string) $res->json('message', 'erro '.$res->status()), 0, 150), 502);
        }
    }
}
