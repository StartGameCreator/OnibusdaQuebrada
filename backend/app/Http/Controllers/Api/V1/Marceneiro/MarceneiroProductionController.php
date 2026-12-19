<?php

namespace App\Http\Controllers\Api\V1\Marceneiro;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Marcenaria\Engine\Hardware;
use App\Domains\Marcenaria\Models\CuttingPlan;
use App\Domains\Marcenaria\Models\HardwareItem;
use App\Domains\Marcenaria\Models\Material;
use App\Domains\Marcenaria\Models\MaterialPrice;
use App\Domains\Marcenaria\Models\Offcut;
use App\Domains\Marcenaria\Models\Project;
use App\Domains\Marcenaria\Models\TechnicalDocument;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Services\ChargeService;
use App\Domains\Marcenaria\Services\ProductionService;
use App\Domains\Marcenaria\Services\WorkshopAccess;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Fase 3 (ADR-065): catálogo da marcenaria, retalhos e documentos de produção do projeto. */
class MarceneiroProductionController extends Controller
{
    private const CATEGORIES = ['mdf', 'mdp', 'compensado', 'macica', 'osb', 'hdf', 'laminado', 'vidro', 'espelho', 'perfil', 'fita', 'revestimento'];

    public function __construct(private readonly WorkshopAccess $access, private readonly ProductionService $prod, private readonly AuditLogger $audit) {}

    private function m(Request $r, int $w, string $perm): WorkshopMember
    {
        return $this->access->member($r->user(), $w, $perm);
    }

    private function project(WorkshopMember $m, int $id): Project
    {
        return Project::where('workshop_id', $m->workshop_id)->with('currentVersion')->findOrFail($id);
    }

    // ------------------------------------------------------------------ catálogo: chapas e fitas

    public function materials(Request $r, int $workshop): JsonResponse
    {
        $m = $this->m($r, $workshop, 'projects.view');

        return response()->json(['data' => $this->prod->catalog($m->workshop_id, $r->query('category'))]);
    }

    public function saveMaterial(Request $r, int $workshop, ?int $id = null): JsonResponse
    {
        $m = $this->m($r, $workshop, 'catalog.manage');
        $d = $r->validate(['sku' => ['required', 'string', 'max:60'], 'manufacturer' => ['nullable', 'string', 'max:80'], 'name' => ['required', 'string', 'max:160'],
            'category' => ['required', Rule::in(self::CATEGORIES)], 'thickness_mm' => ['nullable', 'integer', 'between:1,100'],
            'sheet_length_mm' => ['nullable', 'integer', 'between:100,6000'], 'sheet_width_mm' => ['nullable', 'integer', 'between:100,3000'], 'grain' => ['required', 'in:none,length,width'],
            'sale_unit' => ['required', 'in:sheet,m2,m,unit'], 'active' => ['nullable', 'boolean']]);
        if ($d['category'] !== 'fita' && $d['sale_unit'] === 'sheet' && (empty($d['sheet_length_mm']) || empty($d['sheet_width_mm']) || empty($d['thickness_mm']))) {
            throw new TrackingException('sheet_dims', 'Chapa precisa de espessura e formato (comprimento × largura).', 422);
        }
        if ($id) {
            $mat = Material::where('workshop_id', $m->workshop_id)->findOrFail($id); // só os próprios; os centrais não se editam
            $mat->update($d);
        } else {
            if (Material::where('workshop_id', $m->workshop_id)->where('sku', $d['sku'])->exists()) {
                throw new TrackingException('sku_taken', 'Já existe um material seu com este código.', 422);
            }
            $mat = Material::create($d + ['workshop_id' => $m->workshop_id]);
        }

        return response()->json(['data' => $mat->toApiArray(MaterialPrice::where('workshop_id', $m->workshop_id)->where('material_id', $mat->id)->first())], $id ? 200 : 201);
    }

    public function priceMaterial(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->m($r, $workshop, 'catalog.manage');
        $mat = Material::where('id', $id)->where(fn ($q) => $q->whereNull('workshop_id')->orWhere('workshop_id', $m->workshop_id))->firstOrFail();
        $d = $r->validate(['price_sheet_cents' => ['nullable', 'integer', 'min:0', 'max:100000000'], 'price_m2_cents' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'price_m_cents' => ['nullable', 'integer', 'min:0', 'max:10000000']]);
        $pr = MaterialPrice::updateOrCreate(['material_id' => $mat->id, 'workshop_id' => $m->workshop_id, 'supplier_id' => null], $d + ['price_updated_at' => now(), 'available' => true]);
        $this->audit->log('marcenaria.material_price', $mat, $d, $r->user()->id);

        return response()->json(['data' => $mat->toApiArray($pr)]);
    }

    // ------------------------------------------------------------------ catálogo: ferragens

    public function hardware(Request $r, int $workshop): JsonResponse
    {
        $m = $this->m($r, $workshop, 'projects.view');
        $items = HardwareItem::where(fn ($q) => $q->whereNull('workshop_id')->orWhere('workshop_id', $m->workshop_id))->orderBy('category')->orderBy('name')->get();

        return response()->json(['data' => $items->map(fn ($h) => ['id' => $h->id, 'own' => $h->workshop_id !== null, 'sku' => $h->sku, 'manufacturer' => $h->manufacturer, 'model' => $h->model,
            'name' => $h->name, 'category' => $h->category, 'engine_key' => $h->engine_key, 'unit_price_cents' => $h->unit_price_cents, 'active' => $h->active]),
            'engine_keys' => array_map(fn ($x) => ['name' => $x[0], 'category' => $x[1]], Hardware::CATALOG)]);
    }

    public function saveHardware(Request $r, int $workshop, ?int $id = null): JsonResponse
    {
        $m = $this->m($r, $workshop, 'catalog.manage');
        $d = $r->validate(['sku' => ['required', 'string', 'max:60'], 'manufacturer' => ['nullable', 'string', 'max:80'], 'model' => ['nullable', 'string', 'max:80'],
            'name' => ['required', 'string', 'max:160'], 'engine_key' => ['nullable', Rule::in(array_keys(Hardware::CATALOG))], 'unit_price_cents' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'active' => ['nullable', 'boolean']]);
        $d['category'] = $d['engine_key'] ? Hardware::category($d['engine_key']) : 'acessorio';
        if ($id) {
            $h = HardwareItem::where('workshop_id', $m->workshop_id)->findOrFail($id);
            $h->update($d);
        } else {
            if (HardwareItem::where('workshop_id', $m->workshop_id)->where('sku', $d['sku'])->exists()) {
                throw new TrackingException('sku_taken', 'Já existe uma ferragem sua com este código.', 422);
            }
            $h = HardwareItem::create($d + ['workshop_id' => $m->workshop_id]);
        }
        $this->audit->log('marcenaria.hardware_saved', $h, ['engine_key' => $h->engine_key], $r->user()->id);

        return response()->json(['data' => ['id' => $h->id]], $id ? 200 : 201);
    }

    // ------------------------------------------------------------------ retalhos

    public function offcuts(Request $r, int $workshop): JsonResponse
    {
        $m = $this->m($r, $workshop, 'projects.view');
        $list = Offcut::where('workshop_id', $m->workshop_id)->with('material:id,name')->where('status', $r->query('status', 'available'))->orderByDesc('id')->limit(500)->get();

        return response()->json(['data' => $list->map(fn ($o) => ['id' => $o->id, 'material_id' => $o->material_id, 'material' => $o->material?->name, 'length_mm' => $o->length_mm,
            'width_mm' => $o->width_mm, 'thickness_mm' => $o->thickness_mm, 'status' => $o->status, 'location' => $o->location, 'source_plan_id' => $o->source_plan_id,
            'created_at' => $o->created_at?->toIso8601String()])]);
    }

    public function saveOffcut(Request $r, int $workshop, ?int $id = null): JsonResponse
    {
        $m = $this->m($r, $workshop, 'production.manage');
        if ($id) {
            $o = Offcut::where('workshop_id', $m->workshop_id)->findOrFail($id);
            $d = $r->validate(['status' => ['required', 'in:available,discarded'], 'location' => ['nullable', 'string', 'max:60']]);
            if ($o->status === 'used') {
                throw new TrackingException('offcut_used', 'Retalho já usado em plano finalizado.', 422);
            }
            $o->update($d);

            return response()->json(['data' => ['id' => $o->id]]);
        }
        $d = $r->validate(['material_id' => ['required', 'integer'], 'length_mm' => ['required', 'integer', 'between:50,6000'], 'width_mm' => ['required', 'integer', 'between:50,3000'],
            'location' => ['nullable', 'string', 'max:60']]);
        $mat = Material::where('id', $d['material_id'])->where(fn ($q) => $q->whereNull('workshop_id')->orWhere('workshop_id', $m->workshop_id))->firstOrFail();
        $o = Offcut::create(['workshop_id' => $m->workshop_id, 'material_id' => $mat->id, 'length_mm' => max($d['length_mm'], $d['width_mm']), 'width_mm' => min($d['length_mm'], $d['width_mm']),
            'thickness_mm' => (int) $mat->thickness_mm, 'status' => 'available', 'location' => $d['location'] ?? null]);

        return response()->json(['data' => ['id' => $o->id]], 201);
    }

    // ------------------------------------------------------------------ projeto: materiais, plano, BOM, manual, etiquetas, documentos

    public function projectMaterials(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->m($r, $workshop, 'projects.view');

        return response()->json(['data' => $this->prod->materialsView($this->project($m, $id))]);
    }

    public function setProjectMaterials(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->m($r, $workshop, 'projects.manage');
        $r->validate(['choices' => ['required', 'array'], 'choices.edge' => ['nullable', 'array']]);
        // As chaves (carcass_18, back_6, edge.0.45...) dependem do projeto: o serviço só aceita as que o projeto pede.
        $p = $this->prod->setMaterials($this->project($m, $id), $r->user(), (array) $r->input('choices'));

        return response()->json(['data' => $this->prod->materialsView($p)]);
    }

    public function cuttingPlan(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->m($r, $workshop, 'projects.view');

        return response()->json(['data' => $this->prod->planView($this->prod->latestPlan($this->project($m, $id)))]);
    }

    public function generatePlan(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->m($r, $workshop, 'projects.manage');
        $d = $r->validate(['algorithm' => ['required', 'in:maxrects,guillotine'], 'kerf' => ['required', 'integer', 'between:0,10'], 'trim' => ['required', 'integer', 'between:0,30'],
            'use_offcuts' => ['nullable', 'boolean']]);
        $p = $this->project($m, $id);
        $plan = app(ChargeService::class)->run('cutting_plan', $m->workshop, $r->user(), $p, fn () => $this->prod->plan($p, $r->user(), $d));

        return response()->json(['data' => $this->prod->planView($plan)], 201);
    }

    public function finalizePlan(Request $r, int $workshop, int $id, int $planId): JsonResponse
    {
        $m = $this->m($r, $workshop, 'projects.validate');
        $p = $this->project($m, $id);
        $plan = CuttingPlan::where('workshop_id', $m->workshop_id)->findOrFail($planId);

        return response()->json(['data' => $this->prod->planView($this->prod->finalize($p, $r->user(), $plan))]);
    }

    public function bom(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->m($r, $workshop, 'projects.view');

        return response()->json(['data' => $this->prod->bom($this->project($m, $id))]);
    }

    public function assembly(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->m($r, $workshop, 'projects.view');
        $p = $this->project($m, $id);

        return response()->json(['data' => $this->prod->assembly($p) + ['project' => ['code' => $p->code, 'title' => $p->title, 'version' => $p->currentVersion->number,
            'preliminary' => $p->is_preliminary], 'result' => $p->currentVersion->snapshot['result'] ?? null]]);
    }

    public function labels(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->m($r, $workshop, 'projects.view');

        return response()->json(['data' => $this->prod->labels($this->project($m, $id))]);
    }

    public function labelsPrinted(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->m($r, $workshop, 'production.manage');
        $d = $r->validate(['plan_id' => ['required', 'integer']]);
        $p = $this->project($m, $id);
        $n = $this->prod->markPrinted($p, CuttingPlan::where('workshop_id', $m->workshop_id)->findOrFail($d['plan_id']));

        return response()->json(['data' => ['marked' => $n]]);
    }

    public function documents(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->m($r, $workshop, 'projects.view');
        $p = $this->project($m, $id);

        return response()->json(['data' => TechnicalDocument::where('project_id', $p->id)->orderByDesc('id')->get()->map(fn ($d) => ['id' => $d->id, 'kind' => $d->kind,
            'version' => $d->version, 'status' => $d->status, 'checksum' => $d->checksum, 'project_version_id' => $d->project_version_id, 'approved_at' => $d->approved_at?->toIso8601String()])]);
    }

    public function releaseDocument(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->m($r, $workshop, 'projects.validate');
        $d = $r->validate(['kind' => ['required', Rule::in(ProductionService::DOC_KINDS)]]);
        $p = $this->project($m, $id);
        $doc = app(ChargeService::class)->run('documents_release', $m->workshop, $r->user(), $p, fn () => $this->prod->release($p, $r->user(), $d['kind']));

        return response()->json(['data' => ['id' => $doc->id, 'kind' => $doc->kind, 'version' => $doc->version, 'checksum' => $doc->checksum]], 201);
    }
}
