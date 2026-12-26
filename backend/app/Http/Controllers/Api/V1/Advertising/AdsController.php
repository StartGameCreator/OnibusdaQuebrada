<?php

namespace App\Http\Controllers\Api\V1\Advertising;

use App\Domains\Advertising\Models\AdvertisingCreative;
use App\Domains\Advertising\Services\AdServer;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Veiculação pública de anúncios e contagem agregada de impressões/cliques. */
class AdsController extends Controller
{
    private const PLACEMENTS = ['home_banner', 'schedule_banner', 'sponsored_card', 'line_context', 'offers', 'radio', 'radio_site_banner', 'radio_site_stores', 'news_banner', 'news_feed', 'marceneiro_banner', 'marceneiro_fornecedores', 'botecos_banner', 'mecanicos_banner', 'tv_banner', 'delivery_banner'];

    public function __construct(private readonly AdServer $ads) {}

    /** GET /api/v1/ads?placement=&municipality_id=&line_id= */
    public function show(Request $request): JsonResponse
    {
        $data = $request->validate([
            'placement' => ['required', Rule::in(self::PLACEMENTS)],
            'municipality_id' => ['nullable', 'integer'],
            'line_id' => ['nullable', 'integer'],
        ]);

        return response()->json(['data' => $this->ads->pick($data['placement'], $data['municipality_id'] ?? null, $data['line_id'] ?? null)]);
    }

    /** GET /api/v1/ads/list?placement=offers&municipality_id= — vitrine de ofertas e cupons */
    public function list(Request $request): JsonResponse
    {
        $data = $request->validate(['placement' => ['required', Rule::in(self::PLACEMENTS)], 'municipality_id' => ['nullable', 'integer']]);

        return response()->json(['data' => $this->ads->list($data['placement'], $data['municipality_id'] ?? null)]);
    }

    /** POST /api/v1/ads/{creative}/impression {placement} */
    public function impression(Request $request, AdvertisingCreative $creative): JsonResponse
    {
        $placement = $request->validate(['placement' => ['required', Rule::in(self::PLACEMENTS)]])['placement'];
        $this->ads->track('advertising_impressions', $creative, $placement);

        return response()->json(['ok' => true]);
    }

    /** GET /api/v1/ads/{creative}/click?placement= — conta o clique e redireciona ao anunciante */
    public function click(Request $request, AdvertisingCreative $creative): RedirectResponse
    {
        $placement = in_array($request->query('placement'), self::PLACEMENTS, true) ? $request->query('placement') : 'unknown';
        $this->ads->track('advertising_clicks', $creative, $placement);

        $url = $creative->link_url;
        abort_unless($url && preg_match('#^https?://#i', $url), 404);

        return redirect()->away($url);
    }
}
