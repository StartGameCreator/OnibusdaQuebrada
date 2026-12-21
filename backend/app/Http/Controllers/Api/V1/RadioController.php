<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Radio\Models\RadioProgram;
use App\Domains\Radio\Models\RadioStation;
use App\Domains\Radio\Support\StudioVideo;
use App\Domains\Schedule\Services\ScheduleQuery;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/** Rádio web: dados públicos do player e administração da estação/programação. */
class RadioController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    private function guard(Request $request): void
    {
        abort_unless($request->user()->hasRole(RoleSlug::RadioAdmin, RoleSlug::SuperAdmin), 403);
    }

    /** GET /api/v1/radio — estação ativa, programação e programa no ar (fuso de Brasília) */
    public function show(): JsonResponse
    {
        $station = RadioStation::where('is_active', true)->with('programs')->first();
        if (! $station) {
            return response()->json(['data' => null]);
        }

        $now = CarbonImmutable::now(ScheduleQuery::TZ);
        $time = $now->format('H:i:s');
        $current = $station->programs->first(fn (RadioProgram $p) => $p->weekday === $now->dayOfWeek
            && $time >= $p->starts_at && $time < $p->ends_at);

        return response()->json(['data' => [
            'id' => $station->id,
            'name' => $station->name,
            'stream_url' => $station->stream_url,
            // Com AzuraCast configurado, o endereço público Now Playing é derivado dele
            'nowplaying_api_url' => $station->hasAzuraCast() ? $station->azuracast_base_url.'/api/nowplaying/'.rawurlencode((string) $station->azuracast_station) : $station->nowplaying_api_url,
            'site_url' => $station->public_site_url,
            'logo_url' => $station->logo_url,
            'description' => $station->description,
            'current_program' => $current?->only(['id', 'name', 'host', 'starts_at', 'ends_at']),
            'programs' => $station->programs->map->only(['id', 'name', 'host', 'weekday', 'starts_at', 'ends_at', 'description']),
        ]]);
    }

    /** PUT /api/v1/admin/radio — cria/atualiza a estação (URL oficial do streaming) */
    public function saveStation(Request $request): JsonResponse
    {
        $this->guard($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'stream_url' => ['required', 'url', 'starts_with:https://', 'max:500'],
            'nowplaying_api_url' => ['nullable', 'url', 'starts_with:https://', 'max:500'],
            'logo_url' => ['nullable', 'url', 'max:500'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $station = RadioStation::first() ?? new RadioStation;
        $station->fill($data)->save();
        $this->audit->log('radio.station.saved', $station);

        return response()->json(['data' => $station]);
    }

    /** GET /api/v1/admin/radio/video — câmera do estúdio (janela de vídeo do locutor no site da rádio) */
    public function video(Request $request): JsonResponse
    {
        $this->guard($request);

        return response()->json(['data' => $this->videoData(RadioStation::firstOrFail())]);
    }

    /** PUT /api/v1/admin/radio/video — liga/desliga e troca a fonte do vídeo (lista fechada, ver StudioVideo) */
    public function saveVideo(Request $request): JsonResponse
    {
        $this->guard($request);
        $station = RadioStation::firstOrFail();
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'url' => ['nullable', 'string', 'max:2000'],
            'title' => ['nullable', 'string', 'max:80'],
        ]);
        $url = trim((string) ($data['url'] ?? ''));
        $parsed = $url === '' ? null : StudioVideo::parse($url);
        if ($url !== '' && ! $parsed) {
            throw ValidationException::withMessages(['url' => 'Link não reconhecido. Use a live do YouTube (link do vídeo ou do canal), Vimeo, Facebook ou uma transmissão própria em HTTPS (.m3u8, .mp4 ou .webm).']);
        }
        if ($data['enabled'] && ! $parsed) {
            throw ValidationException::withMessages(['url' => 'Informe o link do vídeo para ligar a câmera.']);
        }
        $station->fill([
            'video_enabled' => $data['enabled'],
            'video_provider' => $parsed['provider'] ?? null,
            'video_ref' => $parsed['ref'] ?? null,
            'video_title' => ($data['title'] ?? null) ?: null,
        ])->save();
        $this->audit->log('radio.video.saved', $station);

        return response()->json(['data' => $this->videoData($station)]);
    }

    private function videoData(RadioStation $station): array
    {
        return [
            'enabled' => $station->video_enabled,
            'url' => $station->video_provider && $station->video_ref ? StudioVideo::inputFor($station->video_provider, $station->video_ref) : null,
            'title' => $station->video_title,
            'preview' => $station->video_provider && $station->video_ref ? StudioVideo::toArray($station->video_provider, $station->video_ref) : null,
        ];
    }

    /** POST /api/v1/admin/radio/programs */
    public function storeProgram(Request $request): JsonResponse
    {
        $this->guard($request);
        $station = RadioStation::firstOrFail();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'host' => ['nullable', 'string', 'max:120'],
            'weekday' => ['required', 'integer', 'between:0,6'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'after:starts_at'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);
        $program = $station->programs()->create($data);

        return response()->json(['data' => $program], 201);
    }

    /** DELETE /api/v1/admin/radio/programs/{program} */
    public function destroyProgram(Request $request, RadioProgram $program): Response
    {
        $this->guard($request);
        $program->delete();

        return response()->noContent();
    }
}
