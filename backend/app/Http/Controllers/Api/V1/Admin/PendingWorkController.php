<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\PendingWork;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PendingWorkController extends Controller
{
    /** GET /api/v1/admin/pending — filas de todos os setores que a pessoa pode tratar (painel único, ADR-091). */
    public function __invoke(Request $request, PendingWork $pending): JsonResponse
    {
        $counts = $pending->for($request->user());
        abort_if($counts === [] && ! $request->user()->hasRole('radio_admin', 'inspector', 'transport_company', 'fleet_manager', 'tv_editor', 'tv_contributor'), 403);

        return response()->json(['data' => (object) $counts, 'generated_at' => now()->toIso8601String()]);
    }
}
