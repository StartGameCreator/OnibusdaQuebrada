<?php

namespace Tests\Feature;

use App\Domains\Barbearia\Models\Appointment;
use App\Domains\Barbearia\Models\Integration;
use App\Domains\Barbearia\Models\Notice;
use App\Domains\Barbearia\Models\PaymentAccount;
use App\Domains\Barbearia\Models\Post;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Barbeiros da Quebrada (ADR-088). Rodar no servidor: php artisan test --filter=Barbeiros */
class BarbeirosTest extends TestCase
{
    use RefreshDatabase;

    private const P = '/api/v1/barbeiros';

    private User $owner;

    private int $shop;

    private int $corte;

    private string $slug;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        Storage::fake('public');
        config(['onibus.barbearia.timezone' => 'America/Sao_Paulo', 'onibus.barbearia.checkout_enabled' => false]);
    }

    /** Barbearia publicada: dono barbeiro (ter–sáb), corte 30 min R$ 40, barba 20 min R$ 25. */
    private function shopReady(): void
    {
        $this->owner = User::factory()->create(['email' => 'dono@exemplo.test']);
        Sanctum::actingAs($this->owner);
        $this->shop = $this->postJson(self::P.'/painel', ['name' => 'Barbearia do Zé', 'municipality_id' => Municipality::query()->firstOrFail()->id])->assertCreated()->json('data.id');
        $this->patchJson(self::P."/painel/{$this->shop}", ['address' => 'QNM 10, loja 2', 'neighborhood' => 'Ceilândia Norte'])->assertOk();
        $this->corte = $this->postJson(self::P."/painel/{$this->shop}/servicos", ['name' => 'Corte', 'category' => 'corte', 'duration_min' => 30, 'price_cents' => 4000])->assertCreated()->json('data.id');
        $this->postJson(self::P."/painel/{$this->shop}/servicos", ['name' => 'Barba', 'category' => 'barba', 'duration_min' => 20, 'price_cents' => 2500])->assertCreated();
        $this->postJson(self::P."/painel/{$this->shop}/publicar", ['on' => true])->assertOk()->assertJsonPath('data.status', 'published');
        $this->slug = $this->getJson(self::P."/painel/{$this->shop}")->json('data.shop.slug');
    }

    private function nextTuesday(): string
    {
        return Carbon::now('America/Sao_Paulo')->next(Carbon::TUESDAY)->addWeek()->format('Y-m-d');
    }

    private function member(string $email, string $role): array
    {
        Sanctum::actingAs($this->owner);
        $id = $this->postJson(self::P."/painel/{$this->shop}/equipe", ['email' => $email, 'display_name' => ucfirst(strtok($email, '@')), 'role' => $role,
            'service_bp' => 4000, 'product_bp' => 1000])->assertCreated()->json('data.id');
        $u = User::factory()->create(['email' => $email]);
        Sanctum::actingAs($u);
        $this->postJson(self::P."/painel/convites/{$id}/aceitar")->assertOk();

        return [$u, $id];
    }

    public function test_publish_requires_essentials_and_panel_is_isolated(): void
    {
        $u = User::factory()->create();
        Sanctum::actingAs($u);
        $id = $this->postJson(self::P.'/painel', ['name' => 'Corte Fino'])->assertCreated()->json('data.id');
        $this->postJson(self::P."/painel/{$id}/publicar", ['on' => true])->assertStatus(422)->assertJsonPath('error', 'not_ready');
        Sanctum::actingAs(User::factory()->create());
        $this->getJson(self::P."/painel/{$id}")->assertStatus(403);                  // outra pessoa
        $this->getJson(self::P.'/barbearias/corte-fino')->assertNotFound();          // rascunho não aparece
    }

    public function test_google_maps_link_only_from_google_and_fills_location(): void
    {
        $this->shopReady();
        Http::preventStrayRequests();
        Http::fake(['https://maps.app.goo.gl/*' => Http::response('', 302, ['Location' => 'https://www.google.com/maps/place/Barbearia/@-15.80,-48.10,17z/data=!3m1!4b1!4m6!3m5!1s0x0:0x1!8m2!3d-15.8123456!4d-48.1234567'])]);

        foreach (['http://maps.app.goo.gl/abc', 'https://maps.app.goo.gl.golpe.com/abc', 'https://example.com/maps', 'https://www.google.com/search?q=x', 'javascript:alert(1)'] as $bad) {
            $this->patchJson(self::P."/painel/{$this->shop}", ['google_maps_url' => $bad])->assertStatus(422);
        }

        $this->patchJson(self::P."/painel/{$this->shop}", ['google_maps_url' => 'https://maps.app.goo.gl/AbC123'])->assertOk()
            ->assertJsonPath('data.shop.google_maps_url', 'https://maps.app.goo.gl/AbC123');
        $shop = $this->getJson(self::P."/barbearias/{$this->slug}")->assertOk();
        $this->assertSame('https://maps.app.goo.gl/AbC123', $shop->json('data.google_maps_url'));
        $this->assertEqualsWithDelta(-15.8123456, (float) $shop->json('data.lat'), 1e-6);
        $this->assertEqualsWithDelta(-48.1234567, (float) $shop->json('data.lng'), 1e-6);

        // Link completo já traz o ponto, sem abrir nada; redirecionamento para fora do Google é ignorado.
        $this->patchJson(self::P."/painel/{$this->shop}", ['google_maps_url' => 'https://www.google.com/maps/@-15.7,-47.9,15z'])->assertOk()
            ->assertJsonPath('data.shop.lat', fn ($v) => abs((float) $v + 15.7) < 1e-6);
        Http::fake(['https://g.page/*' => Http::response('', 302, ['Location' => 'https://golpe.example/maps/@-1.0,-1.0'])]);
        $this->patchJson(self::P."/painel/{$this->shop}", ['google_maps_url' => 'https://g.page/barbeariadoze'])->assertOk()
            ->assertJsonPath('data.shop.lat', fn ($v) => abs((float) $v + 15.7) < 1e-6);

        $this->patchJson(self::P."/painel/{$this->shop}", ['google_maps_url' => null])->assertOk()->assertJsonPath('data.shop.google_maps_url', null);
    }

    public function test_booking_without_double_booking_and_customer_cancel(): void
    {
        $this->shopReady();
        $date = $this->nextTuesday();
        $c1 = User::factory()->create();
        Sanctum::actingAs($c1);
        $times = $this->getJson(self::P."/barbearias/{$this->slug}/horarios?".http_build_query(['service_ids' => [$this->corte], 'date' => $date]))->assertOk()->json('data.0.times');
        $this->assertContains('10:00', $times);
        $this->assertNotContains('08:30', $times);   // barbearia abre 09:00 na terça
        $ap = $this->postJson(self::P."/barbearias/{$this->slug}/agendar", ['service_ids' => [$this->corte], 'date' => $date, 'time' => '10:00', 'offers' => true])
            ->assertCreated()->assertJsonPath('data.status', 'confirmed')->assertJsonPath('data.total_cents', 4000)->json('data.id');
        // outro cliente no mesmo horário: recusado (um barbeiro só)
        $c2 = User::factory()->create();
        Sanctum::actingAs($c2);
        $this->postJson(self::P."/barbearias/{$this->slug}/agendar", ['service_ids' => [$this->corte], 'date' => $date, 'time' => '10:00'])->assertStatus(409)->assertJsonPath('error', 'slot_taken');
        // 10:15 também cruza o atendimento das 10:00–10:30
        $this->postJson(self::P."/barbearias/{$this->slug}/agendar", ['service_ids' => [$this->corte], 'date' => $date, 'time' => '10:15'])->assertStatus(409);
        $this->assertNotContains('10:00', $this->getJson(self::P."/barbearias/{$this->slug}/horarios?".http_build_query(['service_ids' => [$this->corte], 'date' => $date]))->json('data.0.times'));
        // segundo barbeiro: "qualquer um" pega o livre
        $this->member('joao@exemplo.test', 'barber');
        Sanctum::actingAs($c2);
        $this->postJson(self::P."/barbearias/{$this->slug}/agendar", ['service_ids' => [$this->corte], 'date' => $date, 'time' => '10:00'])->assertCreated()->assertJsonPath('data.barber', 'Joao');
        // cliente 1 cancela (bem antes do prazo) e o horário volta
        Sanctum::actingAs($c1);
        $this->postJson(self::P."/meus-horarios/{$ap}/cancelar")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $mine = collect($this->getJson(self::P.'/meus-horarios')->assertOk()->json('data'))->firstWhere('id', $ap);
        $this->assertSame('cancelled', $mine['status']);
        $this->assertFalse($mine['can_cancel']);
        // dono recebe a agenda do dia
        Sanctum::actingAs($this->owner);
        $agenda = $this->getJson(self::P."/painel/{$this->shop}/agenda?date={$date}")->assertOk()->json('data');
        $this->assertCount(2, $agenda['members']);
        $this->assertCount(2, $agenda['appointments']);
    }

    public function test_cash_commission_and_permissions(): void
    {
        $this->shopReady();
        [$barber, $memberId] = $this->member('ana@exemplo.test', 'barber');
        Sanctum::actingAs($barber);
        // barbeiro lança corte (40%) com pomada avulsa (10%) e dá 5% de desconto (dentro do limite)
        $sale = $this->postJson(self::P."/painel/{$this->shop}/caixa/vendas", ['method' => 'pix', 'discount_cents' => 250, 'items' => [
            ['kind' => 'service', 'service_id' => $this->corte, 'member_id' => $memberId],
            ['kind' => 'product', 'name' => 'Pomada', 'unit_cents' => 1000, 'member_id' => $memberId]]])->assertCreated()->json('data');
        $this->assertSame(4750, $sale['total_cents']);
        // corte 4000 − 200 = 3800 → 1520; pomada 1000 − 50 = 950 → 95
        $this->assertSame([1520, 95], array_column($sale['items'], 'commission_cents'));
        $this->postJson(self::P."/painel/{$this->shop}/caixa/vendas", ['method' => 'dinheiro', 'discount_cents' => 2000,
            'items' => [['kind' => 'service', 'service_id' => $this->corte, 'member_id' => $memberId]]])->assertStatus(403);   // desconto acima do permitido
        $this->postJson(self::P."/painel/{$this->shop}/caixa/vendas/{$sale['id']}/cancelar", ['reason' => 'teste'])->assertStatus(403);   // barbeiro não cancela
        $this->getJson(self::P."/painel/{$this->shop}/clientes")->assertStatus(403);                                                         // nem vê clientes
        $today = Carbon::now('America/Sao_Paulo')->format('Y-m-d');
        $c = $this->getJson(self::P."/painel/{$this->shop}/comissoes?from={$today}&to={$today}")->assertOk()->json('data');
        $this->assertSame([['member_id' => $memberId, 'services' => 1, 'products' => 1, 'net_cents' => 4750, 'commission_cents' => 1615, 'name' => 'Ana']], $c);
        Sanctum::actingAs($this->owner);
        $this->postJson(self::P."/painel/{$this->shop}/caixa/vendas", ['method' => 'dinheiro', 'items' => [['kind' => 'service', 'service_id' => $this->corte]]])->assertCreated();
        $day = $this->getJson(self::P."/painel/{$this->shop}/caixa")->assertOk()->json('data');
        $this->assertSame(['pix' => 4750, 'dinheiro' => 4000], $day['by_method']);
        $this->postJson(self::P."/painel/{$this->shop}/caixa/fechar", ['date' => $today, 'counted_cash_cents' => 3900])->assertCreated()->assertJsonPath('data.difference_cents', -100);
        $this->postJson(self::P."/painel/{$this->shop}/caixa/vendas/{$sale['id']}/cancelar", ['reason' => 'erro'])->assertStatus(409);   // dia fechado
    }

    public function test_queue_flow(): void
    {
        $this->shopReady();
        $this->patchJson(self::P."/painel/{$this->shop}", ['queue_enabled' => true])->assertOk();
        $this->postJson(self::P."/painel/{$this->shop}/fila/abrir", ['open' => true])->assertOk();
        $c = User::factory()->create(['name' => 'Carlos Silva']);
        Sanctum::actingAs($c);
        $t = $this->postJson(self::P."/barbearias/{$this->slug}/fila", ['service_id' => $this->corte])->assertCreated()->json('data');
        $this->postJson(self::P."/barbearias/{$this->slug}/fila", [])->assertStatus(409);   // já está na fila
        $this->getJson(self::P."/fila/{$t['token']}")->assertOk()->assertJsonPath('data.number', 1)->assertJsonPath('data.ahead', 0);
        Sanctum::actingAs($this->owner);
        $id = $this->postJson(self::P."/painel/{$this->shop}/fila", ['name' => 'Dona Maria'])->assertCreated()->json('data.id');
        $board = $this->getJson(self::P."/painel/{$this->shop}/fila")->assertOk()->json('data.entries');
        $this->assertSame(['Carlos', 'Dona Maria'], array_column($board, 'name'));
        $first = $board[0]['id'];
        $this->postJson(self::P."/painel/{$this->shop}/fila/{$first}/call")->assertOk();
        $this->assertSame(1, Notice::where('user_id', $c->id)->where('kind', 'queue')->count());
        $this->postJson(self::P."/painel/{$this->shop}/fila/{$first}/start")->assertOk();
        $this->postJson(self::P."/painel/{$this->shop}/fila/{$first}/finish")->assertOk()->assertJsonPath('data.status', 'done');
        $this->postJson(self::P."/painel/{$this->shop}/fila/{$id}/finish")->assertStatus(409);   // não começou
    }

    public function test_campaign_reaches_only_opted_in_and_coupon_works(): void
    {
        $this->shopReady();
        $yes = User::factory()->create();
        $no = User::factory()->create();
        Sanctum::actingAs($yes);
        $this->postJson(self::P."/barbearias/{$this->slug}/seguir", ['offers' => true])->assertOk();
        Sanctum::actingAs($no);
        $this->postJson(self::P."/barbearias/{$this->slug}/seguir", ['offers' => false])->assertOk();
        Sanctum::actingAs($this->owner);
        $this->getJson(self::P."/painel/{$this->shop}/campanhas/publico?type=all")->assertOk()->assertJsonPath('data.count', 1);
        $cid = $this->postJson(self::P."/painel/{$this->shop}/campanhas", ['title' => 'Terça do corte', 'message' => '15% no corte nesta terça', 'kind' => 'discount',
            'audience' => ['type' => 'all'], 'coupon' => ['code' => 'terca15', 'kind' => 'percent', 'value' => 1500]])->assertCreated()->json('data.id');
        $this->postJson(self::P."/painel/{$this->shop}/campanhas/{$cid}/enviar")->assertOk()->assertJsonPath('data.recipients', 1);
        $this->postJson(self::P."/painel/{$this->shop}/campanhas/{$cid}/enviar")->assertStatus(409);
        $this->assertSame(1, Notice::where('user_id', $yes->id)->where('kind', 'offer')->count());
        $this->assertSame(0, Notice::where('user_id', $no->id)->count());
        Sanctum::actingAs($yes);
        $this->getJson(self::P.'/avisos')->assertOk()->assertJsonPath('unread', 1);
        $this->postJson(self::P."/barbearias/{$this->slug}/agendar", ['service_ids' => [$this->corte], 'date' => $this->nextTuesday(), 'time' => '11:00', 'coupon' => 'TERCA15'])
            ->assertCreated()->assertJsonPath('data.discount_cents', 600)->assertJsonPath('data.total_cents', 3400);
        $this->postJson(self::P."/barbearias/{$this->slug}/agendar", ['service_ids' => [$this->corte], 'date' => $this->nextTuesday(), 'time' => '14:00', 'coupon' => 'TERCA15'])
            ->assertStatus(422)->assertJsonPath('message', 'Você já usou este cupom.');
    }

    public function test_review_feed_and_moderation(): void
    {
        if (! function_exists('imagewebp')) {
            $this->markTestSkipped('GD sem WebP neste PHP.');
        }
        $this->shopReady();
        $c = User::factory()->create();
        Sanctum::actingAs($c);
        $ap = $this->postJson(self::P."/barbearias/{$this->slug}/agendar", ['service_ids' => [$this->corte], 'date' => $this->nextTuesday(), 'time' => '09:00'])->json('data.id');
        $this->postJson(self::P."/meus-horarios/{$ap}/avaliar", ['rating' => 5])->assertStatus(422);   // ainda não foi atendido
        Appointment::whereKey($ap)->update(['status' => 'done']);
        $this->postJson(self::P."/meus-horarios/{$ap}/avaliar", ['rating' => 4, 'comment' => 'Degradê no capricho'])->assertCreated();
        $this->postJson(self::P."/meus-horarios/{$ap}/avaliar", ['rating' => 5])->assertStatus(409);
        $this->getJson(self::P."/barbearias/{$this->slug}")->assertOk()->assertJsonPath('data.rating_count', 1);
        $post = $this->post(self::P.'/feed', ['photo' => UploadedFile::fake()->image('corte.jpg', 900, 900), 'caption' => 'Low fade', 'tags' => ['low-fade', 'inventada'],
            'appointment_id' => $ap], ['Accept' => 'application/json'])->assertCreated()->json('data');
        $this->assertTrue($post['verified']);
        $this->assertSame(['low-fade'], $post['tags']);
        $this->assertSame('Barbearia do Zé', $post['shop']['name']);
        $this->postJson(self::P."/feed/{$post['id']}/curtir")->assertOk()->assertJsonPath('data.likes', 1);
        $this->postJson(self::P."/feed/{$post['id']}/curtir")->assertOk()->assertJsonPath('data.likes', 0);
        foreach (range(1, 3) as $i) {
            Sanctum::actingAs(User::factory()->create());
            $this->postJson(self::P.'/denunciar', ['type' => 'post', 'id' => $post['id'], 'reason' => 'spam'])->assertOk();
        }
        $this->assertSame('hidden', Post::find($post['id'])->status);
        $this->getJson(self::P.'/feed')->assertOk()->assertJsonCount(0, 'data');
        Sanctum::actingAs(User::factory()->withRole('super_admin')->create());
        $this->getJson('/api/v1/admin/barbearia/denuncias')->assertOk()->assertJsonPath('data.0.reports', 3);
        $this->postJson("/api/v1/admin/barbearia/denuncias/post/{$post['id']}", ['decision' => 'keep'])->assertOk();
        $this->assertSame('published', Post::find($post['id'])->status);
    }

    public function test_store_sync_from_nuvemshop(): void
    {
        config(['services.nuvemshop.app_id' => '123', 'services.nuvemshop.client_secret' => 'x', 'services.nuvemshop.api_base' => 'https://api.nuvemshop.com.br/2025-03']);
        Integration::create(['provider' => 'nuvemshop', 'store_id' => '999', 'access_token' => 'tok', 'scope' => 'read_products', 'connected_at' => now()]);
        Http::fake([
            'api.nuvemshop.com.br/2025-03/999/categories*' => Http::response([['id' => 7, 'name' => ['pt' => 'Cabelo'], 'handle' => ['pt' => 'cabelo'], 'parent' => null]]),
            'api.nuvemshop.com.br/2025-03/999/products*' => Http::response([
                ['id' => 1, 'published' => true, 'canonical_url' => 'https://loja.example/produtos/pomada/', 'name' => ['pt' => 'Pomada'], 'categories' => [['id' => 7]],
                    'variants' => [['price' => '39.90', 'promotional_price' => null, 'stock' => 3, 'stock_management' => true]], 'images' => []],
                ['id' => 2, 'published' => false, 'canonical_url' => 'https://loja.example/produtos/oculto/', 'name' => ['pt' => 'Oculto'], 'variants' => []],
            ]),
        ]);
        Sanctum::actingAs(User::factory()->withRole('super_admin')->create());
        $this->postJson('/api/v1/admin/barbearia/loja/sincronizar')->assertOk()->assertJsonPath('data.products', 1)->assertJsonPath('data.skipped', 1);
        Http::assertSent(fn ($req) => $req->hasHeader('Authorization', 'Bearer tok') && $req->hasHeader('User-Agent'));
        $this->getJson(self::P.'/loja')->assertOk()->assertJsonPath('data.0.name', 'Pomada')->assertJsonPath('data.0.price_cents', 3990)
            ->assertJsonPath('meta.categories.0.name', 'Cabelo');
        Sanctum::actingAs(User::factory()->create());
        $this->postJson('/api/v1/admin/barbearia/loja/sincronizar')->assertStatus(403);
    }

    public function test_webhook_rejects_bad_signature(): void
    {
        config(['services.mercadopago.webhook_secret' => 'segredo']);
        $this->postJson(self::P.'/mercadopago/webhook?type=payment&data.id=123', ['type' => 'payment', 'data' => ['id' => '123']],
            ['x-signature' => 'ts=1,v1=abc', 'x-request-id' => 'req-1'])->assertStatus(401);
    }

    public function test_webhook_asks_for_retry_when_mercado_pago_is_down(): void
    {
        config(['services.mercadopago.webhook_secret' => 'segredo']);
        $this->shopReady();
        PaymentAccount::create(['shop_id' => $this->shop, 'mp_user_id' => '777', 'access_token' => 'TEST-token', 'status' => 'connected', 'expires_at' => now()->addDays(100)]);
        Http::fakeSequence('api.mercadopago.com/v1/payments/600')->pushStatus(503)->push(['id' => 600, 'status' => 'pending', 'external_reference' => 'x']);
        $ts = (string) time();
        $send = fn () => $this->postJson(self::P.'/mercadopago/webhook?type=payment&data.id=600', ['type' => 'payment', 'user_id' => '777', 'data' => ['id' => '600']],
            ['x-signature' => "ts={$ts},v1=".hash_hmac('sha256', "id:600;request-id:req-9;ts:{$ts};", 'segredo'), 'x-request-id' => 'req-9']);

        $send()->assertStatus(500)->assertJsonPath('status', 'retry');
        $send()->assertOk()->assertJsonPath('status', 'processed');
        $send()->assertOk()->assertJsonPath('status', 'ignored');
    }
}
