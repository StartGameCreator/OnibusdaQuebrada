<?php

namespace App\Domains\Delivery\Services;

use App\Domains\Delivery\Models\Courier;
use App\Domains\Delivery\Models\Member;
use App\Domains\Delivery\Models\Store;
use App\Domains\Delivery\Support\DlCatalog;
use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Identity\Models\User;
use App\Domains\Tracking\Exceptions\TrackingException;

/** Quem pode o quê. A pessoa só abre a loja em que tem vínculo ativo; id vindo do navegador nunca basta. */
class DlAccess
{
    public static function staff(User $u, string $perm): bool
    {
        return $u->hasRole(RoleSlug::SuperAdmin, ...(DlCatalog::PERMS[$perm] ?? []));
    }

    /** @return string[] */
    public static function perms(User $u): array
    {
        return array_values(array_filter(array_keys(DlCatalog::PERMS), fn ($p) => self::staff($u, $p)));
    }

    /**
     * Papel da pessoa na loja. A equipe da plataforma arruma cadastro e cardápio, mas não vê pedidos, pagamentos nem
     * liga a conta da loja por aqui: pedidos têm tela própria no painel, com auditoria.
     *
     * @return string[]
     */
    public static function storePerms(User $u, Store $s): array
    {
        $role = Member::where('store_id', $s->id)->where('user_id', $u->id)->where('status', 'active')->value('role');

        return array_values(array_unique([...(DlCatalog::MEMBER_PERMS[$role] ?? []), ...(self::staff($u, 'stores') ? ['profile', 'menu'] : [])]));
    }

    public function store(User $u, int $id, ?string $perm = null): Store
    {
        $s = Store::find($id);
        $perms = $s ? self::storePerms($u, $s) : [];
        if (! $perms) {
            throw new TrackingException('not_found', 'Loja não encontrada na sua conta.', 404);
        }
        if ($perm !== null && ! array_intersect(explode('|', $perm), $perms)) {
            throw new TrackingException('forbidden', 'Seu acesso nesta loja não permite isso. Fale com o responsável.', 403);
        }

        return $s;
    }

    public function courier(User $u, bool $approved = false): Courier
    {
        $c = Courier::where('user_id', $u->id)->first() ?? throw new TrackingException('not_courier', 'Faça primeiro o seu cadastro de entregador.', 404);
        if ($approved && $c->status !== 'approved') {
            throw new TrackingException('courier_not_approved', $c->status === 'blocked' ? 'Seu cadastro está bloqueado. Fale com a equipe.' : 'Seu cadastro ainda não foi aprovado.', 403);
        }

        return $c;
    }

    /** @return int[] contas da loja com alguma das permissões */
    public static function userIds(int $storeId, array $perms): array
    {
        $roles = array_keys(array_filter(DlCatalog::MEMBER_PERMS, fn ($p) => (bool) array_intersect($perms, $p)));

        return Member::where('store_id', $storeId)->where('status', 'active')->whereNotNull('user_id')->whereIn('role', $roles)->pluck('user_id')->map(fn ($x) => (int) $x)->unique()->values()->all();
    }
}
