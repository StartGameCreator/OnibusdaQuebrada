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
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Fase 3 (parte 2): webhooks, podcasts, acesso SFTP e gravações dos locutores, por estação.
 * Tokens, senhas e endereços secretos dos webhooks e as senhas SFTP nunca voltam ao navegador.
 * Webhooks de medição (Google Analytics, Matomo) ficam de fora: seriam eventos de servidor sem
 * o consentimento do ouvinte (regra 25).
 */
class RadioServicesController extends Controller
{
    public const WEBHOOK_TYPES = ['generic', 'email', 'discord', 'telegram', 'mastodon', 'bluesky', 'groupme', 'tunein', 'radiode', 'radioreg', 'getmeradio'];

    public const WEBHOOK_TRIGGERS = ['song_changed', 'song_changed_live', 'listener_gained', 'listener_lost', 'live_connect', 'live_disconnect', 'station_offline', 'station_online'];

    public function __construct(private readonly AuditLogger $audit) {}

    private function client(Request $request): AzuraCastClient
    {
        abort_unless($request->user()->hasRole(RoleSlug::RadioAdmin, RoleSlug::SuperAdmin), 403);
        $st = RadioStation::resolveAdmin($request->input('station_id')) ?? abort(404, 'Cadastre a estação primeiro.');

        return AzuraCastClient::for($st);
    }

    private static function secret(string $key): bool
    {
        return (bool) preg_match('/password|token|secret|webhook_url|api_key|key$/i', $key);
    }

    // ── Webhooks ─────────────────────────────────────────────────────────

    private function cleanHook(array $h): array
    {
        $config = (array) ($h['config'] ?? []);

        return [
            'id' => $h['id'] ?? null, 'name' => $h['name'] ?? '', 'type' => $h['type'] ?? '', 'is_enabled' => (bool) ($h['is_enabled'] ?? false),
            'triggers' => array_values((array) ($h['triggers'] ?? [])),
            'config' => collect($config)->reject(fn ($v, $k) => self::secret((string) $k))->all(),
            'secrets_saved' => collect($config)->filter(fn ($v, $k) => self::secret((string) $k) && $v !== '' && $v !== null)->keys()->values()->all(),
        ];
    }

    public function webhooks(Request $request): JsonResponse
    {
        return response()->json(['data' => array_map(fn ($h) => $this->cleanHook((array) $h), $this->client($request)->station('GET', 'webhooks'))]);
    }

    public function saveWebhook(Request $request, ?int $id = null): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'type' => [$id ? 'sometimes' : 'required', Rule::in(self::WEBHOOK_TYPES)],
            'is_enabled' => ['sometimes', 'boolean'],
            'triggers' => ['nullable', 'array'],
            'triggers.*' => [Rule::in(self::WEBHOOK_TRIGGERS)],
            'config' => ['nullable', 'array', 'max:20'],
            'config.*' => ['nullable', 'string', 'max:2000'],
        ]);
        $client = $this->client($request);
        $config = collect($data['config'] ?? [])->filter(fn ($v, $k) => preg_match('/^[a-z_]{1,40}$/', (string) $k))->all();
        foreach ($config as $k => $v) {
            if (self::secret($k) && is_string($v) && str_starts_with($v, 'http') && ! str_starts_with($v, 'https://')) {
                abort(422, 'Endereços de webhook precisam ser https.');
            }
        }
        if ($id) {
            // Segredo em branco = mantém o que já está salvo no AzuraCast
            $current = (array) ($client->station('GET', 'webhook/'.$id)['config'] ?? []);
            foreach ($current as $k => $v) {
                if (self::secret((string) $k) && (! isset($config[$k]) || $config[$k] === '' || $config[$k] === null)) {
                    $config[$k] = $v;
                }
            }
        }
        $body = [...$data, 'config' => $config];
        $res = $id ? $client->station('PUT', 'webhook/'.$id, $body) : $client->station('POST', 'webhooks', $body);
        $this->audit->log('radio.webhook.saved', null, ['id' => $id, 'type' => $data['type'] ?? null]);

        return response()->json(['data' => isset($res['id']) ? $this->cleanHook($res) : $res], $id ? 200 : 201);
    }

    public function webhookAction(Request $request, int $id, string $action): JsonResponse
    {
        abort_unless(in_array($action, ['toggle', 'test'], true), 404);
        $res = $this->client($request)->station('PUT', 'webhook/'.$id.'/'.$action, [], 30);
        $this->audit->log('radio.webhook.'.$action, null, ['id' => $id]);

        return response()->json(['data' => collect($res)->only(['success', 'message'])->all()]);
    }

    public function destroyWebhook(Request $request, int $id): JsonResponse
    {
        $res = $this->client($request)->station('DELETE', 'webhook/'.$id);
        $this->audit->log('radio.webhook.deleted', null, ['id' => $id]);

        return response()->json(['data' => $res]);
    }

    // ── Podcasts (sem envio de arquivos: episódios manuais e capas ficam no AzuraCast) ──

    public function podcasts(Request $request): JsonResponse
    {
        return response()->json(['data' => array_map(fn ($p) => collect($p)->except(['links', 'storage_location_id', 'email'])->all(), $this->client($request)->station('GET', 'podcasts'))]);
    }

    public function savePodcast(Request $request, ?string $id = null): JsonResponse
    {
        abort_if($id !== null && ! preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id), 404);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:4000'],
            'author' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'language' => ['required', 'string', 'max:5', 'regex:/^[a-z]{2}(-[a-z]{2})?$/i'],
            'link' => ['nullable', 'url', 'starts_with:https://', 'max:255'],
            'explicit' => ['sometimes', 'boolean'],
            'is_enabled' => ['sometimes', 'boolean'],
            'source' => ['required', Rule::in(['manual', 'playlist'])],
            'playlist_id' => ['required_if:source,playlist', 'nullable', 'integer', 'min:1'],
            'playlist_auto_publish' => ['sometimes', 'boolean'],
            'categories' => ['nullable', 'array', 'max:3'],
            'categories.*' => ['string', 'max:80'],
        ]);
        $client = $this->client($request);
        $res = $id ? $client->station('PUT', 'podcast/'.$id, $data) : $client->station('POST', 'podcasts', $data);
        $this->audit->log('radio.podcast.saved', null, ['id' => $id]);

        return response()->json(['data' => collect($res)->except(['links', 'storage_location_id'])->all()], $id ? 200 : 201);
    }

    public function destroyPodcast(Request $request, string $id): JsonResponse
    {
        abort_unless(preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id), 404);
        $res = $this->client($request)->station('DELETE', 'podcast/'.$id);
        $this->audit->log('radio.podcast.deleted', null, ['id' => $id]);

        return response()->json(['data' => $res]);
    }

    public function episodes(Request $request, string $id): JsonResponse
    {
        abort_unless(preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id), 404);
        $rows = $this->client($request)->station('GET', 'podcast/'.$id.'/episodes');

        return response()->json(['data' => array_map(fn ($e) => collect($e)->only(['id', 'title', 'description_short', 'publish_at', 'created_at', 'is_published', 'has_media', 'season_number', 'episode_number', 'explicit'])->all(), $rows['rows'] ?? $rows)]);
    }

    public function destroyEpisode(Request $request, string $id, string $episode): JsonResponse
    {
        abort_unless(preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id) && preg_match('/^[A-Za-z0-9_-]{1,64}$/', $episode), 404);
        $res = $this->client($request)->station('DELETE', 'podcast/'.$id.'/episode/'.$episode);
        $this->audit->log('radio.podcast.episode.deleted', null, ['podcast' => $id, 'episode' => $episode]);

        return response()->json(['data' => $res]);
    }

    // ── Acesso SFTP (envio de músicas em lote) ───────────────────────────

    public function sftpUsers(Request $request): JsonResponse
    {
        return response()->json(['data' => array_map(fn ($u) => ['id' => $u['id'] ?? null, 'username' => $u['username'] ?? '', 'has_keys' => ! empty($u['publicKeys'])], $this->client($request)->station('GET', 'sftp-users'))]);
    }

    public function saveSftpUser(Request $request, ?int $id = null): JsonResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'min:3', 'max:32', 'regex:/^[a-z0-9_.-]+$/'],
            'password' => [$id ? 'nullable' : 'required', 'string', 'min:12', 'max:100'],
            'publicKeys' => ['nullable', 'string', 'max:8000', 'regex:/^(\s*(ssh-(ed25519|rsa)|ecdsa-sha2-nistp\d+) [A-Za-z0-9+\/=]+( [^\r\n]*)?\s*)*$/'],
        ]);
        if (empty($data['password'])) {
            unset($data['password']);
        }
        $client = $this->client($request);
        $res = $id ? $client->station('PUT', 'sftp-user/'.$id, $data) : $client->station('POST', 'sftp-users', $data);
        $this->audit->log('radio.sftp.saved', null, ['id' => $id, 'username' => $data['username']]);

        return response()->json(['data' => ['id' => $res['id'] ?? $id, 'username' => $res['username'] ?? $data['username']]], $id ? 200 : 201);
    }

    public function destroySftpUser(Request $request, int $id): JsonResponse
    {
        $res = $this->client($request)->station('DELETE', 'sftp-user/'.$id);
        $this->audit->log('radio.sftp.deleted', null, ['id' => $id]);

        return response()->json(['data' => $res]);
    }

    // ── Gravações dos locutores ──────────────────────────────────────────

    public function broadcasts(Request $request): JsonResponse
    {
        $rows = $this->client($request)->station('GET', 'streamers/broadcasts', [], 20);

        return response()->json(['data' => array_values(array_map(fn ($b) => [
            'id' => $b['id'] ?? null,
            'streamer_id' => $b['streamer']['id'] ?? null,
            'streamer' => $b['streamer']['display_name'] ?? ($b['streamer']['streamer_username'] ?? ''),
            'start' => $b['timestampStart'] ?? null, 'end' => $b['timestampEnd'] ?? null,
            'has_recording' => ! empty($b['recording']),
            'size' => $b['recording']['size'] ?? null,
        ], $rows['rows'] ?? $rows))]);
    }

    /** GET broadcasts/{streamer}/{broadcast}/download — passa o arquivo pelo nosso servidor (a chave fica aqui) */
    public function downloadBroadcast(Request $request, int $streamer, int $broadcast): StreamedResponse
    {
        $res = $this->client($request)->download('streamer/'.$streamer.'/broadcast/'.$broadcast.'/download');
        $this->audit->log('radio.broadcast.downloaded', null, ['broadcast' => $broadcast]);
        $body = $res->toPsrResponse()->getBody();

        return response()->stream(function () use ($body) {
            while (! $body->eof()) {
                echo $body->read(65536);
                flush();
            }
        }, 200, [
            'Content-Type' => 'audio/mpeg',
            'Content-Disposition' => 'attachment; filename="gravacao-'.$broadcast.'.mp3"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function destroyBroadcast(Request $request, int $streamer, int $broadcast): JsonResponse
    {
        $res = $this->client($request)->station('DELETE', 'streamer/'.$streamer.'/broadcast/'.$broadcast);
        $this->audit->log('radio.broadcast.deleted', null, ['broadcast' => $broadcast]);

        return response()->json(['data' => $res]);
    }
}
