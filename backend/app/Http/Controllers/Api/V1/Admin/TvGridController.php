<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Tv\Engine\Guide;
use App\Domains\Tv\Models\TvSlot;
use App\Domains\Tv\Models\TvStream;
use App\Domains\Tv\Services\ProgramService;
use App\Domains\Tv\Services\ScheduleService;
use App\Domains\Tv\Services\TvAccess;
use App\Domains\Tv\Services\TvImages;
use App\Domains\Tv\Services\TvView;
use App\Domains\Tv\Support\TvCatalog;
use App\Domains\Tv\Support\TvSettings;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Painel da TV (ADR-103): grade de programação e transmissões ao vivo. */
class TvGridController extends Controller
{
    public function __construct(private readonly ScheduleService $schedule, private readonly AuditLogger $audit) {}

    private function guard(Request $r, string $perm): void
    {
        abort_unless(TvAccess::can($r->user(), $perm), 403);
    }

    private function log(Request $r, string $action, $subject = null, array $ctx = []): void
    {
        $this->audit->log("tv.{$action}", $subject, $ctx, $r->user()->id);
        ProgramService::forgetCache();
    }

    /** GET /admin/tv/grade?de=&dias= */
    public function index(Request $r): JsonResponse
    {
        $this->guard($r, 'schedule');
        $f = $r->validate(['de' => ['nullable', 'date_format:Y-m-d'], 'dias' => ['nullable', 'integer', 'between:1,7']]);
        [$from, $to] = ScheduleService::between($f['de'] ?? TvSettings::today(), (int) ($f['dias'] ?? 1));

        return response()->json(['data' => $this->schedule->slots($from, $to)->map(function (TvSlot $x) {
            $v = TvView::slot($x);

            return $x->only('id', 'program_id', 'episode_id', 'category_id', 'title', 'description', 'cancelled') + ['starts_local' => TvSettings::toLocal($x->starts_at), 'ends_local' => TvSettings::toLocal($x->ends_at), 'minutes' => intdiv($x->ends_at->timestamp - $x->starts_at->timestamp, 60),
                'label' => $v['title'], 'episode' => $v['episode'], 'category' => $v['category']['name'] ?? null, 'cover' => $v['cover'], 'status' => Guide::status(now()->timestamp, $x->starts_at->timestamp, $x->ends_at->timestamp, $x->cancelled),
                // Programa escolhido, mas ainda sem vídeo no ar: a grade mostra o horário e o público não consegue assistir
                'warning' => $x->program_id && ! $v['program'] ? 'O programa não está publicado ou não tem vídeo no ar.' : null];
        })]);
    }

    public function save(Request $r, ?int $id = null): JsonResponse
    {
        $this->guard($r, 'schedule');
        $d = $r->validate(['starts_at' => ['required', 'date_format:Y-m-d\TH:i'], 'minutes' => ['required', 'integer', 'between:1,1440'], 'program_id' => ['nullable', 'integer'], 'episode_id' => ['nullable', 'integer'], 'category_id' => ['nullable', 'integer', 'exists:tv_categories,id'],
            'title' => ['nullable', 'string', 'max:120'], 'description' => ['nullable', 'string', 'max:400'], 'cancelled' => ['nullable', 'boolean']]);
        $x = $this->schedule->saveSlot($r->user(), $id ? TvSlot::findOrFail($id) : null, $d);
        $this->log($r, $id ? 'slot_updated' : 'slot_created', $x, ['starts_at' => $d['starts_at']]);

        return response()->json(['data' => ['id' => $x->id]], $id ? 200 : 201);
    }

    public function destroy(Request $r, int $id): JsonResponse
    {
        $this->guard($r, 'schedule');
        $x = TvSlot::findOrFail($id);
        $this->log($r, 'slot_deleted', $x, ['starts_at' => TvSettings::toLocal($x->starts_at), 'title' => $x->title ?? $x->program?->title]);
        $x->delete();

        return response()->json(['ok' => true]);
    }

    /** POST /admin/tv/grade/copiar {de, para: [dias]} */
    public function copy(Request $r): JsonResponse
    {
        $this->guard($r, 'schedule');
        $d = $r->validate(['de' => ['required', 'date_format:Y-m-d'], 'para' => ['required', 'array', 'min:1', 'max:62'], 'para.*' => ['date_format:Y-m-d']]);
        $out = $this->schedule->copyDay($r->user(), $d['de'], $d['para']);
        $this->log($r, 'grid_copied', null, $d + $out);

        return response()->json(['data' => $out], 201);
    }

    // ------------------------------------------------------------------ transmissões

    private function stream(TvStream $s): array
    {
        return $s->only('id', 'title', 'description', 'category_id', 'program_id', 'provider', 'rating', 'owner_name', 'rights', 'rights_note', 'status', 'signal') + ['status_label' => TvCatalog::STREAM_STATUS[$s->status], 'url' => $s->provider === 'youtube' ? "https://www.youtube.com/watch?v={$s->ref}" : $s->ref,
            'starts_at' => TvSettings::toLocal($s->starts_at), 'ends_at' => TvSettings::toLocal($s->ends_at), 'live_at' => TvSettings::toLocal($s->live_at), 'ended_at' => TvSettings::toLocal($s->ended_at), 'checked_at' => $s->checked_at?->toIso8601String(), 'on_air' => $s->isOnAir(),
            'cover' => TvView::stream($s)['cover'], 'cover_own' => (bool) $s->cover_path, 'auto' => $this->schedule->supports($s->provider), 'site_url' => TvView::site("/ao-vivo/{$s->id}")];
    }

    public function streams(Request $r): JsonResponse
    {
        $this->guard($r, 'streams');
        $rows = TvStream::with('category', 'program')->orderByRaw("CASE status WHEN 'live' THEN 0 WHEN 'scheduled' THEN 1 ELSE 2 END")->orderByDesc('starts_at')->limit(100)->get();

        return response()->json(['data' => $rows->map(fn ($s) => $this->stream($s)), 'meta' => ['youtube_check' => $this->schedule->supports('youtube')]]);
    }

    public function saveStream(Request $r, ?int $id = null): JsonResponse
    {
        $this->guard($r, 'streams');
        $d = $r->validate(['title' => ['required', 'string', 'min:2', 'max:120'], 'description' => ['nullable', 'string', 'max:600'], 'category_id' => ['nullable', 'integer', 'exists:tv_categories,id'], 'program_id' => ['nullable', 'integer', 'exists:tv_programs,id'], 'url' => ['required', 'string', 'max:600'],
            'rating' => ['required', Rule::in(array_map(strval(...), array_keys(TvCatalog::RATINGS)))], 'owner_name' => ['required', 'string', 'max:160'], 'rights' => ['required', Rule::in(array_keys(TvCatalog::RIGHTS))], 'rights_note' => ['nullable', 'string', 'max:500'],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i'], 'ends_at' => ['nullable', 'date_format:Y-m-d\TH:i']], ['owner_name.required' => 'Informe o responsável pelo conteúdo.', 'rights.required' => 'Informe a autorização de exibição.']);
        $s = $this->schedule->saveStream($r->user(), $id ? TvStream::findOrFail($id) : null, $d);
        $this->log($r, $id ? 'stream_updated' : 'stream_created', $s, ['title' => $s->title]);

        return response()->json(['data' => $this->stream($s->fresh())], $id ? 200 : 201);
    }

    /** POST /admin/tv/transmissoes/{id}/acao {action: start|stop|cancel, confirmed?} */
    public function actStream(Request $r, int $id): JsonResponse
    {
        $this->guard($r, 'streams');
        $d = $r->validate(['action' => ['required', 'in:start,stop,cancel'], 'confirmed' => ['nullable', 'boolean']]);
        $s = TvStream::findOrFail($id);
        abort_if($d['action'] === 'stop' && $s->status !== 'live', 422, 'Esta transmissão não está no ar.');
        abort_if($d['action'] === 'cancel' && $s->status !== 'scheduled', 422, 'Só uma transmissão programada pode ser cancelada.');
        match ($d['action']) {
            'start' => $this->schedule->start($s, (bool) ($d['confirmed'] ?? false)), 'stop' => $this->schedule->stop($s), 'cancel' => $this->schedule->stop($s, 'cancelled')
        };
        $this->log($r, "stream_{$d['action']}", $s, ['title' => $s->title, 'signal' => $s->signal, 'confirmed' => (bool) ($d['confirmed'] ?? false)]);

        return response()->json(['data' => $this->stream($s->fresh())]);
    }

    public function destroyStream(Request $r, int $id): JsonResponse
    {
        $this->guard($r, 'streams');
        $s = TvStream::findOrFail($id);
        abort_if($s->status === 'live', 422, 'Encerre a transmissão antes de excluir.');
        TvImages::erase($s->cover_path);
        $this->log($r, 'stream_deleted', $s, ['title' => $s->title]);
        $s->delete();

        return response()->json(['ok' => true]);
    }
}
