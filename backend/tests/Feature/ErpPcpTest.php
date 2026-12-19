<?php

namespace Tests\Feature;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Models\CuttingPiece;
use App\Domains\Marcenaria\Models\CuttingPlan;
use App\Domains\Marcenaria\Models\CuttingSheet;
use App\Domains\Marcenaria\Models\Material;
use App\Domains\Marcenaria\Models\Nonconformity;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\ProductionOperation;
use App\Domains\Marcenaria\Models\ProductionOrder;
use App\Domains\Marcenaria\Models\ProductionPiece;
use App\Domains\Marcenaria\Models\Project;
use App\Domains\Marcenaria\Models\ProjectVersion;
use App\Domains\Marcenaria\Models\Sheet;
use App\Domains\Marcenaria\Models\WorkCenter;
use App\Domains\Marcenaria\Models\Workshop;
use Database\Seeders\MarcenariaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** ERP Fase 4 (ADR-077): PCP, qualidade, rastreio, máquinas e MRP. Rodar no servidor: php artisan test --filter=ErpPcp */
class ErpPcpTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Workshop $w;

    private string $p;

    private Material $mdf;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->seed(MarcenariaSeeder::class);
        $city = Municipality::query()->firstOrFail()->id;
        $this->owner = User::factory()->create();
        Sanctum::actingAs($this->owner);
        $this->w = Workshop::findOrFail($this->postJson('/api/v1/marceneiro/vitrines', ['kind' => 'empresa', 'trade_name' => 'Oficina 4', 'municipality_id' => $city])->assertCreated()->json('data.id'));
        $this->p = "/api/v1/marceneiro/painel/{$this->w->id}";
        $this->mdf = Material::where('sku', 'GEN-MDF18')->firstOrFail();
    }

    /** Projeto com versão, plano de corte (uma chapa, uma peça 600×400), pedido pago e ordem de produção. */
    private function scenario(bool $validated, string $planStatus = 'final'): array
    {
        $pr = Project::create(['code' => 'P'.random_int(100000, 999999), 'customer_user_id' => $this->owner->id, 'workshop_id' => $this->w->id, 'title' => 'Cozinha', 'status' => 'in_production',
            'is_preliminary' => ! $validated, 'technical_validated_at' => $validated ? now() : null]);
        $v = ProjectVersion::create(['project_id' => $pr->id, 'number' => 1, 'source' => 'editor', 'snapshot' => ['result' => ['hardware' => []]]]);
        $pr->update(['current_version_id' => $v->id]);
        $plan = CuttingPlan::create(['workshop_id' => $this->w->id, 'project_version_id' => $v->id, 'algorithm' => 'maxrects', 'status' => $planStatus]);
        $cs = CuttingSheet::create(['cutting_plan_id' => $plan->id, 'material_id' => $this->mdf->id, 'index' => 1, 'length_mm' => 2750, 'width_mm' => 1850, 'used_area_mm2' => 240000, 'waste_area_mm2' => 0]);
        CuttingPiece::create(['cutting_sheet_id' => $cs->id, 'code' => 'P01-1', 'x_mm' => 0, 'y_mm' => 0, 'length_mm' => 600, 'width_mm' => 400]);
        $sheet = Sheet::create(['workshop_id' => $this->w->id, 'material_id' => $this->mdf->id, 'thickness_mm' => 18, 'length_mm' => 2750, 'width_mm' => 1850, 'cost_cents' => 28990,
            'status' => 'cutting', 'reserved_project_id' => $pr->id, 'cutting_sheet_id' => $cs->id]);
        $o = Order::create(['code' => 'MC-'.random_int(100000, 999999), 'workshop_id' => $this->w->id, 'customer_user_id' => $this->owner->id, 'project_id' => $pr->id, 'kind' => 'custom',
            'status' => 'in_production', 'subtotal_cents' => 100000, 'total_cents' => 100000]);
        $po = ProductionOrder::create(['workshop_id' => $this->w->id, 'order_id' => $o->id, 'project_id' => $pr->id, 'code' => 'OP-'.random_int(100000, 999999), 'stage' => 'backlog', 'due_on' => now()->addDays(10)->toDateString()]);

        return [$pr, $po, $sheet];
    }

    private function op(ProductionOrder $po, string $key): ProductionOperation
    {
        return ProductionOperation::where('production_order_id', $po->id)->whereHas('type', fn ($q) => $q->where('key', $key))->firstOrFail();
    }

    private function finishPrepSteps(ProductionOrder $po): void
    {
        foreach (['measure_check', 'tech_approval', 'material_pick', 'cut_plan'] as $k) {
            $op = $this->op($po, $k);
            if ($op->status === 'pending') {
                $this->postJson("{$this->p}/pcp/etapas/{$op->id}/iniciar")->assertOk();
            }
            foreach (array_keys($op->checklist ?? []) as $i) {
                $this->putJson("{$this->p}/pcp/etapas/{$op->id}/checklist", ['index' => $i, 'done' => true])->assertOk();
            }
            $this->postJson("{$this->p}/pcp/etapas/{$op->id}/concluir")->assertOk();
        }
    }

    public function test_release_needs_technical_validation_and_operations_follow_dependencies(): void
    {
        [$pr, $po] = $this->scenario(false);
        $this->getJson("{$this->p}/pcp/config")->assertOk()->assertJsonCount(16, 'data.types');
        $this->postJson("{$this->p}/pcp/ordens/{$po->id}/liberar")->assertStatus(422); // sem etapas e sem validação
        $this->postJson("{$this->p}/pcp/ordens/{$po->id}/gerar-etapas")->assertCreated()->assertJsonPath('data.operations', 14)->assertJsonPath('data.pieces', 1);
        $this->postJson("{$this->p}/pcp/ordens/{$po->id}/gerar-etapas")->assertStatus(409);
        $this->postJson("{$this->p}/pcp/ordens/{$po->id}/liberar")->assertStatus(422)->assertJsonPath('error', 'release_blocked');
        $first = $this->op($po, 'measure_check');
        $this->postJson("{$this->p}/pcp/etapas/{$first->id}/iniciar")->assertStatus(422); // ordem não liberada
        $pr->update(['technical_validated_at' => now(), 'is_preliminary' => false]);
        $this->postJson("{$this->p}/pcp/ordens/{$po->id}/liberar")->assertOk();
        $this->postJson("{$this->p}/pcp/etapas/{$this->op($po, 'tech_approval')->id}/iniciar")->assertStatus(422)->assertJsonPath('error', 'deps_pending');
        $this->postJson("{$this->p}/pcp/etapas/{$first->id}/iniciar")->assertOk()->assertJsonPath('data.status', 'in_progress');
        $this->postJson("{$this->p}/pcp/etapas/{$first->id}/concluir")->assertStatus(422)->assertJsonPath('error', 'checklist_open');
        $this->postJson("{$this->p}/pcp/etapas/{$first->id}/dispensar")->assertStatus(409);
        $this->assertFalse(ProductionOperation::where('production_order_id', $po->id)->whereHas('type', fn ($q) => $q->where('key', 'machining'))->exists()); // usinagem não entra por padrão
        $this->finishPrepSteps($po->refresh()); // a 1ª já está em andamento: a rotina só marca o checklist e conclui
        $this->assertSame('cutting', $po->refresh()->stage); // Kanban acompanha a primeira etapa aberta
    }

    public function test_quality_gate_nonconformity_rework_and_piece_trace(): void
    {
        [, $po, $sheet] = $this->scenario(true);
        $this->postJson("{$this->p}/pcp/ordens/{$po->id}/gerar-etapas")->assertCreated();
        $this->postJson("{$this->p}/pcp/ordens/{$po->id}/liberar")->assertOk();
        $piece = ProductionPiece::where('production_order_id', $po->id)->firstOrFail();
        $this->assertSame('PC-'.str_pad((string) $piece->id, 7, '0', STR_PAD_LEFT), $piece->uid);
        $this->assertSame($sheet->id, $piece->sheet_id);
        $this->finishPrepSteps($po);
        $cut = $this->op($po, 'cutting');
        $this->postJson("{$this->p}/pcp/etapas/{$cut->id}/iniciar")->assertOk();
        $this->postJson("{$this->p}/pcp/rastreio/ler", ['code' => 'mc:pc:'.$piece->uid, 'step' => 'start'])->assertOk()->assertJsonPath('data.recorded', true);
        $this->postJson("{$this->p}/pcp/rastreio/ler", ['code' => $piece->uid, 'step' => 'start'])->assertOk()->assertJsonPath('data.recorded', false); // não duplica
        $this->postJson("{$this->p}/pcp/etapas/{$cut->id}/concluir")->assertStatus(422)->assertJsonPath('error', 'inspection_required');
        $r = $this->postJson("{$this->p}/qualidade/ordens/{$po->id}/inspecoes", ['kind' => 'cut', 'operation_id' => $cut->id, 'piece_id' => $piece->id, 'cause' => 'cut_error',
            'results' => [['label' => 'Sem lascas', 'ok' => false, 'note' => 'lascou a borda'], ['label' => 'Veio', 'ok' => true]]])->assertCreated();
        $ncId = $r->json('data.nonconformity_id');
        $this->assertNotNull($ncId);
        $this->putJson("{$this->p}/qualidade/nao-conformidades/{$ncId}", ['scrap_piece' => true, 'extra_cost_cents' => 500])->assertOk();
        $nc = Nonconformity::find($ncId);
        $this->assertSame(1368, (int) $nc->material_cost_cents); // 600×400 de chapa R$ 289,90 (2750×1850)
        $this->assertSame('scrapped', $piece->refresh()->status);
        $rework = $this->postJson("{$this->p}/qualidade/nao-conformidades/{$ncId}/retrabalho", ['name' => 'recortar peça'])->assertCreated()->json('data.operation_id');
        $this->postJson("{$this->p}/qualidade/nao-conformidades/{$ncId}/encerrar", ['resolution' => 'peça recortada'])->assertStatus(422); // retrabalho aberto
        $this->postJson("{$this->p}/pcp/etapas/{$rework}/iniciar")->assertOk();
        $this->putJson("{$this->p}/pcp/etapas/{$rework}/checklist", ['index' => 0, 'done' => true])->assertOk();
        $this->postJson("{$this->p}/pcp/etapas/{$rework}/concluir")->assertOk();
        $this->postJson("{$this->p}/qualidade/nao-conformidades/{$ncId}/encerrar", ['resolution' => 'peça recortada'])->assertOk();
        $this->postJson("{$this->p}/qualidade/ordens/{$po->id}/inspecoes", ['kind' => 'cut', 'operation_id' => $cut->id, 'results' => [['label' => 'Sem lascas', 'ok' => true]]])->assertCreated()->assertJsonPath('data.passed', true);
        $this->postJson("{$this->p}/pcp/etapas/{$cut->id}/concluir")->assertOk();
        $h = $this->getJson("{$this->p}/pcp/rastreio/{$piece->uid}")->assertOk();
        $h->assertJsonPath('data.sheet.code', $sheet->code)->assertJsonCount(1, 'data.nonconformities');
        $this->getJson("{$this->p}/qualidade/relatorio?from=".now()->subDay()->toDateString().'&to='.now()->toDateString())->assertOk()->assertJsonPath('data.pareto.0.cause', 'cut_error');
        Sanctum::actingAs(User::factory()->create());
        $this->getJson("{$this->p}/pcp/ordens")->assertForbidden();
        $this->postJson("{$this->p}/pcp/rastreio/ler", ['code' => $piece->uid])->assertForbidden();
    }

    public function test_machines_maintenance_blocks_start_and_schedule_uses_capacity(): void
    {
        [, $po] = $this->scenario(true);
        $saw = $this->postJson("{$this->p}/maquinas", ['kind' => 'machine', 'type' => 'beam_saw', 'name' => 'Seccionadora 1', 'hourly_cost_cents' => 9000, 'daily_minutes' => 480, 'preventive_every_hours' => 200])
            ->assertCreated()->json('data.id');
        $this->postJson("{$this->p}/maquinas", ['kind' => 'machine', 'type' => 'saw', 'name' => 'Seccionadora 1'])->assertStatus(422);
        $this->postJson("{$this->p}/pcp/ordens/{$po->id}/gerar-etapas")->assertCreated();
        $this->postJson("{$this->p}/pcp/ordens/{$po->id}/liberar")->assertOk();
        $cut = $this->op($po, 'cutting');
        $this->putJson("{$this->p}/pcp/etapas/{$cut->id}", ['work_center_id' => $saw, 'estimated_minutes' => 600])->assertOk();
        foreach (ProductionOperation::where('production_order_id', $po->id)->where('id', '!=', $cut->id)->get() as $op) {
            $op->update(['estimated_minutes' => 30]);
        }
        $s = $this->postJson("{$this->p}/pcp/programar", ['apply' => true])->assertOk();
        $this->assertSame([], $s->json('data.without_time'));
        $this->assertNotNull($cut->refresh()->planned_start);
        $this->assertNotNull($po->refresh()->planned_end);
        $cap = $this->getJson("{$this->p}/pcp/capacidade?from=".today()->toDateString().'&to='.today()->addDays(14)->toDateString())->assertOk();
        $this->assertSame(600, array_sum($cap->json('data.centers.0.load')));
        $mid = $this->postJson("{$this->p}/manutencoes", ['work_center_id' => $saw, 'kind' => 'corrective', 'description' => 'Correia rompida', 'stop_machine' => true])->assertCreated()->json('data.id');
        $this->assertSame('maintenance', WorkCenter::find($saw)->status);
        $this->finishPrepSteps($po);
        $this->postJson("{$this->p}/pcp/etapas/{$cut->id}/iniciar")->assertStatus(422)->assertJsonPath('error', 'center_unavailable');
        $this->postJson("{$this->p}/manutencoes/{$mid}/concluir", ['cost_cents' => 12000, 'downtime_minutes' => 90])->assertOk();
        $this->assertSame('active', WorkCenter::find($saw)->status);
        $this->postJson("{$this->p}/pcp/etapas/{$cut->id}/iniciar")->assertOk();
        $this->getJson("{$this->p}/maquinas/{$saw}/historico")->assertOk()->assertJsonCount(1, 'data.usage')->assertJsonCount(1, 'data.maintenance');
    }

    public function test_mrp_counts_draft_plan_sheets_against_free_stock(): void
    {
        [$pr, $po] = $this->scenario(true, 'draft');
        Order::whereKey($po->order_id)->update(['status' => 'paid']);
        $po->update(['planned_start' => today()->addDays(5)->toDateString()]);
        // 1 chapa livre (a do cenário está "em corte", não conta) — precisa de 1: coberta pelo estoque
        $this->postJson("{$this->p}/estoque-erp/chapas", ['material_id' => $this->mdf->id, 'quantity' => 1])->assertCreated();
        $r = $this->getJson("{$this->p}/mrp")->assertOk();
        $item = collect($r->json('data.items'))->firstWhere('item_id', $this->mdf->id);
        $this->assertSame(1.0, (float) $item['gross']);
        $this->assertSame(0.0, (float) $item['net']);
        $this->postJson("{$this->p}/mrp/reservas", ['project_id' => $pr->id, 'material_id' => $this->mdf->id, 'quantity' => 1])->assertOk();
        $item = collect($this->getJson("{$this->p}/mrp")->json('data.items'))->firstWhere('item_id', $this->mdf->id);
        $this->assertSame(1.0, (float) $item['demands'][0]['from_reserved']);
    }
}
