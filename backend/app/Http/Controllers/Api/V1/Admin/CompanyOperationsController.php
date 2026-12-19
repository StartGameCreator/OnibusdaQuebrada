<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Company\Models\Company;
use App\Domains\Fleet\Models\Vehicle;
use App\Domains\Geolocation\Support\Geo;
use App\Domains\Occurrence\Models\Occurrence;
use App\Domains\Schedule\Services\ScheduleQuery;
use App\Domains\Tracking\Contracts\LivePositionStore;
use App\Domains\Tracking\Models\OperationalSession;
use App\Domains\Tracking\Support\Freshness;
use App\Domains\Trip\Models\TerminalVisit;
use App\Domains\Trip\Services\OnboardService;
use App\Domains\Trip\Services\TripStatsService;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Painel de operação da empresa dona dos ônibus. Escopo: só a própria empresa (exceto ocorrências). */
class CompanyOperationsController extends Controller
{
    public function __construct(
        private readonly LivePositionStore $live,
        private readonly OnboardService $onboard,
    ) {}

    /** GET /api/v1/admin/companies/{company}/operations/fleet — todos os ônibus da empresa */
    public function fleet(Company $company): JsonResponse
    {
        $this->authorize('monitorFleet', $company);

        $vehicles = Vehicle::where('company_id', $company->id)->with('defaultLine:id,code')->orderBy('prefix')->get();
        $sessions = OperationalSession::active()->where('company_id', $company->id)
            ->with(['user:id,name', 'variant.line:id,code'])->get()->keyBy('vehicle_id');
        $counts = $this->onboard->counts($sessions->pluck('id')->all());
        $lastVisits = TerminalVisit::where('company_id', $company->id)
            ->where('arrived_at', '>=', now()->subHours(24))
            ->with('terminal:id,name')
            ->latest('arrived_at')->get()->unique('vehicle_id')->keyBy('vehicle_id');

        $data = $vehicles->map(function (Vehicle $v) use ($sessions, $counts, $lastVisits) {
            $s = $sessions->get($v->id);
            $p = $s ? $this->live->get($v->id) : null;
            $visit = $lastVisits->get($v->id);

            return [
                'id' => $v->id,
                'prefix' => $v->prefix,
                'plate' => $v->plate, // visível só para a própria empresa
                'status' => $v->status,
                'capacity' => $v->capacity,
                'is_accessible' => $v->is_accessible,
                'default_line_code' => $v->defaultLine?->code,
                'is_demo' => $v->is_demo,
                'operation' => $s ? [
                    'session_id' => $s->public_id,
                    'operator_id' => $s->user_id,
                    'operator' => $s->user->name,
                    'shift' => $s->shift,
                    'started_at' => $s->started_at->toIso8601ZuluString(),
                    'line_code' => $s->variant->line->code,
                    'direction' => $s->variant->direction,
                    'destination' => $s->variant->destination,
                    'onboard' => OnboardService::present($counts[$s->id] ?? 0, $v->capacity),
                    'position' => $p ? [
                        'lat' => $p->lat, 'lng' => $p->lng, 'speed_kmh' => $p->speedKmh, 'heading' => $p->heading,
                        'recorded_at' => $p->recordedAt->toIso8601ZuluString(),
                        'freshness' => Freshness::classify($p->recordedAt, $p->offlineReplay),
                    ] : null,
                ] : null,
                'last_terminal' => $visit ? [
                    'name' => $visit->terminal->name,
                    'arrived_at' => $visit->arrived_at->toIso8601ZuluString(),
                    'departed_at' => $visit->departed_at?->toIso8601ZuluString(),
                ] : null,
            ];
        });

        return response()->json([
            'data' => $data,
            'summary' => [
                'vehicles' => $vehicles->count(),
                'in_operation' => $sessions->count(),
                'app_users_onboard' => array_sum($counts),
            ],
        ]);
    }

    /** GET /api/v1/admin/companies/{company}/operations/terminal-events?date=YYYY-MM-DD&terminal_id= */
    public function terminalEvents(Request $request, Company $company): JsonResponse
    {
        $this->authorize('monitorFleet', $company);
        $data = $request->validate(['date' => ['nullable', 'date_format:Y-m-d'], 'terminal_id' => ['nullable', 'integer']]);

        $day = CarbonImmutable::parse($data['date'] ?? 'today', ScheduleQuery::TZ)->startOfDay();
        $visits = TerminalVisit::where('company_id', $company->id)
            ->whereBetween('arrived_at', [$day->utc(), $day->endOfDay()->utc()])
            ->when($data['terminal_id'] ?? null, fn ($q, $id) => $q->where('terminal_id', $id))
            ->with(['terminal:id,name', 'vehicle:id,prefix', 'variant.line:id,code'])
            ->orderByDescNullsLast('arrived_at')
            ->limit(500)
            ->get();

        return response()->json([
            'date' => $day->toDateString(),
            'data' => $visits->map(fn (TerminalVisit $v) => [
                'id' => $v->id,
                'terminal_id' => $v->terminal_id,
                'terminal' => $v->terminal->name,
                'vehicle_prefix' => $v->vehicle->prefix,
                'line_code' => $v->variant->line->code,
                'check_in' => $v->arrived_at->toIso8601ZuluString(),
                'check_out' => $v->departed_at?->toIso8601ZuluString(),
                'dwell_min' => $v->departed_at ? round(($v->departed_at->getTimestamp() - $v->arrived_at->getTimestamp()) / 60, 1) : null,
            ]),
        ]);
    }

    /** GET /api/v1/admin/companies/{company}/operations/trip-times?days=30 — tempo médio de percurso */
    public function tripTimes(Request $request, Company $company, TripStatsService $stats): JsonResponse
    {
        $this->authorize('monitorFleet', $company);
        $days = (int) ($request->validate(['days' => ['nullable', 'integer', 'between:1,180']])['days'] ?? 30);

        return response()->json(['days' => $days, 'data' => $stats->forCompany($company->id, $days)]);
    }

    /**
     * GET /api/v1/admin/companies/{company}/operations/occurrences
     * Todas as ocorrências ativas no mapa, de QUALQUER empresa. Nome de quem relatou só aparece
     * quando é da própria empresa; de outras empresas aparece só o nome da empresa.
     */
    public function occurrences(Company $company): JsonResponse
    {
        $this->authorize('monitorFleet', $company);

        $ownIds = Vehicle::where('company_id', $company->id)->pluck('id')->flip();
        $ownPositions = collect($this->live->all())->filter(fn ($p) => $ownIds->has($p->vehicleId));

        $items = Occurrence::active()->with(['company:id,trade_name', 'reporter:id,name', 'line:id,code', 'photos'])->latest()->limit(300)->get()
            ->map(function (Occurrence $o) use ($company, $ownPositions) {
                $own = $o->company_id === $company->id;
                $nearest = $ownPositions->map(fn ($p) => ['prefix' => $p->vehiclePrefix, 'd' => Geo::distanceMeters($o->lat, $o->lng, $p->lat, $p->lng)])
                    ->sortBy('d')->first();

                return [
                    ...$o->toPublicArray(),
                    'urgent' => $o->category->isUrgent(),
                    'own_company' => $own,
                    'reported_by_company' => $o->company?->trade_name,
                    'reporter' => $own ? $o->reporter?->name : null,
                    'photos' => $o->photos->map(fn ($p) => $p->temporaryUrl())->values(),
                    'nearest_own_vehicle' => $nearest ? ['prefix' => $nearest['prefix'], 'distance_m' => (int) round($nearest['d'])] : null,
                ];
            })
            ->sortByDesc(fn ($o) => ($o['own_company'] && $o['urgent'] ? 2 : 0) + ($o['urgent'] ? 1 : 0))
            ->values();

        return response()->json(['data' => $items]);
    }
}
