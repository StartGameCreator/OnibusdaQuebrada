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

    /**
     * Municípios em que a pessoa usa a permissão (ADR-101). null = a região inteira; o coordenador municipal só recebe
     * os municípios dele, gravados no vínculo do papel (role_user.municipality_id).
     *
     * @return int[]|null
     */
    public static function scope(User $u, string $perm): ?array
    {
        $coordinator = RoleSlug::BotecoCoordinator->value;
        if ($u->hasRole(RoleSlug::SuperAdmin, ...array_diff(BtCatalog::PERMS[$perm] ?? [], [$coordinator]))) {
            return null;
        }

        return $u->roles->where('slug', $coordinator)->map(fn ($r) => (int) $r->pivot->municipality_id)->filter()->unique()->values()->all();
    }

    /** Estabelecimento, inscrição ou visita de outra cidade não existe para o coordenador. */
    public static function city(User $u, string $perm, ?int $municipalityId): void
    {
        $scope = self::scope($u, $perm);
        abort_if($scope !== null && ! in_array((int) $municipalityId, $scope, true), 404);
    }

    private static function handles(User $u, Place $p): bool
    {
        return self::staff($u, 'places') && (($s = self::scope($u, 'places')) === null || in_array($p->municipality_id, $s, true));
    }

    /** Estabelecimento para o painel: do dono ou da equipe que edita cadastros. */
    public function place(User $u, int $id): Place
    {
        $p = Place::find($id);
        if (! $p || ($p->owner_user_id !== $u->id && ! self::handles($u, $p))) {
            throw new TrackingException('not_found', 'Estabelecimento não encontrado na sua conta.', 404);
        }
        if ($p->status === 'suspended' && ! self::handles($u, $p)) {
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
