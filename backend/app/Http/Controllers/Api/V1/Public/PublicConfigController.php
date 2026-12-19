<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Domains\Administration\Models\SystemSetting;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class PublicConfigController extends Controller
{
    /** GET /api/v1/config — configurações não sensíveis consumidas pelo PWA */
    public function __invoke(): JsonResponse
    {
        $settings = SystemSetting::where('is_public', true)->pluck('value', 'key');

        return response()->json([
            'brand' => config('onibus.brand'),
            'tracking' => [
                'min_interval_s' => config('onibus.tracking.min_interval'),
                'max_interval_s' => config('onibus.tracking.max_interval'),
                'freshness' => config('onibus.tracking.freshness'),
                'operation_bbox' => config('onibus.tracking.operation_bbox'),
            ],
            'settings' => $settings,
            'webpush_public_key' => config('services.webpush.public_key'),
            'adsense_client_id' => config('services.adsense.client_id'),
        ]);
    }
}
