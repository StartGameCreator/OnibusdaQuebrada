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
        $google['avatar'] = self::avatar($google['avatar'] ?? null);
        $user = User::withTrashed()->where('google_id', $google['id'])->first()
            ?? User::withTrashed()->whereRaw('LOWER(email) = ?', [$google['email']])->first();

        if ($user?->trashed()) {
            abort(403, 'Esta conta foi excluída.');
        }

        if (! $user) {
            $user = $this->createPassenger($google['name'] ?: Str::before($google['email'], '@'), $google['email'], $google['id'], $google['avatar']);
        } else {
            $user->forceFill([
                'google_id' => $user->google_id ?: $google['id'],
                'avatar_url' => $google['avatar'] ?: $user->avatar_url,
                // O Google confirmou este e-mail (só vale se for o mesmo guardado na conta)
                'email_verified_at' => $user->email_verified_at ?? (mb_strtolower($user->email) === $google['email'] ? now() : null),
            ])->save();
        }

        if ($user->status !== 'active') {
            abort(403, 'Sua conta está suspensa. Procure o suporte.');
        }

        $user->forceFill(['last_login_at' => now()])->save();

        return $user;
    }

    /**
     * Entrada por e-mail só para desenvolvimento local (DevEmailLoginController): sem Google, sem senha.
     * Quem chama garante que o modo está ligado; aqui só se acha ou cria a conta (passageiro), como no Google.
     */
    public function resolveDevEmailUser(string $email): User
    {
        $email = mb_strtolower(trim($email));
        $user = User::withTrashed()->whereRaw('LOWER(email) = ?', [$email])->first();

        if ($user?->trashed()) {
            abort(403, 'Esta conta foi excluída.');
        }
        $user ??= $this->createPassenger(Str::before($email, '@'), $email, null, null);

        if ($user->status !== 'active') {
            abort(403, 'Sua conta está suspensa. Procure o suporte.');
        }
        $user->forceFill(['last_login_at' => now()])->save();

        return $user;
    }

    /** Foto do Google só https e dentro do tamanho da coluna (500); senão fica sem foto, em vez de barrar o cadastro. */
    public static function avatar(?string $url): ?string
    {
        $url = trim((string) $url);

        return $url !== '' && strlen($url) <= 500 && str_starts_with($url, 'https://') ? $url : null;
    }

    private function createPassenger(string $name, string $email, ?string $googleId, ?string $avatar): User
    {
        $user = User::create([
            'name' => $name,
            'email' => $email,
            'google_id' => $googleId,
            'avatar_url' => $avatar,
            'requested_profile' => RoleSlug::Passenger->value,
            'status' => 'active',
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        $passenger = Role::where('slug', RoleSlug::Passenger->value)->first();
        if ($passenger) {
            $user->roles()->attach($passenger->id);
        }
        $this->audit->log('identity.user.registered', $user, [], $user->id);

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
