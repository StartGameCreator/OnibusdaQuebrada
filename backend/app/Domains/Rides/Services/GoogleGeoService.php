<?php

namespace App\Domains\Rides\Services;

use App\Domains\Rides\Support\RideCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Proxy da Google Maps Platform (ADR-059). A chave de servidor fica só no .env (GOOGLE_MAPS_SERVER_KEY) e nunca vai ao
 * navegador. Sem chave, ou se o Google falhar, a rota cai para estimativa (linha reta × fator de via) e a busca de
 * endereço devolve vazio — o app avisa e deixa marcar o ponto no mapa.
 * Usa Places API (New) para autocomplete/detalhes, Geocoding para endereço de um ponto e Routes API para rota.
 */
class GoogleGeoService
{
    private function key(): ?string
    {
        $k = config('services.google_maps.server_key');

        return is_string($k) && $k !== '' ? $k : null;
    }

    public function enabled(): bool
    {
        return $this->key() !== null;
    }

    /** Sugestões de endereço perto de um ponto. */
    public function autocomplete(string $q, ?float $lat, ?float $lng, string $session): array
    {
        $key = $this->key();
        $q = trim($q);
        if (! $key || mb_strlen($q) < 3) {
            return [];
        }
        $body = ['input' => $q, 'languageCode' => 'pt-BR', 'includedRegionCodes' => ['br'], 'sessionToken' => $session];
        if ($lat !== null && $lng !== null) {
            $body['locationBias'] = ['circle' => ['center' => ['latitude' => $lat, 'longitude' => $lng], 'radius' => 30000.0]];
            $body['origin'] = ['latitude' => $lat, 'longitude' => $lng];
        }
        try {
            $res = Http::timeout(6)->withHeaders(['X-Goog-Api-Key' => $key, 'X-Goog-FieldMask' => 'suggestions.placePrediction.placeId,suggestions.placePrediction.structuredFormat,suggestions.placePrediction.distanceMeters'])
                ->post('https://places.googleapis.com/v1/places:autocomplete', $body);
            if (! $res->ok()) {
                Log::warning('rides.google.autocomplete', ['status' => $res->status()]);

                return [];
            }

            return collect($res->json('suggestions') ?? [])->pluck('placePrediction')->filter()->map(fn ($p) => [
                'place_id' => $p['placeId'],
                'main' => $p['structuredFormat']['mainText']['text'] ?? '',
                'secondary' => $p['structuredFormat']['secondaryText']['text'] ?? '',
                'distance_m' => $p['distanceMeters'] ?? null,
            ])->values()->all();
        } catch (Throwable $e) {
            Log::warning('rides.google.autocomplete', ['e' => $e->getMessage()]);

            return [];
        }
    }

    public function place(string $placeId, string $session): array
    {
        $key = $this->key();
        if (! $key || ! preg_match('/^[A-Za-z0-9_-]{10,300}$/', $placeId)) {
            throw new TrackingException('place_unavailable', 'Endereço indisponível. Marque o ponto no mapa.', 422);
        }

        return Cache::remember("rides:place:{$placeId}", 86400, function () use ($key, $placeId, $session) {
            $res = Http::timeout(6)->withHeaders(['X-Goog-Api-Key' => $key, 'X-Goog-FieldMask' => 'id,formattedAddress,shortFormattedAddress,location'])
                ->get("https://places.googleapis.com/v1/places/{$placeId}", ['languageCode' => 'pt-BR', 'sessionToken' => $session]);
            if (! $res->ok() || ! $res->json('location')) {
                throw new TrackingException('place_unavailable', 'Endereço indisponível. Marque o ponto no mapa.', 422);
            }

            return ['lat' => (float) $res->json('location.latitude'), 'lng' => (float) $res->json('location.longitude'),
                'address' => mb_substr($res->json('shortFormattedAddress') ?: $res->json('formattedAddress'), 0, 200)];
        });
    }

    /** Endereço de um ponto (arrastar o pino). Sem chave devolve as coordenadas como texto. */
    public function reverse(float $lat, float $lng): array
    {
        $fallback = ['lat' => $lat, 'lng' => $lng, 'address' => sprintf('Ponto no mapa (%.5f, %.5f)', $lat, $lng), 'source' => 'point'];
        $key = $this->key();
        if (! $key) {
            return $fallback;
        }
        $rl = round($lat, 4);
        $rg = round($lng, 4);

        $ck = "rides:rev:{$rl}:{$rg}";
        // Só a resposta do Google fica guardada: a alternativa não, para o endereço voltar assim que o Google responder.
        $cached = Cache::get($ck);
        if (($cached['source'] ?? null) === 'google') {
            return $cached;
        }
        try {
            $res = Http::timeout(6)->get('https://maps.googleapis.com/maps/api/geocode/json', ['latlng' => "{$lat},{$lng}", 'language' => 'pt-BR', 'region' => 'br', 'key' => $key]);
            $first = $res->json('results.0');
            if (! $res->ok() || ! $first) {
                // Chave recusada vem com HTTP 200 e o motivo em "status" (ex.: REQUEST_DENIED)
                if ($res->json('status') !== 'ZERO_RESULTS') {
                    Log::warning('rides.google.reverse', ['status' => $res->status(), 'google_status' => $res->json('status')]);
                }

                return $fallback;
            }
            $c = collect($first['address_components'] ?? []);
            $get = fn (string $type) => $c->first(fn ($x) => in_array($type, $x['types'] ?? [], true))['short_name'] ?? null;
            $short = trim(implode(', ', array_filter([trim(($get('route') ?? '').' '.($get('street_number') ?? '')), $get('sublocality_level_1') ?? $get('sublocality'), $get('administrative_area_level_2')])));
            $point = ['lat' => $lat, 'lng' => $lng, 'address' => mb_substr($short ?: $first['formatted_address'], 0, 200), 'source' => 'google'];
            Cache::put($ck, $point, 86400);

            return $point;
        } catch (Throwable $e) {
            Log::warning('rides.google.reverse', ['e' => $e::class]); // a mensagem traria a URL com a chave

            return $fallback;
        }
    }

    /**
     * Rota de carro/moto. Devolve metros, segundos, polyline codificada e a fonte. Sem Google: estimativa marcada
     * como 'estimate' (o app mostra "valor estimado").
     */
    public function route(float $oLat, float $oLng, float $dLat, float $dLng, string $mode = 'DRIVE'): array
    {
        $straight = RideCatalog::km($oLat, $oLng, $dLat, $dLng);
        $meters = (int) round($straight * 1000 * (float) config('onibus.rides.road_factor'));
        $estimate = ['distance_m' => max(200, $meters), 'duration_s' => max(120, (int) round($meters / 1000 / (float) config('onibus.rides.avg_city_speed_kmh') * 3600)), 'polyline' => null, 'source' => 'estimate'];
        $key = $this->key();
        if (! $key) {
            return $estimate;
        }
        $ck = 'rides:route:'.md5(implode(',', [round($oLat, 4), round($oLng, 4), round($dLat, 4), round($dLng, 4), $mode]));

        return Cache::remember($ck, 600, function () use ($key, $oLat, $oLng, $dLat, $dLng, $mode, $estimate) {
            try {
                $res = Http::timeout(8)->withHeaders(['X-Goog-Api-Key' => $key, 'X-Goog-FieldMask' => 'routes.distanceMeters,routes.duration,routes.polyline.encodedPolyline'])
                    ->post('https://routes.googleapis.com/directions/v2:computeRoutes', [
                        'origin' => ['location' => ['latLng' => ['latitude' => $oLat, 'longitude' => $oLng]]],
                        'destination' => ['location' => ['latLng' => ['latitude' => $dLat, 'longitude' => $dLng]]],
                        'travelMode' => $mode === 'TWO_WHEELER' ? 'TWO_WHEELER' : 'DRIVE',
                        'routingPreference' => 'TRAFFIC_AWARE', 'languageCode' => 'pt-BR', 'regionCode' => 'br', 'units' => 'METRIC',
                    ]);
                $r = $res->json('routes.0');
                if (! $res->ok() || ! $r) {
                    Log::warning('rides.google.route', ['status' => $res->status()]);

                    return $estimate;
                }

                return ['distance_m' => (int) $r['distanceMeters'], 'duration_s' => (int) rtrim((string) $r['duration'], 's'), 'polyline' => $r['polyline']['encodedPolyline'] ?? null, 'source' => 'google'];
            } catch (Throwable $e) {
                Log::warning('rides.google.route', ['e' => $e->getMessage()]);

                return $estimate;
            }
        });
    }
}
