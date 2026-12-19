<?php

namespace App\Domains\Culture\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Culture\Models\CultureAdvisory;
use App\Domains\Culture\Models\CultureProfile;
use App\Domains\Culture\Models\CultureProject;
use App\Domains\Culture\Models\CultureProjectNote;
use App\Domains\Culture\Models\CultureServicePlan;
use App\Domains\Culture\Support\CultureCatalog;
use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Identity\Models\User;
use App\Domains\Messenger\Events\MessengerEvent;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Str;

/**
 * Projetos de incentivo à cultura montados pelo artista e assessoria da equipe. A ferramenta
 * organiza o projeto (textos, orçamento, cronograma, equipe, documentos); as regras e
 * valores de cada edital mudam e são conferidos pela equipe no edital oficial.
 */
class CultureProjectService
{
    public function __construct(private readonly CultureProfileService $profiles, private readonly AuditLogger $audit) {}

    private function fail(string $code, string $msg, int $status = 422): never
    {
        throw new TrackingException($code, $msg, $status);
    }

    public function isStaff(User $u): bool
    {
        return $u->hasRole(RoleSlug::CultureAdvisor, RoleSlug::SuperAdmin);
    }

    public function canSee(User $u, CultureProject $p): bool
    {
        return $p->user_id === $u->id || $this->isStaff($u);
    }

    public function save(User $u, array $d, ?CultureProject $p = null): CultureProject
    {
        $this->profiles->requireAdult($u, 'Montar projeto para edital');
        if ($p && $p->user_id !== $u->id) {
            $this->fail('not_found', 'Projeto não encontrado.', 404);
        }
        $p ??= new CultureProject(['user_id' => $u->id, 'status' => 'draft']);
        $txt = fn ($k, $n) => array_key_exists($k, $d) ? ($d[$k] === null ? null : Str::limit(trim(strip_tags((string) $d[$k])), $n, '')) : $p->{$k};
        $p->fill([
            'culture_profile_id' => CultureProfile::where('user_id', $u->id)->value('id'),
            'title' => $txt('title', 150), 'program' => $d['program'] ?? $p->program, 'call_name' => $txt('call_name', 150),
            'call_deadline' => array_key_exists('call_deadline', $d) ? $d['call_deadline'] : $p->call_deadline, 'area' => $d['area'] ?? $p->area,
            'summary' => $txt('summary', 3000), 'objectives' => $txt('objectives', 5000), 'justification' => $txt('justification', 8000), 'target_audience' => $txt('target_audience', 3000),
            'accessibility' => $txt('accessibility', 5000), 'democratization' => $txt('democratization', 5000), 'communication' => $txt('communication', 5000),
            'start_month' => array_key_exists('start_month', $d) ? $d['start_month'] : $p->start_month, 'duration_months' => $d['duration_months'] ?? $p->duration_months,
        ]);
        if (array_key_exists('budget', $d)) {
            $p->budget = collect($d['budget'] ?? [])->take(200)->map(fn ($i) => [
                'category' => array_key_exists($i['category'] ?? '', CultureCatalog::BUDGET_CATEGORIES) ? $i['category'] : 'other',
                'description' => Str::limit(strip_tags((string) ($i['description'] ?? '')), 200, ''), 'unit' => Str::limit(strip_tags((string) ($i['unit'] ?? 'unidade')), 30, ''),
                'qty' => max(0, min(100000, (float) ($i['qty'] ?? 0))), 'unit_cents' => max(0, min(100_000_000_00, (int) ($i['unit_cents'] ?? 0))),
            ])->filter(fn ($i) => $i['description'] !== '')->values()->all();
            $p->total_cents = (int) collect($p->budget)->sum(fn ($i) => round($i['qty'] * $i['unit_cents']));
        }
        if (array_key_exists('schedule', $d)) {
            $p->schedule = collect($d['schedule'] ?? [])->take(60)->map(fn ($i) => ['stage' => Str::limit(strip_tags((string) ($i['stage'] ?? '')), 120, ''), 'from' => max(1, (int) ($i['from'] ?? 1)), 'to' => max(1, (int) ($i['to'] ?? 1)), 'activities' => Str::limit(strip_tags((string) ($i['activities'] ?? '')), 1000, '')])
                ->filter(fn ($i) => $i['stage'] !== '')->values()->all();
        }
        if (array_key_exists('team', $d)) {
            $p->team = collect($d['team'] ?? [])->take(60)->map(fn ($i) => ['name' => Str::limit(strip_tags((string) ($i['name'] ?? '')), 80, ''), 'role' => Str::limit(strip_tags((string) ($i['role'] ?? '')), 80, ''), 'bio' => Str::limit(strip_tags((string) ($i['bio'] ?? '')), 600, '')])
                ->filter(fn ($i) => $i['name'] !== '')->values()->all();
        }
        if (array_key_exists('checklist', $d)) {
            $p->checklist = array_values(array_intersect($d['checklist'] ?? [], array_keys(CultureCatalog::CHECKLIST)));
        }
        if (array_key_exists('status', $d) && in_array($d['status'], ['draft', 'ready', 'submitted', 'approved', 'not_approved', 'archived'], true)) {
            $p->status = $d['status'];
        }
        $p->save();

        return $p;
    }

    public function requestAdvisory(User $u, CultureProject $p, ?int $planId, ?string $message): CultureAdvisory
    {
        if ($p->user_id !== $u->id) {
            $this->fail('not_found', 'Projeto não encontrado.', 404);
        }
        if ($p->advisory && in_array($p->advisory->status, ['requested', 'accepted', 'in_progress'], true)) {
            $this->fail('already_requested', 'Este projeto já está com a equipe de assessoria.');
        }
        $plan = $planId ? CultureServicePlan::where('is_active', true)->find($planId) : null;
        if ($planId && ! $plan) {
            $this->fail('invalid_plan', 'Plano de assessoria indisponível.');
        }
        $a = CultureAdvisory::create(['culture_project_id' => $p->id, 'user_id' => $u->id, 'culture_service_plan_id' => $plan?->id, 'status' => 'requested', 'stage' => 'diagnosis',
            'request_message' => $message ? Str::limit(strip_tags($message), 2000, '') : null]);
        $p->update(['status' => 'advising']);
        $staff = User::whereHas('roles', fn ($r) => $r->whereIn('slug', [RoleSlug::CultureAdvisor->value]))->pluck('id')->all();
        rescue(fn () => event(new MessengerEvent('cultura.advisory_requested', ['project_id' => $p->id, 'title' => $p->title], $staff)), report: false);

        return $a;
    }

    public function note(User $u, CultureProject $p, string $body, bool $internal): CultureProjectNote
    {
        if (! $this->canSee($u, $p)) {
            $this->fail('not_found', 'Projeto não encontrado.', 404);
        }
        $staff = $this->isStaff($u) && $p->user_id !== $u->id;
        $n = CultureProjectNote::create(['culture_project_id' => $p->id, 'user_id' => $u->id, 'body' => Str::limit(strip_tags($body), 5000, ''), 'internal' => $staff && $internal]);
        if (! $n->internal) {
            $to = $staff ? [$p->user_id] : array_filter([$p->advisory?->assigned_to]);
            rescue(fn () => event(new MessengerEvent('cultura.project_note', ['project_id' => $p->id, 'title' => $p->title], array_values($to))), report: false);
        }

        return $n;
    }

    /** Equipe: aceita, atribui, define etapa, orçamento do serviço e status. */
    public function updateAdvisory(User $staff, CultureAdvisory $a, array $d): CultureAdvisory
    {
        if (! $this->isStaff($staff)) {
            $this->fail('forbidden', 'Só a equipe de assessoria.', 403);
        }
        $a->update(array_filter([
            'status' => $d['status'] ?? null, 'stage' => $d['stage'] ?? null, 'quote_cents' => $d['quote_cents'] ?? null,
            'assigned_to' => ! empty($d['assign_me']) ? $staff->id : ($d['assigned_to'] ?? null),
        ], fn ($v) => $v !== null));
        if (($d['status'] ?? null) === 'done' || ($d['status'] ?? null) === 'cancelled') {
            CultureProject::whereKey($a->culture_project_id)->where('status', 'advising')->update(['status' => ($d['status'] === 'done' ? 'ready' : 'draft')]);
        }
        $this->audit->log('cultura.advisory_updated', $a, $d, $staff->id);
        rescue(fn () => event(new MessengerEvent('cultura.advisory_updated', ['project_id' => $a->culture_project_id, 'status' => $a->status, 'stage' => $a->stage], [$a->user_id])), report: false);

        return $a;
    }
}
