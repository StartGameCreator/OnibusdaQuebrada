<?php

namespace Tests\Feature;

use App\Domains\Identity\Models\ConnectLink;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Services\GoogleLoginService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** ADR-090: conta central para a Lojas da Quebrada e a Loja na Rua. */
class ConnectTest extends TestCase
{
    use RefreshDatabase;

    private const VERIFIER = 'verificador-de-teste-com-mais-de-quarenta-e-tres-letras';

    private const STATE = 'estado-aleatorio-123456';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        config([
            'connect.enabled' => true,
            'connect.clients.lojas.secret' => 'segredo-lojas',
            'connect.clients.lojas.redirect_uri' => 'https://lojas.example/api/auth/daquebrada/retorno',
            'connect.clients.lojanarua.secret' => 'segredo-rua',
            'connect.clients.lojanarua.redirect_uri' => 'https://rua.example/retorno',
        ]);
    }

    private function user(array $attrs = []): User
    {
        $u = User::factory()->create();
        $u->forceFill(['email_verified_at' => now(), ...$attrs])->save();
        Sanctum::actingAs($u);

        return $u;
    }

    private function challenge(): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', self::VERIFIER, true)), '+/', '-_'), '=');
    }

    private function authorizeAs(string $client, bool $consent = true)
    {
        return $this->postJson("/api/v1/auth/connect/{$client}/authorize", ['state' => self::STATE, 'code_challenge' => $this->challenge(), 'consent' => $consent]);
    }

    private function code(string $client = 'lojas'): string
    {
        parse_str((string) parse_url($this->authorizeAs($client)->assertOk()->json('url'), PHP_URL_QUERY), $q);
        $this->assertSame(self::STATE, $q['state']);

        return $q['code'];
    }

    private function redeem(string $code, array $over = [], string $client = 'lojas')
    {
        return $this->postJson("/api/v1/auth/connect/{$client}/token", ['client_secret' => 'segredo-lojas', 'code' => $code, 'code_verifier' => self::VERIFIER, ...$over]);
    }

    public function test_is_off_until_enabled_and_configured(): void
    {
        $this->user();
        config(['connect.enabled' => false]);
        $this->getJson('/api/v1/auth/connect/lojas')->assertNotFound();
        $this->authorizeAs('lojas')->assertNotFound();
        $this->redeem(str_repeat('a', 48))->assertNotFound();
        config(['connect.enabled' => true, 'connect.clients.lojas.secret' => null]);
        $this->getJson('/api/v1/auth/connect/lojas')->assertNotFound();
        $this->getJson('/api/v1/auth/connect/outro')->assertNotFound();
    }

    public function test_requires_login(): void
    {
        $this->authorizeAs('lojas')->assertUnauthorized();
    }

    public function test_asks_once_and_sends_only_the_identity(): void
    {
        $u = $this->user();
        $this->getJson('/api/v1/auth/connect/lojas')->assertOk()->assertJson(['name' => 'Lojas da Quebrada', 'consented' => false]);
        $this->authorizeAs('lojas', false)->assertStatus(409);
        $this->assertDatabaseCount('connect_links', 0);

        $url = $this->authorizeAs('lojas')->assertOk()->json('url');
        $this->assertStringStartsWith('https://lojas.example/api/auth/daquebrada/retorno?code=', $url);
        $this->getJson('/api/v1/auth/connect/lojas')->assertJson(['consented' => true]);

        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        $sub = ConnectLink::first()->subject;
        $this->redeem($q['code'])->assertOk()->assertExactJson(['sub' => $sub, 'name' => $u->name, 'email' => $u->email, 'email_verified' => true]);
        $this->redeem($q['code'])->assertStatus(422); // uso único
        $this->authorizeAs('lojas', false)->assertOk(); // já autorizou
        $this->assertDatabaseHas('audit_logs', ['action' => 'identity.connect.login']);
    }

    public function test_code_is_bound_to_system_secret_and_verifier(): void
    {
        $this->user();
        $code = $this->code();
        $this->redeem($code, ['client_secret' => 'errado'])->assertUnauthorized();
        $this->redeem($code)->assertOk(); // segredo errado não queima o código de ninguém
        $this->redeem($this->code(), ['code_verifier' => str_repeat('x', 50)])->assertStatus(422);
        $this->redeem($this->code(), ['client_secret' => 'segredo-rua'], 'lojanarua')->assertStatus(422);
        $code = $this->code();
        $this->travel(61)->seconds();
        $this->redeem($code)->assertStatus(422);
    }

    public function test_each_system_gets_its_own_identifier(): void
    {
        $this->user();
        $this->code('lojas');
        $this->code('lojanarua');
        $this->assertCount(2, ConnectLink::pluck('subject')->unique());
    }

    public function test_academias_uses_its_own_secret_and_address(): void
    {
        config(['connect.clients.academias.secret' => 'segredo-academias', 'connect.clients.academias.redirect_uri' => 'https://academias.example/api/v1/auth/callback']);
        $u = $this->user();
        $this->getJson('/api/v1/auth/connect/academias')->assertOk()->assertJson(['name' => 'Academias da Quebrada', 'consented' => false]);
        $this->assertStringStartsWith('https://academias.example/api/v1/auth/callback?code=', $this->authorizeAs('academias')->json('url'));
        $this->redeem($this->code('academias'), [], 'academias')->assertUnauthorized(); // segredo da Lojas não serve
        $this->redeem($this->code('academias'), ['client_secret' => 'segredo-academias'], 'academias')->assertOk()->assertJson(['email' => $u->email, 'email_verified' => true]);
    }

    public function test_unverified_suspended_or_leaving_accounts_are_refused(): void
    {
        foreach ([['email_verified_at' => null], ['status' => 'suspended'], ['deletion_requested_at' => now()]] as $attrs) {
            $this->user($attrs);
            $this->authorizeAs('lojas')->assertForbidden();
        }
        $u = $this->user();
        $code = $this->code();
        $u->forceFill(['status' => 'suspended'])->save();
        $this->redeem($code)->assertStatus(422);
    }

    public function test_person_can_disconnect_and_keeps_the_same_identifier(): void
    {
        $this->user();
        $code = $this->code();
        $sub = ConnectLink::first()->subject;
        $this->getJson('/api/v1/me/connections')->assertOk()->assertJsonPath('data.0.client', 'lojas');
        $this->deleteJson('/api/v1/me/connections/lojas')->assertNoContent();
        $this->deleteJson('/api/v1/me/connections/lojas')->assertNotFound();
        $this->redeem($code)->assertStatus(422);
        $this->getJson('/api/v1/me/connections')->assertJsonCount(0, 'data');
        $this->authorizeAs('lojas', false)->assertStatus(409);
        $this->code();
        $this->assertSame($sub, ConnectLink::sole()->subject);
    }

    public function test_google_login_confirms_only_the_matching_email(): void
    {
        $google = ['id' => 'g-1', 'email' => 'ana@example.com', 'name' => 'Ana', 'avatar' => null, 'email_verified' => true];
        $u = User::factory()->create(['email' => 'ana@example.com', 'google_id' => null]);
        $u->forceFill(['email_verified_at' => null])->save();
        $this->assertNotNull(app(GoogleLoginService::class)->resolveUser($google)->email_verified_at);

        $b = User::factory()->create(['email' => 'outro@example.com', 'google_id' => 'g-2']);
        $b->forceFill(['email_verified_at' => null])->save();
        $this->assertNull(app(GoogleLoginService::class)->resolveUser([...$google, 'id' => 'g-2', 'email' => 'novo@example.com'])->email_verified_at);
    }
}
