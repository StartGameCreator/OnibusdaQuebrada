<?php

namespace App\Domains\Barbearia\Services;

use App\Domains\Barbearia\Models\Member;
use App\Domains\Barbearia\Models\Shop;
use App\Domains\Barbearia\Support\BbCatalog;
use App\Domains\Identity\Models\User;
use App\Domains\Tracking\Exceptions\TrackingException;

/** Quem pode o quê em cada barbearia (isolamento por barbearia em toda rota do painel). */
class ShopAccess
{
    public function member(User $u, int $shopId, ?string $perm = null): Member
    {
        $m = Member::with('shop')->where('shop_id', $shopId)->where('user_id', $u->id)->where('status', 'active')->first();
        if (! $m) {
            throw new TrackingException('not_member', 'Você não faz parte desta barbearia.', 403);
        }
        if ($m->shop->status === 'suspended') {
            throw new TrackingException('shop_suspended', 'Esta barbearia está suspensa. Fale com a equipe do Barbeiros da Quebrada.', 403);
        }
        if ($perm && ! self::can($m, $perm)) {
            throw new TrackingException('forbidden', 'Seu papel nesta barbearia não permite esta ação.', 403);
        }

        return $m;
    }

    public static function can(Member $m, string $perm): bool
    {
        return in_array($m->role, BbCatalog::PERMS[$perm] ?? [], true);
    }

    public static function perms(Member $m): array
    {
        return array_values(array_filter(array_keys(BbCatalog::PERMS), fn ($p) => self::can($m, $p)));
    }

    /** Barbearias da pessoa e convites pendentes (pelo e-mail da conta Google). */
    public function mine(User $u): array
    {
        $email = strtolower((string) $u->email);
        $shops = Member::with('shop:id,name,slug,status,logo_path')->where('user_id', $u->id)->where('status', 'active')->get()
            ->map(fn (Member $m) => ['id' => $m->shop_id, 'name' => $m->shop->name, 'slug' => $m->shop->slug, 'status' => $m->shop->status, 'role' => $m->role,
                'role_label' => BbCatalog::ROLES[$m->role] ?? $m->role]);
        $invites = $email === '' ? collect() : Member::with('shop:id,name')->whereNull('user_id')->where('status', 'invited')->where('invited_email', $email)->get()
            ->map(fn (Member $m) => ['id' => $m->id, 'shop' => $m->shop->name, 'role_label' => BbCatalog::ROLES[$m->role] ?? $m->role]);

        return ['shops' => $shops->values(), 'invites' => $invites->values()];
    }

    /** @return int[] usuários da barbearia com a permissão */
    public function notifyIds(int $shopId, string $perm): array
    {
        return Member::where('shop_id', $shopId)->where('status', 'active')->whereIn('role', BbCatalog::PERMS[$perm] ?? [])
            ->whereNotNull('user_id')->pluck('user_id')->all();
    }

    public function shopOrFail(int $id): Shop
    {
        return Shop::findOrFail($id);
    }
}
