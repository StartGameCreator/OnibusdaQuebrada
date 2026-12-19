<?php

namespace Tests\Feature;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Models\CashMovement;
use App\Domains\Marcenaria\Models\FinancialTransaction;
use App\Domains\Marcenaria\Models\Inventory;
use App\Domains\Marcenaria\Models\Material;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Marcenaria\Models\WorkshopMember;
use Database\Seeders\MarcenariaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * PDV e caixa (ADR-074). Rodar no servidor: php artisan test --filter=ErpPos
 * Valores conferidos à mão (mesmos casos de tests/Marcenaria/erp_pos_cases.php).
 */
class ErpPosTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Workshop $w;

    private string $base;

    private int $register;

    private int $session;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->seed(MarcenariaSeeder::class);
        $city = Municipality::query()->firstOrFail()->id;
        $this->owner = User::factory()->create();
        Sanctum::actingAs($this->owner);
        $this->w = Workshop::findOrFail($this->postJson('/api/v1/marceneiro/vitrines', ['kind' => 'empresa', 'trade_name' => 'Oficina PDV', 'municipality_id' => $city])->assertCreated()->json('data.id'));
        $this->base = "/api/v1/marceneiro/painel/{$this->w->id}/pdv";
        $this->register = $this->getJson("{$this->base}/caixas")->assertOk()->json('data.0.id');
        $this->session = $this->postJson("{$this->base}/caixas/{$this->register}/abrir", ['opening_cents' => 10000])->assertCreated()->json('data.id');
    }

    private function member(string $role): User
    {
        $u = User::factory()->create();
        WorkshopMember::create(['workshop_id' => $this->w->id, 'user_id' => $u->id, 'role' => $role, 'status' => 'active']);

        return $u;
    }

    private function product(array $over = []): int
    {
        return $this->postJson("{$this->base}/produtos", $over + ['sku' => 'PUX-01', 'name' => 'Puxador 128 mm', 'kind' => 'good', 'unit' => 'un', 'price_cents' => 1999, 'track_stock' => true])
            ->assertCreated()->json('data.id');
    }

    private function sale(array $items, array $payments, array $extra = []): TestResponse
    {
        return $this->postJson("{$this->base}/vendas", $extra + ['client_uuid' => (string) Str::uuid(), 'register_id' => $this->register, 'items' => $items, 'payments' => $payments]);
    }

    public function test_cash_sale_with_change_moves_stock_cash_and_ledger_and_is_idempotent(): void
    {
        $pid = $this->product();
        $this->postJson("/api/v1/marceneiro/painel/{$this->w->id}/estoque/movimentos", ['item_type' => 'product', 'item_id' => $pid, 'kind' => 'in', 'quantity' => 10]);
        $uuid = (string) Str::uuid();
        $body = ['client_uuid' => $uuid, 'register_id' => $this->register, 'items' => [['kind' => 'product', 'product_id' => $pid, 'quantity' => 1.5, 'unit_price_cents' => 999999]],
            'payments' => [['method' => 'cash', 'amount_cents' => 5000]]];
        // preço enviado diferente do cadastro: dono pode (prices.edit), mas aqui testamos o recálculo sem o preço enviado
        unset($body['items'][0]['unit_price_cents']);
        $r = $this->postJson("{$this->base}/vendas", $body)->assertCreated();
        $r->assertJsonPath('data.total_cents', 2999)->assertJsonPath('data.change_cents', 2001)->assertJsonPath('data.receipt.fiscal', false);
        $this->postJson("{$this->base}/vendas", $body)->assertOk()->assertJsonPath('data.code', $r->json('data.code')); // reenvio não duplica
        $this->assertSame(8.5, Inventory::where('item_type', 'product')->where('item_id', $pid)->value('quantity'));
        $this->assertSame(10000 + 5000 - 2001, (int) CashMovement::where('session_id', $this->session)->where('method', 'cash')->sum('amount_cents'));
        $this->assertSame(2999, (int) FinancialTransaction::where('pos_sale_id', $r->json('data.id'))->where('status', 'paid')->sum('amount_cents'));
    }

    public function test_cut_piece_priced_by_engine_and_goes_to_cut_queue(): void
    {
        $mdf = Material::where('sku', 'GEN-MDF18')->firstOrFail();
        $this->putJson("{$this->base}/configuracoes", ['cut_price_cents' => 300, 'edge_price_m_cents' => 250, 'edge_waste_pct' => 10])->assertOk();
        $pid = $this->product(['sku' => 'MDF18-BR', 'name' => 'MDF Branco 18', 'kind' => 'sheet', 'unit' => 'chapa', 'material_id' => $mdf->id, 'price_cents' => 28990, 'price_m2_cents' => 4500, 'track_stock' => false]);
        $r = $this->sale([['kind' => 'cut_piece', 'product_id' => $pid, 'cut' => ['length_mm' => 800, 'width_mm' => 450, 'quantity' => 1, 'edges_long' => 1]]], [['method' => 'debit', 'amount_cents' => 2440, 'auth_code' => '123456']])
            ->assertCreated();
        $r->assertJsonPath('data.total_cents', 2440)->assertJsonPath('data.items.0.spec.cuts', 2)->assertJsonPath('data.payments.0.confirmation', 'operator');
        $q = $this->getJson("{$this->base}/cortes")->assertOk()->json('data');
        $this->assertCount(1, $q);
        $this->postJson("{$this->base}/cortes/{$q[0]['id']}/feito")->assertOk();
        $this->assertCount(0, $this->getJson("{$this->base}/cortes")->json('data'));
    }

    public function test_discount_limit_price_lock_and_permissions(): void
    {
        $pid = $this->product();
        $cashier = $this->member('cashier');
        Sanctum::actingAs($cashier);
        $this->sale([['kind' => 'product', 'product_id' => $pid, 'quantity' => 1, 'discount_cents' => 100]], [['method' => 'cash', 'amount_cents' => 1899]])->assertForbidden(); // limite 0%
        $this->sale([['kind' => 'product', 'product_id' => $pid, 'quantity' => 1, 'unit_price_cents' => 100]], [['method' => 'cash', 'amount_cents' => 100]])->assertForbidden(); // sem alterar preço
        $this->sale([['kind' => 'custom', 'description' => 'Avulso', 'unit_price_cents' => 500]], [['method' => 'cash', 'amount_cents' => 500]])->assertForbidden();
        $id = $this->sale([['kind' => 'product', 'product_id' => $pid, 'quantity' => 1]], [['method' => 'cash', 'amount_cents' => 1999]])->assertCreated()->json('data.id');
        $this->postJson("{$this->base}/vendas/{$id}/cancelar", ['reason' => 'cliente desistiu'])->assertForbidden();
        $this->postJson("{$this->base}/produtos", ['sku' => 'X', 'name' => 'Xx', 'kind' => 'good', 'unit' => 'un', 'price_cents' => 1])->assertForbidden();
        Sanctum::actingAs($this->owner);
        $this->putJson("{$this->base}/configuracoes", ['discount_limit_bp' => 1000])->assertOk(); // 10%
        Sanctum::actingAs($cashier);
        $this->sale([['kind' => 'product', 'product_id' => $pid, 'quantity' => 1, 'discount_cents' => 199]], [['method' => 'cash', 'amount_cents' => 1800]])->assertCreated();
        $this->sale([['kind' => 'product', 'product_id' => $pid, 'quantity' => 1, 'discount_cents' => 201]], [['method' => 'cash', 'amount_cents' => 1798]])->assertForbidden();
    }

    public function test_term_sale_needs_customer_and_creates_installments(): void
    {
        $pid = $this->product(['price_cents' => 10000, 'track_stock' => false]);
        $this->sale([['kind' => 'product', 'product_id' => $pid, 'quantity' => 1]], [['method' => 'term', 'amount_cents' => 10000, 'installments' => 3]])->assertStatus(422);
        $cid = $this->postJson("{$this->base}/clientes", ['name' => 'Maria Teste', 'phone' => '(61) 99999-0000'])->assertCreated()->json('data.id');
        $r = $this->sale([['kind' => 'product', 'product_id' => $pid, 'quantity' => 1]], [['method' => 'term', 'amount_cents' => 10000, 'installments' => 3, 'first_due_on' => now()->addDays(10)->toDateString()]],
            ['customer_id' => $cid])->assertCreated();
        $this->assertSame([3334, 3333, 3333], FinancialTransaction::where('pos_sale_id', $r->json('data.id'))->orderBy('installment_number')->pluck('amount_cents')->map(fn ($v) => (int) $v)->all());
        $this->sale([['kind' => 'product', 'product_id' => $pid, 'quantity' => 1]], [['method' => 'credit', 'amount_cents' => 9000]])->assertStatus(422); // falta dinheiro
        $this->sale([['kind' => 'product', 'product_id' => $pid, 'quantity' => 1]], [['method' => 'credit', 'amount_cents' => 11000]])->assertStatus(422); // cartão não dá troco
    }

    public function test_cancel_reverses_stock_cash_and_ledger(): void
    {
        $pid = $this->product();
        $this->postJson("/api/v1/marceneiro/painel/{$this->w->id}/estoque/movimentos", ['item_type' => 'product', 'item_id' => $pid, 'kind' => 'in', 'quantity' => 5]);
        $id = $this->sale([['kind' => 'product', 'product_id' => $pid, 'quantity' => 2]], [['method' => 'cash', 'amount_cents' => 5000]])->assertCreated()->json('data.id');
        $this->postJson("{$this->base}/vendas/{$id}/cancelar", ['reason' => 'x'])->assertStatus(422);
        $this->postJson("{$this->base}/vendas/{$id}/cancelar", ['reason' => 'cliente desistiu'])->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertSame(5.0, Inventory::where('item_type', 'product')->where('item_id', $pid)->value('quantity'));
        $this->assertSame(10000, (int) CashMovement::where('session_id', $this->session)->where('method', 'cash')->sum('amount_cents'));
        $this->assertSame(3998, (int) FinancialTransaction::where('pos_sale_id', $id)->where('kind', 'payable')->sum('amount_cents'));
        $this->postJson("{$this->base}/vendas/{$id}/cancelar", ['reason' => 'de novo'])->assertStatus(422);
    }

    public function test_offline_sync_keeps_paid_price_with_warning_and_rejects_pix(): void
    {
        $pid = $this->product(['track_stock' => false]);
        $sale = fn (string $method) => ['client_uuid' => (string) Str::uuid(), 'register_id' => $this->register, 'offline_created_at' => now()->subHour()->toIso8601String(),
            'items' => [['kind' => 'product', 'product_id' => $pid, 'quantity' => 1, 'unit_price_cents' => 1500]], 'payments' => [['method' => $method, 'amount_cents' => 1500]]];
        $res = $this->postJson("{$this->base}/sincronizar", ['sales' => [$sale('cash'), $sale('pix')]])->assertOk()->json('data');
        $this->assertTrue($res[0]['ok']);
        $this->assertNotEmpty($res[0]['warnings']);
        $this->assertFalse($res[1]['ok']);
    }

    public function test_close_requires_justification_on_difference_and_one_open_session(): void
    {
        $this->postJson("{$this->base}/caixas/{$this->register}/abrir", ['opening_cents' => 0])->assertStatus(422);
        $this->postJson("{$this->base}/turnos/{$this->session}/movimento", ['kind' => 'withdrawal', 'amount_cents' => 3000])->assertStatus(422); // sem motivo
        $this->postJson("{$this->base}/turnos/{$this->session}/movimento", ['kind' => 'withdrawal', 'amount_cents' => 99999, 'note' => 'banco'])->assertStatus(422); // mais que a gaveta
        $this->postJson("{$this->base}/turnos/{$this->session}/movimento", ['kind' => 'withdrawal', 'amount_cents' => 3000, 'note' => 'depósito no banco'])->assertCreated();
        $this->postJson("{$this->base}/turnos/{$this->session}/fechar", ['counts' => ['5000' => 1, '1000' => 1]])->assertStatus(422); // 60 contados, 70 esperados
        $this->postJson("{$this->base}/turnos/{$this->session}/fechar", ['counts' => ['5000' => 1, '1000' => 1], 'justification' => 'nota de 10 rasgada devolvida'])
            ->assertOk()->assertJsonPath('data.difference_cents', -1000)->assertJsonPath('data.status', 'closed');
        $this->sale([['kind' => 'custom', 'description' => 'A', 'unit_price_cents' => 100]], [['method' => 'cash', 'amount_cents' => 100]])->assertStatus(422); // caixa fechado
    }

    public function test_other_workshop_cannot_see_or_use_anything(): void
    {
        $pid = $this->product();
        $other = User::factory()->create();
        Sanctum::actingAs($other);
        $this->getJson("{$this->base}/catalogo")->assertForbidden();
        $this->getJson("{$this->base}/produtos")->assertForbidden();
        $this->postJson("{$this->base}/caixas/{$this->register}/abrir", ['opening_cents' => 0])->assertForbidden();
        $this->assertNotNull($pid);
    }
}
