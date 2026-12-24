<?php

namespace Tests\Feature;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Geolocation\Models\State;
use App\Domains\Identity\Models\User;
use App\Domains\Rides\Models\Ride;
use App\Domains\Rides\Models\RideDriver;
use App\Domains\Rides\Models\RideTariff;
use App\Domains\Rides\Models\RideVehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Valor do km pelo botão deslizante e menor preço primeiro para o passageiro. */
class MotoristaKmPriceTest extends TestCase
{
    use RefreshDatabase;

    private const TRIP = ['category' => 'car', 'origin_lat' => -16.09, 'origin_lng' => -47.94, 'dest_lat' => -16.05, 'dest_lng' => -47.98];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google_maps.server_key' => null]);
        Event::fake();
    }

    private function driver(int $perKm, float $lat = -16.09): RideDriver
    {
        $uf = State::firstOrCreate(['uf' => 'GO'], ['name' => 'Goiás']);
        $city = Municipality::firstOrCreate(['slug' => 'cidade-ocidental-go'], ['state_id' => $uf->id, 'name' => 'Cidade Ocidental', 'is_active' => true]);
        $d = new RideDriver;
        $d->forceFill(['user_id' => User::factory()->create()->id, 'municipality_id' => $city->id, 'display_name' => 'Motorista Teste', 'phone' => '61900000000', 'status' => 'approved',
            'accepts_cash' => true, 'is_online' => true, 'online_since' => now(), 'live_lat' => $lat, 'live_lng' => -47.94, 'live_at' => now()])->save();
        $v = new RideVehicle;
        $v->forceFill(['ride_driver_id' => $d->id, 'kind' => 'car', 'plate' => 'ABC1D2'.$d->id % 10, 'make' => 'Fiat', 'model' => 'Uno', 'color' => 'Branco', 'year' => 2020,
            'categories' => ['car'], 'status' => 'approved', 'active' => true])->save();
        $d->forceFill(['online_vehicle_id' => $v->id])->save();
        RideTariff::create(['ride_driver_id' => $d->id, 'category' => 'car', 'base_cents' => 500, 'per_km_cents' => $perKm, 'per_min_cents' => 20, 'min_cents' => 800, 'active' => true]);

        return $d->fresh();
    }

    public function test_slider_changes_only_the_km_price_of_the_own_table(): void
    {
        $d = $this->driver(200);
        $other = $this->driver(300);
        Sanctum::actingAs($d->user);

        $this->patchJson('/api/v1/motorista/painel/tarifas/car/km', ['per_km_cents' => 270])->assertOk()->assertJsonPath('data.tariffs.0.per_km_cents', 270);
        $this->assertDatabaseHas('ride_tariffs', ['ride_driver_id' => $d->id, 'per_km_cents' => 270, 'base_cents' => 500, 'per_min_cents' => 20, 'min_cents' => 800]);
        $this->assertDatabaseHas('ride_tariffs', ['ride_driver_id' => $other->id, 'per_km_cents' => 300]);

        $this->patchJson('/api/v1/motorista/painel/tarifas/car/km', ['per_km_cents' => 5001])->assertStatus(422);
        $this->patchJson('/api/v1/motorista/painel/tarifas/car/km', ['per_km_cents' => 0])->assertStatus(422);
        $this->patchJson('/api/v1/motorista/painel/tarifas/moto/km', ['per_km_cents' => 200])->assertStatus(422);
        $this->assertSame(270, (int) $d->tariffs()->value('per_km_cents'));
    }

    public function test_passenger_sees_the_lowest_price_first_and_ties_go_to_the_closest(): void
    {
        $near = $this->driver(400);
        $tieFar = $this->driver(200, -16.12);
        $tieNear = $this->driver(200, -16.10);
        Sanctum::actingAs(User::factory()->create());

        $options = collect($this->postJson('/api/v1/motorista/cotacao', self::TRIP)->assertOk()->json('data.options'));
        $this->assertSame([$tieNear->id, $tieFar->id, $near->id], $options->pluck('driver.id')->all());
        $this->assertSame([200, 200, 400], $options->pluck('per_km_cents')->all()); // o passageiro vê a taxa do km de cada um
    }

    public function test_request_is_refused_when_the_price_went_up_after_the_quote(): void
    {
        $d = $this->driver(200);
        Sanctum::actingAs(User::factory()->create());
        $seen = $this->postJson('/api/v1/motorista/cotacao', self::TRIP)->json('data.options.0.final_cents');
        $body = self::TRIP + ['driver_id' => $d->id, 'payment_method' => 'cash', 'origin_address' => 'Rua A', 'dest_address' => 'Rua B', 'expected_cents' => $seen];

        $d->tariffs()->update(['per_km_cents' => 400]);
        $this->postJson('/api/v1/motorista/corridas', $body)->assertStatus(409);
        $this->assertSame(0, Ride::count());

        $d->tariffs()->update(['per_km_cents' => 150]);
        $this->postJson('/api/v1/motorista/corridas', $body)->assertSuccessful();
        $price = Ride::firstOrFail()->price_cents;
        $this->assertLessThan($seen, $price);

        // Mudar o km depois do pedido não mexe no preço combinado
        Sanctum::actingAs($d->user);
        $this->patchJson('/api/v1/motorista/painel/tarifas/car/km', ['per_km_cents' => 900])->assertOk();
        $this->assertSame($price, Ride::firstOrFail()->price_cents);
    }

    public function test_demand_shows_only_counts_and_only_while_online(): void
    {
        $d = $this->driver(200);
        $this->driver(250);
        Sanctum::actingAs(User::factory()->create());
        $this->postJson('/api/v1/motorista/corridas', self::TRIP + ['driver_id' => $this->driver(210)->id, 'payment_method' => 'cash', 'origin_address' => 'Rua A', 'dest_address' => 'Rua B'])->assertSuccessful();

        Sanctum::actingAs($d->user);
        // O motorista que recebeu o pedido está reservado: sobra um disponível além de quem consulta
        $this->getJson('/api/v1/motorista/painel/demanda/car')->assertOk()
            ->assertExactJson(['data' => ['available' => true, 'requests' => 1, 'drivers' => 1, 'radius_km' => 8, 'minutes' => 60]]);

        $d->update(['is_online' => false, 'live_lat' => null, 'live_lng' => null]);
        $this->getJson('/api/v1/motorista/painel/demanda/car')->assertOk()->assertJsonPath('data.available', false)->assertJsonPath('data.requests', null);
    }
}
