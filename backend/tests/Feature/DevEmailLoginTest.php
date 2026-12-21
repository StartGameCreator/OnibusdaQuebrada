<?php

namespace Tests\Feature;

use App\Domains\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DevEmailLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        config(['services.google.client_id' => null, 'onibus.marceneiro_frontend_url' => 'http://127.0.0.1:5185']);
    }

    private function asLocal(): void
    {
        $this->app->detectEnvironment(fn () => 'local');
    }

    public function test_local_without_google_redirects_to_email_form(): void
    {
        $this->asLocal();

        $this->get('/api/v1/auth/google/redirect?app=marceneiro')
            ->assertRedirect(route('api.v1.auth.dev-email.show', ['app' => 'marceneiro']));
        $this->get('/api/v1/auth/dev-email?app=marceneiro')
            ->assertOk()->assertSee('MODO DESENVOLVIMENTO')->assertSee('value="marceneiro"', false);
    }

    public function test_email_login_creates_passenger_and_returns_single_use_code(): void
    {
        $this->asLocal();

        $res = $this->post('/api/v1/auth/dev-email', ['email' => 'Joana@Example.com', 'app' => 'marceneiro']);
        $res->assertRedirect();
        $this->assertStringStartsWith('http://127.0.0.1:5185/auth/retorno?code=', $res->headers->get('Location'));

        $user = User::where('email', 'joana@example.com')->firstOrFail();
        $this->assertSame(['passenger'], $user->roles()->pluck('slug')->all());
        $this->assertNull($user->google_id);

        parse_str((string) parse_url($res->headers->get('Location'), PHP_URL_QUERY), $q);
        $this->postJson('/api/v1/auth/exchange', ['code' => $q['code'], 'device_name' => 'Teste'])->assertOk()->assertJsonStructure(['token']);
    }

    public function test_existing_account_is_reused_and_unknown_app_falls_back(): void
    {
        $this->asLocal();
        $user = User::factory()->create(['email' => 'ana@example.com']);
        config(['onibus.frontend_url' => 'http://127.0.0.1:5173']);

        $res = $this->post('/api/v1/auth/dev-email', ['email' => 'ana@example.com', 'app' => 'https://evil.example']);
        $this->assertStringStartsWith('http://127.0.0.1:5173/auth/retorno?code=', $res->headers->get('Location'));
        $this->assertSame(1, User::where('email', 'ana@example.com')->count());
        $this->assertSame($user->id, User::where('email', 'ana@example.com')->value('id'));
    }

    public function test_invalid_email_goes_back_to_form(): void
    {
        $this->asLocal();

        $this->post('/api/v1/auth/dev-email', ['email' => 'nao-e-email', 'app' => 'hub'])
            ->assertRedirect(route('api.v1.auth.dev-email.show', ['app' => 'hub', 'erro' => 1]));
    }

    public function test_disabled_outside_local_environment(): void
    {
        // ambiente de testes (como produção) não é "local"
        $this->get('/api/v1/auth/dev-email')->assertNotFound();
        $this->post('/api/v1/auth/dev-email', ['email' => 'x@example.com'])->assertNotFound();
        $this->get('/api/v1/auth/google/redirect')->assertStatus(503)->assertJsonPath('error', 'google_not_configured');
        $this->assertSame(0, User::where('email', 'x@example.com')->count());
    }

    public function test_disabled_when_google_is_configured(): void
    {
        $this->asLocal();
        config(['services.google.client_id' => 'abc.apps.googleusercontent.com']);

        $this->get('/api/v1/auth/dev-email')->assertNotFound();
        $this->post('/api/v1/auth/dev-email', ['email' => 'x@example.com'])->assertNotFound();
    }

    private function makeTestAccount(): User
    {
        config(['services.test_login.emails' => ' Teste@Example.com , outra@example.com']);
        $user = User::factory()->create(['email' => 'teste@example.com']);
        $user->forceFill(['password' => 'senha-forte-123'])->save();

        return $user;
    }

    public function test_test_mode_shows_password_form_and_logs_in_with_right_password(): void
    {
        $user = $this->makeTestAccount();

        $this->get('/api/v1/auth/google/redirect?app=hub')
            ->assertRedirect(route('api.v1.auth.dev-email.show', ['app' => 'hub']));
        $this->get('/api/v1/auth/dev-email?app=hub')
            ->assertOk()->assertSee('ACESSO DE TESTE')->assertSee('type="password"', false);

        $res = $this->post('/api/v1/auth/dev-email', ['email' => 'TESTE@example.com', 'password' => 'senha-forte-123', 'app' => 'hub']);
        $this->assertStringContainsString('/auth/retorno?code=', (string) $res->headers->get('Location'));
        parse_str((string) parse_url($res->headers->get('Location'), PHP_URL_QUERY), $q);
        $this->postJson('/api/v1/auth/exchange', ['code' => $q['code'], 'device_name' => 'Teste'])->assertOk()->assertJsonStructure(['token']);
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_test_mode_rejects_wrong_password_unlisted_email_and_never_creates_accounts(): void
    {
        $this->makeTestAccount();
        User::factory()->create(['email' => 'fora@example.com'])->forceFill(['password' => 'senha-forte-123'])->save();
        $erro = route('api.v1.auth.dev-email.show', ['app' => 'hub', 'erro' => 'senha']);

        $this->post('/api/v1/auth/dev-email', ['email' => 'teste@example.com', 'password' => 'errada', 'app' => 'hub'])->assertRedirect($erro);
        $this->post('/api/v1/auth/dev-email', ['email' => 'teste@example.com', 'app' => 'hub'])->assertRedirect($erro);
        $this->post('/api/v1/auth/dev-email', ['email' => 'fora@example.com', 'password' => 'senha-forte-123', 'app' => 'hub'])->assertRedirect($erro);
        $this->post('/api/v1/auth/dev-email', ['email' => 'outra@example.com', 'password' => 'qualquer', 'app' => 'hub'])->assertRedirect($erro);
        $this->assertSame(0, User::where('email', 'outra@example.com')->count());
    }

    public function test_test_mode_is_rate_limited(): void
    {
        $this->makeTestAccount();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/api/v1/auth/dev-email', ['email' => 'teste@example.com', 'password' => 'errada'])->assertRedirect();
        }
        $this->post('/api/v1/auth/dev-email', ['email' => 'teste@example.com', 'password' => 'senha-forte-123'])->assertStatus(429);
    }

    public function test_test_mode_turns_off_when_google_is_configured(): void
    {
        $this->makeTestAccount();
        config(['services.google.client_id' => 'abc.apps.googleusercontent.com']);

        $this->get('/api/v1/auth/dev-email')->assertNotFound();
        $this->post('/api/v1/auth/dev-email', ['email' => 'teste@example.com', 'password' => 'senha-forte-123'])->assertNotFound();
    }

    public function test_password_command_only_for_listed_existing_accounts(): void
    {
        $user = $this->makeTestAccount();
        User::factory()->create(['email' => 'fora@example.com']);

        $this->artisan('auth:test-login-password', ['email' => 'fora@example.com'])->assertFailed();
        $this->artisan('auth:test-login-password', ['email' => 'ninguem@example.com'])->assertFailed();
        $this->artisan('auth:test-login-password', ['email' => 'teste@example.com'])
            ->expectsQuestion('Nova senha (mínimo 10 caracteres)', 'outra-senha-456')
            ->expectsQuestion('Repita a senha', 'outra-senha-456')
            ->assertSuccessful();
        $this->assertTrue(Hash::check('outra-senha-456', $user->fresh()->password));

        $this->artisan('auth:test-login-password', ['email' => 'teste@example.com', '--remove' => true])->assertSuccessful();
        $this->assertNull($user->fresh()->password);
    }

    public function test_disabled_for_requests_from_other_machines(): void
    {
        $this->asLocal();

        $this->withServerVariables(['REMOTE_ADDR' => '192.168.0.20'])->get('/api/v1/auth/dev-email')->assertNotFound();
        $this->withServerVariables(['REMOTE_ADDR' => '192.168.0.20'])->post('/api/v1/auth/dev-email', ['email' => 'x@example.com'])->assertNotFound();
    }
}
