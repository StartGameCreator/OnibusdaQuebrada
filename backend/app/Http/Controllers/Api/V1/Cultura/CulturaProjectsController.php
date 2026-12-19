<?php

namespace App\Http\Controllers\Api\V1\Cultura;

use App\Domains\Culture\Models\CultureProject;
use App\Domains\Culture\Services\CultureProjectService;
use App\Domains\Culture\Support\CultureCatalog;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Projetos de incentivo à cultura do artista e pedido de assessoria. */
class CulturaProjectsController extends Controller
{
    public function __construct(private readonly CultureProjectService $projects) {}

    private function rules(bool $create): array
    {
        $req = $create ? 'required' : 'sometimes';

        return [
            'title' => [$req, 'string', 'min:5', 'max:150'], 'program' => [$req, Rule::in(array_keys(CultureCatalog::PROGRAMS))], 'area' => [$req, Rule::in(array_keys(CultureCatalog::AREAS))],
            'call_name' => ['nullable', 'string', 'max:150'], 'call_deadline' => ['nullable', 'date'],
            'summary' => ['nullable', 'string', 'max:3000'], 'objectives' => ['nullable', 'string', 'max:5000'], 'justification' => ['nullable', 'string', 'max:8000'],
            'target_audience' => ['nullable', 'string', 'max:3000'], 'accessibility' => ['nullable', 'string', 'max:5000'], 'democratization' => ['nullable', 'string', 'max:5000'],
            'communication' => ['nullable', 'string', 'max:5000'], 'start_month' => ['nullable', 'date'], 'duration_months' => ['nullable', 'integer', 'min:1', 'max:48'],
            'budget' => ['nullable', 'array', 'max:200'], 'budget.*.category' => ['nullable', 'string'], 'budget.*.description' => ['nullable', 'string', 'max:200'],
            'budget.*.unit' => ['nullable', 'string', 'max:30'], 'budget.*.qty' => ['nullable', 'numeric', 'min:0'], 'budget.*.unit_cents' => ['nullable', 'integer', 'min:0'],
            'schedule' => ['nullable', 'array', 'max:60'], 'team' => ['nullable', 'array', 'max:60'], 'checklist' => ['nullable', 'array'],
            'status' => ['nullable', Rule::in(['draft', 'ready', 'submitted', 'approved', 'not_approved', 'archived'])],
        ];
    }

    private function full(CultureProject $p, int $viewer): array
    {
        $staff = $this->projects->isStaff(request()->user()) && $p->user_id !== $viewer;

        return [
            ...$p->card(),
            ...$p->only(['summary', 'objectives', 'justification', 'target_audience', 'accessibility', 'democratization', 'communication', 'duration_months']),
            'start_month' => $p->start_month?->format('Y-m'),
            'budget' => $p->budget ?? [], 'schedule' => $p->schedule ?? [], 'team' => $p->team ?? [], 'checklist' => $p->checklist ?? [],
            'totals' => $p->totals(), 'missing' => $p->missing(),
            'notes' => $p->notes()->with('author')->get()->filter(fn ($n) => $staff || ! $n->internal)->map(fn ($n) => $n->toApiArray($p->user_id))->values(),
        ];
    }

    private function find(Request $r, int $id): CultureProject
    {
        $p = CultureProject::with(['advisory.plan', 'advisory.advisor'])->find($id);
        abort_unless($p && $this->projects->canSee($r->user(), $p), 404, 'Projeto não encontrado.');

        return $p;
    }

    public function index(Request $r): JsonResponse
    {
        return response()->json(['data' => CultureProject::where('user_id', $r->user()->id)->with(['advisory.plan', 'advisory.advisor'])->latest('updated_at')->get()->map->card()->values()]);
    }

    public function show(Request $r, int $id): JsonResponse
    {
        return response()->json(['data' => $this->full($this->find($r, $id), $r->user()->id)]);
    }

    public function store(Request $r): JsonResponse
    {
        $p = $this->projects->save($r->user(), $r->validate($this->rules(true)));

        return response()->json(['data' => $this->full($p->load(['advisory']), $r->user()->id)], 201);
    }

    public function update(Request $r, int $id): JsonResponse
    {
        $p = $this->projects->save($r->user(), $r->validate($this->rules(false)), $this->find($r, $id));

        return response()->json(['data' => $this->full($p->load(['advisory.plan', 'advisory.advisor']), $r->user()->id)]);
    }

    public function destroy(Request $r, int $id): Response
    {
        $p = $this->find($r, $id);
        abort_unless($p->user_id === $r->user()->id && in_array($p->status, ['draft', 'archived'], true), 422, 'Só rascunhos e projetos arquivados podem ser apagados.');
        $p->delete();

        return response()->noContent();
    }

    public function requestAdvisory(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['plan_id' => ['nullable', 'integer'], 'message' => ['nullable', 'string', 'max:2000'], 'accept_terms' => ['accepted']]);
        $a = $this->projects->requestAdvisory($r->user(), $this->find($r, $id), $d['plan_id'] ?? null, $d['message'] ?? null);

        return response()->json(['data' => $a->load(['plan', 'advisor'])->toApiArray()], 201);
    }

    public function note(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['body' => ['required', 'string', 'min:2', 'max:5000'], 'internal' => ['nullable', 'boolean']]);
        $p = $this->find($r, $id);
        $n = $this->projects->note($r->user(), $p, $d['body'], (bool) ($d['internal'] ?? false));

        return response()->json(['data' => $n->load('author')->toApiArray($p->user_id)], 201);
    }
}
