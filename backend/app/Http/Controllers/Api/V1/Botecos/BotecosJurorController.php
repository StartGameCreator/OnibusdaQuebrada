<?php

namespace App\Http\Controllers\Api\V1\Botecos;

use App\Domains\Botecos\Engine\Scoring;
use App\Domains\Botecos\Models\Evaluation;
use App\Domains\Botecos\Models\Juror;
use App\Domains\Botecos\Models\Visit;
use App\Domains\Botecos\Services\BtAccess;
use App\Domains\Botecos\Services\BtMedia;
use App\Domains\Botecos\Services\BtView;
use App\Domains\Botecos\Services\ContestService;
use App\Domains\Botecos\Services\EvaluationService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Painel do jurado (ADR-100): convites, visitas marcadas e ficha de avaliação. O jurado só vê as próprias visitas e fichas. */
class BotecosJurorController extends Controller
{
    public function __construct(private readonly BtAccess $access, private readonly ContestService $contest, private readonly EvaluationService $evaluations) {}

    public function mine(Request $r): JsonResponse
    {
        $u = $r->user();
        $active = Juror::with('edition.municipalities:id,name,uf', 'edition.categories')->withCount(['visits', 'visits as done_count' => fn ($q) => $q->where('status', 'done')])->where('user_id', $u->id)->where('status', 'active')->orderByDesc('id')->get();
        $invites = Juror::with('edition')->where('status', 'invited')->where('invited_email', mb_strtolower((string) $u->email))->get();

        return response()->json(['data' => ['editions' => $active->map(fn (Juror $j) => BtView::edition($j->edition) + ['visits' => $j->visits_count, 'done' => $j->done_count]),
            'invites' => $invites->map(fn (Juror $j) => ['id' => $j->id, 'edition' => $j->edition->name])]]);
    }

    public function accept(Request $r, int $id): JsonResponse
    {
        return response()->json(['data' => ['edition_id' => $this->contest->acceptInvite($r->user(), $id)->edition_id]]);
    }

    private static function sheet(Evaluation $e): array
    {
        return ['id' => $e->id, 'visited_at' => $e->visited_at->toIso8601String(), 'submitted_at' => $e->submitted_at->toIso8601String(), 'score' => $e->score, 'scores' => $e->scores, 'comment' => $e->comment,
            'photos' => count($e->photos ?? []), 'voided' => $e->voided_at !== null, 'void_reason' => $e->void_reason];
    }

    /** GET /botecos/jurado/{edition} — visitas do jurado, com endereço e situação. */
    public function edition(Request $r, int $edition): JsonResponse
    {
        $j = $this->access->juror($r->user(), $edition);
        $visits = Visit::with('entry.place.municipality:id,name,uf', 'entry.category', 'evaluations')->where('juror_id', $j->id)->whereHas('entry', fn ($q) => $q->where('status', 'approved'))
            ->orderByRaw('CASE WHEN scheduled_for IS NULL THEN 1 ELSE 0 END')->orderBy('scheduled_for')->orderBy('id')->get();

        return response()->json(['data' => ['edition' => BtView::edition($j->edition), 'juror' => ['id' => $j->id, 'name' => $j->name],
            'criteria' => collect(Scoring::CRITERIA)->map(fn ($c, $k) => ['key' => $k, 'label' => $c[0], 'items' => collect($c[1])->map(fn ($l, $i) => ['key' => $i, 'label' => $l])->values()])->values(),
            'visits' => $visits->map(fn (Visit $v) => ['id' => $v->id, 'status' => $v->status, 'scheduled_for' => $v->scheduled_for?->format('Y-m-d'), 'entry' => BtView::entry($v->entry),
                'place' => ['address' => $v->entry->place->address, 'lat' => $v->entry->place->lat, 'lng' => $v->entry->place->lng, 'open' => BtView::openStatus($v->entry->place), 'hours' => $v->entry->place->hours],
                'sheets' => $v->evaluations->sortByDesc('id')->map(fn ($e) => self::sheet($e))->values()])]]);
    }

    /** POST /botecos/jurado/{edition}/visitas/{visit}/avaliar (multipart) — envia a ficha. Depois de enviada, não muda. */
    public function evaluate(Request $r, int $edition, int $visit): JsonResponse
    {
        $j = $this->access->juror($r->user(), $edition);
        $d = $r->validate(['scores' => ['required', 'array'], 'visited_at' => ['required', 'date_format:Y-m-d\TH:i'], 'presence_confirmed' => ['accepted'], 'comment' => ['nullable', 'string', 'max:2000'],
            'lat' => ['nullable', 'required_with:lng', 'numeric', 'between:-90,90'], 'lng' => ['nullable', 'required_with:lat', 'numeric', 'between:-180,180'],
            'photos' => ['nullable', 'array', 'max:5'], 'photos.*' => ['file', 'image', 'max:12288']]);

        return response()->json(['data' => self::sheet($this->evaluations->submit($j, $visit, $d, $r->file('photos') ?? []))], 201);
    }

    /** GET /botecos/fichas/{id}/fotos/{n} — foto privada da visita, por link assinado de 10 min. */
    public function photo(int $id, int $n): StreamedResponse
    {
        $p = (Evaluation::findOrFail($id)->photos ?? [])[$n] ?? null;
        abort_unless($p && Storage::disk(BtMedia::PRIVATE_DISK)->exists($p['path']), 404);

        return Storage::disk(BtMedia::PRIVATE_DISK)->response($p['path'], null, ['Content-Type' => 'image/webp', 'Cache-Control' => 'private, no-store']);
    }
}
