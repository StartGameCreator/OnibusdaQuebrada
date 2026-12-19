<?php

namespace App\Domains\Marcenaria\Services;

use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Marcenaria\Support\McCatalog;
use Illuminate\Database\Eloquent\Builder;

/**
 * Busca de profissionais (seção 5): cidade (IBGE, inclusive cidades atendidas além da sede), bairro, distância,
 * especialidade, tipo, preço "a partir de", nota e disponibilidade. Destaques pagos aparecem primeiro e marcados.
 */
class MarketplaceSearch
{
    public function search(array $f, int $page = 1, int $per = 18): array
    {
        $q = Workshop::query()->public()->with(['municipality', 'specialties', 'logo', 'cover']);
        if (! empty($f['q'])) {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($f['q'])).'%';
            $q->where(fn (Builder $w) => $w->whereLikeText('trade_name', $like)->orWhereLikeText('tagline', $like)->orWhereLikeText('about', $like));
        }
        if (! empty($f['municipality_id'])) {
            $id = (int) $f['municipality_id'];
            $q->where(fn (Builder $w) => $w->where('municipality_id', $id)->orWhereJsonContains('service_municipalities', $id));
        } elseif (! empty($f['uf'])) {
            $q->whereHas('municipality', fn ($m) => $m->where('uf', strtoupper($f['uf'])));
        }
        if (! empty($f['neighborhood'])) {
            $q->whereLikeText('neighborhood', '%'.str_replace(['%', '_'], ['\\%', '\\_'], trim($f['neighborhood'])).'%');
        }
        if (! empty($f['specialty'])) {
            $q->whereHas('specialties', fn ($s) => $s->whereIn('slug', (array) $f['specialty']));
        }
        if (! empty($f['kind']) && isset(McCatalog::WORKSHOP_KINDS[$f['kind']])) {
            $q->where('kind', $f['kind']);
        }
        if (! empty($f['min_rating'])) {
            $q->where('rating_avg', '>=', (float) $f['min_rating']);
        }
        if (! empty($f['max_price_cents'])) {
            $q->whereNotNull('price_from_cents')->where('price_from_cents', '<=', (int) $f['max_price_cents']);
        }
        if (! empty($f['available'])) {
            $q->where('accepting_orders', true)->where(fn ($w) => $w->whereNull('next_available_on')->orWhere('next_available_on', '<=', now()->addDays(30)->toDateString()));
        }
        $near = isset($f['lat'], $f['lng']) ? [(float) $f['lat'], (float) $f['lng']] : null;
        $radius = min(200, max(1, (int) ($f['radius_km'] ?? 30)));
        if ($near) {
            $dLat = $radius / 111.0;
            $dLng = $radius / (111.0 * max(0.2, cos(deg2rad($near[0]))));
            $q->whereBetween('lat', [$near[0] - $dLat, $near[0] + $dLat])->whereBetween('lng', [$near[1] - $dLng, $near[1] + $dLng]);
        }
        $sort = $f['sort'] ?? ($near ? 'distance' : 'relevance');
        $q->orderByRaw('CASE WHEN featured_until IS NOT NULL AND featured_until > ? THEN 0 ELSE 1 END', [now()]);
        match ($sort) {
            'rating' => $q->orderByDesc('rating_avg')->orderByDesc('rating_count'),
            'price' => $q->orderByRaw('price_from_cents IS NULL')->orderBy('price_from_cents'),
            'recent' => $q->orderByDesc('id'),
            default => $q->orderByDesc('contracts_count')->orderByDesc('rating_avg')->orderByDesc('id'),
        };

        if ($near) {
            // Distância exata calculada aqui (bounding box já filtrou no banco); limita a 600 candidatos
            $all = $q->limit(600)->get()->map(fn ($w) => [$w, $w->lat !== null ? McCatalog::km($near[0], $near[1], $w->lat, $w->lng) : null])
                ->filter(fn ($p) => $p[1] !== null && $p[1] <= $radius);
            if ($sort === 'distance') {
                $all = $all->sortBy(fn ($p) => [$p[0]->featured() ? 0 : 1, $p[1]]);
            }
            $total = $all->count();
            $items = $all->slice(($page - 1) * $per, $per)->map(fn ($p) => $p[0]->card($p[1]))->values();

            return ['data' => $items, 'meta' => ['page' => $page, 'last' => max(1, (int) ceil($total / $per)), 'total' => $total]];
        }
        $p = $q->paginate($per, ['*'], 'page', $page);

        return ['data' => collect($p->items())->map(fn ($w) => $w->card())->values(), 'meta' => ['page' => $p->currentPage(), 'last' => $p->lastPage(), 'total' => $p->total()]];
    }
}
