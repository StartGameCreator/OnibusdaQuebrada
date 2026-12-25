<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Botecos\Models\Category;
use App\Domains\Botecos\Models\Edition;
use App\Domains\Botecos\Models\Entry;
use App\Domains\Botecos\Models\Evaluation;
use App\Domains\Botecos\Models\Place;
use App\Domains\Botecos\Models\PlacePhoto;
use App\Domains\Botecos\Models\Plan;
use App\Domains\Botecos\Models\Sponsor;
use App\Domains\Botecos\Services\BtAccess;
use App\Domains\Botecos\Services\BtMedia;
use App\Domains\Botecos\Services\BtView;
use App\Domains\Botecos\Services\PlaceService;
use App\Domains\Botecos\Services\ReportService;
use App\Domains\Botecos\Support\BtCatalog;
use App\Domains\Geolocation\Models\AdministrativeRegion;
use App\Domains\Geolocation\Models\Neighborhood;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Administração do guia (ADR-100): cadastros, fotos, categorias, bairros, patrocinadores, planos e relatórios. */
class BotecosAdminController extends Controller
{
    public function __construct(private readonly AuditLogger $audit, private readonly PlaceService $places) {}

    private function guard(Request $r, string $perm): void
    {
        abort_unless(BtAccess::staff($r->user(), $perm), 403);
    }

    private function log(Request $r, string $action, $subject = null, array $ctx = []): void
    {
        $this->audit->log("botecos.{$action}", $subject, $ctx, $r->user()->id);
        PlaceService::forgetCache();
    }

    /** GET /admin/botecos — números do portal, permissões da pessoa e listas dos formulários. */
    public function overview(Request $r): JsonResponse
    {
        $perms = BtAccess::perms($r->user());
        abort_if($perms === [], 403);
        $since = now()->subDays(30)->format('Y-m-d');
        $m = DB::table('bt_metrics')->where('day', '>=', $since)->selectRaw('coalesce(sum(views),0) as views, coalesce(sum(whatsapp),0) as whatsapp, coalesce(sum(maps),0) as maps, coalesce(sum(social),0) as social')->first();

        return response()->json(['data' => ['perms' => $perms, 'places' => Place::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'pending_entries' => Entry::where('status', 'pending')->count(), 'evaluations' => Evaluation::whereNull('voided_at')->count(),
            'metrics_30d' => ['views' => (int) $m->views, 'whatsapp' => (int) $m->whatsapp, 'maps' => (int) $m->maps, 'social' => (int) $m->social],
            'lists' => ['status' => BtCatalog::STATUS, 'icons' => BtCatalog::ICONS, 'tiers' => BtCatalog::TIERS, 'prize_kinds' => BtCatalog::PRIZE_KINDS, 'reports' => ReportService::REPORTS],
            'editions' => Edition::orderByDesc('year')->orderByDesc('id')->get(['id', 'name', 'status'])]]);
    }

    // ------------------------------------------------------------------ estabelecimentos

    public function places(Request $r): JsonResponse
    {
        abort_unless(BtAccess::staff($r->user(), 'places') || BtAccess::staff($r->user(), 'sponsors'), 403);
        $f = $r->validate(['status' => ['nullable', 'string', 'max:12'], 'q' => ['nullable', 'string', 'max:80'], 'category_id' => ['nullable', 'integer'], 'page' => ['nullable', 'integer', 'min:1']]);
        $q = Place::with([...BtView::CARD_WITH, 'owner:id,name', 'plan'])->when($f['status'] ?? null, fn ($x, $s) => $x->where('status', $s))->when($f['category_id'] ?? null, fn ($x, $c) => $x->where('category_id', $c))
            ->when($f['q'] ?? null, fn ($x, $t) => $x->where(fn ($w) => $w->whereLikeText('name', '%'.addcslashes($t, '%_').'%')->orWhereLikeText('neighborhood', '%'.addcslashes($t, '%_').'%')))
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")->orderByDesc('id')->paginate(30);

        return response()->json(['data' => collect($q->items())->map(fn (Place $p) => BtView::card($p) + ['status' => $p->status, 'status_label' => BtCatalog::STATUS[$p->status], 'review_note' => $p->review_note, 'owner' => $p->owner?->name,
            'plan_id' => $p->plan_id, 'plan' => $p->plan?->name, 'featured_until' => $p->featured_until?->format('Y-m-d'), 'submitted_at' => $p->submitted_at?->toIso8601String(), 'missing' => $this->places->missing($p)]),
            'meta' => ['total' => $q->total(), 'page' => $q->currentPage(), 'last' => $q->lastPage()]]);
    }

    /** GET /admin/botecos/estabelecimentos/{id} — cadastro completo para a análise. */
    public function place(Request $r, int $id): JsonResponse
    {
        $this->guard($r, 'places');
        $p = Place::with([...BtView::CARD_WITH, 'photos', 'menu', 'plan', 'owner:id,name,email'])->findOrFail($id);
        $this->audit->log('botecos.place_viewed', $p, [], $r->user()->id);   // a tela mostra dados do responsável

        return response()->json(['data' => BtView::manage($p, $this->places->missing($p)) + ['owner' => ['name' => $p->owner?->name, 'email' => $p->owner?->email]]]);
    }

    public function decide(Request $r, int $id): JsonResponse
    {
        $this->guard($r, 'places');
        $d = $r->validate(['decision' => ['required', 'in:approve,reject,suspend'], 'note' => ['nullable', 'string', 'max:400']]);
        $p = $this->places->decide(Place::findOrFail($id), $d['decision'], $d['note'] ?? null, $r->user()->id);

        return response()->json(['data' => ['status' => $p->status, 'status_label' => BtCatalog::STATUS[$p->status]]]);
    }

    /** POST /admin/botecos/fotos/{id}/ocultar — tira a foto do ar (o dono vê que foi a equipe). */
    public function hidePhoto(Request $r, int $id): JsonResponse
    {
        $this->guard($r, 'places');
        $d = $r->validate(['on' => ['required', 'boolean']]);
        $ph = PlacePhoto::findOrFail($id);
        $ph->update(['hidden' => $d['on']]);
        $this->log($r, $d['on'] ? 'photo_hidden' : 'photo_shown', $ph, ['place_id' => $ph->place_id]);

        return response()->json(['data' => ['hidden' => $ph->hidden]]);
    }

    /** POST /admin/botecos/estabelecimentos/{id}/plano — a equipe liga o plano e o destaque depois de receber; nada é cobrado aqui. */
    public function plan(Request $r, int $id): JsonResponse
    {
        $this->guard($r, 'sponsors');
        $d = $r->validate(['plan_id' => ['nullable', 'integer', 'exists:bt_plans,id'], 'featured_until' => ['nullable', 'date_format:Y-m-d', 'after:today']]);
        $p = Place::findOrFail($id);
        $until = $d['featured_until'] ?? null;
        $p->update(['plan_id' => $d['plan_id'] ?? null, 'featured_until' => $until ? "{$until} 23:59:59" : null, 'featured_kind' => $until ? 'paid' : null]);
        $this->log($r, 'place_plan', $p, $d);

        return response()->json(['data' => ['plan_id' => $p->plan_id, 'featured_until' => $p->featured_until?->format('Y-m-d')]]);
    }

    // ------------------------------------------------------------------ categorias, bairros e regiões

    public function categories(Request $r): JsonResponse
    {
        $this->guard($r, 'catalog');

        return response()->json(['data' => Category::withCount('places')->orderBy('position')->orderBy('name')->get(['id', 'slug', 'name', 'icon', 'position', 'active'])]);
    }

    public function saveCategory(Request $r, ?int $id = null): JsonResponse
    {
        $this->guard($r, 'catalog');
        $d = $r->validate(['name' => ['required', 'string', 'min:2', 'max:60'], 'icon' => ['required', Rule::in(BtCatalog::ICONS)], 'position' => ['nullable', 'integer', 'between:0,999'], 'active' => ['nullable', 'boolean']]);
        $c = $id ? Category::findOrFail($id) : new Category;
        $c->fill(['name' => BtCatalog::clean($d['name'], 60), 'icon' => $d['icon'], 'position' => $d['position'] ?? ($c->position ?? (int) Category::max('position') + 1), 'active' => $d['active'] ?? true]);
        if (! $id) {
            $base = BtCatalog::slug($d['name'], 'categoria');
            $c->slug = $base;
            for ($i = 2; Category::where('slug', $c->slug)->exists(); $i++) {
                $c->slug = mb_substr($base, 0, 56)."-{$i}";
            }
        }
        $c->save();
        $this->log($r, 'category_saved', $c);

        return response()->json(['data' => $c], $id ? 200 : 201);
    }

    /** GET /admin/botecos/bairros?municipality_id= — regiões e bairros do município e os nomes digitados que ainda não estão na lista. */
    public function neighborhoods(Request $r): JsonResponse
    {
        $this->guard($r, 'catalog');
        $city = (int) $r->validate(['municipality_id' => ['required', 'integer', 'exists:municipalities,id']])['municipality_id'];
        $list = Neighborhood::where('municipality_id', $city)->orderBy('name')->get(['id', 'name', 'administrative_region_id']);
        $known = $list->map(fn ($n) => Str::slug($n->name))->flip();
        $loose = Place::where('municipality_id', $city)->whereNotNull('neighborhood')->selectRaw('neighborhood, count(*) as n')->groupBy('neighborhood')->orderBy('neighborhood')->get()->reject(fn ($x) => isset($known[Str::slug($x->neighborhood)]));

        return response()->json(['data' => ['regions' => AdministrativeRegion::where('municipality_id', $city)->orderBy('name')->get(['id', 'name', 'is_active']), 'neighborhoods' => $list,
            'loose' => $loose->map(fn ($x) => ['name' => $x->neighborhood, 'places' => (int) $x->n])->values()]]);
    }

    public function saveNeighborhood(Request $r, ?int $id = null): JsonResponse
    {
        $this->guard($r, 'catalog');
        $d = $r->validate(['municipality_id' => ['required', 'integer', 'exists:municipalities,id'], 'name' => ['required', 'string', 'min:2', 'max:120'],
            'administrative_region_id' => ['nullable', 'integer', Rule::exists('administrative_regions', 'id')->where('municipality_id', $r->integer('municipality_id'))]]);
        $name = BtCatalog::clean($d['name'], 120);
        $region = $d['administrative_region_id'] ?? null;
        $dup = Neighborhood::where('municipality_id', $d['municipality_id'])->where('administrative_region_id', $region)->when($id, fn ($q) => $q->where('id', '!=', $id))->get()->contains(fn ($n) => Str::slug($n->name) === Str::slug((string) $name));
        abort_if($dup, 422, 'Este bairro já está na lista.');
        $n = $id ? Neighborhood::where('municipality_id', $d['municipality_id'])->findOrFail($id) : new Neighborhood(['municipality_id' => $d['municipality_id']]);
        $old = $n->name;
        $n->fill(['name' => $name, 'administrative_region_id' => $region])->save();
        // Cadastros com o mesmo bairro passam a usar a grafia da lista
        $names = Place::where('municipality_id', $d['municipality_id'])->whereNotNull('neighborhood')->distinct()->pluck('neighborhood')->filter(fn ($x) => in_array(Str::slug($x), [Str::slug((string) $name), Str::slug((string) ($old ?: $name))], true));
        Place::where('municipality_id', $d['municipality_id'])->whereIn('neighborhood', $names)->when($region, fn ($q) => $q->where(fn ($w) => $w->whereNull('administrative_region_id')->orWhere('administrative_region_id', $region)))->update(['neighborhood' => $name]);
        $this->log($r, 'neighborhood_saved', $n);

        return response()->json(['data' => $n->only('id', 'name', 'administrative_region_id')], $id ? 200 : 201);
    }

    public function deleteNeighborhood(Request $r, int $id): JsonResponse
    {
        $this->guard($r, 'catalog');
        $n = Neighborhood::findOrFail($id);
        $this->log($r, 'neighborhood_deleted', $n, ['name' => $n->name]);
        $n->delete();

        return response()->json(['ok' => true]);
    }

    // ------------------------------------------------------------------ patrocinadores e planos

    private static function sponsorOut(Sponsor $s): array
    {
        return $s->only('id', 'edition_id', 'name', 'tier', 'url', 'notes', 'active', 'position') + ['tier_label' => BtCatalog::TIERS[$s->tier] ?? $s->tier, 'logo' => BtMedia::url($s->logo_path),
            'starts_on' => $s->starts_on?->format('Y-m-d'), 'ends_on' => $s->ends_on?->format('Y-m-d'), 'edition' => $s->edition?->name];
    }

    public function sponsors(Request $r): JsonResponse
    {
        abort_unless(BtAccess::staff($r->user(), 'sponsors') || BtAccess::staff($r->user(), 'contest'), 403);

        return response()->json(['data' => Sponsor::with('edition:id,name')->orderByDesc('active')->orderBy('position')->orderBy('name')->get()->map(fn ($s) => self::sponsorOut($s))]);
    }

    public function saveSponsor(Request $r, ?int $id = null): JsonResponse
    {
        $this->guard($r, 'sponsors');
        $d = $r->validate(['name' => ['required', 'string', 'max:100'], 'tier' => ['required', Rule::in(array_keys(BtCatalog::TIERS))], 'edition_id' => ['nullable', 'integer', 'exists:bt_editions,id'], 'url' => ['nullable', 'url:https', 'max:300'],
            'notes' => ['nullable', 'string', 'max:600'], 'starts_on' => ['nullable', 'date_format:Y-m-d'], 'ends_on' => ['nullable', 'date_format:Y-m-d', ...($r->filled('starts_on') ? ['after_or_equal:starts_on'] : [])], 'active' => ['nullable', 'boolean'], 'position' => ['nullable', 'integer', 'between:0,999']]);
        $s = $id ? Sponsor::findOrFail($id) : new Sponsor;
        $s->fill(['name' => BtCatalog::clean($d['name'], 100), 'tier' => $d['tier'], 'edition_id' => $d['edition_id'] ?? null, 'url' => $d['url'] ?? null, 'notes' => BtCatalog::clean($d['notes'] ?? null, 600), 'starts_on' => $d['starts_on'] ?? null,
            'ends_on' => $d['ends_on'] ?? null, 'active' => $d['active'] ?? true, 'position' => $d['position'] ?? 0])->save();
        $this->log($r, 'sponsor_saved', $s);

        return response()->json(['data' => self::sponsorOut($s->refresh())], $id ? 200 : 201);
    }

    public function sponsorLogo(Request $r, int $id, BtMedia $media): JsonResponse
    {
        $this->guard($r, 'sponsors');
        $r->validate(['photo' => ['required', 'file', 'image', 'max:8192']]);
        $s = Sponsor::findOrFail($id);
        $path = $media->single($r->file('photo'), 'botecos/patrocinadores', 600, 80);
        BtMedia::delete($s->logo_path);
        $s->update(['logo_path' => $path]);
        $this->log($r, 'sponsor_logo', $s);

        return response()->json(['data' => self::sponsorOut($s)]);
    }

    public function plans(Request $r): JsonResponse
    {
        $this->guard($r, 'sponsors');

        return response()->json(['data' => Plan::orderBy('position')->orderBy('id')->get(['id', 'name', 'description', 'price_cents', 'highlight', 'active', 'position'])]);
    }

    public function savePlan(Request $r, ?int $id = null): JsonResponse
    {
        $this->guard($r, 'sponsors');
        $d = $r->validate(['name' => ['required', 'string', 'max:60'], 'description' => ['nullable', 'string', 'max:400'], 'price_cents' => ['nullable', 'integer', 'between:0,100000000'], 'highlight' => ['nullable', 'boolean'], 'active' => ['nullable', 'boolean']]);
        abort_if(($d['active'] ?? false) && ! isset($d['price_cents']), 422, 'Defina o preço antes de mostrar o plano aos lojistas.');
        $p = $id ? Plan::findOrFail($id) : new Plan(['position' => (int) Plan::max('position') + 1]);
        $p->fill(['name' => BtCatalog::clean($d['name'], 60), 'description' => BtCatalog::clean($d['description'] ?? null, 400), 'price_cents' => $d['price_cents'] ?? null, 'highlight' => $d['highlight'] ?? false, 'active' => $d['active'] ?? false])->save();
        $this->log($r, 'plan_saved', $p, ['price_cents' => $p->price_cents]);

        return response()->json(['data' => $p], $id ? 200 : 201);
    }

    // ------------------------------------------------------------------ relatórios

    /** GET /admin/botecos/relatorios/{tipo}?edition_id=&days= — planilha CSV. */
    public function report(Request $r, string $type, ReportService $reports): Response
    {
        [$label, $perm] = ReportService::REPORTS[$type] ?? abort(404);
        $this->guard($r, $perm);
        $d = $r->validate(['edition_id' => [Rule::requiredIf(ReportService::REPORTS[$type][2]), 'nullable', 'integer', 'exists:bt_editions,id'], 'days' => ['nullable', 'integer', 'between:1,365']]);
        $csv = $reports->csv($type, isset($d['edition_id']) ? Edition::findOrFail($d['edition_id']) : null, (int) ($d['days'] ?? 30));
        $this->audit->log('botecos.report', null, ['type' => $type] + $d, $r->user()->id);

        return response($csv, 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="botecos-'.$type.'-'.now()->format('Y-m-d').'.csv"', 'Cache-Control' => 'no-store']);
    }
}
