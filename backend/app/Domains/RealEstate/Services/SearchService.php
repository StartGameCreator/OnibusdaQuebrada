<?php

namespace App\Domains\RealEstate\Services;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\RealEstate\Models\Property;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Busca do portal (filtros no estilo dos grandes portais de imóveis): finalidade, tipo,
 * cidade/região, bairro ou texto, faixa de preço, quartos/banheiros/vagas mínimos, área,
 * mobiliado, pet, financiamento, comodidades e recorte do mapa. Destaques primeiro na
 * ordenação "relevância". Facetas (contagens por tipo e cidade) para os filtros.
 */
class SearchService
{
    public const SORTS = ['relevance', 'price_asc', 'price_desc', 'recent', 'area_desc'];

    public function query(array $f): Builder
    {
        $q = Property::published();
        $q->when($f['purpose'] ?? null, fn ($q, $v) => $q->where('purpose', $v))
            ->when($f['types'] ?? null, fn ($q, $v) => $q->whereIn('type', (array) $v))
            ->when($f['municipality_id'] ?? null, fn ($q, $v) => $q->where('municipality_id', $v))
            ->when($f['region_id'] ?? null, fn ($q, $v) => $q->where('administrative_region_id', $v))
            ->when($f['price_min'] ?? null, fn ($q, $v) => $q->where('price_cents', '>=', (int) $v * 100))
            ->when($f['price_max'] ?? null, fn ($q, $v) => $q->where('price_cents', '<=', (int) $v * 100))
            ->when($f['area_min'] ?? null, fn ($q, $v) => $q->where('area_m2', '>=', (int) $v))
            ->when($f['area_max'] ?? null, fn ($q, $v) => $q->where('area_m2', '<=', (int) $v))
            ->when($f['bedrooms'] ?? null, fn ($q, $v) => $q->where('bedrooms', '>=', (int) $v))
            ->when($f['bathrooms'] ?? null, fn ($q, $v) => $q->where('bathrooms', '>=', (int) $v))
            ->when($f['parking'] ?? null, fn ($q, $v) => $q->where('parking', '>=', (int) $v))
            ->when(! empty($f['furnished']), fn ($q) => $q->where('furnished', true))
            ->when(! empty($f['pets']), fn ($q) => $q->where('pets', true))
            ->when(! empty($f['financing']), fn ($q) => $q->where('accepts_financing', true))
            ->when(! empty($f['with_photos']), fn ($q) => $q->whereNotNull('cover_photo_id'));
        foreach ((array) ($f['amenities'] ?? []) as $a) {
            $q->whereJsonContains('amenities', $a);
        }
        if (! empty($f['q'])) {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], trim($f['q'])).'%';
            $q->where(fn ($w) => $w->whereLikeText('title', $like)->orWhereLikeText('neighborhood', $like)->orWhereLikeText('description', $like)
                ->orWhereHas('region', fn ($r) => $r->whereLikeText('name', $like))
                ->orWhereHas('municipality', fn ($r) => $r->whereLikeText('name', $like)));
        }
        if (isset($f['bbox']) && count($f['bbox']) === 4) {
            [$s, $w, $n, $e] = array_map('floatval', $f['bbox']);
            $q->whereBetween('lat', [$s, $n])->whereBetween('lng', [$w, $e]);
        }

        return $q;
    }

    public function search(array $f, int $perPage = 24): LengthAwarePaginator
    {
        $q = $this->query($f)->with(['photos', 'municipality:id,name,uf', 'region:id,name', 'advertiser:user_id,kind']);
        match ($f['sort'] ?? 'relevance') {
            'price_asc' => $q->orderBy('price_cents'),
            'price_desc' => $q->orderByDescNullsLast('price_cents'),
            'recent' => $q->orderByDesc('published_at'),
            'area_desc' => $q->orderByRaw('area_m2 is null')->orderByDesc('area_m2'),
            default => $q->orderByRaw('case when featured_until > ? then 0 else 1 end', [now()])
                ->orderByRaw('case when cover_photo_id is null then 1 else 0 end')->orderByDesc('published_at'),
        };

        return $q->paginate(min(48, $perPage));
    }

    /** Pontos para o mapa (até 500, só com localização). */
    public function points(array $f): array
    {
        return $this->query($f)->whereNotNull('lat')->with(['photos', 'municipality:id,name,uf', 'region:id,name'])
            ->orderByDesc('published_at')->limit(500)->get()
            ->map(fn (Property $p) => ['id' => $p->id, 'url_path' => "/imovel/{$p->slug}-{$p->id}", 'price_cents' => (int) $p->price_cents, 'purpose' => $p->purpose,
                'title' => $p->title, 'bedrooms' => $p->bedrooms, 'area_m2' => $p->area_m2, 'thumb' => $p->cover()?->toApiArray()['thumb'] ?? null, 'point' => $p->mapPoint()])
            ->values()->all();
    }

    public function facets(array $f): array
    {
        $base = fn (array $without) => $this->query(array_diff_key($f, array_flip($without)));

        return [
            'types' => $base(['types'])->select('type', DB::raw('count(*) as n'))->groupBy('type')->pluck('n', 'type'),
            'municipalities' => $this->withNames($base(['municipality_id', 'region_id'])->select('municipality_id', DB::raw('count(*) as n'))->groupBy('municipality_id')->orderByDesc('n')->limit(40)->get()),
        ];
    }

    /** Números da capa (cache curto). */
    public function home(): array
    {
        return Cache::remember('imoveis:home', 120, function () {
            $with = ['photos', 'municipality:id,name,uf', 'region:id,name', 'advertiser:user_id,kind'];
            $featured = Property::published()->where('featured_until', '>', now())->with($with)->inRandomOrder()->limit(12)->get();
            $recent = fn (string $purpose) => Property::published()->where('purpose', $purpose)->whereNotNull('cover_photo_id')->with($with)->latest('published_at')->limit(12)->get();
            $cities = $this->withNames(Property::published()->select('municipality_id', DB::raw('count(*) as n'))->groupBy('municipality_id')->orderByDesc('n')->limit(12)->get());

            return [
                'featured' => $featured->map->card()->values(),
                'recent_sale' => $recent('sale')->map->card()->values(),
                'recent_rent' => $recent('rent')->map->card()->values(),
                'cities' => $cities,
                'totals' => ['sale' => Property::published()->where('purpose', 'sale')->count(), 'rent' => Property::published()->where('purpose', 'rent')->count()],
            ];
        });
    }

    private function withNames($rows): array
    {
        $names = Municipality::whereIn('id', $rows->pluck('municipality_id'))->get(['id', 'name', 'uf'])->keyBy('id');

        return $rows->map(fn ($r) => ['id' => (int) $r->municipality_id, 'name' => $names[$r->municipality_id]->name ?? '—', 'uf' => $names[$r->municipality_id]->uf ?? null, 'n' => (int) $r->n])->values()->all();
    }
}
