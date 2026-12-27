<?php

namespace Tests\Feature;

use App\Domains\Identity\Models\User;
use App\Domains\Identity\Services\GoogleLoginService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthExchangeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    public function test_new_google_user_becomes_passenger_only(): void
    {
        $user = app(GoogleLoginService::class)->resolveUser([
            'id' => 'g-123', 'email' => 'maria@example.com', 'name' => 'Maria', 'avatar' => null, 'email_verified' => true,
        ]);

        $this->assertSame(['passenger'], $user->roles()->pluck('slug')->all());
        $this->assertSame([], $user->approvedCompanyIds(), 'Login Google não comprova vínculo profissional');
    }

    public function test_google_photo_too_long_does_not_block_signup(): void
    {
        $user = app(GoogleLoginService::class)->resolveUser([
            'id' => 'g-456', 'email' => 'joao@example.com', 'name' => 'João', 'avatar' => 'https://lh3.googleusercontent.com/'.str_repeat('a', 600), 'email_verified' => true,
        ]);

        $this->assertNull($user->avatar_url);
        $this->assertSame('https://x.test/f.jpg', GoogleLoginService::avatar(' https://x.test/f.jpg '));
        $this->assertNull(GoogleLoginService::avatar('http://x.test/f.jpg'));
    }

    public function test_guest_on_api_gets_json_401_even_without_accept_header(): void
    {
        $this->get('/api/v1/me')->assertStatus(401)->assertJsonStructure(['message']);
    }

    public function test_exchange_code_is_single_use(): void
    {
        $user = User::factory()->create();
        $code = app(GoogleLoginService::class)->issueExchangeCode($user);

        $this->postJson('/api/v1/auth/exchange', ['code' => $code, 'device_name' => 'Android Chrome'])
            ->assertOk()->assertJsonStructure(['token']);

        $this->postJson('/api/v1/auth/exchange', ['code' => $code, 'device_name' => 'Android Chrome'])
            ->assertStatus(422)->assertJsonPath('error', 'invalid_code');
    }

    public function test_user_can_list_and_revoke_devices(): void
    {
        $user = User::factory()->create();
        $other = $user->createToken('Celular antigo');
        $current = $user->createToken('Este aparelho')->plainTextToken;

        $this->withToken($current)->getJson('/api/v1/me/devices')->assertOk()->assertJsonCount(2, 'data');
        $this->withToken($current)->deleteJson('/api/v1/me/devices/'.$other->accessToken->id)->assertNoContent();
        $this->assertSame(1, $user->tokens()->count());
    }
}
