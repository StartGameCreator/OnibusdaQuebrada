<?php

namespace App\Http\Controllers\Api\V1\Advertising;

use App\Domains\Advertising\Services\AdServer;
use App\Domains\Marketplace\Models\MarketplaceIntegration;
use App\Http\Controllers\Controller;
use App\Integrations\Marketplace\MarketplaceClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Seção "Lojas da Quebrada". Sem tocar no Marketplace nem compartilhar banco:
 * link externo + destaques configurados no painel; quando houver API, produtos/ofertas/lojas
 * próximas vêm dela (cache), com o conteúdo manual como reserva.
 */
class MarketplaceController extends Controller
{
    /** GET /api/v1/marketplace?municipality_id=&lat=&lng= */
    public function show(Request $request, MarketplaceClient $client, AdServer $ads): JsonResponse
    {
        $cfg = MarketplaceIntegration::first();
        $site = $cfg?->site_url ?? 'https://lojasdaquebrada.com.br';
        $municipality = $request->filled('municipality_id') ? $request->integer('municipality_id') : null;

        $remote = $client->highlights($request->filled('lat') ? (float) $request->input('lat') : null, $request->filled('lng') ? (float) $request->input('lng') : null);

        return response()->json(['data' => [
            'name' => $cfg?->name ?? 'Lojas da Quebrada',
            'site_url' => $site,
            'source' => $remote ? 'api' : 'manual',
            'featured' => $remote['products'] ?? ($cfg?->featured ?? []),
            'nearby_stores' => $remote['stores'] ?? [],
            'marketplace_offers' => $remote['offers'] ?? [],
            // Ofertas e cupons de anunciantes locais (módulo de publicidade)
            'local_offers' => $ads->list('offers', $municipality),
        ]]);
    }

    /** POST /api/v1/marketplace/click {target} — contagem agregada de acessos ao Marketplace */
    public function click(Request $request): JsonResponse
    {
        $target = $request->validate(['target' => ['required', Rule::in(['site', 'featured', 'store', 'offer'])]])['target'];
        DB::table('marketplace_clicks')->upsert([['day' => now()->toDateString(), 'target' => $target, 'total' => 1]], ['day', 'target'], ['total' => DB::raw('marketplace_clicks.total + 1')]);

        return response()->json(['ok' => true]);
    }

    /** GET|PUT /api/v1/admin/marketplace — configuração (super/regional/comercial) */
    public function config(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('commercial.manage') || $request->user()->hasPermission('companies.manage'), 403);
        $cfg = MarketplaceIntegration::firstOrNew([], ['site_url' => 'https://lojasdaquebrada.com.br']);

        if ($request->isMethod('put')) {
            $data = $request->validate([
                'site_url' => ['required', 'url', 'starts_with:https://'],
                'api_base_url' => ['nullable', 'url', 'starts_with:https://'],
                'api_key' => ['nullable', 'string', 'max:500'],
                'api_enabled' => ['sometimes', 'boolean'],
                'featured' => ['nullable', 'array', 'max:20'],
                'featured.*.title' => ['required', 'string', 'max:80'],
                'featured.*.subtitle' => ['nullable', 'string', 'max:120'],
                'featured.*.image_url' => ['nullable', 'url', 'starts_with:https://'],
                'featured.*.link_url' => ['required', 'url', 'starts_with:https://'],
                'featured.*.kind' => ['required', Rule::in(['product', 'store', 'offer', 'coupon'])],
                'featured.*.coupon_code' => ['nullable', 'string', 'max:30'],
            ]);
            if (empty($data['api_key'])) {
                unset($data['api_key']); // mantém a chave já salva
            }
            $cfg->fill($data)->save();
        }

        return response()->json(['data' => [...$cfg->toArray(), 'has_api_key' => (bool) $cfg->api_key]]);
    }
}
