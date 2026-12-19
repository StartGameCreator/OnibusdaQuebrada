<?php

namespace Tests\Feature;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Models\Customer;
use App\Domains\Marcenaria\Models\PaymentAccount;
use App\Domains\Marcenaria\Models\PosCharge;
use App\Domains\Marcenaria\Models\Workshop;
use Database\Seeders\MarcenariaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * ERP Fase 2B (ADR-075): Pix/Point do Mercado Pago (API simulada com Http::fake), trocas, crédito, vale e CRM.
 * Rodar no servidor: php artisan test --filter=ErpCommercial
 */
class ErpCommercialTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Workshop $w;

    private string $base;

    private int $register;

    private int $product;

    /** estado da "API" simulada do Mercado Pago */
    private array $orders = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->seed(MarcenariaSeeder::class);
        $city = Municipality::query()->firstOrFail()->id;
        $this->owner = User::factory()->create();
        Sanctum::actingAs($this->owner);
        $this->w = Workshop::findOrFail($this->postJson('/api/v1/marceneiro/vitrines', ['kind' => 'empresa', 'trade_name' => 'Oficina 2B', 'municipality_id' => $city])->assertCreated()->json('data.id'));
        $this->base = "/api/v1/marceneiro/painel/{$this->w->id}/pdv";
        $this->register = $this->getJson("{$this->base}/caixas")->assertOk()->json('data.0.id');
        $this->postJson("{$this->base}/caixas/{$this->register}/abrir", ['opening_cents' => 10000])->assertCreated();
        $this->product = $this->postJson("{$this->base}/produtos", ['sku' => 'P1', 'name' => 'Puxador', 'kind' => 'good', 'unit' => 'un', 'price_cents' => 5000])->assertCreated()->json('data.id');
    }

    private function enableMp(): void
    {
        config(['onibus.marcenaria.pos_mp_enabled' => true, 'services.mercadopago.client_id' => 'x', 'services.mercadopago.client_secret' => 'y',
            'services.mercadopago.marcenaria_redirect_uri' => 'https://exemplo.test/retorno', 'services.mercadopago.webhook_secret' => 'segredo']);
        PaymentAccount::create(['workshop_id' => $this->w->id, 'mp_user_id' => '777', 'access_token' => 'TEST-token', 'status' => 'connected', 'expires_at' => now()->addDays(100)]);
        Http::fake(function (HttpRequest $req) {
            $url = $req->url();
            if ($req->method() === 'POST' && str_ends_with($url, '/v1/orders')) {
                $id = 'ORD'.strtoupper(Str::random(10));
                $this->orders[$id] = ['id' => $id, 'external_reference' => $req['external_reference'], 'total_amount' => $req['total_amount'] ?? null, 'status' => 'action_required',
                    'status_detail' => 'waiting_transfer', 'transactions' => ['payments' => [['id' => 'PAY1', 'amount' => $req['transactions']['payments'][0]['amount'],
                        'payment_method' => ['id' => 'pix', 'type' => 'bank_transfer', 'qr_code' => '000201...', 'qr_code_base64' => 'iVBOR', 'ticket_url' => 'https://exemplo.test/pix']]]]];

                return Http::response($this->orders[$id], 201);
            }
            if (preg_match('#/v1/orders/([A-Z0-9]+)/refund$#', $url, $m)) {
                $this->orders[$m[1]]['status'] = 'refunded';

                return Http::response($this->orders[$m[1]]);
            }
            if (preg_match('#/v1/orders/([A-Z0-9]+)$#', $url, $m) && isset($this->orders[$m[1]])) {
                return Http::response($this->orders[$m[1]]);
            }

            return Http::response(['message' => 'não simulado'], 404);
        });
    }

    private function notify(string $orderId): TestResponse
    {
        $ts = (string) time();
        $rid = (string) Str::uuid();
        $sig = hash_hmac('sha256', 'id:'.strtolower($orderId).";request-id:{$rid};ts:{$ts};", 'segredo');

        return $this->withHeaders(['x-signature' => "ts={$ts},v1={$sig}", 'x-request-id' => $rid])
            ->postJson("/api/v1/marceneiro/mercadopago/webhook?data.id={$orderId}&type=order", ['type' => 'order', 'data' => ['id' => $orderId]]);
    }

    public function test_pix_only_enters_sale_after_api_confirms_and_is_refunded_on_cancel(): void
    {
        $this->assertArrayNotHasKey('pix_mp', $this->getJson("{$this->base}/catalogo")->json('data.methods')); // desligado por padrão
        $this->enableMp();
        $this->assertArrayHasKey('pix_mp', $this->getJson("{$this->base}/catalogo")->json('data.methods'));
        $uuid = (string) Str::uuid();
        $this->postJson("{$this->base}/cobrancas", ['sale_client_uuid' => $uuid, 'register_id' => $this->register, 'method' => 'pix_mp', 'amount_cents' => 5000])->assertStatus(422); // sem e-mail
        $c = $this->postJson("{$this->base}/cobrancas", ['sale_client_uuid' => $uuid, 'register_id' => $this->register, 'method' => 'pix_mp', 'amount_cents' => 5000, 'payer_email' => 'cliente@exemplo.test'])
            ->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.qr_code_base64', 'iVBOR');
        $sale = ['client_uuid' => $uuid, 'register_id' => $this->register, 'items' => [['kind' => 'product', 'product_id' => $this->product, 'quantity' => 1]],
            'payments' => [['method' => 'pix_mp', 'amount_cents' => 5000, 'charge_id' => $c->json('data.id')]]];
        $this->postJson("{$this->base}/vendas", $sale)->assertStatus(422); // ainda não pago
        $charge = PosCharge::findOrFail($c->json('data.id'));
        // pago com valor diferente: nunca aprova
        $this->orders[$charge->mp_order_id]['status'] = 'processed';
        $this->orders[$charge->mp_order_id]['total_amount'] = '49.00';
        $this->notify($charge->mp_order_id)->assertOk();
        $this->assertSame('pending', $charge->fresh()->status);
        // pago certo
        $this->orders[$charge->mp_order_id]['total_amount'] = '50.00';
        $this->notify($charge->mp_order_id)->assertOk();
        $this->assertSame('approved', $charge->fresh()->status);
        $sid = $this->postJson("{$this->base}/vendas", $sale)->assertCreated()->assertJsonPath('data.payments.0.confirmation', 'api')->json('data.id');
        // a mesma cobrança não paga outra venda
        $this->postJson("{$this->base}/vendas", ['client_uuid' => (string) Str::uuid()] + $sale)->assertStatus(422);
        $this->postJson("{$this->base}/vendas/{$sid}/cancelar", ['reason' => 'cliente desistiu'])->assertOk();
        $this->assertSame('refunded', $charge->fresh()->status);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), "/v1/orders/{$charge->mp_order_id}/refund") && $r->hasHeader('X-Idempotency-Key'));
    }

    public function test_return_to_credit_and_voucher_then_spend(): void
    {
        $cid = $this->postJson("{$this->base}/clientes", ['name' => 'Joana Cliente'])->assertCreated()->json('data.id');
        $sale = $this->postJson("{$this->base}/vendas", ['client_uuid' => (string) Str::uuid(), 'register_id' => $this->register, 'customer_id' => $cid,
            'items' => [['kind' => 'product', 'product_id' => $this->product, 'quantity' => 3]], 'discount_cents' => 1500, 'payments' => [['method' => 'cash', 'amount_cents' => 13500]]])->assertCreated();
        $item = $sale->json('data.items.0.id');
        $sid = $sale->json('data.id');
        // devolve 1 de 3: 15.000 − 1.500 = 13.500 pagos → 4.500 por unidade
        $this->postJson("{$this->base}/vendas/{$sid}/devolver", ['items' => [['item_id' => $item, 'quantity' => 1]], 'refund_to' => 'store_credit', 'reason' => 'cor errada'])
            ->assertCreated()->assertJsonPath('data.amount_cents', 4500);
        $this->assertSame(4500, $this->getJson("{$this->base}/clientes/{$cid}/credito")->json('data.balance_cents'));
        $this->postJson("{$this->base}/vendas/{$sid}/devolver", ['items' => [['item_id' => $item, 'quantity' => 3]], 'refund_to' => 'cash', 'reason' => 'demais'])->assertStatus(422); // só restam 2
        $v = $this->postJson("{$this->base}/vendas/{$sid}/devolver", ['items' => [['item_id' => $item, 'quantity' => 1]], 'refund_to' => 'voucher', 'reason' => 'troca de modelo'])->assertCreated();
        $code = $v->json('data.voucher.code');
        $this->assertSame(4500, $this->getJson("{$this->base}/vales/{$code}")->json('data.balance_cents'));
        $this->postJson("{$this->base}/vendas/{$sid}/cancelar", ['reason' => 'tentar cancelar'])->assertStatus(422); // teve devolução
        // nova compra de 5.000: 4.500 de crédito + 500 de vale
        $new = $this->postJson("{$this->base}/vendas", ['client_uuid' => (string) Str::uuid(), 'register_id' => $this->register, 'customer_id' => $cid,
            'items' => [['kind' => 'product', 'product_id' => $this->product, 'quantity' => 1]], 'payments' => [['method' => 'store_credit', 'amount_cents' => 4500], ['method' => 'voucher', 'amount_cents' => 500, 'voucher_code' => $code]]])
            ->assertCreated();
        $this->assertSame(0, $this->getJson("{$this->base}/clientes/{$cid}/credito")->json('data.balance_cents'));
        $this->assertSame(4000, $this->getJson("{$this->base}/vales/{$code}")->json('data.balance_cents'));
        $this->postJson("{$this->base}/vendas", ['client_uuid' => (string) Str::uuid(), 'register_id' => $this->register, 'customer_id' => $cid,
            'items' => [['kind' => 'product', 'product_id' => $this->product, 'quantity' => 1]], 'payments' => [['method' => 'store_credit', 'amount_cents' => 5000]]])->assertStatus(422); // sem saldo
        $this->postJson("{$this->base}/vendas/{$new->json('data.id')}/cancelar", ['reason' => 'desistiu da troca'])->assertOk();
        $this->assertSame(4500, $this->getJson("{$this->base}/clientes/{$cid}/credito")->json('data.balance_cents'));
        $this->assertSame(4500, $this->getJson("{$this->base}/vales/{$code}")->json('data.balance_cents'));
    }

    public function test_crm_pipeline_deals_isolation_and_customer_document(): void
    {
        $crm = "/api/v1/marceneiro/painel/{$this->w->id}/crm";
        $pipe = $this->getJson("{$crm}/funis")->assertOk()->json('data.0');
        $this->assertCount(12, $pipe['stages']);
        $cid = Customer::create(['workshop_id' => $this->w->id, 'name' => 'Carlos', 'source' => 'manual'])->id;
        $deal = $this->postJson("{$crm}/negocios", ['title' => 'Cozinha', 'value_cents' => 800000, 'source' => 'whatsapp', 'customer_id' => $cid])->assertCreated()->json('data.id');
        $lost = collect($pipe['stages'])->firstWhere('kind', 'lost')['id'];
        $this->postJson("{$crm}/negocios/{$deal}/mover", ['stage_id' => $lost])->assertStatus(422);
        $this->postJson("{$crm}/negocios/{$deal}/mover", ['stage_id' => $lost, 'lost_reason' => 'achou mais barato'])->assertOk();
        $board = $this->getJson("{$crm}/funis/{$pipe['id']}/quadro")->assertOk()->json('data.stages');
        $this->assertSame(1, collect($board)->firstWhere('id', $lost)['count']);
        $this->postJson("{$crm}/atividades", ['deal_id' => $deal, 'kind' => 'call', 'body' => 'Ligar na sexta', 'due_at' => now()->addDays(2)->toDateTimeString()])->assertCreated();
        $this->assertSame('Cozinha', $this->getJson("{$crm}/clientes/{$cid}")->assertOk()->json('data.deals.0.title'));
        $this->putJson("/api/v1/marceneiro/painel/{$this->w->id}/clientes/{$cid}", ['name' => 'Carlos', 'document' => '111.111.111-11'])->assertStatus(422);
        $this->putJson("/api/v1/marceneiro/painel/{$this->w->id}/clientes/{$cid}", ['name' => 'Carlos', 'document' => '11.222.333/0001-81'])->assertOk();
        $this->assertSame('pj', $this->getJson("{$crm}/clientes/{$cid}")->json('data.customer.person_type'));
        Sanctum::actingAs(User::factory()->create());
        $this->getJson("{$crm}/funis")->assertForbidden();
        $this->getJson("{$crm}/clientes/{$cid}")->assertForbidden();
    }
}
