<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Domains\Geolocation\Models\AdministrativeRegion;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Geolocation\Models\State;
use App\Domains\Pros\Support\ProCatalog;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class GeographyController extends Controller
{
    /** GET /api/v1/municipalities — municípios ativos com UF e regiões administrativas */
    public function municipalities(): JsonResponse
    {
        $items = Municipality::query()
            ->where('is_active', true)
            ->with(['state:id,uf,name', 'administrativeRegions' => fn ($q) => $q->where('is_active', true)->orderBy('name')])
            ->orderByDesc('is_federal_district')
            ->orderBy('name')
            ->get()
            ->map(fn (Municipality $m) => [
                'id' => $m->id,
                'name' => $m->name,
                'uf' => $m->state->uf,
                'is_federal_district' => $m->is_federal_district,
                'center' => $m->center_lat !== null ? [$m->center_lat, $m->center_lng] : null,
                'regions' => $m->administrativeRegions->map(fn ($r) => ['id' => $r->id, 'name' => $r->name]),
            ]);

        return response()->json(['data' => $items]);
    }

    /** GET /api/v1/geo/states — todas as UFs cadastradas (IBGE: código, sigla, nome e região). */
    public function states(): JsonResponse
    {
        return response()->json(['data' => Cache::remember('geo:states', 3600, fn () => State::orderBy('name')->get(['id', 'uf', 'name', 'ibge_code', 'region_code', 'region_name']))])
            ->header('Cache-Control', 'public, max-age=3600');
    }

    /**
     * GET /api/v1/geo/states/{uf}/municipalities?q= — todos os municípios da UF (inclusive os que
     * não são atendidos pelo Ônibus), com código IBGE, centro e regiões administrativas.
     */
    public function stateMunicipalities(Request $r, string $uf): JsonResponse
    {
        $uf = strtoupper($uf);
        abort_unless(preg_match('/^[A-Z]{2}$/', $uf), 404);
        $q = trim((string) $r->query('q', ''));
        $rows = Cache::remember("geo:munis:{$uf}", 3600, function () use ($uf) {
            $list = Municipality::where('uf', $uf)->orderBy('name')->get(['id', 'name', 'uf', 'ibge_code', 'center_lat', 'center_lng', 'is_federal_district']);
            $regions = AdministrativeRegion::whereIn('municipality_id', $list->pluck('id'))->where('is_active', true)->orderBy('name')->get(['id', 'name', 'municipality_id'])->groupBy('municipality_id');

            return $list->map(fn ($m) => ['id' => $m->id, 'name' => $m->name, 'uf' => $m->uf, 'ibge_code' => $m->ibge_code, 'center' => $m->center_lat !== null ? [$m->center_lat, $m->center_lng] : null,
                'regions' => ($regions[$m->id] ?? collect())->map(fn ($x) => ['id' => $x->id, 'name' => $x->name])->values()])->values()->all();
        });
        if ($q !== '') {
            $needle = mb_strtolower(Str::ascii($q));
            $rows = array_values(array_filter($rows, fn ($m) => str_contains(mb_strtolower(Str::ascii($m['name'])), $needle)));
        }

        return response()->json(['data' => $rows])->header('Cache-Control', 'public, max-age=600');
    }

    /**
     * GET /api/v1/geo/nearest?lat=&lng= — município do IBGE cujo centro está mais perto do ponto (sugestão
     * para preencher Estado e Município a partir do GPS; a pessoa confirma). Precisa dos centros (`geo:ibge --centroids`).
     */
    public function nearest(Request $r): JsonResponse
    {
        $d = $r->validate(['lat' => ['required', 'numeric', 'between:-34,5.5'], 'lng' => ['required', 'numeric', 'between:-74.2,-28.6']]);
        $lat = round((float) $d['lat'], 3);
        $lng = round((float) $d['lng'], 3);
        $best = null;
        foreach ([0.3, 0.8, 1.5] as $deg) {
            $rows = Municipality::whereNotNull('center_lat')->whereBetween('center_lat', [$lat - $deg, $lat + $deg])->whereBetween('center_lng', [$lng - $deg, $lng + $deg])
                ->get(['id', 'name', 'uf', 'ibge_code', 'state_id', 'center_lat', 'center_lng']);
            foreach ($rows as $m) {
                $km = ProCatalog::km($lat, $lng, (float) $m->center_lat, (float) $m->center_lng);
                if (! $best || $km < $best[1]) {
                    $best = [$m, $km];
                }
            }
            if ($best) {
                break;
            }
        }
        if (! $best) {
            return response()->json(['data' => null]);
        }
        [$m, $km] = $best;
        $state = State::find($m->state_id, ['uf', 'name', 'ibge_code']);
        $regions = AdministrativeRegion::where('municipality_id', $m->id)->where('is_active', true)->orderBy('name')->get(['id', 'name']);

        return response()->json(['data' => [
            'municipality' => ['id' => $m->id, 'name' => $m->name, 'ibge_code' => $m->ibge_code, 'distance_km' => round($km, 1)],
            'state' => ['uf' => $state?->uf ?? $m->uf, 'name' => $state?->name, 'ibge_code' => $state?->ibge_code],
            'regions' => $regions,
        ]]);
    }
}
