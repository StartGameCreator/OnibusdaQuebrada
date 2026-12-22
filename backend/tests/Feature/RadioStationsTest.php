<?php

namespace Tests\Feature;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use App\Domains\Radio\Models\RadioStation;
use App\Domains\Radio\Services\RadioHealthMonitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Rádios por cidade e funções novas do motor AzuraCast no painel. */
class RadioStationsTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = 'https://painel.radio.test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase(); // sem Event::fake(): o endereço curto e a rádio padrão vêm de eventos do modelo
    }

    private function main(): RadioStation
    {
        return RadioStation::create([
            'name' => 'Rádio da Quebrada', 'stream_url' => self::BASE.'/listen/rq/radio.mp3', 'is_active' => true,
            'azuracast_base_url' => self::BASE, 'azuracast_station' => 'rq', 'azuracast_api_key' => 'chave-admin',
        ]);
    }

    public function test_listener_picks_city_station_and_unknown_falls_back_to_default(): void
    {
        $main = $this->main();
        $this->assertTrue($main->fresh()->is_default);
        $this->assertSame('radio-da-quebrada', $main->slug);
        $city = Municipality::query()->orderBy('id')->firstOrFail();
        RadioStation::create(['name' => 'Rádio Gama', 'stream_url' => 'https://gama.test/radio.mp3', 'is_active' => true, 'municipality_id' => $city->id]);
        RadioStation::create(['name' => 'Rádio Desligada', 'stream_url' => 'https://off.test/radio.mp3', 'is_active' => false]);

        $list = $this->getJson('/api/v1/radio-web/stations')->assertOk()->json('data');
        $this->assertSame(['radio-da-quebrada', 'radio-gama'], array_column($list, 'slug'));
        $this->assertSame($city->name, $list[1]['city']);
        $this->assertArrayNotHasKey('azuracast_api_key', $list[0]);

        $this->getJson('/api/v1/radio-web/now?radio=radio-gama')->assertOk()
            ->assertJsonPath('data.slug', 'radio-gama')->assertJsonPath('data.stream_url', 'https://gama.test/radio.mp3');
        // Desligada ou inexistente: nunca aparece, cai na padrão
        Http::fake([self::BASE.'/api/nowplaying/rq' => Http::response(['is_online' => false, 'station' => []])]);
        $this->getJson('/api/v1/radio-web/now?radio=radio-desligada')->assertOk()->assertJsonPath('data.slug', 'radio-da-quebrada');
        $this->getJson('/api/v1/radio-web/now?radio=../x')->assertOk()->assertJsonPath('data.slug', 'radio-da-quebrada');
        $this->getJson('/api/v1/radio?radio=radio-gama')->assertOk()->assertJsonPath('data.slug', 'radio-gama');
    }

    public function test_admin_manages_stations_and_creates_azuracast_station_with_brasilia_timezone(): void
    {
        $this->main();
        Sanctum::actingAs(User::factory()->withRole('passenger')->create());
        $this->getJson('/api/v1/admin/radio/stations')->assertForbidden();

        Sanctum::actingAs(User::factory()->withRole('radio_admin')->create());
        $this->postJson('/api/v1/admin/radio/stations', ['name' => 'Sem cidade'])->assertStatus(422);
        $city = Municipality::query()->orderBy('id')->firstOrFail();
        $id = $this->postJson('/api/v1/admin/radio/stations', ['name' => 'Rádio Ceilândia', 'municipality_id' => $city->id])
            ->assertCreated()->assertJsonPath('data.slug', 'radio-ceilandia')->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.has_api_key', false)->json('data.id');
        // Sem áudio não liga
        $this->putJson("/api/v1/admin/radio/stations/{$id}", ['is_active' => true])->assertStatus(422);

        Http::fake([self::BASE.'/api/admin/stations' => Http::response(['id' => 2, 'name' => 'Rádio Ceilândia', 'short_name' => 'radio_ceilandia'])]);
        $this->postJson("/api/v1/admin/radio/stations/{$id}/azuracast", ['mode' => 'create'])->assertCreated()
            ->assertJsonPath('data.azuracast_station', 'radio_ceilandia')->assertJsonPath('data.has_api_key', true)
            ->assertJsonPath('data.stream_url', self::BASE.'/listen/radio_ceilandia/radio.mp3')
            ->assertJsonMissingPath('data.azuracast_api_key');
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST' && $r['timezone'] === 'America/Sao_Paulo'
            && $r['enable_requests'] === true && $r['short_name'] === 'radio_ceilandia' && $r->hasHeader('X-API-Key', 'chave-admin'));

        $this->putJson("/api/v1/admin/radio/stations/{$id}", ['is_active' => true])->assertOk()->assertJsonPath('data.is_active', true);
        $this->putJson("/api/v1/admin/radio/stations/{$id}/default")->assertOk()->assertJsonPath('data.is_default', true);
        $this->assertSame(1, RadioStation::where('is_default', true)->count());
        $this->deleteJson("/api/v1/admin/radio/stations/{$id}")->assertStatus(422); // padrão não se apaga
    }

    public function test_link_refuses_station_already_linked_and_non_admin_key(): void
    {
        $this->main();
        Sanctum::actingAs(User::factory()->withRole('radio_admin')->create());
        $id = $this->postJson('/api/v1/admin/radio/stations', ['name' => 'Outra', 'municipality_id' => Municipality::query()->value('id')])->json('data.id');
        $this->postJson("/api/v1/admin/radio/stations/{$id}/azuracast", ['mode' => 'link', 'short_name' => 'rq'])->assertStatus(422);

        Http::fake([self::BASE.'/api/admin/stations' => Http::response(['message' => 'Access denied'], 403)]);
        $this->postJson("/api/v1/admin/radio/stations/{$id}/azuracast/list")->assertStatus(422)
            ->assertJsonPath('message', 'A chave não é de um administrador do AzuraCast.');
    }

    public function test_profile_status_and_frontend_follow_azuracast_api(): void
    {
        $main = $this->main();
        $other = RadioStation::create(['name' => 'Rádio 2', 'stream_url' => 'https://x.test/r.mp3', 'is_active' => true,
            'azuracast_base_url' => self::BASE, 'azuracast_station' => 'r2', 'azuracast_api_key' => 'k2']);
        Sanctum::actingAs(User::factory()->withRole('radio_admin')->create());
        Http::fake([
            self::BASE.'/api/station/r2/status' => Http::response(['backendRunning' => false, 'frontendRunning' => true, 'stationHasStarted' => false, 'stationNeedsRestart' => true]),
            self::BASE.'/api/station/r2/profile/edit' => Http::sequence()
                ->push(['name' => 'Rádio 2', 'timezone' => 'America/Argentina/Buenos_Aires', 'enable_requests' => false, 'short_name' => 'r2', 'id' => 9])
                ->push(['success' => true])
                ->push(['name' => 'Rádio 2', 'timezone' => 'America/Sao_Paulo', 'enable_requests' => true, 'short_name' => 'r2']),
            self::BASE.'/api/station/r2/frontend/restart' => Http::response(['success' => true]),
        ]);

        $this->getJson("/api/v1/admin/radio/azuracast/status?station_id={$other->id}")->assertOk()
            ->assertJsonPath('data.has_started', false)->assertJsonPath('data.needs_restart', true)->assertJsonPath('data.frontend_running', true);
        $this->getJson("/api/v1/admin/radio/azuracast/profile?station_id={$other->id}")->assertOk()
            ->assertJsonPath('data.timezone', 'America/Argentina/Buenos_Aires')->assertJsonMissingPath('data.id');
        $this->putJson('/api/v1/admin/radio/azuracast/profile', ['station_id' => $other->id, 'timezone' => 'Lua/Base'])->assertStatus(422);
        $this->putJson('/api/v1/admin/radio/azuracast/profile', ['station_id' => $other->id, 'timezone' => 'America/Sao_Paulo', 'enable_requests' => true])
            ->assertOk()->assertJsonPath('data.timezone', 'America/Sao_Paulo');
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/station/r2/profile/edit')
            && $r->data() === ['timezone' => 'America/Sao_Paulo', 'enable_requests' => true]);
        $this->postJson('/api/v1/admin/radio/azuracast/frontend', ['station_id' => $other->id, 'action' => 'restart'])->assertOk();
        $this->postJson('/api/v1/admin/radio/azuracast/frontend', ['station_id' => $other->id, 'action' => 'rm'])->assertStatus(422);
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), '/station/rq/'));
        $this->assertNotNull($main);
    }

    public function test_health_monitor_checks_every_active_station(): void
    {
        $this->main();
        RadioStation::create(['name' => 'Rádio 2', 'stream_url' => 'https://x.test/r.mp3', 'is_active' => true,
            'azuracast_base_url' => self::BASE, 'azuracast_station' => 'r2', 'azuracast_api_key' => 'k2', 'auto_recover' => false]);
        Http::fake([
            self::BASE.'/api/nowplaying/rq' => Http::response(['is_online' => true, 'station' => []]),
            self::BASE.'/api/nowplaying/r2' => Http::response(['is_online' => false, 'station' => []]),
        ]);
        $this->assertSame('online', app(RadioHealthMonitor::class)->run());
        $this->assertSame('offline', RadioStation::where('azuracast_station', 'r2')->value('health_status'));
    }
}
