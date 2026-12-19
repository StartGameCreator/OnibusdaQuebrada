<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Domains\Company\Models\Company;
use App\Domains\Fleet\Models\Vehicle;
use App\Domains\Tracking\Contracts\LivePositionStore;
use App\Domains\Tracking\Data\LivePosition;
use App\Domains\Tracking\Models\OperationalSession;
use App\Domains\Tracking\Support\Freshness;
use App\Domains\Transit\Models\LineVariant;
use App\Domains\Trip\Services\OnboardService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Catálogo público de todos os ônibus cadastrados (em operação ou não), com filtros.
 * Não expõe placa nem dados de profissionais.
 */
class VehicleCatalogController extends Controller
{
    public function __construct(
        private readonly LivePositionStore $live,
        private readonly OnboardService $onboard,
    ) {}

    /** GET /api/v1/vehicles?company_id=&destination=&line_id=&q=&live=1 */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['nullable', 'integer'],
            'destination' => ['nullable', 'string', 'max:120'],
            'line_id' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:30'],
            'live' => ['nullable', 'boolean'],
        ]);

        $live = collect($this->live->all())->keyBy(fn (LivePosition $p) => $p->vehicleId);
        $destination = isset($data['destination']) ? mb_strtolower(trim($data['destination'])) : null;

        $query = Vehicle::query()
            ->where('status', Vehicle::STATUS_ACTIVE)
            ->when(app()->isProduction(), fn ($q) => $q->where('is_demo', false))
            ->whereHas('company', fn ($q) => $q->where('operational_status', 'active'))
            ->with(['company:id,trade_name', 'defaultLine:id,code,name', 'defaultLine.variants:id,transit_line_id,destination'])
            ->when($data['company_id'] ?? null, fn ($q, $id) => $q->where('company_id', $id))
            ->when($data['q'] ?? null, fn ($q, $term) => $q->whereLikeText('prefix', $term.'%'))
            ->orderBy('prefix');

        // Linha: a linha que está operando agora OU a linha padrão do veículo
        if (! empty($data['line_id'])) {
            $lineId = (int) $data['line_id'];
            $liveIds = $live->filter(fn (LivePosition $p) => $p->lineId === $lineId)->keys()->all();
            $query->where(fn ($q) => $q->where('default_line_id', $lineId)->orWhereIn('id', $liveIds));
        }

        // Destino: o destino da viagem atual OU algum destino da linha padrão
        if ($destination) {
            $liveIds = $live->filter(fn (LivePosition $p) => mb_strtolower($p->destination) === $destination)->keys()->all();
            $query->where(fn ($q) => $q->whereIn('id', $liveIds)
                ->orWhereHas('defaultLine.variants', fn ($v) => $v->whereRaw('LOWER(destination) = ?', [$destination])));
        }

        if (! empty($data['live'])) {
            $query->whereIn('id', $live->keys()->all());
        }

        $page = $query->paginate(40);

        $sessions = OperationalSession::whereIn('public_id', $live->pluck('sessionId'))->pluck('id', 'public_id');
        $counts = $this->onboard->counts($sessions->values()->all());

        return response()->json([
            'data' => collect($page->items())->map(function (Vehicle $v) use ($live, $sessions, $counts) {
                $p = $live->get($v->id);

                return [
                    'id' => $v->id,
                    'prefix' => $v->prefix,
                    'company_id' => $v->company_id,
                    'company' => $v->company->trade_name,
                    'model' => $v->model,
                    'capacity' => $v->capacity,
                    'is_accessible' => $v->is_accessible,
                    'default_line' => $v->defaultLine ? ['id' => $v->defaultLine->id, 'code' => $v->defaultLine->code, 'name' => $v->defaultLine->name] : null,
                    'is_demo' => $v->is_demo,
                    'live' => $p ? [
                        'line_id' => $p->lineId,
                        'line_code' => $p->lineCode,
                        'origin' => $p->origin,
                        'destination' => $p->destination,
                        'lat' => $p->lat,
                        'lng' => $p->lng,
                        'recorded_at' => $p->recordedAt->toIso8601ZuluString(),
                        'freshness' => Freshness::classify($p->recordedAt, $p->offlineReplay),
                        'onboard' => OnboardService::present($counts[$sessions[$p->sessionId] ?? 0] ?? 0, $v->capacity),
                    ] : null,
                ];
            }),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** GET /api/v1/vehicles/filters — opções para os filtros de empresa e destino */
    public function filters(): JsonResponse
    {
        $companies = Company::where('operational_status', 'active')
            ->when(app()->isProduction(), fn ($q) => $q->where('is_demo', false))
            ->whereHas('vehicles', fn ($q) => $q->where('status', Vehicle::STATUS_ACTIVE))
            ->orderBy('trade_name')
            ->get(['id', 'trade_name']);

        $destinations = LineVariant::query()
            ->whereHas('line', fn ($q) => $q->where('is_active', true)->when(app()->isProduction(), fn ($w) => $w->where('is_demo', false)))
            ->distinct()
            ->orderBy('destination')
            ->pluck('destination');

        return response()->json([
            'companies' => $companies->map(fn ($c) => ['id' => $c->id, 'name' => $c->trade_name]),
            'destinations' => $destinations,
        ]);
    }
}
