<?php

namespace Tests\Feature;

use App\Domains\Company\Models\Company;
use App\Domains\Fleet\Models\Vehicle;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Schedule\Models\Schedule;
use App\Domains\Schedule\Models\ServiceCalendar;
use App\Domains\Transit\Models\BusStop;
use App\Domains\Transit\Models\LineVariant;
use App\Domains\Transit\Models\TransitLine;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** App do passageiro: catálogo com filtros, usuários a bordo, próximos horários e previsão de chegada. */
class PassengerFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private TransitLine $line;

    private LineVariant $variant;

    private BusStop $stop;

    private const ROUTE = [[-47.90, -15.79], [-47.88, -15.79], [-47.86, -15.79]];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->company = Company::factory()->create(['trade_name' => 'Viação Teste']);
        $this->line = TransitLine::factory()->withVariants()->create(['company_id' => $this->company->id]);
        $this->variant = $this->line->variants()->where('direction', 0)->first(); // destino "B"
        $this->variant->update(['route_geojson' => ['type' => 'LineString', 'coordinates' => self::ROUTE]]);
        $this->stop = BusStop::create(['municipality_id' => Municipality::first()->id, 'name' => 'Ponto Central', 'lat' => -15.79, 'lng' => -47.88, 'source' => 'test']);
        $this->variant->stops()->attach($this->stop->id, ['sequence' => 1]);
    }

    /** Coloca um veículo em operação na posição informada; retorna o veículo e o id da sessão. */
    private function operate(float $lng, float $speed = 30, ?Vehicle $vehicle = null): array
    {
        $vehicle ??= Vehicle::factory()->create(['company_id' => $this->company->id, 'capacity' => 80, 'default_line_id' => $this->line->id]);
        Sanctum::actingAs($this->memberOf($this->company, 'driver', 'driver'));
        $id = $this->postJson('/api/v1/operational/sessions', [
            'vehicle_id' => $vehicle->id, 'line_variant_id' => $this->variant->id, 'shift' => 'morning',
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/operational/sessions/{$id}/positions", ['samples' => [
            ['lat' => -15.7901, 'lng' => $lng, 'recorded_at' => now()->toIso8601String(), 'accuracy' => 8, 'speed' => $speed],
        ]])->assertOk();
        app('auth')->forgetGuards();

        return [$vehicle, $id];
    }

    public function test_catalog_lists_all_registered_buses_with_filters_and_no_plate(): void
    {
        [$running] = $this->operate(-47.90);
        $parked = Vehicle::factory()->create(['company_id' => $this->company->id, 'default_line_id' => $this->line->id]);
        $otherCompany = Company::factory()->create();
        Vehicle::factory()->create(['company_id' => $otherCompany->id]);
        Vehicle::factory()->create(['company_id' => $this->company->id, 'status' => Vehicle::STATUS_PENDING]);

        $all = $this->getJson('/api/v1/vehicles')->assertOk()->assertJsonPath('meta.total', 3);
        $this->assertStringNotContainsString($running->plate, $all->getContent());
        $this->assertStringNotContainsString($parked->plate, $all->getContent());

        $this->getJson("/api/v1/vehicles?company_id={$this->company->id}")->assertJsonPath('meta.total', 2);
        $this->getJson('/api/v1/vehicles?destination=b')->assertJsonPath('meta.total', 2);
        $this->getJson('/api/v1/vehicles?live=1')->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.live.destination', 'B')
            ->assertJsonPath('data.0.live.freshness', 'live');

        $this->getJson('/api/v1/vehicles/filters')->assertOk()
            ->assertJsonFragment(['name' => 'Viação Teste'])
            ->assertJsonFragment(['B']);
    }

    public function test_passenger_onboard_counts_with_proximity_check(): void
    {
        [$vehicle] = $this->operate(-47.90, 0);
        $near = ['lat' => -15.7902, 'lng' => -47.9001, 'accuracy' => 10];

        $this->postJson("/api/v1/vehicles/{$vehicle->id}/onboard", ['device_id' => str_repeat('a', 32), 'lat' => -15.75, 'lng' => -47.90])
            ->assertStatus(422)->assertJsonPath('error', 'too_far_from_vehicle');

        $this->postJson("/api/v1/vehicles/{$vehicle->id}/onboard", ['device_id' => str_repeat('a', 32), ...$near])
            ->assertCreated()->assertJsonPath('onboard.label', '1–2');
        foreach (['b', 'c', 'd'] as $d) {
            $this->postJson("/api/v1/vehicles/{$vehicle->id}/onboard", ['device_id' => str_repeat($d, 32), ...$near])->assertCreated();
        }

        $this->getJson('/api/v1/live/vehicles')
            ->assertJsonPath('data.0.onboard.label', '4')
            ->assertJsonPath('data.0.onboard.percent_of_capacity', 5); // 4 de 80

        $this->deleteJson('/api/v1/vehicles/onboard', ['device_id' => str_repeat('d', 32)])->assertNoContent();
        $this->getJson("/api/v1/vehicles/{$vehicle->id}/onboard")->assertJsonPath('onboard.label', '3');
    }

    public function test_onboard_requires_vehicle_in_operation(): void
    {
        $vehicle = Vehicle::factory()->create(['company_id' => $this->company->id]);
        $this->postJson("/api/v1/vehicles/{$vehicle->id}/onboard", ['device_id' => str_repeat('a', 32), 'lat' => -15.79, 'lng' => -47.88])
            ->assertStatus(409)->assertJsonPath('error', 'vehicle_not_operating');
    }

    public function test_boarding_removes_stop_wait(): void
    {
        [$vehicle] = $this->operate(-47.90, 0);
        $device = str_repeat('e', 32);
        $this->postJson("/api/v1/stops/{$this->stop->id}/waiting", ['device_id' => $device])->assertCreated();
        $this->postJson("/api/v1/vehicles/{$vehicle->id}/onboard", ['device_id' => $device, 'lat' => -15.7901, 'lng' => -47.9])->assertCreated();
        $this->getJson("/api/v1/lines/{$this->line->id}")->assertJsonPath('data.variants.0.stops.0.waiting.label', '0');
    }

    public function test_arrival_prediction_uses_distance_along_route(): void
    {
        [$approaching] = $this->operate(-47.90, 30); // ~2,1 km antes do ponto, 30 km/h
        $this->operate(-47.87, 30);                   // já passou do ponto

        $res = $this->getJson("/api/v1/stops/{$this->stop->id}/arrivals")->assertOk();
        $res->assertJsonCount(1, 'data.arrivals')
            ->assertJsonPath('data.arrivals.0.vehicle_id', $approaching->id)
            ->assertJsonPath('data.arrivals.0.kind', 'live');

        $a = $res->json('data.arrivals.0');
        $this->assertEqualsWithDelta(2142, $a['distance_m'], 30);
        $this->assertGreaterThanOrEqual(3, $a['eta_min']);
        $this->assertLessThanOrEqual(6, $a['eta_min']);
        $this->assertGreaterThanOrEqual($a['eta_min'], $a['eta_range_min'][1]); // teto da faixa >= estimativa
        $this->assertLessThanOrEqual($a['eta_min'], $a['eta_range_min'][0]); // piso da faixa <= estimativa
        $this->assertNotEmpty($res->json('data.disclaimer'));
    }

    public function test_stale_positions_are_not_used_for_prediction(): void
    {
        $this->operate(-47.90, 30);
        $this->travel(3)->minutes();
        $this->getJson("/api/v1/stops/{$this->stop->id}/arrivals")->assertJsonCount(0, 'data.arrivals');
    }

    public function test_next_scheduled_departures_for_today(): void
    {
        // Quarta-feira, 08:00 em Brasília
        $this->travelTo(CarbonImmutable::parse('2026-12-09 08:00', 'America/Sao_Paulo'));
        $du = ServiceCalendar::where('code', 'DU')->first();
        $sab = ServiceCalendar::where('code', 'SAB')->first();
        foreach (['07:30', '09:00', '09:30'] as $t) {
            Schedule::create(['line_variant_id' => $this->variant->id, 'service_calendar_id' => $du->id, 'departure_time' => "$t:00", 'source' => 'test']);
        }
        Schedule::create(['line_variant_id' => $this->variant->id, 'service_calendar_id' => $sab->id, 'departure_time' => '08:15:00', 'source' => 'test']);

        $this->getJson("/api/v1/lines/{$this->line->id}")
            ->assertJsonPath('data.variants.0.next_departures', ['09:00', '09:30']);

        $this->getJson("/api/v1/stops/{$this->stop->id}/arrivals")
            ->assertJsonPath('data.scheduled.0.departures', ['09:00', '09:30']);
    }
}
