<?php

namespace Tests\Feature;

use App\Domains\Company\Models\Company;
use App\Domains\Fleet\Models\Vehicle;
use App\Domains\Identity\Models\User;
use App\Domains\Transit\Models\TransitLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Cadastro manual de linhas pelo painel (rotas api.v1.admin.lines.* e variants.*). */
class LineRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->company = Company::factory()->create();
        $this->admin = User::factory()->withRole('regional_admin')->create();
    }

    private function payload(array $extra = []): array
    {
        return array_merge([
            'company_id' => $this->company->id,
            'code' => 'DEMO-100',
            'name' => 'DEMO Terminal Centro / Bairro',
            'service_type' => 'urban',
            'source' => 'manual_test',
            'is_demo' => true,
        ], $extra);
    }

    public function test_line_requires_source(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/admin/lines', $this->payload(['source' => null]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('source');
        $this->assertSame(0, TransitLine::count());
    }

    public function test_admin_creates_line_lists_and_validates_it(): void
    {
        Sanctum::actingAs($this->admin);

        $id = $this->postJson('/api/v1/admin/lines', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.code', 'DEMO-100')
            ->json('data.id');

        $this->assertSame('pending', TransitLine::find($id)->validation_status);

        $this->getJson('/api/v1/admin/lines?validation_status=pending')
            ->assertOk()
            ->assertJsonPath('data.0.id', $id);

        $this->putJson("/api/v1/admin/lines/{$id}", $this->payload(['validation_status' => 'validated']))
            ->assertOk()
            ->assertJsonPath('data.validation_status', 'validated');
    }

    public function test_variant_with_route_can_be_operated_by_driver(): void
    {
        Sanctum::actingAs($this->admin);
        $lineId = $this->postJson('/api/v1/admin/lines', $this->payload(['is_demo' => false, 'code' => 'L-100']))->json('data.id');

        $variantId = $this->postJson("/api/v1/admin/lines/{$lineId}/variants", [
            'direction' => 0,
            'origin' => 'Terminal Centro',
            'destination' => 'Bairro',
            'route_geojson' => ['type' => 'LineString', 'coordinates' => [[-47.88, -15.79], [-47.87, -15.78]]],
        ])->assertCreated()->json('data.id');

        $this->putJson("/api/v1/admin/variants/{$variantId}", ['headsign' => 'Bairro via Centro'])
            ->assertOk()
            ->assertJsonPath('data.headsign', 'Bairro via Centro');

        $vehicle = Vehicle::factory()->create(['company_id' => $this->company->id]);
        Sanctum::actingAs($this->memberOf($this->company, 'driver', 'driver'));
        $this->postJson('/api/v1/operational/sessions', [
            'vehicle_id' => $vehicle->id,
            'line_variant_id' => $variantId,
            'shift' => 'morning',
        ])->assertCreated();
    }

    public function test_route_edit_reaches_public_line_and_requires_new_validation(): void
    {
        Sanctum::actingAs($this->admin);
        $line = TransitLine::factory()->create(['validation_status' => 'validated', 'is_demo' => false]);
        $variantId = $this->postJson("/api/v1/admin/lines/{$line->id}/variants", [
            'direction' => 0, 'origin' => 'A', 'destination' => 'B', 'headsign' => 'Via Centro',
        ])->assertCreated()->json('data.id');

        // Mudar só o texto não derruba a validação
        $this->putJson("/api/v1/admin/variants/{$variantId}", ['itinerary_text' => 'Rua 1'])->assertOk();
        $this->assertSame('validated', $line->fresh()->validation_status);

        $route = ['type' => 'LineString', 'coordinates' => [[-47.88, -15.79], [-47.87, -15.78]]];
        $this->putJson("/api/v1/admin/variants/{$variantId}", ['route_geojson' => $route])->assertOk();
        $this->assertSame('pending', $line->fresh()->validation_status);
        $this->getJson("/api/v1/lines/{$line->id}")->assertOk()->assertJsonPath('data.variants.0.route', $route);
    }

    public function test_invalid_route_and_repeated_headsign_are_refused(): void
    {
        Sanctum::actingAs($this->admin);
        $line = TransitLine::factory()->create();
        $url = "/api/v1/admin/lines/{$line->id}/variants";
        $base = ['direction' => 0, 'origin' => 'A', 'destination' => 'B', 'headsign' => 'Via Centro'];
        $this->postJson($url, $base)->assertCreated();
        $this->postJson($url, $base)->assertUnprocessable()->assertJsonValidationErrors('headsign');
        $this->postJson($url, [...$base, 'direction' => 1])->assertCreated();

        foreach ([[[-47.88, -15.79]], [[-47.88, -95], [-47.87, -15.78]], [['x', 1], [2, 3]], [[-47.88], [-47.87, -15.78]]] as $coordinates) {
            $this->postJson($url, [...$base, 'headsign' => null, 'route_geojson' => ['type' => 'LineString', 'coordinates' => $coordinates]])
                ->assertUnprocessable()->assertJsonValidationErrors('route_geojson.coordinates');
        }
    }

    public function test_company_staff_and_passengers_cannot_register_lines(): void
    {
        foreach ([['transport_company', 'owner'], ['fleet_manager', 'fleet_manager'], ['driver', 'driver']] as [$role, $position]) {
            Sanctum::actingAs($this->memberOf($this->company, $position, $role));
            $this->postJson('/api/v1/admin/lines', $this->payload())->assertForbidden();
        }

        Sanctum::actingAs(User::factory()->withRole('passenger')->create());
        $this->postJson('/api/v1/admin/lines', $this->payload())->assertForbidden();

        $line = TransitLine::factory()->create();
        $this->putJson("/api/v1/admin/lines/{$line->id}", $this->payload())->assertForbidden();
        $this->postJson("/api/v1/admin/lines/{$line->id}/variants", ['direction' => 0, 'origin' => 'A', 'destination' => 'B'])->assertForbidden();
    }
}
