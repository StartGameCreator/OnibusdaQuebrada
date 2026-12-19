<?php

namespace Tests\Feature;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Models\Contract;
use App\Domains\Marcenaria\Models\Employee;
use App\Domains\Marcenaria\Models\FinancialTransaction;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\OrderPaymentStage;
use App\Domains\Marcenaria\Models\ProductionOrder;
use App\Domains\Marcenaria\Models\Project;
use App\Domains\Marcenaria\Models\TimeEntry;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Marcenaria\Models\WorkshopMember;
use Database\Seeders\MarcenariaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** ERP Fase 6B (ADR-081): pessoas e portal do cliente. Rodar no servidor: php artisan test --filter=ErpWorkforce */
class ErpWorkforceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Workshop $w;

    private string $p;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->seed(MarcenariaSeeder::class);
        Storage::fake('local');
        $city = Municipality::query()->firstOrFail()->id;
        $this->owner = User::factory()->create();
        Sanctum::actingAs($this->owner);
        $this->w = Workshop::findOrFail($this->postJson('/api/v1/marceneiro/vitrines', ['kind' => 'empresa', 'trade_name' => 'Oficina 6B', 'municipality_id' => $city])->assertCreated()->json('data.id'));
        $this->p = "/api/v1/marceneiro/painel/{$this->w->id}/pessoas";
    }

    private function member(string $role): User
    {
        $u = User::factory()->create();
        WorkshopMember::create(['workshop_id' => $this->w->id, 'user_id' => $u->id, 'role' => $role, 'status' => 'active']);

        return $u;
    }

    public function test_registry_import_document_mask_and_cost_visibility(): void
    {
        $beto = $this->member('assembler');
        $this->assertSame(2, $this->postJson("{$this->p}/importar-equipe")->assertOk()->json('data.created')); // dono + montador
        $e = Employee::where('user_id', $beto->id)->firstOrFail();
        $this->assertSame('assembler', $e->job_role);
        $this->assertStringStartsWith('CL-', $e->code);
        $this->putJson("{$this->p}/{$e->id}", ['document' => '123'])->assertStatus(422)->assertJsonPath('error', 'bad_document');
        $this->putJson("{$this->p}/{$e->id}", ['document' => '529.982.247-25', 'hourly_cost_cents' => 3000])->assertOk();
        $this->assertSame('***.982.247-**', $e->fresh()->document_masked);
        $this->assertSame(3000, $this->getJson("{$this->p}/{$e->id}")->assertOk()->json('data.hourly_cost_cents'));
        $this->postJson($this->p, ['name' => 'Dênis', 'kind' => 'outsourced', 'job_role' => 'outsourced'])->assertCreated();
        $this->postJson($this->p, ['name' => 'Xavier', 'job_role' => 'helper', 'user_id' => User::factory()->create()->id])->assertStatus(422)->assertJsonPath('error', 'not_member');

        Sanctum::actingAs($beto); // montador: sem people.view, sem custo
        $this->getJson($this->p)->assertStatus(403);
        $this->getJson("{$this->p}/meta")->assertOk()->assertJsonPath('data.me.id', $e->id);
    }

    public function test_time_entries_self_service_overlap_approval_and_costing(): void
    {
        $beto = $this->member('assembler');
        $this->postJson("{$this->p}/importar-equipe")->assertOk();
        $e = Employee::where('user_id', $beto->id)->firstOrFail();
        $e->update(['hourly_cost_cents' => 3000]);
        $pr = Project::create(['code' => 'P'.random_int(100000, 999999), 'customer_user_id' => $this->owner->id, 'workshop_id' => $this->w->id, 'title' => 'Cozinha', 'status' => 'in_production']);
        $today = today()->toDateString();

        Sanctum::actingAs($beto);
        $id = $this->postJson("{$this->p}/horas", ['project_id' => $pr->id, 'stage' => 'assembly', 'work_date' => $today, 'started_at' => '08:00', 'ended_at' => '09:30'])->assertCreated()
            ->assertJsonPath('data.minutes', 90)->assertJsonPath('data.status', 'pending')->json('data.id');
        $this->postJson("{$this->p}/horas", ['stage' => 'assembly', 'work_date' => $today, 'started_at' => '09:00', 'ended_at' => '10:00'])->assertStatus(422)->assertJsonPath('error', 'overlap');
        $this->postJson("{$this->p}/horas", ['stage' => 'assembly', 'work_date' => today()->addDay()->toDateString(), 'minutes' => 30])->assertStatus(422)->assertJsonPath('error', 'future_date');
        $this->postJson("{$this->p}/horas", ['employee_id' => Employee::where('user_id', $this->owner->id)->value('id'), 'stage' => 'admin', 'work_date' => $today, 'minutes' => 30])->assertStatus(403);
        $this->postJson("{$this->p}/horas/decisao", ['ids' => [$id], 'approve' => true])->assertStatus(403); // não aprova as próprias horas
        $this->assertCount(1, $this->getJson("{$this->p}/horas")->assertOk()->json('data'));

        Sanctum::actingAs($this->owner);
        $this->postJson("{$this->p}/horas/decisao", ['ids' => [$id], 'approve' => false])->assertStatus(422)->assertJsonPath('error', 'reason_required');
        $this->postJson("{$this->p}/horas/decisao", ['ids' => [$id], 'approve' => true])->assertOk()->assertJsonPath('data.updated', 1);
        $this->deleteJson("{$this->p}/horas/{$id}")->assertStatus(409);
        // horas de montagem aprovadas entram no custeio: 90 min a R$ 30/h = R$ 45
        $c = $this->getJson("/api/v1/marceneiro/painel/{$this->w->id}/financeiro-erp/custeio/projetos/{$pr->id}")->assertOk();
        $row = collect($c->json('data.rows'))->firstWhere('key', 'assembly');
        $this->assertSame(4500, $row['actual']);

        $prod = $this->getJson("{$this->p}/produtividade?from={$today}&to={$today}")->assertOk();
        $this->assertSame(90, collect($prod->json('data.rows'))->firstWhere('employee_id', $e->id)['logged_minutes']);
        $this->assertSame(1, TimeEntry::where('status', 'approved')->count());
    }

    public function test_bonus_and_expense_claim_flow_to_finance_and_payroll(): void
    {
        $beto = $this->member('assembler');
        $this->postJson("{$this->p}/importar-equipe")->assertOk();
        $e = Employee::where('user_id', $beto->id)->firstOrFail();
        $e->update(['payroll_ref' => 'M-12']);
        $month = today()->format('Y-m');

        Sanctum::actingAs($beto);
        $cid = $this->post("{$this->p}/despesas", ['category' => 'fuel', 'description' => 'Gasolina da montagem', 'amount_cents' => 4790, 'spent_on' => today()->toDateString(),
            'receipt' => UploadedFile::fake()->image('recibo.jpg')], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
        $this->postJson("{$this->p}/despesas/{$cid}/decisao", ['approve' => true])->assertStatus(403);
        $this->get("{$this->p}/despesas/{$cid}/comprovante")->assertOk();

        Sanctum::actingAs($this->owner);
        $this->postJson("{$this->p}/despesas/{$cid}/lancar", ['due_on' => today()->toDateString()])->assertStatus(409);
        $this->postJson("{$this->p}/despesas/{$cid}/decisao", ['approve' => true])->assertOk();
        $tx = $this->postJson("{$this->p}/despesas/{$cid}/lancar", ['due_on' => today()->addDays(5)->toDateString()])->assertOk()->json('data.transaction_id');
        $this->assertSame('payable', FinancialTransaction::findOrFail($tx)->kind);

        $bid = $this->postJson("{$this->p}/{$e->id}/bonificacoes", ['description' => 'Meta de montagens', 'amount_cents' => 15000, 'month' => $month])->assertCreated()->json('data.id');
        $this->postJson("{$this->p}/bonificacoes/{$bid}/lancar", ['due_on' => today()->addDays(5)->toDateString()])->assertOk();
        $this->postJson("{$this->p}/bonificacoes/{$bid}/cancelar")->assertStatus(409);

        $pay = $this->getJson("{$this->p}/folha?month={$month}")->assertOk();
        $row = collect($pay->json('data.rows'))->firstWhere('employee_id', $e->id);
        $this->assertSame([15000, 4790], [$row['bonus_cents'], $row['reimbursement_cents']]);
        $this->assertStringContainsString('M-12', $this->get("{$this->p}/folha?month={$month}&format=csv")->assertOk()->getContent());

        $this->post("{$this->p}/{$e->id}/documentos", ['kind' => 'aso', 'expires_on' => today()->addDays(10)->toDateString(), 'file' => UploadedFile::fake()->createWithContent('aso.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF")],
            ['Accept' => 'application/json'])->assertCreated();
        $list = $this->getJson($this->p)->assertOk();
        $this->assertSame('expiring', collect($list->json('data.employees'))->firstWhere('id', $e->id)['attention']);
    }

    public function test_customer_portal_aggregates_and_signs_contract(): void
    {
        $customer = User::factory()->create();
        $pr = Project::create(['code' => 'P'.random_int(100000, 999999), 'customer_user_id' => $customer->id, 'workshop_id' => $this->w->id, 'title' => 'Guarda-roupa', 'status' => 'in_production']);
        $o = Order::create(['code' => 'MC-'.random_int(100000, 999999), 'workshop_id' => $this->w->id, 'customer_user_id' => $customer->id, 'project_id' => $pr->id, 'kind' => 'custom',
            'status' => 'in_production', 'subtotal_cents' => 300000, 'total_cents' => 300000]);
        ProductionOrder::create(['workshop_id' => $this->w->id, 'order_id' => $o->id, 'project_id' => $pr->id, 'code' => 'OP-'.random_int(100000, 999999), 'stage' => 'cutting']);
        OrderPaymentStage::create(['workshop_id' => $this->w->id, 'order_id' => $o->id, 'position' => 1, 'label' => 'Sinal', 'trigger' => 'approval', 'amount_cents' => 90000, 'status' => 'pending']);
        $body = 'Contrato de fabricação — texto final.';
        $k = Contract::create(['workshop_id' => $this->w->id, 'code' => 'CT-000001', 'template_version' => 1, 'order_id' => $o->id, 'kind' => 'manufacturing', 'title' => 'Contrato de fabricação', 'body' => $body,
            'content_hash' => hash('sha256', $body), 'status' => 'sent', 'token_hash' => hash('sha256', 'x'), 'sent_at' => now()]);

        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/v1/marceneiro/meus-contratos/{$k->id}")->assertNotFound();
        $this->assertSame([], $this->getJson('/api/v1/marceneiro/meu-portal')->assertOk()->json('data.orders'));

        Sanctum::actingAs($customer);
        $r = $this->getJson('/api/v1/marceneiro/meu-portal')->assertOk();
        $this->assertSame('Corte', $r->json('data.orders.0.production.stage_label'));
        $this->assertSame('Sinal', $r->json('data.orders.0.installments.0.label'));
        $this->assertSame('contract', $r->json('data.next.0.kind'));
        $this->assertSame([], $r->json('data.orders.0.invoices')); // nada de nota fingida
        $this->getJson("/api/v1/marceneiro/minhas-compras/{$o->id}/manual")->assertStatus(409)->assertJsonPath('error', 'manual_not_ready');
        $this->postJson("/api/v1/marceneiro/meus-contratos/{$k->id}/aceite", ['name' => 'Cliente Teste', 'document' => '52998224725', 'accept' => true])->assertOk()->assertJsonPath('data.status', 'signed');
        $this->assertSame('***.982.247-**', $k->fresh()->signer_document_masked);
    }
}
