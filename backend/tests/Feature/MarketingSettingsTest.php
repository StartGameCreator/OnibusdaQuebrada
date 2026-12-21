<?php

namespace Tests\Feature;

use App\Domains\Administration\Models\AuditLog;
use App\Domains\Administration\Models\IntegrationSetting;
use App\Domains\Identity\Models\User;
use App\Domains\Marketing\Support\MarketingCatalog;
use App\Integrations\Marketing\ServerEventsClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MarketingSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const CAPI = 'EAAGm0PX4ZCpsBAFakeTokenParaTesteSomenteLetrasENumeros0123456789XYZW';

    private const TIKTOK_TOKEN = 'tiktokTokenDeTeste0123456789abcd';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        foreach (array_keys(config('marketing')) as $k) {
            if ($k !== 'meta_graph_version') {
                config(["marketing.$k" => null]);
            }
        }
        config(['marketing.paused' => '0', 'services.adsense.client_id' => null]);
    }

    private function superadmin(): User
    {
        $u = User::factory()->withRole('super_admin')->create();
        Sanctum::actingAs($u);

        return $u;
    }

    public function test_only_superadmin_sees_or_changes_marketing(): void
    {
        Sanctum::actingAs(User::factory()->withRole('moderator')->create());
        $this->getJson('/api/v1/admin/marketing')->assertForbidden();
        $this->putJson('/api/v1/admin/marketing', ['values' => ['mkt_ga4_id' => 'G-ABC1234']])->assertForbidden();
        $this->postJson('/api/v1/admin/marketing/test/meta')->assertForbidden();
        $this->assertSame(0, IntegrationSetting::count());
    }

    public function test_saves_ids_and_tokens_without_leaking_tokens(): void
    {
        $this->superadmin();
        $res = $this->putJson('/api/v1/admin/marketing', ['values' => [
            'mkt_ga4_id' => 'G-ABC1234XYZ', 'mkt_meta_pixel_id' => '123456789012345', 'mkt_meta_capi_token' => self::CAPI,
            'mkt_tiktok_pixel_id' => 'CABCDEFGHIJ1234567', 'mkt_tiktok_token' => self::TIKTOK_TOKEN, 'mkt_clarity_id' => 'abc123defg',
            'mkt_adsense_client' => 'ca-pub-1234567890123456',
        ]])->assertOk();

        $body = $res->getContent();
        $this->assertStringNotContainsString(self::CAPI, $body);
        $this->assertStringNotContainsString(self::TIKTOK_TOKEN, $body);
        $fields = collect($res->json('data.providers'))->flatMap(fn ($p) => $p['fields'])->keyBy('key');
        $this->assertSame('G-ABC1234XYZ', $fields['mkt_ga4_id']['value']);
        $this->assertNull($fields['mkt_meta_capi_token']['value']);
        $this->assertSame('••••'.substr(self::CAPI, -4), $fields['mkt_meta_capi_token']['hint']);
        $this->assertSame('panel', $fields['mkt_tiktok_token']['source']);
        $this->assertCount(5, $res->json('data.providers'));

        $raw = DB::table('integration_settings')->pluck('value')->implode('|');
        $this->assertStringNotContainsString(self::CAPI, $raw);
        // AdSense salvo no painel vale para o /config (banner de consentimento e AdSlot)
        $this->getJson('/api/v1/config')->assertJsonPath('adsense_client_id', 'ca-pub-1234567890123456');

        $audit = AuditLog::where('action', 'integrations.marketing.updated')->firstOrFail();
        $this->assertStringNotContainsString(self::CAPI, json_encode($audit->context));
        // A tela do Google não mostra nem aceita as chaves de marketing
        $this->assertNotContains('mkt_ga4_id', collect($this->getJson('/api/v1/admin/google')->json('data.keys'))->pluck('key'));
        $this->putJson('/api/v1/admin/google', ['values' => ['mkt_ga4_id' => 'G-ABC1234XYZ']])->assertUnprocessable();
    }

    public function test_public_tags_only_carry_public_ids_split_by_consent(): void
    {
        $this->superadmin();
        $this->putJson('/api/v1/admin/marketing', ['values' => [
            'mkt_ga4_id' => 'G-ABC1234XYZ', 'mkt_clarity_id' => 'abc123defg', 'mkt_meta_pixel_id' => '123456789012345',
            'mkt_meta_capi_token' => self::CAPI, 'mkt_ga4_api_secret' => 'segredoGa4_123456', 'mkt_tiktok_test_code' => 'TEST12345',
        ]])->assertOk();

        $res = $this->getJson('/api/v1/marketing/tags/noticias')->assertOk()
            ->assertJsonPath('data.active', true)
            ->assertJsonPath('data.analytics.ga4', 'G-ABC1234XYZ')
            ->assertJsonPath('data.analytics.clarity', 'abc123defg')
            ->assertJsonPath('data.marketing.meta_pixel', '123456789012345');
        $this->assertStringNotContainsString(self::CAPI, $res->getContent());
        $this->assertStringNotContainsString('segredoGa4', $res->getContent());
        $this->assertStringNotContainsString('TEST12345', $res->getContent());
        $this->getJson('/api/v1/marketing/tags/inexistente')->assertNotFound();
    }

    public function test_sites_selection_and_pause(): void
    {
        $this->superadmin();
        $this->putJson('/api/v1/admin/marketing', ['values' => ['mkt_ga4_id' => 'G-ABC1234XYZ'], 'sites' => ['noticias', 'radio']])->assertOk()
            ->assertJsonPath('data.sites.0.key', 'hub')->assertJsonPath('data.sites.0.enabled', false);
        $this->getJson('/api/v1/marketing/tags/radio')->assertJsonPath('data.active', true);
        $this->getJson('/api/v1/marketing/tags/onibus')->assertJsonPath('data.active', false)->assertJsonMissingPath('data.analytics.ga4');

        $this->putJson('/api/v1/admin/marketing', ['paused' => true])->assertOk()->assertJsonPath('data.paused', true);
        $this->getJson('/api/v1/marketing/tags/radio')->assertJsonPath('data.active', false);

        $this->putJson('/api/v1/admin/marketing', ['paused' => false, 'sites' => array_keys(MarketingCatalog::SITES)])->assertOk();
        $this->assertNull(IntegrationSetting::where('key', 'mkt_sites')->first()); // todos = padrão
        $this->getJson('/api/v1/marketing/tags/onibus')->assertJsonPath('data.active', true);

        $this->putJson('/api/v1/admin/marketing', ['sites' => []])->assertUnprocessable();
        $this->putJson('/api/v1/admin/marketing', ['sites' => ['lojas']])->assertUnprocessable(); // Lojas da Quebrada é outro projeto
    }

    public function test_rejects_malformed_values(): void
    {
        $this->superadmin();
        $this->putJson('/api/v1/admin/marketing', ['values' => ['mkt_ga4_id' => 'UA-12345-1']])->assertUnprocessable()->assertJsonValidationErrors('values.mkt_ga4_id');
        $this->putJson('/api/v1/admin/marketing', ['values' => ['mkt_meta_pixel_id' => '<script>']])->assertUnprocessable();
        $this->putJson('/api/v1/admin/marketing', ['values' => ['mkt_google_verification_file' => '../../.env']])->assertUnprocessable();
        $this->putJson('/api/v1/admin/marketing', ['values' => ['google_client_secret' => 'x']])->assertUnprocessable();
        $this->putJson('/api/v1/admin/marketing', ['values' => ['mkt_sites' => 'noticias']])->assertUnprocessable(); // só por "sites"
    }

    public function test_verification_files_for_search_console_and_bing(): void
    {
        $this->get('/api/v1/marketing/verification/google0123456789abcdef.html')->assertNotFound();
        $this->superadmin();
        $this->putJson('/api/v1/admin/marketing', ['values' => [
            'mkt_google_verification_file' => 'google0123456789abcdef.html', 'mkt_bing_site_auth' => '0123456789abcdef0123456789abcdef',
        ]])->assertOk()->assertJsonPath('data.verification_urls', ['/google0123456789abcdef.html', '/BingSiteAuth.xml']);

        $this->get('/api/v1/marketing/verification/google0123456789abcdef.html')->assertOk()
            ->assertSee('google-site-verification: google0123456789abcdef.html');
        $this->get('/api/v1/marketing/verification/googleffffffffffffffff.html')->assertNotFound();
        $this->get('/api/v1/marketing/verification/BingSiteAuth.xml')->assertOk()->assertSee('<user>0123456789ABCDEF0123456789ABCDEF</user>', false);
    }

    public function test_connection_test_sends_only_a_test_event_without_personal_data(): void
    {
        $this->superadmin();
        $this->postJson('/api/v1/admin/marketing/test/meta')->assertOk()->assertJsonPath('data.ok', false); // nada configurado
        $this->putJson('/api/v1/admin/marketing', ['values' => [
            'mkt_meta_pixel_id' => '123456789012345', 'mkt_meta_capi_token' => self::CAPI, 'mkt_meta_test_code' => 'TEST4242',
            'mkt_tiktok_pixel_id' => 'CABCDEFGHIJ1234567', 'mkt_tiktok_token' => self::TIKTOK_TOKEN, 'mkt_tiktok_test_code' => 'TEST777',
        ]])->assertOk();

        Http::fake([
            'graph.facebook.com/*' => Http::response(['events_received' => 1]),
            'business-api.tiktok.com/*' => Http::response(['code' => 0, 'message' => 'OK']),
        ]);
        $this->postJson('/api/v1/admin/marketing/test/meta')->assertOk()->assertJsonPath('data.ok', true);
        $this->postJson('/api/v1/admin/marketing/test/tiktok')->assertOk()->assertJsonPath('data.ok', true);
        $this->postJson('/api/v1/admin/marketing/test/microsoft')->assertNotFound();

        Http::assertSent(fn ($req) => str_contains($req->url(), '/123456789012345/events') && $req['test_event_code'] === 'TEST4242'
            && $req['data'][0]['user_data'] === ['external_id' => [hash('sha256', 'teste-painel-daquebrada')]]);
        Http::assertSent(fn ($req) => $req->hasHeader('Access-Token', self::TIKTOK_TOKEN) && $req['test_event_code'] === 'TEST777' && $req['event_source_id'] === 'CABCDEFGHIJ1234567');
        $this->assertSame(3, AuditLog::where('action', 'integrations.marketing.tested')->count());
        $this->assertInstanceOf(ServerEventsClient::class, app(ServerEventsClient::class));
    }
}
