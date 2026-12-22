<?php

namespace Tests\Feature;

use App\Domains\Identity\Models\User;
use App\Domains\Radio\Models\RadioStation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Fase 3 do painel da rádio: relatórios (agregados), logs, webhooks, podcasts, SFTP e gravações. */
class RadioReportsServicesTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'https://painel.radio.test';

    private const P = '/api/v1/admin/radio/azuracast';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        RadioStation::create([
            'name' => 'Rádio da Quebrada', 'stream_url' => self::BASE.'/listen/rq/radio.mp3', 'is_active' => true,
            'azuracast_base_url' => self::BASE, 'azuracast_station' => 'rq', 'azuracast_api_key' => 'chave',
        ]);
    }

    private function admin(string $role = 'radio_admin'): void
    {
        Sanctum::actingAs(User::factory()->withRole($role)->create());
    }

    public function test_listeners_are_only_aggregated_and_requests_hide_ip(): void
    {
        $this->admin();
        Http::fake([
            self::BASE.'/api/station/rq/listeners' => Http::response([
                ['ip' => '200.1.2.3', 'user_agent' => 'X', 'hash' => 'h1', 'mount_name' => '/radio.mp3', 'connected_time' => 600, 'device' => ['is_mobile' => true], 'location' => ['country' => 'BR']],
                ['ip' => '200.1.2.4', 'user_agent' => 'Y', 'hash' => 'h2', 'mount_name' => '/radio.mp3', 'connected_time' => 1200, 'device' => ['is_mobile' => false], 'location' => ['country' => 'BR']],
            ]),
            self::BASE.'/api/station/rq/reports/requests*' => Http::response(['rows' => [['request_id' => 5, 'ip' => '200.9.9.9', 'timestamp' => 1, 'track' => ['text' => 'A - B']]]]),
            self::BASE.'/api/station/rq/history*' => Http::response([['played_at' => 1, 'song' => ['title' => 'T', 'artist' => 'A', 'text' => 'A - T'], 'playlist' => 'Geral', 'listeners_start' => 3]]),
        ]);
        $res = $this->getJson(self::P.'/reports/listeners')->assertOk()
            ->assertJsonPath('data.total', 2)->assertJsonPath('data.by_country.BR', 2)->assertJsonPath('data.by_device.Celular', 1)->assertJsonPath('data.avg_minutes', 15);
        $this->assertStringNotContainsString('200.1.2', $res->getContent());
        $this->assertStringNotContainsString('h1', $res->getContent());

        $req = $this->getJson(self::P.'/reports/requests')->assertOk()->assertJsonPath('data.0.song', 'A - B');
        $this->assertStringNotContainsString('200.9.9.9', $req->getContent());

        $this->getJson(self::P.'/reports/history?start=2026-12-01&end=2026-12-20')->assertOk()->assertJsonPath('data.0.title', 'T');
        $this->getJson(self::P.'/reports/history?start=2026-01-01&end=2026-12-20')->assertStatus(422);
        $this->getJson(self::P.'/reports/overview/senhas')->assertNotFound();
    }

    public function test_logs_only_for_superadmin_with_masked_ips(): void
    {
        Http::fake([self::BASE.'/api/station/rq/log/icecast_access*' => Http::response(['contents' => "200.17.33.44 - GET /radio.mp3\n2001:db8:0:0:0:0:2:1 ok", 'eof' => true])]);
        $this->admin();
        $this->getJson(self::P.'/logs/icecast_access')->assertForbidden();
        $this->admin('super_admin');
        $txt = $this->getJson(self::P.'/logs/icecast_access')->assertOk()->json('data.contents');
        $this->assertStringContainsString('200.17.x.x', $txt);
        $this->assertStringNotContainsString('33.44', $txt);
        $this->assertStringNotContainsString('2001:db8', $txt);
    }

    public function test_webhook_secrets_never_return_and_blank_keeps_saved(): void
    {
        $this->admin();
        Http::fake([
            self::BASE.'/api/station/rq/webhooks' => Http::response([['id' => 3, 'name' => 'Discord', 'type' => 'discord', 'is_enabled' => true, 'triggers' => ['song_changed'], 'config' => ['webhook_url' => 'https://discord.test/secreto', 'content' => 'Tocando']]]),
            self::BASE.'/api/station/rq/webhook/3' => Http::sequence()
                ->push(['id' => 3, 'config' => ['webhook_url' => 'https://discord.test/secreto', 'content' => 'Tocando']])
                ->push(['id' => 3, 'name' => 'Discord 2', 'type' => 'discord', 'config' => ['webhook_url' => 'https://discord.test/secreto', 'content' => 'Novo']]),
        ]);
        $list = $this->getJson(self::P.'/webhooks')->assertOk()->assertJsonPath('data.0.secrets_saved', ['webhook_url'])->assertJsonPath('data.0.config.content', 'Tocando');
        $this->assertStringNotContainsString('secreto', $list->getContent());

        $this->putJson(self::P.'/webhooks/3', ['name' => 'Discord 2', 'config' => ['content' => 'Novo', 'webhook_url' => '']])->assertOk()->assertJsonMissingPath('data.config.webhook_url');
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/webhook/3') && ($r['config']['webhook_url'] ?? null) === 'https://discord.test/secreto');
        $this->postJson(self::P.'/webhooks', ['name' => 'GA', 'type' => 'google_analytics_v4'])->assertStatus(422);
        $this->postJson(self::P.'/webhooks', ['name' => 'X', 'type' => 'generic', 'config' => ['webhook_url' => 'http://inseguro.test']])->assertStatus(422);
    }

    public function test_sftp_password_never_returned_and_recordings_stream_through_server(): void
    {
        $this->admin();
        Http::fake([
            self::BASE.'/api/station/rq/sftp-users' => Http::sequence()
                ->push([['id' => 1, 'username' => 'envio', 'password' => 'hash', 'publicKeys' => '']])
                ->push(['id' => 2, 'username' => 'novo', 'password' => 'x']),
            self::BASE.'/api/station/rq/streamers/broadcasts' => Http::response([['id' => 8, 'timestampStart' => '2026-12-21T20:00:00Z', 'streamer' => ['id' => 4, 'display_name' => 'DJ Q'], 'recording' => ['path' => 'x.mp3', 'size' => 1000]]]),
            self::BASE.'/api/station/rq/streamer/4/broadcast/8/download' => Http::response('MP3DATA', 200, ['Content-Type' => 'audio/mpeg']),
        ]);
        $this->getJson(self::P.'/sftp-users')->assertOk()->assertJsonMissingPath('data.0.password')->assertJsonPath('data.0.username', 'envio');
        $this->postJson(self::P.'/sftp-users', ['username' => 'novo', 'password' => 'curta'])->assertStatus(422);
        $this->postJson(self::P.'/sftp-users', ['username' => 'novo', 'password' => 'uma-senha-longa-123'])->assertCreated()->assertJsonMissingPath('data.password');

        $this->getJson(self::P.'/broadcasts')->assertOk()->assertJsonPath('data.0.streamer', 'DJ Q')->assertJsonPath('data.0.has_recording', true);
        $dl = $this->get(self::P.'/broadcasts/4/8/download')->assertOk();
        $this->assertSame('MP3DATA', $dl->streamedContent());
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/broadcast/8/download') && $r->hasHeader('X-API-Key', 'chave'));
    }

    public function test_podcast_from_playlist_validation(): void
    {
        $this->admin();
        Http::fake([self::BASE.'/api/station/rq/podcasts' => Http::response(['id' => 'abc', 'title' => 'Resenha', 'links' => ['self' => 'x']])]);
        $this->postJson(self::P.'/podcasts', ['title' => 'Resenha', 'description' => 'Programa', 'language' => 'pt-br', 'source' => 'playlist'])->assertStatus(422);
        $this->postJson(self::P.'/podcasts', ['title' => 'Resenha', 'description' => 'Programa', 'language' => 'pt-br', 'source' => 'playlist', 'playlist_id' => 2])
            ->assertCreated()->assertJsonPath('data.id', 'abc')->assertJsonMissingPath('data.links');
        $this->deleteJson(self::P.'/podcasts/../x')->assertNotFound();
    }
}
