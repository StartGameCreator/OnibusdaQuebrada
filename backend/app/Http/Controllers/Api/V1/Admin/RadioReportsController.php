<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Radio\Models\RadioStation;
use App\Http\Controllers\Controller;
use App\Integrations\AzuraCast\AzuraCastClient;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Fase 3 (parte 1): relatórios e logs da estação no AzuraCast.
 * LGPD: ouvintes só em números agregados (sem IP, navegador ou identificador); pedidos sem IP;
 * logs só para o superadministrador, com IPs mascarados e leitura auditada.
 */
class RadioReportsController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    private function client(Request $request, bool $superOnly = false): AzuraCastClient
    {
        $ok = $superOnly ? $request->user()->hasRole(RoleSlug::SuperAdmin) : $request->user()->hasRole(RoleSlug::RadioAdmin, RoleSlug::SuperAdmin);
        abort_unless($ok, 403);
        $st = RadioStation::resolveAdmin($request->input('station_id')) ?? abort(404, 'Cadastre a estação primeiro.');

        return AzuraCastClient::for($st);
    }

    /** GET history?start=AAAA-MM-DD&end=AAAA-MM-DD — músicas tocadas (máx. 31 dias) */
    public function history(Request $request): JsonResponse
    {
        $data = $request->validate(['start' => ['required', 'date_format:Y-m-d'], 'end' => ['required', 'date_format:Y-m-d', 'after_or_equal:start']]);
        $start = CarbonImmutable::parse($data['start'], AzuraCastClient::TIMEZONE)->startOfDay();
        $end = CarbonImmutable::parse($data['end'], AzuraCastClient::TIMEZONE)->endOfDay();
        abort_if($start->diffInDays($end) > 31, 422, 'Escolha no máximo 31 dias.');
        $rows = $this->client($request)->station('GET', 'history', ['start' => $start->toIso8601String(), 'end' => $end->toIso8601String()], 30);

        return response()->json(['data' => array_values(array_map(fn ($r) => [
            'played_at' => $r['played_at'] ?? null, 'duration' => $r['duration'] ?? null,
            'title' => $r['song']['title'] ?? '', 'artist' => $r['song']['artist'] ?? '', 'text' => $r['song']['text'] ?? '',
            'playlist' => $r['playlist'] ?? null, 'streamer' => $r['streamer'] ?? null, 'is_request' => (bool) ($r['is_request'] ?? false),
            'listeners_start' => $r['listeners_start'] ?? null, 'listeners_end' => $r['listeners_end'] ?? null, 'delta_total' => $r['delta_total'] ?? null,
        ], array_slice($rows, 0, 3000)))]);
    }

    /** GET listeners — só contagens: total, por ponto de transmissão, país, aparelho e tempo médio */
    public function listeners(Request $request): JsonResponse
    {
        $rows = $this->client($request)->station('GET', 'listeners', [], 20);
        $by = fn (callable $key) => collect($rows)->groupBy($key)->map->count()->sortDesc()->take(20)->all();

        return response()->json(['data' => [
            'total' => count($rows),
            'by_mount' => $by(fn ($r) => $r['mount_name'] ?? '—'),
            'by_country' => $by(fn ($r) => $r['location']['country'] ?? ($r['location']['description'] ?? 'Desconhecido')),
            'by_device' => $by(fn ($r) => ! empty($r['device']['is_mobile']) ? 'Celular' : (! empty($r['device']['is_bot']) ? 'Robô' : 'Computador/outro')),
            'avg_minutes' => count($rows) ? (int) round(collect($rows)->avg(fn ($r) => (int) ($r['connected_time'] ?? 0)) / 60) : 0,
        ]]);
    }

    /** GET overview/{report} — relatórios prontos do AzuraCast (já agregados) */
    public function overview(Request $request, string $report): JsonResponse
    {
        abort_unless(in_array($report, ['charts', 'best-and-worst', 'by-country', 'by-browser', 'by-client', 'by-stream', 'by-listening-time'], true), 404);
        $q = $request->validate(['start' => ['nullable', 'date_format:Y-m-d'], 'end' => ['nullable', 'date_format:Y-m-d']]);

        return response()->json(['data' => $this->client($request)->station('GET', 'reports/overview/'.$report, array_filter($q), 30)]);
    }

    /** GET requests-report — pedidos de música (sem IP de quem pediu) */
    public function requests(Request $request): JsonResponse
    {
        $rows = $this->client($request)->station('GET', 'reports/requests', ['rowCount' => 100], 20);
        $list = $rows['rows'] ?? $rows;

        return response()->json(['data' => array_values(array_map(fn ($r) => [
            'request_id' => $r['request_id'] ?? ($r['id'] ?? null), 'timestamp' => $r['timestamp'] ?? null, 'played_at' => $r['played_at'] ?? null,
            'song' => $r['track']['text'] ?? ($r['song']['text'] ?? ''), 'skip_delay' => $r['skip_delay'] ?? null,
        ], is_array($list) ? $list : []))]);
    }

    public function destroyRequest(Request $request, int $id): JsonResponse
    {
        $res = $this->client($request)->station('DELETE', 'reports/requests/'.$id);
        $this->audit->log('radio.request.deleted', null, ['request' => $id]);

        return response()->json(['data' => $res]);
    }

    public function clearRequests(Request $request): JsonResponse
    {
        $res = $this->client($request)->station('POST', 'reports/requests/clear');
        $this->audit->log('radio.requests.cleared');

        return response()->json(['data' => $res]);
    }

    // ── Logs (só superadministrador) ─────────────────────────────────────

    public function logs(Request $request): JsonResponse
    {
        $res = $this->client($request, true)->station('GET', 'logs');
        $list = $res['logs'] ?? $res;

        return response()->json(['data' => array_values(array_map(fn ($l) => ['key' => $l['key'] ?? '', 'name' => $l['name'] ?? ''], is_array($list) ? $list : []))]);
    }

    public function log(Request $request, string $key): JsonResponse
    {
        abort_unless(preg_match('/^[a-z0-9_\-]{1,60}$/', $key), 404);
        $res = $this->client($request, true)->station('GET', 'log/'.$key, ['position' => 0], 20);
        $this->audit->log('radio.log.viewed', null, ['log' => $key]);
        $text = (string) ($res['contents'] ?? '');
        // Mostra só o fim do log e mascara IPs de ouvintes (LGPD)
        $text = mb_substr($text, -60000);
        $text = preg_replace('/\b(\d{1,3})\.(\d{1,3})\.\d{1,3}\.\d{1,3}\b/', '$1.$2.x.x', $text);
        $text = preg_replace('/\b([0-9a-f]{1,4}:){2,7}[0-9a-f]{1,4}\b/i', '[IPv6]', (string) $text);

        return response()->json(['data' => ['contents' => $text]]);
    }
}
