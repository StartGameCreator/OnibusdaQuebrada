<?php

namespace Tests\Feature;

use App\Domains\Company\Models\Company;
use App\Domains\Company\Models\CompanyMember;
use App\Domains\Fleet\Models\Vehicle;
use App\Domains\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CompanyIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Company $a;

    private Company $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->a = Company::factory()->create();
        $this->b = Company::factory()->create();
        Vehicle::factory()->count(2)->create(['company_id' => $this->a->id]);
        Vehicle::factory()->count(3)->create(['company_id' => $this->b->id]);
    }

    public function test_manager_sees_only_own_company_and_vehicles(): void
    {
        Sanctum::actingAs($this->memberOf($this->a, 'fleet_manager', 'fleet_manager'));

        $this->getJson('/api/v1/admin/companies')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->a->id);
        $this->getJson('/api/v1/admin/vehicles')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson("/api/v1/admin/companies/{$this->b->id}")->assertForbidden();
        $this->getJson("/api/v1/admin/companies/{$this->b->id}/fleet/live")->assertForbidden();
        $this->getJson("/api/v1/admin/companies/{$this->b->id}/members")->assertForbidden();
    }

    public function test_manager_cannot_update_other_company_vehicle(): void
    {
        Sanctum::actingAs($this->memberOf($this->a, 'fleet_manager', 'fleet_manager'));
        $foreign = Vehicle::where('company_id', $this->b->id)->first();

        $this->putJson("/api/v1/admin/vehicles/{$foreign->id}", ['prefix' => 'X', 'fleet_number' => 'X', 'plate' => 'ABC1D23'])
            ->assertForbidden();
    }

    public function test_super_admin_sees_everything(): void
    {
        Sanctum::actingAs(User::factory()->withRole('super_admin')->create());

        $this->getJson('/api/v1/admin/companies')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/admin/vehicles')->assertOk()->assertJsonCount(5, 'data');
        $this->getJson('/api/v1/admin/dashboard')->assertOk()->assertJsonPath('data.vehicles', 5)
            ->assertJsonPath('data.ad_revenue', null);
    }

    public function test_manager_approval_grants_driver_role(): void
    {
        $manager = $this->memberOf($this->a, 'fleet_manager', 'fleet_manager');
        $candidate = User::factory()->withRole('passenger')->create();
        $member = CompanyMember::create(['company_id' => $this->a->id, 'user_id' => $candidate->id, 'position' => 'driver', 'status' => 'pending']);

        Sanctum::actingAs($manager);
        $this->patchJson("/api/v1/admin/companies/{$this->a->id}/members/{$member->id}", ['status' => 'approved'])->assertOk();

        $this->assertTrue($candidate->fresh()->hasRole('driver'));
        $this->assertTrue($candidate->fresh()->belongsToCompany($this->a));
    }

    public function test_driver_can_request_vehicle_but_not_duplicate_plate(): void
    {
        $driver = $this->memberOf($this->a, 'driver', 'driver');
        Sanctum::actingAs($driver);
        $existing = Vehicle::where('company_id', $this->a->id)->first();

        $this->postJson('/api/v1/operational/vehicles', [
            'company_id' => $this->a->id, 'prefix' => '99999', 'fleet_number' => 'N1', 'plate' => 'qwe-1r23',
        ])->assertCreated()->assertJsonPath('data.status', 'pending_approval');

        $this->postJson('/api/v1/operational/vehicles', [
            'company_id' => $this->a->id, 'prefix' => '88888', 'fleet_number' => 'N2', 'plate' => $existing->plate,
        ])->assertStatus(422)->assertJsonValidationErrors('plate');

        // Não pode solicitar em empresa da qual não faz parte
        $this->postJson('/api/v1/operational/vehicles', [
            'company_id' => $this->b->id, 'prefix' => '77777', 'fleet_number' => 'N3', 'plate' => 'RTY4U56',
        ])->assertStatus(422)->assertJsonValidationErrors('company_id');
    }
}
