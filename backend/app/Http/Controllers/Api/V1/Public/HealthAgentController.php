<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Domains\SystemHealth\Services\HostAgentStore;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Recebe o relatório do agente instalado na VPS (infrastructure/health-agent).
 * Autenticação por token próprio (HEALTH_AGENT_TOKEN), comparado em tempo constante.
 * Sem token configurado, o endpoint responde 404, como se não existisse.
 */
class HealthAgentController extends Controller
{
    /** POST /api/v1/internal/health/agent */
    public function __invoke(Request $request, HostAgentStore $store): JsonResponse
    {
        $expected = (string) config('onibus.system_health.agent_token');
        abort_if($expected === '', 404);
        abort_unless(hash_equals($expected, (string) $request->bearerToken()), 401);
        abort_if(strlen((string) $request->getContent()) > 3 * 1024 * 1024, 413, 'Relatório grande demais.');

        $request->validate(['hostname' => ['required', 'string', 'max:120'], 'agent_version' => ['required', 'string', 'max:20']]);
        $store->store($request->all());

        return response()->json(['ok' => true]);
    }
}
