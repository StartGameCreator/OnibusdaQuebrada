<?php

namespace Tests\Feature;

use App\Domains\Company\Models\Company;
use App\Domains\Fleet\Models\Vehicle;
use App\Domains\Tracking\Contracts\LivePositionStore;
use App\Domains\Tracking\Models\TrackerDevice;
use App\Domains\Transit\Models\TransitLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TrackerDeviceTest extends TestCase
{
    use RefreshDatabase;

    public function test_tracker_feeds_only_the_active_operation(): void
    {
        $this->seedBase();
        $company = Company::factory()->create();
        $vehicle = Vehicle::factory()->create(['company_id' => $company->id]);
        $variant = TransitLine::factory()->withVariants()->create(['company_id' => $company->id])->variants()->first();

        // Gestor cadastra o rastreador e recebe o token uma única vez
        Sanctum::actingAs($this->memberOf($company, 'fleet_manager', 'fleet_manager'));
        $res = $this->postJson("/api/v1/admin/vehicles/{$vehicle->id}/trackers", ['label' => 'GPS embarcado', 'identifier' => '356938035643809'])
            ->assertCreated()->assertJsonMissingPath('data.token_hash');
        $token = $res->json('token');
        $this->assertStringStartsWith('odqt_', $token);
        $this->getJson("/api/v1/admin/vehicles/{$vehicle->id}/trackers")->assertOk()->assertJsonCount(1, 'data');

        $batch = ['samples' => [['lat' => -15.79, 'lng' => -47.88, 'recorded_at' => now()->toIso8601String(), 'accuracy' => 5, 'speed' => 20]]];
        $this->app['auth']->forgetGuards();

        // Token inválido
        $this->withToken('odqt_1.'.str_repeat('x', 48))->postJson('/api/v1/trackers/positions', $batch)->assertStatus(401);

        // Sem operação ativa: nada é publicado
        $this->withToken($token)->postJson('/api/v1/trackers/positions', $batch)->assertStatus(409)->assertJsonPath('error', 'no_active_session');
        $this->assertNull(app(LivePositionStore::class)->get($vehicle->id));

        // Motorista inicia a operação (linha e sentido escolhidos por ele)
        $driver = $this->memberOf($company, 'driver', 'driver');
        Sanctum::actingAs($driver);
        $this->postJson('/api/v1/operational/sessions', ['vehicle_id' => $vehicle->id, 'line_variant_id' => $variant->id, 'shift' => 'morning'])->assertCreated();
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->postJson('/api/v1/trackers/positions', $batch)->assertOk()->assertJsonPath('accepted', 1);
        $this->assertNotNull(app(LivePositionStore::class)->get($vehicle->id));
        $this->assertSame(1, TrackerDevice::first()->accepted_samples);

        // Token rotacionado invalida o anterior
        Sanctum::actingAs($this->memberOf($company, 'fleet_manager', 'fleet_manager'));
        $this->postJson('/api/v1/admin/trackers/'.TrackerDevice::first()->id.'/rotate')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson('/api/v1/trackers/positions', $batch)->assertStatus(401);
    }

    public function test_other_company_cannot_register_tracker(): void
    {
        $this->seedBase();
        $a = Company::factory()->create();
        $b = Company::factory()->create();
        $vehicle = Vehicle::factory()->create(['company_id' => $a->id]);

        Sanctum::actingAs($this->memberOf($b, 'fleet_manager', 'fleet_manager'));
        $this->postJson("/api/v1/admin/vehicles/{$vehicle->id}/trackers", ['label' => 'X'])->assertForbidden();
    }
}
