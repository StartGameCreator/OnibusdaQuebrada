<?php

namespace App\Domains\Carangos\Services;

use App\Domains\Carangos\Models\CarAdvertiser;
use App\Domains\Carangos\Models\CarBrand;
use App\Domains\Carangos\Models\CarListing;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Busca no estilo dos grandes portais de veículos: marca, modelo, ano, preço, km, câmbio, combustível, carroceria, cor e lugar. */
class CarSearchService
{
    public const SORTS = ['relevance', 'recent', 'price_asc', 'price_desc', 'km_asc', 'year_desc'];

    public const WITH = ['photos', 'brand:id,name,slug', 'municipality:id,name,uf', 'region:id,name', 'advertiser'];

    public function query(array $f): Builder
    {
        $q = CarListing::published();
        if (! empty($f['brand'])) {
            $q->whereHas('brand', fn ($b) => $b->where('slug', $f['brand']));
        }
        $q->when($f['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($f['condition'] ?? null, fn ($q, $v) => $q->where('condition', $v))
            ->when($f['model'] ?? null, function ($q, $v) {
                // Palavra inteira: "Gol" acha "Gol" e "Gol G5", nunca "Golf"
                $like = str_replace(['%', '_'], ['\%', '\_'], $v);
                $q->where(fn ($w) => $w->whereLikeText('model', $like)->orWhereLikeText('model', $like.' %'));
            })
            ->when($f['year_min'] ?? null, fn ($q, $v) => $q->where('year_model', '>=', (int) $v))
            ->when($f['year_max'] ?? null, fn ($q, $v) => $q->where('year_model', '<=', (int) $v))
            ->when($f['price_min'] ?? null, fn ($q, $v) => $q->where('price_cents', '>=', (int) $v * 100))
            ->when($f['price_max'] ?? null, fn ($q, $v) => $q->where('price_cents', '<=', (int) $v * 100))
            ->when($f['km_max'] ?? null, fn ($q, $v) => $q->where('km', '<=', (int) $v))
            ->when($f['fuel'] ?? null, fn ($q, $v) => $q->whereIn('fuel', (array) $v))
            ->when($f['transmission'] ?? null, fn ($q, $v) => $q->whereIn('transmission', (array) $v))
            ->when($f['body'] ?? null, fn ($q, $v) => $q->whereIn('body', (array) $v))
            ->when($f['color'] ?? null, fn ($q, $v) => $q->whereIn('color', (array) $v))
            ->when($f['municipality_id'] ?? null, fn ($q, $v) => $q->where('municipality_id', $v))
            ->when($f['region_id'] ?? null, fn ($q, $v) => $q->where('administrative_region_id', $v))
            ->when($f['trade'] ?? null, fn ($q) => $q->where('accepts_trade', true))
            ->when($f['financing'] ?? null, fn ($q) => $q->where('accepts_financing', true))
            ->when($f['seller'] ?? null, fn ($q, $v) => $q->where('user_id', $v));
        if (! empty($f['dealer'])) {
            $ids = CarAdvertiser::where('kind', 'dealer')->whereNotNull('cnpj_verified_at')->pluck('user_id');
            $f['dealer'] === 'yes' ? $q->whereIn('user_id', $ids) : $q->whereNotIn('user_id', $ids);
        }
        if (! empty($f['feature'])) {
            foreach ((array) $f['feature'] as $feat) {
                $q->whereJsonContains('features', $feat);
            }
        }
        if (! empty($f['q'])) {
            foreach (array_slice(preg_split('/\s+/', trim($f['q'])), 0, 5) as $word) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $word).'%';
                $q->where(fn ($w) => $w->whereLikeText('title', $like)->orWhereLikeText('version', $like));
            }
        }

        return $q;
    }

    public function search(array $f, int $perPage = 24): LengthAwarePaginator
    {
        $q = $this->query($f)->with(self::WITH);
        match ($f['sort'] ?? 'relevance') {
            'price_asc' => $q->orderBy('price_cents'),
            'price_desc' => $q->orderByDescNullsLast('price_cents'),
            'km_asc' => $q->orderBy('km'),
            'year_desc' => $q->orderByDesc('year_model')->orderBy('km'),
            'recent' => $q->orderByDesc('published_at'),
            default => $q->orderByRaw('case when featured_until > ? then 0 else 1 end', [now()])->orderByDesc('published_at'),
        };

        return $q->paginate(min(60, $perPage));
    }

    /** Contagens para os filtros (marca e tipo), sem joins. */
    public function facets(array $f): array
    {
        $brands = $this->query(array_diff_key($f, ['brand' => 1, 'model' => 1]))->select('car_brand_id', DB::raw('count(*) as n'))->groupBy('car_brand_id')->pluck('n', 'car_brand_id');
        $slugs = CarBrand::whereIn('id', $brands->keys())->pluck('slug', 'id');
        $types = $this->query(array_diff_key($f, ['type' => 1]))->select('type', DB::raw('count(*) as n'))->groupBy('type')->pluck('n', 'type');

        return ['brands' => $brands->mapWithKeys(fn ($n, $id) => [$slugs[$id] ?? $id => (int) $n]), 'types' => $types->map(fn ($n) => (int) $n)];
    }

    /** Modelos já anunciados de uma marca (autocomplete da busca, vindo do próprio portal). */
    public function models(string $brandSlug, ?string $type): array
    {
        return Cache::remember("carangos:models:{$brandSlug}:{$type}", 600, fn () => CarListing::published()
            ->whereHas('brand', fn ($b) => $b->where('slug', $brandSlug))->when($type, fn ($q) => $q->where('type', $type))
            ->select('model', DB::raw('count(*) as n'))->groupBy('model')->orderByDesc('n')->limit(60)->pluck('n', 'model')->all());
    }

    /**
     * Lista para escolher o modelo: os da FIPE mais os já anunciados que ela não tem, com o número de anúncios.
     *
     * @param  list<array{name: string}>  $catalog
     * @return list<array{name: string, total: int}>
     */
    public function modelOptions(array $catalog, string $brandSlug, ?string $type): array
    {
        $key = fn ($s) => mb_strtolower(Str::ascii((string) $s));
        $listed = $this->models($brandSlug, $type);
        // O mesmo critério do filtro "model" da busca
        $fits = fn ($model, string $name) => $key($model) === $key($name) || str_starts_with($key($model), $key($name).' ');
        $names = array_column($catalog, 'name');
        foreach (array_keys($listed) as $model) {
            if (! array_filter($names, fn ($n) => $fits($model, $n))) {
                $names[] = (string) $model;
            }
        }
        $out = [];
        foreach ($names as $n) {
            $out[$key($n)] ??= ['name' => $n, 'total' => array_sum(array_filter($listed, fn ($m) => $fits($m, $n), ARRAY_FILTER_USE_KEY))];
        }
        usort($out, fn ($a, $b) => strnatcasecmp($key($a['name']), $key($b['name'])));

        return $out;
    }

    public function home(): array
    {
        return Cache::remember('carangos:home', 90, function () {
            $base = fn () => CarListing::published()->whereNotNull('cover_photo_id')->with(self::WITH);
            $dealers = CarAdvertiser::where('kind', 'dealer')->whereNotNull('cnpj_verified_at')->whereNull('suspended_at')->with('municipality:id,name')->get();
            $stock = CarListing::published()->whereIn('user_id', $dealers->pluck('user_id'))->select('user_id', DB::raw('count(*) as n'))->groupBy('user_id')->pluck('n', 'user_id');

            return [
                'featured' => $base()->where('featured_until', '>', now())->inRandomOrder()->limit(12)->get()->map->card()->values(),
                'recent' => $base()->where('type', 'car')->latest('published_at')->limit(12)->get()->map->card()->values(),
                'motorcycles' => $base()->where('type', 'motorcycle')->latest('published_at')->limit(12)->get()->map->card()->values(),
                'cheap' => $base()->where('type', 'car')->orderBy('price_cents')->limit(12)->get()->map->card()->values(),
                'dealers' => $dealers->map(fn ($d) => [...$d->publicCard(), 'stock' => (int) ($stock[$d->user_id] ?? 0)])->filter(fn ($d) => $d['stock'] > 0)->sortByDesc('stock')->take(8)->values(),
                'brand_counts' => CarListing::published()->select('car_brand_id', DB::raw('count(*) as n'))->groupBy('car_brand_id')->pluck('n', 'car_brand_id'),
                'total' => CarListing::published()->count(),
            ];
        });
    }
}
