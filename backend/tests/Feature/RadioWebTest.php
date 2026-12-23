<?php

namespace Tests\Feature;

use App\Domains\Identity\Models\User;
use App\Domains\Radio\Models\RadioStation;
use App\Domains\Radio\Services\RadioHealthMonitor;
use App\Domains\RadioChat\Models\RadioChatMessage;
use App\Domains\RadioChat\Models\RadioChatRoom;
use Database\Seeders\RadioChatSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RadioWebTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'https://painel.radio.test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->seed(RadioChatSeeder::class);
        Event::fake();
    }

    private function station(array $extra = []): RadioStation
    {
        return RadioStation::create([
            'name' => 'Rádio da Quebrada', 'stream_url' => 'https://painel.radio.test/listen/rq/radio.mp3', 'is_active' => true,
            'azuracast_base_url' => self::BASE, 'azuracast_station' => 'rq', 'azuracast_api_key' => 'chave-de-teste', ...$extra,
        ]);
    }

    private function nowPlaying(bool $online = true): array
    {
        return [
            'station' => ['name' => 'Rádio da Quebrada', 'listen_url' => 'https://painel.radio.test/listen/rq/radio.mp3', 'requests_enabled' => true, 'hls_enabled' => false],
            'listeners' => ['total' => 42, 'unique' => 40, 'current' => 42],
            'live' => ['is_live' => false, 'streamer_name' => ''],
            'now_playing' => ['elapsed' => 30, 'duration' => 200, 'played_at' => 1700000000, 'is_request' => false, 'song' => ['title' => 'Faixa', 'artist' => 'Artista', 'art' => 'https://painel.radio.test/art.jpg', 'text' => 'Artista - Faixa']],
            'playing_next' => ['song' => ['title' => 'Próxima', 'artist' => 'Outro']],
            'song_history' => [],
            'is_online' => $online,
        ];
    }

    private function chatter(string $nick = 'ouvinte_1'): User
    {
        $u = User::factory()->withRole('passenger')->create();
        Sanctum::actingAs($u);
        $this->putJson('/api/v1/radio-web/chat/me', ['nickname' => $nick, 'accept_rules' => true, 'confirm_age' => true])->assertOk();

        return $u;
    }

    public function test_now_playing_is_normalized_and_falls_back_without_azuracast(): void
    {
        RadioStation::create(['name' => 'Rádio', 'stream_url' => 'https://exemplo.test/radio.mp3', 'is_active' => true]);
        $this->getJson('/api/v1/radio-web/now')->assertOk()
            ->assertJsonPath('data.source', 'manual')->assertJsonPath('data.now_playing', null);

        RadioStation::query()->delete();
        $this->station();
        Http::fake([self::BASE.'/api/nowplaying/rq' => Http::response($this->nowPlaying())]);
        $this->getJson('/api/v1/radio-web/now')->assertOk()
            ->assertJsonPath('data.source', 'azuracast')
            ->assertJsonPath('data.now_playing.title', 'Faixa')
            ->assertJsonPath('data.listeners', 42)
            ->assertJsonPath('data.playing_next.title', 'Próxima');
    }

    public function test_song_request_requires_login_and_uses_azuracast(): void
    {
        $this->station();
        Http::fake([
            self::BASE.'/api/station/rq/requests' => Http::response([['request_id' => 'abc123', 'request_url' => '/x', 'song' => ['title' => 'Pedido', 'artist' => 'MC']]]),
            self::BASE.'/api/station/rq/request/abc123' => Http::response(['success' => true, 'message' => 'Pedido recebido']),
        ]);
        $this->getJson('/api/v1/radio-web/requests?search=mc')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.request_id', 'abc123');
        $this->postJson('/api/v1/radio-web/requests/abc123')->assertUnauthorized();

        Sanctum::actingAs(User::factory()->withRole('passenger')->create());
        $this->postJson('/api/v1/radio-web/requests/abc123')->assertOk()->assertJsonPath('ok', true);
    }

    public function test_chat_read_is_public_and_posting_needs_profile(): void
    {
        $this->getJson('/api/v1/radio-web/chat/rooms')->assertOk()->assertJsonFragment(['slug' => 'geral']);
        $this->getJson('/api/v1/radio-web/chat/rooms/geral/messages')->assertOk()->assertJsonPath('data.channel', 'radio.chat.geral');

        Sanctum::actingAs(User::factory()->withRole('passenger')->create());
        $this->postJson('/api/v1/radio-web/chat/rooms/geral/messages', ['body' => 'oi'])->assertForbidden();
        $this->putJson('/api/v1/radio-web/chat/me', ['nickname' => 'moderador_x', 'accept_rules' => true, 'confirm_age' => true])->assertStatus(422);
        $this->putJson('/api/v1/radio-web/chat/me', ['nickname' => 'galera', 'accept_rules' => true, 'confirm_age' => false])->assertStatus(422);
    }

    public function test_chat_filters_contacts_and_hides_real_identity(): void
    {
        $u = $this->chatter();
        RadioChatRoom::where('slug', 'geral')->update(['slow_mode_seconds' => 0]);

        $this->postJson('/api/v1/radio-web/chat/rooms/geral/messages', ['body' => 'olha www.site.com'])->assertStatus(422)->assertJsonPath('error', 'links_blocked');
        $this->postJson('/api/v1/radio-web/chat/rooms/geral/messages', ['body' => 'me liga 61 99999-1234'])->assertStatus(422)->assertJsonPath('error', 'contact_blocked');
        $this->postJson('/api/v1/radio-web/chat/rooms/geral/messages', ['body' => 'me chama no zap'])->assertStatus(422)->assertJsonPath('error', 'contact_blocked');
        $this->postJson('/api/v1/radio-web/chat/rooms/geral/messages', ['body' => 'Salve, quebrada!'])->assertCreated();

        $public = $this->getJson('/api/v1/radio-web/chat/rooms/geral/messages')->assertOk();
        $public->assertJsonPath('data.messages.0.nickname', 'ouvinte_1');
        $this->assertStringNotContainsString($u->email, $public->getContent());
        $this->assertStringNotContainsString($u->name, $public->getContent());
        $public->assertJsonMissingPath('data.messages.0.author_id');
    }

    public function test_slow_mode(): void
    {
        $this->chatter();
        $this->postJson('/api/v1/radio-web/chat/rooms/geral/messages', ['body' => 'primeira'])->assertCreated();
        $this->postJson('/api/v1/radio-web/chat/rooms/geral/messages', ['body' => 'segunda'])->assertStatus(429)->assertJsonPath('error', 'slow_mode');
    }

    public function test_reports_hide_and_moderator_can_mute(): void
    {
        $this->chatter('autor');
        $id = $this->postJson('/api/v1/radio-web/chat/rooms/geral/messages', ['body' => 'mensagem ruim'])->json('data.id');

        foreach (['ouvinte_a1', 'ouvinte_a2', 'ouvinte_a3'] as $nick) {
            $this->chatter($nick);
            $this->postJson("/api/v1/radio-web/chat/messages/{$id}/report", ['reason' => 'ofensa'])->assertCreated();
        }
        $this->assertTrue(RadioChatMessage::find($id)->is_hidden);

        // Usuário comum não modera
        $this->postJson("/api/v1/radio-web/chat/moderation/messages/{$id}", ['action' => 'ban'])->assertForbidden();

        Sanctum::actingAs(User::factory()->withRole('moderator')->create());
        $this->getJson('/api/v1/radio-web/chat/moderation/reports')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson("/api/v1/radio-web/chat/moderation/messages/{$id}", ['action' => 'mute', 'minutes' => 60])->assertOk();

        $author = RadioChatMessage::find($id)->user_id;
        Sanctum::actingAs(User::find($author));
        $this->travel(1)->minutes();
        $this->postJson('/api/v1/radio-web/chat/rooms/geral/messages', ['body' => 'voltei'])->assertForbidden()->assertJsonPath('error', 'muted');
    }

    public function test_child_risk_report_hides_immediately(): void
    {
        $this->chatter('autor2');
        $id = $this->postJson('/api/v1/radio-web/chat/rooms/geral/messages', ['body' => 'quantos anos vc tem'])->json('data.id');
        $this->chatter('protetor');
        $this->postJson("/api/v1/radio-web/chat/messages/{$id}/report", ['reason' => 'menor_em_risco'])->assertCreated();
        $this->assertTrue(RadioChatMessage::find($id)->is_hidden);
    }

    public function test_admin_streamers_never_expose_passwords_and_require_radio_role(): void
    {
        $this->station();
        Http::fake([self::BASE.'/api/station/rq/streamers' => Http::response([['id' => 1, 'streamer_username' => 'dj', 'streamer_password' => 'segredo', 'display_name' => 'DJ']])]);

        Sanctum::actingAs(User::factory()->withRole('passenger')->create());
        $this->getJson('/api/v1/admin/radio/azuracast/streamers')->assertForbidden();

        Sanctum::actingAs(User::factory()->withRole('radio_admin')->create());
        $res = $this->getJson('/api/v1/admin/radio/azuracast/streamers')->assertOk();
        $this->assertStringNotContainsString('segredo', $res->getContent());
        Http::assertSent(fn (HttpRequest $r) => $r->hasHeader('X-API-Key', 'chave-de-teste'));
        $this->getJson('/api/v1/admin/radio/azuracast')->assertOk()->assertJsonPath('data.has_api_key', true)->assertJsonMissingPath('data.api_key');
    }

    public function test_studio_video_is_admin_only_closed_list_and_public_when_enabled(): void
    {
        $this->station(['azuracast_base_url' => null, 'azuracast_station' => null]);
        $this->getJson('/api/v1/radio-web/now')->assertOk()->assertJsonPath('data.video', null);

        Sanctum::actingAs(User::factory()->withRole('passenger')->create());
        $this->putJson('/api/v1/admin/radio/video', ['enabled' => true, 'url' => 'https://www.youtube.com/live/dQw4w9WgXcQ'])->assertForbidden();

        Sanctum::actingAs(User::factory()->withRole('radio_admin')->create());
        // Fora da lista fechada, HTTP sem S e HTML com script são recusados
        $this->putJson('/api/v1/admin/radio/video', ['enabled' => true, 'url' => 'https://example.com/pagina'])->assertUnprocessable();
        $this->putJson('/api/v1/admin/radio/video', ['enabled' => true, 'url' => 'http://camera.radio.test/live.m3u8'])->assertUnprocessable();
        $this->putJson('/api/v1/admin/radio/video', ['enabled' => true, 'url' => ''])->assertUnprocessable();

        // Live do canal do YouTube: sempre pelo domínio sem cookies e sem som (o áudio é o da rádio)
        $this->putJson('/api/v1/admin/radio/video', ['enabled' => true, 'url' => 'https://www.youtube.com/channel/UCabcdefghijklmnopqrstuv/live', 'title' => 'Estúdio ao vivo'])
            ->assertOk()->assertJsonPath('data.url', 'https://www.youtube.com/channel/UCabcdefghijklmnopqrstuv/live');
        $this->getJson('/api/v1/radio-web/now')->assertOk()
            ->assertJsonPath('data.video.kind', 'embed')
            ->assertJsonPath('data.video.title', 'Estúdio ao vivo')
            ->assertJsonPath('data.video.embed_url', 'https://www.youtube-nocookie.com/embed/live_stream?channel=UCabcdefghijklmnopqrstuv&autoplay=1&mute=1&playsinline=1&rel=0&modestbranding=1');

        // Código <iframe> colado vira provedor + referência
        $this->putJson('/api/v1/admin/radio/video', ['enabled' => true, 'url' => '<iframe src="https://www.youtube.com/embed/dQw4w9WgXcQ" onload="alert(1)"></iframe>'])->assertOk();
        $video = $this->getJson('/api/v1/radio-web/now')->json('data.video');
        $this->assertStringStartsWith('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', $video['embed_url']);
        $this->assertStringContainsString('mute=1', $video['embed_url']);

        // Transmissão própria em HLS
        $this->putJson('/api/v1/admin/radio/video', ['enabled' => true, 'url' => 'https://camera.radio.test/hls/estudio.m3u8'])->assertOk();
        $this->getJson('/api/v1/radio-web/now')->assertJsonPath('data.video.kind', 'hls')->assertJsonPath('data.video.src', 'https://camera.radio.test/hls/estudio.m3u8');

        // Live do TikTok: o TikTok não permite embutir a live, então vira cartão com link (sem iframe)
        $this->putJson('/api/v1/admin/radio/video', ['enabled' => true, 'url' => 'https://www.tiktok.com/@radio.quebrada/live?lang=pt-BR'])->assertOk()
            ->assertJsonPath('data.url', 'https://www.tiktok.com/@radio.quebrada/live');
        $this->getJson('/api/v1/radio-web/now')->assertJsonPath('data.video.kind', 'link')
            ->assertJsonPath('data.video.embed_url', null)
            ->assertJsonPath('data.video.watch_url', 'https://www.tiktok.com/@radio.quebrada/live');
        $this->putJson('/api/v1/admin/radio/video', ['enabled' => true, 'url' => 'https://www.tiktok.com/@a"b/live'])->assertUnprocessable();
        $this->putJson('/api/v1/admin/radio/video', ['enabled' => true, 'url' => 'https://evil.test/@radio/live'])->assertUnprocessable();

        // Desligada: some do site, mas o link fica guardado no painel
        $this->putJson('/api/v1/admin/radio/video', ['enabled' => false, 'url' => 'https://camera.radio.test/hls/estudio.m3u8'])->assertOk();
        $this->getJson('/api/v1/radio-web/now')->assertJsonPath('data.video', null);
        $this->getJson('/api/v1/admin/radio/video')->assertOk()->assertJsonPath('data.enabled', false)->assertJsonPath('data.url', 'https://camera.radio.test/hls/estudio.m3u8');
    }

    public function test_health_monitor_restarts_station_after_threshold(): void
    {
        $st = $this->station();
        Http::fake([
            self::BASE.'/api/nowplaying/rq' => Http::response($this->nowPlaying(false)),
            self::BASE.'/api/station/rq/restart' => Http::response(['success' => true]),
        ]);
        $monitor = app(RadioHealthMonitor::class);

        $this->assertSame('offline', $monitor->run());
        Http::assertNotSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/restart'));

        $this->travel(3)->minutes();
        $monitor->run();
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/station/rq/restart'));
        $this->assertNotNull($st->fresh()->last_recovery_at);
        $this->assertDatabaseHas('radio_health_events', ['event' => 'recovery_requested']);
    }

    public function test_share_preview_pages_for_bots(): void
    {
        Http::fake();
        $site = rtrim(config('onibus.radio_frontend_url'), '/');
        $station = $this->station(['description' => 'Música da quebrada o dia todo.']);
        $station->programs()->create(['name' => 'Manhã na Laje', 'weekday' => 1, 'starts_at' => '08:00', 'ends_at' => '10:00']);

        $this->get('/api/v1/radio-web/og/')->assertOk(); // como o Nginx encaminha a página inicial
        $home = $this->get('/api/v1/radio-web/og')->assertOk();
        foreach (['og:locale" content="pt_BR"', 'og:type" content="website"', 'og:site_name" content="Rádio da Quebrada"', 'og:description" content="Música da quebrada o dia todo."', 'og:url" content="'.$site.'/"', 'og:image" content="'.$site.'/og-image.png"', 'og:image:width" content="1200"', 'twitter:card" content="summary_large_image"'] as $tag) {
            $home->assertSee($tag, false);
        }
        // Nunca leva o "tocando agora" (a prévia fica em cache nas redes)
        Http::assertNothingSent();

        $this->get('/api/v1/radio-web/og/programacao')->assertOk()
            ->assertSee('Programação | Rádio da Quebrada', false)->assertSee('Manhã na Laje', false)
            ->assertSee('og:url" content="'.$site.'/programacao"', false);
        $this->get('/api/v1/radio-web/og/pedidos')->assertOk()->assertSee('Peça sua música | Rádio da Quebrada', false);
        $this->get('/api/v1/radio-web/og/nada')->assertNotFound()->assertSee('og:url" content="'.$site.'/"', false);

        // Sala: só nome e descrição públicos, nunca mensagens ou apelidos
        $room = RadioChatRoom::where('is_active', true)->firstOrFail();
        $user = User::factory()->create();
        RadioChatMessage::create(['radio_chat_room_id' => $room->id, 'user_id' => $user->id, 'body' => 'mensagem que não pode vazar']);
        $this->get('/api/v1/radio-web/og/sala/'.$room->slug)->assertOk()
            ->assertSee('Sala '.e($room->name).' | Rádio da Quebrada', false)
            ->assertSee('og:url" content="'.$site.'/salas/'.$room->slug.'"', false)
            ->assertDontSee('mensagem que não pode vazar')->assertDontSee($user->name);
        $room->update(['is_active' => false]);
        $this->get('/api/v1/radio-web/og/sala/'.$room->slug)->assertNotFound();
    }
}
