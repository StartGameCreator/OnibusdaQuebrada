<?php

namespace Tests\Feature;

use App\Domains\Identity\Models\User;
use App\Domains\Radio\Models\RadioStation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Fase 2 do painel da rádio: playlists, biblioteca, fila e saídas de áudio pela API do AzuraCast. */
class RadioLibraryTest extends TestCase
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

    public function test_only_radio_admin(): void
    {
        Sanctum::actingAs(User::factory()->withRole('passenger')->create());
        $this->getJson(self::P.'/queue')->assertForbidden();
        $this->putJson(self::P.'/files-batch', ['do' => 'delete', 'files' => ['a.mp3']])->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_playlist_tools_and_queue(): void
    {
        Sanctum::actingAs(User::factory()->withRole('radio_admin')->create());
        Http::fake([
            self::BASE.'/api/station/rq/playlist/4/clone' => Http::response(['success' => true]),
            self::BASE.'/api/station/rq/playlist/4/reshuffle' => Http::response(['success' => true]),
            self::BASE.'/api/station/rq/playlist/4/empty' => Http::response(['success' => true]),
            self::BASE.'/api/station/rq/playlist/4/queue' => Http::response([['song' => ['text' => 'A - B']]]),
            self::BASE.'/api/station/rq/queue/9' => Http::response(['success' => true]),
        ]);
        $this->postJson(self::P.'/playlists/4/clone', ['name' => 'Cópia', 'clone' => ['schedule', 'media']])->assertCreated();
        $this->postJson(self::P.'/playlists/4/clone', ['name' => 'X', 'clone' => ['senha']])->assertStatus(422);
        $this->putJson(self::P.'/playlists/4/reshuffle')->assertOk();
        $this->deleteJson(self::P.'/playlists/4/empty')->assertOk();
        $this->getJson(self::P.'/playlists/4/queue')->assertOk()->assertJsonPath('data.0.song.text', 'A - B');
        $this->deleteJson(self::P.'/queue/9')->assertOk();
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/playlist/4/clone') && $r['clone'] === ['schedule', 'media'] && $r['name'] === 'Cópia');
    }

    public function test_library_edit_batch_folders_and_rename(): void
    {
        Sanctum::actingAs(User::factory()->withRole('radio_admin')->create());
        Http::fake([
            self::BASE.'/api/station/rq/file/7' => Http::response(['id' => 7, 'title' => 'Faixa', 'artist' => 'MC', 'path' => 'funk/faixa.mp3', 'extra_metadata' => ['x' => 1]]),
            self::BASE.'/api/station/rq/files/batch' => Http::response(['success' => true, 'files' => ['funk/faixa.mp3'], 'errors' => []]),
            self::BASE.'/api/station/rq/files/mkdir' => Http::response(['success' => true]),
            self::BASE.'/api/station/rq/files/rename' => Http::response(['success' => true]),
        ]);
        $this->getJson(self::P.'/files/7')->assertOk()->assertJsonPath('data.title', 'Faixa')->assertJsonMissingPath('data.extra_metadata');
        $this->putJson(self::P.'/files/7', ['title' => 'Nova', 'playlists' => [1, 2], 'custom_fields' => ['x' => 'y']])->assertOk();
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/file/7') && $r->data() === ['title' => 'Nova', 'playlists' => [1, 2]]);

        $this->putJson(self::P.'/files-batch', ['do' => 'move', 'files' => ['funk/faixa.mp3'], 'current_directory' => 'funk'])->assertStatus(422); // falta destino
        $this->putJson(self::P.'/files-batch', ['do' => 'delete', 'files' => ['../etc/passwd']])->assertStatus(422);
        $this->putJson(self::P.'/files-batch', ['do' => 'clear-extra', 'files' => ['a.mp3']])->assertStatus(422);
        $this->putJson(self::P.'/files-batch', ['do' => 'move', 'files' => ['funk/faixa.mp3'], 'current_directory' => 'funk', 'directory' => 'rap'])->assertOk();
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/files/batch') && $r['do'] === 'move' && $r['directory'] === 'rap' && $r['currentDirectory'] === 'funk');

        $this->postJson(self::P.'/folders', ['name' => 'Pagode', 'current_directory' => ''])->assertCreated();
        $this->postJson(self::P.'/folders', ['name' => '../x'])->assertStatus(422);
        $this->putJson(self::P.'/files-rename', ['file' => 'funk/faixa.mp3', 'new_path' => 'funk/faixa-2.mp3'])->assertOk();
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/files/rename') && $r['newPath'] === 'funk/faixa-2.mp3');
    }

    public function test_outputs_never_return_passwords(): void
    {
        Sanctum::actingAs(User::factory()->withRole('radio_admin')->create());
        Http::fake([
            self::BASE.'/api/station/rq/remotes' => Http::sequence()
                ->push([['id' => 1, 'type' => 'icecast', 'url' => 'https://outro.test', 'admin_password' => 'segredo', 'source_password' => 'segredo2']])
                ->push(['id' => 2, 'type' => 'icecast', 'url' => 'https://novo.test', 'source_password' => 'x']),
            self::BASE.'/api/station/rq/mounts' => Http::response([['id' => 3, 'name' => '/radio.mp3', 'authhash' => 'h']]),
            self::BASE.'/api/station/rq/hls_stream/5' => Http::response(['success' => true]),
        ]);
        $this->getJson(self::P.'/outputs/remotes')->assertOk()
            ->assertJsonMissingPath('data.0.admin_password')->assertJsonMissingPath('data.0.source_password')->assertJsonPath('data.0.has_password', true);
        $this->getJson(self::P.'/outputs/mounts')->assertOk()->assertJsonMissingPath('data.0.authhash');
        $this->postJson(self::P.'/outputs/remotes', ['type' => 'icecast', 'url' => 'https://novo.test', 'source_password' => 'x', 'admin_password' => ''])
            ->assertCreated()->assertJsonMissingPath('data.source_password');
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/remotes') && ! array_key_exists('admin_password', $r->data()) && $r['source_password'] === 'x');
        $this->postJson(self::P.'/outputs/hls', ['name' => 'alta', 'format' => 'mp3', 'bitrate' => 128])->assertStatus(422);
        $this->deleteJson(self::P.'/outputs/hls/5')->assertOk();
        $this->getJson(self::P.'/outputs/senhas')->assertNotFound();
    }
}
