<?php

namespace App\Domains\Trip\Services;

use App\Domains\Geolocation\Support\Geo;
use App\Domains\Notification\Services\TerminalAlertDispatcher;
use App\Domains\Tracking\Data\PositionSample;
use App\Domains\Tracking\Models\OperationalSession;
use App\Domains\Transit\Models\Terminal;
use App\Domains\Trip\Models\TerminalVisit;
use App\Domains\Trip\Models\Trip;
use Illuminate\Support\Facades\Cache;

/**
 * Detecta check-in (entrada) e check-out (saída) de terminais/rodoviárias pelas posições aceitas,
 * com histerese para não "piscar" na borda da cerca. Ao chegar num terminal diferente do último
 * de onde saiu, registra uma viagem com a duração do percurso.
 */
final class TerminalVisitTracker
{
    public function __construct(private readonly TerminalAlertDispatcher $alerts) {}

    /** @param list<PositionSample> $samples amostras aceitas, em ordem cronológica */
    public function process(OperationalSession $session, array $samples): void
    {
        if (! $samples) {
            return;
        }

        $radius = (float) config('onibus.terminals.geofence_radius_m');
        $exit = $radius + (float) config('onibus.terminals.exit_hysteresis_m');
        $terminals = $this->terminals($session->is_demo);
        if (! $terminals) {
            return;
        }

        $open = TerminalVisit::where('operational_session_id', $session->id)->whereNull('departed_at')->latest('arrived_at')->first();

        foreach ($samples as $s) {
            if ($open) {
                $t = $terminals[$open->terminal_id] ?? null;
                if ($t && Geo::distanceMeters($s->lat, $s->lng, $t['lat'], $t['lng']) > $exit) {
                    $open->update(['departed_at' => $s->recordedAt]); // check-out
                    $this->alerts->dispatch($open, 'departure', $s->recordedAt);
                    $open = null;
                }

                continue;
            }

            $inside = $this->nearest($s, $terminals, $radius);
            if ($inside) {
                $open = TerminalVisit::create([
                    'operational_session_id' => $session->id,
                    'vehicle_id' => $session->vehicle_id,
                    'company_id' => $session->company_id,
                    'terminal_id' => $inside,
                    'line_variant_id' => $session->line_variant_id,
                    'arrived_at' => $s->recordedAt, // check-in
                    'is_demo' => $session->is_demo,
                ]);
                $this->recordTrip($session, $open);
                $this->alerts->dispatch($open, 'arrival', $s->recordedAt);
            }
        }
    }

    /** Fecha a visita aberta quando a operação termina dentro do terminal. */
    public function closeOpen(OperationalSession $session): void
    {
        TerminalVisit::where('operational_session_id', $session->id)->whereNull('departed_at')
            ->update(['departed_at' => $session->ended_at ?? now()]);
    }

    private function recordTrip(OperationalSession $session, TerminalVisit $arrival): void
    {
        $previous = TerminalVisit::where('operational_session_id', $session->id)
            ->where('id', '!=', $arrival->id)
            ->whereNotNull('departed_at')
            ->latest('departed_at')
            ->first();

        if (! $previous || $previous->terminal_id === $arrival->terminal_id) {
            return; // saiu e voltou ao mesmo terminal (manobra) — não é percurso
        }

        $duration = $arrival->arrived_at->getTimestamp() - $previous->departed_at->getTimestamp();
        if ($duration < config('onibus.terminals.min_trip_s') || $duration > config('onibus.terminals.max_trip_s')) {
            return;
        }

        $session->loadMissing('variant');
        Trip::create([
            'operational_session_id' => $session->id,
            'vehicle_id' => $session->vehicle_id,
            'company_id' => $session->company_id,
            'transit_line_id' => $session->variant->transit_line_id,
            'line_variant_id' => $session->line_variant_id,
            'origin_terminal_id' => $previous->terminal_id,
            'destination_terminal_id' => $arrival->terminal_id,
            'departed_at' => $previous->departed_at,
            'arrived_at' => $arrival->arrived_at,
            'duration_s' => $duration,
            'is_demo' => $session->is_demo,
        ]);
    }

    /** @return array<int, array{lat: float, lng: float}> */
    private function terminals(bool $demo): array
    {
        return Cache::remember('onibus:terminals:'.($demo ? 'demo' : 'real'), 600, fn () => Terminal::where('is_demo', $demo)
            ->get(['id', 'lat', 'lng'])
            ->mapWithKeys(fn ($t) => [$t->id => ['lat' => (float) $t->lat, 'lng' => (float) $t->lng]])
            ->all());
    }

    private function nearest(PositionSample $s, array $terminals, float $radius): ?int
    {
        $best = null;
        $bestD = INF;
        foreach ($terminals as $id => $t) {
            $d = Geo::distanceMeters($s->lat, $s->lng, $t['lat'], $t['lng']);
            if ($d <= $radius && $d < $bestD) {
                [$best, $bestD] = [$id, $d];
            }
        }

        return $best;
    }
}
