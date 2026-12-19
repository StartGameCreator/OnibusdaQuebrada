<?php

namespace App\Domains\Prediction\Services;

use App\Domains\Geolocation\Support\Geo;
use App\Domains\Schedule\Services\ScheduleQuery;
use App\Domains\Tracking\Contracts\LivePositionStore;
use App\Domains\Tracking\Data\LivePosition;
use App\Domains\Tracking\Models\OperationalSession;
use App\Domains\Tracking\Models\VehiclePositionHistory;
use App\Domains\Tracking\Support\Freshness;
use App\Domains\Transit\Models\BusStop;
use App\Domains\Transit\Models\LineVariant;

/**
 * Previsão de chegada (ETA) ao ponto — Fase 1 do modelo:
 *   distância restante PELO ITINERÁRIO ÷ velocidade média recente do próprio ônibus
 *   + tempo médio de parada em cada ponto intermediário,
 * com faixa de incerteza. Só usa posições com até 2 min. Nunca é horário garantido.
 * Sem ônibus ao vivo, informa as próximas partidas PROGRAMADAS do terminal.
 */
final class ArrivalPredictionService
{
    public function __construct(
        private readonly LivePositionStore $live,
        private readonly ScheduleQuery $schedules,
    ) {}

    public function forStop(BusStop $stop, ?int $lineId = null): array
    {
        $cfg = config('onibus.prediction');

        $variants = LineVariant::query()
            ->whereHas('stops', fn ($q) => $q->where('bus_stops.id', $stop->id))
            ->when($lineId, fn ($q) => $q->where('transit_line_id', $lineId))
            ->with(['line:id,code,name,is_demo', 'stops'])
            ->get()
            ->filter(fn (LineVariant $v) => ! app()->isProduction() || ! $v->line->is_demo)
            ->keyBy('id');

        $live = collect($this->live->all())
            ->filter(fn (LivePosition $p) => $variants->has($p->variantId))
            ->filter(fn (LivePosition $p) => $p->recordedAt->gt(now()->subSeconds(config('onibus.tracking.freshness.delayed'))));

        $sessionIds = OperationalSession::whereIn('public_id', $live->pluck('sessionId'))->pluck('id', 'public_id');

        $arrivals = [];
        foreach ($live as $p) {
            $variant = $variants[$p->variantId];
            $coords = $variant->route_geojson['coordinates'] ?? [];
            if (count($coords) < 2) {
                continue;
            }

            $stopAt = Geo::projectOnPolyline($stop->lat, $stop->lng, $coords);
            $busAt = Geo::projectOnPolyline($p->lat, $p->lng, $coords);

            if ($busAt['offset'] > $cfg['max_off_route_m']) {
                continue; // ônibus fora do itinerário (desvio): não arrisca previsão
            }
            $remaining = $stopAt['along'] - $busAt['along'];
            if ($remaining < -$cfg['passed_tolerance_m']) {
                continue; // já passou deste ponto
            }
            $remaining = max(0.0, $remaining);

            $speedKmh = $this->recentSpeed($sessionIds[$p->sessionId] ?? null, $p);
            $intermediate = $variant->stops->filter(function ($s) use ($coords, $busAt, $stopAt) {
                $a = Geo::projectOnPolyline($s->lat, $s->lng, $coords)['along'];

                return $a > $busAt['along'] + 30 && $a < $stopAt['along'] - 30;
            })->count();

            $seconds = $remaining / ($speedKmh / 3.6) + $intermediate * $cfg['dwell_seconds'];
            $margin = max(60.0, $seconds * $cfg['uncertainty']);

            $arrivals[] = [
                'kind' => 'live',
                'vehicle_id' => $p->vehicleId,
                'vehicle_prefix' => $p->vehiclePrefix,
                'vehicle_accessible' => $p->vehicleAccessible,
                'line_id' => $p->lineId,
                'line_code' => $p->lineCode,
                'destination' => $p->destination,
                'distance_m' => (int) round($remaining),
                'stops_away' => $intermediate,
                'eta_min' => (int) max(0, round($seconds / 60)),
                'eta_range_min' => [(int) max(0, floor(($seconds - $margin) / 60)), (int) ceil(($seconds + $margin) / 60)],
                'arriving' => $remaining < 150,
                'speed_used_kmh' => round($speedKmh, 1),
                'position_recorded_at' => $p->recordedAt->toIso8601ZuluString(),
                'freshness' => Freshness::classify($p->recordedAt, $p->offlineReplay),
                'is_demo' => $p->isDemo,
            ];
        }

        usort($arrivals, fn ($a, $b) => $a['eta_min'] <=> $b['eta_min']);

        $next = $this->schedules->nextDepartures($variants->keys()->all());
        $scheduled = [];
        foreach ($next as $variantId => $times) {
            $v = $variants[$variantId];
            $scheduled[] = [
                'kind' => 'scheduled',
                'line_id' => $v->transit_line_id,
                'line_code' => $v->line->code,
                'origin' => $v->origin,
                'destination' => $v->destination,
                'departures' => $times,
            ];
        }

        return [
            'stop' => ['id' => $stop->id, 'name' => $stop->name],
            'arrivals' => $arrivals,
            'scheduled' => $scheduled,
            'disclaimer' => 'Estimativa calculada pela posição e velocidade recentes do ônibus. Pode variar com trânsito e paradas.',
            'generated_at' => now()->toIso8601ZuluString(),
        ];
    }

    /** Média das velocidades registradas nos últimos minutos da viagem, limitada a valores urbanos plausíveis. */
    private function recentSpeed(?int $sessionId, LivePosition $p): float
    {
        $cfg = config('onibus.prediction');
        $avg = $sessionId
            ? VehiclePositionHistory::where('operational_session_id', $sessionId)
                ->where('recorded_at', '>=', now()->subMinutes($cfg['speed_window_min']))
                ->whereNotNull('speed_kmh')
                ->avg('speed_kmh')
            : null;

        $speed = $avg ?: (($p->speedKmh ?? 0) > 5 ? $p->speedKmh : $cfg['default_speed_kmh']);

        return max($cfg['min_speed_kmh'], min($cfg['max_speed_kmh'], (float) $speed));
    }
}
