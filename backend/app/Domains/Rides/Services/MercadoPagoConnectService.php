<?php

namespace App\Domains\Rides\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Rides\Models\RideDriver;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Estrutura para cada motorista ligar a PRÓPRIA conta Mercado Pago (OAuth "Marketplace"), ADR-059.
 * Nesta fase só conecta/desconecta e guarda os tokens criptografados. O checkout pelo app está desligado
 * (config onibus.rides.checkout_enabled=false) e NÃO foi testado contra o Mercado Pago real: só deve ser declarado
 * pronto depois de testar com credenciais reais na VPS.
 */
class MercadoPagoConnectService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function configured(): bool
    {
        return (string) config('services.mercadopago.client_id') !== '' && (string) config('services.mercadopago.client_secret') !== ''
            && (string) config('services.mercadopago.redirect_uri') !== '';
    }

    public function authorizeUrl(RideDriver $d): string
    {
        if (! $this->configured()) {
            throw new TrackingException('mp_not_configured', 'A ligação com o Mercado Pago ainda não foi ativada pela equipe.', 422);
        }
        $state = Crypt::encryptString(json_encode(['d' => $d->id, 't' => now()->timestamp]));

        return 'https://auth.mercadopago.com.br/authorization?'.http_build_query([
            'client_id' => config('services.mercadopago.client_id'), 'response_type' => 'code', 'platform_id' => 'mp',
            'state' => $state, 'redirect_uri' => config('services.mercadopago.redirect_uri'),
        ]);
    }

    /** Callback do OAuth: troca o code pelo token da conta do motorista. Devolve o motorista conectado. */
    public function callback(string $code, string $state): RideDriver
    {
        try {
            $s = json_decode(Crypt::decryptString($state), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw new TrackingException('mp_state', 'Link de ligação inválido. Tente de novo pelo painel.', 422);
        }
        if (now()->timestamp - (int) ($s['t'] ?? 0) > 900) {
            throw new TrackingException('mp_state', 'O link expirou. Tente de novo pelo painel.', 422);
        }
        $d = RideDriver::findOrFail((int) $s['d']);
        $res = Http::asForm()->timeout(10)->post('https://api.mercadopago.com/oauth/token', [
            'client_id' => config('services.mercadopago.client_id'), 'client_secret' => config('services.mercadopago.client_secret'),
            'grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => config('services.mercadopago.redirect_uri'),
        ]);
        if (! $res->ok() || ! $res->json('access_token')) {
            throw new TrackingException('mp_exchange', 'O Mercado Pago não confirmou a ligação. Tente de novo.', 422);
        }
        $d->update([
            'mp_status' => 'connected', 'mp_user_id' => (string) $res->json('user_id'), 'mp_access_token' => $res->json('access_token'),
            'mp_refresh_token' => $res->json('refresh_token'), 'mp_public_key' => $res->json('public_key'),
            'mp_expires_at' => now()->addSeconds((int) ($res->json('expires_in') ?? 0)), 'mp_connected_at' => now(),
        ]);
        $this->audit->log('rides.mp_connected', $d, ['mp_user_id' => $d->mp_user_id], $d->user_id);

        return $d;
    }

    public function disconnect(RideDriver $d): void
    {
        $d->update(['mp_status' => 'none', 'mp_user_id' => null, 'mp_access_token' => null, 'mp_refresh_token' => null, 'mp_public_key' => null, 'mp_expires_at' => null, 'mp_connected_at' => null]);
        $this->audit->log('rides.mp_disconnected', $d, [], $d->user_id);
    }

    public function status(RideDriver $d): array
    {
        return ['configured' => $this->configured(), 'status' => $d->mp_status, 'connected_at' => $d->mp_connected_at?->toIso8601String(),
            'checkout_enabled' => (bool) config('onibus.rides.checkout_enabled')];
    }
}
