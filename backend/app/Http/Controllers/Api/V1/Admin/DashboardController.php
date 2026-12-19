<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\DashboardMetrics;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class DashboardController extends Controller
{
    /** GET /api/v1/admin/dashboard */
    public function __invoke(DashboardMetrics $metrics): JsonResponse
    {
        Gate::authorize('view-admin-dashboard');

        return response()->json(['data' => $metrics->summary(), 'generated_at' => now()->toIso8601String()]);
    }
}
