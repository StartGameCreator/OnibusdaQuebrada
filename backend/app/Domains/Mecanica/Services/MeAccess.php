<?php

namespace App\Domains\Mecanica\Services;

use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Identity\Models\User;
use App\Domains\Mecanica\Models\Member;
use App\Domains\Mecanica\Models\Workshop;
use App\Domains\Mecanica\Support\MeCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;

/** Quem pode o quê: a pessoa só abre a oficina em que tem vínculo ativo; a equipe do ecossistema, pelo perfil. */
class MeAccess
{
    public static function staff(User $u, string $perm): bool
    {
        return $u->hasRole(RoleSlug::SuperAdmin, ...(MeCatalog::PERMS[$perm] ?? []));
    }

    /** @return string[] */
    public static function perms(User $u): array
    {
        return array_values(array_filter(array_keys(MeCatalog::PERMS), fn ($p) => self::staff($u, $p)));
    }

    /**
     * O que a pessoa pode fazer nesta oficina. A equipe edita cadastro e conteúdo, mas não conecta o Google nem monta
     * a equipe da oficina: a autorização é do responsável.
     *
     * @return string[]
     */
    public static function workshopPerms(User $u, Workshop $w): array
    {
        $role = Member::where('workshop_id', $w->id)->where('user_id', $u->id)->where('status', 'active')->value('role');
        $perms = MeCatalog::MEMBER_PERMS[$role] ?? [];
        if (self::staff($u, 'workshops')) {
            $perms = [...$perms, 'profile', 'content', 'metrics', ...(self::staff($u, 'bookings') ? ['agenda'] : [])];
        }

        return array_values(array_unique($perms));
    }

    public function workshop(User $u, int $id, ?string $perm = null): Workshop
    {
        $w = Workshop::find($id);
        $perms = $w ? self::workshopPerms($u, $w) : [];
        if (! $perms) {
            throw new TrackingException('not_found', 'Oficina não encontrada na sua conta.', 404);
        }
        if ($perm !== null && ! in_array($perm, $perms, true)) {
            throw new TrackingException('forbidden', 'Seu acesso nesta oficina não permite isso. Fale com o responsável.', 403);
        }
        if ($w->status === 'suspended' && ! self::staff($u, 'workshops') && $perm !== null && $perm !== 'bookings') {
            throw new TrackingException('workshop_suspended', 'Esta oficina está suspensa'.($w->review_note ? ": {$w->review_note}" : '.').' Fale com a equipe do Mecânicos da Quebrada.', 403);
        }

        return $w;
    }

    /** @return int[] contas que recebem os avisos de agendamento da oficina */
    public static function notifyIds(int $workshopId): array
    {
        return Member::where('workshop_id', $workshopId)->where('status', 'active')->whereNotNull('user_id')->pluck('user_id')->map(fn ($x) => (int) $x)->unique()->values()->all();
    }
}
