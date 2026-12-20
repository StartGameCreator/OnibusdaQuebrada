<?php

namespace Tests\Feature;

use App\Domains\Identity\Models\User;
use App\Domains\SystemHealth\Services\HealthRecorder;
use App\Domains\SystemHealth\Support\SecretMasker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SystemHealthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    private function agentPayload(array $over = []): array
    {
        return array_replace_recursive([
            'agent_version' => '1.0.0', 'hostname' => 'vps-daquebrada', 'os' => 'Ubuntu 24.04', 'kernel' => '6.8',
            'uptime_seconds' => 3600, 'cpu' => ['percent' => 12.5, 'cores' => 4], 'load' => [0.5, 0.4, 0.3],
            'memory' => ['total' => 8e9, 'used' => 4e9, 'available' => 4e9, 'percent' => 50],
            'swap' => ['total' => 0, 'used' => 0, 'percent' => 0],
            'disks' => [['mount' => '/', 'fs' => 'ext4', 'total' => 1e11, 'used' => 5e10, 'percent' => 50, 'inodes_percent' => 3]],
            'network' => ['rx_bps' => 1000, 'tx_bps' => 2000],
            'services' => [['name' => 'nginx', 'active' => 'active'], ['name' => 'postgresql', 'active' => 'failed']],
            'programs' => [['name' => 'onibus-horizon', 'state' => 'RUNNING', 'detail' => 'pid 1, uptime 1:00:00']],
            'containers' => [['name' => 'azuracast', 'image' => 'ghcr.io/azuracast/azuracast', 'state' => 'running', 'status' => 'Up 2 hours', 'health' => 'healthy', 'restart_count' => 0],
                ['name' => 'azuracast_updater', 'state' => 'exited', 'status' => 'Exited (1)', 'restart_count' => 0, 'logs' => ['erro: password=supersecreta123 token=abc']]],
            'certificates' => [['domain' => 'api.daquebrada.app.br', 'days_left' => 5, 'expires_at' => '15/12/2026']],
            'updates' => ['pending' => 4, 'security' => 1], 'reboot_required' => true,
        ], $over);
    }

    private function admin(): User
    {
        $u = User::factory()->withRole('super_admin')->create();
        Sanctum::actingAs($u);

        return $u;
    }

    public function test_agent_endpoint_is_hidden_without_token_and_rejects_wrong_token(): void
    {
        config(['onibus.system_health.agent_token' => null]);
        $this->postJson('/api/v1/internal/health/agent', $this->agentPayload())->assertNotFound();

        config(['onibus.system_health.agent_token' => str_repeat('a', 64)]);
        $this->postJson('/api/v1/internal/health/agent', $this->agentPayload(), ['Authorization' => 'Bearer errado'])->assertUnauthorized();
    }

    public function test_agent_report_feeds_the_panel_with_statuses_and_masked_logs(): void
    {
        config(['onibus.system_health.agent_token' => $t = Str::random(64)]);
        $this->postJson('/api/v1/internal/health/agent', $this->agentPayload(), ['Authorization' => "Bearer $t"])->assertOk();

        $this->admin();
        $d = $this->getJson('/api/v1/admin/system-health')->assertOk()->json('data');
        $c = collect($d['checks'])->keyBy('key');

        $this->assertSame('ok', $c['agent']['status']);
        $this->assertSame('ok', $c['cpu']['status']);
        $this->assertSame('critical', $c['service:postgresql']['status']);           // serviço esperado falhou
        $this->assertSame('critical', $c['container:azuracast_updater']['status']);
        $this->assertSame('ok', $c['container:azuracast']['status']);
        $this->assertSame('critical', $c['cert:api.daquebrada.app.br']['status']); // 5 dias < 7
        $this->assertSame('warning', $c['reboot']['status']);
        $this->assertSame('critical', $d['status']);
        $this->assertSame('info', $c['integration:google_login']['status']);
        $logs = collect($d['host']['containers'])->firstWhere('name', 'azuracast_updater')['logs'];
        $this->assertStringNotContainsString('supersecreta123', implode("\n", $logs));
    }

    public function test_stale_agent_is_critical(): void
    {
        config(['onibus.system_health.agent_token' => $t = Str::random(64)]);
        $this->postJson('/api/v1/internal/health/agent', $this->agentPayload(), ['Authorization' => "Bearer $t"])->assertOk();
        $this->travel(10)->minutes();
        $this->admin();
        $c = collect($this->getJson('/api/v1/admin/system-health')->json('data.checks'))->keyBy('key');
        $this->assertSame('critical', $c['agent']['status']);
    }

    public function test_only_super_admin_sees_the_panel(): void
    {
        Sanctum::actingAs(User::factory()->withRole('radio_admin')->create());
        $this->getJson('/api/v1/admin/system-health')->assertForbidden();
        $this->getJson('/api/v1/admin/system-health/logs')->assertForbidden();
    }

    public function test_recorder_writes_history_and_state_change_events(): void
    {
        config(['onibus.system_health.agent_token' => $t = Str::random(64)]);
        $send = fn (array $o) => $this->postJson('/api/v1/internal/health/agent', $this->agentPayload($o), ['Authorization' => "Bearer $t"])->assertOk();
        $rec = app(HealthRecorder::class);

        $send(['cpu' => ['percent' => 10]]);
        $rec->record();
        $send(['cpu' => ['percent' => 99]]);
        $rec->record();

        $this->assertSame(2, DB::table('system_health_snapshots')->count());
        $this->assertDatabaseHas('system_health_events', ['check_key' => 'cpu', 'from_status' => 'ok', 'to_status' => 'critical']);
        $this->admin();
        $this->assertNotEmpty($this->getJson('/api/v1/admin/system-health/history?hours=1')->assertOk()->json('data'));
    }

    public function test_logs_are_parsed_filtered_masked_and_audited(): void
    {
        $dir = storage_path('logs');
        @mkdir($dir, 0777, true);
        file_put_contents("$dir/laravel.log", implode("\n", [
            '[2026-12-10 10:00:00] testing.INFO: tudo certo',
            '[2026-12-10 10:01:00] testing.ERROR: Falha ao chamar API {"token":"segredo-muito-secreto","email":"maria@exemplo.com"}',
            '#0 /var/www/app.php(10): algo',
            '[2026-12-10 10:02:00] testing.WARNING: Bearer abcdefghijklmnop123 recusado',
        ])."\n");
        $u = $this->admin();
        $files = $this->getJson('/api/v1/admin/system-health/logs/files')->assertOk()->json('data');
        $file = collect($files)->firstWhere('name', 'laravel/laravel.log');
        $this->assertArrayNotHasKey('path', $file);

        $r = $this->getJson("/api/v1/admin/system-health/logs?file={$file['id']}&level=warning")->assertOk()->json('data');
        $this->assertCount(2, $r['entries']);
        $this->assertSame('warning', $r['entries'][0]['level']);                  // mais recente primeiro
        $json = json_encode($r);
        $this->assertStringNotContainsString('segredo-muito-secreto', $json);
        $this->assertStringNotContainsString('maria@exemplo.com', $json);
        $this->assertStringNotContainsString('abcdefghijklmnop123', $json);
        $this->assertStringContainsString('#0 /var/www/app.php', $r['entries'][1]['trace']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'system_health.logs_viewed', 'user_id' => $u->id]);

        $this->getJson('/api/v1/admin/system-health/logs?file=0000000000000000')->assertNotFound();
    }

    public function test_container_and_system_logs_from_the_agent_show_up_as_log_sources(): void
    {
        config(['onibus.system_health.agent_token' => $t = Str::random(64)]);
        $this->postJson('/api/v1/internal/health/agent', $this->agentPayload([
            'containers' => [['name' => 'onibus-app-1', 'image' => 'php', 'state' => 'running', 'status' => 'Up', 'restart_count' => 0, 'compose_service' => 'app',
                'cpu_percent' => 12.5, 'mem_percent' => 30, 'logs' => [
                    '2026-12-20T21:00:00.000000000Z servidor iniciado',
                    '2026-12-20T21:00:05.000000000Z PHP Fatal error: estourou password=supersecreta123',
                    '2026-12-20T21:00:06.000000000Z [2026-12-20 21:00:06] local.WARNING: lento',
                ]]],
            'docker_disk' => ['images' => ['count' => 3, 'size' => 3e9, 'reclaimable' => 1e9], 'containers' => ['count' => 1, 'size' => 1e6],
                'volumes' => ['count' => 1, 'size' => 2e9, 'items' => [['name' => 'onibus_postgres_data', 'size' => 2e9]]], 'build_cache' => ['count' => 0, 'size' => 0, 'reclaimable' => 0]],
            'system_logs' => [['time' => '2026-12-20T21:00:00+00:00', 'unit' => 'nginx.service', 'level' => 'error', 'message' => 'falhou token=abcdefgh123']],
        ]), ['Authorization' => "Bearer $t"])->assertOk();

        $this->admin();
        $d = $this->getJson('/api/v1/admin/system-health')->assertOk()->json('data');
        $c = collect($d['checks'])->keyBy('key');
        $this->assertSame('warning', $c['container_logs']['status']);
        $this->assertSame('info', $c['docker_disk']['status']);
        $this->assertSame('warning', $c['system_logs']['status']);
        $this->assertSame('app', $d['host']['containers'][0]['compose_service']);
        $this->assertSame('onibus_postgres_data', $d['host']['docker_disk']['volumes']['items'][0]['name']);

        $files = collect($this->getJson('/api/v1/admin/system-health/logs/files')->assertOk()->json('data'));
        $container = $files->firstWhere('name', 'container/onibus-app-1');
        $this->assertSame('container', $container['source']);
        $this->assertArrayNotHasKey('agent_key', $container);
        $this->assertSame('system', $files->firstWhere('source', 'system')['source']);

        $r = $this->getJson("/api/v1/admin/system-health/logs?file={$container['id']}&level=debug")->assertOk()->json('data');
        $this->assertCount(3, $r['entries']);
        $this->assertSame('warning', $r['entries'][0]['level']);                  // nível do Laravel preservado
        $this->assertSame('critical', $r['entries'][1]['level']);                 // "Fatal" vira crítico
        $this->assertSame('2026-12-20T21:00:05.000000000Z', $r['entries'][1]['time']);
        $this->assertStringNotContainsString('supersecreta123', json_encode($r));

        $sys = $this->getJson('/api/v1/admin/system-health/logs?file='.$files->firstWhere('source', 'system')['id'])->assertOk()->json('data');
        $this->assertSame('nginx.service', $sys['entries'][0]['channel']);
        $this->assertStringNotContainsString('abcdefgh123', json_encode($sys));
    }

    public function test_masker_hides_common_secrets(): void
    {
        $m = SecretMasker::mask('password=abc123 Authorization: Bearer xyzxyzxyzxyz1234 AIzaSyA1234567890abcdefghijklmnopqrstuv 10.0.0.15 joao@x.com');
        foreach (['abc123', 'xyzxyzxyzxyz1234', 'AIzaSyA1234567890', '10.0.0.15', 'joao@x.com'] as $secret) {
            $this->assertStringNotContainsString($secret, $m);
        }
    }
}
