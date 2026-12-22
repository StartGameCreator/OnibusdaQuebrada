<?php

namespace App\Domains\SystemHealth\Services;

use App\Domains\Radio\Models\RadioStation;
use App\Domains\SystemHealth\Support\SecretMasker;
use App\Domains\SystemHealth\Support\Status;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Monta o "Saúde do Sistema": verificações feitas pela própria aplicação (banco, Redis, filas,
 * agendador, Reverb, armazenamento, configuração, rádio, integrações) + as que vêm do agente
 * do servidor (VPS, serviços, containers, certificados). Cada verificação tem estado, valor e
 * uma explicação curta em português. Integrações aparecem como "configurada / não configurada":
 * configurar não é o mesmo que testar com credenciais reais.
 */
class HealthChecker
{
    public const SCHEDULER_KEY = 'health:scheduler:beat';

    public function __construct(private readonly HostAgentStore $host, private readonly LogReader $logs) {}

    public function overview(): array
    {
        $checks = [...$this->hostChecks(), ...$this->appChecks(), ...$this->radioChecks(), ...$this->integrationChecks()];
        $host = $this->host->latest();

        return [
            'status' => Status::worst(array_column($checks, 'status')),
            'generated_at' => now()->toIso8601String(),
            'checks' => $checks,
            'host' => $host,
            'agent' => ['configured' => (bool) config('onibus.system_health.agent_token'), 'age_seconds' => $this->host->age(), 'stale_after' => (int) config('onibus.system_health.agent_stale_seconds')],
            'app' => $this->appInfo(),
        ];
    }

    // ---------------------------------------------------------------- servidor (agente)

    public function hostChecks(): array
    {
        $t = config('onibus.system_health.thresholds');
        $age = $this->host->age();
        $h = $this->host->latest();
        $checks = [];
        if (! config('onibus.system_health.agent_token')) {
            return [$this->c('agent', 'server', 'Agente do servidor', Status::UNKNOWN, 'não configurado', 'Defina HEALTH_AGENT_TOKEN e instale o agente (infrastructure/health-agent) para ver CPU, memória, disco, serviços e containers.')];
        }
        if ($age === null) {
            return [$this->c('agent', 'server', 'Agente do servidor', Status::UNKNOWN, 'sem relatórios', 'O token está configurado, mas o agente ainda não enviou nenhum relatório.')];
        }
        $stale = $age > config('onibus.system_health.agent_stale_seconds');
        $checks[] = $this->c('agent', 'server', 'Agente do servidor', $stale ? Status::CRITICAL : Status::OK, $this->ago($age), $stale ? 'O agente parou de enviar. Os números abaixo são do último relatório.' : 'Relatórios chegando normalmente.');

        $cores = max(1, (int) ($h['cpu']['cores'] ?? 1));
        $checks[] = $this->c('cpu', 'server', 'Processador (CPU)', Status::threshold($h['cpu']['percent'] ?? null, $t['cpu_percent']), $this->pct($h['cpu']['percent'] ?? null), "{$cores} núcleos");
        $load = $h['load'][0] ?? null;
        $checks[] = $this->c('load', 'server', 'Carga (1 min)', Status::threshold($load !== null ? $load / $cores : null, $t['load_per_core']), $load !== null ? number_format($load, 2, ',', '.') : '—', 'Acima de '.$t['load_per_core'][0].' por núcleo indica fila de processos.');
        $checks[] = $this->c('memory', 'server', 'Memória', Status::threshold($h['memory']['percent'] ?? null, $t['memory_percent']), $this->pct($h['memory']['percent'] ?? null), $this->bytes($h['memory']['used'] ?? null).' de '.$this->bytes($h['memory']['total'] ?? null));
        if (($h['swap']['total'] ?? 0) > 0) {
            $checks[] = $this->c('swap', 'server', 'Swap', Status::threshold($h['swap']['percent'] ?? null, $t['swap_percent']), $this->pct($h['swap']['percent'] ?? null), 'Uso alto de swap deixa tudo lento.');
        }
        foreach ($h['disks'] ?? [] as $d) {
            $st = Status::worst([Status::threshold($d['percent'], $t['disk_percent']), Status::threshold($d['inodes_percent'], $t['disk_percent'])]);
            $checks[] = $this->c('disk:'.$d['mount'], 'server', 'Disco '.$d['mount'], $st, $this->pct($d['percent']), $this->bytes($d['used']).' de '.$this->bytes($d['total']).($d['inodes_percent'] !== null ? ' · inodes '.$this->pct($d['inodes_percent']) : ''));
        }
        if ($h['reboot_required'] ?? false) {
            $checks[] = $this->c('reboot', 'server', 'Reinício pendente', Status::WARNING, 'sim', 'O sistema operacional pede reinício (atualização de kernel ou bibliotecas). Agende uma janela.');
        }
        if (($h['updates']['security'] ?? null) !== null) {
            $sec = (int) $h['updates']['security'];
            $checks[] = $this->c('updates', 'server', 'Atualizações de segurança', $sec > 0 ? Status::WARNING : Status::OK, (string) $sec, ($h['updates']['pending'] ?? 0).' atualizações pendentes no total.');
        }
        foreach ($h['certificates'] ?? [] as $c) {
            $st = $c['error'] ? Status::CRITICAL : Status::threshold($c['days_left'], $t['cert_days_left'], false);
            $checks[] = $this->c('cert:'.$c['domain'], 'server', 'HTTPS '.$c['domain'], $st, $c['error'] ? 'erro' : ((int) $c['days_left']).' dias', $c['error'] ?: 'Certificado vence em '.$c['expires_at'].'.');
        }

        // Serviços do sistema e programas do Supervisor
        $expected = config('onibus.system_health.expected_services');
        foreach ($h['services'] ?? [] as $s) {
            $isExpected = in_array($s['name'], $expected, true);
            $st = $s['active'] === 'active' ? Status::OK : ($s['active'] === 'failed' || $isExpected ? Status::CRITICAL : Status::WARNING);
            $checks[] = $this->c('service:'.$s['name'], 'services', $s['name'], $st, $s['active'], $s['since'] ? 'Desde '.$s['since'] : '');
        }
        foreach ($h['programs'] ?? [] as $p) {
            $st = $p['state'] === 'RUNNING' ? Status::OK : (in_array($p['state'], ['STARTING', 'BACKOFF'], true) ? Status::WARNING : Status::CRITICAL);
            $checks[] = $this->c('program:'.$p['name'], 'services', $p['name'].' (Supervisor)', $st, strtolower($p['state']), $p['detail'] ?? '');
        }
        foreach ($h['timers'] ?? [] as $tm) {
            $checks[] = $this->c('timer:'.$tm['name'], 'services', $tm['name'], $tm['result'] && $tm['result'] !== 'success' ? Status::WARNING : Status::OK, $tm['result'] ?? '—', $tm['last_trigger'] ? 'Última execução: '.$tm['last_trigger'] : 'Ainda não executou.');
        }

        // Containers (AzuraCast e outros)
        foreach ($h['containers'] ?? [] as $c) {
            $st = $c['state'] !== 'running' ? Status::CRITICAL
                : ($c['health'] === 'unhealthy' ? Status::CRITICAL : ($c['health'] === 'starting' || $c['restart_count'] > 3 ? Status::WARNING : Status::OK));
            $checks[] = $this->c('container:'.$c['name'], 'containers', $c['name'], $st, $c['health'] ?: $c['state'], trim(($c['status'] ?? '').($c['restart_count'] ? " · {$c['restart_count']} reinícios" : '')));
        }

        // Erros nas últimas linhas de log dos containers
        $withErrors = [];
        foreach ($h['containers'] ?? [] as $c) {
            $n = count(array_filter($c['logs'] ?? [], fn ($l) => in_array(LogReader::guessLevel((string) $l), ['error', 'critical'], true)));
            if ($n > 0) {
                $withErrors[] = "{$c['name']} ({$n})";
            }
        }
        if (! empty($h['containers']) && collect($h['containers'])->contains(fn ($c) => ! empty($c['logs']))) {
            $checks[] = $this->c('container_logs', 'containers', 'Erros nos logs dos containers', $withErrors ? Status::WARNING : Status::OK, $withErrors ? count($withErrors).' container(s)' : 'nenhum', $withErrors ? 'Nas últimas linhas: '.implode(', ', array_slice($withErrors, 0, 8)).'. Veja na aba Logs.' : 'Nada de erro nas últimas linhas de cada container.');
        }

        // Quanto o Docker ocupa no disco
        if ($dd = $h['docker_disk'] ?? null) {
            $total = ($dd['images']['size'] ?? 0) + ($dd['containers']['size'] ?? 0) + ($dd['volumes']['size'] ?? 0) + ($dd['build_cache']['size'] ?? 0);
            $free = ($dd['images']['reclaimable'] ?? 0) + ($dd['build_cache']['reclaimable'] ?? 0);
            $checks[] = $this->c('docker_disk', 'containers', 'Disco usado pelo Docker', Status::INFO, $this->bytes($total),
                'Imagens '.$this->bytes($dd['images']['size'] ?? null).' · volumes '.$this->bytes($dd['volumes']['size'] ?? null).' · cache de build '.$this->bytes($dd['build_cache']['size'] ?? null).($free > 0 ? ' · '.$this->bytes($free).' liberáveis (imagens sem uso e cache)' : ''));
        }

        // Journal do sistema (só na VPS)
        if (! empty($h['system_logs'])) {
            $errs = count(array_filter($h['system_logs'], fn ($e) => (LogReader::LEVELS[$e['level']] ?? 0) >= LogReader::LEVELS['error']));
            $checks[] = $this->c('system_logs', 'server', 'Erros do sistema (1 h)', $errs === 0 ? Status::OK : ($errs > 20 ? Status::CRITICAL : Status::WARNING), (string) $errs, 'Do journal do systemd: '.count($h['system_logs']).' avisos/erros na última hora. Veja na aba Logs.');
        }

        return $checks;
    }

    // ---------------------------------------------------------------- aplicação

    public function appChecks(): array
    {
        $t = config('onibus.system_health.thresholds');
        $checks = [];

        // Banco de dados
        try {
            $t0 = microtime(true);
            DB::select('select 1');
            $ms = (int) round((microtime(true) - $t0) * 1000);
            $checks[] = $this->c('database', 'app', 'Banco de dados', Status::threshold($ms, $t['db_latency_ms']), "{$ms} ms", $this->dbDetail());
        } catch (Throwable $e) {
            $checks[] = $this->c('database', 'app', 'Banco de dados', Status::CRITICAL, 'sem conexão', $this->short($e));
        }

        // Auditoria do banco (diária; detalhes em Saúde do Sistema → Banco de dados)
        $audit = Cache::get(DatabaseAuditor::CACHE_KEY);
        if (! $audit) {
            $checks[] = $this->c('db_audit', 'app', 'Auditoria do banco', Status::UNKNOWN, 'ainda não rodou', 'Roda todo dia às 04:45 ou pelo botão na aba Banco de dados (php artisan db:audit).');
        } else {
            $age = now()->diffInHours(Carbon::parse($audit['ran_at']));
            $st = $age > 48 ? Status::worst([$audit['status'], Status::WARNING]) : $audit['status'];
            $s = $audit['summary'];
            $checks[] = $this->c('db_audit', 'app', 'Auditoria do banco', $st,
                $s['critical'] ? "{$s['critical']} crítico(s)" : ($s['warning'] ? "{$s['warning']} atenção" : 'tudo certo'),
                'Última: '.Carbon::parse($audit['ran_at'])->timezone(config('app.timezone'))->format('d/m H:i').($age > 48 ? ' (atrasada: confira o agendador)' : ''));
        }

        // Redis (se algo do sistema usa)
        $usesRedis = config('queue.default') === 'redis' || config('cache.default') === 'redis' || config('session.driver') === 'redis' || config('onibus.tracking.live_store') === 'redis';
        if ($usesRedis) {
            try {
                $t0 = microtime(true);
                Redis::connection()->command('ping');
                $ms = (int) round((microtime(true) - $t0) * 1000);
                $mem = null;
                try {
                    $info = Redis::connection()->command('info', ['memory']);
                    $mem = $info['used_memory_human'] ?? ($info['Memory']['used_memory_human'] ?? null);
                } catch (Throwable) {
                }
                $checks[] = $this->c('redis', 'app', 'Redis', Status::threshold($ms, $t['redis_latency_ms']), "{$ms} ms", $mem ? "Memória usada: {$mem}" : '');
            } catch (Throwable $e) {
                $checks[] = $this->c('redis', 'app', 'Redis', Status::CRITICAL, 'sem conexão', $this->short($e).' Fila, cache e posições ao vivo dependem dele.');
            }
        }

        // Filas
        $pending = $this->queuePending();
        $checks[] = $this->c('queue', 'app', 'Fila de tarefas', $pending === null ? Status::UNKNOWN : Status::threshold($pending, $t['queue_pending']), $pending === null ? '—' : "{$pending} na fila", 'Driver: '.config('queue.default'));
        $failed = $this->failedJobs24h();
        $checks[] = $this->c('failed_jobs', 'app', 'Tarefas com falha (24 h)', $failed === null ? Status::UNKNOWN : Status::threshold($failed, $t['failed_jobs_24h']), $failed === null ? '—' : (string) $failed, 'Veja e reenvie na aba Fila.');
        $horizon = $this->horizonStatus();
        if ($horizon !== null) {
            $checks[] = $this->c('horizon', 'app', 'Horizon (processa a fila)', $horizon === 'running' ? Status::OK : ($horizon === 'paused' ? Status::WARNING : Status::CRITICAL), $horizon, $horizon === 'inactive' ? 'Nenhum processo do Horizon ativo: as tarefas não estão sendo processadas.' : '');
        }

        // Agendador
        $beat = Cache::get(self::SCHEDULER_KEY);
        $age = $beat ? (int) abs(now()->diffInSeconds($beat)) : null;
        $checks[] = $this->c('scheduler', 'app', 'Agendador (tarefas automáticas)', $age === null ? Status::CRITICAL : ($age > 300 ? Status::CRITICAL : ($age > 150 ? Status::WARNING : Status::OK)), $age === null ? 'nunca rodou' : $this->ago($age), 'Expira sessões, agrega audiência, publica matérias agendadas e vigia a rádio.');

        // Reverb (tempo real)
        $r = config('onibus.system_health.reverb_probe');
        $t0 = microtime(true);
        $sock = @fsockopen($r['host'], $r['port'], $errno, $errstr, 1.0);
        if ($sock) {
            fclose($sock);
            $checks[] = $this->c('reverb', 'app', 'Reverb (tempo real)', Status::OK, (int) round((microtime(true) - $t0) * 1000).' ms', "Porta {$r['host']}:{$r['port']} aceitando conexões.");
        } else {
            $checks[] = $this->c('reverb', 'app', 'Reverb (tempo real)', Status::CRITICAL, 'fora do ar', "Sem resposta em {$r['host']}:{$r['port']}. Mapa ao vivo e salas de bate-papo param de atualizar.");
        }

        // Armazenamento local
        $dir = storage_path('app');
        $probe = $dir.'/.health-'.getmypid();
        $writable = @file_put_contents($probe, 'ok') !== false;
        @unlink($probe);
        $free = @disk_free_space($dir);
        $total = @disk_total_space($dir);
        $used = $free !== false && $total ? (1 - $free / $total) * 100 : null;
        $checks[] = $this->c('storage', 'app', 'Armazenamento (storage)', ! $writable ? Status::CRITICAL : Status::threshold($used, $t['disk_percent']), $writable ? $this->pct($used) : 'sem escrita', $writable ? $this->bytes($free ?: null).' livres' : 'O PHP não consegue gravar em storage/. Verifique dono e permissões.');

        // Erros no log
        $errors = $this->logs->recentErrors(24);
        if ($errors !== null) {
            $checks[] = $this->c('log_errors', 'app', 'Erros no log (24 h)', $errors === 0 ? Status::OK : ($errors > 50 ? Status::CRITICAL : Status::WARNING), (string) $errors, 'Veja na aba Logs.');
        }

        // Configuração
        $prod = app()->environment('production');
        if ($prod && config('app.debug')) {
            $checks[] = $this->c('debug', 'app', 'Modo de depuração', Status::CRITICAL, 'ligado', 'APP_DEBUG=true em produção expõe detalhes internos nas páginas de erro. Desligue.');
        }
        if (! config('app.key')) {
            $checks[] = $this->c('app_key', 'app', 'Chave da aplicação', Status::CRITICAL, 'ausente', 'Gere com php artisan key:generate.');
        }
        if ($prod && ! app()->configurationIsCached()) {
            $checks[] = $this->c('config_cache', 'app', 'Cache de configuração', Status::WARNING, 'desligado', 'Rode php artisan optimize no deploy.');
        }
        $missing = array_values(array_filter(['pdo_pgsql', 'mbstring', 'intl', 'bcmath', 'curl', 'zip', 'gd', 'redis', 'pcntl'], fn ($x) => ! extension_loaded($x)));
        $checks[] = $this->c('php_ext', 'app', 'Extensões do PHP', $missing ? Status::WARNING : Status::OK, $missing ? count($missing).' faltando' : 'ok', $missing ? 'Faltando: '.implode(', ', $missing) : 'PHP '.PHP_VERSION);
        if ($prod && function_exists('opcache_get_status')) {
            $oc = @opcache_get_status(false);
            $checks[] = $this->c('opcache', 'app', 'OPcache', ($oc['opcache_enabled'] ?? false) ? Status::OK : Status::WARNING, ($oc['opcache_enabled'] ?? false) ? 'ligado' : 'desligado', 'Sem OPcache o PHP fica bem mais lento.');
        }

        return $checks;
    }

    public function radioChecks(): array
    {
        try {
            $stations = RadioStation::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('id')->get();
        } catch (Throwable) {
            return [];
        }
        if ($stations->isEmpty()) {
            return [$this->c('radio', 'radio', 'Rádio da Quebrada', Status::INFO, 'não cadastrada', 'Cadastre a estação em Rádio web.')];
        }
        $map = ['online' => Status::OK, 'offline' => Status::CRITICAL, 'unreachable' => Status::CRITICAL, 'unknown' => Status::UNKNOWN];
        $labels = ['online' => 'no ar', 'offline' => 'fora do ar', 'unreachable' => 'AzuraCast sem resposta', 'unknown' => 'sem verificação'];
        $checks = [];
        $oldest = null;
        foreach ($stations as $i => $s) {
            $age = $s->health_checked_at ? (int) abs(now()->diffInSeconds($s->health_checked_at)) : null;
            $oldest = $age !== null ? max($oldest ?? 0, $age) : $oldest;
            $detail = ! $s->hasAzuraCast() ? 'Sem AzuraCast ligado: só a URL de streaming cadastrada.'
                : ($s->offline_since ? 'Fora do ar desde '.$s->offline_since->format('d/m H:i').'.' : ($age !== null ? 'Verificado '.$this->ago($age).'.' : ''));
            $checks[] = $this->c($i === 0 ? 'radio' : 'radio_'.$s->id, 'radio', 'Transmissão: '.$s->name,
                $s->hasAzuraCast() ? ($map[$s->health_status] ?? Status::UNKNOWN) : Status::INFO,
                $s->hasAzuraCast() ? ($labels[$s->health_status] ?? $s->health_status) : 'sem AzuraCast', $detail);
        }
        if ($oldest !== null && $oldest > 300) {
            $checks[] = $this->c('radio_monitor', 'radio', 'Vigia da rádio', Status::WARNING, 'atrasado', 'A verificação automática não roda há '.$this->ago($oldest).'. Confira o agendador.');
        }

        return $checks;
    }

    public function integrationChecks(): array
    {
        $items = [
            ['google_login', 'Login com Google', filled(config('services.google.client_id')) && filled(config('services.google.client_secret'))],
            ['webpush', 'Notificações (Web Push)', filled(config('services.webpush.public_key')) && filled(config('services.webpush.private_key'))],
            ['mail', 'E-mail', ! in_array(config('mail.default'), [null, 'log', 'array'], true)],
            ['payments', 'Pagamentos (anunciantes)', config('services.payments.provider') === 'asaas' && filled(config('services.asaas.api_key'))],
            ['adsense', 'Google AdSense', filled(config('services.adsense.client_id'))],
            ['media_s3', 'Armazenamento externo (S3)', config('onibus.media.disk') === 's3' && filled(config('filesystems.disks.s3.bucket'))],
            ['turn', 'Servidor TURN (chamadas)', (bool) config('services.webrtc.enabled') && filled(config('services.webrtc.turn_url'))],
        ];

        return array_map(fn ($i) => $this->c('integration:'.$i[0], 'integrations', $i[1], Status::INFO, $i[2] ? 'configurada' : 'não configurada', $i[2] ? 'Credenciais presentes. Isso não confirma que funcionam: teste com credenciais reais.' : 'Sem credenciais no .env.'), $items);
    }

    // ---------------------------------------------------------------- apoio

    public function appInfo(): array
    {
        return [
            'name' => config('app.name'),
            'env' => app()->environment(),
            'debug' => (bool) config('app.debug'),
            'php' => PHP_VERSION,
            'laravel' => app()->version(),
            'timezone' => config('app.timezone'),
            'queue' => config('queue.default'),
            'cache' => config('cache.default'),
            'version' => config('onibus.system_health.app_version'),
            'config_cached' => app()->configurationIsCached(),
            'routes_cached' => app()->routesAreCached(),
            'memory_limit' => ini_get('memory_limit'),
            'upload_max' => ini_get('upload_max_filesize'),
        ];
    }

    public function queuePending(): ?int
    {
        try {
            if (config('queue.default') === 'redis') {
                $queues = array_unique([config('queue.connections.redis.queue', 'default'), 'default', 'notifications', 'media']);

                return (int) array_sum(array_map(fn ($q) => (int) Redis::connection(config('queue.connections.redis.connection', 'default'))->command('llen', ['queues:'.$q]), $queues));
            }
            if (config('queue.default') === 'database' && Schema::hasTable('jobs')) {
                return DB::table('jobs')->count();
            }

            return 0;
        } catch (Throwable) {
            return null;
        }
    }

    public function failedJobs24h(): ?int
    {
        try {
            return Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count() : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function horizonStatus(): ?string
    {
        $repo = 'Laravel\\Horizon\\Contracts\\MasterSupervisorRepository';
        if (config('queue.default') !== 'redis' || ! interface_exists($repo)) {
            return null;
        }
        try {
            $masters = app($repo)->all();
            if (! $masters) {
                return 'inactive';
            }

            return collect($masters)->every(fn ($m) => $m->status === 'paused') ? 'paused' : 'running';
        } catch (Throwable) {
            return null;
        }
    }

    private function dbDetail(): string
    {
        try {
            $driver = DB::connection()->getDriverName();
            $version = match ($driver) {
                'mysql', 'mariadb' => DB::selectOne('select version() as v')->v,
                'pgsql' => DB::selectOne('show server_version')->server_version,
                'sqlite' => DB::selectOne('select sqlite_version() as v')->v,
                default => '',
            };
            $size = match ($driver) {
                'mysql', 'mariadb' => DB::selectOne('select sum(data_length + index_length) as s from information_schema.tables where table_schema = database()')->s,
                'pgsql' => DB::selectOne('select pg_database_size(current_database()) as s')->s,
                default => null,
            };
            $conn = match ($driver) {
                'pgsql' => DB::selectOne('select count(*) as n from pg_stat_activity where datname = current_database()')->n ?? null,
                'mysql', 'mariadb' => DB::selectOne("show status like 'Threads_connected'")->Value ?? null,
                default => null,
            };

            return trim("{$driver} {$version}".($size ? ' · '.$this->bytes((float) $size) : '').($conn ? " · {$conn} conexões" : ''));
        } catch (Throwable) {
            return '';
        }
    }

    public function c(string $key, string $group, string $label, string $status, string $value, string $detail = ''): array
    {
        return compact('key', 'group', 'label', 'status', 'value', 'detail');
    }

    private function pct(?float $v): string
    {
        return $v === null ? '—' : number_format($v, 1, ',', '.').'%';
    }

    public function bytes(?float $b): string
    {
        if ($b === null) {
            return '—';
        }
        $u = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        while ($b >= 1024 && $i < 4) {
            $b /= 1024;
            $i++;
        }

        return number_format($b, $i ? 1 : 0, ',', '.').' '.$u[$i];
    }

    private function ago(int $s): string
    {
        return $s < 90 ? "há {$s} s" : ($s < 5400 ? 'há '.round($s / 60).' min' : ($s < 172800 ? 'há '.round($s / 3600).' h' : 'há '.round($s / 86400).' dias'));
    }

    private function short(Throwable $e): string
    {
        return mb_substr(SecretMasker::mask($e->getMessage()), 0, 200);
    }
}
