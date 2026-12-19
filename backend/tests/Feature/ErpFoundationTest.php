<?php

namespace Tests\Feature;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\Plan;
use App\Domains\Marcenaria\Models\RoleProfile;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Services\PlatformSettings;
use Database\Seeders\MarcenariaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * ERP/PDV Fase 1 (ADR-073): isolamento, perfis de acesso sem escalada de privilégio, módulos por plano,
 * filial/depósito padrão e indicadores. Rodar no servidor: php artisan test --filter=ErpFoundation
 */
class ErpFoundationTest extends TestCase
{
    use RefreshDatabase;

    private User $ownerA;

    private User $ownerB;

    private Workshop $a;

    private Workshop $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->seed(MarcenariaSeeder::class);
        $city = Municipality::query()->firstOrFail()->id;
        $this->ownerA = User::factory()->create();
        $this->ownerB = User::factory()->create();
        Sanctum::actingAs($this->ownerA);
        $this->a = Workshop::findOrFail($this->postJson('/api/v1/marceneiro/vitrines', ['kind' => 'empresa', 'trade_name' => 'Oficina A', 'municipality_id' => $city])->assertCreated()->json('data.id'));
        Sanctum::actingAs($this->ownerB);
        $this->b = Workshop::findOrFail($this->postJson('/api/v1/marceneiro/vitrines', ['kind' => 'empresa', 'trade_name' => 'Oficina B', 'municipality_id' => $city])->assertCreated()->json('data.id'));
    }

    private function member(Workshop $w, string $role): array
    {
        $u = User::factory()->create();
        $m = WorkshopMember::create(['workshop_id' => $w->id, 'user_id' => $u->id, 'role' => $role, 'status' => 'active']);

        return [$u, $m];
    }

    public function test_new_workshop_gets_main_branch_and_default_warehouse(): void
    {
        Sanctum::actingAs($this->ownerA);
        $r = $this->getJson("/api/v1/marceneiro/painel/{$this->a->id}/erp/filiais")->assertOk();
        $this->assertSame('MAT', $r->json('data.branches.0.code'));
        $this->assertTrue($r->json('data.warehouses.0.is_default'));
    }

    public function test_dashboard_is_isolated_and_hides_costs_without_permission(): void
    {
        Order::create(['code' => 'T-1', 'workshop_id' => $this->a->id, 'customer_user_id' => $this->ownerB->id, 'kind' => 'custom', 'status' => 'paid', 'subtotal_cents' => 100000,
            'total_cents' => 100000, 'commission_cents' => 0, 'currency' => 'BRL', 'paid_at' => now(), 'channel' => 'whatsapp']);
        Sanctum::actingAs($this->ownerA);
        $d = $this->getJson("/api/v1/marceneiro/painel/{$this->a->id}/erp/indicadores")->assertOk();
        $this->assertSame(100000, $d->json('data.sales.revenue_cents'));
        $this->assertSame('whatsapp', $d->json('data.sales.by_channel.0.channel'));
        $this->assertArrayHasKey('profit', $d->json('data'));
        Sanctum::actingAs($this->ownerB); // outra marcenaria
        $this->getJson("/api/v1/marceneiro/painel/{$this->a->id}/erp/indicadores")->assertForbidden();
        $this->assertSame(0, $this->getJson("/api/v1/marceneiro/painel/{$this->b->id}/erp/indicadores")->assertOk()->json('data.sales.revenue_cents'));
        [$seller] = $this->member($this->a, 'salesperson');
        Sanctum::actingAs($seller); // vendedor vê indicadores, mas não custos nem financeiro
        $s = $this->getJson("/api/v1/marceneiro/painel/{$this->a->id}/erp/indicadores")->assertOk()->json('data');
        $this->assertArrayNotHasKey('profit', $s);
        $this->assertArrayNotHasKey('finance', $s);
        [$cashier] = $this->member($this->a, 'cashier');
        Sanctum::actingAs($cashier);
        $this->getJson("/api/v1/marceneiro/painel/{$this->a->id}/erp/indicadores")->assertForbidden();
        Sanctum::actingAs($this->ownerA);
        $csv = $this->get("/api/v1/marceneiro/painel/{$this->a->id}/erp/indicadores?format=csv")->assertOk();
        $this->assertStringContainsString('Faturamento (R$)";"1000,00', $csv->getContent());
    }

    public function test_profiles_cannot_escalate_privileges(): void
    {
        [$mgrUser, $mgr] = $this->member($this->a, 'manager');
        [, $designer] = $this->member($this->a, 'designer');
        Sanctum::actingAs($mgrUser);
        $base = "/api/v1/marceneiro/painel/{$this->a->id}/erp";
        // permissão inexistente é recusada
        $this->postJson("$base/perfis", ['name' => 'X', 'permissions' => ['tudo.liberado']])->assertStatus(422);
        $pid = $this->postJson("$base/perfis", ['name' => 'Balcão', 'permissions' => ['pos.sell', 'cash.operate', 'customers.view']])->assertCreated()->json('data.id');
        $this->putJson("$base/equipe/{$designer->id}/acesso", ['profile_id' => $pid])->assertOk()->assertJsonPath('data.permissions', ['pos.sell', 'cash.operate', 'customers.view']);
        $this->putJson("$base/equipe/{$mgr->id}/acesso", ['profile_id' => $pid])->assertForbidden(); // não muda o próprio acesso
        $ownerMember = WorkshopMember::where('workshop_id', $this->a->id)->where('role', 'owner')->first();
        $this->putJson("$base/equipe/{$ownerMember->id}/acesso", ['profile_id' => $pid])->assertStatus(422);
        // projetista com perfil de balcão não consegue dar a si "finance.manage"
        $designerUser = User::find($designer->user_id);
        Sanctum::actingAs($designerUser);
        $this->postJson("$base/perfis", ['name' => 'Y', 'permissions' => ['finance.manage']])->assertForbidden();
        // perfil de outra marcenaria não serve
        $other = RoleProfile::create(['workshop_id' => $this->b->id, 'name' => 'B', 'permissions' => ['*']]);
        Sanctum::actingAs($mgrUser);
        $this->putJson("$base/equipe/{$designer->id}/acesso", ['profile_id' => $other->id])->assertNotFound();
    }

    public function test_module_gating_is_off_by_default_and_respects_plan_when_on(): void
    {
        Sanctum::actingAs($this->ownerA);
        $this->assertContains('pos', $this->getJson("/api/v1/marceneiro/painel/{$this->a->id}")->assertOk()->json('data.modules'));
        app(PlatformSettings::class)->set(['erp_module_gating' => true], $this->ownerA->id);
        Plan::where('slug', $this->a->plan_slug)->update(['modules' => json_encode(['dashboard'])]);
        $mods = $this->getJson("/api/v1/marceneiro/painel/{$this->a->id}")->assertOk()->json('data.modules');
        $this->assertSame(['dashboard'], $mods);
        $this->postJson("/api/v1/marceneiro/painel/{$this->a->id}/erp/filiais", ['name' => 'Filial 2', 'code' => 'F2'])->assertForbidden(); // multi_branch fora do plano
        $this->a->update(['module_overrides' => ['multi_branch' => true]]);
        $this->postJson("/api/v1/marceneiro/painel/{$this->a->id}/erp/filiais", ['name' => 'Filial 2', 'code' => 'F2'])->assertCreated();
        $this->postJson("/api/v1/marceneiro/painel/{$this->a->id}/erp/filiais", ['name' => 'Filial 3', 'code' => 'F2'])->assertStatus(422); // código repetido
    }
}
