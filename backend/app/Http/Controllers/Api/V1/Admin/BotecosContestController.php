<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Botecos\Engine\Scoring;
use App\Domains\Botecos\Models\Award;
use App\Domains\Botecos\Models\Edition;
use App\Domains\Botecos\Models\Entry;
use App\Domains\Botecos\Models\Evaluation;
use App\Domains\Botecos\Models\Juror;
use App\Domains\Botecos\Models\Prize;
use App\Domains\Botecos\Models\Visit;
use App\Domains\Botecos\Services\BtAccess;
use App\Domains\Botecos\Services\BtView;
use App\Domains\Botecos\Services\ContestService;
use App\Domains\Botecos\Services\EvaluationService;
use App\Domains\Botecos\Support\BtCatalog;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;

/**
 * Organização do concurso Comida de Boteco (ADR-100): superadministrador e administrador do Botecos. O coordenador
 * municipal (ADR-101) só vê os inscritos e organiza as visitas da própria cidade, sem acesso a notas, regras e resultado.
 */
class BotecosContestController extends Controller
{
    public function __construct(private readonly ContestService $contest, private readonly EvaluationService $evaluations, private readonly AuditLogger $audit) {}

    private function guard(Request $r): int
    {
        abort_unless(BtAccess::staff($r->user(), 'contest'), 403);

        return $r->user()->id;
    }

    /** @return array{0: int, 1: int[]|null} pessoa e municípios (null = todos) */
    private function visitGuard(Request $r): array
    {
        abort_unless(BtAccess::staff($r->user(), 'visits'), 403);

        return [$r->user()->id, BtAccess::scope($r->user(), 'visits')];
    }

    /** Visita da cidade da pessoa; coordenador não mexe na agenda do próprio estabelecimento. */
    private function visit(Request $r, int $id): Visit
    {
        [$by, $cities] = $this->visitGuard($r);
        $v = Visit::with('edition', 'entry.place')->findOrFail($id);
        BtAccess::city($r->user(), 'visits', $v->entry->place->municipality_id);
        abort_if($cities !== null && $v->entry->place->owner_user_id === $by, 403, 'Outra pessoa da organização cuida das visitas do seu estabelecimento.');

        return $v;
    }

    private static function out(Edition $e): array
    {
        $e->loadMissing('municipalities', 'categories');

        return BtView::edition($e) + ['status' => $e->status, 'municipality_ids' => $e->municipalities->pluck('id'), 'rules' => $e->rules, 'live_ranking' => $e->live_ranking, 'min_visits' => $e->min_visits, 'weights' => Scoring::weights($e->weights), 'tiebreakers' => Scoring::tiebreakers($e->tiebreakers)];
    }

    public function editions(Request $r): JsonResponse
    {
        $this->visitGuard($r);
        $list = Edition::with('municipalities', 'categories')->withCount(['entries', 'jurors' => fn ($q) => $q->where('status', '!=', 'removed'), 'evaluations' => fn ($q) => $q->whereNull('voided_at')])->orderByDesc('year')->orderByDesc('id')->get();

        return response()->json(['data' => $list->map(fn ($e) => self::out($e) + ['entries' => $e->entries_count, 'jurors' => $e->jurors_count, 'evaluations' => $e->evaluations_count]),
            'meta' => ['perms' => BtAccess::perms($r->user()), 'criteria' => collect(Scoring::CRITERIA)->map(fn ($c) => $c[0]), 'tiebreakers' => Scoring::TIEBREAKERS]]);
    }

    public function saveEdition(Request $r, ?int $id = null): JsonResponse
    {
        $by = $this->guard($r);
        $date = ['required', 'date_format:Y-m-d'];
        $d = $r->validate(['name' => ['required', 'string', 'max:120'], 'year' => ['required', 'integer', 'between:2024,2100'], 'summary' => ['nullable', 'string', 'max:400'], 'rules' => ['nullable', 'string', 'max:40000'],
            'municipality_ids' => ['nullable', 'array', 'max:60'], 'municipality_ids.*' => ['integer', 'exists:bt_cities,municipality_id'], 'entries_from' => $date, 'entries_until' => $date, 'visits_from' => $date, 'visits_until' => $date, 'live_ranking' => ['required', 'boolean'],
            'min_visits' => ['required', 'integer', 'between:1,20'], 'weights' => ['nullable', 'array'], 'weights.*' => ['integer', 'between:1,10'], 'tiebreakers' => ['nullable', 'array'], 'tiebreakers.*' => [Rule::in(array_keys(Scoring::TIEBREAKERS))],
            'categories' => ['required', 'array', 'between:1,20'], 'categories.*.id' => ['nullable', 'integer'], 'categories.*.name' => ['required', 'string', 'max:80']]);
        $e = $this->contest->saveEdition($d, $by, $id ? Edition::findOrFail($id) : null);

        return response()->json(['data' => self::out($e)], $id ? 200 : 201);
    }

    public function publishEdition(Request $r, int $id): JsonResponse
    {
        $by = $this->guard($r);
        $d = $r->validate(['on' => ['required', 'boolean']]);

        return response()->json(['data' => self::out($this->contest->publishEdition(Edition::findOrFail($id), $d['on'], $by))]);
    }

    public function cover(Request $r, int $id): JsonResponse
    {
        $this->guard($r);
        $r->validate(['photo' => ['required', 'file', 'image', 'max:12288']]);

        return response()->json(['data' => self::out($this->contest->editionCover(Edition::findOrFail($id), $r->file('photo')))]);
    }

    // ------------------------------------------------------------------ inscrições

    public function entries(Request $r, int $id): JsonResponse
    {
        [, $cities] = $this->visitGuard($r);
        $rows = Entry::with('place.municipality', 'category')->when($cities !== null, fn ($q) => $q->whereHas('place', fn ($p) => $p->whereIn('municipality_id', $cities)))->withCount(['visits', 'visits as done_count' => fn ($q) => $q->where('status', 'done')])->where('edition_id', $id)->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")->orderBy('id')->get();

        return response()->json(['data' => $rows->map(fn (Entry $e) => BtView::entry($e) + ['status' => $e->status, 'review_note' => $e->review_note, 'visits' => $e->visits_count, 'done' => $e->done_count, 'created_at' => $e->created_at->toIso8601String()])]);
    }

    public function decideEntry(Request $r, int $entry): JsonResponse
    {
        $by = $this->guard($r);
        $d = $r->validate(['approve' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:400']]);
        $e = $this->contest->decideEntry(Entry::with('edition')->findOrFail($entry), $d['approve'], $d['note'] ?? null, $by);

        return response()->json(['data' => ['status' => $e->status]]);
    }

    // ------------------------------------------------------------------ jurados e visitas

    public function jurors(Request $r, int $id): JsonResponse
    {
        [, $cities] = $this->visitGuard($r);
        $rows = Juror::withCount(['visits', 'visits as done_count' => fn ($q) => $q->where('status', 'done')])->where('edition_id', $id)->where('status', '!=', 'removed')->orderBy('name')->get();

        return response()->json(['data' => $rows->map(fn (Juror $j) => ['id' => $j->id, 'name' => $j->name, 'email' => $cities === null ? $j->invited_email : null, 'status' => $j->status, 'visits' => $j->visits_count, 'done' => $j->done_count])]);
    }

    public function inviteJuror(Request $r, int $id): JsonResponse
    {
        $by = $this->guard($r);
        $d = $r->validate(['email' => ['required', 'email', 'max:190'], 'name' => ['required', 'string', 'max:80']]);
        $j = $this->contest->inviteJuror(Edition::findOrFail($id), $d['email'], $d['name'], $by);

        return response()->json(['data' => ['id' => $j->id, 'status' => $j->status]], 201);
    }

    public function removeJuror(Request $r, int $id, int $juror): JsonResponse
    {
        $this->contest->removeJuror(Edition::findOrFail($id), $juror, $this->guard($r));

        return response()->json(['ok' => true]);
    }

    public function visits(Request $r, int $id): JsonResponse
    {
        [, $cities] = $this->visitGuard($r);
        $rows = Visit::with('entry.place.municipality:id,name', 'juror')->when($cities !== null, fn ($q) => $q->whereHas('entry.place', fn ($p) => $p->whereIn('municipality_id', $cities)))->where('edition_id', $id)->orderByRaw('CASE WHEN scheduled_for IS NULL THEN 1 ELSE 0 END')->orderBy('scheduled_for')->orderBy('id')->get();

        return response()->json(['data' => $rows->map(fn (Visit $v) => ['id' => $v->id, 'status' => $v->status, 'scheduled_for' => $v->scheduled_for?->format('Y-m-d'), 'juror' => $v->juror->name, 'juror_id' => $v->juror_id,
            'entry_id' => $v->entry_id, 'place' => $v->entry->place->name, 'neighborhood' => $v->entry->place->neighborhood, 'city' => $v->entry->place->municipality?->name, 'dish' => $v->entry->dish_name])]);
    }

    public function assignVisits(Request $r, int $id): JsonResponse
    {
        [$by, $cities] = $this->visitGuard($r);
        $d = $r->validate(['entry_ids' => ['required', 'array', 'max:500'], 'entry_ids.*' => ['integer'], 'juror_ids' => ['required', 'array', 'max:100'], 'juror_ids.*' => ['integer'], 'scheduled_for' => ['nullable', 'date_format:Y-m-d']]);

        return response()->json(['data' => ['created' => $this->contest->assign(Edition::findOrFail($id), $d['entry_ids'], $d['juror_ids'], $d['scheduled_for'] ?? null, $by, $cities)]], 201);
    }

    public function distributeVisits(Request $r, int $id): JsonResponse
    {
        [$by, $cities] = $this->visitGuard($r);
        $d = $r->validate(['per_entry' => ['required', 'integer', 'between:1,20']]);

        return response()->json(['data' => ['created' => $this->contest->distribute(Edition::findOrFail($id), $d['per_entry'], $by, $cities)]], 201);
    }

    public function scheduleVisit(Request $r, int $visit): JsonResponse
    {
        $v = $this->visit($r, $visit);
        $d = $r->validate(['scheduled_for' => ['present', 'nullable', 'date_format:Y-m-d']]);

        return response()->json(['data' => ['scheduled_for' => $this->contest->scheduleVisit($v, $d['scheduled_for'], $r->user()->id)->scheduled_for?->format('Y-m-d')]]);
    }

    public function removeVisit(Request $r, int $visit): JsonResponse
    {
        $this->contest->removeVisit($this->visit($r, $visit), $r->user()->id);

        return response()->json(['ok' => true]);
    }

    // ------------------------------------------------------------------ fichas, classificação e resultado

    /** GET …/avaliacoes — histórico completo das fichas (anuladas também) e a conferência de integridade. Acesso auditado. */
    public function evaluations(Request $r, int $id): JsonResponse
    {
        $by = $this->guard($r);
        $e = Edition::findOrFail($id);
        $this->audit->log('botecos.evaluations_viewed', $e, [], $by);
        $rows = Evaluation::with('juror', 'entry.place', 'entry.category')->where('edition_id', $id)->orderByDesc('id')->get();

        return response()->json(['data' => $rows->map(fn (Evaluation $x) => ['id' => $x->id, 'juror' => $x->juror->name, 'place' => $x->entry->place->name, 'dish' => $x->entry->dish_name, 'visited_at' => $x->visited_at->toIso8601String(),
            'submitted_at' => $x->submitted_at->toIso8601String(), 'distance_m' => $x->distance_m, 'score' => $x->score, 'scores' => $x->scores, 'comment' => $x->comment, 'voided_at' => $x->voided_at?->toIso8601String(), 'void_reason' => $x->void_reason, 'hash' => substr($x->hash, 0, 12),
            'photos' => array_map(fn ($n) => URL::temporarySignedRoute('api.v1.botecos.sheets.photo', now()->addMinutes(10), ['id' => $x->id, 'n' => $n]), array_keys($x->photos ?? []))]),
            'meta' => ['broken' => $this->evaluations->verify($e), 'criteria' => collect(Scoring::CRITERIA)->map(fn ($c) => ['label' => $c[0], 'items' => $c[1]])]]);
    }

    public function voidEvaluation(Request $r, int $evaluation): JsonResponse
    {
        $by = $this->guard($r);
        $d = $r->validate(['reason' => ['required', 'string', 'min:5', 'max:400']]);
        $this->evaluations->void(Evaluation::findOrFail($evaluation), $d['reason'], $by);

        return response()->json(['ok' => true]);
    }

    public function ranking(Request $r, int $id): JsonResponse
    {
        $this->guard($r);
        $e = Edition::findOrFail($id);
        ['rows' => $rows, 'waiting' => $waiting] = $this->contest->ranking($e);
        $visits = Visit::where('edition_id', $id)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return response()->json(['data' => ['rows' => $rows->map(fn ($x) => ['position' => $x['position'], 'category_position' => $x['category_position'], 'city_position' => $x['city_position'], 'score' => $x['total'], 'criteria' => $x['criteria'], 'visits' => $x['visits'], 'tied' => $x['tied'],
            'tiebreak' => $x['tiebreak'] ? Scoring::TIEBREAKERS[$x['tiebreak']] : null] + BtView::entry($x['entry'])),
            'waiting' => $waiting->map(fn ($x) => BtView::entry($x)), 'visits' => ['done' => (int) ($visits['done'] ?? 0), 'assigned' => (int) ($visits['assigned'] ?? 0)], 'phase' => $e->phase(), 'broken' => $this->evaluations->verify($e)]]);
    }

    public function publishResults(Request $r, int $id): JsonResponse
    {
        $by = $this->guard($r);

        return response()->json(['data' => self::out($this->contest->publishResults(Edition::findOrFail($id), $by))]);
    }

    public function reopen(Request $r, int $id): JsonResponse
    {
        $by = $this->guard($r);
        $d = $r->validate(['reason' => ['required', 'string', 'min:5', 'max:400']]);

        return response()->json(['data' => self::out($this->contest->reopen(Edition::findOrFail($id), $d['reason'], $by))]);
    }

    // ------------------------------------------------------------------ prêmios e vencedores

    public function prizes(Request $r, int $id): JsonResponse
    {
        $this->guard($r);
        $prizes = Prize::with('category', 'sponsor')->where('edition_id', $id)->orderBy('position')->orderBy('id')->get();
        $awards = Award::with('entry.place', 'prize')->where('edition_id', $id)->orderBy('id')->get();

        return response()->json(['data' => ['prizes' => $prizes->map(fn (Prize $p) => BtView::prize($p) + $p->only('edition_category_id', 'sponsor_id', 'featured_days')),
            'awards' => $awards->map(fn (Award $a) => ['id' => $a->id, 'code' => $a->code, 'title' => $a->title, 'place' => $a->entry->place->name, 'dish' => $a->entry->dish_name, 'position' => $a->prize?->place_position, 'status' => $a->status,
                'delivered_at' => $a->delivered_at?->toIso8601String(), 'delivery_note' => $a->delivery_note, 'certificate' => BtView::site("/certificado/{$a->code}")])]]);
    }

    public function savePrize(Request $r, int $id, ?int $prize = null): JsonResponse
    {
        $by = $this->guard($r);
        $d = $r->validate(['title' => ['required', 'string', 'max:120'], 'kind' => ['required', Rule::in(array_keys(BtCatalog::PRIZE_KINDS))], 'description' => ['nullable', 'string', 'max:800'], 'conditions' => ['nullable', 'string', 'max:800'],
            'edition_category_id' => ['nullable', 'integer'], 'sponsor_id' => ['nullable', 'integer', 'exists:bt_sponsors,id'], 'place_position' => ['nullable', 'integer', 'between:1,50'], 'per_city' => ['nullable', 'boolean'], 'featured_days' => ['nullable', 'integer', 'between:1,730']]);
        $p = $this->contest->savePrize(Edition::findOrFail($id), $d, $by, $prize);

        return response()->json(['data' => BtView::prize($p->load('category', 'sponsor'))], $prize ? 200 : 201);
    }

    public function deletePrize(Request $r, int $id, int $prize): JsonResponse
    {
        $by = $this->guard($r);
        $this->contest->deletePrize(Edition::findOrFail($id), $prize, $by);

        return response()->json(['ok' => true]);
    }

    public function grant(Request $r, int $id, int $prize): JsonResponse
    {
        $by = $this->guard($r);
        $d = $r->validate(['entry_id' => ['required', 'integer']]);
        $a = $this->contest->grant(Edition::findOrFail($id), $prize, $d['entry_id'], $by);

        return response()->json(['data' => ['id' => $a->id, 'code' => $a->code]], 201);
    }

    public function deliver(Request $r, int $award): JsonResponse
    {
        $by = $this->guard($r);
        $d = $r->validate(['on' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:400']]);
        $a = $this->contest->deliver(Award::findOrFail($award), $d['on'], $d['note'] ?? null, $by);

        return response()->json(['data' => ['status' => $a->status]]);
    }
}
