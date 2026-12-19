<?php

namespace App\Console\Commands;

use App\Domains\Fleet\Models\Vehicle;
use App\Domains\Geolocation\Support\Geo;
use App\Domains\Identity\Models\User;
use App\Domains\Tracking\Data\PositionSample;
use App\Domains\Tracking\Models\OperationalSession;
use App\Domains\Tracking\Services\OperationalSessionService;
use App\Domains\Tracking\Services\PositionIngestionService;
use App\Domains\Transit\Models\LineVariant;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Simulador de veículos para desenvolvimento e homologação.
 * Opera SOMENTE veículos e linhas com is_demo = true e nunca roda em produção.
 */
class SimulateVehiclesCommand extends Command
{
    protected $signature = 'onibus:simulate
        {--interval=5 : segundos entre posições}
        {--duration=600 : duração total em segundos}
        {--speed=35 : velocidade média simulada (km/h)}';

    protected $description = 'Simula ônibus de DEMONSTRAÇÃO percorrendo itinerários demo';

    public function handle(OperationalSessionService $sessions, PositionIngestionService $ingestion): int
    {
        if (app()->isProduction() || ! config('onibus.simulator.enabled')) {
            $this->error('Simulador desabilitado (produção ou ONIBUS_SIMULATOR_ENABLED=false).');

            return self::FAILURE;
        }

        $operator = User::where('email', 'simulador@demo.onibusdaquebrada.local')->first();
        if (! $operator) {
            $this->error('Usuário do simulador não encontrado. Rode: php artisan db:seed --class=DemoSeeder');

            return self::FAILURE;
        }

        $vehicles = Vehicle::where('is_demo', true)->operable()->whereNotNull('default_line_id')->get();
        $runs = [];

        foreach ($vehicles as $i => $vehicle) {
            $variant = LineVariant::where('transit_line_id', $vehicle->default_line_id)->whereNotNull('route_geojson')
                ->orderBy('direction')->skip($i % 2)->first()
                ?? LineVariant::where('transit_line_id', $vehicle->default_line_id)->whereNotNull('route_geojson')->first();
            if (! $variant) {
                continue;
            }

            OperationalSession::active()->where('vehicle_id', $vehicle->id)->get()->each(fn ($s) => $sessions->end($s, 'simulator_restart'));

            // Cada veículo simulado usa uma sessão própria; a chave única por usuário é liberada
            // encerrando a anterior (replace) — por isso cada veículo tem seu próprio operador demo.
            $user = User::firstOrCreate(
                ['email' => "simulador+{$vehicle->id}@demo.onibusdaquebrada.local"],
                ['name' => "Operador Demo {$vehicle->prefix}", 'status' => 'active'],
            );
            $user->memberships()->firstOrCreate(['company_id' => $vehicle->company_id], ['position' => 'driver', 'status' => 'approved']);
            $user->roles()->syncWithoutDetaching($operator->roles->pluck('id'));

            $session = $sessions->start($user->fresh(), $vehicle->id, $variant->id, 'morning', 'simulator', 'simulador', true);
            $coords = $variant->route_geojson['coordinates'];
            $runs[] = ['session' => $session, 'coords' => $coords, 'seg' => 0, 'offset' => ($i * 400.0)];
            $this->line("▶ {$vehicle->prefix} na linha {$variant->line->code} (sentido {$variant->directionLabel()})");
        }

        if (! $runs) {
            $this->warn('Nenhum veículo demo com itinerário. Rode o DemoSeeder.');

            return self::FAILURE;
        }

        $interval = max(1, (int) $this->option('interval'));
        $stepMeters = ((float) $this->option('speed') / 3.6) * $interval;
        $until = time() + (int) $this->option('duration');

        while (time() < $until) {
            foreach ($runs as &$run) {
                [$lat, $lng, $heading] = $this->advance($run, $stepMeters);
                $ingestion->ingest($run['session']->refresh(), [new PositionSample(
                    lat: $lat, lng: $lng, recordedAt: CarbonImmutable::now('UTC'),
                    accuracyM: 8.0, speedKmh: (float) $this->option('speed'), heading: $heading,
                )]);
            }
            unset($run);
            $this->output->write('.');
            sleep($interval);
        }

        foreach ($runs as $run) {
            $sessions->end($run['session']->refresh(), 'user');
        }
        $this->newLine();
        $this->info('Simulação encerrada.');

        return self::SUCCESS;
    }

    /** Avança a distância indicada ao longo da polilinha; no fim, inverte o sentido. Retorna [lat, lng, rumo]. */
    private function advance(array &$run, float $meters): array
    {
        $run['offset'] += $meters;

        while (true) {
            $a = $run['coords'][$run['seg']];
            $b = $run['coords'][$run['seg'] + 1];
            $segLen = Geo::distanceMeters($a[1], $a[0], $b[1], $b[0]);
            if ($run['offset'] <= $segLen) {
                break;
            }
            $run['offset'] -= $segLen;
            $run['seg']++;
            if ($run['seg'] >= count($run['coords']) - 1) {
                $run['coords'] = array_reverse($run['coords']);
                $run['seg'] = 0;
            }
        }

        $bearing = Geo::bearing($a[1], $a[0], $b[1], $b[0]);
        [$lat, $lng] = Geo::destination($a[1], $a[0], $bearing, $run['offset']);

        return [$lat, $lng, $bearing];
    }
}
