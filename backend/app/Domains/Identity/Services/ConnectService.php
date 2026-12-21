<?php

namespace App\Domains\Identity\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Identity\Models\ConnectLink;
use App\Domains\Identity\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Conta central para sistemas externos (ADR-090): código de autorização com PKCE (S256) e segredo do sistema.
 * O sistema recebe só a identidade (identificador próprio, nome e e-mail confirmado), nunca um token do Daquebrada.
 */
final class ConnectService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array{name: string, secret: string, redirect_uri: string}|null */
    public function client(string $key): ?array
    {
        $client = config('connect.enabled') ? (config('connect.clients')[$key] ?? null) : null;

        return $client && filled($client['secret']) && filled($client['redirect_uri']) ? $client : null;
    }

    public function link(User $user, string $client): ?ConnectLink
    {
        return ConnectLink::where('user_id', $user->id)->where('client', $client)->first();
    }

    /** Registra a autorização. O identificador é mantido se a pessoa desconectar e voltar. */
    public function consent(User $user, string $client): ConnectLink
    {
        $link = ConnectLink::firstOrCreate(['user_id' => $user->id, 'client' => $client], ['subject' => (string) Str::uuid()]);
        if (! $link->isActive()) {
            $link->update(['consented_at' => now(), 'revoked_at' => null]);
            $this->audit->log('identity.connect.consented', $user, ['client' => $client]);
        }

        return $link;
    }

    public function revoke(User $user, string $client): bool
    {
        $link = $this->link($user, $client);
        if (! $link?->isActive()) {
            return false;
        }
        $link->update(['revoked_at' => now()]);
        $this->audit->log('identity.connect.revoked', $user, ['client' => $client]);

        return true;
    }

    /** Endereço de volta ao sistema, com o código de uso único. */
    public function redirectUrl(User $user, string $client, string $state, string $challenge): string
    {
        $code = Str::random(48);
        Cache::put($this->key($code), ['user_id' => $user->id, 'client' => $client, 'challenge' => $challenge], config('connect.code_ttl'));

        $uri = $this->client($client)['redirect_uri'];

        return $uri.(str_contains($uri, '?') ? '&' : '?').http_build_query(['code' => $code, 'state' => $state]);
    }

    /**
     * Troca o código pela identidade. O código é consumido na primeira tentativa, certa ou errada.
     *
     * @return array{sub: string, name: string, email: string, email_verified: true}|null
     */
    public function redeem(string $client, string $code, string $verifier): ?array
    {
        $data = Cache::pull($this->key($code));
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        if (! $data || $data['client'] !== $client || ! hash_equals($data['challenge'], $challenge)) {
            return null;
        }

        $user = User::find($data['user_id']);
        $link = $user ? $this->link($user, $client) : null;
        if (! $user || ! $this->eligible($user) || ! $link?->isActive()) {
            return null;
        }

        $link->update(['last_used_at' => now()]);
        $this->audit->log('identity.connect.login', $user, ['client' => $client], $user->id);

        return ['sub' => $link->subject, 'name' => $user->name, 'email' => $user->email, 'email_verified' => true];
    }

    /** Só conta ativa, sem exclusão pedida e com e-mail confirmado: o outro sistema confia nesse e-mail. */
    public function eligible(User $user): bool
    {
        return $user->status === 'active' && $user->email_verified_at !== null && $user->deletion_requested_at === null;
    }

    private function key(string $code): string
    {
        return 'auth:connect:'.hash('sha256', $code);
    }
}
