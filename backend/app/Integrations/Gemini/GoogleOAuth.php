<?php

namespace App\Integrations\Gemini;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * OAuth 2.0 do Google para a conta do jornalista: Gemini (assistente) e Agenda/Meet (reuniões). Usa o mesmo cliente OAuth do login
 * (GOOGLE_CLIENT_ID/SECRET), com escopos extras pedidos só quando o jornalista conecta o Gemini.
 * Endpoints: accounts.google.com/o/oauth2/v2/auth, oauth2.googleapis.com/token e /revoke.
 */
class GoogleOAuth
{
    public static function scopes(?array $extra = null): array
    {
        return array_values(array_unique(['openid', 'email', ...($extra ?? config('services.gemini.oauth_scopes'))]));
    }

    public static function redirectUri(): string
    {
        return rtrim((string) config('app.url'), '/').'/api/v1/ai/google/callback';
    }

    public function authUrl(string $state, ?string $loginHint = null, ?array $scopes = null): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query(array_filter([
            'client_id' => config('services.google.client_id'),
            'redirect_uri' => self::redirectUri(),
            'response_type' => 'code',
            'scope' => implode(' ', self::scopes($scopes)),
            'access_type' => 'offline',          // devolve refresh_token
            'prompt' => 'consent',
            'include_granted_scopes' => 'true',
            'state' => $state,
            'login_hint' => $loginHint,          // sugere a mesma conta usada no login do painel
        ]));
    }

    /** @return array{access_token: string, refresh_token: ?string, expires_in: int, scope: string, email: ?string} */
    public function exchange(string $code): array
    {
        $res = Http::asForm()->timeout(15)->post('https://oauth2.googleapis.com/token', [
            'code' => $code,
            'client_id' => config('services.google.client_id'),
            'client_secret' => config('services.google.client_secret'),
            'redirect_uri' => self::redirectUri(),
            'grant_type' => 'authorization_code',
        ]);
        if ($res->failed()) {
            throw new GeminiException('O Google recusou a autorização. Tente conectar de novo.', 502, 'google_oauth_failed');
        }
        $email = null;
        if ($idToken = $res->json('id_token')) {
            // Token recebido direto do Google por HTTPS: só lemos o e-mail declarado
            $payload = json_decode(base64_decode(strtr(explode('.', $idToken)[1] ?? '', '-_', '+/')), true);
            $email = is_array($payload) && ! empty($payload['email_verified']) ? strtolower((string) $payload['email']) : null;
        }

        return [
            'access_token' => (string) $res->json('access_token'),
            'refresh_token' => $res->json('refresh_token'),
            'expires_in' => (int) $res->json('expires_in', 3600),
            'scope' => (string) $res->json('scope', ''),
            'email' => $email,
        ];
    }

    /**
     * Devolve um access token válido, renovando com o refresh token quando faltar menos de 2 min.
     * Serve para qualquer credencial com refresh_token, access_token e access_expires_at.
     */
    public function accessToken(Model $cred): string
    {
        if ($cred->access_token && $cred->access_expires_at && $cred->access_expires_at->isAfter(now()->addMinutes(2))) {
            return $cred->access_token;
        }
        if (! $cred->refresh_token) {
            throw new GeminiException('A conexão com sua conta Google expirou. Conecte de novo.', 401, 'google_reconnect');
        }
        $res = Http::asForm()->timeout(15)->post('https://oauth2.googleapis.com/token', [
            'client_id' => config('services.google.client_id'),
            'client_secret' => config('services.google.client_secret'),
            'refresh_token' => $cred->refresh_token,
            'grant_type' => 'refresh_token',
        ]);
        if ($res->failed()) {
            // invalid_grant: o jornalista revogou o acesso na conta Google ou o token venceu
            throw new GeminiException('O Google não renovou o acesso. Conecte sua conta Google de novo.', 401, 'google_reconnect');
        }
        $cred->forceFill([
            'access_token' => (string) $res->json('access_token'),
            'access_expires_at' => now()->addSeconds((int) $res->json('expires_in', 3600)),
        ])->save();

        return $cred->access_token;
    }

    public function revoke(Model $cred): void
    {
        $token = $cred->refresh_token ?: $cred->access_token;
        if ($token) {
            try {
                Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/revoke', ['token' => $token]);
            } catch (Throwable) {
                // revogação é melhor esforço; a credencial é apagada de qualquer forma
            }
        }
    }
}
