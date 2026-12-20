<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\SystemHealth\Services\DatabaseAuditor;
use App\Domains\SystemHealth\Services\HealthChecker;
use App\Domains\SystemHealth\Services\HealthRecorder;
use App\Domains\SystemHealth\Services\LogReader;
use App\Domains\SystemHealth\Support\SecretMasker;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** "Saúde do Sistema" — só superadmin (mostra infraestrutura e logs). */
class SystemHealthController extends Controller
{
    public function __construct(
        private readonly HealthChecker $checker,
        private readonly HealthRecorder $recorder,
        private readonly LogReader $logs,
        private readonly AuditLogger $audit,
    ) {}

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()->hasRole(RoleSlug::SuperAdmin), 403, 'Só o superadministrador vê a Saúde do Sistema.');
    }

    /** GET /api/v1/admin/system-health */
    public function overview(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        return response()->json(['data' => Cache::remember('health:overview', 15, fn () => $this->checker->overview())]);
    }

    /** GET /api/v1/admin/system-health/database — último resultado da auditoria do banco. */
    public function database(Request $request, DatabaseAuditor $auditor): JsonResponse
    {
        $this->authorizeAdmin($request);

        return response()->json(['data' => $auditor->latest()]);
    }

    /** POST /api/v1/admin/system-health/database/run — roda a auditoria agora. */
    public function databaseRun(Request $request, DatabaseAuditor $auditor): JsonResponse
    {
        $this->authorizeAdmin($request);
        $r = $auditor->run();
        Cache::forget('health:overview');
        $this->audit->log('system_health.db_audit', null, ['status' => $r['status'], 'duration_ms' => $r['duration_ms']], $request->user()->id);

        return response()->json(['data' => $r]);
    }

    /** GET /api/v1/admin/system-health/history?hours=24 */
    public function history(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);
        $d = $request->validate(['hours' => ['nullable', 'integer', 'min:1', 'max:'.(24 * (int) config('onibus.system_health.history_days'))]]);

        return response()->json(['data' => $this->recorder->history((int) ($d['hours'] ?? 24))]);
    }

    /** GET /api/v1/admin/system-health/events */
    public function events(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        return response()->json(['data' => DB::table('system_health_events')->orderByDesc('id')->limit(200)->get()]);
    }

    /** GET /api/v1/admin/system-health/logs/files */
    public function logFiles(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        return response()->json(['data' => array_values(array_map(fn ($f) => array_diff_key($f, ['path' => 1, 'agent_key' => 1]), $this->logs->files()))]);
    }

    /** GET /api/v1/admin/system-health/logs?file=&level=&q=&limit= */
    public function logs(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);
        $d = $request->validate([
            'file' => ['nullable', 'string', 'size:16'],
            'level' => ['nullable', Rule::in(array_keys(LogReader::LEVELS))],
            'q' => ['nullable', 'string', 'max:120'],
            'limit' => ['nullable', 'integer', 'min:10', 'max:500'],
        ]);
        $files = $this->logs->files();
        $file = $d['file'] ?? array_key_first($files);
        abort_unless($file && isset($files[$file]), 404, 'Arquivo de log não encontrado.');
        $this->audit->log('system_health.logs_viewed', null, ['file' => $files[$file]['name'], 'level' => $d['level'] ?? null, 'q' => isset($d['q']) ? SecretMasker::mask($d['q']) : null], $request->user()->id);

        return response()->json(['data' => [...$this->logs->read($file, $d['level'] ?? null, $d['q'] ?? null, (int) ($d['limit'] ?? 200)), 'file' => array_diff_key($files[$file], ['path' => 1, 'agent_key' => 1])]]);
    }

    /** GET /api/v1/admin/system-health/failed-jobs */
    public function failedJobs(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);
        $rows = DB::table('failed_jobs')->orderByDesc('failed_at')->limit(100)->get(['uuid', 'connection', 'queue', 'payload', 'exception', 'failed_at']);

        return response()->json(['data' => $rows->map(fn ($r) => [
            'uuid' => $r->uuid,
            'queue' => $r->queue,
            'connection' => $r->connection,
            'job' => json_decode($r->payload, true)['displayName'] ?? 'Tarefa',
            'error' => SecretMasker::mask(mb_substr(strtok($r->exception, "\n") ?: '', 0, 500)),
            'trace' => SecretMasker::mask(mb_substr($r->exception, 0, 6000)),
            'failed_at' => $r->failed_at,
        ])]);
    }

    /** POST /api/v1/admin/system-health/failed-jobs/{uuid}/retry */
    public function retryJob(Request $request, string $uuid): Response
    {
        $this->authorizeAdmin($request);
        abort_unless(DB::table('failed_jobs')->where('uuid', $uuid)->exists(), 404);
        Artisan::call('queue:retry', ['id' => [$uuid]]);
        $this->audit->log('system_health.job_retried', null, ['uuid' => $uuid], $request->user()->id);

        return response()->noContent();
    }

    /** DELETE /api/v1/admin/system-health/failed-jobs/{uuid} */
    public function forgetJob(Request $request, string $uuid): Response
    {
        $this->authorizeAdmin($request);
        abort_unless(DB::table('failed_jobs')->where('uuid', $uuid)->delete() > 0, 404);
        $this->audit->log('system_health.job_forgotten', null, ['uuid' => $uuid], $request->user()->id);

        return response()->noContent();
    }
}
