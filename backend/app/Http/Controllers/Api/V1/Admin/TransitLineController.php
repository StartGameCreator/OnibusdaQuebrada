<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Transit\Models\LineVariant;
use App\Domains\Transit\Models\TransitLine;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Cadastro manual de linhas. Todo registro exige `source`: dados oficiais não são inventados,
 * apenas transcritos de uma fonte identificada e validados depois.
 */
class TransitLineController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** GET /api/v1/admin/lines */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('create', TransitLine::class);

        return response()->json(
            TransitLine::with(['company:id,trade_name', 'variants' => fn ($q) => $q->orderBy('direction')->orderBy('id')])
                ->when($request->filled('validation_status'), fn ($q) => $q->where('validation_status', (string) $request->input('validation_status')))
                ->orderBy('code')
                ->paginate(50)
        );
    }

    /** POST /api/v1/admin/lines */
    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', TransitLine::class);
        $line = TransitLine::create($this->validated($request));
        $this->audit->log('transit.line.created', $line);

        return response()->json(['data' => $line], 201);
    }

    /** PUT /api/v1/admin/lines/{line} */
    public function update(Request $request, TransitLine $line): JsonResponse
    {
        $this->authorize('update', $line);
        $line->update($this->validated($request, $line));
        $this->audit->log('transit.line.updated', $line, ['validation_status' => $line->validation_status]);

        return response()->json(['data' => $line]);
    }

    /** POST /api/v1/admin/lines/{line}/variants */
    public function storeVariant(Request $request, TransitLine $line): JsonResponse
    {
        $this->authorize('update', $line);
        $data = $request->validate([
            'direction' => ['required', Rule::in([0, 1])],
            'origin' => ['required', 'string', 'max:255'],
            'destination' => ['required', 'string', 'max:255'],
            'headsign' => ['nullable', 'string', 'max:255'],
            'origin_terminal_id' => ['nullable', 'exists:terminals,id'],
            'destination_terminal_id' => ['nullable', 'exists:terminals,id'],
            'itinerary_text' => ['nullable', 'string', 'max:5000'],
            'route_geojson' => ['nullable', 'array'],
            'route_geojson.type' => ['required_with:route_geojson', Rule::in(['LineString', 'MultiLineString'])],
            'route_geojson.coordinates' => ['required_with:route_geojson', 'array', 'min:2'],
        ]);

        $variant = $line->variants()->create($data);
        $this->audit->log('transit.variant.created', $variant);

        return response()->json(['data' => $variant], 201);
    }

    /** PUT /api/v1/admin/variants/{variant} */
    public function updateVariant(Request $request, LineVariant $variant): JsonResponse
    {
        $this->authorize('update', $variant->line);
        $variant->update($request->validate([
            'origin' => ['sometimes', 'string', 'max:255'],
            'destination' => ['sometimes', 'string', 'max:255'],
            'headsign' => ['nullable', 'string', 'max:255'],
            'itinerary_text' => ['nullable', 'string', 'max:5000'],
        ]));

        return response()->json(['data' => $variant]);
    }

    private function validated(Request $request, ?TransitLine $line = null): array
    {
        return $request->validate([
            'company_id' => ['nullable', 'exists:companies,id'],
            'municipality_id' => ['nullable', 'exists:municipalities,id'],
            'code' => ['required', 'string', 'max:30'],
            'name' => ['required', 'string', 'max:255'],
            'service_type' => ['required', Rule::in(['urban', 'metropolitan', 'interstate', 'express', 'rural'])],
            'color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'fare_info' => ['nullable', 'string', 'max:2000'],
            'accessibility_info' => ['nullable', 'string', 'max:2000'],
            'notice' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['boolean'],
            'source' => ['required', 'string', 'max:60'],
            'source_reference' => ['nullable', 'string', 'max:255'],
            'source_updated_at' => ['nullable', 'date'],
            'validation_status' => ['sometimes', Rule::in(['pending', 'validated', 'rejected'])],
            'is_demo' => ['sometimes', 'boolean'],
        ]);
    }
}
