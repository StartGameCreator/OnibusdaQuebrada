<?php

namespace Tests\Feature;

use App\Domains\Identity\Models\User;
use App\Http\Controllers\Api\V1\Auth\GoogleAuthController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** ADR-087: login central do daquebrada.app.br. Rodar no servidor: php artisan test --filter=HubLogin */
class HubLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_handoff_logs_into_another_site_once(): void
    {
        $this->seedBase();
        config(['onibus.news_frontend_url' => 'https://noticias.daquebrada.app.br/']);
        $this->postJson('/api/v1/auth/handoff', ['app' => 'noticias'])->assertUnauthorized();

        $u = User::factory()->create();
        $hub = $u->createToken('Daquebrada')->plainTextToken;
        $h = ['Authorization' => "Bearer {$hub}"];
        $this->postJson('/api/v1/auth/handoff', ['app' => 'https://golpe.example'], $h)->assertStatus(422); // só a lista fechada
        $this->postJson('/api/v1/auth/handoff', ['app' => 'motorista_app'], $h)->assertStatus(422);
        $this->postJson('/api/v1/auth/handoff', ['app' => 'hub'], $h)->assertStatus(422);

        $url = $this->postJson('/api/v1/auth/handoff', ['app' => 'noticias'], $h)->assertOk()->json('url');
        $this->assertStringStartsWith('https://noticias.daquebrada.app.br/auth/retorno?code=', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        $token = $this->postJson('/api/v1/auth/exchange', ['code' => $q['code'], 'device_name' => 'Notícias'])->assertOk()->json('token');
        $this->assertNotEmpty($token);
        $this->postJson('/api/v1/auth/exchange', ['code' => $q['code'], 'device_name' => 'Notícias'])->assertStatus(422); // uso único
        $this->assertDatabaseHas('audit_logs', ['action' => 'identity.handoff']);
    }

    public function test_handoff_can_open_the_control_panel_only_on_onibus(): void
    {
        $this->seedBase();
        config(['onibus.frontend_url' => 'https://onibus.daquebrada.app.br']);
        $h = ['Authorization' => 'Bearer '.User::factory()->create()->createToken('Rádio')->plainTextToken];
        $url = $this->postJson('/api/v1/auth/handoff', ['app' => 'onibus', 'to' => 'painel'], $h)->assertOk()->json('url');
        $this->assertMatchesRegularExpression('#^https://onibus\.daquebrada\.app\.br/auth/retorno\?code=[^&]+&ir=painel$#', $url);
        $this->postJson('/api/v1/auth/handoff', ['app' => 'onibus', 'to' => 'https://golpe.example'], $h)->assertStatus(422);
        $this->postJson('/api/v1/auth/handoff', ['app' => 'noticias', 'to' => 'painel'], $h)->assertStatus(422);
        $this->assertStringNotContainsString('&ir=', $this->postJson('/api/v1/auth/handoff', ['app' => 'onibus'], $h)->assertOk()->json('url'));
    }

    public function test_logout_all_ends_every_session(): void
    {
        $this->seedBase();
        $u = User::factory()->create();
        $a = $u->createToken('Daquebrada')->plainTextToken;
        $u->createToken('Notícias');
        $u->createToken('Marceneiros');
        $this->postJson('/api/v1/auth/logout-all', [], ['Authorization' => "Bearer {$a}"])->assertNoContent();
        $this->assertSame(0, $u->tokens()->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'identity.logout_all']);
    }

    public function test_login_destinations_are_a_closed_list(): void
    {
        config(['onibus.hub_frontend_url' => 'https://daquebrada.app.br', 'onibus.frontend_url' => 'https://onibus.daquebrada.app.br']);
        $this->assertSame('https://daquebrada.app.br', GoogleAuthController::front('hub'));
        $this->assertSame('https://onibus.daquebrada.app.br', GoogleAuthController::front('qualquer-coisa'));
    }
}
