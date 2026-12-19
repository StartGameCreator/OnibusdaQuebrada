<?php

namespace Tests\Feature;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Models\WorkshopMember;
use Database\Seeders\MarcenariaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** ADR-085: suporte da plataforma, uso por empresa e log de segurança. Rodar no servidor: php artisan test --filter=ErpSupport */
class ErpSupportTest extends TestCase
{
    use RefreshDatabase;

    public function test_support_flow_usage_and_security_log(): void
    {
        $this->seedBase();
        $this->seed(MarcenariaSeeder::class);
        $city = Municipality::query()->firstOrFail()->id;
        $owner = User::factory()->create();
        Sanctum::actingAs($owner);
        $w = $this->postJson('/api/v1/marceneiro/vitrines', ['kind' => 'empresa', 'trade_name' => 'Oficina S', 'municipality_id' => $city])->assertCreated()->json('data.id');
        $p = "/api/v1/marceneiro/painel/{$w}/suporte";
        $tid = $this->postJson($p, ['category' => 'pos', 'subject' => 'Leitor não lê', 'body' => 'O leitor de código de barras não responde no PDV.'])->assertCreated()->json('data.id');

        $seller = User::factory()->create();
        WorkshopMember::create(['workshop_id' => $w, 'user_id' => $seller->id, 'role' => 'salesperson', 'status' => 'active']);
        Sanctum::actingAs($seller);
        $this->assertCount(0, $this->getJson($p)->assertOk()->json('data.tickets')); // não vê o chamado do dono
        $this->getJson("{$p}/{$tid}")->assertNotFound();

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/admin/marcenaria/suporte')->assertStatus(403); // só superadmin

        $admin = User::factory()->withRole('super_admin')->create();
        Sanctum::actingAs($admin);
        $this->assertSame($tid, $this->getJson('/api/v1/admin/marcenaria/suporte')->assertOk()->json('data.0.id'));
        $this->postJson("/api/v1/admin/marcenaria/suporte/{$tid}", ['body' => 'Teste o leitor em outro USB e nos avise.'])->assertOk()->assertJsonPath('data.status', 'answered');
        $use = collect($this->getJson('/api/v1/admin/marcenaria/uso')->assertOk()->json('data'))->firstWhere('id', $w);
        $this->assertSame(2, $use['users']);
        $this->assertSame(0, $use['open_support']); // respondido sai de "em aberto"
        $sec = $this->getJson('/api/v1/admin/marcenaria/seguranca?acao=marcenaria.support')->assertOk()->json('data');
        $this->assertNotEmpty($sec);

        Sanctum::actingAs($owner);
        $this->postJson("{$p}/{$tid}", ['close' => true])->assertOk()->assertJsonPath('data.status', 'closed');
        $this->postJson("{$p}/{$tid}", ['body' => 'mais uma'])->assertStatus(409);
    }
}
