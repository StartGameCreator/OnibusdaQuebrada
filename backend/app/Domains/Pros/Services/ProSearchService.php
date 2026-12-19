<?php

namespace App\Domains\Pros\Services;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Pros\Models\ProCategory;
use App\Domains\Pros\Models\ProPlan;
use App\Domains\Pros\Models\ProProfile;
use App\Domains\Pros\Models\ProSetting;
use App\Domains\Pros\Models\ProSponsorship;
use App\Domains\Pros\Support\ProCatalog;
use App\Domains\Pros\Support\ProGeo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Busca de profissionais. Ordem "relevância": avaliação ponderada pelo número de avaliações,
 * documento conferido, serviços concluídos, perfil completo e plano com destaque. Destaques pagos
 * aparecem no topo, no máximo pro_settings.sponsored_slots, sempre marcados como "Patrocinado".
 * Serviço regulamentado (com conselho) só lista quem tem o registro conferido.
 */
class ProSearchService
{
    public const WITH = ['avatar', 'mainCategory', 'municipality:id,name,uf', 'region:id,name', 'licenses', 'plan'];

    /** IDs da categoria e, se for área, de todos os serviços dela. */
    public function categoryIds(?ProCategory $c): array
    {
        if (! $c) {
            return [];
        }

        return $c->parent_id ? [$c->id] : ProCategory::where('parent_id', $c->id)->pluck('id')->push($c->id)->all();
    }

    private function nearby(int $municipalityId, int $km): Collection
    {
        $m = Municipality::find($municipalityId, ['id', 'center_lat', 'center_lng']);
        if (! $m || $m->center_lat === null) {
            return collect([$municipalityId => 0.0]);
        }
        $deg = $km / 111;

        return Municipality::whereBetween('center_lat', [$m->center_lat - $deg, $m->center_lat + $deg])->whereBetween('center_lng', [$m->center_lng - $deg * 1.2, $m->center_lng + $deg * 1.2])
            ->get(['id', 'center_lat', 'center_lng'])->mapWithKeys(fn ($x) => [$x->id => ProCatalog::km((float) $m->center_lat, (float) $m->center_lng, (float) $x->center_lat, (float) $x->center_lng)])
            ->filter(fn ($d) => $d <= $km)->put($municipalityId, 0.0);
    }

    public function base(array $f): Builder
    {
        $cat = ! empty($f['category']) ? ProCategory::with('parent')->where('slug', $f['category'])->first() : null;
        $ids = $this->categoryIds($cat);
        $council = $cat?->council;
        $q = ProProfile::where('pro_profiles.status', 'active')->whereHas('user', fn ($u) => $u->where('status', 'active'))
            ->when($ids, fn ($q) => $q->whereHas('categories', fn ($c) => $c->whereIn('pro_categories.id', $ids)))
            ->when($council, fn ($q) => $q->whereHas('licenses', fn ($l) => $l->where('council', $council)->where('status', 'verified')))
            ->when(! empty($f['region_id']), fn ($q) => $q->where('pro_profiles.administrative_region_id', $f['region_id']))
            ->when(! empty($f['uf']) && empty($f['municipality_id']), fn ($q) => $q->whereHas('municipality', fn ($m) => $m->where('uf', strtoupper($f['uf']))))
            ->when(! empty($f['verified']), fn ($q) => $q->where('pro_profiles.document_status', 'verified'))
            ->when(! empty($f['min_rating']), fn ($q) => $q->where('rating_avg', '>=', (float) $f['min_rating'])->where('rating_count', '>', 0))
            ->when(! empty($f['has_prices']), fn ($q) => $q->whereHas('services', fn ($s) => $s->where('is_active', true)))
            ->when(! empty($f['bookable']), fn ($q) => $q->whereHas('services', fn ($s) => $s->where('is_active', true)->where('bookable', true)))
            ->when(! empty($f['remote']), fn ($q) => $q->where('serves_remote', true))
            ->when(! empty($f['available']), fn ($q) => $q->where('pro_profiles.is_available', true)->where('pro_profiles.live_at', '>', now()->subMinutes((int) config('onibus.pros.available_stale_minutes'))))
            ->when(! empty($f['q']), function ($q) use ($f) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], trim($f['q'])).'%';
                $q->where(fn ($w) => $w->whereLikeText('pro_profiles.name', $like)->orWhereLikeText('pro_profiles.headline', $like)
                    ->orWhereHas('categories', fn ($c) => $c->whereLikeText('name', $like))->orWhereHas('services', fn ($s) => $s->where('is_active', true)->whereLikeText('title', $like)));
            });
        if (! empty($f['municipality_id'])) {
            // Quem mora perto e atende até lá (raio do profissional), ou quem atende online quando pedido
            $near = $this->nearby((int) $f['municipality_id'], (int) config('onibus.pros.max_radius_km'));
            $q->where(fn ($w) => $w->whereIn('pro_profiles.municipality_id', $near->keys())->when(! empty($f['remote']), fn ($r) => $r->orWhere('serves_remote', true)));
        }

        // "Perto de mim": ponto do aparelho de quem busca (3 casas), só quem atende até ali (raio de cada um)
        if (isset($f['lat'], $f['lng'])) {
            $lat = round((float) $f['lat'], 3);
            $lng = round((float) $f['lng'], 3);
            $max = (int) config('onibus.pros.max_radius_km');
            $cos = cos(deg2rad($lat));
            $q->leftJoin('municipalities as pm', 'pm.id', '=', 'pro_profiles.municipality_id')->select('pro_profiles.*')
                ->whereRaw('COALESCE(pro_profiles.live_lat, pro_profiles.lat, pm.center_lat) IS NOT NULL')
                ->whereRaw('COALESCE(pro_profiles.live_lat, pro_profiles.lat, pm.center_lat) BETWEEN ? AND ?', [$lat - $max / 111, $lat + $max / 111])
                ->whereRaw('COALESCE(pro_profiles.live_lng, pro_profiles.lng, pm.center_lng) BETWEEN ? AND ?', [$lng - $max / (111 * max(0.2, $cos)), $lng + $max / (111 * max(0.2, $cos))])
                // distância aproximada (km²) ≤ raio de atendimento²
                ->whereRaw('((COALESCE(pro_profiles.live_lat, pro_profiles.lat, pm.center_lat) - ?) * 111) * ((COALESCE(pro_profiles.live_lat, pro_profiles.lat, pm.center_lat) - ?) * 111) + ((COALESCE(pro_profiles.live_lng, pro_profiles.lng, pm.center_lng) - ?) * ?) * ((COALESCE(pro_profiles.live_lng, pro_profiles.lng, pm.center_lng) - ?) * ?) <= pro_profiles.service_radius_km * pro_profiles.service_radius_km',
                    [$lat, $lat, $lng, 111 * $cos, $lng, 111 * $cos]);
        }

        return $q;
    }

    /** Ordena do mais perto para o mais longe (precisa de lat/lng no filtro). */
    private function byDistance(Builder $q, array $f): Builder
    {
        $lat = round((float) $f['lat'], 3);
        $lng = round((float) $f['lng'], 3);
        $k = 111 * cos(deg2rad($lat));

        return $q->orderByRaw('((COALESCE(pro_profiles.live_lat, pro_profiles.lat, pm.center_lat) - ?) * 111) * ((COALESCE(pro_profiles.live_lat, pro_profiles.lat, pm.center_lat) - ?) * 111) + ((COALESCE(pro_profiles.live_lng, pro_profiles.lng, pm.center_lng) - ?) * ?) * ((COALESCE(pro_profiles.live_lng, pro_profiles.lng, pm.center_lng) - ?) * ?)', [$lat, $lat, $lng, $k, $lng, $k]);
    }

    private function relevance(Builder $q): Builder
    {
        $boost = ProPlan::where('search_boost', true)->pluck('id')->all() ?: [0];
        $in = implode(',', array_map('intval', $boost));

        return $q->orderByRaw(
            '(rating_avg * (CASE WHEN rating_count > 20 THEN 20 ELSE rating_count END) / 20.0)'
            ." + (CASE WHEN document_status = 'verified' THEN 1.0 ELSE 0 END)"
            .' + (CASE WHEN jobs_done > 30 THEN 0.6 ELSE jobs_done / 50.0 END)'
            .' + (CASE WHEN avatar_media_id IS NOT NULL THEN 0.3 ELSE 0 END)'
            .' + (CASE WHEN bio IS NOT NULL THEN 0.2 ELSE 0 END)'
            ." + (CASE WHEN plan_id IN ({$in}) AND plan_expires_at > ? THEN 0.75 ELSE 0 END)"
            .' + (CASE WHEN is_available = TRUE AND busy_since IS NULL AND live_at > ? THEN 0.5 ELSE 0 END) DESC',
            [now(), now()->subMinutes((int) config('onibus.pros.available_stale_minutes'))]
        )->orderByDescNullsLast('last_active_at');
    }

    public function search(array $f, int $page = 1, int $per = 20): array
    {
        $q = $this->base($f)->select('pro_profiles.*')->withPresence()->with(self::WITH);
        $near = isset($f['lat'], $f['lng']);
        match ($f['sort'] ?? ($near ? 'distance' : 'relevance')) {
            'distance' => $near ? $this->byDistance($q, $f) : $this->relevance($q),
            'rating' => $q->orderByDesc('rating_avg')->orderByDesc('rating_count'),
            'reviews' => $q->orderByDesc('rating_count'),
            'jobs' => $q->orderByDesc('jobs_done'),
            'recent' => $q->orderByDesc('pro_profiles.id'),
            default => $this->relevance($q),
        };
        $sponsored = $page === 1 ? $this->sponsored($f) : collect();
        $p = $q->whereNotIn('pro_profiles.id', $sponsored->pluck('id'))->paginate($per, ['pro_profiles.*'], 'page', $page);
        $origin = $near ? [round((float) $f['lat'], 3), round((float) $f['lng'], 3)] : null;
        $dist = fn ($x) => $origin ? (($d = ProGeo::distance($x->geoPoint(), $origin)) !== null ? round($d, 1) : null) : null;
        $cards = collect($p->items())->map(fn ($x) => [...$x->card(), 'sponsored' => false, 'from_price' => $this->fromPrice($x), 'distance_km' => $dist($x)]);

        return [
            'data' => $sponsored->map(fn ($x) => [...$x->card(), 'sponsored' => true, 'from_price' => $this->fromPrice($x), 'distance_km' => $dist($x)])->concat($cards)->values(),
            'meta' => ['total' => $p->total() + $sponsored->count(), 'page' => $p->currentPage(), 'last_page' => $p->lastPage()],
        ];
    }

    /**
     * Lista por estado ou cidade (cadastro IBGE do profissional), em 3 blocos: online (verde), em atendimento
     * (amarelo) e off-line (vermelho). Dentro de cada bloco: avaliação, serviços feitos e atividade recente.
     */
    public function byPresence(array $f, int $page = 1, int $per = 30): array
    {
        $mid = ! empty($f['municipality_id']) ? (int) $f['municipality_id'] : null;
        unset($f['municipality_id'], $f['lat'], $f['lng']);
        if ($mid) {
            $f['uf'] = null;
        }
        $q = $this->base($f)->when($mid, fn ($q) => $q->where('pro_profiles.municipality_id', $mid))
            ->when(! empty($f['presence']), fn ($q) => $q->wherePresence(['online' => 0, 'busy' => 1, 'offline' => 2][$f['presence']] ?? 0))
            ->select('pro_profiles.*')->withPresence();

        $all = $this->base($f)->when($mid, fn ($q) => $q->where('pro_profiles.municipality_id', $mid))->select('pro_profiles.id')->withPresence()->toBase();
        $counts = DB::query()->fromSub($all, 'x')->selectRaw('presence_rank, COUNT(*) AS n')->groupBy('presence_rank')->pluck('n', 'presence_rank');
        $c = ['online' => (int) ($counts[0] ?? 0), 'busy' => (int) ($counts[1] ?? 0), 'offline' => (int) ($counts[2] ?? 0)];
        $total = empty($f['presence']) ? array_sum($c) : ($c[$f['presence']] ?? 0);

        $rows = $q->with(self::WITH)->orderBy('presence_rank')->orderByDesc('rating_avg')->orderByDesc('jobs_done')->orderByDescNullsLast('last_active_at')->orderBy('pro_profiles.id')
            ->forPage($page, $per)->get();

        return [
            'data' => $rows->map(fn ($x) => $this->cardFor($x))->values(),
            'meta' => ['counts' => $c, 'total' => $total, 'page' => $page, 'last_page' => max(1, (int) ceil($total / $per))],
        ];
    }

    /** Card público com preço "a partir de" (usado também no mapa de quem está online). */
    public function cardFor(ProProfile $p): array
    {
        return [...$p->card(), 'sponsored' => false, 'from_price' => $this->fromPrice($p)];
    }

    private function fromPrice(ProProfile $p): ?int
    {
        return $p->services()->where('is_active', true)->min('price_cents');
    }

    /** Destaques pagos válidos para a busca (área/serviço e cidade, se definidos). */
    public function sponsored(array $f): Collection
    {
        $slots = (int) ProSetting::get('sponsored_slots');
        if ($slots <= 0) {
            return collect();
        }
        $cat = ! empty($f['category']) ? ProCategory::where('slug', $f['category'])->first() : null;
        $catIds = $cat ? array_filter([$cat->id, $cat->parent_id]) : [];
        $rows = ProSponsorship::running()
            ->where(fn ($q) => $q->whereNull('pro_category_id')->when($catIds, fn ($w) => $w->orWhereIn('pro_category_id', $catIds)))
            ->where(fn ($q) => $q->whereNull('municipality_id')->when(! empty($f['municipality_id']), fn ($w) => $w->orWhere('municipality_id', $f['municipality_id'])))
            ->inRandomOrder()->limit($slots * 3)->get();
        $ids = $rows->pluck('pro_profile_id')->unique()->all();
        $pros = $this->base($f)->with(self::WITH)->whereIn('pro_profiles.id', $ids)->limit($slots)->get();
        ProSponsorship::whereIn('id', $rows->whereIn('pro_profile_id', $pros->pluck('id'))->pluck('id'))->increment('impressions');

        return $pros;
    }
}
