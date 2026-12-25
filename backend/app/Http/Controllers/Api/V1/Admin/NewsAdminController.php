<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\News\Models\NewsArticle;
use App\Domains\News\Models\NewsCategory;
use App\Domains\News\Models\NewsTip;
use App\Domains\News\Services\NewsWorkflow;
use App\Domains\News\Services\VideoEmbed;
use App\Http\Controllers\Controller;
use App\Support\Og\OgCoverImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Redação: matérias, editorias, imagens e pautas recebidas. */
class NewsAdminController extends Controller
{
    public function __construct(private readonly NewsWorkflow $flow, private readonly AuditLogger $audit) {}

    private function writer(Request $request): void
    {
        abort_unless(NewsWorkflow::canWrite($request->user()), 403);
    }

    private function editor(Request $request): void
    {
        abort_unless(NewsWorkflow::canPublish($request->user()), 403);
    }

    private function present(NewsArticle $a): array
    {
        return [
            ...$a->only(['id', 'slug', 'portal', 'state_uf', 'geo_scope', 'title', 'subtitle', 'body', 'status', 'news_category_id', 'municipality_id', 'byline',
                'cover_caption', 'cover_credit', 'is_featured', 'is_breaking', 'is_sponsored', 'source_name', 'source_url',
                'tags', 'correction_note', 'review_note', 'format', 'video_is_live', 'carousel_order', 'ai_assisted']),
            'cover_url' => $a->coverUrl(),
            'video' => $a->videoArray(),
            'author' => $a->author?->only(['id', 'name']),
            'published_at' => $a->published_at?->toIso8601ZuluString(),
            'updated_at' => $a->updated_at?->toIso8601ZuluString(),
            'views' => (int) DB::table('news_article_views')->where('news_article_id', $a->id)->sum('total'),
        ];
    }

    /** GET /api/v1/admin/news/articles?status=&mine=1&q= */
    public function index(Request $request): JsonResponse
    {
        $this->writer($request);
        $user = $request->user();
        $rows = NewsArticle::with(['category:id,name,color', 'author:id,name'])
            // Repórter vê as próprias matérias e as publicadas; editor vê todas
            ->when(! NewsWorkflow::canPublish($user), fn ($q) => $q->where(fn ($w) => $w->where('author_id', $user->id)->orWhere('status', 'published')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', (string) $request->input('status')))
            ->when($request->boolean('mine'), fn ($q) => $q->where('author_id', $user->id))
            ->when(in_array($request->input('portal'), NewsArticle::PORTALS, true), fn ($q) => $q->where('portal', $request->input('portal')))
            ->when($request->filled('q'), fn ($q) => $q->whereLikeText('title', '%'.str_replace(['%', '_'], ['\%', '\_'], (string) $request->input('q')).'%'))
            ->orderByRaw("CASE status WHEN 'review' THEN 0 WHEN 'draft' THEN 1 WHEN 'scheduled' THEN 2 ELSE 3 END")
            ->latest('updated_at')->limit(200)->get();

        return response()->json([
            'data' => $rows->map(fn (NewsArticle $a) => [
                ...$a->only(['id', 'slug', 'portal', 'state_uf', 'title', 'status', 'is_featured', 'is_breaking']),
                'category' => $a->category?->only(['name', 'color']),
                'author' => $a->author?->name,
                'published_at' => $a->published_at?->toIso8601ZuluString(),
                'updated_at' => $a->updated_at?->toIso8601ZuluString(),
            ]),
            'can_publish' => NewsWorkflow::canPublish($user),
        ]);
    }

    public function show(Request $request, NewsArticle $article): JsonResponse
    {
        $this->writer($request);
        abort_unless(NewsWorkflow::canPublish($request->user()) || $article->author_id === $request->user()->id || $article->status === 'published', 403);

        return response()->json(['data' => $this->present($article->load('author:id,name'))]);
    }

    private function validated(Request $request, bool $creating): array
    {
        return $request->validate([
            'title' => [$creating ? 'required' : 'sometimes', 'string', 'min:10', 'max:160'],
            'subtitle' => ['nullable', 'string', 'max:300'],
            // Matéria em vídeo pode ter só uma descrição curta
            'body' => $request->input('format') === 'video'
                ? ['nullable', 'string', 'max:60000']
                : [$creating ? 'required' : 'sometimes', 'string', 'min:50', 'max:60000'],
            'news_category_id' => [$creating ? 'required' : 'sometimes', 'integer', 'exists:news_categories,id'],
            'municipality_id' => ['nullable', 'integer', 'exists:municipalities,id'],
            'state_uf' => ['nullable', 'string', 'size:2', 'exists:states,uf'],
            'geo_scope' => ['nullable', Rule::in(array_keys(NewsArticle::SCOPES))],
            'byline' => ['nullable', 'string', 'max:120'],
            'cover_caption' => ['nullable', 'string', 'max:200'],
            'cover_credit' => ['nullable', 'string', 'max:120'],
            'is_featured' => ['sometimes', 'boolean'],
            'is_breaking' => ['sometimes', 'boolean'],
            'is_sponsored' => ['sometimes', 'boolean'],
            'source_name' => ['nullable', 'string', 'max:120'],
            'source_url' => ['nullable', 'url', 'starts_with:https://,http://', 'max:500'],
            'tags' => ['nullable', 'array', 'max:10'],
            'tags.*' => ['string', 'max:40'],
            'correction_note' => ['nullable', 'string', 'max:1000'],
            'format' => ['sometimes', Rule::in(['article', 'video'])],
            // Link do YouTube/Facebook ou o código <iframe> copiado deles
            'video' => ['nullable', 'string', 'max:2000'],
            'video_is_live' => ['sometimes', 'boolean'],
            'carousel_order' => ['nullable', 'integer', 'between:1,99'],
            'ai_assisted' => ['sometimes', 'boolean'],
        ]);
    }

    /** Troca o campo "video" (link ou iframe) por provedor + referência validados. */
    private function withVideo(array $data): array
    {
        if (array_key_exists('body', $data) && $data['body'] === null) {
            $data['body'] = '';
        }
        if (! array_key_exists('video', $data)) {
            return $data;
        }
        $raw = $data['video'];
        unset($data['video']);
        if ($raw === null || trim($raw) === '') {
            return [...$data, 'video_provider' => null, 'video_ref' => null];
        }
        $v = VideoEmbed::parse($raw);
        if (! $v) {
            throw ValidationException::withMessages(['video' => 'Link de vídeo não reconhecido. Use um link do YouTube (youtube.com ou youtu.be) ou do Facebook (vídeo de página, /watch, /reel), ou cole o código <iframe> deles.']);
        }

        return [...$data, 'video_provider' => $v['provider'], 'video_ref' => $v['ref']];
    }

    public function store(Request $request): JsonResponse
    {
        $this->writer($request);
        $data = $this->validated($request, true);
        $data['body'] ??= ''; // matéria em vídeo pode vir sem texto
        $a = $this->flow->create($request->user(), $this->withVideo($data));

        return response()->json(['data' => $this->present($a->load('author:id,name'))], 201);
    }

    public function update(Request $request, NewsArticle $article): JsonResponse
    {
        $this->writer($request);
        $a = $this->flow->update($request->user(), $article, $this->withVideo($this->validated($request, false)));

        return response()->json(['data' => $this->present($a->load('author:id,name'))]);
    }

    /** POST .../articles/{article}/submit — repórter envia para revisão */
    public function submit(Request $request, NewsArticle $article): JsonResponse
    {
        $this->writer($request);

        return response()->json(['data' => $this->present($this->flow->submit($request->user(), $article))]);
    }

    /** POST .../articles/{article}/publish {at?} — publica agora ou agenda */
    public function publish(Request $request, NewsArticle $article): JsonResponse
    {
        $this->editor($request);
        $at = $request->validate(['at' => ['nullable', 'date']])['at'] ?? null;

        return response()->json(['data' => $this->present($this->flow->publish($request->user(), $article, $at ? Carbon::parse($at) : null))]);
    }

    /** POST .../articles/{article}/unpublish {to: draft|archived, note?} */
    public function unpublish(Request $request, NewsArticle $article): JsonResponse
    {
        $this->editor($request);
        $data = $request->validate(['to' => ['required', Rule::in(['draft', 'archived'])], 'note' => ['nullable', 'string', 'max:500']]);

        return response()->json(['data' => $this->present($this->flow->unpublish($request->user(), $article, $data['to'], $data['note'] ?? null))]);
    }

    public function destroy(Request $request, NewsArticle $article): Response
    {
        $this->editor($request);
        abort_if($article->status === 'published', 422, 'Arquive a matéria antes de excluir: links já compartilhados apontam para ela.');
        $article->delete();
        $this->audit->log('news.article.deleted', $article);

        return response()->noContent();
    }

    /** POST .../articles/{article}/cover (multipart: image) */
    public function cover(Request $request, NewsArticle $article): JsonResponse
    {
        $this->writer($request);
        $this->flow->assertCanEdit($request->user(), $article);
        $file = $request->validate(['image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:min_width=600,max_width=6000,max_height=6000']])['image'];
        $old = $article->cover_path;
        $article->update(['cover_path' => $file->store('news/covers', 'public')]);
        if ($old) {
            Storage::disk('public')->delete($old);
            OgCoverImage::forget('public', $old, NewsArticle::OG_COVER_FOLDER);
        }

        return response()->json(['data' => ['cover_url' => $article->coverUrl()]]);
    }

    /** POST /api/v1/admin/news/images (multipart: image) — imagem para o corpo, devolve a URL pública */
    public function image(Request $request): JsonResponse
    {
        $this->writer($request);
        $file = $request->validate(['image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:max_width=6000,max_height=6000']])['image'];

        return response()->json(['data' => ['url' => Storage::disk('public')->url($file->store('news/images', 'public'))]], 201);
    }

    // ── Editorias ────────────────────────────────────────────────────────────

    public function categories(Request $request): JsonResponse
    {
        $this->writer($request);

        return response()->json(['data' => NewsCategory::orderBy('portal')->orderBy('sort')->get(), 'portals' => ['noticias' => 'Notícias da Quebrada', 'politica' => 'Política da Quebrada']]);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        return $this->persistCategory($request, new NewsCategory);
    }

    public function updateCategory(Request $request, NewsCategory $category): JsonResponse
    {
        return $this->persistCategory($request, $category);
    }

    private function persistCategory(Request $request, NewsCategory $c): JsonResponse
    {
        $this->editor($request);
        $c->fill($request->validate([
            'slug' => ['required', 'alpha_dash', 'max:60', Rule::unique('news_categories', 'slug')->ignore($c->id)],
            'portal' => [$c->exists ? 'sometimes' : 'required', Rule::in(NewsArticle::PORTALS)],
            'name' => ['required', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:255'],
            'color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'sort' => ['nullable', 'integer', 'between:0,1000'],
            'is_active' => ['sometimes', 'boolean'],
        ]))->save();
        // Matérias seguem o portal da editoria
        if ($c->wasChanged('portal')) {
            NewsArticle::where('news_category_id', $c->id)->update(['portal' => $c->portal]);
        }
        NewsWorkflow::forgetHome();
        $this->audit->log('news.category.saved', $c);

        return response()->json(['data' => $c], $c->wasRecentlyCreated ? 201 : 200);
    }

    // ── Pautas de leitores ──────────────────────────────────────────────────

    public function tips(Request $request): JsonResponse
    {
        abort_unless(NewsWorkflow::isNewsroom($request->user()), 403);
        $rows = NewsTip::with(['user:id,name,email', 'municipality:id,name'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', (string) $request->input('status')))
            ->latest()->limit(200)->get();

        return response()->json(['data' => $rows->map(fn (NewsTip $t) => [
            ...$t->only(['id', 'portal', 'title', 'body', 'location', 'status', 'contact_allowed', 'news_article_id']),
            'municipality' => $t->municipality?->name,
            // E-mail do leitor só aparece se ele autorizou contato
            'reader' => ['name' => $t->user?->name, 'email' => $t->contact_allowed ? $t->user?->email : null],
            'created_at' => $t->created_at?->toIso8601ZuluString(),
        ])]);
    }

    public function updateTip(Request $request, NewsTip $tip): JsonResponse
    {
        abort_unless(NewsWorkflow::isNewsroom($request->user()), 403);
        $data = $request->validate(['status' => ['required', Rule::in(NewsTip::STATUSES)], 'news_article_id' => ['nullable', 'integer', 'exists:news_articles,id']]);
        $tip->update([...$data, 'handled_by' => $request->user()->id]);

        return response()->json(['data' => $tip]);
    }
}
