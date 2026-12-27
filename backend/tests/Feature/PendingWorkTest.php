<?php

namespace Tests\Feature;

use App\Domains\Company\Models\Company;
use App\Domains\Company\Models\CompanyMember;
use App\Domains\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PendingWorkTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    private function keysFor(string $role): array
    {
        Sanctum::actingAs(User::factory()->withRole($role)->create());

        return array_keys($this->getJson('/api/v1/admin/pending')->assertOk()->json('data'));
    }

    public function test_guests_and_passengers_cannot_see_queues(): void
    {
        $this->getJson('/api/v1/admin/pending')->assertUnauthorized();
        Sanctum::actingAs(User::factory()->withRole('passenger')->create());
        $this->getJson('/api/v1/admin/pending')->assertForbidden();
    }

    public function test_each_role_gets_only_its_queues(): void
    {
        $this->assertEqualsCanonicalizing(['news_tips'], $this->keysFor('news_reporter'));
        $this->assertEqualsCanonicalizing(['workshops', 'wood_suppliers', 'wood_support'], $this->keysFor('woodwork_admin'));
        $this->assertEqualsCanonicalizing(['culture_advisories'], $this->keysFor('culture_advisor'));
        $this->assertEqualsCanonicalizing(['boteco_places', 'boteco_entries'], $this->keysFor('boteco_admin'));
        $this->assertEqualsCanonicalizing(['mechanic_workshops', 'mechanic_reports'], $this->keysFor('mechanic_admin'));
        $this->assertEqualsCanonicalizing(['delivery_stores', 'delivery_couriers', 'delivery_reports', 'delivery_payments'], $this->keysFor('delivery_admin'));
        $this->assertSame([], $this->keysFor('tv_editor'));
        $this->assertContains('tv_reports', $this->keysFor('moderator'));
        $this->assertSame([], $this->keysFor('radio_admin'));
        $commercial = $this->keysFor('commercial_manager');
        $this->assertContains('campaigns', $commercial);
        $this->assertNotContains('messenger_reports', $commercial);
        $this->assertNotContains('members', $commercial);
    }

    public function test_keys_match_the_panel_catalog(): void
    {
        $catalog = file_get_contents(base_path('../frontend/src/modules/admin/catalog.ts'));
        foreach ($this->keysFor('super_admin') as $key) {
            $this->assertMatchesRegularExpression("/^  {$key}: \\{/m", $catalog, "fila {$key} sem rótulo no painel");
        }
    }

    public function test_company_manager_counts_only_the_own_company(): void
    {
        $mine = Company::factory()->create();
        $other = Company::factory()->create();
        $manager = $this->memberOf($mine, 'fleet_manager', 'fleet_manager');
        foreach ([$mine, $other, $other] as $c) {
            CompanyMember::create(['company_id' => $c->id, 'user_id' => User::factory()->create()->id, 'position' => 'driver', 'status' => 'pending']);
        }

        Sanctum::actingAs($manager);
        $this->getJson('/api/v1/admin/pending')->assertOk()->assertJsonPath('data.members', 1)->assertJsonMissingPath('data.lines');

        Sanctum::actingAs(User::factory()->withRole('regional_admin')->create());
        $this->getJson('/api/v1/admin/pending')->assertOk()->assertJsonPath('data.members', 3);
    }
}
