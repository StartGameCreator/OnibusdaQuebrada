<?php

namespace App\Integrations\Marketplace;

use App\Domains\Marketplace\Models\MarketplaceIntegration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Cliente da API REST do Marketplace Lojas da Quebrada (contrato proposto em docs/MARKETPLACE_API.md).
 * Só é usado quando a API estiver habilitada no painel; qualquer falha devolve null e o app usa
 * os destaques configurados manualmente. Nenhum acesso direto ao banco do Marketplace.
 */
class MarketplaceClient
{
    /** @return array{products: array, stores: array, offers: array}|null */
    public function highlights(?float $lat = null, ?float $lng = null): ?array
    {
        $cfg = MarketplaceIntegration::first();
        if (! $cfg?->api_enabled || ! $cfg->api_base_url || ! $cfg->api_key) {
            return null;
        }

        $key = 'marketplace:highlights:'.($lat !== null ? round($lat, 2).','.round($lng, 2) : 'all');

        return Cache::remember($key, 600, function () use ($cfg, $lat, $lng) {
            try {
                $res = Http::baseUrl(rtrim($cfg->api_base_url, '/'))
                    ->withToken($cfg->api_key)->acceptJson()->timeout(5)
                    ->get('/v1/highlights', array_filter(['lat' => $lat, 'lng' => $lng, 'region' => 'df-entorno']));
                if (! $res->ok()) {
                    return null;
                }
                $cfg->forceFill(['last_synced_at' => now()])->save();

                return [
                    'products' => $this->sanitize($res->json('products', [])),
                    'stores' => $this->sanitize($res->json('stores', [])),
                    'offers' => $this->sanitize($res->json('offers', [])),
                ];
            } catch (Throwable $e) {
                Log::warning('Marketplace indisponível', ['error' => $e->getMessage()]);

                return null;
            }
        });
    }

    /** Aceita só campos conhecidos e links https. */
    private function sanitize(array $items): array
    {
        return collect($items)->take(20)->map(fn ($i) => [
            'title' => mb_substr((string) ($i['title'] ?? ''), 0, 80),
            'subtitle' => isset($i['subtitle']) ? mb_substr((string) $i['subtitle'], 0, 120) : null,
            'image_url' => str_starts_with((string) ($i['image_url'] ?? ''), 'https://') ? $i['image_url'] : null,
            'link_url' => str_starts_with((string) ($i['link_url'] ?? ''), 'https://') ? $i['link_url'] : null,
            'price_cents' => isset($i['price_cents']) ? (int) $i['price_cents'] : null,
            'distance_m' => isset($i['distance_m']) ? (int) $i['distance_m'] : null,
            'coupon_code' => $i['coupon_code'] ?? null,
        ])->filter(fn ($i) => $i['title'] !== '' && $i['link_url'])->values()->all();
    }
}
