<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Domains\Administration\Support\Brand;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class BrandController extends Controller
{
    /** GET /api/v1/brand — logo atual do site central */
    public function __invoke(): JsonResponse
    {
        return response()->json(['data' => Brand::toArray()]);
    }
}
