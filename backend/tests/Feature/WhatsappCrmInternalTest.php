<?php

namespace Tests\Feature;

use App\Domains\Advertising\Models\Advertiser;
use App\Domains\Advertising\Models\AdvertisingPlan;
use App\Domains\Gambiras\Models\GambiraCategory;
use App\Domains\Gambiras\Models\GambiraListing;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Models\Customer;
use App\Domains\Marcenaria\Models\Order;
use App\Http\Controllers\Api\V1\Internal\WhatsappCrmController;
use Database\Seeders\MarcenariaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** ADR-086: consulta de pedido do WhatsApp CRM. Rodar no servidor: php artisan test --filter=WhatsappCrmInternal */
class WhatsappCrmInternalTest extends TestCase
{
    use RefreshDatabase;

    public function test_order_status_only_for_matching_phone(): void
    {
        $this->seedBase();
        $this->seed(MarcenariaSeeder::class);
        $owner = User::factory()->create();
        Sanctum::actingAs($owner);
        $w = $this->postJson('/api/v1/marceneiro/vitrines', ['kind' => 'empresa', 'trade_name' => 'Oficina W', 'municipality_id' => Municipality::query()->firstOrFail()->id])
            ->assertCreated()->json('data.id');
        $customer = User::factory()->create(['phone' => '(61) 99888-7777']);
        Order::create(['code' => 'PED-ABCD1234', 'workshop_id' => $w, 'customer_user_id' => $customer->id, 'kind' => 'custom', 'status' => 'in_production',
            'subtotal_cents' => 100000, 'total_cents' => 100000, 'currency' => 'BRL']);
        $url = '/api/v1/internal/whatsapp/order-status';
        $body = ['code' => 'PED-ABCD1234', 'phone' => '556198887777']; // WhatsApp sem o 9

        config(['onibus.whatsapp_crm.internal_token' => '']);
        $this->postJson($url, $body)->assertNotFound(); // desligado sem token configurado

        config(['onibus.whatsapp_crm.internal_token' => str_repeat('a', 64)]);
        $this->postJson($url, $body)->assertUnauthorized();
        $this->postJson($url, $body, ['Authorization' => 'Bearer errado'])->assertUnauthorized();
        $h = ['Authorization' => 'Bearer '.str_repeat('a', 64)];
        $this->postJson($url, $body, $h)->assertOk()->assertJsonPath('data.status_label', 'Em produção')->assertJsonPath('data.workshop', 'Oficina W');
        $this->postJson($url, ['code' => 'PED-ABCD1234', 'phone' => '5561911112222'], $h)->assertOk()->assertJsonPath('data', null); // outro número
        $this->postJson($url, ['code' => 'PED-ZZZZ9999', 'phone' => '556198887777'], $h)->assertOk()->assertJsonPath('data', null);
        $this->postJson($url, ['code' => "PED-1' OR 1=1", 'phone' => '556198887777'], $h)->assertStatus(422);
    }

    public function test_customer_file_by_phone(): void
    {
        $this->seedBase();
        $this->seed(MarcenariaSeeder::class);
        $city = Municipality::query()->firstOrFail()->id;
        Sanctum::actingAs(User::factory()->create());
        $w = $this->postJson('/api/v1/marceneiro/vitrines', ['kind' => 'empresa', 'trade_name' => 'Oficina W', 'municipality_id' => $city])->assertCreated()->json('data.id');
        $order = fn (string $code, User $u) => Order::create(['code' => $code, 'workshop_id' => $w, 'customer_user_id' => $u->id, 'kind' => 'custom',
            'status' => 'in_production', 'subtotal_cents' => 123456, 'total_cents' => 123456, 'currency' => 'BRL']);

        $maria = User::factory()->create(['name' => 'Maria Sobrenome', 'email' => 'maria@exemplo.test', 'phone' => '(61) 99888-7777']);
        $other = User::factory()->create(['phone' => '(61) 97777-0000']);
        $gone = User::factory()->create(['phone' => '61998887777']);
        $noPhone = User::factory()->create(['phone' => null]);
        $order('PED-AAAA1111', $maria);
        $order('PED-BBBB2222', $other);
        $order('PED-CCCC3333', $noPhone);
        $order('PED-DDDD4444', $noPhone);
        Customer::create(['workshop_id' => $w, 'user_id' => $noPhone->id, 'name' => 'Ficha', 'phone' => '61 99888-7777']); // telefone só na ficha da marcenaria
        $gone->delete();
        $adv = Advertiser::create(['user_id' => $maria->id, 'business_name' => 'Padaria', 'document' => '52998224725', 'category' => 'comercio', 'phone' => '6133334444']);
        $plan = AdvertisingPlan::query()->first() ?? AdvertisingPlan::create(['name' => 'Plano T', 'tier' => 'basic', 'price_cents' => 1000, 'duration_days' => 30, 'placements' => ['home_banner'], 'max_regions' => 1]);
        $adv->campaigns()->create(['advertising_plan_id' => $plan->id, 'name' => 'Campanha de Natal', 'status' => 'active', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-30', 'placements' => ['home_banner']]);
        $cat = GambiraCategory::query()->first() ?? GambiraCategory::create(['slug' => 'teste', 'name' => 'Teste', 'icon' => 'box']);
        foreach (['active' => 'Fogão', 'paused' => 'Geladeira'] as $st => $title) {
            GambiraListing::create(['slug' => 'x', 'user_id' => $maria->id, 'gambira_category_id' => $cat->id, 'deal' => 'sale', 'title' => $title, 'description' => 'd',
                'price_cents' => 5000, 'municipality_id' => $city, 'status' => $st]);
        }

        $url = '/api/v1/internal/whatsapp/customer';
        config(['onibus.whatsapp_crm.internal_token' => str_repeat('a', 64)]);
        $this->postJson($url, ['phone' => '556198887777'])->assertUnauthorized();
        $h = ['Authorization' => 'Bearer '.str_repeat('a', 64)];
        $r = $this->postJson($url, ['phone' => '556198887777'], $h)->assertOk()
            ->assertJsonCount(1, 'data.accounts')->assertJsonPath('data.accounts.0.first_name', 'Maria')
            ->assertJsonPath('data.campaigns.0.name', 'Campanha de Natal')->assertJsonPath('data.campaigns.0.status_label', 'No ar')
            ->assertJsonCount(2, 'data.listings')->assertJsonPath('data.listings.0.url', null);
        $this->assertStringContainsString('/anuncio/x-', $r->json('data.listings.1.url'));
        $this->assertEqualsCanonicalizing(['PED-AAAA1111', 'PED-CCCC3333', 'PED-DDDD4444'], array_column($r->json('data.orders'), 'code'));
        foreach (['Sobrenome', 'maria@', '123456', '99888', '52998224725'] as $private) {
            $this->assertStringNotContainsString($private, $r->getContent());
        }
        $this->postJson($url, ['phone' => '5561911112222'], $h)->assertOk()->assertExactJson(['data' => ['accounts' => [], 'orders' => [], 'campaigns' => [], 'listings' => []]]);
        $this->postJson($url, ['phone' => 'abc'], $h)->assertStatus(422);
        config(['onibus.whatsapp_crm.internal_token' => '']);
        $this->postJson($url, ['phone' => '556198887777'], $h)->assertNotFound();
    }

    public function test_phone_comparison(): void
    {
        $this->assertTrue(WhatsappCrmController::samePhone('(61) 99888-7777', '556198887777'));
        $this->assertTrue(WhatsappCrmController::samePhone('+55 61 9 9888-7777', '5561998887777'));
        $this->assertFalse(WhatsappCrmController::samePhone('(62) 99888-7777', '556198887777')); // outro DDD
        $this->assertFalse(WhatsappCrmController::samePhone(null, '556198887777'));
        $this->assertFalse(WhatsappCrmController::samePhone('123', '123'));
    }
}
