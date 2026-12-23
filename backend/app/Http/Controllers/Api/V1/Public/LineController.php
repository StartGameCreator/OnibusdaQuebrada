<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Domains\Schedule\Services\ScheduleQuery;
use App\Domains\Transit\Models\LineVariant;
use App\Domains\Transit\Models\TransitLine;
use App\Domains\Transit\Services\StopDemandService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LineController extends Controller
{
    /** GET /api/v1/lines?q=&municipality_id=&page= */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:60'],
            'municipality_id' => ['nullable', 'integer'],
        ]);

        $q = trim((string) $request->query('q'));

        $page = TransitLine::query()
            ->publiclyVisible()
            ->with(['company:id,trade_name', 'municipality:id,name', 'variants' => fn ($q) => $q->select('id', 'transit_line_id', 'direction', 'origin', 'destination')->orderBy('direction')->orderBy('id')])
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->whereLikeText('code', $q.'%')
                ->orWhereLikeText('name', '%'.$q.'%')))
            ->when($request->filled('municipality_id'), fn ($query) => $query->where('municipality_id', $request->integer('municipality_id')))
            ->orderBy('code')
            ->paginate(30);

        return response()->json([
            'data' => collect($page->items())->map(fn (TransitLine $l) => $this->summary($l)),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** GET /api/v1/lines/{line} — detalhes, sentidos e horários por calendário */
    public function show(TransitLine $line, StopDemandService $demand, ScheduleQuery $scheduleQuery): JsonResponse
    {
        abort_unless(TransitLine::publiclyVisible()->whereKey($line->id)->exists(), 404);

        $line->load([
            'company:id,trade_name',
            'municipality:id,name',
            // sem ORDER BY o PostgreSQL devolve os sentidos em qualquer ordem (linha atualizada vai para o fim)
            'variants' => fn ($q) => $q->orderBy('direction')->orderBy('id'),
            // tabela com validade vencida não aparece ao passageiro
            'variants.schedules' => fn ($q) => $q->whereHas('calendar', fn ($c) => $c->whereNull('ends_on')->orWhereDate('ends_on', '>=', now(ScheduleQuery::TZ)->toDateString()))
                ->orderBy('departure_time'),
            'variants.schedules.calendar',
            'variants.stops',
        ]);

        $next = $scheduleQuery->nextDepartures($line->variants->pluck('id')->all(), 5);
        $counts = $demand->counts($line->variants->flatMap->stops->pluck('id')->unique()->values()->all(), $line->id);

        return response()->json(['data' => [
            ...$this->summary($line),
            'fare_info' => $line->fare_info,
            'accessibility_info' => $line->accessibility_info,
            'notice' => $line->notice,
            'variants' => $line->variants->map(fn (LineVariant $v) => [
                'id' => $v->id,
                'direction' => $v->direction,
                'direction_label' => $v->directionLabel(),
                'origin' => $v->origin,
                'destination' => $v->destination,
                'headsign' => $v->headsign,
                'itinerary_text' => $v->itinerary_text,
                'route' => $v->route_geojson,
                'route_source' => $v->route_source,
                'next_departures' => $next[$v->id] ?? [],
                'stops' => $v->stops->map(fn ($s) => [
                    'id' => $s->id,
                    'name' => $s->name,
                    'lat' => $s->lat,
                    'lng' => $s->lng,
                    'is_accessible' => $s->is_accessible,
                    'waiting' => StopDemandService::present($counts[$s->id] ?? 0),
                ])->values(),
                'schedules' => $v->schedules->groupBy(fn ($s) => $s->calendar->code)->sortBy(fn ($group) => $group->first()->calendar->displayOrder())->map(fn ($group) => [
                    'calendar' => $group->first()->calendar->name,
                    'departures' => $group->map(fn ($s) => substr((string) $s->departure_time, 0, 5))->values(),
                    'validation_status' => $group->contains('validation_status', 'pending') ? 'pending' : 'validated',
                ])->values(),
            ]),
        ]]);
    }

    private function summary(TransitLine $l): array
    {
        return [
            'id' => $l->id,
            'code' => $l->code,
            'name' => $l->name,
            'company' => $l->company?->trade_name,
            'municipality' => $l->municipality?->name,
            'service_type' => $l->service_type,
            'color' => $l->color,
            'variants' => $l->variants->map(fn ($v) => [
                'id' => $v->id, 'direction' => $v->direction, 'origin' => $v->origin, 'destination' => $v->destination,
            ]),
            'provenance' => [
                'source' => $l->source,
                'updated_at' => $l->source_updated_at?->toIso8601String(),
                'validation_status' => $l->validation_status,
            ],
            'is_demo' => $l->is_demo,
        ];
    }
}
