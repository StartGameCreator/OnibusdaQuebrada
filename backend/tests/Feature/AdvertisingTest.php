<?php

namespace Tests\Feature;

use App\Domains\Advertising\Models\AdvertisingPlacement;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use Database\Seeders\AdvertisingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Fase 4 — anunciante, plano, campanha, pagamento (sandbox), revisão, veiculação e métricas. */
class AdvertisingTest extends TestCase
{
    use RefreshDatabase;

    private User $commercial;

    private int $brasilia;

    private int $gama;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->seed(AdvertisingSeeder::class);
        $this->commercial = User::factory()->withRole('commercial_manager')->create();
        $this->brasilia = Municipality::where('slug', 'brasilia-df')->value('id');
        $this->gama = Municipality::where('slug', 'luziania-go')->value('id');
    }

    private function plan(): int
    {
        Sanctum::actingAs($this->commercial);

        return $this->postJson('/api/v1/admin/commercial/plans', [
            'name' => 'Prata', 'tier' => 'silver', 'price_cents' => 4990, 'duration_days' => 30,
            'max_regions' => 2, 'priority' => 2, 'placements' => ['home_banner', 'offers'],
        ])->assertCreated()->json('data.id');
    }

    /** Fluxo completo até a campanha ficar ativa; retorna [anunciante(user), campanha id]. */
    private function activeCampaign(?array $regions = null): array
    {
        $planId = $this->plan();
        $owner = User::factory()->withRole('passenger')->create();

        Sanctum::actingAs($owner);
        $advId = $this->putJson('/api/v1/advertiser/profile', [
            'business_name' => 'Mercadinho da Quebrada', 'document' => '11.222.333/0001-81', 'category' => 'supermercado', 'municipality_id' => $this->brasilia,
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($this->commercial);
        $this->patchJson("/api/v1/admin/commercial/advertisers/{$advId}", ['status' => 'approved'])->assertOk();

        Sanctum::actingAs($owner->fresh());
        $campaign = $this->postJson('/api/v1/advertiser/campaigns', [
            'advertising_plan_id' => $planId, 'name' => 'Promoção de dezembro', 'starts_on' => now()->toDateString(),
            'municipality_ids' => $regions, 'placements' => ['home_banner', 'offers'],
        ])->assertCreated()->assertJsonPath('data.status', 'draft')->json('data.id');

        $this->postJson("/api/v1/advertiser/campaigns/{$campaign}/checkout", ['method' => 'pix'])->assertStatus(422); // sem peças
        $this->postJson("/api/v1/advertiser/campaigns/{$campaign}/creatives", ['format' => 'banner', 'title' => 'Arroz 5 kg em oferta', 'link_url' => 'https://mercadinho.exemplo/ofertas'])->assertCreated();
        $this->postJson("/api/v1/advertiser/campaigns/{$campaign}/creatives", ['format' => 'coupon', 'title' => '10% na feira', 'coupon_code' => 'QUEBRADA10'])->assertCreated();

        $payment = $this->postJson("/api/v1/advertiser/campaigns/{$campaign}/checkout", ['method' => 'pix'])
            ->assertCreated()->assertJsonPath('data.provider', 'sandbox')->assertJsonPath('data.amount_cents', 4990)->json('data');
        $this->assertStringStartsWith('TESTE-PIX', $payment['pix_copy_paste']);

        Sanctum::actingAs($this->commercial);
        $this->postJson("/api/v1/admin/commercial/payments/{$payment['id']}/simulate")->assertOk();
        $this->patchJson("/api/v1/admin/commercial/campaigns/{$campaign}", ['decision' => 'approve'])->assertOk()->assertJsonPath('data.status', 'active');
        app('auth')->forgetGuards();

        return [$owner, $campaign];
    }

    public function test_full_campaign_flow_serving_and_metrics(): void
    {
        [$owner, $campaign] = $this->activeCampaign();

        $ad = $this->getJson("/api/v1/ads?placement=home_banner&municipality_id={$this->brasilia}")->assertOk()
            ->assertJsonPath('data.type', 'own')->assertJsonPath('data.label', 'Patrocinado')->json('data');
        $this->postJson("/api/v1/ads/{$ad['creative_id']}/impression", ['placement' => 'home_banner'])->assertOk();
        $this->postJson("/api/v1/ads/{$ad['creative_id']}/impression", ['placement' => 'home_banner'])->assertOk();
        $this->get($ad['click_url'])->assertRedirect('https://mercadinho.exemplo/ofertas');

        $this->getJson('/api/v1/ads/list?placement=offers')->assertJsonPath('data.0.coupon_code', 'QUEBRADA10');

        Sanctum::actingAs($owner);
        $this->getJson("/api/v1/advertiser/campaigns/{$campaign}/report")
            ->assertJsonPath('totals.impressions', 2)->assertJsonPath('totals.clicks', 1)->assertJsonPath('totals.ctr', 50);
        $this->getJson('/api/v1/advertiser/invoices')->assertJsonPath('data.0.status', 'paid');

        Sanctum::actingAs($this->commercial);
        $this->getJson('/api/v1/admin/commercial/summary')->assertJsonPath('data.revenue_month_cents', 4990)->assertJsonPath('data.campaigns_active', 1);
    }

    public function test_regional_targeting(): void
    {
        $this->activeCampaign([$this->brasilia]);
        $this->getJson("/api/v1/ads?placement=home_banner&municipality_id={$this->brasilia}")->assertJsonPath('data.type', 'own');
        $this->getJson("/api/v1/ads?placement=home_banner&municipality_id={$this->gama}")->assertJsonPath('data', null);
    }

    public function test_adsense_fallback_only_when_configured(): void
    {
        $this->getJson('/api/v1/ads?placement=home_banner')->assertJsonPath('data', null);

        config(['services.adsense.client_id' => 'ca-pub-0000000000000000']);
        AdvertisingPlacement::where('key', 'home_banner')->update(['programmatic_enabled' => true, 'adsense_slot_id' => '1234567890']);
        $this->getJson('/api/v1/ads?placement=home_banner')->assertJsonPath('data.type', 'adsense')->assertJsonPath('data.slot', '1234567890');

        AdvertisingPlacement::where('key', 'home_banner')->update(['is_enabled' => false]);
        $this->getJson('/api/v1/ads?placement=home_banner')->assertJsonPath('data', null);
    }

    public function test_only_commercial_manages_plans_and_webhook_requires_token(): void
    {
        Sanctum::actingAs(User::factory()->withRole('passenger')->create());
        $this->postJson('/api/v1/admin/commercial/plans', [])->assertForbidden();

        $this->postJson('/api/v1/payments/webhook', ['event' => 'PAYMENT_CONFIRMED', 'payment' => ['id' => 'x']])->assertStatus(401);
    }

    public function test_unapproved_advertiser_cannot_pay(): void
    {
        $planId = $this->plan();
        Sanctum::actingAs($u = User::factory()->create());
        $this->putJson('/api/v1/advertiser/profile', ['business_name' => 'Loja', 'document' => '12345678901', 'category' => 'roupas'])->assertStatus(422)->assertJsonValidationErrors('document');
        $this->putJson('/api/v1/advertiser/profile', ['business_name' => 'Loja', 'document' => '11.222.333/0001-82', 'category' => 'roupas'])->assertStatus(422);
        $this->putJson('/api/v1/advertiser/profile', ['business_name' => 'Loja', 'document' => '529.982.247-25', 'category' => 'roupas'])->assertCreated();
        config(['onibus.whatsapp_crm.public_number' => '5561999990000']);
        $this->getJson('/api/v1/advertiser/profile')->assertOk()->assertJsonPath('sales_whatsapp', '5561999990000')->assertJsonPath('data.business_name', 'Loja');
        $c = $this->postJson('/api/v1/advertiser/campaigns', ['advertising_plan_id' => $planId, 'name' => 'X', 'starts_on' => now()->toDateString(), 'placements' => ['home_banner']])->json('data.id');
        $this->postJson("/api/v1/advertiser/campaigns/{$c}/creatives", ['format' => 'banner', 'title' => 'Oferta'])->assertCreated();
        $this->postJson("/api/v1/advertiser/campaigns/{$c}/checkout", ['method' => 'boleto'])->assertForbidden()->assertJsonPath('error', 'advertiser_not_approved');
        $this->assertNotNull($u);
    }
}
