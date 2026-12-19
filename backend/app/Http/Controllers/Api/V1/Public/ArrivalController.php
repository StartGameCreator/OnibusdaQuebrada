<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Domains\Prediction\Services\ArrivalPredictionService;
use App\Domains\Transit\Models\BusStop;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ArrivalController extends Controller
{
    /** GET /api/v1/stops/{stop}/arrivals?line_id= — previsão de chegada dos ônibus ao ponto */
    public function __invoke(Request $request, BusStop $stop, ArrivalPredictionService $predictions): JsonResponse
    {
        $request->validate(['line_id' => ['nullable', 'integer']]);
        abort_if(app()->isProduction() && $stop->is_demo, 404);

        return response()->json(['data' => $predictions->forStop($stop, $request->filled('line_id') ? $request->integer('line_id') : null)]);
    }
}
