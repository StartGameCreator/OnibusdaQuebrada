<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Culture\Models\CultureNewsItem;
use App\Domains\Culture\Models\CultureNewsSource;
use App\Domains\Culture\Services\CultureNewsService;
use App\Domains\Culture\Support\CultureCatalog;
use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

/** Painel: fontes RSS das Notícias da cultura (só sites oficiais) e moderação dos itens. */
class CulturaNewsAdminController extends Controller
{
    public function __construct(private readonly AuditLogger $audit, private readonly CultureNewsService $news) {}

    private function access(Request $r): void
    {
        abort_unless($r->user()->hasRole(RoleSlug::Moderator, RoleSlug::CultureAdvisor, RoleSlug::NewsEditor, RoleSlug::SuperAdmin), 403);
    }

    private function words(mixed $v): array
    {
        $list = is_array($v) ? $v : preg_split('/[,\n;]+/', (string) $v);

        return array_values(array_slice(array_unique(array_filter(array_map(fn ($w) => mb_substr(trim(strip_tags((string) $w)), 0, 40), $list ?: []))), 0, 30));
    }

    /** GET /admin/cultura/news/sources */
    public function sources(Request $r): JsonResponse
    {
        $this->access($r);

        return response()->json(['data' => CultureNewsSource::with('municipality:id,name')->orderByDesc('is_active')->orderBy('name')->get()->map->adminArray()->values(),
            'meta' => ['allowed_suffixes' => $this->news->suffixes(), 'scopes' => CultureNewsSource::SCOPES, 'suggested' => config('onibus.cultura.news.suggested', []),
                'min_interval' => (int) config('onibus.cultura.news.min_interval', 30)]]);
    }

    private function data(Request $r, ?CultureNewsSource $s = null): array
    {
        $d = $r->validate([
            'name' => ['required', 'string', 'min:3', 'max:120'], 'feed_url' => ['required', 'string', 'max:500'], 'site_url' => ['nullable', 'string', 'max:500'],
            'scope' => ['required', Rule::in(array_keys(CultureNewsSource::SCOPES))], 'uf' => ['nullable', 'string', 'size:2', 'alpha', 'required_if:scope,estadual,municipal'],
            'municipality_id' => ['nullable', 'integer', 'exists:municipalities,id', 'required_if:scope,municipal'],
            'segment' => ['nullable', Rule::in(array_keys(CultureCatalog::SEGMENTS))], 'include_keywords' => ['nullable'], 'exclude_keywords' => ['nullable'],
            'fetch_every_minutes' => ['nullable', 'integer', 'min:'.(int) config('onibus.cultura.news.min_interval', 30), 'max:1440'], 'is_active' => ['nullable', 'boolean'],
        ]);
        $url = $this->news->checkUrl($d['feed_url']);
        $hash = CultureNewsService::feedHash($url);
        if (CultureNewsSource::where('feed_hash', $hash)->when($s, fn ($q) => $q->whereKeyNot($s->id))->exists()) {
            throw new TrackingException('feed_duplicate', 'Esse feed já está cadastrado.', 422);
        }
        $site = ! empty($d['site_url']) ? $this->news->checkUrl($d['site_url']) : null;

        return ['name' => trim(strip_tags($d['name'])), 'feed_url' => $url, 'feed_hash' => $hash, 'site_url' => $site, 'scope' => $d['scope'],
            'uf' => in_array($d['scope'], ['estadual', 'municipal'], true) ? strtoupper($d['uf']) : (isset($d['uf']) ? strtoupper($d['uf']) : null),
            'municipality_id' => $d['scope'] === 'municipal' ? $d['municipality_id'] : null, 'segment' => $d['segment'] ?? null,
            'include_keywords' => $this->words($d['include_keywords'] ?? []), 'exclude_keywords' => $this->words($d['exclude_keywords'] ?? []),
            'fetch_every_minutes' => $d['fetch_every_minutes'] ?? 60, 'is_active' => $d['is_active'] ?? true];
    }

    /** POST /admin/cultura/news/test — lê o feed sem gravar e mostra o que entraria. */
    public function test(Request $r): JsonResponse
    {
        $this->access($r);
        $d = $r->validate(['feed_url' => ['required', 'string', 'max:500'], 'include_keywords' => ['nullable'], 'exclude_keywords' => ['nullable']]);

        return response()->json(['data' => $this->news->preview($d['feed_url'], $this->words($d['include_keywords'] ?? []), $this->words($d['exclude_keywords'] ?? []))]);
    }

    /** POST /admin/cultura/news/sources — cadastra e já faz a primeira leitura. */
    public function store(Request $r): JsonResponse
    {
        $this->access($r);
        $s = CultureNewsSource::create([...$this->data($r), 'created_by' => $r->user()->id]);
        $this->audit->log('cultura.news_source_created', $s, ['feed_url' => $s->feed_url], $r->user()->id);
        $run = $s->is_active ? $this->news->run($s) : null;
        Cache::forget('cultura:news-sources');

        return response()->json(['data' => $s->fresh('municipality')->adminArray(), 'run' => $run], 201);
    }

    /** PUT /admin/cultura/news/sources/{source} */
    public function update(Request $r, CultureNewsSource $source): JsonResponse
    {
        $this->access($r);
        $d = $this->data($r, $source);
        $urlChanged = $d['feed_url'] !== $source->feed_url;
        $source->fill($d);
        if ($urlChanged) {
            $source->fill(['etag' => null, 'last_modified' => null, 'next_fetch_at' => null, 'status' => 'new']);
        }
        if ($source->is_active && $source->status === 'paused') {
            $source->fill(['status' => 'new', 'consecutive_failures' => 0, 'next_fetch_at' => null]);
        }
        $source->save();
        $this->audit->log('cultura.news_source_updated', $source, ['changes' => array_keys($source->getChanges())], $r->user()->id);
        Cache::forget('cultura:news-sources');

        return response()->json(['data' => $source->fresh('municipality')->adminArray()]);
    }

    /** POST /admin/cultura/news/sources/{source}/fetch — lê agora. */
    public function fetchNow(Request $r, CultureNewsSource $source): JsonResponse
    {
        $this->access($r);

        return response()->json(['run' => $this->news->run($source), 'data' => $source->fresh('municipality')->adminArray()]);
    }

    /** DELETE /admin/cultura/news/sources/{source} — apaga a fonte e as notícias dela. */
    public function destroy(Request $r, CultureNewsSource $source): Response
    {
        $this->access($r);
        $this->audit->log('cultura.news_source_deleted', $source, ['feed_url' => $source->feed_url, 'items' => $source->items()->count()], $r->user()->id);
        $source->delete();
        Cache::forget('cultura:news-sources');
        Cache::forget('cultura:home');

        return response()->noContent();
    }

    /** GET /admin/cultura/news/items?source=&status=&q= */
    public function items(Request $r): JsonResponse
    {
        $this->access($r);
        $f = $r->validate(['source' => ['nullable', 'integer'], 'status' => ['nullable', Rule::in(['visible', 'hidden'])], 'q' => ['nullable', 'string', 'max:80']]);
        $p = CultureNewsItem::with('source')->when($f['source'] ?? null, fn ($q, $v) => $q->where('culture_news_source_id', $v))
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($f['q'] ?? null, fn ($q, $v) => $q->whereLikeText('title', '%'.str_replace(['%', '_'], ['\%', '\_'], $v).'%'))
            ->orderByDesc('published_at')->paginate(40);

        return response()->json(['data' => collect($p->items())->map(fn ($i) => [...$i->card(), 'status' => $i->status, 'hidden_reason' => $i->hidden_reason, 'clicks' => $i->clicks])->values(),
            'meta' => ['total' => $p->total(), 'page' => $p->currentPage(), 'last_page' => $p->lastPage()]]);
    }

    /** POST /admin/cultura/news/items/{item}/hide  {hidden, reason} */
    public function hide(Request $r, CultureNewsItem $item): JsonResponse
    {
        $this->access($r);
        $d = $r->validate(['hidden' => ['required', 'boolean'], 'reason' => ['nullable', 'string', 'max:200']]);
        $item->fill($d['hidden'] ? ['status' => 'hidden', 'hidden_reason' => $d['reason'] ?? null, 'hidden_by' => $r->user()->id] : ['status' => 'visible', 'hidden_reason' => null, 'hidden_by' => null])->save();
        $this->audit->log($d['hidden'] ? 'cultura.news_item_hidden' : 'cultura.news_item_restored', $item, ['reason' => $d['reason'] ?? null], $r->user()->id);
        Cache::forget('cultura:home');

        return response()->json(['data' => [...$item->card(), 'status' => $item->status]]);
    }
}
