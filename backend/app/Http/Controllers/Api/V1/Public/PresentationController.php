<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Domains\Administration\Services\PresentationVideos;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class PresentationController extends Controller
{
    /** GET /api/v1/presentation — vídeos já publicados na página de apresentação do site central */
    public function __invoke(PresentationVideos $videos): JsonResponse
    {
        return response()->json(['data' => (object) $videos->published()]);
    }
}
