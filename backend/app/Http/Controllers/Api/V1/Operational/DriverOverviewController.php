<?php

namespace App\Http\Controllers\Api\V1\Operational;

use App\Domains\Tracking\Models\OperationalSession;
use App\Domains\Tracking\Services\DriverOverviewService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DriverOverviewController extends Controller
{
    /** GET /api/v1/operational/sessions/{session}/overview — mapa da tela do motorista */
    public function __invoke(Request $request, OperationalSession $session, DriverOverviewService $overview): JsonResponse
    {
        abort_unless($session->user_id === $request->user()->id, 403);
        abort_unless($session->isActive(), 409, 'A operação foi encerrada.');

        return response()->json(['data' => $overview->build($session)]);
    }
}
