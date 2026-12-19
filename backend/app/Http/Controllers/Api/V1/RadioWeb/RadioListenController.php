<?php

namespace App\Http\Controllers\Api\V1\RadioWeb;

use App\Domains\RadioAudience\Models\RadioListenSession;
use App\Domains\RadioAudience\Services\RadioAudienceService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Medição de audiência da rádio, usada pelos três sites (ônibus, rádio, portal) e pelo app.
 * Anônima: o aparelho gera um id novo a cada "play"; nada liga a audição a uma pessoa.
 */
class RadioListenController extends Controller
{
    public function __construct(private readonly RadioAudienceService $audience) {}

    /** POST /api/v1/radio/listen {session_id, source, platform, device, via?, campaign?, lat?, lng?} */
    public function start(Request $request): JsonResponse
    {
        $d = $request->validate([
            'session_id' => ['required', 'uuid'],
            'source' => ['required', Rule::in(RadioAudienceService::SOURCES)],
            'platform' => ['required', Rule::in(RadioAudienceService::PLATFORMS)],
            'device' => ['required', Rule::in(RadioAudienceService::DEVICES)],
            'via' => ['nullable', 'string', 'max:255'], // origem desconhecida vira "other" no serviço
            'campaign' => ['nullable', 'string', 'max:80'],
            // Só com consentimento do ouvinte; o aparelho já manda arredondado (~1 km)
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
        ]);
        $s = $this->audience->start($d, auth('sanctum')->check());

        return response()->json(['data' => ['id' => $s->id, 'beat_seconds' => (int) config('onibus.radio_audience.beat_seconds')]], 201);
    }

    /** POST /api/v1/radio/listen/{id}/beat {lat?, lng?} */
    public function beat(Request $request, string $id): Response
    {
        $d = $request->validate([
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
        ]);
        $s = RadioListenSession::find($id);
        abort_unless($s, 404);
        $this->audience->beat($s, isset($d['lat']) ? (float) $d['lat'] : null, isset($d['lng']) ? (float) $d['lng'] : null);

        return response()->noContent();
    }

    /** POST /api/v1/radio/listen/{id}/end — sem corpo, para funcionar com navigator.sendBeacon */
    public function end(string $id): Response
    {
        $s = RadioListenSession::find($id);
        if ($s) {
            $this->audience->end($s);
        }

        return response()->noContent();
    }
}
