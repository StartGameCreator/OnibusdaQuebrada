<?php

namespace App\Http\Controllers\Api\V1\Cursos;

use App\Domains\Learning\Models\Course;
use App\Domains\Learning\Models\CourseLesson;
use App\Domains\Learning\Services\CourseService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Cursos da Quebrada — público (lista, curso, progresso de quem está logado). */
class CoursesController extends Controller
{
    public function __construct(private readonly CourseService $courses) {}

    /** GET /cursos?q=&area=&level=&page= */
    public function index(Request $r): JsonResponse
    {
        $f = $r->validate(['q' => ['nullable', 'string', 'max:80'], 'area' => ['nullable', 'string', 'max:80'], 'level' => ['nullable', Rule::in(array_keys(Course::LEVELS))], 'page' => ['nullable', 'integer', 'min:1', 'max:100']]);
        $q = Course::published()->with('lessons')
            ->when($f['area'] ?? null, fn ($q, $a) => $q->where('area_slug', $a))
            ->when($f['level'] ?? null, fn ($q, $l) => $q->where('level', $l))
            ->when($f['q'] ?? null, function ($q, $t) {
                $like = '%'.addcslashes($t, '%_\\').'%';
                $q->where(fn ($w) => $w->whereLikeText('title', $like)->orWhereLikeText('subtitle', $like)->orWhereLikeText('instructor', $like)
                    ->orWhereHas('lessons', fn ($l) => $l->whereLikeText('title', $like)));
            })
            ->orderByDesc('featured')->orderBy('sort')->orderByDesc('published_at');
        $page = $q->paginate(24, ['*'], 'page', (int) ($f['page'] ?? 1));
        $uid = $r->user('sanctum')?->id;
        $progress = $this->courses->progressMap($uid, collect($page->items())->pluck('id')->all());

        // Continuar assistindo (logado)
        $continue = [];
        if ($uid && (int) ($f['page'] ?? 1) === 1) {
            $ids = DB::table('course_progress')->where('user_id', $uid)->selectRaw('course_id, MAX(completed_at) AS last')->groupBy('course_id')->orderByDesc('last')->limit(6)->pluck('course_id')->all();
            $mine = Course::published()->with('lessons')->whereIn('id', $ids)->get()->sortBy(fn ($c) => array_search($c->id, $ids))->values();
            $pm = $this->courses->progressMap($uid, $ids);
            $continue = $mine->map(fn ($c) => $this->courses->card($c, $pm))->filter(fn ($c) => $c['my_percent'] < 100)->values();
        }

        return response()->json([
            'data' => collect($page->items())->map(fn ($c) => $this->courses->card($c, $progress))->values(),
            'continue' => $continue,
            'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'levels' => Course::LEVELS,
                'areas' => Course::published()->whereNotNull('area_slug')->distinct()->pluck('area_slug')],
        ]);
    }

    /** GET /cursos/{slug} */
    public function show(Request $r, string $slug): JsonResponse
    {
        $c = Course::published()->with('lessons')->where('slug', $slug)->firstOrFail();
        if (Cache::add("courses:view:{$c->id}:".sha1((string) $r->ip()), 1, 86400)) {
            $c->increment('views');
        }
        $uid = $r->user('sanctum')?->id;
        $done = $uid ? DB::table('course_progress')->where('user_id', $uid)->where('course_id', $c->id)->pluck('course_lesson_id')->all() : null;

        return response()->json(['data' => $this->courses->card($c, $uid ? [$c->id => count($done)] : null) + [
            'description' => $c->description,
            'lessons' => $c->lessons->map->full()->values(),
            'my_done_ids' => $done,
            'related' => Course::published()->with('lessons')->where('id', '!=', $c->id)->when($c->area_slug, fn ($q) => $q->where('area_slug', $c->area_slug))
                ->orderByDesc('featured')->latest('published_at')->limit(4)->get()->map(fn ($x) => $this->courses->card($x))->values(),
        ]]);
    }

    /** POST /cursos/aulas/{id}/progresso {done} — marcar aula como assistida. */
    public function progress(Request $r, int $id): JsonResponse
    {
        $l = CourseLesson::whereHas('course', fn ($q) => $q->published())->findOrFail($id);

        return response()->json(['data' => $this->courses->markLesson($r->user()->id, $l, (bool) $r->validate(['done' => ['required', 'boolean']])['done'])]);
    }

    /** GET /cursos/meus — todos os cursos que comecei (em andamento e concluídos). */
    public function mine(Request $r): JsonResponse
    {
        $uid = $r->user()->id;
        $ids = DB::table('course_progress')->where('user_id', $uid)->selectRaw('course_id, MAX(completed_at) AS last')->groupBy('course_id')->orderByDesc('last')->limit(200)->pluck('course_id')->all();
        $pm = $this->courses->progressMap($uid, $ids);
        $list = Course::published()->with('lessons')->whereIn('id', $ids)->get()->sortBy(fn ($c) => array_search($c->id, $ids))->values();

        return response()->json(['data' => $list->map(fn ($c) => $this->courses->card($c, $pm))->values()]);
    }

    /**
     * GET /cursos/og/{slug} — página só com as metatags Open Graph, servida pelo Nginx aos robôs de
     * WhatsApp/Facebook quando alguém compartilha cursos.daquebrada.app.br/curso/{slug}.
     */
    public function og(string $slug): Response
    {
        $site = rtrim((string) config('onibus.cursos_frontend_url'), '/');
        $e = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $c = Course::published()->with('lessons')->where('slug', $slug)->first();
        $card = $c ? $this->courses->card($c) : null;
        $img = $card['thumbnail_url'] ?? null;
        [$imgUrl, $w, $h, $type] = $img ? [$img, 480, 360, 'image/jpeg'] : [$site.'/og-image.png', 1200, 630, 'image/png'];
        $title = $c ? Str::limit("{$c->title} · Curso gratuito", 70) : 'Cursos da Quebrada';
        $desc = $c ? Str::limit(trim(($c->subtitle ? rtrim($c->subtitle, '. ').'. ' : '')."{$card['lessons_count']} aulas em vídeo".($card['minutes'] ? ', '.intdiv($card['minutes'], 60).'h'.str_pad((string) ($card['minutes'] % 60), 2, '0', STR_PAD_LEFT) : '').($c->instructor ? ", com {$c->instructor}" : '').'. Grátis.'), 155)
            : 'Cursos gratuitos em vídeo para aprender uma profissão ou melhorar a sua.';
        $url = $c ? "{$site}/curso/{$c->slug}" : $site;
        $tags = ['og:locale' => 'pt_BR', 'og:site_name' => 'Cursos da Quebrada', 'og:type' => 'website', 'og:title' => $title, 'og:description' => $desc, 'og:url' => $url,
            'og:image' => $imgUrl, 'og:image:secure_url' => $imgUrl, 'og:image:type' => $type, 'og:image:width' => $w, 'og:image:height' => $h, 'og:image:alt' => $title];
        $meta = collect($tags)->map(fn ($v, $k) => "<meta property=\"{$e($k)}\" content=\"{$e($v)}\">")->implode("\n")
            ."\n<meta name=\"twitter:card\" content=\"summary_large_image\">\n<meta name=\"twitter:image\" content=\"{$e($imgUrl)}\">";
        $html = "<!doctype html><html lang=\"pt-BR\"><head><meta charset=\"utf-8\"><title>{$e($title)}</title><meta name=\"description\" content=\"{$e($desc)}\"><link rel=\"canonical\" href=\"{$e($url)}\">\n{$meta}\n</head><body><h1>{$e($title)}</h1><p>{$e($desc)}</p><a href=\"{$e($url)}\">Abrir</a></body></html>";

        return response($html, $c ? 200 : 404)->header('Content-Type', 'text/html; charset=utf-8')->header('Cache-Control', 'public, max-age=600');
    }
}
