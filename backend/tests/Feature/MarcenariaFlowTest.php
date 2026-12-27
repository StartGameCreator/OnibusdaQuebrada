<?php

namespace Tests\Feature;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Models\Commission;
use App\Domains\Marcenaria\Models\FinancialTransaction;
use App\Domains\Marcenaria\Models\Material;
use App\Domains\Marcenaria\Models\Message;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\Payment;
use App\Domains\Marcenaria\Models\PaymentAccount;
use App\Domains\Marcenaria\Models\PaymentWebhook;
use App\Domains\Marcenaria\Models\Plan;
use App\Domains\Marcenaria\Models\PlatformCharge;
use App\Domains\Marcenaria\Models\Project;
use App\Domains\Marcenaria\Models\Supplier;
use App\Domains\Marcenaria\Models\UsageEvent;
use App\Domains\Marcenaria\Models\Wallet;
use App\Domains\Marcenaria\Models\WhatsAppOutbox;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Payments\PlatformCheckout;
use App\Domains\Marcenaria\Services\ChargeService;
use App\Domains\Marcenaria\Services\McNotifier;
use App\Domains\Marcenaria\Services\PlanService;
use App\Domains\Marcenaria\Services\ReadinessService;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use Database\Seeders\AdvertisingSeeder;
use Database\Seeders\MarcenariaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Bateria do Marceneiros (ADR-063 a ADR-067) — roda no servidor com `php artisan test --filter=Marcenaria`.
 * Cobre: isolamento entre marcenarias, permissões por papel, versionamento e trava de validação, plano de corte
 * liberado só com validação, orçamento → aceite → pedido, webhook (assinatura, duplicidade, valor), checkout desligado,
 * agenda de montagem e anexos; fornecedores e cotações, projetos digitais e planos (ADR-068).
 */
class MarcenariaFlowTest extends TestCase
{
    use RefreshDatabase;

    private Workshop $a;

    private Workshop $b;

    private User $ownerA;

    private User $ownerB;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->seed(MarcenariaSeeder::class);
        $city = Municipality::query()->firstOrFail();
        $this->ownerA = User::factory()->create();
        $this->ownerB = User::factory()->create();
        $this->customer = User::factory()->create();
        $this->a = $this->workshop($this->ownerA, 'oficina-a', $city->id);
        $this->b = $this->workshop($this->ownerB, 'oficina-b', $city->id);
    }

    private function workshop(User $owner, string $slug, int $city): Workshop
    {
        $w = Workshop::create(['owner_user_id' => $owner->id, 'kind' => 'empresa', 'slug' => $slug, 'trade_name' => Str::headline($slug), 'municipality_id' => $city,
            'status' => 'active', 'plan_slug' => 'gratis', 'accepting_orders' => true, 'about' => str_repeat('Marcenaria de teste. ', 4)]);
        WorkshopMember::create(['workshop_id' => $w->id, 'user_id' => $owner->id, 'role' => 'owner', 'status' => 'active']);

        return $w;
    }

    private function member(Workshop $w, string $role): User
    {
        $u = User::factory()->create();
        WorkshopMember::create(['workshop_id' => $w->id, 'user_id' => $u->id, 'role' => $role, 'status' => 'active']);

        return $u;
    }

    /** Projeto gerado sem erro (balcão 800 × 720 × 560) para o cliente, na marcenaria A. */
    private function generatedProject(): Project
    {
        Sanctum::actingAs($this->ownerA);
        $id = $this->postJson("/api/v1/marceneiro/painel/{$this->a->id}/projetos", ['title' => 'Balcão da pia'])->assertCreated()->json('data.id');
        Project::whereKey($id)->update(['customer_user_id' => $this->customer->id]);
        $this->postJson("/api/v1/marceneiro/painel/{$this->a->id}/projetos/{$id}/gerar", ['modules' => [
            ['template' => 'base_cabinet', 'params' => ['width' => 800, 'height' => 720, 'depth' => 560, 'doors' => 2, 'shelves' => 1]],
        ]])->assertOk()->assertJsonPath('data.result.ok', true);

        return Project::findOrFail($id);
    }

    private function validate(Project $p): void
    {
        $this->postJson("/api/v1/marceneiro/painel/{$this->a->id}/projetos/{$p->id}/validar", ['checklist' => array_fill_keys(array_keys(McCatalog::VALIDATION_CHECKLIST), true)])
            ->assertOk()->assertJsonPath('data.is_preliminary', false);
    }

    // ------------------------------------------------------------------ isolamento e permissões

    public function test_member_of_one_workshop_cannot_reach_another(): void
    {
        $p = $this->generatedProject(); // projeto da A
        Sanctum::actingAs($this->ownerB);
        $this->getJson("/api/v1/marceneiro/painel/{$this->a->id}")->assertForbidden();
        $this->getJson("/api/v1/marceneiro/painel/{$this->a->id}/projetos")->assertForbidden();
        $this->getJson("/api/v1/marceneiro/painel/{$this->a->id}/vendas")->assertForbidden();
        // pelo próprio painel, o id do projeto da A não existe (IDOR)
        $this->getJson("/api/v1/marceneiro/painel/{$this->b->id}/projetos/{$p->id}")->assertNotFound();
        $this->postJson("/api/v1/marceneiro/painel/{$this->b->id}/projetos/{$p->id}/gerar", ['modules' => []])->assertNotFound();
    }

    public function test_roles_limit_actions(): void
    {
        $collab = $this->member($this->a, 'collaborator');
        Sanctum::actingAs($collab);
        $this->getJson("/api/v1/marceneiro/painel/{$this->a->id}/pedidos")->assertOk();
        $this->putJson("/api/v1/marceneiro/painel/{$this->a->id}", ['tagline' => 'x'])->assertForbidden();
        $this->postJson("/api/v1/marceneiro/painel/{$this->a->id}/projetos", ['title' => 'Teste'])->assertForbidden();

        $assembler = $this->member($this->a, 'assembler');
        Sanctum::actingAs($assembler);
        $this->getJson("/api/v1/marceneiro/painel/{$this->a->id}/projetos")->assertOk();
        $this->postJson("/api/v1/marceneiro/painel/{$this->a->id}/equipe", ['email' => 'x@y.z', 'role' => 'collaborator'])->assertForbidden();

        $designer = $this->member($this->a, 'designer');
        Sanctum::actingAs($designer);
        $this->postJson("/api/v1/marceneiro/painel/{$this->a->id}/pagamentos/conectar")->assertForbidden(); // só o dono liga a conta
    }

    public function test_customer_sees_only_own_projects_and_quotes(): void
    {
        $p = $this->generatedProject();
        Project::whereKey($p->id)->update(['status' => 'preliminary']);
        $other = User::factory()->create();
        Sanctum::actingAs($other);
        $this->getJson("/api/v1/marceneiro/meus-projetos/{$p->id}")->assertNotFound();
        Sanctum::actingAs($this->customer);
        $this->getJson("/api/v1/marceneiro/meus-projetos/{$p->id}")->assertOk();
    }

    // ------------------------------------------------------------------ versões e validação

    public function test_versions_and_validation_are_revoked_by_changes(): void
    {
        $p = $this->generatedProject();
        $this->assertSame(2, $p->versions()->count()); // v1 vazia + v2 gerada
        $this->validate($p);
        // corrigir um requisito derruba a validação
        $this->postJson("/api/v1/marceneiro/painel/{$this->a->id}/projetos/{$p->id}/requisitos", ['key' => 'width', 'value' => 800, 'unit' => 'mm'])->assertCreated();
        $this->assertTrue($p->fresh()->is_preliminary);
        // gerar de novo cria versão nova e mantém preliminar
        $this->postJson("/api/v1/marceneiro/painel/{$this->a->id}/projetos/{$p->id}/gerar", ['modules' => [
            ['template' => 'base_cabinet', 'params' => ['width' => 900, 'height' => 720, 'depth' => 560]],
        ]])->assertOk();
        $this->assertSame(3, $p->versions()->count());
        $this->assertTrue($p->fresh()->is_preliminary);
    }

    public function test_missing_dimension_is_never_invented(): void
    {
        Sanctum::actingAs($this->ownerA);
        $id = $this->postJson("/api/v1/marceneiro/painel/{$this->a->id}/projetos", ['title' => 'Sem medida'])->json('data.id');
        $this->postJson("/api/v1/marceneiro/painel/{$this->a->id}/projetos/{$id}/gerar", ['modules' => [['template' => 'wardrobe', 'params' => ['width' => 1800]]]])
            ->assertOk()->assertJsonPath('data.result.ok', false)->assertJsonPath('data.status', 'awaiting_info');
    }

    // ------------------------------------------------------------------ plano de corte só com validação

    public function test_cutting_plan_needs_validation_to_be_final(): void
    {
        $p = $this->generatedProject();
        $mdf18 = Material::where('sku', 'GEN-MDF18')->value('id');
        $hdf6 = Material::where('sku', 'GEN-HDF6')->value('id');
        $base = "/api/v1/marceneiro/painel/{$this->a->id}/projetos/{$p->id}";
        $this->putJson("{$base}/materiais", ['choices' => ['carcass_18' => $mdf18, 'front_18' => $mdf18, 'back_6' => $hdf6]])->assertOk();
        // chapa de 15 mm em peça de 18 mm é recusada
        $mdf15 = Material::where('sku', 'GEN-MDF15')->value('id');
        $this->putJson("{$base}/materiais", ['choices' => ['carcass_18' => $mdf15]])->assertStatus(422);
        $planId = $this->postJson("{$base}/plano-corte", ['algorithm' => 'maxrects', 'kerf' => 4, 'trim' => 10])->assertCreated()->json('data.id');
        $this->postJson("{$base}/plano-corte/{$planId}/finalizar")->assertStatus(422); // preliminar
        $this->validate($p);
        $planId = $this->postJson("{$base}/plano-corte", ['algorithm' => 'guillotine', 'kerf' => 4, 'trim' => 10])->assertCreated()->json('data.id');
        $this->postJson("{$base}/plano-corte/{$planId}/finalizar")->assertOk()->assertJsonPath('data.status', 'final');
        $this->postJson("{$base}/documentos", ['kind' => 'assembly_manual'])->assertCreated();
    }

    // ------------------------------------------------------------------ orçamento, pedido e pagamento

    private function pricedQuoteAccepted(int $expectedTotal = 50000): Order
    {
        $p = $this->generatedProject();
        $w = $this->a->id;
        $base = "/api/v1/marceneiro/painel/{$w}/projetos/{$p->id}";
        foreach (['GEN-MDF18' => ['price_sheet_cents' => 30000], 'GEN-HDF6' => ['price_sheet_cents' => 9000], 'GEN-FITA045' => ['price_m_cents' => 120], 'GEN-FITA1' => ['price_m_cents' => 200]] as $sku => $price) {
            $this->putJson("/api/v1/marceneiro/painel/{$w}/catalogo/materiais/".Material::where('sku', $sku)->value('id').'/preco', $price)->assertOk();
        }
        $ids = Material::pluck('id', 'sku');
        $this->putJson("{$base}/materiais", ['choices' => ['carcass_18' => $ids['GEN-MDF18'], 'front_18' => $ids['GEN-MDF18'], 'back_6' => $ids['GEN-HDF6'],
            'edge' => ['0.45' => $ids['GEN-FITA045'], '1.00' => $ids['GEN-FITA1']]]])->assertOk();
        $this->postJson("{$base}/plano-corte", ['algorithm' => 'maxrects', 'kerf' => 4, 'trim' => 10])->assertCreated();
        // ferragens genéricas sem preço: o orçamento "móvel" é bloqueado; "só projeto" passa
        $this->postJson("{$base}/orcamentos", ['commercial_mode' => 'full', 'services' => []])->assertStatus(422);
        $qid = $this->postJson("{$base}/orcamentos", ['commercial_mode' => 'project_only', 'services' => [
            ['kind' => 'design', 'description' => 'Projeto técnico', 'quantity' => 1, 'unit' => 'un', 'unit_price_cents' => 50000],
        ]])->assertCreated()->assertJsonPath('data.total_cents', $expectedTotal)->json('data.id');
        $this->postJson("/api/v1/marceneiro/painel/{$w}/orcamentos/{$qid}/enviar")->assertStatus(422); // preliminar
        $this->validate($p);
        $this->postJson("/api/v1/marceneiro/painel/{$w}/orcamentos/{$qid}/enviar")->assertOk()->assertJsonPath('data.status', 'sent');

        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/v1/marceneiro/orcamentos/{$qid}")->assertNotFound();
        Sanctum::actingAs($this->customer);
        $this->getJson("/api/v1/marceneiro/orcamentos/{$qid}")->assertOk()->assertJsonPath('data.commission_cents', null);
        $oid = $this->postJson("/api/v1/marceneiro/orcamentos/{$qid}/aceitar", ['delivery_address' => 'Rua de Teste, 100', 'terms' => true])->assertCreated()->json('data.id');

        return Order::findOrFail($oid);
    }

    public function test_quote_accept_creates_order_and_checkout_is_off_by_default(): void
    {
        $o = $this->pricedQuoteAccepted();
        $this->assertSame('awaiting_payment', $o->status);
        $this->postJson("/api/v1/marceneiro/minhas-compras/{$o->id}/pagar")->assertStatus(422);
        // não dá para iniciar produção sem pagamento
        Sanctum::actingAs($this->ownerA);
        $this->postJson("/api/v1/marceneiro/painel/{$this->a->id}/vendas/{$o->id}/situacao", ['status' => 'in_production'])->assertStatus(422);
    }

    public function test_webhook_signature_duplicates_and_amount(): void
    {
        config(['services.mercadopago.webhook_secret' => 'segredo']);
        $o = $this->pricedQuoteAccepted();
        $acc = PaymentAccount::create(['workshop_id' => $o->workshop_id, 'mp_user_id' => '999', 'access_token' => 'TEST-token', 'status' => 'connected', 'expires_at' => now()->addDays(100)]);
        $pay = Payment::create(['order_id' => $o->id, 'workshop_id' => $o->workshop_id, 'idempotency_key' => (string) Str::uuid(), 'status' => 'pending',
            'amount_cents' => $o->total_cents, 'marketplace_fee_cents' => $o->commission_cents]);
        $send = function (string $requestId, string $dataId, bool $good = true) {
            $ts = (string) time();
            $sig = hash_hmac('sha256', "id:{$dataId};request-id:{$requestId};ts:{$ts};", $good ? 'segredo' : 'outro');

            return $this->withHeaders(['x-signature' => "ts={$ts},v1={$sig}", 'x-request-id' => $requestId])
                ->postJson("/api/v1/marceneiro/mercadopago/webhook?data.id={$dataId}&type=payment", ['type' => 'payment', 'user_id' => '999', 'data' => ['id' => $dataId]]);
        };

        // assinatura falsa: 401, nada muda
        $send('req-1', '555', false)->assertStatus(401);
        $this->assertSame('awaiting_payment', $o->fresh()->status);

        // valor diferente: não aprova
        Http::fake(['api.mercadopago.com/v1/payments/556' => Http::response(['id' => 556, 'status' => 'approved', 'external_reference' => $pay->idempotency_key,
            'transaction_amount' => ($o->total_cents + 100) / 100, 'currency_id' => 'BRL'])]);
        $send('req-2', '556')->assertOk();
        $this->assertSame('awaiting_payment', $o->fresh()->status);

        // correto: aprova uma vez; a mesma notificação repetida é ignorada
        Http::fake(['api.mercadopago.com/v1/payments/557' => Http::response(['id' => 557, 'status' => 'approved', 'external_reference' => $pay->idempotency_key,
            'transaction_amount' => $o->total_cents / 100, 'currency_id' => 'BRL', 'payment_type_id' => 'bank_transfer', 'installments' => 1,
            'fee_details' => [['type' => 'mercadopago_fee', 'amount' => 1.0], ['type' => 'application_fee', 'amount' => $o->commission_cents / 100]],
            'transaction_details' => ['net_received_amount' => ($o->total_cents - 100 - $o->commission_cents) / 100]])]);
        $send('req-3', '557')->assertOk()->assertJsonPath('status', 'processed');
        $this->assertSame('paid', $o->fresh()->status);
        $this->assertSame('payment_approved', $o->project->fresh()->status);
        $send('req-3', '557')->assertOk()->assertJsonPath('status', 'ignored');
        $this->assertSame(1, PaymentWebhook::where('request_id', 'req-3')->count());
        $this->assertSame(1, Commission::where('order_id', $o->id)->count());
        unset($acc);
    }

    public function test_webhook_that_fails_midway_is_retried_and_approves(): void
    {
        config(['services.mercadopago.webhook_secret' => 'segredo']);
        $o = $this->pricedQuoteAccepted();
        PaymentAccount::create(['workshop_id' => $o->workshop_id, 'mp_user_id' => '999', 'access_token' => 'TEST-token', 'status' => 'connected', 'expires_at' => now()->addDays(100)]);
        $pay = Payment::create(['order_id' => $o->id, 'workshop_id' => $o->workshop_id, 'idempotency_key' => (string) Str::uuid(), 'status' => 'pending',
            'amount_cents' => $o->total_cents, 'marketplace_fee_cents' => $o->commission_cents]);
        Http::fakeSequence('api.mercadopago.com/v1/payments/600')->pushStatus(503)->push(['id' => 600, 'status' => 'approved', 'external_reference' => $pay->idempotency_key,
            'transaction_amount' => $o->total_cents / 100, 'currency_id' => 'BRL', 'payment_type_id' => 'bank_transfer', 'installments' => 1]);
        $ts = (string) time();
        $send = fn () => $this->withHeaders(['x-signature' => "ts={$ts},v1=".hash_hmac('sha256', "id:600;request-id:req-9;ts:{$ts};", 'segredo'), 'x-request-id' => 'req-9'])
            ->postJson('/api/v1/marceneiro/mercadopago/webhook?data.id=600&type=payment', ['type' => 'payment', 'user_id' => '999', 'data' => ['id' => '600']]);

        // Mercado Pago fora do ar na consulta: responde 500 para ele mandar de novo
        $send()->assertStatus(500)->assertJsonPath('status', 'retry');
        $this->assertSame('awaiting_payment', $o->fresh()->status);

        $send()->assertOk()->assertJsonPath('status', 'processed');
        $this->assertSame('paid', $o->fresh()->status);
        $this->assertSame(1, PaymentWebhook::where('request_id', 'req-9')->count());
        $send()->assertOk()->assertJsonPath('status', 'ignored');
    }

    // ------------------------------------------------------------------ agenda de montagem e anexos (ADR-067)

    public function test_assembly_scheduling_only_after_ready(): void
    {
        $o = $this->pricedQuoteAccepted();
        Sanctum::actingAs($this->customer);
        $this->postJson("/api/v1/marceneiro/minhas-compras/{$o->id}/montagem", ['starts_at' => now()->addDays(5)->setTime(10, 0)->toIso8601String()])->assertStatus(422);
    }

    public function test_chat_attachment_is_private_to_participants(): void
    {
        Storage::fake('local');
        Sanctum::actingAs($this->customer);
        $cid = $this->postJson("/api/v1/marceneiro/profissionais/{$this->a->slug}/conversa")->assertOk()->json('data.id');
        $file = UploadedFile::fake()->create('medidas.pdf', 120, 'application/pdf');
        $mid = $this->post("/api/v1/marceneiro/conversas/{$cid}/anexo", ['file' => $file], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
        $this->get("/api/v1/marceneiro/conversas/{$cid}/anexos/{$mid}")->assertOk();
        Sanctum::actingAs($this->ownerB);
        $this->get("/api/v1/marceneiro/conversas/{$cid}/anexos/{$mid}")->assertNotFound();
        Sanctum::actingAs($this->ownerA);
        $this->get("/api/v1/marceneiro/painel/{$this->a->id}/conversas/{$cid}/anexos/{$mid}")->assertOk();
    }

    // ------------------------------------------------------------------ estoque e financeiro (ADR-067)

    public function test_finance_and_stock_are_isolated(): void
    {
        Sanctum::actingAs($this->ownerA);
        $this->postJson("/api/v1/marceneiro/painel/{$this->a->id}/financeiro", ['kind' => 'payable', 'category' => 'aluguel', 'description' => 'Aluguel do galpão',
            'amount_cents' => 150000, 'due_on' => now()->addDays(3)->toDateString()])->assertCreated();
        $mid = Material::where('sku', 'GEN-MDF18')->value('id');
        $this->postJson("/api/v1/marceneiro/painel/{$this->a->id}/estoque/movimentos", ['item_type' => 'material', 'item_id' => $mid, 'kind' => 'in', 'quantity' => 10, 'note' => 'compra'])->assertCreated();
        Sanctum::actingAs($this->ownerB);
        $this->getJson("/api/v1/marceneiro/painel/{$this->b->id}/financeiro")->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/marceneiro/painel/{$this->b->id}/estoque")->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/marceneiro/painel/{$this->a->id}/financeiro")->assertForbidden();
    }

    // ------------------------------------------------------------------ fornecedores e cotações (ADR-068)

    public function test_supplier_quotes_compare_and_accept(): void
    {
        $sup = User::factory()->create();
        Sanctum::actingAs($sup);
        $this->putJson('/api/v1/marceneiro/fornecedor', ['name' => 'Madeireira Teste', 'kinds' => ['chapas', 'fitas']])->assertCreated()->assertJsonPath('data.status', 'pending');
        $other = User::factory()->create();
        Sanctum::actingAs($other);
        $this->putJson('/api/v1/marceneiro/fornecedor', ['name' => 'Frete Teste', 'kinds' => ['transporte']])->assertCreated();

        Sanctum::actingAs($this->ownerA);
        $rid = $this->postJson("/api/v1/marceneiro/painel/{$this->a->id}/cotacoes", ['title' => 'Chapas do balcão', 'kinds' => ['chapas'],
            'items' => [['name' => 'MDF 18 mm', 'quantity' => 3, 'unit' => 'chapa'], ['name' => 'Fita 22 mm', 'quantity' => 12.5, 'unit' => 'm']],
            'closes_at' => now()->addDays(5)->toIso8601String()])->assertCreated()->json('data.id');

        Sanctum::actingAs($sup);
        $this->getJson('/api/v1/marceneiro/fornecedor/cotacoes')->assertOk()->assertJsonCount(0, 'data'); // ainda em análise
        Supplier::where('owner_user_id', $sup->id)->update(['status' => 'active']);
        Supplier::where('owner_user_id', $other->id)->update(['status' => 'active']);
        $this->getJson('/api/v1/marceneiro/fornecedor/cotacoes')->assertOk()->assertJsonCount(1, 'data');
        // 3 × 250,00 + 12,5 × 1,80 = 750,00 + 22,50 = 772,50
        $this->postJson("/api/v1/marceneiro/fornecedor/cotacoes/{$rid}/resposta", ['items' => ['item:1' => ['unit_price_cents' => 25000, 'available' => true],
            'item:2' => ['unit_price_cents' => 180, 'available' => true]], 'delivery_days' => 3])->assertCreated()->assertJsonPath('data.total_cents', 77250);

        Sanctum::actingAs($other); // área diferente: não vê
        $this->getJson('/api/v1/marceneiro/fornecedor/cotacoes')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/marceneiro/fornecedor/cotacoes/{$rid}")->assertNotFound();

        Sanctum::actingAs($this->ownerB);
        $this->getJson("/api/v1/marceneiro/painel/{$this->a->id}/cotacoes/{$rid}")->assertForbidden();
        $this->getJson("/api/v1/marceneiro/painel/{$this->b->id}/cotacoes/{$rid}")->assertNotFound();

        Sanctum::actingAs($this->ownerA);
        $show = $this->getJson("/api/v1/marceneiro/painel/{$this->a->id}/cotacoes/{$rid}")->assertOk()->assertJsonPath('data.comparison.cheapest_complete.total_cents', 77250);
        $respId = $show->json('data.responses.0.id');
        $this->postJson("/api/v1/marceneiro/painel/{$this->a->id}/cotacoes/{$rid}/escolher", ['response_id' => $respId, 'due_on' => now()->addDays(10)->toDateString()])
            ->assertOk()->assertJsonPath('data.status', 'closed');
        $this->assertSame(77250, (int) FinancialTransaction::where('workshop_id', $this->a->id)->where('kind', 'payable')->value('amount_cents'));

        Sanctum::actingAs($sup);
        $this->postJson("/api/v1/marceneiro/fornecedor/cotacoes/{$rid}/resposta", ['items' => ['item:1' => ['unit_price_cents' => 1, 'available' => true]]])->assertStatus(422);
        // o fornecedor nunca recebe os preços nem os dados do cliente da marcenaria
        $this->assertArrayNotHasKey('responses', $this->getJson("/api/v1/marceneiro/fornecedor/cotacoes/{$rid}")->assertOk()->json('data'));
    }

    // ------------------------------------------------------------------ projetos digitais (ADR-068)

    private function validatedProjectWithFinalPlan(): Project
    {
        $p = $this->generatedProject();
        $ids = Material::pluck('id', 'sku');
        $base = "/api/v1/marceneiro/painel/{$this->a->id}/projetos/{$p->id}";
        $this->putJson("{$base}/materiais", ['choices' => ['carcass_18' => $ids['GEN-MDF18'], 'front_18' => $ids['GEN-MDF18'], 'back_6' => $ids['GEN-HDF6']]])->assertOk();
        $this->validate($p);
        $planId = $this->postJson("{$base}/plano-corte", ['algorithm' => 'guillotine', 'kerf' => 4, 'trim' => 10])->assertCreated()->json('data.id');
        $this->postJson("{$base}/plano-corte/{$planId}/finalizar")->assertOk();

        return $p->refresh();
    }

    public function test_digital_product_is_released_only_after_payment(): void
    {
        Storage::fake('local');
        $p = $this->validatedProjectWithFinalPlan();
        $w = $this->a->id;
        $this->postJson("/api/v1/marceneiro/painel/{$w}/projetos-digitais", ['project_id' => $p->id, 'title' => 'Balcão de pia 80 cm', 'price_cents' => 4900, 'license' => 'pessoal'])
            ->assertStatus(422); // sem declarar direito de venda
        $did = $this->postJson("/api/v1/marceneiro/painel/{$w}/projetos-digitais", ['project_id' => $p->id, 'title' => 'Balcão de pia 80 cm', 'price_cents' => 4900, 'license' => 'pessoal',
            'rights_confirmed' => true])->assertCreated()->json('data.id');
        $this->post("/api/v1/marceneiro/painel/{$w}/projetos-digitais/{$did}/arquivos", ['file' => UploadedFile::fake()->create('corte.dxf', 30)], ['Accept' => 'application/json'])
            ->assertCreated();
        $slug = $this->postJson("/api/v1/marceneiro/painel/{$w}/projetos-digitais/{$did}/publicar", ['published' => true])->assertOk()->json('data.slug');

        $public = $this->getJson("/api/v1/marceneiro/projetos-digitais/{$slug}")->assertOk()->json('data');
        $this->assertArrayNotHasKey('package', $public);
        $this->assertArrayNotHasKey('files', $public);

        Sanctum::actingAs($this->ownerA); // da própria marcenaria não compra
        $this->postJson("/api/v1/marceneiro/projetos-digitais/{$slug}/comprar")->assertStatus(422);

        $buyer = User::factory()->create();
        Sanctum::actingAs($buyer);
        $oid = $this->postJson("/api/v1/marceneiro/projetos-digitais/{$slug}/comprar")->assertCreated()->assertJsonPath('data.status', 'awaiting_payment')->json('data.id');
        $this->getJson("/api/v1/marceneiro/meus-projetos-digitais/{$oid}")->assertForbidden(); // sem pagamento

        Order::whereKey($oid)->update(['status' => 'paid', 'paid_at' => now()]); // pagamento confirmado (webhook testado acima)
        $content = $this->getJson("/api/v1/marceneiro/meus-projetos-digitais/{$oid}")->assertOk();
        $this->assertNotNull($content->json('data.package.plan'));
        $this->assertStringNotContainsString($this->customer->email, $content->getContent()); // nada do cliente original
        $this->assertSame('completed', Order::find($oid)->status); // primeiro acesso conclui
        $fileId = $content->json('data.files.0.id');
        $url = $this->postJson("/api/v1/marceneiro/meus-projetos-digitais/{$oid}/arquivos/{$fileId}/link")->assertOk()->json('data.url');
        $this->get($url)->assertOk();
        $this->get(preg_replace('/([?&]u=)\d+/', '${1}999999', $url))->assertForbidden(); // assinatura não bate

        Sanctum::actingAs($this->customer);
        $this->getJson("/api/v1/marceneiro/meus-projetos-digitais/{$oid}")->assertNotFound();
        Sanctum::actingAs($buyer);
        $this->postJson("/api/v1/marceneiro/projetos-digitais/{$slug}/comprar")->assertStatus(422); // já comprou
    }

    // ------------------------------------------------------------------ planos (ADR-068)

    public function test_plan_request_activation_and_expiry(): void
    {
        $pro = Plan::create(['slug' => 'pro-teste', 'name' => 'Profissional', 'price_cents' => 9900, 'interval' => 'month', 'active' => true]);
        Sanctum::actingAs($this->ownerA);
        $this->postJson("/api/v1/marceneiro/painel/{$this->a->id}/plano/pedido", ['plan_slug' => 'pro-teste'])->assertOk()->assertJsonPath('data.requested_slug', 'pro-teste');
        $this->postJson("/api/v1/admin/marcenaria/vitrines/{$this->a->id}/plano", ['plan_slug' => 'pro-teste', 'periods' => 1, 'note' => 'pix'])->assertForbidden();

        app(PlanService::class)->activate($this->a->refresh(), $pro, 1, null, 'pix recebido', $this->ownerA);
        $this->assertSame('pro-teste', $this->a->refresh()->plan_slug);
        $this->assertSame(9900, (int) FinancialTransaction::where('workshop_id', $this->a->id)->where('category', 'assinatura_plataforma')->value('amount_cents'));

        $this->a->update(['plan_expires_at' => now()->subMinute()]);
        app(PlanService::class)->expire();
        $this->assertNotSame('pro-teste', $this->a->refresh()->plan_slug);
        $this->assertNull($this->a->plan_expires_at);
    }

    // ------------------------------------------------------------------ publicidade e WhatsApp (ADR-069)

    public function test_whatsapp_consent_is_explicit_and_nothing_is_queued_without_provider(): void
    {
        Sanctum::actingAs($this->customer);
        $this->getJson('/api/v1/marceneiro/notificacoes')->assertOk()->assertJsonPath('data.available', false)->assertJsonPath('data.opt_in', false);
        $this->putJson('/api/v1/marceneiro/notificacoes', ['whatsapp_opt_in' => true, 'phone' => '123'])->assertStatus(422);
        $this->putJson('/api/v1/marceneiro/notificacoes', ['whatsapp_opt_in' => true, 'phone' => '(11) 98888-7777', 'events' => ['mc.order']])
            ->assertOk()->assertJsonPath('data.opt_in', true)->assertJsonPath('data.events', ['mc.order']);
        app(McNotifier::class)->send('mc.order', ['status_label' => 'Pronto'], [$this->customer->id]);
        $this->assertSame(0, WhatsAppOutbox::count()); // sem provedor, nada na fila
        $this->putJson('/api/v1/marceneiro/notificacoes', ['whatsapp_opt_in' => false])->assertOk()->assertJsonPath('data.phone_masked', null);
    }

    public function test_marceneiro_ad_placements_exist_and_supplier_ads_flag_is_public(): void
    {
        $this->seed(AdvertisingSeeder::class);
        $this->getJson('/api/v1/ads?placement=marceneiro_banner')->assertOk();
        $this->getJson('/api/v1/ads/list?placement=marceneiro_fornecedores')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/marceneiro/catalog')->assertOk()->assertJsonPath('data.supplier_ads_enabled', false);
    }

    // ------------------------------------------------------------------ cobranças de segundo nível (ADR-070)

    public function test_second_level_services_are_free_but_metered(): void
    {
        $p = $this->generatedProject(); // gerar versão = project_generate
        $this->assertSame(1, UsageEvent::where('feature', 'project_generate')->where('mode', 'free')->where('amount_cents', 0)->count());
        $this->getJson("/api/v1/marceneiro/painel/{$this->a->id}/consumo")->assertOk()->assertJsonPath('data.wallet.balance_cents', 0);
        $this->postJson('/api/v1/marceneiro/assistente', ['text' => 'Quero um balcão de 80 cm de largura'])->assertOk();
        $this->assertSame(1, UsageEvent::where('feature', 'public_assistant')->count());
    }

    public function test_charging_rules_wallet_and_customer_pass_through(): void
    {
        $charges = app(ChargeService::class);
        $charges->saveRule('project_generate', ['enabled' => true, 'payer' => 'workshop', 'price_cents' => 200, 'free_quota_month' => 0], $this->ownerA);
        Sanctum::actingAs($this->ownerA);
        $id = $this->postJson("/api/v1/marceneiro/painel/{$this->a->id}/projetos", ['title' => 'Estante'])->assertCreated()->json('data.id');
        $gen = fn () => $this->postJson("/api/v1/marceneiro/painel/{$this->a->id}/projetos/{$id}/gerar", ['modules' => [
            ['template' => 'base_cabinet', 'params' => ['width' => 800, 'height' => 720, 'depth' => 560, 'doors' => 2, 'shelves' => 1]]]]);
        $gen()->assertStatus(402); // sem saldo
        $charges->topUp('workshop', $this->a->id, 500, 'topup', 'pix', $this->ownerA);
        $gen()->assertOk();
        $this->assertSame(300, (int) Wallet::where('owner_type', 'workshop')->where('owner_id', $this->a->id)->value('balance_cents'));
        // regra inválida: digital só pode ser paga pela marcenaria; ligar sem preço é recusado
        $this->expectException(TrackingException::class);
        $charges->saveRule('digital_publish', ['enabled' => true, 'payer' => 'customer', 'price_cents' => 100], $this->ownerA);
    }

    public function test_customer_paid_fees_go_into_the_quote_as_platform_commission(): void
    {
        app(ChargeService::class)->saveRule('cutting_plan', ['enabled' => true, 'payer' => 'customer', 'price_cents' => 1500, 'free_quota_month' => 0], $this->ownerA);
        $o = $this->pricedQuoteAccepted(51500); // gera plano de corte (1 uso = R$ 15,00 para o cliente) e orçamento "só projeto" de R$ 500,00
        $this->assertSame(51500, (int) $o->total_cents);
        $this->assertSame(1500, (int) $o->items()->where('kind', 'platform')->value('total_cents'));
        $this->assertGreaterThanOrEqual(1500, (int) $o->commission_cents);
    }

    // ------------------------------------------------------------------ itens 9 e 10 (ADR-071)

    public function test_platform_payment_tops_up_wallet_and_activates_plan_once(): void
    {
        config(['onibus.marcenaria.platform_checkout_enabled' => true, 'services.mercadopago.platform_access_token' => 'TEST-x', 'services.mercadopago.webhook_secret' => 's']);
        $pc = app(PlatformCheckout::class);
        $top = PlatformCharge::create(['reference' => 'plat_t1', 'kind' => 'wallet_topup', 'owner_type' => 'workshop', 'owner_id' => $this->a->id,
            'amount_cents' => 5000, 'status' => 'pending', 'created_by_user_id' => $this->ownerA->id]);
        $mp = ['id' => 99, 'status' => 'approved', 'external_reference' => 'plat_t1', 'transaction_amount' => 50.0, 'currency_id' => 'BRL'];
        $pc->apply($mp);
        $pc->apply($mp); // repetido: não credita duas vezes
        $this->assertSame(5000, (int) Wallet::where('owner_type', 'workshop')->where('owner_id', $this->a->id)->value('balance_cents'));
        try {
            $pc->apply(['id' => 100, 'status' => 'approved', 'external_reference' => 'plat_t1', 'transaction_amount' => 1.0, 'currency_id' => 'BRL']);
            $this->fail('valor diferente devia ser recusado');
        } catch (TrackingException) {
        }
        $plan = Plan::create(['slug' => 'pro-site', 'name' => 'Profissional', 'price_cents' => 9900, 'interval' => 'month', 'active' => true]);
        PlatformCharge::create(['reference' => 'plat_p1', 'kind' => 'plan', 'owner_type' => 'workshop', 'owner_id' => $this->a->id, 'plan_id' => $plan->id,
            'amount_cents' => 9900, 'status' => 'pending', 'created_by_user_id' => $this->ownerA->id]);
        $pc->apply(['id' => 101, 'status' => 'approved', 'external_reference' => 'plat_p1', 'transaction_amount' => 99.0, 'currency_id' => 'BRL']);
        $this->assertSame('pro-site', $this->a->refresh()->plan_slug);
    }

    public function test_calls_relay_signaling_only_when_enabled(): void
    {
        Sanctum::actingAs($this->customer);
        $cid = $this->postJson("/api/v1/marceneiro/profissionais/{$this->a->slug}/conversa")->assertOk()->json('data.id');
        $body = ['action' => 'ring', 'call_id' => 'abcdef12-3456', 'video' => false];
        $this->postJson("/api/v1/marceneiro/conversas/{$cid}/chamada", $body)->assertStatus(422);
        $this->getJson('/api/v1/marceneiro/chamadas/config')->assertOk()->assertJsonPath('data.enabled', false);
        config(['services.webrtc.enabled' => true, 'services.webrtc.turn_url' => 'turn:t:3478', 'services.webrtc.turn_secret' => 'k']);
        $this->getJson('/api/v1/marceneiro/chamadas/config')->assertOk()->assertJsonPath('data.ice_servers.1.urls.0', 'turn:t:3478');
        $this->postJson("/api/v1/marceneiro/conversas/{$cid}/chamada", $body)->assertOk();
        $this->postJson("/api/v1/marceneiro/conversas/{$cid}/chamada", ['action' => 'hangup', 'call_id' => 'abcdef12-3456', 'duration_s' => 125])->assertOk();
        $this->assertSame(1, Message::where('conversation_id', $cid)->where('kind', 'system')->where('body', 'like', 'Chamada de voz%')->count());
        Sanctum::actingAs($this->ownerB); // fora da conversa
        $this->postJson("/api/v1/marceneiro/conversas/{$cid}/chamada", $body)->assertNotFound();
    }

    public function test_readiness_never_exposes_secrets(): void
    {
        config(['services.mercadopago.webhook_secret' => 'segredo-que-nao-pode-vazar', 'services.google.client_secret' => 'outro-segredo']);
        $out = json_encode(app(ReadinessService::class)->check());
        $this->assertStringNotContainsString('segredo-que-nao-pode-vazar', $out);
        $this->assertStringNotContainsString('outro-segredo', $out);
        Sanctum::actingAs($this->ownerA);
        $this->getJson('/api/v1/admin/marcenaria/prontidao')->assertForbidden();
    }

    // ------------------------------------------------------------------ tutorial com balões (ADR-072)

    public function test_tutorial_progress_is_saved_per_person(): void
    {
        Sanctum::actingAs($this->customer);
        $this->getJson('/api/v1/marceneiro/tutoriais')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson('/api/v1/marceneiro/tutoriais', ['items' => [['tour' => 'inicio', 'status' => 'done', 'version' => 1], ['tour' => 'busca', 'status' => 'skipped']]])
            ->assertOk()->assertJsonPath('data.inicio.status', 'done')->assertJsonPath('data.busca.status', 'skipped');
        $this->postJson('/api/v1/marceneiro/tutoriais', ['items' => [['tour' => 'Inválido!', 'status' => 'done']]])->assertStatus(422);
        Sanctum::actingAs($this->ownerA); // outra pessoa não herda
        $this->getJson('/api/v1/marceneiro/tutoriais')->assertOk()->assertJsonCount(0, 'data');
        Sanctum::actingAs($this->customer);
        $this->deleteJson('/api/v1/marceneiro/tutoriais')->assertOk();
        $this->getJson('/api/v1/marceneiro/tutoriais')->assertOk()->assertJsonCount(0, 'data');
    }
}
