<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Radio\Models\RadioStation;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Câmera do locutor no servidor de vídeo próprio (MediaMTX, ADR-092), sem passar pelo YouTube.
 *
 * O locutor transmite do OBS por RTMP para `live/{slug}` com a chave da rádio; o MediaMTX pergunta a esta
 * API (POST /radio-web/video-auth) se a chave vale e entrega o vídeo em HLS, que o site toca pela janela do estúdio.
 * Só o SHA-256 da chave fica no banco: ela aparece uma única vez, ao ser gerada.
 */
class RadioVideoController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    private function station(Request $request): RadioStation
    {
        abort_unless($request->user()->hasRole(RoleSlug::RadioAdmin, RoleSlug::SuperAdmin), 403);

        return RadioStation::resolveAdmin($request->input('station_id')) ?? abort(404, 'Cadastre a estação primeiro.');
    }

    private static function configured(): bool
    {
        $c = config('onibus.radio.video');

        return ($c['rtmp_url'] ?? '') !== '' && ($c['hls_base'] ?? '') !== '' && ($c['auth_token'] ?? '') !== '';
    }

    private function info(RadioStation $st): array
    {
        $c = config('onibus.radio.video');

        return [
            'configured' => self::configured(),
            'has_key' => (bool) $st->video_key_hash,
            'key_set_at' => $st->video_key_set_at?->toIso8601String(),
            'rtmp_server' => self::configured() ? rtrim((string) $c['rtmp_url'], '/') : null,
            'stream_name' => $st->slug,
            'hls_url' => self::configured() ? rtrim((string) $c['hls_base'], '/').'/'.$st->slug.'/index.m3u8' : null,
        ];
    }

    /** GET /api/v1/admin/radio/video-server */
    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->info($this->station($request))]);
    }

    /** POST /api/v1/admin/radio/video-server/key — gera (ou troca) a chave; a antiga para de valer na hora */
    public function rotate(Request $request): JsonResponse
    {
        $st = $this->station($request);
        abort_unless(self::configured(), 409, 'O servidor de vídeo ainda não foi ligado.');
        $secret = Str::random(40);
        $st->forceFill(['video_key_hash' => hash('sha256', $secret), 'video_key_set_at' => now()])->save();
        $this->audit->log('radio.video_key.rotated', $st);

        return response()->json(['data' => [...$this->info($st), 'stream_key' => $st->slug.'?key='.$secret]]);
    }

    /** DELETE /api/v1/admin/radio/video-server/key — ninguém mais transmite até gerar outra */
    public function revoke(Request $request): JsonResponse
    {
        $st = $this->station($request);
        $st->forceFill(['video_key_hash' => null, 'video_key_set_at' => null])->save();
        $this->audit->log('radio.video_key.revoked', $st);

        return response()->json(['data' => $this->info($st)]);
    }

    /**
     * POST /api/v1/radio-web/video-auth?token= — chamado só pelo MediaMTX (authHTTPAddress).
     * 200 libera; 401/403 recusa. Assistir (read) fica fora daqui, liberado no próprio MediaMTX.
     */
    public function auth(Request $request): JsonResponse
    {
        $token = (string) config('onibus.radio.video.auth_token');
        if ($token === '' || ! hash_equals($token, (string) $request->query('token'))) {
            return response()->json(['message' => 'Não autorizado.'], 401);
        }
        $action = (string) $request->input('action');
        if ($action === 'read') {
            return response()->json(['ok' => true]);
        }
        if ($action !== 'publish' || ! preg_match('#^live/([a-z0-9-]{1,80})$#', (string) $request->input('path'), $m)) {
            return response()->json(['message' => 'Ação não permitida.'], 403);
        }
        parse_str((string) $request->input('query'), $q);
        $key = is_string($q['key'] ?? null) ? $q['key'] : (string) $request->input('password');
        $st = RadioStation::query()->where('slug', $m[1])->where('is_active', true)->first();
        if (! $st || ! $st->video_key_hash || $key === '' || ! hash_equals($st->video_key_hash, hash('sha256', $key))) {
            return response()->json(['message' => 'Chave inválida.'], 403);
        }
        $this->audit->log('radio.video.publish', $st);

        return response()->json(['ok' => true]);
    }
}
