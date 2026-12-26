<?php

namespace App\Domains\Tv\Services;

use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Identity\Models\User;
use App\Domains\Tv\Models\TvProgram;
use App\Domains\Tv\Support\TvCatalog;
use App\Domains\Tv\Support\TvSettings;

/** Quem pode o quê na TV: superadministrador, editor e colaborador. */
final class TvAccess
{
    public static function can(User $u, string $perm): bool
    {
        return $u->hasRole(RoleSlug::SuperAdmin, ...(TvCatalog::PERMS[$perm] ?? []));
    }

    /** @return string[] */
    public static function perms(User $u): array
    {
        $p = array_values(array_filter(array_keys(TvCatalog::PERMS), fn ($x) => self::can($u, $x)));
        self::canPublish($u) && $p[] = 'publish';
        self::canApprove($u) && $p[] = 'approve';

        return $p;
    }

    /** Vê e trata conteúdo de todo mundo; o colaborador só vê o que ele mesmo cadastrou. */
    public static function seesAll(User $u): bool
    {
        return $u->hasRole(RoleSlug::SuperAdmin, RoleSlug::TvEditor);
    }

    /** Aprovar o que um colaborador enviou: superadministrador, e o editor quando a regra permite. */
    public static function canApprove(User $u): bool
    {
        return $u->isSuperAdmin() || (TvSettings::get('editors_approve') && $u->hasRole(RoleSlug::TvEditor));
    }

    /** Publicar o próprio conteúdo. */
    public static function canPublish(User $u): bool
    {
        return match (true) {
            $u->isSuperAdmin() => true,
            $u->hasRole(RoleSlug::TvEditor) => (bool) TvSettings::get('editors_publish'),
            $u->hasRole(RoleSlug::TvContributor) => ! TvSettings::get('require_approval'),
            default => false,
        };
    }

    /** Publicar este programa: o de colaborador que espera aprovação só quem aprova. */
    public static function canPublishThis(User $u, TvProgram $p): bool
    {
        $byContributor = $p->created_by && $p->created_by !== $u->id && TvSettings::get('require_approval')
            && $p->creator?->hasRole(RoleSlug::TvContributor) && ! $p->creator->hasRole(RoleSlug::SuperAdmin, RoleSlug::TvEditor);
        if ($byContributor && ! in_array($p->status, ['published', 'unpublished'], true)) {
            return self::canApprove($u);
        }

        return self::canPublish($u) && (self::seesAll($u) || $p->created_by === $u->id);
    }
}
