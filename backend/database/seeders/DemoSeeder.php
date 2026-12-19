<?php

namespace Database\Seeders;

use App\Domains\Company\Models\Company;
use App\Domains\Fleet\Models\Vehicle;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Identity\Models\Role;
use App\Domains\Identity\Models\User;
use App\Domains\Schedule\Models\Schedule;
use App\Domains\Schedule\Models\ServiceCalendar;
use App\Domains\Transit\Models\BusStop;
use App\Domains\Transit\Models\Terminal;
use App\Domains\Transit\Models\TransitLine;
use Illuminate\Database\Seeder;

/**
 * DADOS FICTÍCIOS DE DEMONSTRAÇÃO. Empresa, linhas, trajetos e horários abaixo NÃO existem.
 * Tudo marcado is_demo = true e prefixado com DEMO-. Recusa rodar em produção.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('DemoSeeder bloqueado em produção.');

            return;
        }

        $brasilia = Municipality::where('slug', 'brasilia-df')->firstOrFail();

        $company = Company::updateOrCreate(['trade_name' => 'DEMO — Transportes Exemplo'], [
            'legal_name' => 'Empresa Fictícia de Demonstração',
            'cnpj' => null,
            'operational_status' => 'active',
            'is_demo' => true,
        ]);
        $company->municipalities()->syncWithoutDetaching([$brasilia->id]);

        // Trajetos de demonstração desenhados à mão sobre vias do Eixo Monumental / W3 — não são itinerários reais.
        $lines = [
            ['code' => 'DEMO-001', 'name' => 'Demonstração Eixo Monumental', 'color' => '#FFD500', 'route' => [
                [-47.9300, -15.7860], [-47.9180, -15.7880], [-47.9050, -15.7905], [-47.8930, -15.7925],
                [-47.8825, -15.7942], [-47.8720, -15.7960], [-47.8620, -15.7985],
            ]],
            ['code' => 'DEMO-002', 'name' => 'Demonstração W3', 'color' => '#22C55E', 'route' => [
                [-47.8990, -15.8150], [-47.8950, -15.8060], [-47.8910, -15.7970], [-47.8870, -15.7880],
                [-47.8830, -15.7790], [-47.8790, -15.7700], [-47.8750, -15.7610],
            ]],
        ];

        $operator = User::updateOrCreate(['email' => 'simulador@demo.onibusdaquebrada.local'], [
            'name' => 'Operador do Simulador', 'status' => 'active',
        ]);
        $operator->roles()->syncWithoutDetaching(Role::whereIn('slug', [RoleSlug::Driver->value])->pluck('id'));
        $operator->memberships()->updateOrCreate(['company_id' => $company->id], ['position' => 'driver', 'status' => 'approved']);

        $du = ServiceCalendar::where('code', 'DU')->first();

        foreach ($lines as $n => $def) {
            $line = TransitLine::updateOrCreate(['code' => $def['code'], 'company_id' => $company->id, 'is_demo' => true], [
                'municipality_id' => $brasilia->id,
                'name' => $def['name'],
                'service_type' => 'urban',
                'color' => $def['color'],
                'notice' => 'Linha fictícia usada apenas para demonstração do sistema.',
                'source' => 'demo',
                'validation_status' => 'validated',
            ]);

            // Pontos fictícios em cada vértice do trajeto demo (mesmos pontos nos dois sentidos)
            $stopIds = [];
            foreach ($def['route'] as $i => [$lng, $lat]) {
                $stopIds[] = BusStop::updateOrCreate(['code' => sprintf('%s-P%02d', $def['code'], $i + 1), 'is_demo' => true], [
                    'municipality_id' => $brasilia->id,
                    'name' => sprintf('Ponto Demo %s nº %d', substr($def['code'], -3), $i + 1),
                    'lat' => $lat,
                    'lng' => $lng,
                    'source' => 'demo',
                    'validation_status' => 'validated',
                ])->id;
            }

            // Terminais fictícios nas pontas do trajeto (geram check-in/check-out e tempos de percurso no simulador)
            $ends = [$def['route'][0], $def['route'][count($def['route']) - 1]];
            $terminalIds = [];
            foreach ($ends as $k => [$lng, $lat]) {
                $terminalIds[] = Terminal::updateOrCreate(['name' => sprintf('Terminal Demo %s %s', substr($def['code'], -3), $k ? 'B' : 'A'), 'is_demo' => true], [
                    'municipality_id' => $brasilia->id, 'lat' => $lat, 'lng' => $lng, 'source' => 'demo', 'validation_status' => 'validated',
                ])->id;
            }

            foreach ([0, 1] as $direction) {
                $coords = $direction === 0 ? $def['route'] : array_reverse($def['route']);
                $variant = $line->variants()->updateOrCreate(['direction' => $direction, 'headsign' => $direction === 0 ? 'Ida' : 'Volta'], [
                    'origin' => $direction === 0 ? 'Ponto Demo A' : 'Ponto Demo B',
                    'destination' => $direction === 0 ? 'Ponto Demo B' : 'Ponto Demo A',
                    'route_geojson' => ['type' => 'LineString', 'coordinates' => $coords],
                    'origin_terminal_id' => $terminalIds[$direction === 0 ? 0 : 1],
                    'destination_terminal_id' => $terminalIds[$direction === 0 ? 1 : 0],
                ]);

                $ordered = $direction === 0 ? $stopIds : array_reverse($stopIds);
                $variant->stops()->sync(collect($ordered)->mapWithKeys(fn ($id, $i) => [$id => ['sequence' => $i + 1]])->all());

                if ($du) {
                    foreach (['06:00', '06:30', '07:00', '12:00', '18:00'] as $t) {
                        Schedule::updateOrCreate(
                            ['line_variant_id' => $variant->id, 'service_calendar_id' => $du->id, 'departure_time' => $t.':00'],
                            ['source' => 'demo', 'validation_status' => 'validated', 'is_demo' => true],
                        );
                    }
                }
            }

            foreach ([1, 2] as $k) {
                $seq = $n * 10 + $k;
                Vehicle::updateOrCreate(['company_id' => $company->id, 'prefix' => sprintf('DEMO-%03d', $seq)], [
                    'fleet_number' => sprintf('D%03d', $seq),
                    'plate' => sprintf('DMO0A%02d', $seq),
                    'model' => 'Modelo Demonstração',
                    'capacity' => 80,
                    'is_accessible' => $k === 1,
                    'default_line_id' => $line->id,
                    'status' => Vehicle::STATUS_ACTIVE,
                    'is_demo' => true,
                ]);
            }
        }
    }
}
