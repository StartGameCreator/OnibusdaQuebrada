<?php

namespace App\Integrations\AzuraCast;

use App\Domains\Radio\Models\RadioStation;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Cliente da API REST do AzuraCast (especificação oficial 0.24.x, base "/api").
 * Autenticação: cabeçalho X-API-Key. A chave nunca sai do servidor.
 * O AzuraCast roda nos próprios containers (ver infrastructure/azuracast).
 */
class AzuraCastClient
{
    public const PLAYLIST_TYPES = ['default', 'once_per_x_songs', 'once_per_x_minutes', 'once_per_hour', 'custom'];

    public const PLAYLIST_ORDERS = ['random', 'shuffle', 'sequential'];

    public const BACKEND_ACTIONS = ['skip', 'disconnect', 'start', 'stop', 'reload', 'restart'];

    public const FRONTEND_ACTIONS = ['start', 'stop', 'restart'];

    /** Ações em lote da biblioteca (PUT files/batch) liberadas no painel. */
    public const BATCH_ACTIONS = ['delete', 'move', 'playlist', 'queue', 'immediate', 'reprocess'];

    /** Dados de uma música que o painel pode editar. */
    public const MEDIA_FIELDS = ['title', 'artist', 'album', 'genre', 'isrc', 'lyrics'];

    /** Saídas de áudio: [rota da lista, rota do item] na API do AzuraCast. */
    public const OUTPUTS = ['mounts' => ['mounts', 'mount'], 'remotes' => ['remotes', 'remote'], 'hls' => ['hls_streams', 'hls_stream']];

    public const STREAM_FORMATS = ['mp3', 'ogg', 'aac', 'opus', 'flac'];

    public const REMOTE_TYPES = ['shoutcast1', 'shoutcast2', 'icecast', 'azurarelay'];

    public const HLS_FORMATS = ['aac', 'aac_he', 'aac_he_v2'];

    /** Fuso das estações do ecossistema (a agenda do painel é em horário de Brasília). */
    public const TIMEZONE = 'America/Sao_Paulo';

    /** Campos do perfil da estação que o painel pode alterar (o resto fica no AzuraCast). */
    public const PROFILE_FIELDS = ['name', 'description', 'genre', 'url', 'timezone', 'enable_requests', 'request_delay', 'request_threshold',
        'enable_public_page', 'enable_on_demand', 'enable_on_demand_download', 'enable_streamers', 'disconnect_deactivate_streamer', 'enable_hls', 'api_history_items'];

    public function __construct(private readonly RadioStation $station) {}

    public static function for(RadioStation $station): self
    {
        if (! $station->hasAzuraCast()) {
            throw new AzuraCastException('AzuraCast ainda não configurado no painel da rádio.', 503, 'azuracast_not_configured');
        }

        return new self($station);
    }

    /** Cliente só para a administração do servidor (/admin/*): endereço + chave, sem estação. */
    public static function admin(string $baseUrl, string $apiKey): self
    {
        $s = new RadioStation;
        $s->azuracast_base_url = rtrim($baseUrl, '/');
        $s->azuracast_api_key = $apiKey;

        return new self($s);
    }

    private function http(bool $auth = true): PendingRequest
    {
        $req = Http::baseUrl(rtrim((string) $this->station->azuracast_base_url, '/').'/api')
            ->acceptJson()->timeout(8)->connectTimeout(4);
        if ($auth) {
            if (! $this->station->azuracast_api_key) {
                throw new AzuraCastException('Chave de API do AzuraCast não cadastrada.', 503, 'azuracast_no_key');
            }
            $req = $req->withHeaders(['X-API-Key' => $this->station->azuracast_api_key]);
        }

        return $req;
    }

    private function sid(): string
    {
        return rawurlencode((string) $this->station->azuracast_station);
    }

    /** Executa e converte erros em AzuraCastException com mensagem amigável. */
    private function send(callable $call): array
    {
        try {
            /** @var Response $res */
            $res = $call();
        } catch (AzuraCastException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);
            throw new AzuraCastException('Não foi possível falar com o servidor da rádio (AzuraCast).', 502, 'azuracast_unreachable');
        }

        if ($res->status() === 401 || $res->status() === 403) {
            throw new AzuraCastException('O AzuraCast recusou a chave de API. Confira a chave e as permissões do usuário.', 502, 'azuracast_forbidden');
        }
        if ($res->status() === 404) {
            throw new AzuraCastException('Estação ou item não encontrado no AzuraCast. Confira o nome curto da estação e se ela já foi iniciada no AzuraCast.', 404, 'azuracast_not_found');
        }
        if ($res->failed()) {
            $msg = (string) ($res->json('message') ?? $res->json('formatted_message') ?? 'Erro no AzuraCast.');
            throw new AzuraCastException('AzuraCast: '.mb_substr($msg, 0, 200), $res->status() >= 500 ? 502 : 422);
        }

        return (array) ($res->json() ?? []);
    }

    // ── Público ─────────────────────────────────────────────────────────────

    /** GET /nowplaying/{station_id} — cache curto para não sobrecarregar o AzuraCast. */
    public function nowPlaying(bool $fresh = false): array
    {
        $key = 'radio:np:'.$this->station->id;
        if ($fresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, 10, fn () => $this->send(fn () => $this->http(false)->get('/nowplaying/'.$this->sid())));
    }

    /** GET /station/{station_id}/schedule — programação em andamento e próxima. */
    public function schedule(int $rows = 20): array
    {
        return Cache::remember('radio:schedule:'.$this->station->id.':'.$rows, 60,
            fn () => $this->send(fn () => $this->http(false)->get('/station/'.$this->sid().'/schedule', ['rows' => $rows])));
    }

    /**
     * GET /station/{station_id}/requests — músicas que podem ser pedidas.
     * A especificação devolve a lista completa (sem paginação documentada);
     * guardamos 5 min em cache e filtramos/paginamos aqui.
     *
     * @return array{data: list<array>, total: int}
     */
    public function requestable(?string $search = null, int $page = 1, int $perPage = 25): array
    {
        $all = Cache::remember('radio:requestable:'.$this->station->id, 300,
            fn () => array_values($this->send(fn () => $this->http(false)->get('/station/'.$this->sid().'/requests'))));

        $needle = $search ? mb_strtolower(trim($search)) : null;
        $filtered = $needle === null ? $all : array_values(array_filter($all, function ($r) use ($needle) {
            $song = $r['song'] ?? [];

            return str_contains(mb_strtolower(($song['title'] ?? '').' '.($song['artist'] ?? '').' '.($song['album'] ?? '')), $needle);
        }));

        return ['data' => array_slice($filtered, max(0, ($page - 1) * $perPage), $perPage), 'total' => count($filtered)];
    }

    /** POST /station/{station_id}/request/{request_id} */
    public function submitRequest(string $requestId): array
    {
        return $this->send(fn () => $this->http(false)->post('/station/'.$this->sid().'/request/'.rawurlencode($requestId)));
    }

    // ── Administração ──────────────────────────────────────────────────────

    /** GET /station/{station_id} */
    public function stationInfo(): array
    {
        return $this->send(fn () => $this->http()->get('/station/'.$this->sid()));
    }

    /** GET /station/{station_id}/listeners */
    public function listeners(): array
    {
        return $this->send(fn () => $this->http()->get('/station/'.$this->sid().'/listeners'));
    }

    /** GET /station/{station_id}/queue */
    public function queue(): array
    {
        return $this->send(fn () => $this->http()->get('/station/'.$this->sid().'/queue'));
    }

    public function playlists(): array
    {
        return $this->send(fn () => $this->http()->get('/station/'.$this->sid().'/playlists'));
    }

    public function createPlaylist(array $data): array
    {
        return $this->send(fn () => $this->http()->post('/station/'.$this->sid().'/playlists', $data));
    }

    public function updatePlaylist(int $id, array $data): array
    {
        return $this->send(fn () => $this->http()->put('/station/'.$this->sid().'/playlist/'.$id, $data));
    }

    public function deletePlaylist(int $id): array
    {
        return $this->send(fn () => $this->http()->delete('/station/'.$this->sid().'/playlist/'.$id));
    }

    public function togglePlaylist(int $id): array
    {
        return $this->send(fn () => $this->http()->put('/station/'.$this->sid().'/playlist/'.$id.'/toggle'));
    }

    public function streamers(): array
    {
        return $this->send(fn () => $this->http()->get('/station/'.$this->sid().'/streamers'));
    }

    public function createStreamer(array $data): array
    {
        return $this->send(fn () => $this->http()->post('/station/'.$this->sid().'/streamers', $data));
    }

    public function updateStreamer(int $id, array $data): array
    {
        return $this->send(fn () => $this->http()->put('/station/'.$this->sid().'/streamer/'.$id, $data));
    }

    public function deleteStreamer(int $id): array
    {
        return $this->send(fn () => $this->http()->delete('/station/'.$this->sid().'/streamer/'.$id));
    }

    /** GET /station/{station_id}/files/list */
    public function files(?string $directory = null, ?string $search = null): array
    {
        return $this->send(fn () => $this->http()->get('/station/'.$this->sid().'/files/list', array_filter([
            'currentDirectory' => $directory, 'searchPhrase' => $search,
        ])));
    }

    /** POST /station/{station_id}/files — corpo JSON {path, file(base64)} */
    public function uploadFile(string $path, string $contents): array
    {
        return $this->send(fn () => $this->http()->timeout(120)->post('/station/'.$this->sid().'/files', [
            'path' => $path,
            'file' => base64_encode($contents),
        ]));
    }

    // ── Fase 2: playlists, biblioteca, fila e saídas de áudio ────────────────

    /** POST /station/{id}/playlist/{id}/clone {name, clone: schedule|media} */
    public function clonePlaylist(int $id, string $name, array $parts): array
    {
        return $this->send(fn () => $this->http()->post('/station/'.$this->sid().'/playlist/'.$id.'/clone', ['name' => $name, 'clone' => array_values($parts)]));
    }

    /** PUT /station/{id}/playlist/{id}/reshuffle — embaralha de novo / volta ao começo */
    public function reshufflePlaylist(int $id): array
    {
        return $this->send(fn () => $this->http()->put('/station/'.$this->sid().'/playlist/'.$id.'/reshuffle'));
    }

    /** DELETE /station/{id}/playlist/{id}/empty — tira todas as músicas da playlist (os arquivos ficam) */
    public function emptyPlaylist(int $id): array
    {
        return $this->send(fn () => $this->http()->delete('/station/'.$this->sid().'/playlist/'.$id.'/empty'));
    }

    /** GET /station/{id}/playlist/{id}/queue — próximas músicas da playlist */
    public function playlistQueue(int $id): array
    {
        return $this->send(fn () => $this->http()->get('/station/'.$this->sid().'/playlist/'.$id.'/queue'));
    }

    /** DELETE /station/{id}/queue/{id} — tira um item da fila de reprodução */
    public function deleteQueueItem(int $id): array
    {
        return $this->send(fn () => $this->http()->delete('/station/'.$this->sid().'/queue/'.$id));
    }

    /** GET /station/{id}/file/{id} */
    public function file(int $id): array
    {
        return $this->send(fn () => $this->http()->get('/station/'.$this->sid().'/file/'.$id));
    }

    /** PUT /station/{id}/file/{id} — só os campos de MEDIA_FIELDS (+ playlists por id) */
    public function updateFile(int $id, array $data): array
    {
        return $this->send(fn () => $this->http()->put('/station/'.$this->sid().'/file/'.$id, array_intersect_key($data, array_flip([...self::MEDIA_FIELDS, 'playlists']))));
    }

    /** DELETE /station/{id}/file/{id} */
    public function deleteFile(int $id): array
    {
        return $this->send(fn () => $this->http()->delete('/station/'.$this->sid().'/file/'.$id));
    }

    /**
     * PUT /station/{id}/files/batch {do, files[], dirs[], currentDirectory, directory?, playlists[]?}
     * Ações permitidas em BATCH_ACTIONS.
     */
    public function batch(string $do, array $files, array $dirs, string $currentDirectory, array $extra = []): array
    {
        if (! in_array($do, self::BATCH_ACTIONS, true)) {
            throw new AzuraCastException('Ação inválida.', 422, 'invalid_action');
        }

        return $this->send(fn () => $this->http()->timeout(60)->put('/station/'.$this->sid().'/files/batch', [
            'do' => $do, 'files' => array_values($files), 'dirs' => array_values($dirs), 'currentDirectory' => $currentDirectory,
            ...array_intersect_key($extra, array_flip(['directory', 'playlists', 'new_playlist_name'])),
        ]));
    }

    /** POST /station/{id}/files/mkdir {currentDirectory, name} */
    public function mkdir(string $currentDirectory, string $name): array
    {
        return $this->send(fn () => $this->http()->post('/station/'.$this->sid().'/files/mkdir', ['currentDirectory' => $currentDirectory, 'name' => $name]));
    }

    /** PUT /station/{id}/files/rename {file, newPath} */
    public function rename(string $file, string $newPath): array
    {
        return $this->send(fn () => $this->http()->put('/station/'.$this->sid().'/files/rename', ['file' => $file, 'newPath' => $newPath]));
    }

    /** Saídas de áudio: mounts (pontos de transmissão), remotes (retransmissões) e hls_streams. */
    public function outputs(string $kind): array
    {
        [$list] = self::OUTPUTS[$kind] ?? throw new AzuraCastException('Tipo inválido.', 422, 'invalid_kind');

        return $this->send(fn () => $this->http()->get('/station/'.$this->sid().'/'.$list));
    }

    public function saveOutput(string $kind, ?int $id, array $data): array
    {
        [$list, $item] = self::OUTPUTS[$kind] ?? throw new AzuraCastException('Tipo inválido.', 422, 'invalid_kind');

        return $this->send(fn () => $id
            ? $this->http()->put('/station/'.$this->sid().'/'.$item.'/'.$id, $data)
            : $this->http()->post('/station/'.$this->sid().'/'.$list, $data));
    }

    public function deleteOutput(string $kind, int $id): array
    {
        [, $item] = self::OUTPUTS[$kind] ?? throw new AzuraCastException('Tipo inválido.', 422, 'invalid_kind');

        return $this->send(fn () => $this->http()->delete('/station/'.$this->sid().'/'.$item.'/'.$id));
    }

    // ── Fase 3: relatórios, webhooks, podcasts, SFTP, gravações e logs ──────

    /**
     * Chamada genérica a /station/{id}/{subpath}. O subcaminho é sempre montado no servidor
     * (nunca vem do navegador) e só aceita letras, números, "-", "_" e "/".
     */
    public function station(string $method, string $subpath, array $data = [], int $timeout = 8): array
    {
        if (! preg_match('#^[a-z0-9_\-/]+$#', $subpath) || str_contains($subpath, '..')) {
            throw new AzuraCastException('Caminho inválido.', 422, 'invalid_path');
        }
        $url = '/station/'.$this->sid().'/'.$subpath;

        return $this->send(fn () => match (strtoupper($method)) {
            'GET' => $this->http()->timeout($timeout)->get($url, $data),
            'POST' => $this->http()->timeout($timeout)->post($url, $data),
            'PUT' => $this->http()->timeout($timeout)->put($url, $data),
            'DELETE' => $this->http()->timeout($timeout)->delete($url, $data),
        });
    }

    /** GET de arquivo (gravação do locutor): devolve a resposta HTTP para repassar ao navegador. */
    public function download(string $subpath): Response
    {
        if (! preg_match('#^[a-z0-9_\-/]+$#', $subpath) || str_contains($subpath, '..')) {
            throw new AzuraCastException('Caminho inválido.', 422, 'invalid_path');
        }
        try {
            $res = $this->http()->timeout(120)->withOptions(['stream' => true])->get('/station/'.$this->sid().'/'.$subpath);
        } catch (Throwable $e) {
            report($e);
            throw new AzuraCastException('Não foi possível falar com o servidor da rádio (AzuraCast).', 502, 'azuracast_unreachable');
        }
        if ($res->failed()) {
            throw new AzuraCastException($res->status() === 404 ? 'Gravação não encontrada.' : 'O AzuraCast recusou o download.', $res->status() === 404 ? 404 : 502);
        }

        return $res;
    }

    /** POST /station/{station_id}/backend/{action} (Liquidsoap: skip, start, stop, restart…) */
    public function backend(string $action): array
    {
        if (! in_array($action, self::BACKEND_ACTIONS, true)) {
            throw new AzuraCastException('Ação inválida.', 422, 'invalid_action');
        }

        return $this->send(fn () => $this->http()->post('/station/'.$this->sid().'/backend/'.$action));
    }

    /** POST /station/{station_id}/restart — reinicia todos os serviços da estação */
    public function restart(): array
    {
        return $this->send(fn () => $this->http()->timeout(60)->post('/station/'.$this->sid().'/restart'));
    }

    /** GET /station/{station_id}/status — situação do frontend (Icecast) e do backend (Liquidsoap) */
    public function status(): array
    {
        return $this->send(fn () => $this->http()->get('/station/'.$this->sid().'/status'));
    }

    /** POST /station/{station_id}/frontend/{action} — Icecast: start, stop, restart */
    public function frontend(string $action): array
    {
        if (! in_array($action, self::FRONTEND_ACTIONS, true)) {
            throw new AzuraCastException('Ação inválida.', 422, 'invalid_action');
        }

        return $this->send(fn () => $this->http()->post('/station/'.$this->sid().'/frontend/'.$action));
    }

    /** GET /station/{station_id}/profile/edit — perfil editável (nome, fuso, pedidos…) */
    public function profile(): array
    {
        return $this->send(fn () => $this->http()->get('/station/'.$this->sid().'/profile/edit'));
    }

    /** PUT /station/{station_id}/profile/edit — só os campos de PROFILE_FIELDS */
    public function updateProfile(array $data): array
    {
        return $this->send(fn () => $this->http()->put('/station/'.$this->sid().'/profile/edit', array_intersect_key($data, array_flip(self::PROFILE_FIELDS))));
    }

    // ── Administração do servidor AzuraCast (exige chave de usuário administrador) ──

    /** GET /admin/stations — estações existentes no AzuraCast (para ligar a uma rádio daqui) */
    public function adminStations(): array
    {
        return $this->send(fn () => $this->http()->get('/admin/stations'));
    }

    /**
     * POST /admin/stations — cria a estação no AzuraCast já no padrão do ecossistema:
     * fuso de Brasília, Icecast + Liquidsoap, pedidos e página pública ligados.
     */
    public function createStation(string $name, string $shortName, ?string $description = null, ?string $url = null): array
    {
        return $this->send(fn () => $this->http()->timeout(60)->post('/admin/stations', array_filter([
            'name' => $name,
            'short_name' => $shortName,
            'description' => $description,
            'url' => $url,
            'timezone' => self::TIMEZONE,
            'frontend_type' => 'icecast',
            'backend_type' => 'liquidsoap',
            'enable_requests' => true,
            'enable_public_page' => true,
            'enable_streamers' => true,
            'is_enabled' => true,
        ], fn ($v) => $v !== null)));
    }
}
