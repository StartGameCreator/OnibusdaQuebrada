<?php

namespace App\Domains\Gambiras\Services;

use App\Domains\Gambiras\Models\GambiraCategory;
use App\Domains\Gambiras\Models\GambiraListing;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Busca do Gambiras: texto, categoria, tipo de negócio, estado, preço, lugar, entrega e "só gambira". */
class GambiraSearchService
{
    public const SORTS = ['recent', 'price_asc', 'price_desc'];

    public function query(array $f): Builder
    {
        $q = GambiraListing::visible();
        if (! empty($f['category'])) {
            $q->whereHas('category', fn ($c) => $c->where('slug', $f['category']));
        }
        $q->when($f['deal'] ?? null, fn ($q, $v) => $v === 'trade' ? $q->where(fn ($w) => $w->where('deal', 'trade')->orWhere('accepts_trade', true)) : $q->where('deal', $v))
            ->when($f['condition'] ?? null, fn ($q, $v) => $q->whereIn('condition', (array) $v))
            ->when($f['price_min'] ?? null, fn ($q, $v) => $q->where('price_cents', '>=', (int) $v * 100))
            ->when($f['price_max'] ?? null, fn ($q, $v) => $q->where('price_cents', '<=', (int) $v * 100))
            ->when($f['municipality_id'] ?? null, fn ($q, $v) => $q->where('municipality_id', $v))
            ->when($f['region_id'] ?? null, fn ($q, $v) => $q->where('administrative_region_id', $v))
            ->when($f['delivery'] ?? null, fn ($q, $v) => $q->whereJsonContains('delivery', $v))
            ->when($f['seller'] ?? null, fn ($q, $v) => $q->where('user_id', $v));
        if (! empty($f['q'])) {
            foreach (array_slice(preg_split('/\s+/', trim($f['q'])), 0, 5) as $word) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $word).'%';
                $q->where(fn ($w) => $w->whereLikeText('title', $like)->orWhereLikeText('description', $like));
            }
        }

        return $q;
    }

    public function search(array $f, int $perPage = 30): LengthAwarePaginator
    {
        $q = $this->query($f)->with(['photos', 'category', 'municipality:id,name,uf', 'region:id,name']);
        match ($f['sort'] ?? 'recent') {
            'price_asc' => $q->orderByRaw('price_cents is null')->orderBy('price_cents'),
            'price_desc' => $q->orderByDescNullsLast('price_cents'),
            default => $q->orderByRaw('case when featured_until > ? then 0 else 1 end', [now()])->orderByDescNullsLast('bumped_at'),
        };

        return $q->paginate(min(60, $perPage));
    }

    public function facets(array $f): array
    {
        $rows = $this->query(array_diff_key($f, ['category' => 1]))->select('gambira_category_id', DB::raw('count(*) as n'))->groupBy('gambira_category_id')->pluck('n', 'gambira_category_id');
        $cats = GambiraCategory::whereIn('id', $rows->keys())->pluck('slug', 'id');

        return ['categories' => $rows->mapWithKeys(fn ($n, $id) => [$cats[$id] ?? $id => (int) $n])];
    }

    public function home(): array
    {
        return Cache::remember('gambiras:home', 90, function () {
            $with = ['photos', 'category', 'municipality:id,name,uf', 'region:id,name'];

            return [
                'recent' => GambiraListing::visible()->whereNotNull('cover_photo_id')->with($with)->orderByDescNullsLast('bumped_at')->limit(24)->get()->map->card()->values(),
                'trades' => GambiraListing::visible()->where(fn ($w) => $w->where('deal', 'trade')->orWhere('accepts_trade', true))->with($with)->orderByDescNullsLast('bumped_at')->limit(12)->get()->map->card()->values(),
                'donations' => GambiraListing::visible()->where('deal', 'donation')->with($with)->orderByDescNullsLast('bumped_at')->limit(12)->get()->map->card()->values(),
                'services' => GambiraListing::visible()->where('deal', 'service')->with($with)->orderByDescNullsLast('bumped_at')->limit(12)->get()->map->card()->values(),
                'total' => GambiraListing::visible()->count(),
            ];
        });
    }
}
