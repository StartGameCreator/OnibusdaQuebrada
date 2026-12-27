<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Schedule\Models\Schedule;
use App\Domains\Tracking\Services\RouteFromTracking;
use App\Domains\Transit\Models\LineVariant;
use App\Domains\Transit\Models\TransitLine;
use App\Http\Controllers\Controller;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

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
        $request->validate(['q' => ['nullable', 'string', 'max:60'], 'per_page' => ['nullable', 'integer', 'between:1,3000']]);
        $q = trim((string) $request->query('q'));

        return response()->json(
            TransitLine::with(['company:id,trade_name', 'variants' => fn ($q) => $q->orderBy('direction')->orderBy('id')])
                ->when($request->filled('validation_status'), fn ($q) => $q->where('validation_status', (string) $request->input('validation_status')))
                ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->whereLikeText('code', $q.'%')->orWhereLikeText('name', '%'.$q.'%')))
                ->orderBy('code')->orderBy('id')
                ->paginate($request->integer('per_page') ?: 50)
        );
    }

    /** GET /api/v1/admin/lines/{line} — sentidos com trajeto e paradas, mesmo com a linha fora do ar */
    public function show(TransitLine $line): JsonResponse
    {
        $this->authorize('update', $line);
        $line->load(['variants' => fn ($q) => $q->orderBy('direction')->orderBy('id'), 'variants.stops']);

        return response()->json(['data' => ['id' => $line->id, 'variants' => $line->variants->map(fn (LineVariant $v) => [
            'id' => $v->id, 'direction' => $v->direction, 'direction_label' => $v->directionLabel(),
            'origin' => $v->origin, 'destination' => $v->destination, 'headsign' => $v->headsign,
            'itinerary_text' => $v->itinerary_text, 'route' => $v->route_geojson,
            'route_source' => $v->route_source, 'route_trips' => $v->route_trips, 'route_updated_at' => $v->route_updated_at?->toIso8601String(),
            'stops' => $v->stops->map(fn ($s) => ['id' => $s->id, 'code' => $s->code, 'name' => $s->name, 'lat' => $s->lat, 'lng' => $s->lng]),
        ])]]);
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
        // Quem valida a linha conferiu também a grade dela
        if ($request->input('validation_status') === 'validated') {
            Schedule::whereIn('line_variant_id', $line->variants()->select('id'))->where('validation_status', 'pending')->update(['validation_status' => 'validated']);
        }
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
            'headsign' => ['nullable', 'string', 'max:255', $this->uniqueHeadsign($line->id, (int) $request->input('direction'))],
            'origin_terminal_id' => ['nullable', 'integer', 'exists:terminals,id'],
            'destination_terminal_id' => ['nullable', 'integer', 'exists:terminals,id'],
            'itinerary_text' => ['nullable', 'string', 'max:5000'],
            ...$this->routeRules(),
        ]);

        $variant = $line->variants()->create([...$data, ...$this->manualRoute($data)]);
        $this->audit->log('transit.variant.created', $variant);

        return response()->json(['data' => $variant], 201);
    }

    /** PUT /api/v1/admin/variants/{variant} */
    public function updateVariant(Request $request, LineVariant $variant): JsonResponse
    {
        $this->authorize('update', $variant->line);
        $variant->fill($request->validate([
            'origin' => ['sometimes', 'string', 'max:255'],
            'destination' => ['sometimes', 'string', 'max:255'],
            'headsign' => ['nullable', 'string', 'max:255', $this->uniqueHeadsign($variant->transit_line_id, $variant->direction)->ignore($variant->id)],
            'itinerary_text' => ['nullable', 'string', 'max:5000'],
            ...$this->routeRules(),
        ]));
        $changed = array_keys($variant->getDirty());
        if (in_array('route_geojson', $changed, true)) {
            $variant->fill($this->manualRoute($variant->getAttributes()));
        }
        $variant->save();
        // Trajeto mudou: a conferência anterior não vale mais para ele.
        if (in_array('route_geojson', $changed, true) && $variant->line->validation_status === 'validated') {
            $variant->line->update(['validation_status' => 'pending']);
        }
        $this->audit->log('transit.variant.updated', $variant, ['fields' => $changed]);

        return response()->json(['data' => $variant->withoutRelations()]);
    }

    /** POST /api/v1/admin/variants/{variant}/route — gera agora o trajeto pelas viagens reais */
    public function generateRoute(LineVariant $variant, RouteFromTracking $routes): JsonResponse
    {
        $this->authorize('update', $variant->line);
        $result = $routes->build($variant);
        if ($result['status'] === 'updated') {
            $this->audit->log('transit.variant.route_generated', $variant, ['trips' => $result['trips']]);
        }

        return response()->json(['data' => $result]);
    }

    /** Trajeto desenhado pela equipe não é trocado pelo rastreio; trajeto apagado volta a ser gerado. */
    private function manualRoute(array $data): array
    {
        $has = ! empty($data['route_geojson']);

        return ['route_source' => $has ? 'manual' : null, 'route_trips' => null, 'route_updated_at' => $has ? now() : null];
    }

    private function uniqueHeadsign(int $lineId, int $direction): Unique
    {
        return Rule::unique('line_variants', 'headsign')
            ->where('transit_line_id', $lineId)->where('direction', $direction);
    }

    /** Trajeto: uma linha contínua de pontos [longitude, latitude]; a previsão de chegada depende desse formato. */
    private function routeRules(): array
    {
        return [
            'route_geojson' => ['nullable', 'array:type,coordinates'],
            'route_geojson.type' => ['required_with:route_geojson', Rule::in(['LineString'])],
            'route_geojson.coordinates' => ['required_with:route_geojson', 'array', 'list', 'min:2', 'max:20000', function (string $attribute, mixed $value, Closure $fail) {
                foreach (is_array($value) ? $value : [] as $p) {
                    if (! is_array($p) || ! array_is_list($p) || count($p) !== 2 || ! is_numeric($p[0]) || ! is_numeric($p[1]) || abs($p[0]) > 180 || abs($p[1]) > 90) {
                        $fail('O trajeto tem um ponto inválido.');

                        return;
                    }
                }
            }],
        ];
    }

    private function validated(Request $request, ?TransitLine $line = null): array
    {
        return $request->validate([
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'municipality_id' => ['nullable', 'integer', 'exists:municipalities,id'],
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
