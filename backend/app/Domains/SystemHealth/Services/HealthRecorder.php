<?php

namespace App\Domains\SystemHealth\Services;

use App\Domains\SystemHealth\Support\Status;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Roda a cada minuto pelo agendador: grava a série histórica, registra mudanças de estado de
 * cada verificação e escreve no log quando algo fica crítico (o log alimenta qualquer alerta
 * externo que vocês já usem).
 */
class HealthRecorder
{
    private const STATES = 'health:states';

    public function __construct(private readonly HealthChecker $checker, private readonly HostAgentStore $host) {}

    public function record(): array
    {
        $o = $this->checker->overview();
        $by = collect($o['checks'])->keyBy('key');
        $h = $o['host'];
        $fresh = $h && ($o['agent']['age_seconds'] ?? PHP_INT_MAX) <= $o['agent']['stale_after'];
        $containers = $fresh ? collect($h['containers'] ?? []) : null;
        $db = $by['database']['value'] ?? null;

        DB::table('system_health_snapshots')->insert([
            'taken_at' => now(),
            'status' => $o['status'],
            'cpu_percent' => $fresh ? ($h['cpu']['percent'] ?? null) : null,
            'memory_percent' => $fresh ? ($h['memory']['percent'] ?? null) : null,
            'disk_percent' => $fresh ? collect($h['disks'] ?? [])->max('percent') : null,
            'load1' => $fresh ? ($h['load'][0] ?? null) : null,
            'containers_running' => $containers?->where('state', 'running')->count(),
            'containers_total' => $containers?->count(),
            'db_latency_ms' => $db && preg_match('/^(\d+) ms$/', $db, $m) ? (int) $m[1] : null,
            'queue_pending' => $this->checker->queuePending(),
            'net_rx_bps' => $fresh && isset($h['network']['rx_bps']) ? (int) $h['network']['rx_bps'] : null,
            'net_tx_bps' => $fresh && isset($h['network']['tx_bps']) ? (int) $h['network']['tx_bps'] : null,
        ]);

        // Mudanças de estado (ignora "info": integrações não mudam sozinhas)
        $previous = Cache::get(self::STATES, []);
        $current = [];
        foreach ($o['checks'] as $c) {
            if ($c['status'] === Status::INFO) {
                continue;
            }
            $current[$c['key']] = $c['status'];
            $before = $previous[$c['key']] ?? null;
            if ($before !== null && $before !== $c['status']) {
                DB::table('system_health_events')->insert([
                    'check_key' => mb_substr($c['key'], 0, 80),
                    'from_status' => $before,
                    'to_status' => $c['status'],
                    'message' => mb_substr("{$c['label']}: {$c['value']}".($c['detail'] ? " — {$c['detail']}" : ''), 0, 500),
                    'created_at' => now(),
                ]);
                if ($c['status'] === Status::CRITICAL) {
                    Log::critical('Saúde do Sistema: '.$c['label'].' crítico', ['check' => $c['key'], 'value' => $c['value']]);
                } elseif ($before === Status::CRITICAL) {
                    Log::notice('Saúde do Sistema: '.$c['label'].' recuperado', ['check' => $c['key'], 'status' => $c['status']]);
                }
            }
        }
        // Verificações que sumiram (ex.: container removido) também viram evento
        foreach (array_diff_key($previous, $current) as $key => $before) {
            DB::table('system_health_events')->insert(['check_key' => mb_substr($key, 0, 80), 'from_status' => $before, 'to_status' => Status::UNKNOWN, 'message' => 'Verificação deixou de aparecer: '.$key, 'created_at' => now()]);
        }
        Cache::forever(self::STATES, $current);

        return $o;
    }

    /** Série histórica reduzida a no máximo $points pontos (média por intervalo). */
    public function history(int $hours, int $points = 240): array
    {
        $rows = DB::table('system_health_snapshots')->where('taken_at', '>=', now()->subHours($hours))->orderBy('taken_at')->get();
        if ($rows->isEmpty()) {
            return [];
        }
        $bucket = max(60, (int) ceil($hours * 3600 / $points));
        $avg = fn ($g, $k) => ($v = $g->pluck($k)->filter(fn ($x) => $x !== null)) ->isEmpty() ? null : round((float) $v->avg(), 1);
        $max = fn ($g, $k) => ($v = $g->pluck($k)->filter(fn ($x) => $x !== null))->isEmpty() ? null : (float) $v->max();

        return $rows->groupBy(fn ($r) => intdiv(strtotime((string) $r->taken_at), $bucket))->map(fn ($g) => [
            't' => gmdate('Y-m-d\TH:i:s\Z', strtotime((string) $g->first()->taken_at)),
            'status' => Status::worst($g->pluck('status')),
            'cpu' => $avg($g, 'cpu_percent'),
            'memory' => $avg($g, 'memory_percent'),
            'disk' => $max($g, 'disk_percent'),
            'load1' => $avg($g, 'load1'),
            'db_ms' => $avg($g, 'db_latency_ms'),
            'queue' => $max($g, 'queue_pending'),
            'rx_bps' => $avg($g, 'net_rx_bps'),
            'tx_bps' => $avg($g, 'net_tx_bps'),
            'containers_down' => ($t = $max($g, 'containers_total')) !== null ? $t - (float) $g->min('containers_running') : null,
        ])->values()->all();
    }

    public function purge(): void
    {
        $days = (int) config('onibus.system_health.history_days');
        DB::table('system_health_snapshots')->where('taken_at', '<', now()->subDays($days))->delete();
        DB::table('system_health_events')->where('created_at', '<', now()->subDays(90))->delete();
    }
}
