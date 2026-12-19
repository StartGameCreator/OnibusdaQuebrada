<?php

namespace Tests\Feature;

use App\Domains\Company\Models\Company;
use App\Domains\Fleet\Models\Vehicle;
use App\Domains\Identity\Models\User;
use App\Domains\Tracking\Contracts\LivePositionStore;
use App\Domains\Tracking\Events\VehiclePositionUpdated;
use App\Domains\Tracking\Models\VehiclePositionHistory;
use App\Domains\Transit\Models\LineVariant;
use App\Domains\Transit\Models\TransitLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TrackingFlowTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Vehicle $vehicle;

    private LineVariant $variant;

    private User $driver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();

        $this->company = Company::factory()->create();
        $this->vehicle = Vehicle::factory()->create(['company_id' => $this->company->id, 'prefix' => '12345']);
        $line = TransitLine::factory()->withVariants()->create(['company_id' => $this->company->id]);
        $this->variant = $line->variants()->where('direction', 0)->first();
        $this->driver = $this->memberOf($this->company, 'driver', 'driver');
    }

    private function start(?User $user = null): TestResponse
    {
        Sanctum::actingAs($user ?? $this->driver);

        return $this->postJson('/api/v1/operational/sessions', [
            'vehicle_id' => $this->vehicle->id,
            'line_variant_id' => $this->variant->id,
            'shift' => 'morning',
        ]);
    }

    public function test_full_operation_cycle(): void
    {
        Event::fake([VehiclePositionUpdated::class]);

        $sessionId = $this->start()->assertCreated()->json('data.id');

        $this->postJson("/api/v1/operational/sessions/{$sessionId}/positions", ['samples' => [
            ['lat' => -15.7900, 'lng' => -47.8800, 'recorded_at' => now()->subSeconds(10)->toIso8601String(), 'accuracy' => 8, 'speed' => 30],
            ['lat' => -15.7890, 'lng' => -47.8800, 'recorded_at' => now()->toIso8601String(), 'accuracy' => 8, 'speed' => 35],
        ]])->assertOk()->assertJsonPath('accepted', 2)->assertJsonPath('live_updated', true);

        Event::assertDispatched(VehiclePositionUpdated::class);

        $live = $this->getJson('/api/v1/live/vehicles')->assertOk();
        $live->assertJsonPath('data.0.vehicle_prefix', '12345')
            ->assertJsonPath('data.0.freshness', 'live')
            ->assertJsonMissingPath('data.0.session_id');
        // Privacidade: nome do motorista nunca aparece no mapa público
        $this->assertStringNotContainsString($this->driver->name, $live->getContent());

        $this->assertGreaterThanOrEqual(1, VehiclePositionHistory::count());

        $this->postJson("/api/v1/operational/sessions/{$sessionId}/end")->assertOk()->assertJsonPath('data.status', 'ended');
        $this->assertNull(app(LivePositionStore::class)->get($this->vehicle->id));
    }

    public function test_pending_member_cannot_operate(): void
    {
        $pending = $this->memberOf($this->company, 'driver', 'driver', 'pending');
        $this->start($pending)->assertForbidden()->assertJsonPath('error', 'not_verified_operator');
    }

    public function test_passenger_cannot_start_operation(): void
    {
        $passenger = User::factory()->withRole('passenger')->create();
        $this->start($passenger)->assertForbidden();
    }

    public function test_vehicle_cannot_have_two_active_sessions(): void
    {
        $this->start()->assertCreated();
        $other = $this->memberOf($this->company, 'conductor', 'conductor');
        $this->start($other)->assertStatus(409)->assertJsonPath('error', 'vehicle_in_use');
    }

    public function test_user_cannot_have_two_active_sessions(): void
    {
        $this->start()->assertCreated();
        $this->start()->assertStatus(409)->assertJsonPath('error', 'user_has_active_session');
    }

    public function test_only_session_owner_can_send_positions(): void
    {
        $sessionId = $this->start()->json('data.id');
        $intruder = $this->memberOf($this->company, 'conductor', 'conductor');
        Sanctum::actingAs($intruder);

        $this->postJson("/api/v1/operational/sessions/{$sessionId}/positions", ['samples' => [
            ['lat' => -15.79, 'lng' => -47.88, 'recorded_at' => now()->toIso8601String()],
        ]])->assertForbidden();
    }

    public function test_invalid_samples_are_rejected_and_counted(): void
    {
        $sessionId = $this->start()->json('data.id');

        $this->postJson("/api/v1/operational/sessions/{$sessionId}/positions", ['samples' => [
            ['lat' => -23.55, 'lng' => -46.63, 'recorded_at' => now()->toIso8601String(), 'accuracy' => 5],
            ['lat' => -15.79, 'lng' => -47.88, 'recorded_at' => now()->toIso8601String(), 'accuracy' => 900],
        ]])->assertOk()
            ->assertJsonPath('accepted', 0)
            ->assertJsonPath('rejected.outside_operation_area', 1)
            ->assertJsonPath('rejected.low_accuracy', 1)
            ->assertJsonPath('live_updated', false);
    }

    public function test_offline_samples_are_flagged_and_classified(): void
    {
        $sessionId = $this->start()->json('data.id');

        $this->postJson("/api/v1/operational/sessions/{$sessionId}/positions", ['samples' => [
            ['lat' => -15.79, 'lng' => -47.88, 'recorded_at' => now()->subMinutes(10)->toIso8601String(), 'accuracy' => 8, 'offline' => true],
        ]])->assertOk()->assertJsonPath('accepted', 1);

        $this->getJson('/api/v1/live/vehicles')->assertJsonPath('data.0.freshness', 'stale')
            ->assertJsonPath('data.0.offline_replay', true);
    }

    public function test_demo_vehicle_cannot_run_real_line(): void
    {
        $this->vehicle->update(['is_demo' => true]);
        $this->start()->assertStatus(422)->assertJsonPath('error', 'demo_mismatch');
    }
}
