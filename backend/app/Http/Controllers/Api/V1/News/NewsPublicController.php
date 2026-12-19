<?php

namespace App\Http\Controllers\Api\V1\News;

use App\Domains\News\Models\NewsArticle;
use App\Domains\News\Models\NewsCategory;
use App\Domains\News\Services\VideoEmbed;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * API pública dos portais da redação: noticias.daquebrada.app.br e politica.daquebrada.app.br (ADR-057).
 * Todas as rotas aceitam ?portal=noticias|politica (padrão: noticias). Só matérias publicadas.
 */
class NewsPublicController extends Controller
{
    private const SITES = [
        'noticias' => ['name' => 'Notícias da Quebrada', 'tagline' => 'Notícias da Quebrada — DF e Entorno', 'url' => 'news_frontend_url', 'desc' => 'Notícias do DF e Entorno contadas a partir das quebradas: mobilidade, cidade, trabalho, cultura e esporte.'],
        'politica' => ['name' => 'Política da Quebrada', 'tagline' => 'Política da Quebrada — da câmara da sua cidade ao Congresso', 'url' => 'politica_frontend_url', 'desc' => 'Política explicada a partir das quebradas: câmaras, prefeituras, estados, Congresso e eleições, com filtro por estado e cidade.'],
    ];

    private string $portal = 'noticias';

    public function __construct(Request $request)
    {
        $p = (string) $request->query('portal', 'noticias');
        $this->portal = in_array($p, NewsArticle::PORTALS, true) ? $p : 'noticias';
    }

    private function site(): string
    {
        return rtrim((string) config('onibus.'.self::SITES[$this->portal]['url']), '/');
    }

    private function base()
    {
        return NewsArticle::public()->portal($this->portal)->with(['category', 'municipality:id,name,uf']);
    }

    /** GET /api/v1/news/categories?portal= */
    public function categories(): JsonResponse
    {
        return response()->json(['data' => NewsCategory::where('is_active', true)->where('portal', $this->portal)->orderBy('sort')->get(['slug', 'name', 'description', 'color'])]);
    }

    /**
     * GET /api/v1/news/places?portal=&uf= — onde há matérias (últimos 365 dias): por UF, ou por município
     * dentro da UF. Alimenta os filtros do IBGE (estado → cidade) com contagem.
     */
    public function places(Request $request): JsonResponse
    {
        $uf = strtoupper((string) $request->query('uf', ''));
        $since = now()->subDays(365);
        $key = "news:places:{$this->portal}:".($uf ?: 'br');
        $data = Cache::remember($key, 300, function () use ($uf, $since) {
            $q = NewsArticle::public()->portal($this->portal)->where('published_at', '>=', $since);
            if (! preg_match('/^[A-Z]{2}$/', $uf)) {
                return ['states' => $q->whereNotNull('state_uf')->selectRaw('state_uf AS uf, COUNT(*) AS total')->groupBy('state_uf')->orderByDesc('total')->get(),
                    'national' => (clone $q)->where('geo_scope', 'nacional')->count()];
            }

            return ['uf' => $uf, 'state_total' => (clone $q)->where('state_uf', $uf)->count(),
                'municipalities' => $q->where('state_uf', $uf)->whereNotNull('municipality_id')->join('municipalities', 'municipalities.id', '=', 'news_articles.municipality_id')
                    ->selectRaw('municipalities.id, municipalities.name, COUNT(*) AS total')->groupBy('municipalities.id', 'municipalities.name')->orderByDesc('total')->limit(60)->get()];
        });

        return response()->json(['data' => $data]);
    }

    /** GET /api/v1/news/home?portal= — plantão, destaques, últimas e um bloco por editoria */
    public function home(): JsonResponse
    {
        $data = Cache::remember('news:home:'.$this->portal, 60, function () {
            $breaking = $this->base()->where('is_breaking', true)->latest('published_at')->limit(3)->get();
            // Carrossel: destaques na ordem definida pelo editor; completa com as mais recentes que têm imagem
            $carousel = $this->base()->where('is_featured', true)
                ->orderByRaw('CASE WHEN carousel_order IS NULL THEN 1 ELSE 0 END')->orderBy('carousel_order')->latest('published_at')
                ->limit(8)->get()->filter(fn (NewsArticle $a) => $a->displayImageUrl())->values();
            if ($carousel->count() < 3) {
                $carousel = $carousel->concat($this->base()->whereNotIn('id', $carousel->pluck('id'))->latest('published_at')->limit(20)->get()
                    ->filter(fn (NewsArticle $a) => $a->displayImageUrl())->take(5 - $carousel->count()))->values();
            }
            $videos = $this->base()->where('format', 'video')->latest('published_at')->limit(8)->get();
            $featured = $this->base()->where('is_featured', true)->latest('published_at')->limit(5)->get();
            $skip = $featured->pluck('id');
            $latest = $this->base()->whereNotIn('id', $skip)->latest('published_at')->limit(12)->get();
            $sections = NewsCategory::where('is_active', true)->where('portal', $this->portal)->orderBy('sort')->get()->map(fn (NewsCategory $c) => [
                'category' => $c->only(['slug', 'name', 'color']),
                'articles' => $this->base()->where('news_category_id', $c->id)->latest('published_at')->limit(4)->get()->map->toCardArray(),
            ])->filter(fn ($s) => count($s['articles']) > 0)->values();

            $since = now()->subDays(2)->toDateString();
            $ids = DB::table('news_article_views')->where('day', '>=', $since)
                ->whereIn('news_article_id', NewsArticle::public()->portal($this->portal)->where('published_at', '>=', now()->subDays(30))->select('id'))
                ->groupBy('news_article_id')->orderByRaw('SUM(total) DESC')->limit(5)->pluck('news_article_id')->all();
            $mostRead = $this->base()->whereIn('id', $ids)->get()
                ->sortBy(fn (NewsArticle $a) => array_search($a->id, $ids, true))->values();

            return [
                'carousel' => $carousel->map->toCardArray(),
                'videos' => $videos->map->toCardArray(),
                'breaking' => $breaking->map->toCardArray(),
                // Destaques no estilo "manchete + chamadas relacionadas" (mesma editoria, sem repetir)
                'featured' => $featured->map(fn (NewsArticle $a) => [
                    ...$a->toCardArray(),
                    'related' => $a->news_category_id ? $this->base()->where('news_category_id', $a->news_category_id)
                        ->whereNotIn('id', $skip)->where('published_at', '>=', now()->subDays(10))
                        ->latest('published_at')->limit(2)->get()->map->only(['slug', 'title'])->values() : [],
                ]),
                'latest' => $latest->map->toCardArray(),
                'sections' => $sections,
                'most_read' => $mostRead->map->toCardArray(),
            ];
        });

        return response()->json(['data' => $data]);
    }

    /** GET /api/v1/news/articles?portal=&category=&uf=&municipality_id=&scope=&tag=&q=&page= */
    public function index(Request $request): JsonResponse
    {
        $f = $request->validate([
            'category' => ['nullable', 'alpha_dash', 'max:60'],
            'municipality_id' => ['nullable', 'integer'],
            'uf' => ['nullable', 'string', 'size:2'],
            'scope' => ['nullable', Rule::in(array_keys(NewsArticle::SCOPES))],
            'tag' => ['nullable', 'string', 'max:40'],
            'q' => ['nullable', 'string', 'max:80'],
            'format' => ['nullable', Rule::in(['article', 'video'])],
        ]);
        $page = $this->base()
            ->when($f['category'] ?? null, fn ($q, $slug) => $q->whereHas('category', fn ($c) => $c->where('slug', $slug)))
            ->when($f['municipality_id'] ?? null, fn ($q, $m) => $q->where('municipality_id', $m))
            ->when(($f['uf'] ?? null) && empty($f['municipality_id']), fn ($q) => $q->where('state_uf', strtoupper($f['uf'])))
            ->when($f['scope'] ?? null, fn ($q, $s) => $q->where('geo_scope', $s))
            ->when($f['format'] ?? null, fn ($q, $fmt) => $q->where('format', $fmt))
            ->when($f['tag'] ?? null, fn ($q, $t) => $q->whereJsonContains('tags', mb_strtolower($t)))
            ->when($f['q'] ?? null, function ($q, $term) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
                $q->where(fn ($w) => $w->whereLikeText('title', $like)->orWhereLikeText('subtitle', $like)->orWhereLikeText('body', $like));
            })
            ->latest('published_at')->paginate(12);

        return response()->json([
            'data' => collect($page->items())->map->toCardArray(),
            'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** GET /api/v1/news/articles/{slug} — com relacionadas */
    public function show(string $slug): JsonResponse
    {
        $a = $this->base()->with('author:id,name')->where('slug', $slug)->first();
        abort_unless($a, 404, 'Matéria não encontrada.');
        $related = $this->base()->where('id', '!=', $a->id)->where('news_category_id', $a->news_category_id)->latest('published_at')->limit(4)->get();

        return response()->json(['data' => [...$a->toPublicArray(), 'related' => $related->map->toCardArray()]]);
    }

    /** POST /api/v1/news/articles/{slug}/view — contagem diária agregada, 1 por IP a cada 6 h */
    public function view(Request $request, string $slug): JsonResponse
    {
        $id = NewsArticle::public()->where('slug', $slug)->value('id');
        abort_unless($id, 404);
        if (Cache::add('news:view:'.$id.':'.sha1((string) $request->ip()), 1, 21600)) {
            DB::table('news_article_views')->upsert(
                [['news_article_id' => $id, 'day' => now()->toDateString(), 'total' => 1]],
                ['news_article_id', 'day'], ['total' => DB::raw('news_article_views.total + 1')],
            );
        }

        return response()->json(['ok' => true]);
    }

    /** GET /api/v1/news/feed.xml — RSS 2.0 das últimas 30 matérias */
    public function feed(): Response
    {
        $site = $this->site();
        $items = $this->base()->with('author:id,name')->latest('published_at')->limit(30)->get();
        $e = fn (?string $s) => htmlspecialchars((string) $s, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<rss version="2.0"><channel>'
            .'<title>'.$e(self::SITES[$this->portal]['name']).'</title><link>'.$e($site).'</link><language>pt-BR</language>'
            .'<description>'.$e(self::SITES[$this->portal]['desc']).'</description>';
        foreach ($items as $a) {
            $url = $site.'/materia/'.$a->slug;
            $xml .= '<item><title>'.$e($a->title).'</title><link>'.$e($url).'</link><guid isPermaLink="true">'.$e($url).'</guid>'
                .'<pubDate>'.$a->published_at->toRfc2822String().'</pubDate>'
                .'<category>'.$e($a->category?->name).'</category>'
                .'<description>'.$e($a->subtitle ?? mb_substr(strip_tags($a->body), 0, 240)).'</description></item>';
        }
        $xml .= '</channel></rss>';

        return response($xml, 200, ['Content-Type' => 'application/rss+xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=300']);
    }

    /**
     * GET /api/v1/news/og/{slug} — página mínima com metadados Open Graph e X/Twitter para
     * prévias no WhatsApp e redes sociais (o Nginx do portal encaminha só robôs de prévia).
     * Mesmo bloco, na mesma ordem, do index.html dos três sites, mais as tags de artigo.
     */
    public function og(string $slug): Response
    {
        $site = $this->site();
        $a = $this->base()->with('author:id,name')->where('slug', $slug)->first();
        if (! $a) {
            return $this->ogPage(['title' => self::SITES[$this->portal]['tagline'], 'url' => $site.'/', 'type' => 'website'], 404);
        }
        $cover = $this->coverMeta($a);
        if (! $cover && $a->video_provider === 'youtube') {
            // Miniatura do YouTube (hqdefault: 480×360)
            $cover = ['url' => VideoEmbed::thumbnailUrl('youtube', $a->video_ref), 'type' => 'image/jpeg', 'width' => 480, 'height' => 360];
        }

        return $this->ogPage([
            'type' => 'article',
            'title' => $a->title,
            'page_title' => $a->title.' | '.self::SITES[$this->portal]['name'],
            'description' => $a->subtitle ?: mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags($a->body))), 0, 200),
            'url' => $site.'/materia/'.$a->slug,
            'image' => $cover['url'] ?? null,
            'image_type' => $cover['type'] ?? null,
            'image_width' => $cover['width'] ?? null,
            'image_height' => $cover['height'] ?? null,
            'image_alt' => $a->cover_caption ?: $a->title,
            'video' => $a->video_provider === 'youtube' ? VideoEmbed::embedUrl('youtube', $a->video_ref) : null,
            'article' => [
                'published_time' => $a->published_at?->toIso8601String(),
                'modified_time' => $a->updated_at?->toIso8601String(),
                'section' => $a->category?->name,
                'tags' => $a->tags ?? [],
                'author' => $a->byline ?: ($a->author?->name ?? 'Redação'),
            ],
        ]);
    }

    /** GET /api/v1/news/og/editoria/{slug} — prévia das páginas de editoria. */
    public function ogCategory(string $slug): Response
    {
        $site = $this->site();
        $c = NewsCategory::where('slug', $slug)->where('portal', $this->portal)->where('is_active', true)->first();

        return $this->ogPage([
            'type' => 'website',
            'title' => $c ? $c->name.' | '.self::SITES[$this->portal]['name'] : self::SITES[$this->portal]['tagline'],
            'description' => $c?->description,
            'url' => $site.($c ? '/editoria/'.$c->slug : '/'),
        ], $c ? 200 : 404);
    }

    /** Dimensões e tipo da capa (disco local); em armazenamento externo, só a URL. */
    private function coverMeta(NewsArticle $a): array
    {
        if (! $a->cover_path) {
            return [];
        }
        $meta = ['url' => $a->coverUrl()];
        try {
            $disk = Storage::disk('public');
            if (method_exists($disk, 'path') && is_file($path = $disk->path($a->cover_path)) && ($info = @getimagesize($path))) {
                $meta += ['width' => $info[0], 'height' => $info[1], 'type' => $info['mime'] ?? null];
            }
        } catch (\Throwable) {
            // sem dimensões: as redes medem a imagem sozinhas
        }

        return $meta;
    }

    /**
     * Monta a página. Sem imagem própria, usa a imagem padrão do portal (1200×630), igual à do index.html.
     *
     * @param  array{type: string, title: string, page_title?: string, description?: ?string, url: string, image?: ?string, image_type?: ?string, image_width?: ?int, image_height?: ?int, image_alt?: ?string, article?: array}  $m
     */
    private function ogPage(array $m, int $status = 200): Response
    {
        $site = $this->site();
        $e = fn (?string $v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $desc = ($m['description'] ?? '') ?: self::SITES[$this->portal]['desc'];
        if (empty($m['image'])) {
            $m['image'] = $site.'/og-image.png';
            $m['image_type'] = 'image/png';
            $m['image_width'] = 1200;
            $m['image_height'] = 630;
            $m['image_alt'] = self::SITES[$this->portal]['tagline'];
        }
        $alt = $m['image_alt'] ?? $m['title'];

        $tags = [
            ['name', 'description', $desc],
            ['property', 'og:locale', 'pt_BR'],
            ['property', 'og:type', $m['type']],
            ['property', 'og:site_name', self::SITES[$this->portal]['name']],
            ['property', 'og:title', $m['title']],
            ['property', 'og:description', $desc],
            ['property', 'og:url', $m['url']],
            ['property', 'og:image', $m['image']],
            ['property', 'og:image:type', $m['image_type'] ?? null],
            ['property', 'og:image:width', isset($m['image_width']) ? (string) $m['image_width'] : null],
            ['property', 'og:image:height', isset($m['image_height']) ? (string) $m['image_height'] : null],
            ['property', 'og:image:alt', $alt],
            ['name', 'twitter:card', 'summary_large_image'],
            ['name', 'twitter:title', $m['title']],
            ['name', 'twitter:description', $desc],
            ['name', 'twitter:image', $m['image']],
            ['name', 'twitter:image:alt', $alt],
        ];
        if (! empty($m['video'])) {
            // Player incorporável (YouTube) para redes que tocam o vídeo na própria prévia
            array_push($tags,
                ['property', 'og:video', $m['video']],
                ['property', 'og:video:secure_url', $m['video']],
                ['property', 'og:video:type', 'text/html'],
                ['property', 'og:video:width', '1280'],
                ['property', 'og:video:height', '720'],
            );
        }
        if (! empty($m['article'])) {
            $ar = $m['article'];
            $tags[] = ['property', 'article:published_time', $ar['published_time'] ?? null];
            $tags[] = ['property', 'article:modified_time', $ar['modified_time'] ?? null];
            $tags[] = ['property', 'article:section', $ar['section'] ?? null];
            foreach ($ar['tags'] ?? [] as $t) {
                $tags[] = ['property', 'article:tag', $t];
            }
            $tags[] = ['name', 'author', $ar['author'] ?? null];
        }

        $head = '';
        foreach ($tags as [$attr, $key, $value]) {
            if ($value !== null && $value !== '') {
                $head .= '<meta '.$attr.'="'.$e($key).'" content="'.$e($value).'">';
            }
        }
        $title = $m['page_title'] ?? $m['title'];
        $html = '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><title>'.$e($title).'</title>'
            .'<link rel="canonical" href="'.$e($m['url']).'">'.$head
            .'<meta http-equiv="refresh" content="0;url='.$e($m['url']).'"></head>'
            .'<body><a href="'.$e($m['url']).'">'.$e($title).'</a></body></html>';

        return response($html, $status, ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'public, max-age=300']);
    }
}
