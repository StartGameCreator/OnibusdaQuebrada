<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Radio\Models\RadioStation;
use App\Http\Controllers\Controller;
use App\Integrations\AzuraCast\AzuraCastClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Fase 2 do painel da rádio (pela API do AzuraCast, por estação):
 * playlists (clonar, embaralhar, esvaziar, próximas), biblioteca (editar, apagar, pastas,
 * mover, ações em lote), fila e saídas de áudio (pontos de transmissão, retransmissões, HLS).
 * Senhas de retransmissão e de ponto de transmissão nunca voltam ao navegador.
 */
class RadioLibraryController extends Controller
{
    /** Campos com senha que o AzuraCast devolve e que nunca saem daqui. */
    private const SECRET_FIELDS = ['admin_password', 'source_password', 'authhash', 'frontend_config'];

    private const PATH = 'regex:/^[\pL\pN _\-\/.()\[\]&\',!]*$/u';

    public function __construct(private readonly AuditLogger $audit) {}

    private function client(Request $request): AzuraCastClient
    {
        abort_unless($request->user()->hasRole(RoleSlug::RadioAdmin, RoleSlug::SuperAdmin), 403);
        $st = RadioStation::resolveAdmin($request->input('station_id')) ?? abort(404, 'Cadastre a estação primeiro.');

        return AzuraCastClient::for($st);
    }

    /** Caminho dentro da biblioteca: sem "..", sem barra no começo/fim. */
    private function path(?string $p): string
    {
        $p = trim(str_replace('\\', '/', (string) $p), '/');
        abort_if(str_contains($p, '..'), 422, 'Caminho inválido.');

        return $p;
    }

    private function log(string $action, array $meta = []): void
    {
        $this->audit->log('radio.'.$action, null, $meta);
    }

    // ── Playlists ────────────────────────────────────────────────────────

    public function clonePlaylist(Request $request, int $playlist): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'clone' => ['nullable', 'array'],
            'clone.*' => [Rule::in(['schedule', 'media'])],
        ]);
        $res = $this->client($request)->clonePlaylist($playlist, $data['name'], $data['clone'] ?? []);
        $this->log('playlist.cloned', ['playlist' => $playlist]);

        return response()->json(['data' => $res], 201);
    }

    public function reshufflePlaylist(Request $request, int $playlist): JsonResponse
    {
        return response()->json(['data' => $this->client($request)->reshufflePlaylist($playlist)]);
    }

    public function emptyPlaylist(Request $request, int $playlist): JsonResponse
    {
        $res = $this->client($request)->emptyPlaylist($playlist);
        $this->log('playlist.emptied', ['playlist' => $playlist]);

        return response()->json(['data' => $res]);
    }

    public function playlistQueue(Request $request, int $playlist): JsonResponse
    {
        return response()->json(['data' => $this->client($request)->playlistQueue($playlist)]);
    }

    // ── Fila de reprodução ───────────────────────────────────────────────

    public function queue(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->client($request)->queue()]);
    }

    public function destroyQueueItem(Request $request, int $item): JsonResponse
    {
        $res = $this->client($request)->deleteQueueItem($item);
        $this->log('queue.removed', ['item' => $item]);

        return response()->json(['data' => $res]);
    }

    // ── Biblioteca ───────────────────────────────────────────────────────

    public function file(Request $request, int $file): JsonResponse
    {
        $res = $this->client($request)->file($file);

        return response()->json(['data' => array_intersect_key($res, array_flip(['id', 'unique_id', 'path', 'length_text', 'art', 'playlists', ...AzuraCastClient::MEDIA_FIELDS]))]);
    }

    public function updateFile(Request $request, int $file): JsonResponse
    {
        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:255'],
            'artist' => ['nullable', 'string', 'max:255'],
            'album' => ['nullable', 'string', 'max:255'],
            'genre' => ['nullable', 'string', 'max:100'],
            'isrc' => ['nullable', 'string', 'max:15'],
            'lyrics' => ['nullable', 'string', 'max:10000'],
            'playlists' => ['sometimes', 'array', 'max:100'],
            'playlists.*' => ['integer', 'min:1'],
        ]);
        $res = $this->client($request)->updateFile($file, $data);
        $this->log('media.updated', ['file' => $file]);

        return response()->json(['data' => $res]);
    }

    public function destroyFile(Request $request, int $file): JsonResponse
    {
        $res = $this->client($request)->deleteFile($file);
        $this->log('media.deleted', ['file' => $file]);

        return response()->json(['data' => $res]);
    }

    /** PUT files/batch: apagar, mover, pôr em playlists, pôr na fila, tocar já, reprocessar */
    public function batch(Request $request): JsonResponse
    {
        $data = $request->validate([
            'do' => ['required', Rule::in(AzuraCastClient::BATCH_ACTIONS)],
            'files' => ['nullable', 'array', 'max:500'],
            'files.*' => ['string', 'max:500', self::PATH],
            'dirs' => ['nullable', 'array', 'max:100'],
            'dirs.*' => ['string', 'max:500', self::PATH],
            'current_directory' => ['nullable', 'string', 'max:500', self::PATH],
            'directory' => ['required_if:do,move', 'nullable', 'string', 'max:500', self::PATH],
            'playlists' => ['required_if:do,playlist', 'nullable', 'array', 'max:50'],
            'playlists.*' => ['integer', 'min:1'],
        ]);
        abort_if(empty($data['files']) && empty($data['dirs']), 422, 'Escolha ao menos um arquivo ou pasta.');
        $files = array_map(fn ($p) => $this->path($p), $data['files'] ?? []);
        $dirs = array_map(fn ($p) => $this->path($p), $data['dirs'] ?? []);
        $extra = array_filter([
            'directory' => isset($data['directory']) ? $this->path($data['directory']) : null,
            'playlists' => $data['playlists'] ?? null,
        ], fn ($v) => $v !== null);

        $res = $this->client($request)->batch($data['do'], $files, $dirs, $this->path($data['current_directory'] ?? ''), $extra);
        $this->log('media.batch', ['do' => $data['do'], 'files' => count($files), 'dirs' => count($dirs)]);

        return response()->json(['data' => $res]);
    }

    public function mkdir(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_directory' => ['nullable', 'string', 'max:500', self::PATH],
            'name' => ['required', 'string', 'max:100', 'regex:/^[\pL\pN _\-.()&]+$/u'],
        ]);
        $res = $this->client($request)->mkdir($this->path($data['current_directory'] ?? ''), $data['name']);
        $this->log('media.mkdir', ['name' => $data['name']]);

        return response()->json(['data' => $res], 201);
    }

    public function rename(Request $request): JsonResponse
    {
        $data = $request->validate([
            'file' => ['required', 'string', 'max:500', self::PATH],
            'new_path' => ['required', 'string', 'max:500', self::PATH],
        ]);
        $res = $this->client($request)->rename($this->path($data['file']), $this->path($data['new_path']));
        $this->log('media.renamed', ['to' => $data['new_path']]);

        return response()->json(['data' => $res]);
    }

    // ── Saídas de áudio ──────────────────────────────────────────────────

    private function clean(array $row): array
    {
        $out = collect($row)->except(self::SECRET_FIELDS)->all();
        $out['has_password'] = ! empty($row['admin_password']) || ! empty($row['source_password']);

        return $out;
    }

    public function outputs(Request $request, string $kind): JsonResponse
    {
        abort_unless(isset(AzuraCastClient::OUTPUTS[$kind]), 404);

        return response()->json(['data' => array_map(fn ($r) => $this->clean((array) $r), $this->client($request)->outputs($kind))]);
    }

    public function saveOutput(Request $request, string $kind, ?int $id = null): JsonResponse
    {
        abort_unless(isset(AzuraCastClient::OUTPUTS[$kind]), 404);
        $data = $request->validate($this->outputRules($kind, $id === null));
        $data = array_filter($data, fn ($v, $k) => ! in_array($k, ['station_id'], true) && ! (in_array($k, ['admin_password', 'source_password'], true) && ($v === null || $v === '')), ARRAY_FILTER_USE_BOTH);
        $res = $this->client($request)->saveOutput($kind, $id, $data);
        $this->log("output.{$kind}.saved", ['id' => $id]);

        return response()->json(['data' => $this->clean($res)], $id ? 200 : 201);
    }

    public function destroyOutput(Request $request, string $kind, int $id): JsonResponse
    {
        abort_unless(isset(AzuraCastClient::OUTPUTS[$kind]), 404);
        $res = $this->client($request)->deleteOutput($kind, $id);
        $this->log("output.{$kind}.deleted", ['id' => $id]);

        return response()->json(['data' => $res]);
    }

    private function outputRules(string $kind, bool $creating): array
    {
        $req = $creating ? 'required' : 'sometimes';
        $common = [
            'station_id' => ['nullable', 'integer'],
            'enable_autodj' => ['sometimes', 'boolean'],
            'autodj_format' => ['nullable', Rule::in(AzuraCastClient::STREAM_FORMATS)],
            'autodj_bitrate' => ['nullable', 'integer', Rule::in([32, 48, 64, 96, 112, 128, 160, 192, 256, 320])],
            'is_visible_on_public_pages' => ['sometimes', 'boolean'],
            'is_public' => ['sometimes', 'boolean'],
            'custom_listen_url' => ['nullable', 'url', 'starts_with:https://', 'max:255'],
        ];

        return match ($kind) {
            'mounts' => [...$common,
                'name' => [$req, 'string', 'max:100', 'regex:/^\/[A-Za-z0-9_\-.\/]+$/'],
                'display_name' => ['nullable', 'string', 'max:255'],
                'is_default' => ['sometimes', 'boolean'],
                'fallback_mount' => ['nullable', 'string', 'max:100', 'regex:/^\/[A-Za-z0-9_\-.\/]+$/'],
                'relay_url' => ['nullable', 'url', 'max:255'],
                'max_listener_duration' => ['nullable', 'integer', 'between:0,86400'],
            ],
            'remotes' => [...$common,
                'display_name' => ['nullable', 'string', 'max:255'],
                'type' => [$req, Rule::in(AzuraCastClient::REMOTE_TYPES)],
                'url' => [$req, 'url', 'max:255'],
                'mount' => ['nullable', 'string', 'max:150'],
                'admin_password' => ['nullable', 'string', 'max:100'],
                'source_port' => ['nullable', 'integer', 'between:1,65535'],
                'source_mount' => ['nullable', 'string', 'max:150'],
                'source_username' => ['nullable', 'string', 'max:100'],
                'source_password' => ['nullable', 'string', 'max:100'],
            ],
            'hls' => [
                'station_id' => ['nullable', 'integer'],
                'name' => [$req, 'string', 'max:100', 'alpha_dash'],
                'format' => [$req, Rule::in(AzuraCastClient::HLS_FORMATS)],
                'bitrate' => [$req, 'integer', Rule::in([32, 48, 64, 96, 128, 192, 256])],
            ],
        };
    }
}
