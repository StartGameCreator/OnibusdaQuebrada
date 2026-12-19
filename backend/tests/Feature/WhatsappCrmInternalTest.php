<?php

namespace Tests\Feature;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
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

    public function test_phone_comparison(): void
    {
        $this->assertTrue(WhatsappCrmController::samePhone('(61) 99888-7777', '556198887777'));
        $this->assertTrue(WhatsappCrmController::samePhone('+55 61 9 9888-7777', '5561998887777'));
        $this->assertFalse(WhatsappCrmController::samePhone('(62) 99888-7777', '556198887777')); // outro DDD
        $this->assertFalse(WhatsappCrmController::samePhone(null, '556198887777'));
        $this->assertFalse(WhatsappCrmController::samePhone('123', '123'));
    }
}
