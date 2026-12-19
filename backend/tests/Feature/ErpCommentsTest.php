<?php

namespace Tests\Feature;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Models\Comment;
use App\Domains\Marcenaria\Models\ProductionOrder;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Marcenaria\Models\WorkshopMember;
use Database\Seeders\MarcenariaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** ERP Fase 8 (ADR-084): comentários internos. Rodar no servidor: php artisan test --filter=ErpComments */
class ErpCommentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_team_comments_are_isolated_and_only_author_deletes_soon(): void
    {
        $this->seedBase();
        $this->seed(MarcenariaSeeder::class);
        $city = Municipality::query()->firstOrFail()->id;
        $owner = User::factory()->create();
        Sanctum::actingAs($owner);
        $w = $this->postJson('/api/v1/marceneiro/vitrines', ['kind' => 'empresa', 'trade_name' => 'Oficina C', 'municipality_id' => $city])->assertCreated()->json('data.id');
        $po = ProductionOrder::create(['workshop_id' => $w, 'code' => 'OP-C1', 'stage' => 'cutting']);
        $base = "/api/v1/marceneiro/painel/{$w}/comentarios";
        $cid = $this->postJson("{$base}/production_order/{$po->id}", ['body' => 'Atenção ao veio da porta'])->assertCreated()->json('data.id');

        $op = User::factory()->create();
        WorkshopMember::create(['workshop_id' => $w, 'user_id' => $op->id, 'role' => 'cutting_operator', 'status' => 'active']);
        Sanctum::actingAs($op);
        $this->assertCount(1, $this->getJson("{$base}/production_order/{$po->id}")->assertOk()->json('data'));
        $this->deleteJson("{$base}/{$cid}")->assertStatus(403); // não é o autor

        Sanctum::actingAs(User::factory()->create()); // de fora
        $this->getJson("{$base}/production_order/{$po->id}")->assertStatus(403);

        Sanctum::actingAs($owner);
        Comment::whereKey($cid)->update(['created_at' => now()->subMinutes(20)]);
        $this->deleteJson("{$base}/{$cid}")->assertStatus(403); // passou de 15 minutos
        $this->getJson("{$base}/production_order/999999")->assertNotFound();
    }
}
