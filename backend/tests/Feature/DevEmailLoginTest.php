<?php

namespace Tests\Feature;

use App\Domains\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_disabled_for_requests_from_other_machines(): void
    {
        $this->asLocal();

        $this->withServerVariables(['REMOTE_ADDR' => '192.168.0.20'])->get('/api/v1/auth/dev-email')->assertNotFound();
        $this->withServerVariables(['REMOTE_ADDR' => '192.168.0.20'])->post('/api/v1/auth/dev-email', ['email' => 'x@example.com'])->assertNotFound();
    }
}
