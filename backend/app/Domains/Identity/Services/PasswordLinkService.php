<?php

namespace App\Domains\Identity\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Api\V1\Auth\DevEmailLoginController;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Link de uso único para a própria pessoa cadastrar a senha pelo navegador. Só o hash do token fica
 * guardado, por pouco tempo; um link novo cancela o anterior. Só para contas que podem entrar com senha.
 */
final class PasswordLinkService
{
    public const MINUTES = 30;

    public function __construct(private readonly AuditLogger $audit) {}

    public function issue(User $user): string
    {
        $token = Str::random(64);
        Cache::put($this->key($user), hash('sha256', $token), now()->addMinutes(self::MINUTES));
        $this->audit->log('identity.password_link_issued', $user);

        return route('api.v1.auth.password-link.show', ['user' => $user->id, 'token' => $token]);
    }

    public function valid(User $user, string $token): bool
    {
        $hash = Cache::get($this->key($user));

        return is_string($hash) && hash_equals($hash, hash('sha256', $token)) && DevEmailLoginController::allowsPassword($user);
    }

    /** Gasta o link, grava a senha (hash) e encerra as sessões abertas da conta. */
    public function setPassword(User $user, string $token, string $password): bool
    {
        // pull: em dois envios ao mesmo tempo, só um grava
        if (! $this->valid($user, $token) || Cache::pull($this->key($user)) === null) {
            return false;
        }
        $user->forceFill(['password' => $password])->save(); // cast "hashed" no modelo
        $user->tokens()->delete();
        RateLimiter::clear(DevEmailLoginController::failuresKey($user->email));
        $this->audit->log('identity.password_link_used', $user);

        return true;
    }

    private function key(User $user): string
    {
        return "auth:password-link:{$user->id}";
    }
}
