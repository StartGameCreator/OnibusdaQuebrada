<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Radio\Models\RadioStation;
use App\Domains\Radio\Services\RadioHealthMonitor;
use App\Http\Controllers\Controller;
use App\Integrations\AzuraCast\AzuraCastClient;
use App\Integrations\AzuraCast\AzuraCastException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Painel da rádio usando o motor do AzuraCast: conexão, saúde, playlists e
 * agendamento, locutores (DJs ao vivo), biblioteca de músicas e controle da estação.
 */
class RadioAzuraCastController extends Controller
{
    public function __construct(private readonly AuditLogger $audit, private readonly RadioHealthMonitor $health) {}

    private function station(Request $request): RadioStation
    {
        abort_unless($request->user()->hasRole(RoleSlug::RadioAdmin, RoleSlug::SuperAdmin), 403);

        // Rádios por cidade: `station_id` (consulta ou corpo) escolhe a estação; sem ele, a padrão.
        return RadioStation::resolveAdmin($request->input('station_id')) ?? abort(404, 'Cadastre a estação primeiro.');
    }

    private function client(Request $request): AzuraCastClient
    {
        return AzuraCastClient::for($this->station($request));
    }

    /** GET /api/v1/admin/radio/azuracast — configuração (sem a chave), saúde e eventos recentes */
    public function show(Request $request): JsonResponse
    {
        $st = $this->station($request);

        return response()->json(['data' => [
            'base_url' => $st->azuracast_base_url,
            'station' => $st->azuracast_station,
            'has_api_key' => (bool) $st->azuracast_api_key,
            'auto_recover' => $st->auto_recover,
            'public_site_url' => $st->public_site_url,
            'health_status' => $st->health_status,
            'health_checked_at' => $st->health_checked_at?->toIso8601ZuluString(),
            'offline_since' => $st->offline_since?->toIso8601ZuluString(),
            'last_recovery_at' => $st->last_recovery_at?->toIso8601ZuluString(),
            'events' => $st->healthEvents()->limit(30)->get(['event', 'detail', 'created_at']),
        ]]);
    }

    /** PUT /api/v1/admin/radio/azuracast — salva e testa a conexão */
    public function update(Request $request): JsonResponse
    {
        $st = $this->station($request);
        $data = $request->validate([
            'station_id' => ['nullable', 'integer'],
            'base_url' => ['required', 'url', 'starts_with:https://', 'max:500'],
            'station' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9_-]+$/'],
            'api_key' => ['nullable', 'string', 'max:200'],
            'auto_recover' => ['sometimes', 'boolean'],
            'public_site_url' => ['nullable', 'url', 'starts_with:https://', 'max:255'],
        ]);
        $st->fill([
            'azuracast_base_url' => rtrim($data['base_url'], '/'),
            'azuracast_station' => $data['station'],
            'auto_recover' => $data['auto_recover'] ?? $st->auto_recover,
            'public_site_url' => $data['public_site_url'] ?? $st->public_site_url,
        ]);
        if (! empty($data['api_key'])) {
            $st->azuracast_api_key = $data['api_key']; // vazio = mantém a chave salva
        }
        $st->save();
        $this->audit->log('radio.azuracast.configured', $st);

        // Teste: dados públicos + (se houver chave) uma rota autenticada
        $client = AzuraCastClient::for($st);
        $test = ['public' => false, 'admin' => null, 'message' => null];
        try {
            $np = $client->nowPlaying(fresh: true);
            $test['public'] = true;
            if (! empty($np['station']['listen_url'])) {
                $st->update(['stream_url' => str_starts_with($np['station']['listen_url'], 'https://') ? $np['station']['listen_url'] : $st->stream_url]);
            }
            if ($st->azuracast_api_key) {
                $client->stationInfo();
                $test['admin'] = true;
            }
        } catch (AzuraCastException $e) {
            $test['message'] = $e->getMessage();
            if ($test['public']) {
                $test['admin'] = false;
            }
        }

        return response()->json(['data' => ['test' => $test]]);
    }

    /** GET /api/v1/admin/radio/azuracast/overview — no ar, ouvintes e fila */
    public function overview(Request $request): JsonResponse
    {
        $client = $this->client($request);

        return response()->json(['data' => [
            'now_playing' => $client->nowPlaying(fresh: true),
            'queue' => rescue(fn () => array_slice($client->queue(), 0, 10), [], report: false),
            'listeners' => rescue(fn () => count($client->listeners()), null, report: false),
        ]]);
    }

    /** POST /api/v1/admin/radio/azuracast/control {action: restart|skip|start|stop|reload|disconnect} */
    public function control(Request $request): JsonResponse
    {
        $st = $this->station($request);
        $action = $request->validate(['action' => ['required', Rule::in(['restart', ...AzuraCastClient::BACKEND_ACTIONS])]])['action'];
        $client = AzuraCastClient::for($st);
        $res = $action === 'restart' ? $client->restart() : $client->backend($action);
        $this->health->event($st, 'manual_action', "Ação: {$action}", $request->user()->id);
        $this->audit->log('radio.azuracast.control', $st, ['action' => $action]);

        return response()->json(['data' => $res]);
    }

    /** GET /api/v1/admin/radio/azuracast/status — Icecast (frontend) e Liquidsoap (backend) rodando? */
    public function status(Request $request): JsonResponse
    {
        $st = $this->station($request);
        $res = AzuraCastClient::for($st)->status();

        return response()->json(['data' => [
            // Api_StationServiceStatus (0.24): campos em camelCase
            'frontend_running' => (bool) ($res['frontendRunning'] ?? false),
            'backend_running' => (bool) ($res['backendRunning'] ?? false),
            'has_started' => (bool) ($res['stationHasStarted'] ?? false),
            'needs_restart' => (bool) ($res['stationNeedsRestart'] ?? false),
        ]]);
    }

    /** POST /api/v1/admin/radio/azuracast/frontend {action: start|stop|restart} — servidor de transmissão (Icecast) */
    public function frontend(Request $request): JsonResponse
    {
        $st = $this->station($request);
        $action = $request->validate(['action' => ['required', Rule::in(AzuraCastClient::FRONTEND_ACTIONS)]])['action'];
        $res = AzuraCastClient::for($st)->frontend($action);
        $this->health->event($st, 'manual_action', "Transmissão: {$action}", $request->user()->id);
        $this->audit->log('radio.azuracast.frontend', $st, ['action' => $action]);

        return response()->json(['data' => $res]);
    }

    /** GET /api/v1/admin/radio/azuracast/profile — perfil da estação no AzuraCast (só os campos editáveis daqui) */
    public function profile(Request $request): JsonResponse
    {
        $res = $this->client($request)->profile();

        return response()->json(['data' => array_intersect_key($res, array_flip([...AzuraCastClient::PROFILE_FIELDS, 'short_name', 'is_enabled']))]);
    }

    /** PUT /api/v1/admin/radio/azuracast/profile — nome, fuso, pedidos, página pública, locutores, HLS… */
    public function updateProfile(Request $request): JsonResponse
    {
        $st = $this->station($request);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
            'genre' => ['nullable', 'string', 'max:100'],
            'url' => ['nullable', 'url', 'starts_with:https://', 'max:255'],
            'timezone' => ['sometimes', 'timezone:all'],
            'enable_requests' => ['sometimes', 'boolean'],
            'request_delay' => ['nullable', 'integer', 'between:0,1440'],
            'request_threshold' => ['nullable', 'integer', 'between:0,1440'],
            'enable_public_page' => ['sometimes', 'boolean'],
            'enable_on_demand' => ['sometimes', 'boolean'],
            'enable_on_demand_download' => ['sometimes', 'boolean'],
            'enable_streamers' => ['sometimes', 'boolean'],
            'disconnect_deactivate_streamer' => ['nullable', 'integer', 'between:0,1440'],
            'enable_hls' => ['sometimes', 'boolean'],
            'api_history_items' => ['sometimes', 'integer', 'between:0,30'],
        ]);
        $client = AzuraCastClient::for($st);
        $client->updateProfile($data);
        $this->audit->log('radio.azuracast.profile', $st, ['fields' => array_keys($data)]);

        return response()->json(['data' => array_intersect_key($client->profile(), array_flip([...AzuraCastClient::PROFILE_FIELDS, 'short_name', 'is_enabled']))]);
    }

    // ── Playlists e agendamento ──────────────────────────────────────────────

    public function playlists(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->client($request)->playlists()]);
    }

    public function storePlaylist(Request $request): JsonResponse
    {
        $client = $this->client($request);
        $res = $client->createPlaylist($this->playlistData($request));
        $this->audit->log('radio.playlist.created', null, ['name' => $res['name'] ?? null]);

        return response()->json(['data' => $res], 201);
    }

    public function updatePlaylist(Request $request, int $playlist): JsonResponse
    {
        $client = $this->client($request);
        $res = $client->updatePlaylist($playlist, $this->playlistData($request));
        $this->audit->log('radio.playlist.updated', null, ['playlist' => $playlist]);

        return response()->json(['data' => $res]);
    }

    public function togglePlaylist(Request $request, int $playlist): JsonResponse
    {
        return response()->json(['data' => $this->client($request)->togglePlaylist($playlist)]);
    }

    public function destroyPlaylist(Request $request, int $playlist): JsonResponse
    {
        $res = $this->client($request)->deletePlaylist($playlist);
        $this->audit->log('radio.playlist.deleted', null, ['playlist' => $playlist]);

        return response()->json(['data' => $res]);
    }

    /** Campos de StationPlaylist + StationSchedule (start_time/end_time em HHMM; days ISO 1=seg..7=dom). */
    private function playlistData(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'type' => ['required', Rule::in(AzuraCastClient::PLAYLIST_TYPES)],
            'order' => ['required', Rule::in(AzuraCastClient::PLAYLIST_ORDERS)],
            'is_enabled' => ['sometimes', 'boolean'],
            'is_jingle' => ['sometimes', 'boolean'],
            'weight' => ['nullable', 'integer', 'between:1,25'],
            'play_per_songs' => ['nullable', 'integer', 'between:0,500'],
            'play_per_minutes' => ['nullable', 'integer', 'between:0,1440'],
            'include_in_requests' => ['sometimes', 'boolean'],
            'avoid_duplicates' => ['sometimes', 'boolean'],
            'schedule_items' => ['nullable', 'array', 'max:20'],
            'schedule_items.*.start_time' => ['required', 'integer', 'between:0,2359'],
            'schedule_items.*.end_time' => ['required', 'integer', 'between:0,2359'],
            'schedule_items.*.days' => ['nullable', 'array'],
            'schedule_items.*.days.*' => ['integer', 'between:1,7'],
            'schedule_items.*.loop_once' => ['sometimes', 'boolean'],
        ]);
        $data['source'] = 'songs';

        return $data;
    }

    // ── Locutores (DJs ao vivo) ─────────────────────────────────────────────

    public function streamers(Request $request): JsonResponse
    {
        $rows = $this->client($request)->streamers();

        // Nunca devolve senha ao navegador
        return response()->json(['data' => array_map(fn ($s) => collect($s)->except(['streamer_password'])->all(), $rows)]);
    }

    public function storeStreamer(Request $request): JsonResponse
    {
        $client = $this->client($request);
        $res = $client->createStreamer($this->streamerData($request, true));
        $this->audit->log('radio.streamer.created', null, ['username' => $request->input('streamer_username')]);

        return response()->json(['data' => collect($res)->except(['streamer_password'])->all()], 201);
    }

    public function updateStreamer(Request $request, int $streamer): JsonResponse
    {
        $client = $this->client($request);
        $res = $client->updateStreamer($streamer, $this->streamerData($request, false));
        $this->audit->log('radio.streamer.updated', null, ['streamer' => $streamer]);

        return response()->json(['data' => collect($res)->except(['streamer_password'])->all()]);
    }

    public function destroyStreamer(Request $request, int $streamer): JsonResponse
    {
        $res = $this->client($request)->deleteStreamer($streamer);
        $this->audit->log('radio.streamer.deleted', null, ['streamer' => $streamer]);

        return response()->json(['data' => $res]);
    }

    private function streamerData(Request $request, bool $creating): array
    {
        $data = $request->validate([
            'streamer_username' => ['required', 'alpha_dash', 'max:50'],
            'streamer_password' => [$creating ? 'required' : 'nullable', 'string', 'min:10', 'max:100'],
            'display_name' => ['nullable', 'string', 'max:100'],
            'comments' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'enforce_schedule' => ['sometimes', 'boolean'],
            'schedule_items' => ['nullable', 'array', 'max:20'],
            'schedule_items.*.start_time' => ['required', 'integer', 'between:0,2359'],
            'schedule_items.*.end_time' => ['required', 'integer', 'between:0,2359'],
            'schedule_items.*.days' => ['nullable', 'array'],
            'schedule_items.*.days.*' => ['integer', 'between:1,7'],
        ]);
        if (empty($data['streamer_password'])) {
            unset($data['streamer_password']);
        }

        return $data;
    }

    // ── Biblioteca de músicas ────────────────────────────────────────────────

    public function files(Request $request): JsonResponse
    {
        $data = $request->validate(['directory' => ['nullable', 'string', 'max:255'], 'search' => ['nullable', 'string', 'max:100']]);

        return response()->json(['data' => $this->client($request)->files($data['directory'] ?? null, $data['search'] ?? null)]);
    }

    /** POST /api/v1/admin/radio/azuracast/files (multipart: file, directory?) */
    public function upload(Request $request): JsonResponse
    {
        $client = $this->client($request);
        $max = (int) config('onibus.radio.upload_max_mb', 50) * 1024;
        $data = $request->validate([
            'file' => ['required', 'file', 'max:'.$max, 'mimetypes:audio/mpeg,audio/mp3,audio/ogg,audio/aac,audio/mp4,audio/x-m4a,audio/flac,audio/x-flac,audio/wav,audio/x-wav,audio/opus'],
            'directory' => ['nullable', 'string', 'max:120', 'regex:/^[\pL\pN _\-\/]*$/u'],
        ]);
        $file = $data['file'];
        $name = preg_replace('/[^\pL\pN _.\-]+/u', '', $file->getClientOriginalName()) ?: 'audio.'.$file->extension();
        $dir = trim(str_replace('..', '', (string) ($data['directory'] ?? '')), '/');
        $path = ($dir !== '' ? $dir.'/' : '').$name;

        $res = $client->uploadFile($path, (string) file_get_contents($file->getRealPath()));
        $this->audit->log('radio.media.uploaded', null, ['path' => $path]);

        return response()->json(['data' => $res], 201);
    }
}
