<?php

namespace App\Http\Controllers\Api\V1\RadioWeb;

use App\Domains\Radio\Models\RadioStation;
use App\Domains\Radio\Services\RadioNowPlayingService;
use App\Http\Controllers\Controller;
use App\Integrations\AzuraCast\AzuraCastClient;
use App\Integrations\AzuraCast\AzuraCastException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * API pública do site radio.daquebrada.app.br (player, no ar, programação, pedidos).
 * Rádios por cidade: `?radio=<slug>` escolhe a estação; sem ele, vale a estação padrão.
 */
class RadioPublicController extends Controller
{
    public function __construct(private readonly RadioNowPlayingService $np) {}

    private function pick(Request $request): ?RadioStation
    {
        $slug = $request->query('radio');

        return $this->np->station(is_string($slug) && preg_match('/^[a-z0-9-]{1,80}$/', $slug) ? $slug : null);
    }

    /** GET /api/v1/radio-web/stations — rádios ativas para o ouvinte escolher a da cidade */
    public function stations(): JsonResponse
    {
        return response()->json(['data' => $this->np->stations()]);
    }

    /** GET /api/v1/radio-web/now?radio= */
    public function now(Request $request): JsonResponse
    {
        $station = $this->pick($request);

        return response()->json(['data' => $station ? $this->np->now($station) : null]);
    }

    /** GET /api/v1/radio-web/schedule?radio= */
    public function schedule(Request $request): JsonResponse
    {
        $station = $this->pick($request);

        return response()->json(['data' => $station ? $this->np->schedule($station) : null]);
    }

    /** GET /api/v1/radio-web/requests?radio=&search=&page= */
    public function requestable(Request $request): JsonResponse
    {
        $station = $this->pick($request);
        abort_unless($station?->hasAzuraCast(), 404, 'Pedidos de música indisponíveis.');
        $data = $request->validate(['search' => ['nullable', 'string', 'max:80'], 'page' => ['nullable', 'integer', 'min:1', 'max:200']]);
        $res = AzuraCastClient::for($station)->requestable($data['search'] ?? null, (int) ($data['page'] ?? 1));

        return response()->json([
            'data' => array_map(fn ($r) => [
                'request_id' => (string) ($r['request_id'] ?? ''),
                'title' => (string) ($r['song']['title'] ?? ''),
                'artist' => (string) ($r['song']['artist'] ?? ''),
                'art' => str_starts_with((string) ($r['song']['art'] ?? ''), 'https://') ? $r['song']['art'] : null,
            ], $res['data']),
            'total' => $res['total'],
        ]);
    }

    /**
     * POST /api/v1/radio-web/requests/{requestId}?radio= — exige login: todos os pedidos saem do IP
     * deste servidor, então o limite por pessoa é aplicado aqui (throttle:radio-requests).
     */
    public function submitRequest(Request $request, string $requestId): JsonResponse
    {
        abort_unless(preg_match('/^[A-Za-z0-9_-]{1,64}$/', $requestId), 422, 'Pedido inválido.');
        $station = $this->pick($request);
        abort_unless($station?->hasAzuraCast(), 404, 'Pedidos de música indisponíveis.');

        try {
            $res = AzuraCastClient::for($station)->submitRequest($requestId);
        } catch (AzuraCastException $e) {
            // O AzuraCast recusa quando a música tocou há pouco ou já está na fila
            return response()->json(['error' => 'request_refused', 'message' => $e->status === 502 ? 'A rádio não aceitou o pedido agora. Tente outra música.' : $e->getMessage()], 422);
        }

        return response()->json(['ok' => true, 'message' => (string) ($res['message'] ?? 'Pedido enviado! Fica ligado na programação.')]);
    }
}
