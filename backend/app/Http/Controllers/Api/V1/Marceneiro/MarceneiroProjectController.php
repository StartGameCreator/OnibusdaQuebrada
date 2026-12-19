<?php

namespace App\Http\Controllers\Api\V1\Marceneiro;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Marcenaria\Engine\EngineError;
use App\Domains\Marcenaria\Engine\NarrativeInterpreter;
use App\Domains\Marcenaria\Engine\ParametricEngine;
use App\Domains\Marcenaria\Engine\Rules;
use App\Domains\Marcenaria\Models\ParametricRule;
use App\Domains\Marcenaria\Models\Project;
use App\Domains\Marcenaria\Models\ProjectRequirement;
use App\Domains\Marcenaria\Models\ProjectVersion;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Services\MarcenariaAi;
use App\Domains\Marcenaria\Services\ProjectService;
use App\Domains\Marcenaria\Services\WorkshopAccess;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Projetos, motor paramétrico e assistente (ADR-064). Painel: /marceneiro/painel/{workshop}/projetos…;
 * cliente: /marceneiro/meus-projetos…; público: /marceneiro/biblioteca e /marceneiro/assistente.
 */
class MarceneiroProjectController extends Controller
{
    public function __construct(private readonly WorkshopAccess $access, private readonly ProjectService $projects) {}

    private function m(Request $r, int $workshop, string $perm): WorkshopMember
    {
        return $this->access->member($r->user(), $workshop, $perm);
    }

    private function project(WorkshopMember $m, int $id): Project
    {
        return Project::where('workshop_id', $m->workshop_id)->with('currentVersion')->findOrFail($id);
    }

    private static function moduleRules(): array
    {
        return ['modules' => ['present', 'array', 'max:40'], 'modules.*.template' => ['required', 'string', Rule::in(array_keys(ParametricEngine::TEMPLATES))],
            'modules.*.label' => ['nullable', 'string', 'max:80'], 'modules.*.params' => ['present', 'array'], 'modules.*.params.*' => ['nullable'],
            'rules' => ['nullable', 'array'], 'rules.*' => ['nullable', 'numeric']];
    }

    // ------------------------------------------------------------------ público

    /** GET /marceneiro/biblioteca — modelos paramétricos, regras padrão e conferência técnica */
    public function library(): JsonResponse
    {
        return response()->json(['data' => ['templates' => ParametricEngine::library(), 'rules' => Rules::DEFAULTS, 'checklist' => McCatalog::VALIDATION_CHECKLIST,
            'engine_version' => ParametricEngine::VERSION]]);
    }

    /** POST /marceneiro/assistente {text} — interpretação por regras (sem IA, sem custo) e prévia 3D quando as medidas estão completas */
    public function assistant(Request $r, ParametricEngine $engine): JsonResponse
    {
        $d = $r->validate(['text' => ['required', 'string', 'min:10', 'max:4000']]);
        $charges = app(\App\Domains\Marcenaria\Services\ChargeService::class);
        $user = $r->user('sanctum');
        $charge = $charges->authorize('public_assistant', null, $user);
        $out = (new NarrativeInterpreter)->interpret($d['text']);
        $charges->record($charge, null, $user);
        $preview = null;
        $s = $out['suggested_modules'][0] ?? null;
        if ($s && ! $s['missing']) {
            $preview = $engine->build([['template' => $s['template'], 'params' => $s['params']]]);
        }

        return response()->json(['data' => $out + ['preview' => $preview, 'note' => 'Prévia preliminar a partir do seu texto. Medidas e detalhes são conferidos pelo profissional na visita técnica.']]);
    }

    // ------------------------------------------------------------------ cliente

    public function myProjects(Request $r): JsonResponse
    {
        $list = Project::where('customer_user_id', $r->user()->id)->where('status', '!=', 'draft')->with(['workshop', 'customer'])->orderByDesc('updated_at')->limit(100)->get();

        return response()->json(['data' => $list->map->card()]);
    }

    public function myProject(Request $r, int $id): JsonResponse
    {
        $p = Project::where('customer_user_id', $r->user()->id)->where('status', '!=', 'draft')->findOrFail($id);

        return response()->json(['data' => $this->projects->view($p, internal: false)]);
    }

    // ------------------------------------------------------------------ painel

    public function index(Request $r, int $workshop): JsonResponse
    {
        $m = $this->m($r, $workshop, 'projects.view');
        $p = Project::where('workshop_id', $m->workshop_id)->with(['workshop', 'customer'])
            ->when($r->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($r->query('q'), fn ($q, $t) => $q->whereLikeText('title', '%'.str_replace(['%', '_'], ['\\%', '\\_'], $t).'%'))
            ->orderByDesc('updated_at')->paginate(30);

        return response()->json(['data' => collect($p->items())->map->card(), 'meta' => ['page' => $p->currentPage(), 'last' => $p->lastPage(), 'total' => $p->total()]]);
    }

    public function store(Request $r, int $workshop): JsonResponse
    {
        $m = $this->m($r, $workshop, 'projects.manage');
        $d = $r->validate(['title' => ['required', 'string', 'min:3', 'max:120'], 'category' => ['nullable', Rule::in(array_keys(McCatalog::FURNITURE))],
            'narrative' => ['nullable', 'string', 'max:6000'], 'quote_request_id' => ['nullable', 'integer']]);
        $p = $this->projects->create($m->workshop, $r->user(), $d);

        return response()->json(['data' => $this->projects->view($p->fresh(), true)], 201);
    }

    public function show(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->m($r, $workshop, 'projects.view');

        return response()->json(['data' => $this->projects->view($this->project($m, $id), true) + ['can' => ['manage' => $m->can('projects.manage'), 'validate' => $m->can('projects.validate')]]]);
    }

    public function update(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->m($r, $workshop, 'projects.manage');
        $p = $this->project($m, $id);
        $d = $r->validate(['title' => ['sometimes', 'string', 'min:3', 'max:120'], 'category' => ['nullable', Rule::in(array_keys(McCatalog::FURNITURE))],
            'narrative' => ['nullable', 'string', 'max:6000']]);
        $p->update($d);

        return response()->json(['data' => $this->projects->view($p, true)]);
    }

    public function interpret(Request $r, int $workshop, int $id, MarcenariaAi $ai): JsonResponse
    {
        $m = $this->m($r, $workshop, 'projects.manage');
        $p = $this->project($m, $id);
        $useAi = $r->boolean('ai');
        $aiOut = $useAi ? app(\App\Domains\Marcenaria\Services\ChargeService::class)->run('ai_interpret', $m->workshop, $r->user(), $p, fn () => $ai->interpret($r->user(), $p)) : null;
        $out = $this->projects->interpret($p, $r->user(), $aiOut);

        return response()->json(['data' => $this->projects->view($p->fresh(), true) + ['interpretation' => $out]]);
    }

    public function addRequirement(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->m($r, $workshop, 'projects.manage');
        $p = $this->project($m, $id);
        $d = $r->validate(['key' => ['required', 'string', 'max:60', 'regex:/^[a-z_]+$/'], 'value' => ['required'], 'unit' => ['nullable', 'string', 'max:8'], 'notes' => ['nullable', 'string', 'max:300']]);
        $this->projects->addRequirement($p, $r->user(), $d);

        return response()->json(['data' => $this->projects->view($p->fresh(), true)], 201);
    }

    public function setRequirement(Request $r, int $workshop, int $id, int $rid): JsonResponse
    {
        $m = $this->m($r, $workshop, 'projects.manage');
        $p = $this->project($m, $id);
        $d = $r->validate(['validation' => ['required', 'in:confirmed,rejected,pending'], 'value' => ['nullable']]);
        $req = ProjectRequirement::where('project_version_id', $p->current_version_id)->findOrFail($rid);
        if (in_array($req->key, ProjectService::DIMENSION_KEYS, true) && array_key_exists('value', $d) && $d['value'] !== null && (! is_numeric($d['value']) || (int) $d['value'] <= 0)) {
            throw new TrackingException('invalid_dimension', 'Medida precisa ser um número inteiro em milímetros.', 422);
        }
        $this->projects->setRequirement($p, $r->user(), $req, $d);

        return response()->json(['data' => $this->projects->view($p->fresh(), true)]);
    }

    public function generate(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->m($r, $workshop, 'projects.manage');
        $p = $this->project($m, $id);
        if (in_array($p->status, ['cancelled', 'completed'], true)) {
            throw new TrackingException('closed', 'Projeto encerrado.', 422);
        }
        $d = $r->validate(self::moduleRules());
        // segundo nível (ADR-070): medido; só cobra se a equipe ligar a regra
        $out = app(\App\Domains\Marcenaria\Services\ChargeService::class)->run('project_generate', $m->workshop, $r->user(), $p,
            fn () => $this->projects->generate($p, $r->user(), $d['modules'], array_filter($d['rules'] ?? [], fn ($v) => $v !== null)));

        return response()->json(['data' => $this->projects->view($p->fresh(), true) + ['generated' => $out['version']]]);
    }

    public function transition(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->m($r, $workshop, 'projects.manage');
        $d = $r->validate(['status' => ['required', Rule::in(array_keys(McCatalog::PROJECT_STATUS))]]);
        $p = $this->projects->transition($this->project($m, $id), $r->user(), $d['status']);

        return response()->json(['data' => $this->projects->view($p, true)]);
    }

    public function validateProject(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->m($r, $workshop, 'projects.validate');
        $d = $r->validate(['checklist' => ['required', 'array'], 'checklist.*' => ['boolean']]);
        $p = $this->projects->validate($this->project($m, $id), $r->user(), $d['checklist']);

        return response()->json(['data' => $this->projects->view($p, true)]);
    }

    public function version(Request $r, int $workshop, int $id, int $number): JsonResponse
    {
        $m = $this->m($r, $workshop, 'projects.view');
        $p = $this->project($m, $id);
        $v = ProjectVersion::where('project_id', $p->id)->where('number', $number)->firstOrFail();

        return response()->json(['data' => $v->summary() + ['modules' => $v->snapshot['modules'] ?? [], 'rules' => $v->snapshot['rules'] ?? [], 'result' => $v->snapshot['result'] ?? null,
            'requirements' => $v->requirements()->orderBy('id')->get()->map->toApiArray()]]);
    }

    /** GET/PUT /marceneiro/painel/{workshop}/regras-construtivas — personalização das regras do motor */
    public function rules(Request $r, int $workshop): JsonResponse
    {
        $m = $this->m($r, $workshop, 'projects.view');

        return response()->json(['data' => ['defaults' => Rules::DEFAULTS, 'values' => $this->projects->workshopRules($m->workshop_id)]]);
    }

    public function saveRules(Request $r, int $workshop, AuditLogger $audit): JsonResponse
    {
        $m = $this->m($r, $workshop, 'catalog.manage');
        $d = $r->validate(['values' => ['present', 'array'], 'values.*' => ['nullable', 'numeric']]);
        $set = array_filter($d['values'], fn ($v) => $v !== null);
        try {
            new Rules($set);
        } catch (EngineError $e) {
            throw new TrackingException($e->key, $e->getMessage(), 422);
        }
        foreach ($d['values'] as $k => $v) {
            if (! array_key_exists($k, Rules::DEFAULTS)) {
                continue;
            }
            if ($v === null) {
                ParametricRule::where('workshop_id', $m->workshop_id)->whereNull('template_id')->where('key', $k)->delete();

                continue;
            }
            ParametricRule::updateOrCreate(['workshop_id' => $m->workshop_id, 'template_id' => null, 'key' => $k], ['name' => $k, 'params' => ['value' => $v + 0]]);
        }
        $audit->log('marcenaria.rules_saved', $m->workshop, array_keys($d['values']), $r->user()->id);

        return response()->json(['data' => ['defaults' => Rules::DEFAULTS, 'values' => $this->projects->workshopRules($m->workshop_id)]]);
    }
}
