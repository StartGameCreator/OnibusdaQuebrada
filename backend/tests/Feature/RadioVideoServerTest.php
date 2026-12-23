<?php

namespace Tests\Feature;

use App\Domains\Identity\Models\User;
use App\Domains\Radio\Models\RadioStation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Câmera do locutor no servidor de vídeo próprio (MediaMTX): chave por rádio e validação da transmissão. */
class RadioVideoServerTest extends TestCase
{
    use RefreshDatabase;

    private RadioStation $st;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        config(['onibus.radio.video' => ['rtmp_url' => 'rtmp://radio.test:1935/live', 'hls_base' => 'https://radio.test/video/live', 'auth_token' => 'segredo-do-mediamtx']]);
        $this->st = RadioStation::create(['name' => 'Rádio Ceilândia', 'stream_url' => 'https://radio.test/radio.mp3', 'is_active' => true]);
    }

    private function auth(array $body, string $token = 'segredo-do-mediamtx')
    {
        return $this->postJson('/api/v1/radio-web/video-auth?token='.$token, $body);
    }

    public function test_key_is_shown_once_and_only_its_hash_is_stored(): void
    {
        Sanctum::actingAs(User::factory()->withRole('radio_admin')->create());
        $this->getJson('/api/v1/admin/radio/video-server')->assertOk()
            ->assertJsonPath('data.has_key', false)
            ->assertJsonPath('data.rtmp_server', 'rtmp://radio.test:1935/live')
            ->assertJsonPath('data.hls_url', 'https://radio.test/video/live/radio-ceilandia/index.m3u8');

        $key = $this->postJson('/api/v1/admin/radio/video-server/key')->assertOk()->json('data.stream_key');
        $this->assertStringStartsWith('radio-ceilandia?key=', $key);
        $secret = substr($key, strlen('radio-ceilandia?key='));
        $this->assertSame(hash('sha256', $secret), $this->st->fresh()->video_key_hash);
        $show = $this->getJson('/api/v1/admin/radio/video-server')->assertOk()->assertJsonPath('data.has_key', true);
        $this->assertStringNotContainsString($secret, $show->getContent());
        $this->assertStringNotContainsString('video_key_hash', $this->getJson('/api/v1/radio-web/stations')->getContent());

        // A URL HLS é aceita como transmissão própria na janela do estúdio
        $this->putJson('/api/v1/admin/radio/video', ['enabled' => true, 'url' => 'https://radio.test/video/live/radio-ceilandia/index.m3u8'])->assertOk();
    }

    public function test_mediamtx_publish_needs_token_path_and_current_key(): void
    {
        Sanctum::actingAs(User::factory()->withRole('radio_admin')->create());
        $key = $this->postJson('/api/v1/admin/radio/video-server/key')->json('data.stream_key');
        $secret = substr($key, strlen('radio-ceilandia?key='));
        Sanctum::actingAs(User::factory()->create());

        $ok = ['action' => 'publish', 'path' => 'live/radio-ceilandia', 'query' => 'key='.$secret, 'protocol' => 'rtmp'];
        $this->auth($ok, 'errado')->assertUnauthorized();
        $this->auth($ok)->assertOk();
        $this->auth([...$ok, 'query' => 'key=outra'])->assertForbidden();
        $this->auth([...$ok, 'path' => 'live/outra-radio'])->assertForbidden();
        $this->auth([...$ok, 'path' => 'radio-ceilandia'])->assertForbidden();
        $this->auth([...$ok, 'action' => 'api'])->assertForbidden();
        $this->auth(['action' => 'read', 'path' => 'live/radio-ceilandia'])->assertOk();

        // Trocar a chave derruba a antiga; desligar a rádio também recusa
        Sanctum::actingAs(User::factory()->withRole('radio_admin')->create());
        $this->postJson('/api/v1/admin/radio/video-server/key')->assertOk();
        $this->auth($ok)->assertForbidden();
        $this->deleteJson('/api/v1/admin/radio/video-server/key')->assertOk()->assertJsonPath('data.has_key', false);
    }

    public function test_disabled_server_and_permissions(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/admin/radio/video-server')->assertForbidden();
        Sanctum::actingAs(User::factory()->withRole('radio_admin')->create());
        config(['onibus.radio.video' => ['rtmp_url' => '', 'hls_base' => '', 'auth_token' => '']]);
        $this->getJson('/api/v1/admin/radio/video-server')->assertOk()->assertJsonPath('data.configured', false)->assertJsonPath('data.hls_url', null);
        $this->postJson('/api/v1/admin/radio/video-server/key')->assertStatus(409);
        $this->auth(['action' => 'publish', 'path' => 'live/radio-ceilandia'], '')->assertUnauthorized();
    }
}
