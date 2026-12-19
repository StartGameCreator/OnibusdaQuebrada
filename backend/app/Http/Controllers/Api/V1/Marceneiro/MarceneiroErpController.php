<?php

namespace App\Http\Controllers\Api\V1\Marceneiro;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Marcenaria\Erp\DashboardService;
use App\Domains\Marcenaria\Erp\ErpSetup;
use App\Domains\Marcenaria\Models\Branch;
use App\Domains\Marcenaria\Models\RoleProfile;
use App\Domains\Marcenaria\Models\Warehouse;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Services\WorkshopAccess;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** ERP Fase 1 (ADR-073): painel executivo, filiais, depósitos e perfis de acesso. */
class MarceneiroErpController extends Controller
{
    public function __construct(private readonly WorkshopAccess $access, private readonly AuditLogger $audit) {}

    private function member(Request $r, int $w, ?string $perm, ?string $module = null): WorkshopMember
    {
        $m = $this->access->member($r->user(), $w, $perm);
        if ($module) {
            $this->access->requireModule($m->workshop, $module);
        }

        return $m;
    }

    // ------------------------------------------------------------------ painel executivo

    public function dashboard(Request $r, int $workshop, DashboardService $dash): JsonResponse|Response
    {
        $m = $this->member($r, $workshop, 'dashboard.view', 'dashboard');
        $d = $r->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from'], 'channel' => ['nullable', Rule::in(array_keys(McCatalog::SALES_CHANNELS))],
            'branch_id' => ['nullable', 'integer'], 'seller_user_id' => ['nullable', 'integer'], 'format' => ['nullable', 'in:json,csv']]);
        $from = $d['from'] ?? now()->startOfMonth()->toDateString();
        $to = $d['to'] ?? now()->toDateString();
        if (now()->parse($from)->diffInDays(now()->parse($to)) > 731) {
            throw new TrackingException('period_too_long', 'Escolha um período de até 2 anos.', 422);
        }
        if (! empty($d['branch_id']) && ! Branch::where('workshop_id', $m->workshop_id)->whereKey($d['branch_id'])->exists()) {
            throw new TrackingException('not_found', 'Filial não encontrada.', 404);
        }
        $out = $dash->build($m->workshop_id, ['from' => $from, 'to' => $to, 'channel' => $d['channel'] ?? null, 'branch_id' => $d['branch_id'] ?? null,
            'seller_user_id' => $d['seller_user_id'] ?? null], $m->can('costs.view'), $m->can('finance.view'));
        if (($d['format'] ?? 'json') === 'csv') {
            $this->audit->log('marcenaria.erp_dashboard_exported', $m->workshop, ['from' => $from, 'to' => $to], $r->user()->id);

            return response(DashboardService::csv($out), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => "attachment; filename=\"indicadores_{$from}_{$to}.csv\"", 'Cache-Control' => 'no-store']);
        }

        return response()->json(['data' => $out]);
    }

    /** Catálogos para as telas do ERP (canais, módulos liberados, grupos de permissão). */
    public function meta(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, null);
        ErpSetup::defaults($m->workshop_id);

        return response()->json(['data' => ['modules' => $this->access->modules($m->workshop), 'module_labels' => McCatalog::ERP_MODULES, 'channels' => McCatalog::SALES_CHANNELS,
            'permission_groups' => McCatalog::PERMISSION_GROUPS, 'roles' => McCatalog::MEMBER_ROLES, 'role_permissions' => McCatalog::PERMISSIONS,
            'branches' => Branch::where('workshop_id', $m->workshop_id)->where('active', true)->orderByDesc('is_main')->orderBy('name')->get(['id', 'name', 'code', 'is_main'])]]);
    }

    // ------------------------------------------------------------------ filiais e depósitos

    public function branches(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'members.view');
        ErpSetup::defaults($m->workshop_id);

        return response()->json(['data' => [
            'branches' => Branch::where('workshop_id', $m->workshop_id)->with('municipality')->orderByDesc('is_main')->orderBy('name')->get()->map->toApiArray(),
            'warehouses' => Warehouse::where('workshop_id', $m->workshop_id)->orderByDesc('is_default')->orderBy('name')->get()->map->toApiArray(),
        ]]);
    }

    public function saveBranch(Request $r, int $workshop, ?int $id = null): JsonResponse
    {
        $m = $this->member($r, $workshop, 'branches.manage');
        $d = $r->validate(['name' => ['required', 'string', 'min:2', 'max:80'], 'code' => ['required', 'string', 'max:10', 'regex:/^[A-Z0-9-]+$/'],
            'document' => ['nullable', 'string', 'max:20'], 'address' => ['nullable', 'string', 'max:300'], 'phone' => ['nullable', 'string', 'max:20'],
            'municipality_id' => ['nullable', 'integer', 'exists:municipalities,id'], 'active' => ['nullable', 'boolean']]);
        if (! $id && Branch::where('workshop_id', $m->workshop_id)->count() >= 1) {
            $this->access->requireModule($m->workshop, 'multi_branch');
        }
        if (! empty($d['document'])) {
            $digits = preg_replace('/\D/', '', $d['document']) ?? '';
            if (! McCatalog::validCnpj($digits)) {
                throw new TrackingException('invalid_document', 'CNPJ inválido.', 422);
            }
            $d['document'] = $digits;
            $d['document_masked'] = McCatalog::maskDocument('cnpj', $digits);
        } else {
            unset($d['document']);
        }
        $dup = Branch::where('workshop_id', $m->workshop_id)->where('code', $d['code'])->when($id, fn ($q) => $q->whereKeyNot($id))->exists();
        if ($dup) {
            throw new TrackingException('code_taken', 'Já existe uma filial com este código.', 422);
        }
        if ($id) {
            $b = Branch::where('workshop_id', $m->workshop_id)->findOrFail($id);
            if ($b->is_main && array_key_exists('active', $d) && ! $d['active']) {
                throw new TrackingException('main_branch', 'A matriz não pode ser desativada.', 422);
            }
            $b->update($d);
        } else {
            $b = Branch::create($d + ['workshop_id' => $m->workshop_id, 'is_main' => false, 'active' => true]);
        }
        $this->audit->log('marcenaria.erp_branch_saved', $b, ['code' => $b->code], $r->user()->id);

        return response()->json(['data' => $b->load('municipality')->toApiArray()], $id ? 200 : 201);
    }

    public function saveWarehouse(Request $r, int $workshop, ?int $id = null): JsonResponse
    {
        $m = $this->member($r, $workshop, 'branches.manage');
        $d = $r->validate(['name' => ['required', 'string', 'min:2', 'max:80'], 'code' => ['required', 'string', 'max:10', 'regex:/^[A-Z0-9-]+$/'],
            'kind' => ['required', 'in:general,sheets,offcuts,showroom,vehicle'], 'branch_id' => ['nullable', 'integer'], 'active' => ['nullable', 'boolean'], 'is_default' => ['nullable', 'boolean']]);
        if (! empty($d['branch_id']) && ! Branch::where('workshop_id', $m->workshop_id)->whereKey($d['branch_id'])->exists()) {
            throw new TrackingException('not_found', 'Filial não encontrada.', 404);
        }
        if (! $id && Warehouse::where('workshop_id', $m->workshop_id)->count() >= 1) {
            $this->access->requireModule($m->workshop, 'multi_warehouse');
        }
        if (Warehouse::where('workshop_id', $m->workshop_id)->where('code', $d['code'])->when($id, fn ($q) => $q->whereKeyNot($id))->exists()) {
            throw new TrackingException('code_taken', 'Já existe um depósito com este código.', 422);
        }
        $wh = $id ? Warehouse::where('workshop_id', $m->workshop_id)->findOrFail($id) : new Warehouse(['workshop_id' => $m->workshop_id, 'active' => true]);
        if ($wh->is_default && array_key_exists('active', $d) && ! $d['active']) {
            throw new TrackingException('default_warehouse', 'Escolha outro depósito principal antes de desativar este.', 422);
        }
        $wh->fill(array_diff_key($d, ['is_default' => 1]))->save();
        if (! empty($d['is_default'])) {
            Warehouse::where('workshop_id', $m->workshop_id)->whereKeyNot($wh->id)->update(['is_default' => false]);
            $wh->update(['is_default' => true, 'active' => true]);
        }
        $this->audit->log('marcenaria.erp_warehouse_saved', $wh, ['code' => $wh->code], $r->user()->id);

        return response()->json(['data' => $wh->toApiArray()], $id ? 200 : 201);
    }

    // ------------------------------------------------------------------ perfis de acesso

    public function profiles(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'members.view');
        $count = WorkshopMember::where('workshop_id', $m->workshop_id)->whereNotNull('profile_id')->selectRaw('profile_id, count(*) as n')->groupBy('profile_id')->pluck('n', 'profile_id');

        return response()->json(['data' => RoleProfile::where('workshop_id', $m->workshop_id)->orderBy('name')->get()
            ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'description' => $p->description, 'permissions' => $p->permissions, 'members' => (int) ($count[$p->id] ?? 0)])]);
    }

    /** Ninguém dá a um perfil (ou a outra pessoa) permissão que não tem — exceto o dono. */
    private function assertCanGrant(WorkshopMember $editor, array $perms): void
    {
        foreach ($perms as $p) {
            if (! $editor->can($p)) {
                throw new TrackingException('cannot_grant', 'Você não pode dar uma permissão que não tem: '.$this->label($p).'.', 403);
            }
        }
    }

    private function label(string $p): string
    {
        foreach (McCatalog::PERMISSION_GROUPS as $g) {
            if (isset($g[$p])) {
                return $g[$p];
            }
        }

        return $p;
    }

    public function saveProfile(Request $r, int $workshop, ?int $id = null): JsonResponse
    {
        $m = $this->member($r, $workshop, 'profiles.manage');
        $all = array_merge(...array_map('array_keys', array_values(McCatalog::PERMISSION_GROUPS)));
        $d = $r->validate(['name' => ['required', 'string', 'min:2', 'max:60'], 'description' => ['nullable', 'string', 'max:200'],
            'permissions' => ['present', 'array', 'max:80'], 'permissions.*' => ['string', Rule::in($all)]]);
        $perms = array_values(array_unique($d['permissions']));
        $this->assertCanGrant($m, $perms);
        if (RoleProfile::where('workshop_id', $m->workshop_id)->where('name', $d['name'])->when($id, fn ($q) => $q->whereKeyNot($id))->exists()) {
            throw new TrackingException('name_taken', 'Já existe um perfil com este nome.', 422);
        }
        $p = $id ? RoleProfile::where('workshop_id', $m->workshop_id)->findOrFail($id) : new RoleProfile(['workshop_id' => $m->workshop_id]);
        $p->fill(['name' => $d['name'], 'description' => $d['description'] ?? null, 'permissions' => $perms])->save();
        $this->audit->log('marcenaria.erp_profile_saved', $p, ['permissions' => $perms], $r->user()->id);

        return response()->json(['data' => ['id' => $p->id, 'name' => $p->name, 'description' => $p->description, 'permissions' => $p->permissions]], $id ? 200 : 201);
    }

    public function deleteProfile(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'profiles.manage');
        $p = RoleProfile::where('workshop_id', $m->workshop_id)->findOrFail($id);
        $n = WorkshopMember::where('profile_id', $p->id)->count();
        $p->delete(); // membros voltam às permissões do papel (FK nullOnDelete)
        $this->audit->log('marcenaria.erp_profile_deleted', $p, ['members_reset' => $n], $r->user()->id);

        return response()->json(['data' => ['ok' => true, 'members_reset' => $n]]);
    }

    /** PUT /painel/{w}/erp/equipe/{memberId}/acesso {profile_id|null, branch_ids|null} */
    public function memberAccess(Request $r, int $workshop, int $memberId): JsonResponse
    {
        $m = $this->member($r, $workshop, 'members.manage');
        $d = $r->validate(['profile_id' => ['nullable', 'integer'], 'branch_ids' => ['nullable', 'array', 'max:50'], 'branch_ids.*' => ['integer']]);
        $target = WorkshopMember::where('workshop_id', $m->workshop_id)->findOrFail($memberId);
        if ($target->role === 'owner') {
            throw new TrackingException('owner_access', 'O dono sempre tem acesso total.', 422);
        }
        if ($target->user_id === $r->user()->id && $m->role !== 'owner') {
            throw new TrackingException('self_access', 'Peça a outra pessoa da gestão para mudar o seu acesso.', 403);
        }
        $profile = null;
        if (! empty($d['profile_id'])) {
            $profile = RoleProfile::where('workshop_id', $m->workshop_id)->findOrFail($d['profile_id']);
            $this->assertCanGrant($m, $profile->permissions ?? []);
        }
        $branches = null;
        if (! empty($d['branch_ids'])) {
            $branches = Branch::where('workshop_id', $m->workshop_id)->whereIn('id', $d['branch_ids'])->pluck('id')->map(fn ($x) => (int) $x)->values()->all();
        }
        $target->update(['profile_id' => $profile?->id, 'branch_ids' => $branches ?: null]);
        $this->audit->log('marcenaria.erp_member_access', $target, ['profile' => $profile?->id, 'branches' => $branches], $r->user()->id);

        return response()->json(['data' => ['id' => $target->id, 'profile_id' => $target->profile_id, 'branch_ids' => $target->branch_ids, 'permissions' => $target->refresh()->permissions()]]);
    }
}
