<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Domains\Geolocation\Support\Geo;
use App\Domains\Occurrence\Models\Occurrence;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OccurrenceController extends Controller
{
    /** GET /api/v1/occurrences?lat=&lng=&radius= — alertas ativos (oficiais e colaborativos, identificados) */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'lat' => ['nullable', 'required_with:lng', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'required_with:lat', 'numeric', 'between:-180,180'],
            'radius' => ['nullable', 'integer', 'between:100,50000'],
        ]);

        $query = Occurrence::active()->with('line:id,code')->latest()->limit(300);

        if (isset($data['lat'])) {
            $lat = (float) $data['lat'];
            $lng = (float) $data['lng'];
            $radius = (float) ($data['radius'] ?? 5000);
            $items = $query->near($lat, $lng, $radius)->get()
                ->filter(fn (Occurrence $o) => Geo::distanceMeters($lat, $lng, $o->lat, $o->lng) <= $radius);
        } else {
            $items = $query->get();
        }

        return response()->json(['data' => $items->map(fn (Occurrence $o) => $o->toPublicArray())->values()]);
    }
}
