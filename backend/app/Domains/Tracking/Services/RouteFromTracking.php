<?php

namespace App\Domains\Tracking\Services;

use App\Domains\Tracking\Models\OperationalSession;
use App\Domains\Tracking\Models\VehiclePositionHistory;
use App\Domains\Tracking\Support\RouteTrace;
use App\Domains\Transit\Models\LineVariant;

/**
 * Trajeto da linha gerado pelas viagens reais dos ônibus. Só preenche sentido sem trajeto ou refaz trajeto que ele
 * mesmo gerou; o que veio de fonte oficial ou foi desenhado pela equipe nunca é trocado. Guarda só o caminho e quantas
 * viagens o confirmam, sem veículo nem profissional.
 */
final class RouteFromTracking
{
    public const SOURCE = 'tracking';

    /** Todos os sentidos com operação recente. Devolve quantos trajetos foram gravados. */
    public function run(): int
    {
        $count = 0;
        LineVariant::query()
            ->where(fn ($q) => $q->whereNull('route_geojson')->orWhere('route_source', self::SOURCE))
            ->whereIn('id', $this->sessions()->select('line_variant_id'))
            ->with('line:id,is_demo')
            ->chunkById(50, function ($variants) use (&$count) {
                foreach ($variants as $variant) {
                    $count += $this->build($variant)['status'] === 'updated' ? 1 : 0;
                }
            });

        return $count;
    }

    /** @return array{status: 'updated'|'unchanged'|'protected'|'not_enough', trips: int, needed: int} */
    public function build(LineVariant $variant): array
    {
        $needed = (int) config('onibus.route_from_tracking.min_trips');
        $minLength = (float) config('onibus.route_from_tracking.min_length_m');
        if ($variant->route_geojson && $variant->route_source !== self::SOURCE) {
            return ['status' => 'protected', 'trips' => 0, 'needed' => $needed];
        }

        $trips = $this->trips($variant, $minLength);
        $result = ['trips' => count($trips), 'needed' => $needed];
        $current = $variant->route_geojson['coordinates'] ?? null;
        if ($current && count(array_filter($trips, fn (array $t) => RouteTrace::follows($current, $t))) * 2 >= count($trips)) {
            return ['status' => 'unchanged', ...$result]; // a maioria ainda passa pelo mesmo caminho
        }
        $route = RouteTrace::consensus($trips, $needed, $minLength);
        if (! $route) {
            return ['status' => 'not_enough', ...$result];
        }
        $variant->update([
            'route_geojson' => ['type' => 'LineString', 'coordinates' => $route['coordinates']],
            'route_source' => self::SOURCE, 'route_trips' => $route['trips'], 'route_updated_at' => now(),
        ]);

        return ['status' => 'updated', ...$result];
    }

    /** @return list<list<array{0: float, 1: float}>> */
    private function trips(LineVariant $variant, float $minLength): array
    {
        $ids = $this->sessions()->where('line_variant_id', $variant->id)->where('is_demo', $variant->line->is_demo)
            ->latest('started_at')->limit((int) config('onibus.route_from_tracking.max_trips'))->pluck('id');
        $trips = [];
        foreach ($ids as $id) {
            $points = VehiclePositionHistory::where('operational_session_id', $id)->orderBy('recorded_at')
                ->toBase()->get(['lat', 'lng', 'accuracy_m', 'recorded_at'])
                ->map(fn ($p) => ['lat' => (float) $p->lat, 'lng' => (float) $p->lng, 'accuracy' => $p->accuracy_m === null ? null : (float) $p->accuracy_m, 'at' => (int) strtotime($p->recorded_at)])
                ->all();
            if ($trip = RouteTrace::trip($points, $minLength)) {
                $trips[] = $trip;
            }
        }

        return $trips;
    }

    private function sessions()
    {
        return OperationalSession::query()
            ->whereIn('status', [OperationalSession::STATUS_ENDED, OperationalSession::STATUS_EXPIRED])
            ->where('started_at', '>=', now()->subDays((int) config('onibus.route_from_tracking.days')));
    }
}
