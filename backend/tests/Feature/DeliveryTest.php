<?php

namespace Tests\Feature;

use App\Domains\Administration\Models\AuditLog;
use App\Domains\Administration\Services\PrepublishModeration;
use App\Domains\Delivery\Models\Category;
use App\Domains\Delivery\Models\City;
use App\Domains\Delivery\Models\CommissionRule;
use App\Domains\Delivery\Models\Coupon;
use App\Domains\Delivery\Models\Courier;
use App\Domains\Delivery\Models\CourierDoc;
use App\Domains\Delivery\Models\Delivery;
use App\Domains\Delivery\Models\DeliveryOffer;
use App\Domains\Delivery\Models\LedgerEntry;
use App\Domains\Delivery\Models\LoyaltyEntry;
use App\Domains\Delivery\Models\Member;
use App\Domains\Delivery\Models\Notice;
use App\Domains\Delivery\Models\Option;
use App\Domains\Delivery\Models\Order;
use App\Domains\Delivery\Models\Payment;
use App\Domains\Delivery\Models\PaymentAccount;
use App\Domains\Delivery\Models\PaymentEvent;
use App\Domains\Delivery\Models\Product;
use App\Domains\Delivery\Models\Review;
use App\Domains\Delivery\Models\Store;
use App\Domains\Delivery\Services\DeliveryPrivacy;
use App\Domains\Delivery\Services\DispatchService;
use App\Domains\Delivery\Services\OrderService;
use App\Domains\Delivery\Services\PaymentService;
use App\Domains\Delivery\Support\DlCatalog;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use Database\Seeders\DeliveryRegionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Delivery Food da Quebrada (ADR-107): do cadastro da loja ao pedido entregue, com o Mercado Pago simulado por HTTP. */
class DeliveryTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/delivery';

    private User $owner;

    private User $client;

    /** Pagamentos que o Mercado Pago de mentira conhece. */
    private array $mp = [];

    private array $refunds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->seed(DeliveryRegionSeeder::class);
        Http::preventStrayRequests();
        // Segunda-feira, meio-dia em Brasília
        Carbon::setTestNow(Carbon::parse('2027-01-04 12:00', 'America/Sao_Paulo')->utc());
        config(['onibus.delivery_frontend_url' => 'https://deliveryfood.test', 'app.url' => 'https://api.test', 'onibus.delivery.checkout_enabled' => true, 'services.mercadopago.client_id' => 'cid', 'services.mercadopago.client_secret' => 'sec', 'services.mercadopago.webhook_secret' => 'whsec',
            'services.mercadopago.delivery_redirect_uri' => 'https://api.test/api/v1/delivery/mercadopago/retorno']);
        $this->owner = User::factory()->create(['name' => 'Rita Lima Souza', 'email' => 'rita@loja.test']);
        $this->client = User::factory()->create(['name' => 'Beto Alves', 'email' => 'beto@cliente.test']);
    }

    // ------------------------------------------------------------------ apoio

    private function city(string $slug = 'luziania-go'): Municipality
    {
        return Municipality::where('slug', $slug)->firstOrFail();
    }

    private function as(User $u): static
    {
        Sanctum::actingAs($u);

        return $this;
    }

    private function week(): array
    {
        return array_fill_keys(['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'], [['10:00', '23:00']]);
    }

    /** Loja aprovada, com entrega própria e pagamento na porta. */
    private function shop(array $x = [], ?User $owner = null): Store
    {
        $owner ??= $this->owner;
        $s = Store::create($x + ['owner_user_id' => $owner->id, 'name' => 'Pizzaria da Rita', 'slug' => 'pizzaria-da-rita-'.Str::lower(Str::random(5)), 'status' => 'approved', 'approved_at' => now(), 'responsible_name' => 'Rita', 'document' => '11222333000181', 'phone' => '61999990000', 'whatsapp' => '61999990000', 'about' => 'Pizza no forno a lenha.',
            'address' => 'Rua 1', 'address_number' => '10', 'neighborhood' => 'Centro', 'zip' => '72800000', 'municipality_id' => $this->city()->id, 'lat' => -16.2520, 'lng' => -47.9500, 'hours' => $this->week(), 'pickup' => true, 'delivers' => true,
            'freight' => ['mode' => 'distance', 'radius_km' => 8, 'base_cents' => 500, 'included_km' => 2, 'per_km_cents' => 200, 'min_cents' => 500, 'free_over_cents' => null, 'extra' => null], 'prep_min' => 20, 'prep_max' => 40, 'door_payments' => ['cash', 'card', 'pix']]);
        $s->categories()->sync([$c = Category::where('slug', 'pizzarias')->value('id')]);
        $s->update(['main_category_id' => $c]);
        Member::create(['store_id' => $s->id, 'user_id' => $owner->id, 'invited_email' => $owner->email, 'role' => 'owner', 'status' => 'active']);

        return $s->refresh();
    }

    private function product(Store $s, array $x = []): Product
    {
        return Product::create($x + ['store_id' => $s->id, 'name' => 'Pizza calabresa', 'price_cents' => 4000])->refresh();
    }

    private function address(?User $u = null, float $lat = -16.2610): int
    {
        return $this->as($u ?? $this->client)->postJson(self::API.'/enderecos', ['label' => 'Casa', 'street' => 'Rua das Flores', 'number' => '22', 'neighborhood' => 'Parque JK', 'municipality_id' => $this->city()->id, 'lat' => $lat, 'lng' => -47.9500])->assertCreated()->json('data.id');
    }

    private function order(Store $s, array $items, array $x = [], ?User $u = null): TestResponse
    {
        $u ??= $this->client;
        $d = $x + ['kind' => 'pickup', 'items' => $items, 'pay_method' => 'cash', 'phone' => '(61) 98888-7777', 'request_key' => (string) Str::uuid()];
        $d['expected_total_cents'] ??= $this->as($u)->postJson(self::API."/lojas/{$s->slug}/cotacao", $d)->json('data.total_cents') ?? 0;

        return $this->as($u)->postJson(self::API."/lojas/{$s->slug}/pedidos", $d);
    }

    private function panel(Store $s, string $path = ''): string
    {
        return self::API."/painel/{$s->id}{$path}";
    }

    private function connect(Store $s, string $mpUser = '777'): void
    {
        PaymentAccount::create(['store_id' => $s->id, 'mp_user_id' => $mpUser, 'access_token' => "TOKEN-{$mpUser}", 'refresh_token' => 'R', 'expires_at' => now()->addDays(100), 'status' => 'connected', 'live_mode' => true, 'connected_at' => now()]);
        $s->update(['online_payment' => true]);
    }

    private function fakeMp(): void
    {
        Http::fake(function (HttpRequest $r) {
            $path = (string) parse_url($r->url(), PHP_URL_PATH);
            if ($path === '/checkout/preferences') {
                return Http::response(['id' => 'pref-1', 'init_point' => 'https://www.mercadopago.com.br/checkout?pref_id=pref-1', 'sandbox_init_point' => 'https://sandbox'], 201);
            }
            if (str_ends_with($path, '/refunds')) {
                $id = explode('/', $path)[3];
                $this->refunds[] = $id;
                $this->mp[$id]['status'] = 'refunded';

                return Http::response(['id' => 1], 201);
            }
            if ($path === '/v1/payments/search') {
                parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);

                return Http::response(['results' => array_values(array_filter($this->mp, fn ($p) => $p['external_reference'] === $q['external_reference']))]);
            }
            if (preg_match('#^/v1/payments/(\w+)$#', $path, $m)) {
                return isset($this->mp[$m[1]]) ? Http::response($this->mp[$m[1]]) : Http::response([], 404);
            }
            if (preg_match('#^/v1/chargebacks/#', $path)) {
                return Http::response(['id' => 'cb1', 'payments' => [array_key_last($this->mp)]]);
            }

            return Http::response([], 500);
        });
    }

    private function paid(Payment $p, array $x = []): string
    {
        $id = (string) random_int(1000000, 9999999);
        $this->mp[$id] = $x + ['id' => $id, 'status' => 'approved', 'external_reference' => $p->idempotency_key, 'transaction_amount' => $p->amount_cents / 100, 'currency_id' => 'BRL', 'collector_id' => (int) $p->mp_user_id, 'payment_method_id' => 'pix'];

        return $id;
    }

    private function hook(string $id, string $user = '777', string $type = 'payment', ?string $secret = 'whsec', ?string $requestId = null): TestResponse
    {
        $rid = $requestId ?? (string) Str::uuid();
        $ts = (string) now()->getTimestampMs();
        $v1 = hash_hmac('sha256', 'id:'.strtolower($id).";request-id:{$rid};ts:{$ts};", $secret);

        return $this->postJson(self::API."/mercadopago/webhook?data.id={$id}&type={$type}", ['type' => $type, 'user_id' => (int) $user, 'data' => ['id' => $id]], ['x-signature' => "ts={$ts},v1={$v1}", 'x-request-id' => $rid]);
    }

    private function courier(string $name = 'Leo Moto', array $x = []): Courier
    {
        $u = User::factory()->create(['name' => $name]);

        return Courier::create($x + ['user_id' => $u->id, 'name' => $name, 'phone' => '61977776666', 'cpf' => '52998224725', 'cpf_hash' => DlCatalog::hash('document', (string) $u->id), 'municipality_id' => $this->city()->id, 'vehicle' => 'moto', 'plate' => 'ABC1D23', 'network' => true, 'status' => 'approved', 'approved_at' => now(),
            'online' => true, 'lat' => -16.2530, 'lng' => -47.9510, 'seen_at' => now()])->refresh();
    }

    private function moveTo(Store $s, int $id, string ...$steps): void
    {
        foreach ($steps as $x) {
            $this->as($this->owner)->postJson($this->panel($s, "/pedidos/{$id}/{$x}"), $x === 'aceitar' ? ['prep_minutes' => 30] : [])->assertOk();
        }
    }

    public function test_public_pages_and_webhook_stay_out_of_the_general_limit(): void
    {
        $chain = fn (string $name) => $this->app['router']->gatherRouteMiddleware($this->app['router']->getRoutes()->getByName($name));
        $general = fn (string $name) => (bool) array_filter($chain($name), fn ($m) => is_string($m) && str_ends_with($m, ':api'));
        $this->assertFalse($general('api.v1.delivery.home'));
        $this->assertFalse($general('api.v1.delivery.mercadopago.webhook'));
        $this->assertTrue($general('api.v1.delivery.account.orders.store'));
    }

    // ------------------------------------------------------------------ loja e vitrine

    public function test_store_goes_from_signup_to_approval(): void
    {
        $id = $this->as($this->owner)->postJson(self::API.'/painel', ['name' => 'Lanches do Zé'])->assertCreated()->json('data.id');
        $url = self::API."/painel/{$id}";
        $this->postJson("{$url}/enviar")->assertStatus(422)->assertJsonPath('error', 'not_ready');
        $this->patchJson($url, ['responsible_name' => 'Zé', 'document' => '111'])->assertStatus(422);
        $cat = Category::where('slug', 'lanchonetes')->value('id');
        $this->patchJson($url, ['responsible_name' => 'Zé', 'document' => '11.222.333/0001-81', 'about' => 'Lanches', 'municipality_id' => $this->city()->id, 'address' => 'Rua 2', 'address_number' => '5', 'neighborhood' => 'Centro', 'zip' => '72800-000', 'whatsapp' => '61 99999-1111', 'lat' => -16.25, 'lng' => -47.95, 'category_ids' => [$cat]])->assertOk()->assertJsonPath('data.slug', 'lanches-do-ze-luziania-go');
        // Cidade fora da lista não entra
        $far = Municipality::whereNotIn('id', City::pluck('municipality_id'))->first();
        $this->patchJson($url, ['municipality_id' => $far->id])->assertStatus(422)->assertJsonPath('error', 'city_not_served');
        $this->patchJson("{$url}/funcionamento", ['hours' => $this->week(), 'door_payments' => ['cash'], 'delivers' => true])->assertStatus(422)->assertJsonPath('error', 'no_freight');
        $this->patchJson("{$url}/funcionamento", ['hours' => $this->week(), 'door_payments' => ['cash'], 'delivers' => true, 'freight' => ['mode' => 'fixed', 'radius_km' => 5, 'base_cents' => 600]])->assertOk();
        $this->patchJson("{$url}/funcionamento", ['online_payment' => true])->assertStatus(422)->assertJsonPath('error', 'mp_not_connected');
        $this->patchJson("{$url}/funcionamento", ['delivery_mode' => 'network'])->assertStatus(422)->assertJsonPath('error', 'network_off');
        $this->postJson("{$url}/produtos", ['name' => 'X-tudo', 'price_cents' => 2500, 'groups' => [['name' => 'Ponto', 'kind' => 'variation', 'min' => 1, 'max' => 1, 'options' => [['name' => 'Bem passado'], ['name' => 'Ao ponto']]]]])->assertCreated();
        $this->postJson("{$url}/enviar")->assertOk()->assertJsonPath('data.status', 'pending');
        $this->getJson(self::API.'/lojas/lanches-do-ze-luziania-go')->assertNotFound();

        $this->postJson("/api/v1/admin/delivery/lojas/{$id}/decidir", ['decision' => 'approve'])->assertForbidden();
        $this->as(User::factory()->withRole('delivery_admin')->create())->postJson("/api/v1/admin/delivery/lojas/{$id}/decidir", ['decision' => 'approve'])->assertOk();
        $this->getJson(self::API.'/lojas/lanches-do-ze-luziania-go')->assertOk()->assertJsonPath('data.open.ok', true)->assertJsonPath('data.sections.0.products.0.name', 'X-tudo')->assertJsonMissingPath('data.document')->assertJsonMissingPath('data.whatsapp');
        $this->assertDatabaseHas('audit_logs', ['action' => 'delivery.store_approve']);
        $this->assertStringNotContainsString('11222333000181', (string) DB::table('dl_stores')->where('id', $id)->value('document'));
    }

    public function test_pharmacy_needs_a_checked_license(): void
    {
        $s = $this->shop(['status' => 'pending', 'approved_at' => null]);
        $this->product($s);
        $s->categories()->sync([Category::where('slug', 'farmacias')->value('id')]);
        $admin = User::factory()->withRole('delivery_admin')->create();
        $this->as($admin)->postJson("/api/v1/admin/delivery/lojas/{$s->id}/decidir", ['decision' => 'approve'])->assertStatus(422)->assertJsonPath('error', 'license_required');
        // A chave de análise prévia também não libera farmácia
        $this->assertSame(0, app(PrepublishModeration::class)->set('delivery_stores', false, $admin->id));
        $this->postJson("/api/v1/admin/delivery/lojas/{$s->id}/licenca", ['ok' => true, 'note' => 'AFE 123 e responsável técnico CRF 456'])->assertOk();
        $this->postJson("/api/v1/admin/delivery/lojas/{$s->id}/decidir", ['decision' => 'approve'])->assertOk();
    }

    public function test_search_home_and_filters(): void
    {
        $a = $this->shop(['name' => 'Pizzaria Bella']);
        $this->product($a, ['name' => 'Pizza de açaí', 'promo_cents' => 3000]);
        $b = $this->shop(['name' => 'Mercado do João', 'hours' => [], 'freight' => ['mode' => 'fixed', 'radius_km' => 8, 'base_cents' => 0, 'included_km' => 0, 'per_km_cents' => 0, 'min_cents' => 0, 'free_over_cents' => null, 'extra' => null]], User::factory()->create());
        $c = $this->shop(['name' => 'Rascunho', 'status' => 'draft'], User::factory()->create());
        $u = self::API.'/lojas';
        $this->getJson($u)->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson("{$u}?q=açaí")->assertJsonPath('data.0.id', $a->id)->assertJsonPath('meta.total', 1);
        $this->getJson("{$u}?abertas=1")->assertJsonPath('meta.total', 1);
        $this->getJson("{$u}?gratis=1")->assertJsonPath('data.0.id', $b->id);
        $this->getJson("{$u}?promocoes=1")->assertJsonPath('data.0.id', $a->id);
        $this->getJson("{$u}?categoria=farmacias")->assertJsonPath('meta.total', 0);
        // Com endereço: taxa e distância; fora do raio continua visível, mas marcada
        $this->getJson("{$u}?lat=-16.261&lng=-47.95&ordem=perto")->assertJsonPath('data.0.id', $a->id)->assertJsonPath('data.0.fee_cents', 500);
        $this->getJson("{$u}?lat=-16.45&lng=-47.95")->assertJsonPath('data.0.fee_cents', null)->assertJsonPath('data.0.fee_error', 'Este endereço fica fora da área de entrega da loja.');
        $this->getJson(self::API.'/produtos?q=açaí')->assertJsonPath('data.0.promo_cents', 3000)->assertJsonPath('data.0.store.open', true);
        $this->getJson(self::API.'/inicio?cidade=luziania-go')->assertOk()->assertJsonCount(1, 'data.open_now')->assertJsonPath('data.deals.0.name', 'Pizza de açaí');
        $this->getJson(self::API.'/mapa')->assertJsonCount(2, 'data');
        $this->getJson(self::API.'/catalogo')->assertJsonCount(4, 'data.cities')->assertJsonCount(17, 'data.categories');
        $this->get(self::API."/og/loja/{$a->slug}")->assertOk()->assertSee('Pizza de açaí');
        $this->get(self::API.'/og/cidade/luziania-go')->assertOk()->assertSee('Pizzaria Bella');
        $this->get(self::API.'/sitemap.xml')->assertOk()->assertSee($a->slug)->assertDontSee($c->slug);
        $this->get(self::API."/lojas/{$a->slug}/ir/whatsapp")->assertRedirectContains('https://wa.me/5561999990000');
    }

    // ------------------------------------------------------------------ sacola

    public function test_quote_prices_come_from_the_server(): void
    {
        $s = $this->shop();
        $this->as($this->owner);
        $pid = $this->postJson($this->panel($s, '/produtos'), ['name' => 'Pizza', 'price_cents' => 3000, 'groups' => [
            ['name' => 'Tamanho', 'kind' => 'variation', 'min' => 1, 'max' => 1, 'options' => [['name' => 'Média'], ['name' => 'Grande', 'price_cents' => 1500]]],
            ['name' => 'Sabores', 'kind' => 'flavor', 'min' => 1, 'max' => 2, 'pricing' => 'max', 'options' => [['name' => 'Calabresa'], ['name' => 'Camarão', 'price_cents' => 2000]]],
            ['name' => 'Borda', 'kind' => 'addon', 'min' => 0, 'max' => 1, 'options' => [['name' => 'Catupiry', 'price_cents' => 800]]]]])->assertCreated()->json('data.id');
        $o = Option::pluck('id', 'name');
        $url = self::API."/lojas/{$s->slug}/cotacao";
        $item = ['product_id' => $pid, 'qty' => 2, 'options' => [$o['Grande'] => 1, $o['Calabresa'] => 1, $o['Camarão'] => 1, $o['Catupiry'] => 1]];
        // 30 + 15 + 20 (maior sabor) + 8 = 73, duas = 146; entrega de 1,0 km × 1,3 = 1,4 km dentro dos 2 km incluídos
        $this->postJson($url, ['kind' => 'delivery', 'items' => [$item], 'lat' => -16.2610, 'lng' => -47.95])->assertOk()->assertJsonPath('data.subtotal_cents', 14600)->assertJsonPath('data.delivery.fee', 500)->assertJsonPath('data.total_cents', 15100)->assertJsonMissingPath('data.commission');
        $this->postJson($url, ['kind' => 'pickup', 'items' => [['product_id' => $pid, 'qty' => 1, 'options' => [$o['Grande'] => 1]]]])->assertStatus(422)->assertJsonPath('error', 'option_required');
        $other = $this->product($this->shop([], User::factory()->create()));
        $this->postJson($url, ['kind' => 'pickup', 'items' => [['product_id' => $other->id, 'qty' => 1]]])->assertStatus(422)->assertJsonPath('error', 'product_gone');
    }

    public function test_order_checks_total_stock_double_tap_and_closed_store(): void
    {
        $s = $this->shop();
        $p = $this->product($s, ['track_stock' => true, 'stock' => 3]);
        $this->order($s, [['product_id' => $p->id, 'qty' => 1]], ['expected_total_cents' => 1])->assertStatus(409)->assertJsonPath('error', 'total_changed');
        $key = (string) Str::uuid();
        $code = $this->order($s, [['product_id' => $p->id, 'qty' => 2]], ['request_key' => $key])->assertCreated()->assertJsonPath('data.status', 'received')->json('data.code');
        $this->order($s, [['product_id' => $p->id, 'qty' => 2]], ['request_key' => $key, 'expected_total_cents' => 8000])->assertCreated()->assertJsonPath('data.code', $code);
        $this->assertSame(1, Order::count());
        $this->assertSame(1, $p->refresh()->stock);
        $this->order($s, [['product_id' => $p->id, 'qty' => 2]], ['expected_total_cents' => 8000])->assertStatus(422)->assertJsonPath('error', 'stock');
        // Cancelou antes do aceite: o estoque volta
        $this->as($this->client)->postJson(self::API."/pedidos/{$code}/cancelar", ['reason' => 'desisti'])->assertOk()->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.pay_status', 'void');
        $this->assertSame(3, $p->refresh()->stock);
        $s->update(['paused' => true]);
        $this->order($s, [['product_id' => $p->id, 'qty' => 1]], ['expected_total_cents' => 4000])->assertStatus(409)->assertJsonPath('error', 'store_closed');
        $s->update(['paused' => false, 'min_order_cents' => 5000]);
        $this->order($s, [['product_id' => $p->id, 'qty' => 1]])->assertStatus(422)->assertJsonPath('error', 'min_order');
        $s->update(['min_order_cents' => 0]);
        $p->update(['adults_only' => true]);
        $this->order($s, [['product_id' => $p->id, 'qty' => 1]])->assertStatus(422)->assertJsonPath('error', 'adults_only');
        $this->order($s, [['product_id' => $p->id, 'qty' => 1]], ['adult' => true])->assertCreated();
        // Sem login não há pedido
        $this->app['auth']->forgetGuards();
        $this->postJson(self::API."/lojas/{$s->slug}/pedidos", [])->assertUnauthorized();
    }

    public function test_store_that_does_not_answer_loses_the_order(): void
    {
        $s = $this->shop();
        $p = $this->product($s);
        $code = $this->order($s, [['product_id' => $p->id, 'qty' => 1]])->json('data.code');
        $this->travel(14)->minutes();
        $this->assertSame(0, app(OrderService::class)->expire());
        $this->travel(2)->minutes();
        $this->assertSame(1, app(OrderService::class)->expire());
        $this->as($this->client)->getJson(self::API."/pedidos/{$code}")->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.closed_by', 'system');
    }

    // ------------------------------------------------------------------ entrega própria, do começo ao fim

    public function test_full_order_with_own_courier_and_door_payment(): void
    {
        $s = $this->shop();
        $p = $this->product($s);
        CommissionRule::create(['scope' => 'global', 'name' => 'Geral', 'percent_bp' => 1000]);
        CommissionRule::create(['scope' => 'store', 'scope_id' => $s->id, 'name' => 'Combinado', 'percent_bp' => 500]);
        $leo = $this->courier('Leo Moto', ['network' => false, 'status' => 'draft', 'online' => false]);
        $this->as($this->owner)->postJson($this->panel($s, '/entregadores'), ['code' => 'E1-00000', 'pay_cents' => 700])->assertStatus(422);
        $this->postJson($this->panel($s, '/entregadores'), ['code' => DlCatalog::courierCode($leo->id), 'pay_cents' => 700])->assertCreated();
        $link = $this->as($leo->user)->getJson(self::API.'/entregador')->assertOk()->json('data.links.0.id');
        $this->postJson(self::API."/entregador/lojas/{$link}", ['accept' => true])->assertOk()->assertJsonPath('data.courier.can_work', true);

        $res = $this->order($s, [['product_id' => $p->id, 'qty' => 1, 'note' => 'sem cebola']], ['kind' => 'delivery', 'address_id' => $this->address(), 'change_for_cents' => 5000])->assertCreated()->assertJsonPath('data.total_cents', 4500);
        [$id, $code, $pin] = [$res->json('data.id'), $res->json('data.code'), $res->json('data.confirm_code')];
        $this->assertMatchesRegularExpression('/^\d{4}$/', $pin);
        $this->assertDatabaseHas('dl_notices', ['user_id' => $this->owner->id, 'event' => 'received', 'area' => 'store']);
        $this->assertStringNotContainsString('Flores', (string) DB::table('dl_orders')->value('address'));

        $this->as($this->owner)->getJson($this->panel($s, '/pedidos'))->assertOk()->assertJsonPath('data.0.customer', 'Beto Alves')->assertJsonPath('data.0.items.0.note', 'sem cebola');
        $this->postJson($this->panel($s, "/pedidos/{$id}/preparar"))->assertStatus(409)->assertJsonPath('error', 'invalid_transition');
        $this->as($this->owner)->getJson($this->panel($s))->assertOk()->assertJsonPath('data.now.by_status.received', 1);
        $this->moveTo($s, $id, 'aceitar', 'preparar', 'pronto');
        $this->postJson($this->panel($s, "/pedidos/{$id}/entregador"), ['courier_id' => $leo->id])->assertOk()->assertJsonPath('data.status', 'courier_assigned');
        $job = $this->as($leo->user)->getJson(self::API.'/entregador')->assertJsonPath('data.jobs.0.collect_cents', 4500)->assertJsonPath('data.jobs.0.address.street', 'Rua das Flores')->json('data.jobs.0.id');
        $this->postJson(self::API.'/entregador/disponivel', ['on' => true, 'lat' => -16.2525, 'lng' => -47.95])->assertOk();
        // Antes de sair, o cliente não vê a posição do entregador
        $this->as($this->client)->getJson(self::API."/pedidos/{$code}")->assertJsonPath('data.delivery.position', null)->assertJsonPath('data.delivery.courier.name', 'Leo');
        $this->as($leo->user)->postJson(self::API."/entregador/entregas/{$job}/retirar")->assertOk();
        $this->as($this->client)->getJson(self::API."/pedidos/{$code}")->assertJsonPath('data.status', 'on_the_way')->assertJsonPath('data.delivery.position.state', 'live');
        // Sinal velho não é mostrado como posição
        $this->travel(4)->minutes();
        $this->getJson(self::API."/pedidos/{$code}")->assertJsonPath('data.delivery.position', null);
        $this->as($leo->user)->postJson(self::API.'/entregador/disponivel', ['on' => false])->assertStatus(409);
        $this->postJson(self::API."/entregador/entregas/{$job}/concluir", ['code' => $pin === '0000' ? '1111' : '0000'])->assertStatus(422)->assertJsonPath('error', 'wrong_code');
        $this->postJson(self::API."/entregador/entregas/{$job}/concluir", ['code' => $pin])->assertOk()->assertJsonPath('data.summary.today.cents', 700);
        $o = Order::find($id);
        $this->assertSame(['delivered', 'received'], [$o->status, $o->pay_status]);
        // Comissão da regra da loja: 5% de 40,00, sem a taxa de entrega
        $this->assertSame(200, LedgerEntry::where('order_id', $id)->where('kind', 'commission')->value('amount_cents'));
        // Acerto do entregador: a loja diz que pagou, ele confirma
        $this->as($this->owner)->getJson($this->panel($s, '/entregadores'))->assertJsonPath('data.owed.0.open_cents', 700);
        $this->postJson($this->panel($s, "/entregadores/{$leo->id}/pago"))->assertJsonPath('data.owed.0.paid_cents', 700);
        $this->as($leo->user)->postJson(self::API."/entregador/recebimentos/{$s->id}")->assertJsonCount(0, 'data.owed');
        $this->getJson(self::API.'/entregador/historico')->assertJsonPath('data.0.code', $code)->assertJsonMissingPath('data.0.address');
    }

    public function test_code_locks_and_store_can_finish_with_a_reason(): void
    {
        $s = $this->shop();
        $res = $this->order($s, [['product_id' => $this->product($s)->id, 'qty' => 1]]);
        $id = $res->json('data.id');
        $wrong = $res->json('data.confirm_code') === '1234' ? '4321' : '1234';
        $this->moveTo($s, $id, 'aceitar', 'preparar', 'pronto');
        $url = $this->panel($s, "/pedidos/{$id}/concluir");
        for ($i = 0; $i < 5; $i++) {
            $this->postJson($url, ['code' => $wrong])->assertStatus(422);
        }
        $this->postJson($url, ['code' => $res->json('data.confirm_code')])->assertStatus(423);
        $this->postJson($url, [])->assertStatus(422);
        $this->postJson($url, ['reason' => 'Cliente sem celular, conferi o nome'])->assertOk()->assertJsonPath('data.status', 'delivered');
    }

    // ------------------------------------------------------------------ rede de entregadores

    public function test_network_offers_first_accept_wins_and_release_calls_again(): void
    {
        $city = City::where('municipality_id', $this->city()->id)->first();
        $this->as(User::factory()->withRole('delivery_admin')->create());
        $this->putJson("/api/v1/admin/delivery/cidades/{$city->id}", ['active' => true, 'courier_network' => true])->assertStatus(422);
        $this->putJson("/api/v1/admin/delivery/cidades/{$city->id}", ['active' => true, 'courier_network' => true, 'courier_rule' => ['base_cents' => 500, 'per_km_cents' => 100, 'min_cents' => 600]])->assertOk();
        $s = $this->shop(['delivery_mode' => 'network']);
        [$a, $b] = [$this->courier('Ana Bike', ['vehicle' => 'bike', 'plate' => null]), $this->courier('Bia Moto')];
        $this->courier('Longe', ['lat' => -16.9]);
        $this->courier('Sem sinal', ['seen_at' => now()->subHour()]);
        $id = $this->order($s, [['product_id' => $this->product($s)->id, 'qty' => 1]], ['kind' => 'delivery', 'address_id' => $this->address()])->json('data.id');
        $this->moveTo($s, $id, 'aceitar', 'preparar', 'pronto');
        $this->assertSame(2, DeliveryOffer::where('status', 'open')->count());
        // Oferta mostra ganho e bairro, nunca o endereço
        $offer = $this->as($a->user)->getJson(self::API.'/entregador')->assertJsonPath('data.offers.0.job.pay_cents', 640)->assertJsonPath('data.offers.0.job.neighborhood', 'Parque JK')->assertJsonMissingPath('data.offers.0.job.address')->json('data.offers.0.id');
        $offerB = DeliveryOffer::where('courier_id', $b->id)->value('id');
        $this->postJson(self::API."/entregador/ofertas/{$offerB}", ['accept' => true])->assertNotFound();
        $this->postJson(self::API."/entregador/ofertas/{$offer}", ['accept' => true])->assertOk()->assertJsonPath('data.jobs.0.pay_cents', 640);
        $this->as($b->user)->postJson(self::API."/entregador/ofertas/{$offerB}", ['accept' => true])->assertStatus(409)->assertJsonPath('error', 'offer_gone');
        // Desistiu antes de retirar: volta para a fila, sem chamar a mesma pessoa
        $job = Delivery::where('order_id', $id)->value('id');
        $this->as($a->user)->postJson(self::API."/entregador/entregas/{$job}/desistir", ['reason' => 'pneu furou'])->assertOk();
        $this->assertSame([$b->id], DeliveryOffer::where('status', 'open')->pluck('courier_id')->all());
        $this->travel(61)->seconds();
        app(DispatchService::class)->run();
        $this->assertSame('open', DeliveryOffer::where('courier_id', $b->id)->value('status'));
        $this->as($this->owner)->postJson($this->panel($s, "/pedidos/{$id}/saiu"))->assertStatus(409);
        $this->travel(20)->minutes();
        app(DispatchService::class)->run();
        $this->assertSame(0, Courier::where('online', true)->count());
        $this->assertNull($a->refresh()->lat);
    }

    public function test_external_delivery_only_with_official_tracking_link(): void
    {
        $s = $this->shop();
        $id = $this->order($s, [['product_id' => $this->product($s)->id, 'qty' => 1]], ['kind' => 'delivery', 'address_id' => $this->address()])->json('data.id');
        $this->moveTo($s, $id, 'aceitar', 'preparar', 'pronto');
        $url = $this->panel($s, "/pedidos/{$id}/entrega-externa");
        $this->postJson($url, ['operator' => 'Uber', 'tracking_url' => 'https://uber.com.golpe.test/x'])->assertStatus(422)->assertJsonPath('error', 'invalid_tracking');
        $this->postJson($url, ['operator' => 'Uber', 'tracking_url' => 'https://trip.uber.com/abc'])->assertOk()->assertJsonPath('data.delivery.operator', 'Uber');
        $this->postJson($this->panel($s, "/pedidos/{$id}/saiu"))->assertOk()->assertJsonPath('data.status', 'on_the_way');
    }

    // ------------------------------------------------------------------ Mercado Pago

    public function test_each_store_connects_its_own_mercado_pago(): void
    {
        $s = $this->shop();
        $url = $this->as($this->owner)->postJson($this->panel($s, '/pagamentos/conectar'))->assertOk()->json('data.url');
        $this->assertStringStartsWith('https://auth.mercadopago.com.br/authorization?', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        Http::fake(['api.mercadopago.com/oauth/token' => Http::response(['access_token' => 'SEGREDO', 'refresh_token' => 'R1', 'user_id' => 777, 'expires_in' => 15552000, 'live_mode' => false, 'public_key' => 'PK'])]);
        $back = self::API.'/mercadopago/retorno?'.http_build_query(['code' => 'abc', 'state' => $q['state']]);
        $this->get($back)->assertRedirect("https://deliveryfood.test/painel/{$s->id}?aba=pagamentos&mp=ok");
        $this->assertStringContainsString('mp=erro', (string) $this->get($back)->headers->get('Location'));     // o link vale uma vez
        $res = $this->getJson($this->panel($s, '/pagamentos'))->assertOk()->assertJsonPath('data.account.status', 'connected')->assertJsonPath('data.account.mp_user_id', '777');
        $this->assertStringNotContainsString('SEGREDO', $res->getContent());
        $this->assertStringNotContainsString('SEGREDO', (string) DB::table('dl_payment_accounts')->value('access_token'));
        $this->deleteJson($this->panel($s, '/pagamentos/conta'))->assertOk()->assertJsonPath('data.account.status', 'disconnected');
        $this->assertNull(PaymentAccount::first()->access_token);
        // Gerente vê pagamentos, mas não liga nem desliga a conta
        $m = User::factory()->create();
        Member::create(['store_id' => $s->id, 'user_id' => $m->id, 'invited_email' => $m->email, 'role' => 'manager', 'status' => 'active']);
        $this->as($m)->getJson($this->panel($s, '/pagamentos'))->assertOk()->assertJsonPath('data.can_connect', false);
        $this->postJson($this->panel($s, '/pagamentos/conectar'))->assertForbidden();
    }

    public function test_online_order_is_only_paid_after_asking_mercado_pago(): void
    {
        $this->fakeMp();
        $s = $this->shop();
        $this->connect($s);
        $p = $this->product($s);
        $code = $this->order($s, [['product_id' => $p->id, 'qty' => 1]], ['pay_method' => 'online'])->assertCreated()->assertJsonPath('data.status', 'awaiting_payment')->assertJsonPath('data.confirm_code', null)->json('data.code');
        $this->as($this->owner)->getJson($this->panel($s, '/pedidos'))->assertJsonCount(0, 'data');         // sem pagamento, a loja não vê
        $this->as($this->client)->postJson(self::API."/pedidos/{$code}/pagar")->assertOk()->assertJsonPath('data.url', 'https://www.mercadopago.com.br/checkout?pref_id=pref-1');
        $this->postJson(self::API."/pedidos/{$code}/pagar")->assertOk();
        $this->assertSame(1, Payment::count());
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer TOKEN-777') && $r['items'][0]['unit_price'] == 40 && ! isset($r['marketplace_fee']) && $r->hasHeader('X-Idempotency-Key'));
        // Voltar com "aprovado" no endereço não muda nada
        $this->getJson(self::API."/pedidos/{$code}?status=approved")->assertJsonPath('data.status', 'awaiting_payment');
        $id = $this->paid(Payment::first());
        $this->hook($id, secret: 'errado')->assertUnauthorized();
        $this->assertSame('awaiting_payment', Order::first()->status);
        $rid = (string) Str::uuid();
        $this->hook($id, requestId: $rid)->assertOk()->assertJsonPath('status', 'processed');
        $this->hook($id, requestId: $rid)->assertOk()->assertJsonPath('status', 'duplicate');
        $this->hook($id)->assertOk();
        $o = Order::first();
        $this->assertSame(['received', 'approved'], [$o->status, $o->pay_status]);
        $this->assertSame(['awaiting_payment', 'payment_approved', 'received'], $o->events()->pluck('to_status')->all());
        $this->assertSame(1, Notice::where('area', 'store')->where('event', 'received')->count());
        $this->as($this->owner)->getJson($this->panel($s, '/pagamentos'))->assertJsonPath('data.rows.0.amount_cents', 4000)->assertJsonPath('data.rows.0.method', 'pix');
    }

    public function test_payment_with_wrong_amount_or_receiver_is_not_accepted(): void
    {
        $this->fakeMp();
        $s = $this->shop();
        $this->connect($s);
        $this->connect($other = $this->shop([], User::factory()->create()), '888');
        $code = $this->order($s, [['product_id' => $this->product($s)->id, 'qty' => 1]], ['pay_method' => 'online'])->json('data.code');
        $this->postJson(self::API."/pedidos/{$code}/pagar")->assertOk();
        $this->hook($this->paid(Payment::first(), ['transaction_amount' => 1]))->assertOk();
        $this->hook($this->paid(Payment::first(), ['collector_id' => 888]), '888')->assertOk();
        $this->hook($this->paid(Payment::first(), ['currency_id' => 'USD']))->assertOk();
        $this->assertSame('awaiting_payment', Order::first()->status);
        $this->assertNotNull(Payment::first()->last_error);
        $this->as(User::find($other->owner_user_id))->getJson($this->panel($other, '/pagamentos'))->assertJsonCount(0, 'data.rows');
    }

    public function test_lost_webhook_is_recovered_and_unpaid_order_expires(): void
    {
        $this->fakeMp();
        $s = $this->shop();
        $this->connect($s);
        $p = $this->product($s, ['track_stock' => true, 'stock' => 5]);
        $code = fn () => $this->order($s, [['product_id' => $p->id, 'qty' => 1]], ['pay_method' => 'online'])->json('data.code');
        [$a, $b] = [$code(), $code()];
        $this->postJson(self::API."/pedidos/{$a}/pagar")->assertOk();
        $this->postJson(self::API."/pedidos/{$b}/pagar")->assertOk();
        $late = Payment::where('order_id', Order::where('code', $b)->value('id'))->first();
        $this->paid(Payment::first(), ['status' => 'rejected']);
        $this->paid(Payment::first());
        $this->travel(3)->minutes();
        app(PaymentService::class)->reconcile();
        $this->assertSame('received', Order::where('code', $a)->value('status'));
        $this->travel(30)->minutes();
        app(PaymentService::class)->reconcile();
        $this->assertSame('cancelled', Order::where('code', $b)->value('status'));
        $this->assertSame(4, $p->refresh()->stock);
        // Pagou depois de expirar: o dinheiro volta sozinho
        $id = $this->paid($late);
        $this->hook($id)->assertOk();
        $this->assertSame([$id], $this->refunds);
        $this->assertSame(['refunded', 'refunded'], [Order::where('code', $b)->value('status'), $late->refresh()->status]);
    }

    public function test_paid_and_cancelled_order_is_refunded_by_the_store_account(): void
    {
        $this->fakeMp();
        $s = $this->shop();
        $this->connect($s);
        $code = $this->order($s, [['product_id' => $this->product($s)->id, 'qty' => 1]], ['pay_method' => 'online'])->json('data.code');
        $this->postJson(self::API."/pedidos/{$code}/pagar");
        $id = $this->paid(Payment::first());
        $this->hook($id);
        $oid = Order::first()->id;
        $this->as($this->owner)->postJson($this->panel($s, "/pedidos/{$oid}/cancelar"))->assertStatus(422);
        $this->postJson($this->panel($s, "/pedidos/{$oid}/cancelar"), ['reason' => 'acabou o gás'])->assertOk();
        $this->assertSame([$id], $this->refunds);
        $this->assertSame(['refunded', 'refunded', 'refunded'], [Order::first()->status, Order::first()->pay_status, Payment::first()->status]);
        $this->assertSame(0, LedgerEntry::count());
        // Aviso repetido depois da devolução não reabre nada
        $this->hook($id)->assertOk();
        $this->assertSame('refunded', Order::first()->status);
        $this->assertTrue(PaymentEvent::where('source', 'refund')->exists());
    }

    public function test_refund_after_delivery_chargeback_and_split_mode(): void
    {
        $this->fakeMp();
        CommissionRule::create(['scope' => 'global', 'name' => 'Geral', 'percent_bp' => 1000]);
        $s = $this->shop();
        $this->connect($s);
        $p = $this->product($s);
        $go = function () use ($s, $p) {
            $r = $this->order($s, [['product_id' => $p->id, 'qty' => 1]], ['pay_method' => 'online']);
            $this->postJson(self::API."/pedidos/{$r->json('data.code')}/pagar")->assertOk();
            $pay = Payment::latest('id')->first();
            $this->hook($id = $this->paid($pay));
            $o = Order::find($r->json('data.id'));
            $this->moveTo($s, $o->id, 'aceitar', 'preparar', 'pronto');
            $this->postJson($this->panel($s, "/pedidos/{$o->id}/concluir"), ['code' => $o->confirm_code])->assertOk();

            return [$o->refresh(), $pay, $id];
        };
        [$o] = $go();
        $this->assertSame(400, (int) LedgerEntry::sum('amount_cents'));
        $this->as($this->client)->postJson(self::API."/pedidos/{$o->code}/reembolso", ['reason' => 'Veio trocado'])->assertOk()->assertJsonPath('data.status', 'refund_requested');
        $this->assertSame([], $this->refunds);        // quem decide é a loja
        $this->as($this->owner)->postJson($this->panel($s, "/pedidos/{$o->id}/reembolso"), ['accept' => false, 'reason' => 'Conferimos a foto'])->assertOk()->assertJsonPath('data.status', 'delivered');
        $this->postJson($this->panel($s, "/pedidos/{$o->id}/reembolso"), ['accept' => true, 'reason' => 'Combinado'])->assertOk()->assertJsonPath('data.status', 'refunded');
        $this->assertSame(0, (int) LedgerEntry::sum('amount_cents'));     // comissão desfeita com outro lançamento
        // Split ligado pelo superadministrador: a comissão vai na preferência e nasce quitada
        $this->as(User::factory()->withRole('super_admin')->create())->putJson('/api/v1/admin/delivery/configuracoes', ['commission_mode' => 'split'])->assertOk();
        [$o2, $pay, $id] = $go();
        $this->assertSame(400, $pay->fee_cents);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'preferences') && ($r['marketplace_fee'] ?? null) == 4);
        $this->assertSame('split', LedgerEntry::where('order_id', $o2->id)->value('status'));
        $this->mp[$id]['status'] = 'charged_back';
        $this->hook('cb1', type: 'topic_chargebacks_wh')->assertOk();
        $this->assertSame(['chargeback', 'chargeback'], [$o2->refresh()->pay_status, $pay->refresh()->status]);
    }

    public function test_checkout_stays_off_without_flag_or_account(): void
    {
        $s = $this->shop(['online_payment' => true]);
        $p = $this->product($s);
        $this->getJson(self::API."/lojas/{$s->slug}")->assertJsonMissing(['key' => 'online']);
        $this->order($s, [['product_id' => $p->id, 'qty' => 1]], ['pay_method' => 'online'])->assertStatus(422)->assertJsonPath('error', 'pay_method');
        $this->connect($s);
        $this->getJson(self::API."/lojas/{$s->slug}")->assertJsonFragment(['key' => 'online']);
        config(['onibus.delivery.checkout_enabled' => false]);
        $this->getJson(self::API."/lojas/{$s->slug}")->assertJsonMissing(['key' => 'online']);
    }

    // ------------------------------------------------------------------ promoções, pontos e avaliações

    public function test_coupons_limits_and_who_pays(): void
    {
        $s = $this->shop(['loyalty' => ['enabled' => true, 'points_per_real' => 1, 'reward_points' => 40, 'reward_cents' => 1000]]);
        $p = $this->product($s);
        $this->as($this->owner)->postJson($this->panel($s, '/cupons'), ['code' => 'rita 10', 'title' => 'Dez', 'kind' => 'percent', 'value' => 1000, 'per_user' => 1, 'total_limit' => 1, 'platform_share_bp' => 10000])->assertCreated()->assertJsonPath('data.coupons.0.code', 'RITA10')->assertJsonPath('data.coupons.0.platform_share_bp', 0);
        $this->as(User::factory()->withRole('delivery_admin')->create())->postJson('/api/v1/admin/delivery/cupons', ['code' => 'QUEBRADA', 'title' => 'Plataforma', 'kind' => 'fixed', 'value' => 500, 'per_user' => 5])->assertCreated();
        $code = $this->order($s, [['product_id' => $p->id, 'qty' => 1]], ['coupon' => 'rita10'])->assertCreated()->assertJsonPath('data.total_cents', 3600)->json('data.code');
        $this->order($s, [['product_id' => $p->id, 'qty' => 1]], ['coupon' => 'RITA10', 'expected_total_cents' => 3600])->assertStatus(422)->assertJsonPath('error', 'coupon_invalid');
        // Cancelar devolve o uso do cupom
        $this->postJson(self::API."/pedidos/{$code}/cancelar")->assertOk();
        $this->assertSame(0, Coupon::where('code', 'RITA10')->value('used'));
        $res = $this->order($s, [['product_id' => $p->id, 'qty' => 1]], ['coupon' => 'QUEBRADA'])->assertJsonPath('data.total_cents', 3500);
        $o = Order::find($res->json('data.id'));
        $this->assertSame([0, 500], [$o->discount_store_cents, $o->discount_platform_cents]);
        $this->moveTo($s, $o->id, 'aceitar', 'preparar', 'pronto');
        $this->postJson($this->panel($s, "/pedidos/{$o->id}/concluir"), ['code' => $o->confirm_code])->assertOk();
        // A plataforma deve o desconto dela à loja; o cliente ganhou 40 pontos
        $this->assertSame(-500, LedgerEntry::where('kind', 'coupon_credit')->value('amount_cents'));
        $this->assertSame(40, (int) LoyaltyEntry::where('user_id', $this->client->id)->sum('points'));
        $this->order($s, [['product_id' => $p->id, 'qty' => 1]], ['use_points' => true])->assertCreated()->assertJsonPath('data.total_cents', 3000);
        $this->assertSame(0, (int) LoyaltyEntry::where('user_id', $this->client->id)->sum('points'));
    }

    public function test_promotion_review_report_repeat_and_favorite(): void
    {
        $s = $this->shop();
        $p = $this->product($s);
        $this->as($this->owner)->postJson($this->panel($s, '/promocoes'), ['name' => 'Segunda da pizza', 'kind' => 'percent', 'value' => 2000, 'days' => ['mon']])->assertCreated();
        $res = $this->order($s, [['product_id' => $p->id, 'qty' => 1]])->assertJsonPath('data.total_cents', 3200);
        [$id, $code] = [$res->json('data.id'), $res->json('data.code')];
        $scores = ['quality' => 5, 'service' => 5, 'prep' => 4, 'packaging' => 4, 'value' => 5];
        $this->postJson(self::API."/pedidos/{$code}/avaliacao", ['scores' => $scores])->assertStatus(409);
        $this->moveTo($s, $id, 'aceitar', 'preparar', 'pronto');
        $this->postJson($this->panel($s, "/pedidos/{$id}/concluir"), ['code' => $res->json('data.confirm_code')])->assertOk();
        $this->as($this->client)->postJson(self::API."/pedidos/{$code}/avaliacao", ['scores' => $scores, 'comment' => 'Me chama no 61 99999-8888'])->assertStatus(422);
        $this->postJson(self::API."/pedidos/{$code}/avaliacao", ['scores' => $scores, 'comment' => 'Muito boa'])->assertOk()->assertJsonPath('data.reviewed', true);
        $this->postJson(self::API."/pedidos/{$code}/avaliacao", ['scores' => $scores])->assertStatus(409);
        $this->getJson(self::API."/lojas/{$s->slug}/avaliacoes")->assertJsonPath('data.0.author', 'Beto A.')->assertJsonPath('meta.average', 4.6);
        $rid = Review::value('id');
        $this->as($this->owner)->putJson($this->panel($s, "/avaliacoes/{$rid}/resposta"), ['reply' => 'Obrigada!'])->assertOk();
        foreach (User::factory()->count(3)->create() as $u) {
            $this->as($u)->postJson(self::API."/lojas/{$s->slug}/denuncias", ['target' => 'review', 'target_id' => $rid, 'reason' => 'offense'])->assertCreated();
        }
        $this->getJson(self::API."/lojas/{$s->slug}/avaliacoes")->assertJsonCount(0, 'data');
        $this->as(User::factory()->withRole('delivery_admin')->create())->postJson('/api/v1/admin/delivery/denuncias/'.$this->getJson('/api/v1/admin/delivery/denuncias')->json('data.0.id'), ['accept' => false])->assertOk();
        $this->assertSame(460, $s->refresh()->rating_avg);
        $this->as($this->client)->getJson(self::API."/pedidos/{$code}/repetir")->assertJsonPath('data.items.0.product_id', $p->id);
        $p->update(['active' => false]);
        $this->getJson(self::API."/pedidos/{$code}/repetir")->assertJsonCount(0, 'data.items')->assertJsonPath('data.gone.0', 'Pizza calabresa');
        $this->putJson(self::API.'/favoritos', ['store' => $s->slug, 'on' => true])->assertOk();
        $this->getJson(self::API.'/favoritos')->assertJsonCount(1, 'data.stores');
    }

    // ------------------------------------------------------------------ permissões e isolamento

    public function test_roles_and_isolation_between_stores(): void
    {
        $s = $this->shop();
        $p = $this->product($s);
        $res = $this->order($s, [['product_id' => $p->id, 'qty' => 1]], ['kind' => 'delivery', 'address_id' => $this->address()]);
        [$id, $code] = [$res->json('data.id'), $res->json('data.code')];
        $rival = User::factory()->create();
        $other = $this->shop([], $rival);
        $this->as($rival);
        foreach (['', '/pedidos', "/pedidos/{$id}", '/cardapio', '/pagamentos', '/relatorios', '/equipe', '/entregadores', '/atendimento', '/promocoes'] as $path) {
            $this->getJson($this->panel($s, $path))->assertNotFound();
        }
        $this->getJson($this->panel($other, "/pedidos/{$id}"))->assertNotFound();
        $this->putJson($this->panel($other, "/produtos/{$p->id}"), ['name' => 'Roubo', 'price_cents' => 1])->assertNotFound();
        $this->getJson(self::API."/pedidos/{$code}")->assertNotFound();
        $this->getJson('/api/v1/admin/delivery')->assertForbidden();

        // Convite só vale para o e-mail convidado
        $cook = User::factory()->create(['email' => 'cozinha@loja.test']);
        $this->as($this->owner)->postJson($this->panel($s, '/equipe'), ['email' => 'Cozinha@loja.test', 'role' => 'kitchen'])->assertCreated();
        $inv = Member::where('role', 'kitchen')->value('id');
        $this->as($rival)->postJson(self::API."/convites/{$inv}", ['accept' => true])->assertNotFound();
        $this->as($cook)->postJson(self::API."/convites/{$inv}", ['accept' => true])->assertOk();
        // Cozinha vê o preparo, sem dado do cliente nem valores, e não aceita nem mexe em dinheiro
        $row = $this->getJson($this->panel($s, '/pedidos'))->assertOk()->json('data.0');
        foreach (['customer', 'phone', 'address', 'total_cents', 'neighborhood'] as $k) {
            $this->assertArrayNotHasKey($k, $row);
        }
        $this->postJson($this->panel($s, "/pedidos/{$id}/aceitar"), ['prep_minutes' => 10])->assertForbidden();
        $this->getJson($this->panel($s, '/pagamentos'))->assertForbidden();
        $this->patchJson($this->panel($s, "/produtos/{$p->id}"), ['sold_out' => true])->assertOk();
        // A equipe da plataforma arruma o cadastro, mas não abre os pedidos da loja pelo painel dela
        $this->as(User::factory()->withRole('delivery_admin')->create())->getJson($this->panel($s))->assertOk();
        $this->getJson($this->panel($s, '/pedidos'))->assertForbidden();
        $adm = $this->getJson('/api/v1/admin/delivery/pedidos')->assertOk();
        $this->assertStringNotContainsString('Beto', $adm->getContent());
        $this->putJson('/api/v1/admin/delivery/configuracoes', ['pay_minutes' => 20])->assertForbidden();
    }

    public function test_courier_signup_documents_and_decision(): void
    {
        Storage::fake('local');
        $u = User::factory()->create(['name' => 'Nina Costa']);
        $url = self::API.'/entregador';
        $d = ['name' => 'Nina', 'phone' => '61 97777-6666', 'cpf' => '529.982.247-25', 'vehicle' => 'bike', 'municipality_id' => $this->city()->id, 'network' => true, 'adult' => true];
        $this->as($u)->putJson($url, ['adult' => false] + $d)->assertStatus(422);
        $this->putJson($url, ['cpf' => '111.111.111-11'] + $d)->assertStatus(422);
        $this->putJson($url, $d)->assertOk()->assertJsonPath('data.courier.can_work', false);
        $this->postJson("{$url}/disponivel", ['on' => true, 'lat' => -16.2, 'lng' => -47.9])->assertForbidden();
        $this->postJson("{$url}/enviar")->assertStatus(422)->assertJsonPath('error', 'docs_missing');
        foreach (['identity', 'selfie'] as $k) {
            $this->postJson("{$url}/documentos/{$k}", ['file' => UploadedFile::fake()->image("{$k}.jpg", 400, 300)])->assertOk();
        }
        $this->postJson("{$url}/enviar")->assertOk()->assertJsonPath('data.courier.status', 'pending');
        $path = CourierDoc::value('path');
        Storage::disk('local')->assertExists($path);
        $doc = CourierDoc::value('id');
        $this->get("/api/v1/admin/delivery/documentos/{$doc}")->assertForbidden();
        $this->as(User::factory()->withRole('moderator')->create())->get("/api/v1/admin/delivery/documentos/{$doc}")->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'delivery.courier_doc_viewed']);
        $this->postJson('/api/v1/admin/delivery/entregadores/'.Courier::value('id').'/decidir', ['decision' => 'approve'])->assertOk();
        Storage::disk('local')->assertMissing($path);        // o arquivo some depois da decisão
        $this->as($u)->postJson("{$url}/disponivel", ['on' => true])->assertStatus(422)->assertJsonPath('error', 'location_required');
        $this->postJson("{$url}/disponivel", ['on' => true, 'lat' => -16.2, 'lng' => -47.9])->assertOk()->assertJsonPath('data.courier.online', true);
        $this->postJson("{$url}/disponivel", ['on' => false])->assertOk();
        $this->assertNull(Courier::first()->lat);
        // Trocar o veículo pede conferência de novo
        $this->putJson($url, ['vehicle' => 'moto', 'plate' => 'ABC1D23'] + $d)->assertOk()->assertJsonPath('data.courier.status', 'draft');
    }

    // ------------------------------------------------------------------ atendimento, avisos, relatórios e privacidade

    public function test_tickets_notices_reports_and_ledger(): void
    {
        Mail::fake();
        config(['mail.default' => 'log']);
        $s = $this->shop();
        $res = $this->order($s, [['product_id' => $this->product($s)->id, 'qty' => 1]]);
        [$id, $code] = [$res->json('data.id'), $res->json('data.code')];
        $this->postJson(self::API."/pedidos/{$code}/ajuda", ['subject' => 'late', 'body' => 'Demora?'])->assertCreated();
        $this->assertStringNotContainsString('Demora', (string) DB::table('dl_ticket_messages')->value('body'));
        $t = $this->as($this->owner)->getJson($this->panel($s, '/atendimento'))->json('data.0.id');
        $this->postJson($this->panel($s, "/atendimento/{$t}"), ['body' => 'Já sai', 'close' => true])->assertOk()->assertJsonPath('data.0.status', 'closed');
        $this->moveTo($s, $id, 'aceitar', 'preparar', 'pronto');
        $this->postJson($this->panel($s, "/pedidos/{$id}/concluir"), ['code' => $res->json('data.confirm_code')]);
        // Sem servidor de e-mail, o aviso fica como indisponível: nunca "enviado"
        $this->assertSame(['unavailable'], Notice::where('channel', 'email')->distinct()->pluck('status')->all());
        $this->getJson($this->panel($s, '/relatorios?period=today'))->assertOk()->assertJsonPath('data.totals.sales_cents', 4000)->assertJsonPath('data.totals.delivered', 1)->assertJsonPath('data.products.0.qty', 1)->assertJsonPath('data.by_hour.12', 1);
        $csv = $this->get($this->panel($s, '/relatorios/orders.csv?period=today'))->assertOk()->getContent();
        $this->assertStringContainsString($code, $csv);
        $this->assertStringNotContainsString('Beto', $csv);
        $this->as($this->client)->getJson(self::API.'/avisos')->assertOk()->assertJsonPath('data.0.area', 'customer');
        $this->postJson(self::API.'/avisos/lidos')->assertOk();
        $this->getJson(self::API.'/minha-conta')->assertJsonPath('data.unread', 0);

        $admin = User::factory()->withRole('delivery_admin')->create();
        $this->as($admin)->postJson('/api/v1/admin/delivery/planos', ['name' => 'Mensal', 'monthly_cents' => 9900])->assertCreated();
        $plan = $this->getJson('/api/v1/admin/delivery/comercial')->json('data.plans.0.id');
        $this->postJson("/api/v1/admin/delivery/lojas/{$s->id}/acerto", ['what' => 'plan', 'plan_id' => $plan, 'months' => 2])->assertOk()->assertJsonPath('data.open_cents', 19800);
        $this->postJson("/api/v1/admin/delivery/lojas/{$s->id}/acerto", ['what' => 'settle'])->assertOk()->assertJsonPath('data.open_cents', 0);
        foreach (['', '/lojas', "/lojas/{$s->id}", '/entregadores', "/pedidos/{$id}", '/pagamentos', '/integracoes', '/cupons', '/banners', '/categorias', '/cidades', '/usuarios', '/usuarios?tipo=clientes', '/atendimento?status=closed', '/avaliacoes', '/denuncias', '/relatorios'] as $path) {
            $this->getJson("/api/v1/admin/delivery{$path}")->assertOk();
        }
        $this->getJson('/api/v1/admin/delivery/auditoria')->assertForbidden();
        $this->as(User::factory()->withRole('super_admin')->create())->getJson('/api/v1/admin/delivery/auditoria')->assertOk();
        $this->assertGreaterThan(5, AuditLog::where('action', 'like', 'delivery.%')->count());
    }

    public function test_account_removal_erases_personal_data(): void
    {
        $s = $this->shop();
        $code = $this->order($s, [['product_id' => $this->product($s)->id, 'qty' => 1]], ['kind' => 'delivery', 'address_id' => $this->address()])->json('data.code');
        app(DeliveryPrivacy::class)->forget($this->client);
        $o = Order::where('code', $code)->first();
        $this->assertSame(['cancelled', null, null, null, null], [$o->status, $o->user_id, $o->customer_name, $o->customer_phone, $o->address]);
        $this->assertDatabaseCount('dl_addresses', 0);
        $this->assertGreaterThan(0, $o->total_cents);
        app(DeliveryPrivacy::class)->forget($this->owner);
        $this->assertSoftDeleted('dl_stores', ['id' => $s->id]);
        $this->assertNull(Store::withTrashed()->find($s->id)->document);
    }
}
