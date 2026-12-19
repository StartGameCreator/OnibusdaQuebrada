<?php

namespace App\Domains\Identity\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Identity\Models\Role;
use App\Domains\Identity\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Vincula a identidade Google a um usuário e emite um código de uso único.
 * O token Sanctum só é entregue na troca do código (POST /auth/exchange), nunca na URL.
 */
final class GoogleLoginService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array{id: string, email: string, name: ?string, avatar: ?string, email_verified: bool} $google */
    public function resolveUser(array $google): User
    {
        if (! $google['email_verified']) {
            abort(403, 'O e-mail da conta Google não está verificado.');
        }

        // E-mail sempre em minúsculas: no PostgreSQL a comparação de texto diferencia maiúsculas
        $google['email'] = mb_strtolower(trim($google['email']));
        $user = User::withTrashed()->where('google_id', $google['id'])->first()
            ?? User::withTrashed()->whereRaw('LOWER(email) = ?', [$google['email']])->first();

        if ($user?->trashed()) {
            abort(403, 'Esta conta foi excluída.');
        }

        if (! $user) {
            $user = User::create([
                'name' => $google['name'] ?: Str::before($google['email'], '@'),
                'email' => $google['email'],
                'google_id' => $google['id'],
                'avatar_url' => $google['avatar'],
                'requested_profile' => RoleSlug::Passenger->value,
                'status' => 'active',
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();

            $passenger = Role::where('slug', RoleSlug::Passenger->value)->first();
            if ($passenger) {
                $user->roles()->attach($passenger->id);
            }
            $this->audit->log('identity.user.registered', $user, [], $user->id);
        } else {
            $user->forceFill([
                'google_id' => $user->google_id ?: $google['id'],
                'avatar_url' => $google['avatar'] ?: $user->avatar_url,
            ])->save();
        }

        if ($user->status !== 'active') {
            abort(403, 'Sua conta está suspensa. Procure o suporte.');
        }

        $user->forceFill(['last_login_at' => now()])->save();

        return $user;
    }

    public function issueExchangeCode(User $user): string
    {
        $code = Str::random(48);
        Cache::put('auth:exchange:'.hash('sha256', $code), $user->id, config('onibus.auth.exchange_code_ttl'));

        return $code;
    }

    /** Consome o código (uso único) e devolve o usuário, ou null se inválido/expirado. */
    public function consumeExchangeCode(string $code): ?User
    {
        $userId = Cache::pull('auth:exchange:'.hash('sha256', $code));

        return $userId ? User::find($userId) : null;
    }
}
