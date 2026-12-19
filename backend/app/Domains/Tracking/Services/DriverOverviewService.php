<?php

namespace App\Domains\Tracking\Services;

use App\Domains\Fleet\Models\Vehicle;
use App\Domains\Geolocation\Support\Geo;
use App\Domains\Occurrence\Models\Occurrence;
use App\Domains\Tracking\Contracts\LivePositionStore;
use App\Domains\Tracking\Data\LivePosition;
use App\Domains\Tracking\Models\OperationalSession;
use App\Domains\Tracking\Support\Freshness;
use App\Domains\Transit\Models\BusStop;
use App\Domains\Transit\Models\LineVariant;
use App\Domains\Transit\Services\StopDemandService;

/**
 * Tudo que a tela do motorista mostra durante a operação, numa única chamada:
 * rota da própria linha e das linhas da empresa, ônibus da empresa ao vivo,
 * passageiros aguardando nos pontos da rota e ocorrências perto da rota.
 */
final class DriverOverviewService
{
    public function __construct(
        private readonly LivePositionStore $live,
        private readonly StopDemandService $demand,
    ) {}

    public function build(OperationalSession $session): array
    {
        $session->loadMissing(['variant.line', 'variant.stops']);
        $variant = $session->variant;
        $route = $variant->route_geojson['coordinates'] ?? [];
        $me = $this->live->get($session->vehicle_id);

        return [
            'route' => [
                'line_id' => $variant->transit_line_id,
                'line_code' => $variant->line->code,
                'variant_id' => $variant->id,
                'destination' => $variant->destination,
                'coordinates' => $route,
            ],
            'company_routes' => $this->companyRoutes($session, $variant->id),
            'stops' => $this->stops($variant),
            'fleet' => $this->fleet($session),
            'occurrences' => $this->occurrences($route, $me),
            'generated_at' => now()->toIso8601ZuluString(),
        ];
    }

    private function companyRoutes(OperationalSession $session, int $ownVariantId): array
    {
        return LineVariant::query()
            ->whereNotNull('route_geojson')
            ->where('id', '!=', $ownVariantId)
            ->whereHas('line', fn ($q) => $q->where('company_id', $session->company_id)->where('is_active', true))
            ->with('line:id,code,color')
            ->limit(60)
            ->get()
            ->map(fn (LineVariant $v) => [
                'line_code' => $v->line->code,
                'direction' => $v->direction,
                'color' => $v->line->color,
                'coordinates' => $v->route_geojson['coordinates'] ?? [],
            ])
            ->all();
    }

    private function stops(LineVariant $variant): array
    {
        $stops = $variant->stops;
        $counts = $this->demand->counts($stops->pluck('id')->all(), $variant->transit_line_id);

        return $stops->map(fn (BusStop $s) => [
            'id' => $s->id,
            'name' => $s->name,
            'sequence' => $s->pivot->sequence,
            'lat' => $s->lat,
            'lng' => $s->lng,
            'waiting' => StopDemandService::present($counts[$s->id] ?? 0),
        ])->values()->all();
    }

    /** Ônibus da mesma empresa em operação (sem dados pessoais dos colegas). */
    private function fleet(OperationalSession $session): array
    {
        $companyVehicles = Vehicle::where('company_id', $session->company_id)->pluck('id')->flip();

        return collect($this->live->all())
            ->filter(fn (LivePosition $p) => $companyVehicles->has($p->vehicleId) && $p->vehicleId !== $session->vehicle_id)
            ->map(fn (LivePosition $p) => [
                'vehicle_id' => $p->vehicleId,
                'prefix' => $p->vehiclePrefix,
                'line_code' => $p->lineCode,
                'direction' => $p->direction,
                'lat' => $p->lat,
                'lng' => $p->lng,
                'heading' => $p->heading,
                'recorded_at' => $p->recordedAt->toIso8601ZuluString(),
                'freshness' => Freshness::classify($p->recordedAt, $p->offlineReplay),
            ])
            ->values()
            ->all();
    }

    /** Ocorrências ativas a até N metros da rota (ou num raio de 3 km do ônibus, se a linha não tem trajeto). */
    private function occurrences(array $route, ?LivePosition $me): array
    {
        $radius = (float) config('onibus.occurrences.route_alert_radius_m');

        if ($route) {
            $lats = array_column($route, 1);
            $lngs = array_column($route, 0);
            $pad = $radius / 111_000;
            $query = Occurrence::active()
                ->whereBetween('lat', [min($lats) - $pad, max($lats) + $pad])
                ->whereBetween('lng', [min($lngs) - $pad, max($lngs) + $pad]);
            $inRange = fn (Occurrence $o) => Geo::distanceToPolylineMeters($o->lat, $o->lng, $route) <= $radius;
        } elseif ($me) {
            $query = Occurrence::active()->near($me->lat, $me->lng, 3000);
            $inRange = fn (Occurrence $o) => Geo::distanceMeters($me->lat, $me->lng, $o->lat, $o->lng) <= 3000;
        } else {
            return [];
        }

        return $query->with('line:id,code')->latest()->limit(200)->get()
            ->filter($inRange)
            ->map(fn (Occurrence $o) => [
                ...$o->toPublicArray(),
                'distance_m' => $me ? (int) round(Geo::distanceMeters($me->lat, $me->lng, $o->lat, $o->lng)) : null,
            ])
            ->sortBy(fn ($o) => $o['distance_m'] ?? PHP_INT_MAX)
            ->values()
            ->all();
    }
}
