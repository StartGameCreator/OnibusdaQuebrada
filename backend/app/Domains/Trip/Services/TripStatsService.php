<?php

namespace App\Domains\Trip\Services;

use App\Domains\Trip\Models\Trip;
use Carbon\CarbonImmutable;

/** Tempo médio de percurso por linha/sentido e por período do dia (horário de Brasília). */
final class TripStatsService
{
    private const PERIODS = [
        'madrugada' => [0, 5],
        'pico_manha' => [6, 8],
        'entre_picos' => [9, 15],
        'pico_tarde' => [16, 19],
        'noite' => [20, 23],
    ];

    public function forCompany(int $companyId, int $days = 30): array
    {
        $trips = Trip::where('company_id', $companyId)
            ->where('departed_at', '>=', now()->subDays($days))
            ->with(['line:id,code,name', 'variant:id,direction,origin,destination', 'origin:id,name', 'destination:id,name'])
            ->get();

        return $trips->groupBy('line_variant_id')->map(function ($group) {
            $first = $group->first();
            $durations = $group->pluck('duration_s')->sort()->values();

            $byPeriod = [];
            foreach (self::PERIODS as $name => [$from, $to]) {
                $p = $group->filter(function (Trip $t) use ($from, $to) {
                    $h = (int) CarbonImmutable::parse($t->departed_at)->setTimezone('America/Sao_Paulo')->format('G');

                    return $h >= $from && $h <= $to;
                });
                $byPeriod[$name] = $p->isEmpty() ? null : ['trips' => $p->count(), 'avg_min' => round($p->avg('duration_s') / 60, 1)];
            }

            return [
                'line_id' => $first->transit_line_id,
                'line_code' => $first->line?->code,
                'variant_id' => $first->line_variant_id,
                'direction' => $first->variant?->direction,
                'route' => ($first->origin?->name ?? '?').' → '.($first->destination?->name ?? '?'),
                'trips' => $durations->count(),
                'avg_min' => round($durations->avg() / 60, 1),
                'median_min' => round($this->median($durations->all()) / 60, 1),
                'min_min' => round($durations->first() / 60, 1),
                'max_min' => round($durations->last() / 60, 1),
                'by_period' => $byPeriod,
            ];
        })->values()->sortBy('line_code')->values()->all();
    }

    private function median(array $sorted): float
    {
        $n = count($sorted);
        if ($n === 0) {
            return 0.0;
        }
        $mid = intdiv($n, 2);

        return $n % 2 ? (float) $sorted[$mid] : ($sorted[$mid - 1] + $sorted[$mid]) / 2;
    }
}
