<?php

namespace App\Integrations\Google;

use Illuminate\Http\Client\Pool;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Places API (New) para o Mecânicos da Quebrada, com a chave de servidor já usada pelo projeto.
 *
 * Política do Google (conferida em 25 e 26/12/2026): nada do Places é gravado nem guardado em cache, só o Place ID; a
 * nota aparece com o crédito "Google Maps" e nunca junto de mapa que não seja do Google. Por isso a nota só é pedida
 * quando também existe a chave de navegador (o site passa a usar o mapa do Google). Cada consulta é cobrada pelo
 * Google: há um teto diário definido pela equipe.
 */
class PlacesClient
{
    private const RATING = 'id,rating,userRatingCount,googleMapsUri,googleMapsLinks.reviewsUri';

    private function key(): string
    {
        return (string) config('services.google_maps.server_key');
    }

    public function searchEnabled(): bool
    {
        return $this->key() !== '' && $this->limit() > 0;
    }

    public function ratingsEnabled(): bool
    {
        return $this->searchEnabled() && (string) config('services.google_maps.browser_key') !== '';
    }

    public function limit(): int
    {
        return (int) config('onibus.mecanicos.google_daily_limit');
    }

    private function counterKey(): string
    {
        return 'me:places:'.Carbon::now('America/Sao_Paulo')->format('Y-m-d');
    }

    public function usedToday(): int
    {
        return (int) Cache::get($this->counterKey(), 0);
    }

    /** Reserva $n consultas do teto do dia; false quando acabou. */
    private function spend(int $n): bool
    {
        Cache::add($this->counterKey(), 0, now()->addDays(2));
        if ((int) Cache::increment($this->counterKey(), $n) > $this->limit()) {
            Cache::decrement($this->counterKey(), $n);

            return false;
        }

        return true;
    }

    private function headers(string $mask): array
    {
        return ['X-Goog-Api-Key' => $this->key(), 'X-Goog-FieldMask' => $mask];
    }

    /** Procura a oficina pelo nome e cidade no cadastro. null = Google indisponível agora. */
    public function search(string $text, ?float $lat, ?float $lng): ?array
    {
        if (! $this->searchEnabled() || ! $this->spend(1)) {
            return null;
        }
        $body = ['textQuery' => $text, 'languageCode' => 'pt-BR', 'regionCode' => 'BR', 'pageSize' => 6];
        if ($lat !== null && $lng !== null) {
            $body['locationBias'] = ['circle' => ['center' => ['latitude' => $lat, 'longitude' => $lng], 'radius' => 30000.0]];
        }
        try {
            $res = Http::timeout(8)->withHeaders($this->headers('places.id,places.displayName,places.formattedAddress,places.googleMapsUri'))->post('https://places.googleapis.com/v1/places:searchText', $body);
        } catch (Throwable $e) {
            Log::warning('mecanicos.places_search', ['e' => $e->getMessage()]);

            return null;
        }
        if ($res->failed()) {
            Log::warning('mecanicos.places_search', ['status' => $res->status()]);

            return null;
        }

        return array_map(fn ($p) => ['place_id' => $p['id'], 'name' => $p['displayName']['text'] ?? '', 'address' => $p['formattedAddress'] ?? '', 'maps_url' => $p['googleMapsUri'] ?? null], (array) $res->json('places', []));
    }

    /** Dados do lugar escolhido, só para a pessoa conferir o próprio cadastro ao lado. */
    public function details(string $placeId): ?array
    {
        if (! self::validId($placeId) || ! $this->searchEnabled() || ! $this->spend(1)) {
            return null;
        }
        try {
            $res = Http::timeout(8)->withHeaders($this->headers('id,displayName,formattedAddress,nationalPhoneNumber,websiteUri,primaryTypeDisplayName,googleMapsUri'))->get('https://places.googleapis.com/v1/places/'.rawurlencode($placeId), ['languageCode' => 'pt-BR']);
        } catch (Throwable) {
            return null;
        }

        return $res->failed() || ! $res->json('id') ? null : ['place_id' => $res->json('id'), 'name' => $res->json('displayName.text'), 'address' => $res->json('formattedAddress'), 'phone' => $res->json('nationalPhoneNumber'),
            'website' => $res->json('websiteUri'), 'category' => $res->json('primaryTypeDisplayName.text'), 'maps_url' => $res->json('googleMapsUri')];
    }

    /**
     * Nota atual de cada lugar, direto do Google. Quem não tem nota ou não respondeu fica de fora.
     *
     * @param  array<int, string>  $places  id da oficina => Place ID
     * @return array<int, array{rating: ?float, count: int, url: ?string, reviews_url: ?string}>
     */
    public function ratings(array $places): array
    {
        $places = array_filter($places, self::validId(...));
        if (! $places || ! $this->ratingsEnabled() || ! $this->spend(count($places))) {
            return [];
        }
        try {
            $all = Http::pool(fn (Pool $pool) => array_map(fn ($id, $place) => $pool->as((string) $id)->timeout(6)->withHeaders($this->headers(self::RATING))
                ->get('https://places.googleapis.com/v1/places/'.rawurlencode($place), ['languageCode' => 'pt-BR']), array_keys($places), $places));
        } catch (Throwable $e) {
            Log::warning('mecanicos.places_rating', ['e' => $e->getMessage()]);

            return [];
        }
        $out = [];
        foreach ($all as $id => $res) {
            if ($res instanceof Throwable || $res->failed()) {
                Log::warning('mecanicos.places_rating', ['status' => $res instanceof Throwable ? $res->getMessage() : $res->status()]);

                continue;
            }
            $out[(int) $id] = ['rating' => $res->json('rating') !== null ? (float) $res->json('rating') : null, 'count' => (int) $res->json('userRatingCount', 0), 'url' => $res->json('googleMapsUri'),
                'reviews_url' => $res->json('googleMapsLinks.reviewsUri')];
        }

        return $out;
    }

    public static function validId(string $id): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9_-]{10,300}$/', $id);
    }
}
