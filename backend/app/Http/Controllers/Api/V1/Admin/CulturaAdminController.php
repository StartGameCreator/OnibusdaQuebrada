<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Culture\Models\CultureAdvisory;
use App\Domains\Culture\Models\CultureComment;
use App\Domains\Culture\Models\CultureCredential;
use App\Domains\Culture\Models\CultureGroup;
use App\Domains\Culture\Models\CultureMember;
use App\Domains\Culture\Models\CulturePost;
use App\Domains\Culture\Models\CultureProfile;
use App\Domains\Culture\Models\CultureProject;
use App\Domains\Culture\Models\CultureReport;
use App\Domains\Culture\Models\CultureServicePlan;
use App\Domains\Culture\Models\CultureShow;
use App\Domains\Culture\Services\CultureProjectService;
use App\Domains\Culture\Support\CultureCatalog;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Geolocation\Models\State;
use App\Domains\Identity\Enums\RoleSlug;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Validation\Rule;

/** Painel da Cultura: moderação (denúncias, ocultar, suspender, verificar) e assessoria de projetos. */
class CulturaAdminController extends Controller
{
    public function __construct(private readonly AuditLogger $audit, private readonly CultureProjectService $projects) {}

    private function mod(Request $r): void
    {
        abort_unless($r->user()->hasRole(RoleSlug::Moderator, RoleSlug::SuperAdmin), 403);
    }

    private function staff(Request $r): void
    {
        abort_unless($this->projects->isStaff($r->user()), 403);
    }

    private function commercial(Request $r): void
    {
        abort_unless($r->user()->hasRole(RoleSlug::CommercialManager, RoleSlug::SuperAdmin), 403);
    }

    // Moderação

    public function reports(Request $r): JsonResponse
    {
        $this->mod($r);
        $rows = CultureReport::where('status', 'open')->latest()->limit(200)->get();

        return response()->json(['data' => $rows->map(fn ($x) => [
            ...$x->only(['id', 'target_type', 'target_id', 'reason', 'details', 'snapshot', 'created_at']),
            'reason_label' => CultureCatalog::REPORT_REASONS[$x->reason] ?? $x->reason,
            'reported_user_id' => $x->snapshot['user_id'] ?? null,
            'same_target' => CultureReport::where('target_type', $x->target_type)->where('target_id', $x->target_id)->where('status', 'open')->count(),
        ])]);
    }

    /** hide (oculta o conteúdo) | dismiss (denúncia improcedente) */
    public function resolve(Request $r, CultureReport $report): Response
    {
        $this->mod($r);
        $d = $r->validate(['action' => ['required', Rule::in(['hide', 'dismiss'])], 'reason' => ['nullable', 'string', 'max:255']]);
        if ($d['action'] === 'hide') {
            $reason = Str::limit($d['reason'] ?? 'Violação das regras da rede', 255, '');
            match ($report->target_type) {
                'post' => CulturePost::whereKey($report->target_id)->update(['status' => 'hidden', 'hidden_reason' => $reason]),
                'comment' => (function () use ($report) {
                    $c = CultureComment::find($report->target_id);
                    $c?->update(['status' => 'hidden']);
                    $c && CulturePost::whereKey($c->culture_post_id)->update(['comments_count' => CultureComment::where('culture_post_id', $c->culture_post_id)->where('status', 'visible')->count()]);
                })(),
                'profile' => CultureProfile::whereKey($report->target_id)->update(['status' => 'suspended', 'suspended_reason' => $reason]),
                'group' => CultureGroup::whereKey($report->target_id)->update(['status' => 'suspended']),
                'show' => CultureShow::whereKey($report->target_id)->update(['status' => 'hidden']),
                default => null,
            };
        }
        // Resolve todas as denúncias abertas do mesmo conteúdo
        CultureReport::where('target_type', $report->target_type)->where('target_id', $report->target_id)->where('status', 'open')->update(['status' => 'resolved']);
        $this->audit->log('cultura.report_'.$d['action'], $report, ['target' => $report->target_type.':'.$report->target_id, 'reason' => $d['reason'] ?? null], $r->user()->id);

        return response()->noContent();
    }

    public function restore(Request $r, string $type, int $id): Response
    {
        $this->mod($r);
        match ($type) {
            'post' => CulturePost::whereKey($id)->update(['status' => 'visible', 'hidden_reason' => null]),
            'profile' => CultureProfile::whereKey($id)->update(['status' => 'active', 'suspended_reason' => null]),
            'group' => CultureGroup::whereKey($id)->update(['status' => 'active']),
            'show' => CultureShow::whereKey($id)->update(['status' => 'published']),
            default => abort(404),
        };
        $this->audit->log('cultura.restore', null, ['target' => "{$type}:{$id}"], $r->user()->id);

        return response()->noContent();
    }

    public function banMember(Request $r, int $userId): Response
    {
        $this->mod($r);
        $d = $r->validate(['banned' => ['required', 'boolean'], 'reason' => ['nullable', 'string', 'max:255']]);
        $m = CultureMember::findOrFail($userId);
        $m->update(['banned_at' => $d['banned'] ? now() : null, 'ban_reason' => $d['banned'] ? ($d['reason'] ?? null) : null]);
        CultureProfile::where('user_id', $userId)->update($d['banned'] ? ['status' => 'suspended', 'suspended_reason' => $d['reason'] ?? 'Conta suspensa'] : ['status' => 'active', 'suspended_reason' => null]);
        $this->audit->log('cultura.member_'.($d['banned'] ? 'banned' : 'restored'), $m, $d, $r->user()->id);

        return response()->noContent();
    }

    public function verify(Request $r, int $profileId): JsonResponse
    {
        $this->mod($r);
        $d = $r->validate(['verified' => ['required', 'boolean']]);
        $p = CultureProfile::findOrFail($profileId);
        $p->update(['verified_at' => $d['verified'] ? now() : null]);
        $this->audit->log('cultura.profile_verified', $p, $d, $r->user()->id);

        return response()->json(['data' => ['verified' => (bool) $p->verified_at]]);
    }

    public function profiles(Request $r): JsonResponse
    {
        $this->mod($r);
        $q = (string) $r->query('q', '');

        return response()->json(['data' => CultureProfile::with(['avatar', 'member', 'links'])->when($q, fn ($w) => $w->whereLikeText('name', '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%'))
            ->latest()->limit(100)->get()->map(fn ($p) => [...$p->card(), 'status' => $p->status, 'age_band' => $p->member?->age_band, 'member_banned' => (bool) $p->member?->banned_at])]);
    }

    // Assessoria

    public function advisories(Request $r): JsonResponse
    {
        $this->staff($r);
        $status = $r->validate(['status' => ['nullable', Rule::in(['requested', 'accepted', 'in_progress', 'done', 'cancelled'])]])['status'] ?? null;
        $rows = CultureAdvisory::with(['plan', 'advisor'])->when($status, fn ($q, $v) => $q->where('status', $v), fn ($q) => $q->whereIn('status', ['requested', 'accepted', 'in_progress']))
            ->orderByRaw("case status when 'requested' then 0 else 1 end")->oldest()->limit(200)->get();
        $projects = CultureProject::whereIn('id', $rows->pluck('culture_project_id'))->get()->keyBy('id');

        return response()->json(['data' => $rows->map(fn ($a) => [...$a->toApiArray(), 'project' => isset($projects[$a->culture_project_id]) ? [...$projects[$a->culture_project_id]->card(), 'missing' => $projects[$a->culture_project_id]->missing()] : null])]);
    }

    public function updateAdvisory(Request $r, CultureAdvisory $advisory): JsonResponse
    {
        $this->staff($r);
        $d = $r->validate(['status' => ['nullable', Rule::in(['accepted', 'in_progress', 'done', 'cancelled'])], 'stage' => ['nullable', Rule::in(array_keys(CultureCatalog::ADVISORY_STAGES))],
            'quote_cents' => ['nullable', 'integer', 'min:0'], 'assign_me' => ['nullable', 'boolean']]);

        return response()->json(['data' => $this->projects->updateAdvisory($r->user(), $advisory, $d)->load(['plan', 'advisor'])->toApiArray()]);
    }

    // Planos do serviço de assessoria (preços definidos aqui, guardados no banco)

    public function plans(Request $r): JsonResponse
    {
        abort_unless($r->user()->hasRole(RoleSlug::CommercialManager, RoleSlug::CultureAdvisor, RoleSlug::SuperAdmin), 403);

        return response()->json(['data' => CultureServicePlan::orderBy('sort')->get()->map->toApiArray()->values()]);
    }

    public function savePlan(Request $r, ?CultureServicePlan $plan = null): JsonResponse
    {
        $this->commercial($r);
        $d = $r->validate(['name' => ['required', 'string', 'min:3', 'max:80'], 'description' => ['required', 'string', 'max:600'], 'price_cents' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'], 'sort' => ['nullable', 'integer', 'min:0', 'max:999']]);
        $plan = $plan?->exists ? tap($plan)->update($d) : CultureServicePlan::create($d);
        $this->audit->log('cultura.plan_saved', $plan, $d, $r->user()->id);

        return response()->json(['data' => $plan->toApiArray()]);
    }

    // Mapa dos agentes culturais (painel administrativo)

    private function mapAccess(Request $r): void
    {
        abort_unless($r->user()->hasRole(RoleSlug::Moderator, RoleSlug::CultureAdvisor, RoleSlug::RegionalAdmin, RoleSlug::SuperAdmin), 403);
    }

    private function mapQuery(Request $r): array
    {
        $f = $r->validate([
            'segment' => ['nullable', Rule::in(array_keys(CultureCatalog::SEGMENTS))], 'kind' => ['nullable', Rule::in(array_keys(CultureCatalog::KINDS))],
            'uf' => ['nullable', 'string', 'size:2', 'alpha'], 'municipality_id' => ['nullable', 'integer'], 'hire' => ['nullable', 'boolean'], 'verified' => ['nullable', 'boolean'],
            'since' => ['nullable', 'date'], 'q' => ['nullable', 'string', 'max:60'],
        ]);
        $q = CultureProfile::query()->where('status', 'active')
            ->whereNotIn('user_id', DB::table('culture_members')->whereNotNull('banned_at')->select('user_id'))
            ->when($f['segment'] ?? null, fn ($q, $v) => $q->whereJsonContains('segments', $v))
            ->when($f['kind'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('kind', $v)->orWhereJsonContains('occupations', $v)))
            ->when($f['uf'] ?? null, fn ($q, $v) => $q->whereIn('municipality_id', Municipality::where('uf', strtoupper($v))->select('id')))
            ->when($f['municipality_id'] ?? null, fn ($q, $v) => $q->where('municipality_id', $v))
            ->when(! empty($f['hire']), fn ($q) => $q->where('available_for_hire', true))
            ->when(! empty($f['verified']), fn ($q) => $q->whereNotNull('verified_at'))
            ->when($f['since'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $v))
            ->when($f['q'] ?? null, fn ($q, $v) => $q->whereLikeText('name', '%'.str_replace(['%', '_'], ['\\%', '\\_'], $v).'%'));

        return [$q, $f];
    }

    /**
     * GET /admin/cultura/map — pontos dos agentes que autorizaram a localização (~1 km), bolhas por
     * município para quem não marcou ponto (centro do município, malha do IBGE) e indicadores.
     */
    public function map(Request $r): JsonResponse
    {
        $this->mapAccess($r);
        [$q, $f] = $this->mapQuery($r);
        $rows = (clone $q)->limit(20000)->get(['id', 'user_id', 'slug', 'name', 'kind', 'segment', 'segments', 'municipality_id', 'administrative_region_id', 'lat', 'lng', 'available_for_hire', 'verified_at', 'created_at']);
        $munis = Municipality::whereIn('id', $rows->pluck('municipality_id')->filter()->unique())->get(['id', 'name', 'uf', 'ibge_code', 'center_lat', 'center_lng'])->keyBy('id');
        $ages = DB::table('culture_members')->whereIn('user_id', $rows->pluck('user_id'))->pluck('age_band', 'user_id');
        $points = [];
        $cities = [];
        $noLocation = 0;
        foreach ($rows as $p) {
            if ($p->lat !== null && $p->lng !== null) {
                $points[] = ['id' => $p->id, 'name' => $p->name, 'slug' => $p->slug, 'kind' => CultureCatalog::KINDS[$p->kind] ?? $p->kind, 'segment' => $p->segment, 'lat' => (float) $p->lat, 'lng' => (float) $p->lng];
            } elseif (($m = $munis[$p->municipality_id] ?? null) && $m->center_lat !== null) {
                $cities[$m->id] ??= ['municipality_id' => $m->id, 'name' => $m->name, 'uf' => $m->uf, 'lat' => (float) $m->center_lat, 'lng' => (float) $m->center_lng, 'count' => 0];
                $cities[$m->id]['count']++;
            } else {
                $noLocation++;
            }
        }
        $bySeg = [];
        foreach ($rows as $p) {
            foreach ($p->segments ?? [$p->segment] as $sg) {
                if ($sg) {
                    $bySeg[$sg] = ($bySeg[$sg] ?? 0) + 1;
                }
            }
        }
        $byCity = $rows->groupBy('municipality_id')->map->count();
        $byUf = [];
        foreach ($byCity as $mid => $n) {
            $uf = $munis[$mid]->uf ?? '—';
            $byUf[$uf] = ($byUf[$uf] ?? 0) + $n;
        }
        $stateNames = State::pluck('name', 'uf');
        $this->audit->log('cultura.map_viewed', null, ['filters' => $f], $r->user()->id);

        return response()->json(['data' => [
            'points' => $points,
            'cities' => array_values($cities),
            'stats' => [
                'total' => $rows->count(),
                'with_point' => count($points),
                'city_only' => array_sum(array_column($cities, 'count')),
                'no_location' => $noLocation,
                'hireable' => $rows->where('available_for_hire', true)->count(),
                'verified' => $rows->whereNotNull('verified_at')->count(),
                'new_30d' => $rows->filter(fn ($p) => $p->created_at?->gt(now()->subDays(30)))->count(),
                'teens' => $ages->filter(fn ($a) => $a === '16-17')->count(),
                'by_segment' => collect($bySeg)->map(fn ($n, $k) => ['key' => $k, 'label' => CultureCatalog::SEGMENTS[$k] ?? $k, 'count' => $n])->sortByDesc('count')->values(),
                'by_uf' => collect($byUf)->map(fn ($n, $uf) => ['uf' => $uf, 'name' => $stateNames[$uf] ?? $uf, 'count' => $n])->sortByDesc('count')->values(),
                'by_city' => $byCity->map(fn ($n, $mid) => ['municipality_id' => $mid ?: null, 'name' => $munis[$mid]->name ?? 'Sem cidade', 'uf' => $munis[$mid]->uf ?? null, 'ibge_code' => $munis[$mid]->ibge_code ?? null, 'count' => $n])
                    ->sortByDesc('count')->take(30)->values(),
            ],
        ]]);
    }

    /** GET /admin/cultura/map.csv — lista para relatórios (sem contato, sem coordenada do agente). */
    public function mapCsv(Request $r): StreamedResponse
    {
        $this->mapAccess($r);
        [$q, $f] = $this->mapQuery($r);
        $this->audit->log('cultura.map_exported', null, ['filters' => $f], $r->user()->id);
        $site = rtrim((string) config('onibus.cultura_frontend_url'), '/');

        return response()->streamDownload(function () use ($q, $site) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");   // BOM para o Excel abrir acentos
            fputcsv($out, ['Nome', 'Atuação principal', 'Outras atuações', 'Segmento principal', 'Segmentos', 'Município', 'UF', 'Código IBGE', 'Região (RA)', 'Aceita show', 'Verificado', 'Seguidores', 'Cadastrado em', 'Perfil'], ';');
            $q->with(['municipality:id,name,uf,ibge_code', 'region:id,name'])->orderBy('name')->chunk(500, function ($rows) use ($out, $site) {
                foreach ($rows as $p) {
                    fputcsv($out, [
                        $p->name, CultureCatalog::KINDS[$p->kind] ?? $p->kind, collect($p->occupations ?? [])->map(fn ($k) => CultureCatalog::KINDS[$k] ?? $k)->implode(', '),
                        CultureCatalog::SEGMENTS[$p->segment] ?? '', collect($p->segments ?? [])->map(fn ($k) => CultureCatalog::SEGMENTS[$k] ?? $k)->implode(', '),
                        $p->municipality?->name, $p->municipality?->uf, $p->municipality?->ibge_code, $p->region?->name, $p->available_for_hire ? 'sim' : 'não', $p->verified_at ? 'sim' : 'não',
                        $p->followers_count, $p->created_at?->format('d/m/Y'), $site.'/@'.$p->slug,
                    ], ';');
                }
            });
            fclose($out);
        }, 'agentes-culturais-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    // Selo "conferido" da formação e dos prêmios (depois de ver o documento ou o link oficial)

    /** GET /admin/cultura/profiles/{profileId}/credentials */
    public function credentials(Request $r, int $profileId): JsonResponse
    {
        abort_unless($r->user()->hasRole(RoleSlug::Moderator, RoleSlug::CultureAdvisor, RoleSlug::SuperAdmin), 403);

        return response()->json(['data' => CultureCredential::where('culture_profile_id', $profileId)->with('media')->orderBy('type')->orderBy('sort')->get()
            ->map(fn ($c) => [...$c->toApiArray(), 'verified_at' => $c->verified_at?->toIso8601String()])->values()]);
    }

    /** POST /admin/cultura/credentials/{id}/verify {verified} */
    public function verifyCredential(Request $r, int $id): JsonResponse
    {
        abort_unless($r->user()->hasRole(RoleSlug::Moderator, RoleSlug::CultureAdvisor, RoleSlug::SuperAdmin), 403);
        $d = $r->validate(['verified' => ['required', 'boolean']]);
        $c = CultureCredential::findOrFail($id);
        $c->forceFill(['verified_at' => $d['verified'] ? now() : null, 'verified_by' => $d['verified'] ? $r->user()->id : null])->save();
        $this->audit->log($d['verified'] ? 'cultura.credential_verified' : 'cultura.credential_unverified', $c, ['profile_id' => $c->culture_profile_id, 'title' => $c->title], $r->user()->id);

        return response()->json(['data' => $c->load('media')->toApiArray()]);
    }
}
