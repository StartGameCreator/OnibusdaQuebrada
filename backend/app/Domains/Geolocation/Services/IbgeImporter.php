<?php

namespace App\Domains\Geolocation\Services;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Geolocation\Models\State;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Importa estados e municípios da API oficial de Localidades do IBGE e, opcionalmente, o
 * centro aproximado de cada município a partir da malha municipal do IBGE (GeoJSON).
 * Nada é inventado: sem resposta do IBGE, nada é gravado. INTEGRAÇÃO NÃO TESTADA contra a
 * API real neste ambiente (testada com respostas simuladas).
 *
 *   Estados:    GET {base}/api/v1/localidades/estados
 *   Municípios: GET {base}/api/v1/localidades/estados/{UF}/municipios
 *   Malha:      GET {base}/api/v3/malhas/estados/{UF}?intrarregiao=municipio&qualidade=minima&formato=application/vnd.geo+json
 */
class IbgeImporter
{
    private function base(): string
    {
        return rtrim((string) config('onibus.ibge.api_url', 'https://servicodados.ibge.gov.br'), '/');
    }

    private function get(string $path, array $query = []): mixed
    {
        $res = Http::timeout(60)->retry(2, 2000)->acceptJson()->get($this->base().$path, $query);
        if (! $res->ok()) {
            throw new RuntimeException("IBGE respondeu {$res->status()} em {$path}");
        }

        return $res->json();
    }

    /** @return array{states:int, created:int, updated:int} */
    public function import(array $ufs = [], bool $activateNew = false, ?callable $log = null): array
    {
        $log ??= fn () => null;
        $states = $this->get('/api/v1/localidades/estados', ['orderBy' => 'nome']);
        if (! is_array($states) || ! $states) {
            throw new RuntimeException('Lista de estados vazia.');
        }
        $ufs = array_map('strtoupper', $ufs);
        $created = $updated = $nStates = 0;
        foreach ($states as $s) {
            $uf = strtoupper((string) ($s['sigla'] ?? ''));
            if (strlen($uf) !== 2 || ($ufs && ! in_array($uf, $ufs, true))) {
                continue;
            }
            $state = State::updateOrCreate(['uf' => $uf], [
                'name' => (string) $s['nome'], 'ibge_code' => (string) $s['id'],
                'region_code' => $s['regiao']['sigla'] ?? null, 'region_name' => $s['regiao']['nome'] ?? null,
            ]);
            $nStates++;
            $munis = $this->get("/api/v1/localidades/estados/{$uf}/municipios", ['orderBy' => 'nome']);
            foreach ((array) $munis as $m) {
                $code = (string) ($m['id'] ?? '');
                if (! preg_match('/^\d{7}$/', $code)) {
                    continue;
                }
                $slug = Str::slug($m['nome']).'-'.strtolower($uf);
                $row = Municipality::where('ibge_code', $code)->first() ?? Municipality::where('slug', $slug)->first();
                if ($row) {
                    $row->update(['ibge_code' => $code, 'name' => $m['nome'], 'state_id' => $state->id]);
                    $updated++;
                } else {
                    Municipality::create(['state_id' => $state->id, 'name' => $m['nome'], 'slug' => $slug, 'ibge_code' => $code,
                        'is_federal_district' => $uf === 'DF', 'is_active' => $activateNew]);
                    $created++;
                }
            }
            Cache::forget("geo:munis:{$uf}");
            $log("{$uf}: ".count((array) $munis).' municípios');
        }

        Cache::forget('geo:states');
        Cache::forget('cultura:catalog');

        return ['states' => $nStates, 'created' => $created, 'updated' => $updated];
    }

    /** Centro aproximado (centroide do maior polígono) de cada município, pela malha do IBGE. */
    public function centroids(array $ufs, bool $force = false, ?callable $log = null): int
    {
        $log ??= fn () => null;
        $n = 0;
        foreach ($ufs as $uf) {
            $geo = $this->get('/api/v3/malhas/estados/'.strtoupper($uf), ['intrarregiao' => 'municipio', 'qualidade' => 'minima', 'formato' => 'application/vnd.geo+json']);
            foreach ((array) ($geo['features'] ?? []) as $f) {
                $code = $this->codeOf((array) ($f['properties'] ?? []));
                $c = $code ? $this->centroid((array) ($f['geometry'] ?? [])) : null;
                if (! $c) {
                    continue;
                }
                $q = Municipality::where('ibge_code', $code);
                if (! $force) {
                    $q->whereNull('center_lat');
                }
                $n += $q->update(['center_lat' => round($c[1], 6), 'center_lng' => round($c[0], 6)]);
            }
            Cache::forget('geo:munis:'.strtoupper($uf));
            $log(strtoupper($uf).': centros atualizados');
        }

        return $n;
    }

    /** A malha do IBGE identifica a área por um código de 7 dígitos (em geral "codarea"). */
    private function codeOf(array $props): ?string
    {
        if (isset($props['codarea']) && preg_match('/^\d{7}$/', (string) $props['codarea'])) {
            return (string) $props['codarea'];
        }
        foreach ($props as $v) {
            if (is_scalar($v) && preg_match('/^\d{7}$/', (string) $v)) {
                return (string) $v;
            }
        }

        return null;
    }

    /** Centroide [lng, lat] do maior anel externo (fórmula do polígono). */
    public function centroid(array $geometry): ?array
    {
        $polys = match ($geometry['type'] ?? null) {
            'Polygon' => [$geometry['coordinates'] ?? []],
            'MultiPolygon' => $geometry['coordinates'] ?? [],
            default => [],
        };
        $best = null;
        $bestArea = 0.0;
        foreach ($polys as $poly) {
            $ring = $poly[0] ?? [];
            $n = count($ring);
            if ($n < 3) {
                continue;
            }
            $a = $cx = $cy = 0.0;
            for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
                $cross = $ring[$j][0] * $ring[$i][1] - $ring[$i][0] * $ring[$j][1];
                $a += $cross;
                $cx += ($ring[$j][0] + $ring[$i][0]) * $cross;
                $cy += ($ring[$j][1] + $ring[$i][1]) * $cross;
            }
            if (abs($a) > $bestArea) {
                $bestArea = abs($a);
                $best = [$cx / (3 * $a), $cy / (3 * $a)];
            }
        }

        return $best;
    }
}
