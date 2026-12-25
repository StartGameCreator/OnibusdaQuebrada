<?php

namespace App\Domains\Botecos\Services;

use App\Domains\Botecos\Models\Juror;
use App\Domains\Botecos\Models\Place;
use App\Domains\Botecos\Support\BtCatalog;
use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Identity\Models\User;
use App\Domains\Tracking\Exceptions\TrackingException;

/** Quem pode o quê: dono só no próprio estabelecimento, jurado só nas próprias visitas, equipe pelo perfil. */
class BtAccess
{
    public static function staff(User $u, string $perm): bool
    {
        return $u->hasRole(RoleSlug::SuperAdmin, ...(BtCatalog::PERMS[$perm] ?? []));
    }

    /** @return string[] */
    public static function perms(User $u): array
    {
        return array_values(array_filter(array_keys(BtCatalog::PERMS), fn ($p) => self::staff($u, $p)));
    }

    /** Estabelecimento para o painel: do dono ou da equipe que edita cadastros. */
    public function place(User $u, int $id): Place
    {
        $p = Place::find($id);
        if (! $p || ($p->owner_user_id !== $u->id && ! self::staff($u, 'places'))) {
            throw new TrackingException('not_found', 'Estabelecimento não encontrado na sua conta.', 404);
        }
        if ($p->status === 'suspended' && ! self::staff($u, 'places')) {
            throw new TrackingException('place_suspended', 'Este estabelecimento está suspenso'.($p->review_note ? ": {$p->review_note}" : '.').' Fale com a equipe do Botecos da Quebrada.', 403);
        }

        return $p;
    }

    /** Jurado ativo da edição (login individual pela conta convidada). */
    public function juror(User $u, int $editionId): Juror
    {
        $j = Juror::with('edition')->where('edition_id', $editionId)->where('user_id', $u->id)->where('status', 'active')->first();
        if (! $j) {
            throw new TrackingException('not_juror', 'Você não é jurado desta edição.', 403);
        }

        return $j;
    }
}
