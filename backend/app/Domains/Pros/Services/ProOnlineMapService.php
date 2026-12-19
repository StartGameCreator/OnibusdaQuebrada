<?php

namespace App\Domains\Pros\Services;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Pros\Models\ProProfile;
use App\Domains\Pros\Support\ProCatalog;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Mapa dos profissionais: online e em atendimento (posição ao vivo do "Estou disponível") e off-line (cadastro).
 * - Público: ponto arredondado em 2 casas (~1,1 km) — ninguém vê onde o profissional está exatamente; a
 *   distância até quem busca é calculada no servidor com o ponto real.
 * - Painel: ponto ao vivo (~110 m, como é gravado), com horário do último sinal; cada consulta é auditada.
 */
class ProOnlineMapService
{
    public const MAX_POINTS = 500;

    public function __construct(private readonly ProSearchService $search) {}

    /** Município escolhido (IBGE) vira raio a partir do centro dele; devolve [lat, lng, km] ou null. */
    private function focus(array &$f): ?array
    {
        if (! empty($f['municipality_id']) && ! isset($f['near_lat'])) {
            $m = Municipality::find((int) $f['municipality_id'], ['id', 'uf', 'center_lat', 'center_lng']);
            if ($m?->center_lat !== null) {
                [$f['near_lat'], $f['near_lng'], $f['radius_km']] = [(float) $m->center_lat, (float) $m->center_lng, $f['radius_km'] ?? 25];
                $f['uf'] = null;
            }
        }
        unset($f['municipality_id'], $f['lat'], $f['lng']); // no mapa a busca por ponto é pelo raio escolhido

        return isset($f['near_lat'], $f['near_lng']) ? [(float) $f['near_lat'], (float) $f['near_lng'], max(1, min((int) ($f['radius_km'] ?? 10), (int) config('onibus.pros.max_radius_km')))] : null;
    }

    /** Filtro por raio (caixa) ou área visível do mapa, sobre a expressão de ponto informada. */
    private function area($q, ?array $near, ?string $bbox, string $latExpr, string $lngExpr): void
    {
        if ($near) {
            [$lat, $lng, $km] = $near;
            $dLat = $km / 111;
            $dLng = $km / (111 * max(0.2, cos(deg2rad($lat))));
            $q->whereRaw("{$latExpr} BETWEEN ? AND ?", [$lat - $dLat, $lat + $dLat])->whereRaw("{$lngExpr} BETWEEN ? AND ?", [$lng - $dLng, $lng + $dLng]);
        } elseif ($bbox && preg_match('/^(-?\d+(\.\d+)?),(-?\d+(\.\d+)?),(-?\d+(\.\d+)?),(-?\d+(\.\d+)?)$/', $bbox, $b)) {
            // bbox = oeste,sul,leste,norte (área visível do mapa)
            $q->whereRaw("{$lngExpr} BETWEEN ? AND ?", [(float) $b[1], (float) $b[5]])->whereRaw("{$latExpr} BETWEEN ? AND ?", [(float) $b[3], (float) $b[7]]);
        }
    }

    private function withDistance(Collection $rows, ?array $near, callable $point): Collection
    {
        if (! $near) {
            return $rows;
        }
        [$lat, $lng, $km] = $near;

        return $rows->each(function (ProProfile $p) use ($lat, $lng, $point) {
            [$a, $b] = $point($p);
            $p->setAttribute('distance_km', round(ProCatalog::km($lat, $lng, $a, $b), 1));
        })->filter(fn ($p) => $p->distance_km <= $km)->sortBy('distance_km')->values();
    }

    /** Online e em atendimento (posição ao vivo). @return Collection<int, ProProfile> */
    public function online(array $f): Collection
    {
        $f['available'] = 1;
        $near = $this->focus($f);
        $q = $this->search->base($f)->select('pro_profiles.*')->withPresence()->whereNotNull('pro_profiles.live_lat')
            ->with(['avatar', 'mainCategory.parent', 'municipality', 'region', 'licenses']);
        $this->area($q, $near, $f['bbox'] ?? null, 'pro_profiles.live_lat', 'pro_profiles.live_lng');
        $rows = $q->orderByDescNullsLast('pro_profiles.live_at')->limit(self::MAX_POINTS)->get();

        return $this->withDistance($rows, $near, fn ($p) => [(float) $p->live_lat, (float) $p->live_lng]);
    }

    /**
     * Off-line, para o mapa e a lista públicos: ponto do cadastro (GPS de onde sai para atender) ou, sem GPS,
     * o centro do município (IBGE). No público o ponto do cadastro vai numa grade de ~2 km.
     *
     * @return Collection<int, ProProfile>
     */
    public function offline(array $f, int $limit = 300): Collection
    {
        unset($f['available']);
        $near = $this->focus($f);
        $lat = 'COALESCE(pro_profiles.lat, pm.center_lat)';
        $lng = 'COALESCE(pro_profiles.lng, pm.center_lng)';
        $q = $this->search->base($f)->leftJoin('municipalities as pm', 'pm.id', '=', 'pro_profiles.municipality_id')
            ->select('pro_profiles.*')->addSelect(['pm.center_lat as c_lat', 'pm.center_lng as c_lng'])->withPresence()
            ->wherePresence(2)->whereRaw("{$lat} IS NOT NULL")
            ->with(['avatar', 'mainCategory.parent', 'municipality', 'region', 'licenses']);
        $this->area($q, $near, $f['bbox'] ?? null, $lat, $lng);
        $rows = $q->orderByDesc('rating_avg')->orderByDesc('jobs_done')->orderByDescNullsLast('last_active_at')->limit($limit)->get();

        return $this->withDistance($rows, $near, fn ($p) => $p->lat !== null ? [(float) $p->lat, (float) $p->lng] : [(float) $p->c_lat, (float) $p->c_lng]);
    }

    /**
     * Ponto público: card do perfil + posição aproximada. Online/em atendimento: posição ao vivo em ~1 km.
     * Off-line: cadastro numa grade de ~2 km (0,02°) ou centro do município (IBGE).
     */
    public function publicPoint(ProProfile $p): array
    {
        $presence = $p->presence();
        if ($presence !== 'offline') {
            [$lat, $lng, $approx, $basis] = [round((float) $p->live_lat, 2), round((float) $p->live_lng, 2), 1100, 'live'];
        } elseif ($p->lat !== null) {
            [$lat, $lng, $approx, $basis] = [round(round((float) $p->lat * 50) / 50, 2), round(round((float) $p->lng * 50) / 50, 2), 2200, 'area'];
        } else {
            [$lat, $lng, $approx, $basis] = [round((float) $p->c_lat, 3), round((float) $p->c_lng, 3), null, 'city'];
        }

        return $this->search->cardFor($p) + [
            'lat' => $lat, 'lng' => $lng, 'approx_m' => $approx, 'point_basis' => $basis, 'last_active_at' => $presence === 'offline' ? $p->last_active_at?->toIso8601String() : null,
            'area' => $p->mainCategory?->parent?->name ?? $p->mainCategory?->name, 'area_slug' => $p->mainCategory?->parent?->slug ?? $p->mainCategory?->slug,
            'online_since' => $p->available_since?->toIso8601String(), 'whatsapp_available' => (bool) $p->whatsapp, 'presence' => $p->presence(),
            'distance_km' => $p->getAttribute('distance_km'),
        ];
    }

    /** Ponto do painel: posição ao vivo, precisão, último sinal e há quanto tempo está disponível. Sem contatos. */
    public function adminPoint(ProProfile $p): array
    {
        return [
            'id' => $p->id, 'slug' => $p->slug, 'name' => $p->name, 'category' => $p->mainCategory?->name,
            'area' => $p->mainCategory?->parent?->name ?? $p->mainCategory?->name, 'area_slug' => $p->mainCategory?->parent?->slug ?? $p->mainCategory?->slug,
            'municipality' => $p->municipality?->name, 'uf' => $p->municipality?->uf, 'ibge_code' => $p->municipality?->ibge_code, 'neighborhood' => $p->neighborhood,
            'lat' => (float) $p->live_lat, 'lng' => (float) $p->live_lng, 'accuracy_m' => $p->live_accuracy_m,
            'live_at' => $p->live_at?->toIso8601String(), 'online_since' => $p->available_since?->toIso8601String(),
            'presence' => $p->presence(), 'busy_since' => $p->busy_since?->toIso8601String(),
            'verified' => $p->verified(), 'rating' => round((float) $p->rating_avg, 1), 'reviews' => $p->rating_count,
        ];
    }

    /** Números do painel: agora, hoje e distribuição por área/UF/município. */
    public function stats(Collection $rows): array
    {
        $today = now()->startOfDay();
        $sessions = DB::table('pro_availability_sessions')->where('started_at', '>=', $today);
        $count = fn (callable $key) => $rows->groupBy($key)->map(fn ($g, $k) => ['name' => $k ?: '—', 'count' => $g->count()])->sortByDesc('count')->values()->take(30);

        return [
            'online_now' => $rows->count(),
            'busy_now' => $rows->filter(fn ($p) => $p->presence() === 'busy')->count(),
            'verified_now' => $rows->filter(fn ($p) => $p->verified())->count(),
            'weak_signal' => $rows->filter(fn ($p) => $p->live_at && $p->live_at->lt(now()->subMinutes(3)))->count(),
            'pros_today' => (clone $sessions)->distinct('pro_profile_id')->count('pro_profile_id'),
            'sessions_today' => (clone $sessions)->count(),
            'avg_minutes_today' => (int) round((float) (clone $sessions)->whereNotNull('ended_at')->get(['started_at', 'ended_at'])->avg(fn ($s) => Carbon::parse($s->started_at)->diffInMinutes(Carbon::parse($s->ended_at)))),
            'by_area' => $count(fn ($p) => $p->mainCategory?->parent?->name ?? $p->mainCategory?->name),
            'by_uf' => $count(fn ($p) => $p->municipality?->uf),
            'by_city' => $count(fn ($p) => $p->municipality ? "{$p->municipality->name} - {$p->municipality->uf}" : null),
            'max_points' => self::MAX_POINTS,
        ];
    }
}
