<?php

namespace App\Domains\SystemHealth\Services;

use App\Domains\SystemHealth\Support\SecretMasker;
use Illuminate\Support\Facades\Cache;

/**
 * Guarda o último relatório do agente do servidor (VPS, serviços, containers, uso de disco do
 * Docker e journal). O relatório é saneado aqui: só os campos conhecidos, textos curtos e
 * linhas de log mascaradas.
 */
class HostAgentStore
{
    private const KEY = 'health:host:latest';

    public const MAX_LOG_LINES = 200;

    public function store(array $p): array
    {
        $str = fn ($v, $n = 120) => is_scalar($v) ? mb_substr((string) $v, 0, $n) : null;
        $num = fn ($v) => is_numeric($v) ? (float) $v : null;
        $list = fn ($v, $n = 100) => is_array($v) ? array_slice(array_values(array_filter($v, 'is_array')), 0, $n) : [];

        $clean = [
            'received_at' => now()->toIso8601String(),
            'agent_version' => $str($p['agent_version'] ?? null, 20),
            'hostname' => $str($p['hostname'] ?? null, 80),
            'os' => $str($p['os'] ?? null),
            'kernel' => $str($p['kernel'] ?? null),
            'uptime_seconds' => $num($p['uptime_seconds'] ?? null),
            'cpu' => ['percent' => $num($p['cpu']['percent'] ?? null), 'cores' => (int) ($p['cpu']['cores'] ?? 0) ?: null, 'model' => $str($p['cpu']['model'] ?? null)],
            'load' => array_map($num, array_slice((array) ($p['load'] ?? []), 0, 3)),
            'memory' => array_map($num, array_intersect_key((array) ($p['memory'] ?? []), array_flip(['total', 'used', 'available', 'percent']))),
            'swap' => array_map($num, array_intersect_key((array) ($p['swap'] ?? []), array_flip(['total', 'used', 'percent']))),
            'disks' => array_map(fn ($d) => [
                'mount' => $str($d['mount'] ?? null, 200), 'fs' => $str($d['fs'] ?? null, 40),
                'total' => $num($d['total'] ?? null), 'used' => $num($d['used'] ?? null),
                'percent' => $num($d['percent'] ?? null), 'inodes_percent' => $num($d['inodes_percent'] ?? null),
            ], $list($p['disks'] ?? [], 20)),
            'network' => ['rx_bps' => $num($p['network']['rx_bps'] ?? null), 'tx_bps' => $num($p['network']['tx_bps'] ?? null)],
            'services' => array_map(fn ($s) => ['name' => $str($s['name'] ?? null, 80), 'active' => $str($s['active'] ?? 'unknown', 20), 'since' => $str($s['since'] ?? null, 40)], $list($p['services'] ?? [], 40)),
            'programs' => array_map(fn ($s) => ['name' => $str($s['name'] ?? null, 80), 'state' => $str($s['state'] ?? 'UNKNOWN', 20), 'detail' => $str($s['detail'] ?? null, 160)], $list($p['programs'] ?? [], 40)),
            'containers' => array_map(fn ($c) => [
                'name' => $str($c['name'] ?? null, 120), 'image' => $str($c['image'] ?? null, 200),
                'state' => $str($c['state'] ?? null, 20), 'status' => $str($c['status'] ?? null, 120),
                'health' => $str($c['health'] ?? null, 20), 'restart_count' => (int) ($c['restart_count'] ?? 0),
                'cpu_percent' => $num($c['cpu_percent'] ?? null), 'mem_percent' => $num($c['mem_percent'] ?? null),
                'mem_usage' => $str($c['mem_usage'] ?? null, 60), 'started_at' => $str($c['started_at'] ?? null, 40),
                'exit_code' => is_numeric($c['exit_code'] ?? null) ? (int) $c['exit_code'] : null,
                'compose_service' => $str($c['compose_service'] ?? null, 80),
                'logs' => array_map(fn ($l) => SecretMasker::mask(mb_substr((string) $l, 0, 500)), array_slice((array) ($c['logs'] ?? []), -self::MAX_LOG_LINES)),
            ], $list($p['containers'] ?? [], 80)),
            'docker_disk' => $this->dockerDisk($p['docker_disk'] ?? null),
            'system_logs' => array_map(fn ($e) => [
                'time' => $str($e['time'] ?? null, 40), 'unit' => $str($e['unit'] ?? null, 80),
                'level' => array_key_exists((string) ($e['level'] ?? ''), LogReader::LEVELS) ? (string) $e['level'] : 'info',
                'message' => SecretMasker::mask(mb_substr((string) ($e['message'] ?? ''), 0, 500)),
            ], $list($p['system_logs'] ?? [], 300)),
            'certificates' => array_map(fn ($c) => ['domain' => $str($c['domain'] ?? null, 200), 'days_left' => $num($c['days_left'] ?? null), 'expires_at' => $str($c['expires_at'] ?? null, 40), 'error' => $str($c['error'] ?? null, 200)], $list($p['certificates'] ?? [], 20)),
            'timers' => array_map(fn ($t) => ['name' => $str($t['name'] ?? null, 80), 'last_trigger' => $str($t['last_trigger'] ?? null, 40), 'result' => $str($t['result'] ?? null, 20)], $list($p['timers'] ?? [], 20)),
            'updates' => ['pending' => isset($p['updates']['pending']) ? (int) $p['updates']['pending'] : null, 'security' => isset($p['updates']['security']) ? (int) $p['updates']['security'] : null],
            'reboot_required' => (bool) ($p['reboot_required'] ?? false),
        ];
        Cache::forever(self::KEY, $clean);

        return $clean;
    }

    /** Uso de disco do Docker (imagens, containers, volumes, cache de build); só números e nomes de volume. */
    private function dockerDisk(mixed $d): ?array
    {
        if (! is_array($d)) {
            return null;
        }
        $part = fn ($x, array $keys) => array_map(fn ($v) => is_numeric($v) ? (float) $v : null, array_intersect_key(is_array($x) ? $x : [], array_flip($keys)));
        $volumes = is_array($d['volumes']['items'] ?? null) ? array_slice(array_values(array_filter($d['volumes']['items'], 'is_array')), 0, 15) : [];

        return [
            'images' => $part($d['images'] ?? null, ['count', 'size', 'reclaimable']),
            'containers' => $part($d['containers'] ?? null, ['count', 'size']),
            'volumes' => [...$part($d['volumes'] ?? null, ['count', 'size']), 'items' => array_map(fn ($v) => ['name' => mb_substr((string) ($v['name'] ?? ''), 0, 120), 'size' => is_numeric($v['size'] ?? null) ? (float) $v['size'] : null], $volumes)],
            'build_cache' => $part($d['build_cache'] ?? null, ['count', 'size', 'reclaimable']),
        ];
    }

    public function latest(): ?array
    {
        return Cache::get(self::KEY);
    }

    /** Idade do último relatório em segundos (null = nunca recebeu). */
    public function age(): ?int
    {
        $l = $this->latest();

        return $l ? (int) abs(now()->diffInSeconds($l['received_at'])) : null;
    }
}
