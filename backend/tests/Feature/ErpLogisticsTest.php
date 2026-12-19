<?php

namespace Tests\Feature;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Models\Delivery;
use App\Domains\Marcenaria\Models\FinancialTransaction;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\ProductionOrder;
use App\Domains\Marcenaria\Models\ProductionPiece;
use App\Domains\Marcenaria\Models\ServiceTicket;
use App\Domains\Marcenaria\Models\Warranty;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Marcenaria\Models\WorkshopMember;
use Database\Seeders\MarcenariaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** ERP Fase 6A (ADR-080): entregas, montagens, app do montador e assistência. Rodar no servidor: php artisan test --filter=ErpLogistics */
class ErpLogisticsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $customer;

    private Workshop $w;

    private string $p;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->seed(MarcenariaSeeder::class);
        $city = Municipality::query()->firstOrFail()->id;
        $this->owner = User::factory()->create();
        $this->customer = User::factory()->create();
        Sanctum::actingAs($this->owner);
        $this->w = Workshop::findOrFail($this->postJson('/api/v1/marceneiro/vitrines', ['kind' => 'empresa', 'trade_name' => 'Oficina 6', 'municipality_id' => $city])->assertCreated()->json('data.id'));
        $this->p = "/api/v1/marceneiro/painel/{$this->w->id}";
    }

    private function member(string $role): User
    {
        $u = User::factory()->create();
        WorkshopMember::create(['workshop_id' => $this->w->id, 'user_id' => $u->id, 'role' => $role, 'status' => 'active']);

        return $u;
    }

    private function order(string $status = 'ready'): Order
    {
        $o = Order::create(['code' => 'MC-'.random_int(100000, 999999), 'workshop_id' => $this->w->id, 'customer_user_id' => $this->customer->id, 'kind' => 'custom',
            'status' => $status, 'subtotal_cents' => 100000, 'total_cents' => 100000, 'delivery_address' => 'Rua das Tábuas, 10']);
        $po = ProductionOrder::create(['workshop_id' => $this->w->id, 'order_id' => $o->id, 'code' => 'OP-'.random_int(100000, 999999), 'stage' => 'ready']);
        ProductionPiece::create(['workshop_id' => $this->w->id, 'production_order_id' => $po->id, 'component_code' => 'LAT-E', 'name' => 'Lateral', 'length_mm' => 700, 'width_mm' => 550, 'thickness_mm' => 18, 'status' => 'ok']);

        return $o;
    }

    public function test_delivery_and_installation_flow_with_term_and_order_progress(): void
    {
        $assembler = $this->member('assembler');
        $crew = $this->postJson("{$this->p}/entregas/equipes", ['name' => 'Equipe A', 'kind' => 'both', 'leader_user_id' => $assembler->id])->assertCreated()->json('data.id');
        $this->postJson("{$this->p}/entregas/equipes", ['name' => 'Fantasma', 'member_ids' => [User::factory()->create()->id]])->assertStatus(422)->assertJsonPath('error', 'not_member');
        $veh = $this->postJson("{$this->p}/entregas/veiculos", ['name' => 'Fiorino', 'plate' => 'abc-1d23'])->assertCreated()->json('data.id');
        $o = $this->order();
        $uid = ProductionPiece::whereIn('production_order_id', ProductionOrder::where('order_id', $o->id)->pluck('id'))->value('uid');
        $this->postJson("{$this->p}/entregas", ['order_id' => $o->id, 'kind' => 'both', 'volumes' => [['description' => 'Caixa 1', 'piece_uids' => ['PC-9999999']]]])
            ->assertStatus(422)->assertJsonPath('error', 'bad_piece');
        $id = $this->postJson("{$this->p}/entregas", ['order_id' => $o->id, 'kind' => 'both', 'scheduled_start' => now()->addDay()->format('Y-m-d 09:00'), 'crew_id' => $crew, 'vehicle_id' => $veh,
            'volumes' => [['description' => 'Caixa 1', 'piece_uids' => [$uid]]]])->assertCreated()->json('data.id');
        $x = Delivery::findOrFail($id);
        $this->assertSame('Rua das Tábuas, 10', $x->address); // endereço do pedido, criptografado no banco
        $this->assertStringStartsWith('EN-', $x->code);

        // montador da equipe vê o trabalho; outro montador não
        Sanctum::actingAs($this->member('assembler'));
        $this->getJson("{$this->p}/entregas/{$id}")->assertStatus(403)->assertJsonPath('error', 'not_your_job');
        $this->assertCount(0, $this->getJson("{$this->p}/entregas")->assertOk()->json('data'));
        Sanctum::actingAs($assembler);
        $job = $this->getJson("{$this->p}/entregas/{$id}")->assertOk();
        $this->assertSame($uid, $job->json('data.pieces.0.uid'));
        $this->postJson("{$this->p}/entregas/{$id}/cancel", ['reason' => 'x'])->assertStatus(403);

        // não sai sem checklist e sem volumes carregados
        $this->postJson("{$this->p}/entregas/{$id}/depart")->assertStatus(422)->assertJsonPath('error', 'checklist_open');
        foreach (array_keys($job->json('data.loading_checklist')) as $i) {
            $this->putJson("{$this->p}/entregas/{$id}/checklist", ['which' => 'loading', 'index' => $i, 'done' => true])->assertOk();
        }
        $this->postJson("{$this->p}/entregas/{$id}/depart")->assertStatus(422)->assertJsonPath('error', 'volumes_missing');
        $this->postJson("{$this->p}/entregas/{$id}/volumes/ler", ['code' => 'VOL-'.$id.'-1'])->assertOk()->assertJsonPath('data.remaining', 0);
        $this->postJson("{$this->p}/entregas/{$id}/depart")->assertOk()->assertJsonPath('data.status', 'in_transit');
        $this->assertSame('in_transit', $o->fresh()->status);
        $this->postJson("{$this->p}/entregas/{$id}/arrive")->assertOk();
        $this->assertSame('assembling', $o->fresh()->status);
        $this->postJson("{$this->p}/entregas/{$id}/complete", ['received_by_name' => 'Maria Cliente', 'received_by_document' => '123'])->assertStatus(422)->assertJsonPath('error', 'bad_document');
        $r = $this->postJson("{$this->p}/entregas/{$id}/complete", ['received_by_name' => 'Maria Cliente', 'received_by_document' => '529.982.247-25', 'rating' => 5])->assertOk();
        $x->refresh();
        $this->assertSame(hash('sha256', $x->completion_term), $r->json('data.completion_hash'));
        $this->assertStringNotContainsString('529.982', $x->completion_term); // documento só mascarado
        $this->assertSame('completed', $o->fresh()->status);
        $this->assertNotNull(Warranty::where('order_id', $o->id)->first());
    }

    public function test_pending_occurrence_keeps_order_open_and_opens_ticket(): void
    {
        $o = $this->order('in_transit');
        $id = $this->postJson("{$this->p}/entregas", ['order_id' => $o->id, 'kind' => 'installation'])->assertCreated()->json('data.id');
        $this->postJson("{$this->p}/entregas/{$id}/arrive")->assertOk();
        $occ = $this->postJson("{$this->p}/entregas/{$id}/ocorrencias", ['kind' => 'missing_part', 'description' => 'Falta uma prateleira', 'parts_needed' => [['name' => 'Prateleira 18mm', 'quantity' => 1]]])
            ->assertCreated();
        $this->assertNotNull($occ->json('data.ticket_id'));
        $this->postJson("{$this->p}/entregas/{$id}/complete", ['received_by_name' => 'João'])->assertOk();
        $this->assertSame('assembling', $o->fresh()->status); // com pendência, o pedido não conclui
        $this->assertStringContainsString('Pendências registradas', Delivery::findOrFail($id)->completion_term);
    }

    public function test_route_needs_workshop_location_and_orders_stops(): void
    {
        $this->w->update(['lat' => null, 'lng' => null]);
        $date = now()->addDays(2)->toDateString();
        foreach ([[-15.80, -47.90], [-15.70, -47.80], [-15.79, -47.89]] as $i => [$lat, $lng]) {
            $this->postJson("{$this->p}/entregas", ['order_id' => $this->order()->id, 'kind' => 'delivery', 'scheduled_start' => "{$date} 0{$i}:00", 'lat' => $lat, 'lng' => $lng])->assertCreated();
        }
        $this->postJson("{$this->p}/entregas/roteiro", ['date' => $date, 'apply' => true])->assertStatus(422)->assertJsonPath('error', 'no_depot');
        $this->w->update(['lat' => -15.81, 'lng' => -47.91]);
        $r = $this->postJson("{$this->p}/entregas/roteiro", ['date' => $date, 'apply' => true])->assertOk();
        $this->assertCount(3, $r->json('data.order'));
        $first = Delivery::where('route_position', 1)->firstOrFail();
        $this->assertEqualsWithDelta(-15.80, $first->lat, 0.001); // mais perto da marcenaria
    }

    public function test_service_ticket_warranty_costs_charge_and_spare_parts(): void
    {
        $o = $this->order('completed');
        Warranty::create(['workshop_id' => $this->w->id, 'order_id' => $o->id, 'starts_on' => now()->subDays(10)->toDateString(), 'ends_on' => now()->addDays(80)->toDateString(), 'status' => 'active']);

        Sanctum::actingAs(User::factory()->create());
        $this->postJson("/api/v1/marceneiro/minhas-compras/{$o->id}/assistencia", ['category' => 'hinge', 'description' => 'Porta caiu da dobradiça'])->assertNotFound();
        Sanctum::actingAs($this->customer);
        $tid = $this->postJson("/api/v1/marceneiro/minhas-compras/{$o->id}/assistencia", ['category' => 'hinge', 'description' => 'Porta caiu da dobradiça'])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/marceneiro/assistencia/{$tid}", ['rating' => 5])->assertStatus(422)->assertJsonPath('error', 'not_resolved');

        Sanctum::actingAs($this->owner);
        $t = $this->getJson("{$this->p}/assistencia/{$tid}")->assertOk();
        $this->assertStringContainsString('Dentro da garantia', $t->json('data.warranty_note'));
        $this->putJson("{$this->p}/assistencia/{$tid}", ['parts' => [['name' => 'Dobradiça 35mm', 'quantity' => 2, 'unit_cents' => 1250], ['name' => 'Parafuso', 'quantity' => 4]]])->assertOk();
        $this->putJson("{$this->p}/assistencia/{$tid}/custos", ['labor_minutes' => 30, 'travel_cost_cents' => 2000])->assertOk()
            ->assertJsonPath('data.cost_complete', false)->assertJsonPath('data.total_cost_cents', 4500); // parafuso sem preço e sem custo/hora
        $this->putJson("{$this->p}/assistencia/{$tid}", ['under_warranty' => true])->assertOk();
        $this->postJson("{$this->p}/assistencia/{$tid}/cobrar", ['amount_cents' => 5000, 'due_on' => now()->addDays(5)->toDateString()])->assertStatus(409)->assertJsonPath('error', 'under_warranty');
        $this->putJson("{$this->p}/assistencia/{$tid}", ['under_warranty' => false])->assertOk();
        $rid = $this->postJson("{$this->p}/assistencia/{$tid}/cobrar", ['amount_cents' => 5000, 'due_on' => now()->addDays(5)->toDateString()])->assertOk()->json('data.receivable_id');
        $this->assertSame('receivable', FinancialTransaction::findOrFail($rid)->kind);

        $uid = ProductionPiece::whereIn('production_order_id', ProductionOrder::where('order_id', $o->id)->pluck('id'))->value('uid');
        $this->assertSame($uid, $this->getJson("{$this->p}/assistencia/{$tid}/especificacao")->assertOk()->json('data.pieces.0.uid'));
        $rp = $this->postJson("{$this->p}/assistencia/{$tid}/reposicao", ['piece_uids' => [$uid]])->assertCreated()->json('data.code');
        $this->assertStringStartsWith('RP-', $rp);
        $this->assertSame('waiting_parts', ServiceTicket::findOrFail($tid)->status);
        $this->postJson("{$this->p}/assistencia/{$tid}/visita", ['scheduled_start' => now()->addDay()->format('Y-m-d 14:00')])->assertCreated();
        $this->assertSame('assistance', Delivery::where('ticket_id', $tid)->value('kind'));
        $this->putJson("{$this->p}/assistencia/{$tid}", ['status' => 'resolved'])->assertStatus(422)->assertJsonPath('error', 'resolution_required');
        $this->putJson("{$this->p}/assistencia/{$tid}", ['status' => 'resolved', 'resolution' => 'Dobradiças trocadas'])->assertOk();

        Sanctum::actingAs($this->customer);
        $this->postJson("/api/v1/marceneiro/assistencia/{$tid}", ['rating' => 4, 'comment' => 'Rápido'])->assertOk();
        $mine = $this->getJson("/api/v1/marceneiro/minhas-compras/{$o->id}/assistencia")->assertOk();
        $this->assertSame(4, $mine->json('data.tickets.0.customer_rating'));
    }
}
