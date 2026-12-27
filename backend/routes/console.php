<?php

use App\Domains\Advertising\Services\AdServer;
use App\Domains\Barbearia\Services\BookingService;
use App\Domains\Barbearia\Store\NuvemshopStore;
use App\Domains\Carangos\Services\CarListingService;
use App\Domains\Carangos\Services\FipeClient;
use App\Domains\Delivery\Services\CommercialService;
use App\Domains\Delivery\Services\DispatchService;
use App\Domains\Delivery\Services\DlNotifier;
use App\Domains\Delivery\Services\OrderService as DeliveryOrderService;
use App\Domains\Delivery\Services\PaymentService as DeliveryPaymentService;
use App\Domains\Gambiras\Services\GambiraListingService;
use App\Domains\Marcenaria\Erp\AutomationService;
use App\Domains\Marcenaria\Services\PlanService;
use App\Domains\Marcenaria\Services\WhatsAppNotifier;
use App\Domains\Mecanica\Services\BookingService as MechanicBookingService;
use App\Domains\Mecanica\Services\GoogleAgenda;
use App\Domains\Mecanica\Services\MeNotifier;
use App\Domains\Messenger\Services\MessengerService;
use App\Domains\News\Services\NewsWorkflow;
use App\Domains\Notification\Models\AppNotification;
use App\Domains\Notification\Models\PassengerAlert;
use App\Domains\Notification\Services\ApproachingAlertService;
use App\Domains\Occurrence\Services\OccurrenceService;
use App\Domains\Pros\Services\ProAvailabilityService;
use App\Domains\Pros\Services\ProBillingService;
use App\Domains\Pros\Services\ProRequestService;
use App\Domains\Radio\Services\RadioHealthMonitor;
use App\Domains\RadioAudience\Services\RadioAudienceService;
use App\Domains\RadioChat\Models\RadioChatMessage;
use App\Domains\RealEstate\Services\ListingService;
use App\Domains\Rides\Services\DriverService;
use App\Domains\Rides\Services\RideService;
use App\Domains\SystemHealth\Services\HealthChecker;
use App\Domains\SystemHealth\Services\HealthRecorder;
use App\Domains\Tracking\Contracts\LivePositionStore;
use App\Domains\Tracking\Events\VehicleWentOffline;
use App\Domains\Tracking\Models\VehiclePositionHistory;
use App\Domains\Tracking\Services\OperationalSessionService;
use App\Domains\Tracking\Services\RouteFromTracking;
use App\Domains\Transit\Services\StopDemandService;
use App\Domains\Trip\Services\OnboardService;
use App\Domains\Tv\Services\ScheduleService;
use App\Domains\Tv\Services\UploadService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

// Remove do mapa posições sem atualização (nunca exibir posição velha como atual)
Schedule::call(function (LivePositionStore $live) {
    foreach ($live->all() as $p) {
        if ($p->recordedAt->lt(now()->subSeconds(config('onibus.tracking.live_ttl')))) {
            $live->forget($p->vehicleId);
            VehicleWentOffline::dispatch($p->vehicleId, $p->lineId, 'stale');
        }
    }
})->everyMinute()->name('tracking:purge-stale-live')->withoutOverlapping();

// Encerra sessões sem sinal (motorista esqueceu de encerrar / celular desligou)
Schedule::call(fn (OperationalSessionService $s) => $s->expireIdle())
    ->everyFiveMinutes()->name('tracking:expire-idle-sessions')->withoutOverlapping();

// Trajeto das linhas gerado pelas viagens reais, antes da limpeza do histórico
Schedule::call(fn (RouteFromTracking $r) => $r->run())->dailyAt('02:30')->name('tracking:line-routes')->withoutOverlapping();

// Retenção LGPD do histórico de posições
Schedule::call(function () {
    VehiclePositionHistory::where('recorded_at', '<', now()->subDays(config('onibus.tracking.history_retention_days')))
        ->limit(50_000)->delete();
})->dailyAt('03:30')->name('tracking:history-retention');

// Ocorrências expiram sozinhas (cada categoria tem sua validade)
Schedule::call(fn (OccurrenceService $s) => $s->expire())
    ->everyMinute()->name('occurrences:expire')->withoutOverlapping();

// Avisos "Estou no ponto" vencidos
Schedule::call(fn (StopDemandService $s) => $s->purgeExpired())
    ->everyFiveMinutes()->name('stops:purge-waits');

// "Estou neste ônibus" vencidos
Schedule::call(fn (OnboardService $s) => $s->purgeExpired())
    ->everyFiveMinutes()->name('onboard:purge');

// Alertas de passageiro vencidos e notificações com mais de 30 dias
Schedule::call(function () {
    PassengerAlert::where('active_until', '<', now()->subDays(7))->delete();
    AppNotification::where('created_at', '<', now()->subDays(30))->delete();
})->daily()->name('alerts:cleanup');

// "Ônibus chegando no meu ponto": avalia a previsão a cada minuto
Schedule::call(fn (ApproachingAlertService $s) => $s->run())
    ->everyMinute()->name('alerts:approaching')->withoutOverlapping();

// LGPD: efetiva pedidos de exclusão após o prazo de análise
Schedule::command('onibus:process-deletions')->dailyAt('04:00');

// Rádio: vigia o AzuraCast e pede reinício da estação se ficar fora do ar
Schedule::call(fn (RadioHealthMonitor $m) => $m->run())
    ->everyMinute()->name('radio:health')->withoutOverlapping();

// Rádio: mensagens do chat com mais de 90 dias são apagadas (LGPD, minimização)
Schedule::call(fn () => RadioChatMessage::where('created_at', '<', now()->subDays(90))->delete())
    ->dailyAt('03:30')->name('radio-chat:purge');

// Notícias: publica as agendadas e encerra o "plantão" depois de 12 h
Schedule::call(fn (NewsWorkflow $w) => $w->tick())
    ->everyMinute()->name('news:tick')->withoutOverlapping();

// Publicidade: ativa campanhas agendadas e encerra as vencidas
Schedule::call(fn (AdServer $s) => $s->lifecycle())
    ->hourly()->name('ads:lifecycle');

// Audiência da rádio: agrega as últimas horas (refaz, pois sessões longas seguem somando tempo)
Schedule::call(function (RadioAudienceService $a) {
    foreach ([1, 2, 3] as $h) {
        $a->rollupHour(CarbonImmutable::now()->subHours($h));
    }
    $a->rollupDay(CarbonImmutable::now(RadioAudienceService::TZ)->toDateString());
})->hourlyAt(5)->name('radio-audience:rollup-hours')->withoutOverlapping();

// Fecha o dia anterior, fecha sessões sem sinal e apaga sessões brutas antigas (agregados ficam)
Schedule::call(function (RadioAudienceService $a) {
    $a->rollupDay(CarbonImmutable::now(RadioAudienceService::TZ)->subDay()->toDateString());
    $a->housekeeping();
})->dailyAt('04:10')->name('radio-audience:daily')->withoutOverlapping();

Schedule::call(fn (RadioAudienceService $a) => $a->housekeeping())->everyTenMinutes()->name('radio-audience:close-idle');

// Saúde do Sistema: batimento do agendador, série histórica (1 por minuto) e limpeza
Schedule::call(function () {
    Cache::forever(HealthChecker::SCHEDULER_KEY, now()->toIso8601String());
    app(HealthRecorder::class)->record();
})->everyMinute()->name('system-health:record')->withoutOverlapping(2);
Schedule::call(fn (HealthRecorder $r) => $r->purge())->dailyAt('04:20')->name('system-health:purge');
// Auditoria do banco (Saúde do Sistema → Banco de dados), depois da limpeza diária
Schedule::command('db:audit')->dailyAt('04:45')->name('system-health:db-audit')->withoutOverlapping(30);

// Messenger: elimina o texto de mensagens apagadas há mais de 30 dias
Schedule::call(fn (MessengerService $m) => $m->purgeDeleted())->dailyAt('04:30')->name('messenger:purge-deleted');

// Imóveis: expira anúncios vencidos e conclui fotos que ficaram sem converter (fila parada)
Schedule::call(fn (ListingService $l) => $l->expire())->hourlyAt(15)->name('imoveis:expire');
Schedule::command('imoveis:webp --pending')->everyTenMinutes()->name('imoveis:webp-pending')->withoutOverlapping();

// Gambiras: expira anúncios vencidos
Schedule::call(fn (GambiraListingService $l) => $l->expire())->hourlyAt(25)->name('gambiras:expire');
Schedule::call(fn (CarListingService $l) => $l->expire())->hourlyAt(35)->name('carangos:expire');
// Carangos: valor FIPE dos anúncios no ar quando sai a tabela do mês
Schedule::call(fn (FipeClient $f) => $f->refreshPublished())->hourlyAt(20)->name('carangos:fipe')->withoutOverlapping();

// Profissionais: pedidos vencidos (devolve créditos de propostas não vistas) e planos vencidos
Schedule::call(fn (ProRequestService $r) => $r->expire())->hourlyAt(40)->name('profissionais:expire-requests');
Schedule::call(fn (ProBillingService $b) => $b->expirePlans())->hourlyAt(45)->name('profissionais:expire-plans');
// "Estou disponível": sem posição nova há alguns minutos (site fechado, sem sinal) → indisponível e posição apagada
Schedule::call(fn (ProAvailabilityService $a) => $a->expire())->everyMinute()->name('profissionais:expire-available')->withoutOverlapping();

// Marceneiros: planos pagos vencidos voltam ao gratuito
Schedule::call(fn (PlanService $p) => $p->expire())->hourlyAt(50)->name('marceneiro:expire-plans');

// Marceneiros ERP (ADR-082): avisos por data (parcela, garantia, material em falta, documentos)
Schedule::call(fn (AutomationService $a) => $a->daily())->dailyAt('07:10')->name('marceneiro:automations')->withoutOverlapping();
Schedule::call(fn (WhatsAppNotifier $w) => $w->process())->everyMinute()->name('marceneiro:whatsapp-outbox')->withoutOverlapping();

// Cultura: notícias por RSS de sites oficiais (cada fonte tem o próprio intervalo; erro aumenta a espera)
// Motorista da Quebrada: pedidos sem resposta expiram; quem parou de mandar sinal sai do radar
Schedule::call(fn (RideService $r) => $r->expireDue())->everyMinute()->name('motorista:expire-requests')->withoutOverlapping();
Schedule::call(fn (DriverService $d) => $d->sweep())->everyFiveMinutes()->name('motorista:sweep-drivers')->withoutOverlapping();
Schedule::command('cultura:news')->everyFifteenMinutes()->name('cultura:news')->withoutOverlapping();
Schedule::command('cultura:news --prune')->dailyAt('04:50')->name('cultura:news-prune');

// Mecânicos da Quebrada (ADR-102): espelho do Google Agenda, lembretes, pedidos sem resposta e retenção de dados
Schedule::call(fn (GoogleAgenda $g) => $g->reconcile())->everyFiveMinutes()->name('mecanicos:google-sync')->withoutOverlapping();
Schedule::call(fn (MechanicBookingService $b) => [$b->remind(), $b->expire()])->everyTenMinutes()->name('mecanicos:reminders')->withoutOverlapping();
Schedule::call(fn (MechanicBookingService $b, MeNotifier $n) => [$b->purgeOld(), $n->prune()])->dailyAt('04:20')->name('mecanicos:retention');

// Delivery Food da Quebrada (ADR-107): ofertas aos entregadores, prazos dos pedidos, conferência dos pagamentos e retenção
Schedule::call(fn (DispatchService $d) => $d->run())->everyThirtySeconds()->name('delivery:dispatch')->withoutOverlapping(5);
Schedule::call(fn (DeliveryPaymentService $p, DeliveryOrderService $o) => [$p->reconcile(), $o->expire()])->everyMinute()->name('delivery:payments')->withoutOverlapping(10);
Schedule::call(fn (DeliveryOrderService $o, DlNotifier $n, CommercialService $c) => [$o->purge(), $n->prune(), $c->endPlans()])->dailyAt('04:40')->name('delivery:retention');

// TV da Quebrada (ADR-103): sinal das transmissões no ar; sem sinal, o site para de dizer que é ao vivo
Schedule::call(fn (ScheduleService $s) => $s->watch())->everyMinute()->name('tv:signal')->withoutOverlapping(5);
Schedule::call(fn (UploadService $s) => $s->sweep())->everyFiveMinutes()->name('tv:uploads')->withoutOverlapping(10);

// Barbeiros da Quebrada (ADR-088): horário com sinal não pago libera a agenda; loja copia os produtos da Nuvemshop
Schedule::call(fn (BookingService $b) => $b->expirePending())->everyFiveMinutes()->name('barbeiros:expire-pending')->withoutOverlapping();
Schedule::call(function (NuvemshopStore $s) {
    if ($s->integration()?->access_token) {
        $s->sync();
    }
})->everyThirtyMinutes()->name('barbeiros:loja-sync')->withoutOverlapping();
