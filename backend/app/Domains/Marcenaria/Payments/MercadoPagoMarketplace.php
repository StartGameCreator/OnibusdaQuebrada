<?php

namespace App\Domains\Marcenaria\Payments;

use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\Payment;
use App\Domains\Marcenaria\Models\PaymentAccount;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Mercado Pago "Split de Pagamentos 1:1" para as marcenarias (ADR-066), conforme a documentação oficial consultada
 * em 13/12/2026: cada marcenaria autoriza a plataforma por OAuth (code de 10 min, refresh_token de 6 meses, access_token
 * de 180 dias); a preferência do Checkout Pro é criada com o access_token DA MARCENARIA e a comissão vai em
 * marketplace_fee; o pagamento é confirmado consultando /v1/payments/{id} depois do webhook — nunca pelo retorno do navegador.
 *
 * NÃO TESTADO contra o Mercado Pago real: fica desligado (onibus.marcenaria.checkout_enabled=false) até testar no sandbox.
 * Ponto a confirmar no sandbox: a documentação mostra marketplace_fee como valor (ex.: 10) e não deixa explícito se é
 * percentual; aqui ele é enviado como VALOR em reais.
 */
class MercadoPagoMarketplace
{
    private const API = 'https://api.mercadopago.com';

    public function configured(): bool
    {
        return (string) config('services.mercadopago.client_id') !== '' && (string) config('services.mercadopago.client_secret') !== ''
            && (string) config('services.mercadopago.marcenaria_redirect_uri') !== '';
    }

    public function checkoutEnabled(): bool
    {
        return (bool) config('onibus.marcenaria.checkout_enabled') && $this->configured() && (string) config('services.mercadopago.webhook_secret') !== '';
    }

    public function authorizeUrl(Workshop $w, int $userId): string
    {
        if (! $this->configured()) {
            throw new TrackingException('mp_not_configured', 'A ligação com o Mercado Pago ainda não foi ativada pela equipe da plataforma.', 422);
        }
        $state = Crypt::encryptString(json_encode(['w' => $w->id, 'u' => $userId, 't' => now()->timestamp, 'n' => Str::random(16)]));

        return 'https://auth.mercadopago.com.br/authorization?'.http_build_query(['client_id' => config('services.mercadopago.client_id'), 'response_type' => 'code',
            'platform_id' => 'mp', 'state' => $state, 'redirect_uri' => config('services.mercadopago.marcenaria_redirect_uri')]);
    }

    /** @return array{workshop_id: int, user_id: int} */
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

        return ['workshop_id' => (int) $s['w'], 'user_id' => (int) $s['u']];
    }

    public function exchange(int $workshopId, string $code): PaymentAccount
    {
        $res = Http::asForm()->timeout(15)->post(self::API.'/oauth/token', ['client_id' => config('services.mercadopago.client_id'),
            'client_secret' => config('services.mercadopago.client_secret'), 'grant_type' => 'authorization_code', 'code' => $code,
            'redirect_uri' => config('services.mercadopago.marcenaria_redirect_uri')]);
        if (! $res->ok() || ! $res->json('access_token')) {
            throw new TrackingException('mp_exchange', 'O Mercado Pago não confirmou a ligação. Tente de novo.', 422);
        }

        return PaymentAccount::updateOrCreate(['workshop_id' => $workshopId], ['provider' => 'mercadopago', 'mp_user_id' => (string) $res->json('user_id'),
            'access_token' => $res->json('access_token'), 'refresh_token' => $res->json('refresh_token'), 'public_key' => $res->json('public_key'),
            'expires_at' => now()->addSeconds((int) ($res->json('expires_in') ?? 0)), 'live_mode' => (bool) $res->json('live_mode'), 'status' => 'connected', 'connected_at' => now()]);
    }

    /** Token válido da marcenaria; renova com o refresh_token quando faltam menos de 7 dias. */
    public function token(PaymentAccount $a): string
    {
        if ($a->status !== 'connected' || ! $a->access_token) {
            throw new TrackingException('mp_not_connected', 'A marcenaria ainda não ligou a conta do Mercado Pago.', 422);
        }
        if ($a->expires_at && $a->expires_at->lt(now()->addDays(7)) && $a->refresh_token) {
            $res = Http::asForm()->timeout(15)->post(self::API.'/oauth/token', ['client_id' => config('services.mercadopago.client_id'),
                'client_secret' => config('services.mercadopago.client_secret'), 'grant_type' => 'refresh_token', 'refresh_token' => $a->refresh_token]);
            if ($res->ok() && $res->json('access_token')) {
                $a->update(['access_token' => $res->json('access_token'), 'refresh_token' => $res->json('refresh_token') ?: $a->refresh_token,
                    'expires_at' => now()->addSeconds((int) ($res->json('expires_in') ?? 0))]);
            } elseif ($a->expires_at->isPast()) {
                $a->update(['status' => 'expired']);
                throw new TrackingException('mp_expired', 'A ligação com o Mercado Pago expirou. A marcenaria precisa ligar de novo.', 422);
            }
        }

        return (string) $a->access_token;
    }

    /** Cria a preferência do Checkout Pro com o token da marcenaria e a comissão em marketplace_fee. */
    public function preference(PaymentAccount $a, Order $o, Payment $p, string $payerEmail): array
    {
        $front = rtrim((string) config('onibus.marceneiro_frontend_url'), '/');
        $body = [
            'items' => [['id' => $o->code, 'title' => mb_substr('Pedido '.$o->code.' — '.($o->project?->title ?? $o->digitalProduct?->title ?? 'Marcenaria'), 0, 250), 'quantity' => 1, 'currency_id' => 'BRL',
                'unit_price' => round($p->amount_cents / 100, 2)]],
            'payer' => ['email' => $payerEmail],
            'external_reference' => $p->idempotency_key,
            'notification_url' => rtrim((string) config('app.url'), '/').'/api/v1/marceneiro/mercadopago/webhook',
            'back_urls' => ['success' => "{$front}/minhas-compras/{$o->id}", 'pending' => "{$front}/minhas-compras/{$o->id}", 'failure' => "{$front}/minhas-compras/{$o->id}"],
            'auto_return' => 'approved',
            'statement_descriptor' => 'MARCENEIROS',
        ];
        if ($p->marketplace_fee_cents > 0) {
            $body['marketplace_fee'] = round($p->marketplace_fee_cents / 100, 2);
        }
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

    /** Estorno total. */
    public function refund(PaymentAccount $a, string $paymentId, string $idempotencyKey): array
    {
        $res = Http::withToken($this->token($a))->withHeaders(['X-Idempotency-Key' => $idempotencyKey])->timeout(20)->post(self::API.'/v1/payments/'.rawurlencode($paymentId).'/refunds', (object) []);
        if (! $res->successful()) {
            throw new TrackingException('mp_refund', 'O Mercado Pago recusou o estorno: '.mb_substr((string) $res->json('message', 'erro'), 0, 160), 502);
        }

        return (array) $res->json();
    }

    // ------------------------------------------------------------------ API de Orders (PDV: Pix e Point — ADR-075, ver MpOrders)

    /** PDV com Mercado Pago: desligado até testar com conta e maquininha reais (MARCENARIA_POS_MP_ENABLED). */
    public function posEnabled(): bool
    {
        return (bool) config('onibus.marcenaria.pos_mp_enabled') && $this->configured() && (string) config('services.mercadopago.webhook_secret') !== '';
    }

    private function fail(string $code, string $what, Response $res): never
    {
        $msg = (string) ($res->json('errors.0.message') ?? $res->json('message') ?? 'erro');
        throw new TrackingException($code, $what.' ('.$res->status().': '.mb_substr($msg, 0, 160).')', 502);
    }

    public function createOrder(PaymentAccount $a, array $body, string $idempotencyKey): array
    {
        $res = Http::withToken($this->token($a))->withHeaders(['X-Idempotency-Key' => $idempotencyKey])->timeout(20)->post(self::API.'/v1/orders', $body);
        if (! $res->successful()) {
            $this->fail('mp_order', 'O Mercado Pago não criou a cobrança', $res);
        }

        return (array) $res->json();
    }

    public function order(PaymentAccount $a, string $orderId): array
    {
        $res = Http::withToken($this->token($a))->timeout(15)->get(self::API.'/v1/orders/'.rawurlencode($orderId));
        if (! $res->ok()) {
            $this->fail('mp_order', 'Não foi possível consultar a cobrança', $res);
        }

        return (array) $res->json();
    }

    /** Cancela order. Point já no terminal exige o header x-allow-cancelable-status (só Point Smart 1 e 2 atualizadas). */
    public function cancelOrder(PaymentAccount $a, string $orderId, string $idempotencyKey, bool $atTerminal = false): array
    {
        $h = ['X-Idempotency-Key' => $idempotencyKey] + ($atTerminal ? ['x-allow-cancelable-status' => 'at_terminal'] : []);
        $res = Http::withToken($this->token($a))->withHeaders($h)->timeout(20)->post(self::API.'/v1/orders/'.rawurlencode($orderId).'/cancel', (object) []);
        if (! $res->successful()) {
            $this->fail('mp_cancel', 'O Mercado Pago não cancelou a cobrança', $res);
        }

        return (array) $res->json();
    }

    /** Estorno total da order (até 90 dias após o pagamento). */
    public function refundOrder(PaymentAccount $a, string $orderId, string $idempotencyKey): array
    {
        $res = Http::withToken($this->token($a))->withHeaders(['X-Idempotency-Key' => $idempotencyKey])->timeout(20)->post(self::API.'/v1/orders/'.rawurlencode($orderId).'/refund');
        if (! $res->successful()) {
            $this->fail('mp_refund', 'O Mercado Pago recusou o estorno', $res);
        }

        return (array) $res->json();
    }

    /** Maquininhas Point da conta (GET /terminals/v1/list). */
    public function terminals(PaymentAccount $a): array
    {
        $res = Http::withToken($this->token($a))->timeout(15)->get(self::API.'/terminals/v1/list', ['limit' => 50, 'offset' => 0]);
        if (! $res->ok()) {
            $this->fail('mp_terminals', 'Não foi possível listar as maquininhas', $res);
        }

        return array_map(fn ($t) => ['id' => (string) ($t['id'] ?? ''), 'operating_mode' => $t['operating_mode'] ?? null, 'pos_id' => $t['pos_id'] ?? null, 'store_id' => $t['store_id'] ?? null,
            'external_pos_id' => $t['external_pos_id'] ?? null], (array) $res->json('data.terminals', []));
    }

    /** Coloca a maquininha no modo PDV (PATCH /terminals/v1/setup). */
    public function setPdvMode(PaymentAccount $a, string $terminalId): array
    {
        $res = Http::withToken($this->token($a))->timeout(15)->patch(self::API.'/terminals/v1/setup', ['terminals' => [['id' => $terminalId, 'operating_mode' => 'PDV']]]);
        if (! $res->successful()) {
            $this->fail('mp_terminal_mode', 'Não foi possível mudar o modo da maquininha', $res);
        }

        return (array) $res->json();
    }
}
