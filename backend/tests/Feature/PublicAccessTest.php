<?php

namespace Tests\Feature;

use App\Domains\Transit\Models\TransitLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    public function test_passenger_can_browse_lines_without_login(): void
    {
        $line = TransitLine::factory()->withVariants()->create(['code' => '0.110']);

        $this->getJson('/api/v1/lines?q=0.1')
            ->assertOk()
            ->assertJsonPath('data.0.code', '0.110')
            ->assertJsonPath('data.0.provenance.source', 'test');

        $this->getJson("/api/v1/lines/{$line->id}")
            ->assertOk()
            ->assertJsonCount(2, 'data.variants');
    }

    public function test_municipalities_include_df_regions(): void
    {
        $res = $this->getJson('/api/v1/municipalities')->assertOk();
        $this->assertSame('Brasília', $res->json('data.0.name'));
        $this->assertCount(35, $res->json('data.0.regions'));
    }

    public function test_live_vehicles_endpoint_is_public(): void
    {
        $this->getJson('/api/v1/live/vehicles')->assertOk()->assertJsonStructure(['data', 'server_time']);
    }

    public function test_protected_routes_require_authentication(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized();
        $this->postJson('/api/v1/operational/sessions', [])->assertUnauthorized();
        $this->getJson('/api/v1/admin/dashboard')->assertUnauthorized();
    }

    public function test_google_redirect_reports_missing_configuration(): void
    {
        config(['services.google.client_id' => null]);
        $this->getJson('/api/v1/auth/google/redirect')->assertStatus(503)->assertJsonPath('error', 'google_not_configured');
    }
}
