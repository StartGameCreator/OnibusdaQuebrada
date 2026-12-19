<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Domains\Transit\Models\BusStop;
use App\Domains\Transit\Services\StopDemandService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * "Estou no ponto": não exige cadastro. O aparelho envia um identificador aleatório próprio
 * (gerado no app, sem relação com dados pessoais); o servidor guarda só um hash dele.
 */
class StopWaitController extends Controller
{
    public function __construct(private readonly StopDemandService $demand) {}

    /** POST /api/v1/stops/{stop}/waiting {device_id, line_id?} */
    public function store(Request $request, BusStop $stop): JsonResponse
    {
        $data = $request->validate([
            'device_id' => ['required', 'string', 'min:16', 'max:64'],
            // A linha informada precisa passar por este ponto
            'line_id' => ['nullable', 'integer', function (string $attr, mixed $value, \Closure $fail) use ($stop) {
                $passes = DB::table('route_stops')
                    ->join('line_variants', 'line_variants.id', '=', 'route_stops.line_variant_id')
                    ->where('route_stops.bus_stop_id', $stop->id)
                    ->where('line_variants.transit_line_id', $value)
                    ->exists();
                if (! $passes) {
                    $fail('Esta linha não passa por este ponto.');
                }
            }],
        ]);

        $wait = $this->demand->checkIn($stop->id, $data['line_id'] ?? null, $data['device_id']);
        $count = $this->demand->counts([$stop->id], $data['line_id'] ?? null)[$stop->id] ?? 0;

        return response()->json([
            'stop_id' => $stop->id,
            'expires_at' => $wait->expires_at->toIso8601ZuluString(),
            'waiting' => StopDemandService::present($count),
            'message' => 'Pronto! Os motoristas da linha veem quantas pessoas aguardam neste ponto. Seu aviso vale por '
                .config('onibus.stops.wait_ttl_min').' minutos.',
        ], 201);
    }

    /** DELETE /api/v1/stops/waiting {device_id} — "Já embarquei / desisti" */
    public function destroy(Request $request): Response
    {
        $data = $request->validate(['device_id' => ['required', 'string', 'min:16', 'max:64']]);
        $this->demand->cancel($data['device_id']);

        return response()->noContent();
    }
}
