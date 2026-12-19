<?php

namespace App\Domains\Notification\Services;

use App\Domains\Notification\Models\AppNotification;
use App\Domains\Notification\Models\PassengerAlert;
use App\Domains\Notification\Models\PushSubscription;
use App\Domains\Prediction\Services\ArrivalPredictionService;
use App\Domains\Transit\Models\BusStop;
use App\Integrations\Push\PushSender;

/**
 * "Avise quando faltar X minutos para o ônibus chegar no meu ponto".
 * Roda a cada minuto (scheduler): calcula a previsão para cada ponto com alertas ativos e avisa
 * uma vez por ônibus (não repete para o mesmo veículo por 30 min).
 */
final class ApproachingAlertService
{
    public function __construct(
        private readonly ArrivalPredictionService $predictions,
        private readonly PushSender $push,
    ) {}

    public function run(): int
    {
        $sent = 0;
        $alerts = PassengerAlert::where('event', 'approaching')
            ->where('is_active', true)
            ->where('active_until', '>', now())
            ->whereNotNull('bus_stop_id')
            ->get()
            ->groupBy(fn (PassengerAlert $a) => $a->bus_stop_id.'|'.($a->transit_line_id ?? ''));

        foreach ($alerts as $group) {
            $first = $group->first();
            $stop = BusStop::find($first->bus_stop_id);
            if (! $stop) {
                continue;
            }
            $arrivals = $this->predictions->forStop($stop, $first->transit_line_id)['arrivals'];
            if (! $arrivals) {
                continue;
            }

            foreach ($group as $alert) {
                $match = collect($arrivals)->first(fn ($a) => $a['eta_min'] <= ($alert->minutes_before ?? 5)
                    && ! ($a['vehicle_id'] === $alert->last_notified_vehicle_id && $alert->last_triggered_at?->gt(now()->subMinutes(30))));
                if (! $match) {
                    continue;
                }

                $title = $match['arriving']
                    ? "Ônibus {$match['line_code']} chegando em {$stop->name}"
                    : "Ônibus {$match['line_code']} a ~{$match['eta_min']} min de {$stop->name}";
                $body = "→ {$match['destination']} · ônibus {$match['vehicle_prefix']} · entre {$match['eta_range_min'][0]} e {$match['eta_range_min'][1]} min (estimativa).";
                $url = '/mapa?linha='.$match['line_id'].'&onibus='.$match['vehicle_id'];

                AppNotification::create([
                    'device_hash' => $alert->device_hash, 'type' => 'passenger_approaching', 'title' => $title, 'body' => $body,
                    'data' => ['alert_id' => $alert->id, 'url' => $url, 'vehicle_id' => $match['vehicle_id']],
                ]);
                if ($this->push->isEnabled()) {
                    $this->push->send(PushSubscription::where('device_hash', $alert->device_hash)->get(), $title, $body, $url);
                }

                $alert->forceFill([
                    'triggered_count' => $alert->triggered_count + 1,
                    'last_triggered_at' => now(),
                    'last_notified_vehicle_id' => $match['vehicle_id'],
                    'is_active' => $alert->repeat,
                ])->save();
                $sent++;
            }
        }

        return $sent;
    }
}
