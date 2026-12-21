<?php

namespace Tests\Feature;

use App\Domains\Administration\Models\AuditLog;
use App\Domains\Administration\Models\IntegrationSetting;
use App\Domains\Administration\Services\IntegrationSettings;
use App\Domains\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GoogleSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const CLIENT_ID = '1234567890-abcdefghijklmnop.apps.googleusercontent.com';

    private const SECRET = 'GOCSPX-segredoDoClienteXYZ9';

    private const SERVER_KEY = 'AIzaSyServidor_0000000000000000000wxyz';

    private const BROWSER_KEY = 'AIzaSyNavegador_000000000000000000abcd';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        config(['services.google.client_id' => null, 'services.google.client_secret' => null, 'services.google_maps.server_key' => null, 'services.google_maps.browser_key' => null]);
    }

    private function superadmin(): User
    {
        $u = User::factory()->withRole('super_admin')->create();
        Sanctum::actingAs($u);

        return $u;
    }

    public function test_only_superadmin_sees_or_changes_the_keys(): void
    {
        Sanctum::actingAs(User::factory()->withRole('moderator')->create());
        $this->getJson('/api/v1/admin/google')->assertForbidden();
        $this->putJson('/api/v1/admin/google', ['values' => ['google_client_id' => self::CLIENT_ID]])->assertForbidden();
        $this->assertSame(0, IntegrationSetting::count());
    }

    public function test_saves_encrypted_never_returns_secrets_and_applies_to_config(): void
    {
        $this->superadmin();
        $res = $this->putJson('/api/v1/admin/google', ['values' => [
            'google_client_id' => self::CLIENT_ID, 'google_client_secret' => self::SECRET,
            'google_maps_server_key' => self::SERVER_KEY, 'google_maps_browser_key' => self::BROWSER_KEY,
        ]])->assertOk();

        $body = $res->getContent();
        $this->assertStringNotContainsString(self::SECRET, $body);
        $this->assertStringNotContainsString(self::SERVER_KEY, $body);
        $keys = collect($res->json('data.keys'))->keyBy('key');
        $this->assertSame('••••XYZ9', $keys['google_client_secret']['hint']);
        $this->assertNull($keys['google_client_secret']['value']);
        $this->assertSame(self::CLIENT_ID, $keys['google_client_id']['value']);
        $this->assertSame('panel', $keys['google_maps_server_key']['source']);
        $this->assertStringEndsWith('/api/v1/auth/google/callback', $res->json('data.redirect_uri'));
        $this->assertFalse($res->json('data.test_login_active'));

        // No banco, só criptografado
        $raw = DB::table('integration_settings')->pluck('value')->implode('|');
        $this->assertStringNotContainsString(self::SECRET, $raw);
        $this->assertStringNotContainsString(self::SERVER_KEY, $raw);

        // Vale para o código que já lê o config() e para o mapa do motorista-web
        $this->assertSame(self::SERVER_KEY, config('services.google_maps.server_key'));
        $this->assertSame(self::SECRET, config('services.google.client_secret'));
        $this->getJson('/api/v1/motorista/catalog')->assertOk()
            ->assertJsonPath('data.maps_browser_key', self::BROWSER_KEY)->assertJsonPath('data.google', true)
            ->assertDontSee(self::SERVER_KEY);

        $audit = AuditLog::where('action', 'integrations.google.updated')->firstOrFail();
        $this->assertStringNotContainsString(self::SECRET, json_encode($audit->context));
    }

    public function test_blank_keeps_saved_value_and_clear_falls_back_to_env(): void
    {
        $this->superadmin();
        $this->putJson('/api/v1/admin/google', ['values' => ['google_client_secret' => self::SECRET]])->assertOk();
        $this->putJson('/api/v1/admin/google', ['values' => ['google_client_secret' => '']])->assertOk();
        $this->assertSame(self::SECRET, config('services.google.client_secret'));

        $this->putJson('/api/v1/admin/google', ['clear' => ['google_client_secret']])->assertOk();
        $this->assertSame(0, IntegrationSetting::count());
        $this->assertEmpty(config('services.google.client_secret')); // volta ao .env (vazio aqui)
    }

    public function test_rejects_malformed_keys(): void
    {
        $this->superadmin();
        $this->putJson('/api/v1/admin/google', ['values' => ['google_client_id' => 'qualquer coisa']])->assertUnprocessable()->assertJsonValidationErrors('values.google_client_id');
        $this->putJson('/api/v1/admin/google', ['values' => ['google_maps_server_key' => 'curta']])->assertUnprocessable();
        $this->putJson('/api/v1/admin/google', ['values' => ['outra_chave' => 'x']])->assertUnprocessable();
        $this->putJson('/api/v1/admin/google', ['clear' => ['app_key']])->assertUnprocessable();
    }

    public function test_client_id_from_panel_leaves_password_login_only_for_superadmin(): void
    {
        config(['services.test_login.emails' => 'teste@example.com']);
        $this->get('/api/v1/auth/google/redirect')->assertRedirect(); // acesso de teste ligado

        $this->superadmin();
        $this->putJson('/api/v1/admin/google', ['values' => ['google_client_id' => self::CLIENT_ID, 'google_client_secret' => self::SECRET]])->assertOk();

        // Novo boot (outra requisição): o valor vem do banco, não do .env
        config(['services.google.client_id' => null]);
        IntegrationSettings::apply();
        $this->assertSame(self::CLIENT_ID, config('services.google.client_id'));
        $this->get('/api/v1/auth/dev-email')->assertOk()->assertSee('só para a conta superadmin');
    }
}
