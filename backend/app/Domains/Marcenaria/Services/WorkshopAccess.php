<?php

namespace App\Domains\Marcenaria\Services;

use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Tracking\Exceptions\TrackingException;

/**
 * Isolamento multi-tenant: toda ação do painel passa por aqui. O usuário precisa ser membro ativo da
 * marcenaria e ter a permissão do papel (McCatalog::PERMISSIONS). Tudo que o painel consulta é filtrado
 * pelo workshop_id resolvido aqui — nunca pelo id que vem no corpo da requisição (proteção contra IDOR).
 */
class WorkshopAccess
{
    public function member(User $u, int $workshopId, ?string $permission = null): WorkshopMember
    {
        $m = WorkshopMember::where('workshop_id', $workshopId)->where('user_id', $u->id)->where('status', 'active')->first();
        $w = $m ? Workshop::find($workshopId) : null;
        if (! $m || ! $w) {
            throw new TrackingException('not_member', 'Você não faz parte desta marcenaria.', 403);
        }
        if ($w->status === 'suspended' && $permission !== null && ! str_ends_with($permission, '.view')) {
            throw new TrackingException('workshop_suspended', 'Esta marcenaria está suspensa. Fale com a equipe do Marceneiros.', 403);
        }
        if ($permission !== null && ! $m->can($permission)) {
            throw new TrackingException('forbidden', 'Seu papel nesta marcenaria não permite esta ação.', 403);
        }
        $m->setRelation('workshop', $w);

        return $m;
    }

    /**
     * Módulos do ERP liberados para a marcenaria (ADR-073). Controle desligado (padrão) = todos.
     * Ligado: módulos do plano + exceções da marcenaria (`module_overrides`: {"pos": true, "fiscal": false}).
     *
     * @return list<string>
     */
    public function modules(Workshop $w): array
    {
        $all = array_keys(\App\Domains\Marcenaria\Support\McCatalog::ERP_MODULES);
        if (! app(PlatformSettings::class)->bool('erp_module_gating', false)) {
            return $all;
        }
        $plan = \App\Domains\Marcenaria\Models\Plan::where('slug', $w->plan_slug)->first();
        $enabled = array_fill_keys(array_intersect($all, (array) ($plan?->modules ?? [])), true);
        foreach ((array) ($w->module_overrides ?? []) as $k => $on) {
            if (in_array($k, $all, true)) {
                $enabled[$k] = (bool) $on;
            }
        }

        return array_values(array_keys(array_filter($enabled)));
    }

    /** Bloqueia o uso de um módulo fora do plano (403 com explicação). */
    public function requireModule(Workshop $w, string $module): void
    {
        if (! in_array($module, $this->modules($w), true)) {
            $label = \App\Domains\Marcenaria\Support\McCatalog::ERP_MODULES[$module] ?? $module;
            throw new TrackingException('module_not_enabled', "O módulo {$label} não faz parte do plano da sua marcenaria. Veja em Configurações → Plano.", 403);
        }
    }

    /** Marcenarias do usuário com o papel em cada uma. */
    public function mine(User $u): array
    {
        return WorkshopMember::with('workshop.municipality', 'workshop.logo')->where('user_id', $u->id)->where('status', 'active')->get()
            ->filter(fn ($m) => $m->workshop)
            ->map(fn ($m) => ['role' => $m->role, 'permissions' => $m->permissions()] + $m->workshop->card() + ['status' => $m->workshop->status])
            ->values()->all();
    }

    /** IDs dos usuários que recebem avisos de uma marcenaria com determinada permissão. */
    public function notifyIds(int $workshopId, string $permission): array
    {
        return WorkshopMember::where('workshop_id', $workshopId)->where('status', 'active')->whereNotNull('user_id')->get()
            ->filter(fn ($m) => $m->can($permission))->pluck('user_id')->values()->all();
    }
}
