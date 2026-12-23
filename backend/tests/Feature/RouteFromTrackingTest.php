<?php

namespace Tests\Feature;

use App\Domains\Company\Models\Company;
use App\Domains\Fleet\Models\Vehicle;
use App\Domains\Identity\Models\User;
use App\Domains\Tracking\Models\VehiclePositionHistory;
use App\Domains\Tracking\Services\RouteFromTracking;
use App\Domains\Transit\Models\LineVariant;
use App\Domains\Transit\Models\TransitLine;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Trajeto gerado pelas viagens reais, pela API do motorista até o mapa do passageiro. */
class RouteFromTrackingTest extends TestCase
{
    use RefreshDatabase;

    private Vehicle $vehicle;

    private LineVariant $variant;

    private User $driver;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $company = Company::factory()->create();
        $this->vehicle = Vehicle::factory()->create(['company_id' => $company->id, 'is_demo' => false]);
        $line = TransitLine::factory()->create(['company_id' => $company->id, 'is_demo' => false, 'validation_status' => 'validated']);
        $this->variant = $line->variants()->create(['direction' => 0, 'origin' => 'A', 'destination' => 'B']);
        $this->driver = $this->memberOf($company, 'driver', 'driver');
        $this->admin = User::factory()->withRole('regional_admin')->create();
    }

    /** Uma operação completa pela API: 60 pontos, 100 m a cada 10 s, na latitude informada. */
    private function trip(CarbonImmutable $start, float $lat = -15.80): void
    {
        $this->travelTo($start);
        Sanctum::actingAs($this->driver);
        $id = $this->postJson('/api/v1/operational/sessions', ['vehicle_id' => $this->vehicle->id, 'line_variant_id' => $this->variant->id, 'shift' => 'morning'])->assertCreated()->json('data.id');
        $this->travelTo($start->addMinutes(11));
        $samples = array_map(fn (int $i) => ['lat' => $lat, 'lng' => -47.90 + $i * 0.000935, 'accuracy_m' => 8, 'speed_kmh' => 36, 'recorded_at' => $start->addSeconds($i * 10)->toIso8601ZuluString()], range(1, 60));
        $this->postJson("/api/v1/operational/sessions/{$id}/positions", ['samples' => $samples])->assertOk()->assertJsonPath('accepted', 60);
        $this->postJson("/api/v1/operational/sessions/{$id}/end")->assertOk();
    }

    public function test_three_trips_generate_the_route_and_a_manual_one_is_never_replaced(): void
    {
        $day = CarbonImmutable::parse('2026-12-20 12:00:00', 'UTC');
        $this->trip($day);
        $this->assertSame(60, VehiclePositionHistory::count()); // sem trajeto, histórico mais detalhado
        $this->trip($day->addDay());

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/v1/admin/variants/{$this->variant->id}/route")->assertOk()
            ->assertJsonPath('data.status', 'not_enough')->assertJsonPath('data.trips', 2)->assertJsonPath('data.needed', 3);

        $this->trip($day->addDays(2));
        $this->assertSame(1, app(RouteFromTracking::class)->run());
        $variant = $this->variant->fresh();
        $this->assertSame('tracking', $variant->route_source);
        $this->assertSame(3, $variant->route_trips);
        $this->assertSame('validated', $variant->line->validation_status);
        $this->getJson("/api/v1/lines/{$variant->transit_line_id}")->assertOk()
            ->assertJsonPath('data.variants.0.route_source', 'tracking')->assertJsonPath('data.variants.0.route.type', 'LineString');
        $this->assertSame(0, app(RouteFromTracking::class)->run()); // mesmo caminho: nada muda

        // Itinerário mudou: a maioria das viagens passa por outra rua
        foreach ([3, 4, 5, 6] as $d) {
            $this->trip($day->addDays($d), -15.81);
        }
        $this->assertSame(1, app(RouteFromTracking::class)->run());
        $this->assertEqualsWithDelta(-15.81, $this->variant->fresh()->route_geojson['coordinates'][0][1], 0.0005);

        $manual = ['type' => 'LineString', 'coordinates' => [[-47.9, -15.7], [-47.8, -15.7]]];
        Sanctum::actingAs($this->admin);
        $this->putJson("/api/v1/admin/variants/{$variant->id}", ['route_geojson' => $manual])->assertOk();
        $this->postJson("/api/v1/admin/variants/{$variant->id}/route")->assertJsonPath('data.status', 'protected');
        $this->assertSame(0, app(RouteFromTracking::class)->run());
        $this->assertSame($manual, $this->variant->fresh()->route_geojson);

        // Limpar o trajeto devolve o sentido ao rastreio
        $this->putJson("/api/v1/admin/variants/{$variant->id}", ['route_geojson' => null])->assertOk();
        $this->assertNull($this->variant->fresh()->route_source);
        $this->assertSame(1, app(RouteFromTracking::class)->run());
    }

    public function test_only_who_edits_lines_can_generate(): void
    {
        Sanctum::actingAs($this->driver);
        $this->postJson("/api/v1/admin/variants/{$this->variant->id}/route")->assertForbidden();
    }
}
