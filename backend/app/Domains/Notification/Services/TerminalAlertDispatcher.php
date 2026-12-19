<?php

namespace App\Domains\Notification\Services;

use App\Domains\Communication\Services\CompanyMessagingService;
use App\Domains\Company\Models\Company;
use App\Domains\Notification\Models\AppNotification;
use App\Domains\Notification\Models\CompanyAlertRule;
use App\Domains\Notification\Models\PassengerAlert;
use App\Domains\Notification\Models\PushSubscription;
use App\Domains\Tracking\Models\OperationalSession;
use App\Domains\Trip\Models\TerminalVisit;
use App\Integrations\Push\PushSender;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Disparado quando um ônibus chega (check-in) ou sai (check-out) de um terminal/rodoviária:
 *  - regras da empresa → mensagem automática ao motorista e/ou aviso na central;
 *  - alertas de passageiros → notificação no app (e Web Push, se configurado).
 * Falhas aqui nunca interrompem o rastreamento.
 */
final class TerminalAlertDispatcher
{
    public function __construct(
        private readonly CompanyMessagingService $messaging,
        private readonly PushSender $push,
    ) {}

    public function dispatch(TerminalVisit $visit, string $event, CarbonInterface $at): void
    {
        try {
            $visit->loadMissing(['terminal:id,name', 'vehicle:id,prefix', 'variant.line:id,code']);
            $this->companyRules($visit, $event, $at);
            $this->passengerAlerts($visit, $event, $at);
        } catch (Throwable $e) {
            report($e);
            Log::warning('Falha ao disparar alertas de terminal', ['visit' => $visit->id, 'error' => $e->getMessage()]);
        }
    }

    private function vars(TerminalVisit $v, CarbonInterface $at): array
    {
        return [
            '{prefixo}' => $v->vehicle->prefix,
            '{linha}' => $v->variant->line->code,
            '{destino}' => $v->variant->destination,
            '{terminal}' => $v->terminal->name,
            '{hora}' => $at->copy()->setTimezone('America/Sao_Paulo')->format('H:i'),
        ];
    }

    private function companyRules(TerminalVisit $visit, string $event, CarbonInterface $at): void
    {
        $lineId = $visit->variant->transit_line_id;
        $rules = CompanyAlertRule::where('company_id', $visit->company_id)
            ->where('event', $event)
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('terminal_id')->orWhere('terminal_id', $visit->terminal_id))
            ->where(fn ($q) => $q->whereNull('transit_line_id')->orWhere('transit_line_id', $lineId))
            ->get();

        if ($rules->isEmpty()) {
            return;
        }

        $company = Company::find($visit->company_id);
        $driverId = OperationalSession::whereKey($visit->operational_session_id)->value('user_id');
        $vars = $this->vars($visit, $at);
        $verb = $event === 'arrival' ? 'chegou a' : 'saiu de';

        foreach ($rules as $rule) {
            $text = strtr($rule->message, $vars);

            if ($rule->notify_driver && $driverId) {
                $this->messaging->sendAutomatic($company, $driverId, $text);
            }
            if ($rule->notify_company) {
                AppNotification::create([
                    'company_id' => $company->id,
                    'type' => 'terminal_'.$event,
                    'title' => "Ônibus {$vars['{prefixo}']} {$verb} {$vars['{terminal}']} às {$vars['{hora}']}",
                    'body' => $text,
                    'data' => ['rule_id' => $rule->id, 'visit_id' => $visit->id, 'vehicle_id' => $visit->vehicle_id],
                ]);
            }
            $rule->increment('triggered_count', 1, ['last_triggered_at' => now()]);
        }
    }

    private function passengerAlerts(TerminalVisit $visit, string $event, CarbonInterface $at): void
    {
        $line = $visit->variant->line;
        $destination = mb_strtolower($visit->variant->destination);

        $alerts = PassengerAlert::where('terminal_id', $visit->terminal_id)
            ->where('event', $event)
            ->where('is_active', true)
            ->where('active_until', '>', now())
            ->where(fn ($q) => $q->whereNull('transit_line_id')->orWhere('transit_line_id', $line->id))
            ->get()
            ->filter(fn (PassengerAlert $a) => $a->destination === null || mb_strtolower($a->destination) === $destination);

        if ($alerts->isEmpty()) {
            return;
        }

        $vars = $this->vars($visit, $at);
        $title = $event === 'departure'
            ? "Ônibus {$vars['{linha}']} → {$vars['{destino}']} saiu de {$vars['{terminal}']}"
            : "Ônibus {$vars['{linha}']} → {$vars['{destino}']} chegou a {$vars['{terminal}']}";
        $body = ($event === 'departure' ? 'Saída' : 'Chegada')." às {$vars['{hora}']} · ônibus {$vars['{prefixo}']}. Horário detectado pelo GPS do veículo.";
        $url = '/mapa?linha='.$line->id.'&onibus='.$visit->vehicle_id;

        foreach ($alerts as $alert) {
            AppNotification::create([
                'device_hash' => $alert->device_hash,
                'type' => 'passenger_terminal_'.$event,
                'title' => $title,
                'body' => $body,
                'data' => ['alert_id' => $alert->id, 'url' => $url, 'vehicle_id' => $visit->vehicle_id, 'line_id' => $line->id],
            ]);

            if ($this->push->isEnabled()) {
                $this->push->send(PushSubscription::where('device_hash', $alert->device_hash)->get(), $title, $body, $url);
            }

            $alert->forceFill([
                'triggered_count' => $alert->triggered_count + 1,
                'last_triggered_at' => now(),
                'is_active' => $alert->repeat, // "uma vez": desativa após avisar
            ])->save();
        }
    }
}
