<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Domains\Tv\Models\TvCategory;
use App\Domains\Tv\Models\TvEpisode;
use App\Domains\Tv\Models\TvMedia;
use App\Domains\Tv\Models\TvPerson;
use App\Domains\Tv\Models\TvProgram;
use App\Domains\Tv\Models\TvStream;
use App\Domains\Tv\Services\AudienceService;
use App\Domains\Tv\Services\ProgramService;
use App\Domains\Tv\Services\TvAccess;
use App\Domains\Tv\Services\TvImages;
use App\Domains\Tv\Services\TvView;
use App\Domains\Tv\Services\UploadService;
use App\Domains\Tv\Support\TvCatalog;
use App\Domains\Tv\Support\TvSettings;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Painel da TV (ADR-103): indicadores, programas, episódios, pessoas e imagens. */
class TvAdminController extends Controller
{
    public function __construct(private readonly ProgramService $programs, private readonly AuditLogger $audit) {}

    private function guard(Request $r, string $perm = 'content'): void
    {
        abort_unless(TvAccess::can($r->user(), $perm), 403);
    }

    private function log(Request $r, string $action, $subject = null, array $ctx = []): void
    {
        $this->audit->log("tv.{$action}", $subject, $ctx, $r->user()->id);
        ProgramService::forgetCache();
    }

    /** GET /admin/tv — indicadores, permissões da pessoa e listas dos formulários. */
    public function overview(Request $r, AudienceService $audience): JsonResponse
    {
        $u = $r->user();
        $perms = TvAccess::perms($u);
        abort_if($perms === [], 403);
        $all = TvAccess::seesAll($u);
        $p = fn () => TvProgram::query()->when(! $all, fn ($q) => $q->where('created_by', $u->id));
        $video = fn () => TvEpisode::whereNotNull('media_id')->whereHas('program', fn ($q) => $q->when(! $all, fn ($x) => $x->where('created_by', $u->id)));
        $cards = ['programs' => $p()->count(), 'videos' => $video()->count(), 'published' => $p()->live()->count(), 'scheduled' => $p()->where('status', 'published')->where('publish_at', '>', now())->count(),
            'drafts' => $p()->whereIn('status', ['draft', 'rejected'])->count(), 'review' => $p()->where('status', 'review')->count(), 'categories' => TvCategory::where('active', true)->count(), 'live' => TvStream::onAir()->count()];
        $top = null;
        if (in_array('stats', $perms, true)) {
            $rep = $audience->report(30);
            $cards['views_30d'] = $rep['totals']['views'];
            $top = array_slice($rep['programs']->all(), 0, 10);
        }

        return response()->json(['data' => ['perms' => $perms, 'sees_all' => $all, 'cards' => $cards, 'top' => $top, 'require_approval' => TvSettings::get('require_approval'), 'media_hosts' => TvSettings::get('media_hosts'), 'upload' => app(UploadService::class)->allowed($u) ? ['types' => UploadService::TYPES, 'max_gb' => TvSettings::get('upload_max_gb')] : null, 'timezone' => TvSettings::tz(), 'today' => TvSettings::today(),
            'lists' => ['status' => TvCatalog::STATUS, 'stream_status' => TvCatalog::STREAM_STATUS, 'ratings' => TvCatalog::RATINGS, 'rights' => TvCatalog::RIGHTS, 'icons' => TvCatalog::ICONS, 'blocks' => TvCatalog::BLOCKS, 'reasons' => TvCatalog::REPORT_REASONS,
                'channels' => TvCategory::with(['children' => fn ($q) => $q->orderBy('position')])->whereNull('parent_id')->orderBy('position')->get()->map(fn ($c) => $c->only('id', 'name', 'slug', 'active') + ['children' => $c->children->map(fn ($x) => $x->only('id', 'name', 'slug', 'active'))])]]]);
    }

    // ------------------------------------------------------------------ programas

    private function row(Request $r, TvProgram $p): array
    {
        $u = $r->user();
        $scheduled = $p->status === 'published' && $p->publish_at?->isFuture();

        return $p->only('id', 'slug', 'title', 'subtitle', 'kind', 'rating', 'status', 'featured', 'review_note', 'category_id', 'subcategory_id') + ['status_label' => $scheduled ? 'Agendado' : TvCatalog::STATUS[$p->status], 'scheduled' => $scheduled, 'publish_at' => TvSettings::toLocal($p->publish_at),
            'category' => $p->category?->name, 'subcategory' => $p->subcategory?->name, 'cover' => TvImages::url($p->cover_path) ?? TvView::episodeImage($p->episodes->first(fn ($e) => $e->media || $e->cover_path)), 'author' => $p->creator?->name, 'mine' => $p->created_by === $u->id,
            'videos' => $p->episodes->whereNotNull('media_id')->count(), 'episodes_review' => $p->kind === 'series' ? $p->episodes->where('status', 'review')->count() : 0, 'suggested_at' => TvSettings::toLocal($p->suggested_at), 'can_publish' => TvAccess::canPublishThis($u, $p)];
    }

    public function index(Request $r): JsonResponse
    {
        abort_unless(TvAccess::can($r->user(), 'content') || TvAccess::can($r->user(), 'schedule'), 403);
        $f = $r->validate(['q' => ['nullable', 'string', 'max:80'], 'status' => ['nullable', Rule::in([...array_keys(TvCatalog::STATUS), 'scheduled', 'featured'])], 'category_id' => ['nullable', 'integer']]);
        $u = $r->user();
        $like = '%'.addcslashes(trim($f['q'] ?? ''), '%_').'%';
        $s = $f['status'] ?? null;
        $q = TvProgram::with('category:id,name', 'subcategory:id,name', 'creator.roles', 'episodes.media:id,provider,ref')->when(! TvAccess::seesAll($u), fn ($x) => $x->where('created_by', $u->id))
            ->when(! empty($f['q']), fn ($x) => $x->where(fn ($w) => $w->whereLikeText('title', $like)->orWhereLikeText('subtitle', $like)))
            ->when($f['category_id'] ?? null, fn ($x, $c) => $x->where(fn ($w) => $w->where('category_id', $c)->orWhere('subcategory_id', $c)))
            ->when($s, fn ($x) => match ($s) {
                'scheduled' => $x->where('status', 'published')->where('publish_at', '>', now()), 'featured' => $x->where('featured', true),
                // "Aguardando aprovação" inclui a série no ar com episódio novo esperando
                'review' => $x->where(fn ($w) => $w->where('status', 'review')->orWhereHas('episodes', fn ($e) => $e->where('status', 'review'))), default => $x->where('status', $s)
            });
        $s === 'featured' ? $q->orderBy('position')->orderByDesc('id') : $q->orderByRaw("CASE status WHEN 'review' THEN 0 ELSE 1 END")->orderByDesc('id');
        $p = $q->paginate(30);

        return response()->json(['data' => collect($p->items())->map(fn ($x) => $this->row($r, $x)), 'meta' => ['total' => $p->total(), 'page' => $p->currentPage(), 'last' => $p->lastPage()]]);
    }

    private function media(?TvMedia $m): array
    {
        return ['video_url' => $m ? ($m->provider === 'youtube' ? "https://www.youtube.com/watch?v={$m->ref}" : $m->ref) : '', 'provider' => $m?->provider, 'duration' => $m?->duration_seconds, 'owner_name' => $m?->owner_name, 'rights' => $m?->rights, 'origin' => $m?->origin, 'rights_note' => $m?->rights_note, 'rights_until' => $m?->rights_until?->format('Y-m-d')];
    }

    private function full(Request $r, TvProgram $p): array
    {
        $p->load('category', 'subcategory', 'creator.roles', 'people', 'episodes.media', 'episodes.season', 'episodes.program');
        $eps = $p->episodes->sortBy([['position', 'asc'], ['id', 'asc']])->values();
        $ids = fn (string $role) => $p->people->filter(fn ($x) => $x->pivot->role === $role)->pluck('id')->values();
        $can = TvAccess::canPublishThis($r->user(), $p);

        return $this->row($r, $p) + ['description' => $p->description, 'sponsor_name' => $p->sponsor_name, 'suggestion_note' => $p->suggestion_note, 'hosts' => $ids('host'), 'guests' => $ids('guest'), 'cover_own' => (bool) $p->cover_path, 'banner' => TvImages::url($p->banner_path),
            'missing' => $this->programs->missing($p), 'video' => $this->media($p->kind === 'single' ? $eps->first()?->media : null), 'locked' => in_array($p->status, ['published', 'unpublished'], true) && ! $can, 'site_url' => TvView::site("/programa/{$p->slug}"),
            'episodes' => $p->kind === 'series' ? $eps->map(fn ($e) => $e->only('id', 'slug', 'title', 'description', 'number', 'status') + $this->media($e->media) + ['season' => $e->season?->number, 'status_label' => $e->status === 'published' && $e->publish_at?->isFuture() ? 'Agendado' : TvCatalog::STATUS[$e->status],
                'publish_at' => TvSettings::toLocal($e->publish_at), 'cover' => TvView::episodeImage($e), 'cover_own' => (bool) $e->cover_path, 'missing' => $this->programs->missingEpisode($e)]) : []];
    }

    public function show(Request $r, int $id): JsonResponse
    {
        abort_unless(TvAccess::can($r->user(), 'content') || TvAccess::can($r->user(), 'schedule'), 403);

        return response()->json(['data' => $this->full($r, $this->programs->find($r->user(), $id))]);
    }

    private static function videoRules(): array
    {
        return ['video_url' => ['nullable', 'string', 'max:600'], 'duration' => ['nullable', 'string', 'max:10'], 'owner_name' => ['nullable', 'string', 'max:160'], 'rights' => ['nullable', Rule::in(array_keys(TvCatalog::RIGHTS))],
            'origin' => ['nullable', 'string', 'max:200'], 'rights_note' => ['nullable', 'string', 'max:500'], 'rights_until' => ['nullable', 'date_format:Y-m-d']];
    }

    public function save(Request $r, ?int $id = null): JsonResponse
    {
        $this->guard($r);
        $d = $r->validate(['title' => ['required', 'string', 'min:2', 'max:120'], 'subtitle' => ['nullable', 'string', 'max:160'], 'description' => ['nullable', 'string', 'max:5000'], 'category_id' => ['required', 'integer'], 'subcategory_id' => ['nullable', 'integer'],
            'kind' => ['required', 'in:single,series'], 'rating' => ['required', Rule::in(array_map(strval(...), array_keys(TvCatalog::RATINGS)))], 'hosts' => ['nullable', 'array', 'max:20'], 'hosts.*' => ['integer'], 'guests' => ['nullable', 'array', 'max:60'], 'guests.*' => ['integer'],
            'featured' => ['nullable', 'boolean'], 'sponsor_name' => ['nullable', 'string', 'max:120'], 'publish_at' => ['nullable', 'date_format:Y-m-d\TH:i'], 'suggested_at' => ['nullable', 'date_format:Y-m-d\TH:i'], 'suggestion_note' => ['nullable', 'string', 'max:300']] + self::videoRules());
        $p = $id ? $this->programs->find($r->user(), $id) : null;
        $p && $this->programs->assertEditable($r->user(), $p);
        $p = $this->programs->save($r->user(), $p, $d);
        // No ar, o programa não pode perder o que a publicação exige
        if ($p->status === 'published' && ($missing = $this->programs->missing($p->fresh()))) {
            $p->update(['status' => 'unpublished']);
            $this->log($r, 'program_unpublished_incomplete', $p, ['missing' => $missing]);
        }
        $this->log($r, $id ? 'program_updated' : 'program_created', $p, ['title' => $p->title]);

        return response()->json(['data' => $this->full($r, $p->fresh())], $id ? 200 : 201);
    }

    public function act(Request $r, int $id): JsonResponse
    {
        $this->guard($r);
        $d = $r->validate(['action' => ['required', 'in:submit,publish,unpublish,reject'], 'note' => ['nullable', 'required_if:action,reject', 'string', 'max:400'], 'publish_at' => ['nullable', 'date_format:Y-m-d\TH:i']], ['note.required_if' => 'Escreva o que precisa mudar.']);
        $p = $this->programs->act($r->user(), $this->programs->find($r->user(), $id), $d['action'], $d['note'] ?? null, $d['publish_at'] ?? null);
        $this->log($r, "program_{$d['action']}", $p, array_filter(['title' => $p->title, 'note' => $d['note'] ?? null, 'publish_at' => $d['publish_at'] ?? null]));

        return response()->json(['data' => $this->full($r, $p->fresh())]);
    }

    public function duplicate(Request $r, int $id): JsonResponse
    {
        $this->guard($r);
        $n = $this->programs->duplicate($r->user(), $this->programs->find($r->user(), $id));
        $this->log($r, 'program_duplicated', $n, ['from' => $id]);

        return response()->json(['data' => $this->full($r, $n->fresh())], 201);
    }

    public function destroy(Request $r, int $id): JsonResponse
    {
        $this->guard($r);
        $p = $this->programs->find($r->user(), $id);
        $this->programs->delete($r->user(), $p);
        $this->log($r, 'program_deleted', $p, ['title' => $p->title]);

        return response()->json(['ok' => true]);
    }

    /** PUT /admin/tv/programas/ordem — ordem dos programas em destaque. */
    public function order(Request $r): JsonResponse
    {
        abort_unless(TvAccess::can($r->user(), 'content') && TvAccess::seesAll($r->user()), 403);
        foreach ($r->validate(['ids' => ['required', 'array', 'max:200'], 'ids.*' => ['integer']])['ids'] as $i => $id) {
            TvProgram::whereKey($id)->update(['position' => $i + 1]);
        }
        $this->log($r, 'programs_ordered');

        return response()->json(['ok' => true]);
    }

    // ------------------------------------------------------------------ episódios

    private function episode(TvProgram $p, int $id): TvEpisode
    {
        return TvEpisode::with('program', 'media')->where('program_id', $p->id)->find($id) ?? throw new TrackingException('not_found', 'Episódio não encontrado.', 404);
    }

    public function saveEpisode(Request $r, int $id, ?int $episode = null): JsonResponse
    {
        $this->guard($r);
        $d = $r->validate(['title' => ['required', 'string', 'min:2', 'max:120'], 'description' => ['nullable', 'string', 'max:3000'], 'season' => ['nullable', 'integer', 'between:1,200'], 'number' => ['nullable', 'integer', 'between:0,9999']] + self::videoRules());
        $p = $this->programs->find($r->user(), $id);
        $e = $this->programs->saveEpisode($r->user(), $p, $episode ? $this->episode($p, $episode) : null, $d);
        if ($e->status === 'published' && $this->programs->missingEpisode($this->episode($p, $e->id))) {
            $e->update(['status' => 'unpublished']);
        }
        $this->log($r, $episode ? 'episode_updated' : 'episode_created', $e, ['program_id' => $p->id, 'title' => $e->title]);

        return response()->json(['data' => $this->full($r, $p->fresh()), 'meta' => ['episode_id' => $e->id]], $episode ? 200 : 201);
    }

    public function actEpisode(Request $r, int $id, int $episode): JsonResponse
    {
        $this->guard($r);
        $d = $r->validate(['action' => ['required', 'in:submit,publish,unpublish,reject'], 'publish_at' => ['nullable', 'date_format:Y-m-d\TH:i']]);
        $p = $this->programs->find($r->user(), $id);
        $e = $this->episode($p, $episode);
        $this->programs->actEpisode($r->user(), $p, $e, $d['action'], $d['publish_at'] ?? null);
        $this->log($r, "episode_{$d['action']}", $e, ['program_id' => $p->id, 'title' => $e->title]);

        return response()->json(['data' => $this->full($r, $p->fresh())]);
    }

    public function destroyEpisode(Request $r, int $id, int $episode): JsonResponse
    {
        $this->guard($r);
        $p = $this->programs->find($r->user(), $id);
        $e = $this->episode($p, $episode);
        $this->programs->deleteEpisode($r->user(), $p, $e);
        $this->log($r, 'episode_deleted', $e, ['program_id' => $p->id, 'title' => $e->title]);

        return response()->json(['data' => $this->full($r, $p->fresh())]);
    }

    public function orderEpisodes(Request $r, int $id): JsonResponse
    {
        $this->guard($r);
        $ids = $r->validate(['ids' => ['required', 'array', 'max:500'], 'ids.*' => ['integer']])['ids'];
        $p = $this->programs->find($r->user(), $id);
        $this->programs->assertEditable($r->user(), $p);
        foreach ($ids as $i => $e) {
            TvEpisode::where('program_id', $p->id)->whereKey($e)->update(['position' => $i + 1]);
        }
        $this->log($r, 'episodes_ordered', $p);

        return response()->json(['data' => $this->full($r, $p->fresh())]);
    }

    // ------------------------------------------------------------------ pessoas

    public function people(Request $r): JsonResponse
    {
        $this->guard($r);
        $n = DB::table('tv_program_people')->selectRaw('person_id, count(distinct program_id) as n')->groupBy('person_id')->pluck('n', 'person_id');

        return response()->json(['data' => TvPerson::orderBy('name')->get()->map(fn ($x) => $x->only('id', 'name', 'bio') + ['photo' => TvImages::url($x->photo_path), 'programs' => (int) ($n[$x->id] ?? 0)])]);
    }

    /** O colaborador cadastra gente nova; mudar quem já aparece em programas é da equipe. */
    public function savePerson(Request $r, ?int $id = null): JsonResponse
    {
        $this->guard($r);
        abort_if($id && ! TvAccess::seesAll($r->user()), 403);
        $d = $r->validate(['name' => ['required', 'string', 'min:2', 'max:100'], 'bio' => ['nullable', 'string', 'max:600']]);
        $x = $id ? TvPerson::findOrFail($id) : new TvPerson;
        $x->fill(['name' => TvCatalog::clean($d['name'], 100), 'bio' => TvCatalog::clean($d['bio'] ?? null, 600)])->save();
        $this->log($r, 'person_saved', $x, ['name' => $x->name]);

        return response()->json(['data' => $x->only('id', 'name', 'bio')], $id ? 200 : 201);
    }

    public function destroyPerson(Request $r, int $id): JsonResponse
    {
        abort_unless(TvAccess::can($r->user(), 'content') && TvAccess::seesAll($r->user()), 403);
        $x = TvPerson::findOrFail($id);
        $n = DB::table('tv_program_people')->where('person_id', $id)->distinct()->count('program_id');
        abort_if($n > 0, 409, "Esta pessoa está em {$n} programa(s). Tire dos programas antes de excluir.");
        TvImages::erase($x->photo_path);
        $x->delete();
        $this->log($r, 'person_deleted', $x, ['name' => $x->name]);

        return response()->json(['ok' => true]);
    }

    // ------------------------------------------------------------------ imagens

    /** POST e DELETE /admin/tv/imagens/{type}/{id} */
    public function image(Request $r, TvImages $images, string $type, int $id): JsonResponse
    {
        $u = $r->user();
        [$model, $col] = TvImages::TYPES[$type];
        if (in_array($type, ['canal', 'banner'], true)) {
            $this->guard($r, 'layout');
        } elseif ($type === 'transmissao') {
            $this->guard($r, 'streams');
        } else {
            $this->guard($r);
        }
        $m = $model::findOrFail($id);
        if ($type === 'pessoa') {
            abort_unless(TvAccess::seesAll($u) || ! $m->photo_path, 403);
        } elseif ($type === 'episodio') {
            $p = $this->programs->find($u, $m->program_id);
            abort_if(in_array($m->status, ['published', 'unpublished'], true) && ! TvAccess::canPublishThis($u, $p), 403, 'Este episódio já foi aprovado.');
        } elseif ($m instanceof TvProgram) {
            $this->programs->assertEditable($u, $this->programs->find($u, $id));
        }
        if ($r->isMethod('POST')) {
            $r->validate(['photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240']], ['photo.max' => 'Envie uma imagem de até 10 MB.', 'photo.mimes' => 'Envie JPG, PNG ou WebP.']);
            $images->put($type, $m, $r->file('photo'));
        } else {
            $images->put($type, $m, null);
        }
        $this->log($r, $r->isMethod('POST') ? 'image_saved' : 'image_removed', $m, ['type' => $type]);

        return response()->json(['data' => ['url' => TvImages::url($m->{$col})]]);
    }
}
