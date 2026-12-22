<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Radio\Models\RadioStation;
use App\Http\Controllers\Controller;
use App\Integrations\AzuraCast\AzuraCastClient;
use App\Integrations\AzuraCast\AzuraCastException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Rádios por cidade (painel): cadastro das estações do ecossistema, cada uma ligada a um
 * município do IBGE, e criação da estação correspondente no AzuraCast pela API
 * (nunca pelo banco dele). A chave de API nunca volta ao navegador.
 */
class RadioStationsController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    private function guard(Request $request): void
    {
        abort_unless($request->user()->hasRole(RoleSlug::RadioAdmin, RoleSlug::SuperAdmin), 403);
    }

    private function row(RadioStation $s): array
    {
        return [
            'id' => $s->id, 'name' => $s->name, 'slug' => $s->slug, 'description' => $s->description,
            'logo_url' => $s->logo_url, 'stream_url' => $s->stream_url,
            'is_active' => $s->is_active, 'is_default' => $s->is_default, 'sort' => $s->sort,
            'municipality_id' => $s->municipality_id,
            'city' => $s->municipality?->name, 'uf' => $s->municipality?->uf,
            'azuracast_base_url' => $s->azuracast_base_url, 'azuracast_station' => $s->azuracast_station,
            'has_api_key' => (bool) $s->azuracast_api_key, 'health_status' => $s->health_status,
            'programs' => $s->relationLoaded('programs') ? $s->programs->map->only(['id', 'name', 'host', 'weekday', 'starts_at', 'ends_at', 'description'])->values() : [],
        ];
    }

    /** GET /api/v1/admin/radio/stations */
    public function index(Request $request): JsonResponse
    {
        $this->guard($request);
        $rows = RadioStation::query()->with(['municipality:id,name,uf', 'programs'])
            ->orderByDesc('is_default')->orderBy('sort')->orderBy('name')->get();

        return response()->json(['data' => $rows->map(fn ($s) => $this->row($s))->values()]);
    }

    private function validated(Request $request, ?RadioStation $station): array
    {
        return $request->validate([
            'name' => [$station ? 'sometimes' : 'required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('radio_stations', 'slug')->ignore($station?->id)],
            'municipality_id' => ['nullable', 'integer', 'exists:municipalities,id'],
            'stream_url' => [$station ? 'sometimes' : 'nullable', 'nullable', 'url', 'starts_with:https://', 'max:500'],
            'logo_url' => ['nullable', 'url', 'starts_with:https://', 'max:500'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
            'sort' => ['sometimes', 'integer', 'between:0,9999'],
        ]);
    }

    /** POST /api/v1/admin/radio/stations — nova rádio (de uma cidade) no ecossistema */
    public function store(Request $request): JsonResponse
    {
        $this->guard($request);
        $data = $this->validated($request, null);
        if (empty($data['municipality_id']) && RadioStation::query()->exists()) {
            abort(422, 'Escolha o município (IBGE) da nova rádio.');
        }
        // Sem streaming ainda: a rádio nasce desligada até ter o endereço do áudio
        $data['is_active'] = ! empty($data['stream_url']) && ($data['is_active'] ?? true);
        $data['stream_url'] ??= '';
        $station = RadioStation::create($data);
        $this->audit->log('radio.station.created', $station);

        return response()->json(['data' => $this->row($station->load('municipality:id,name,uf'))], 201);
    }

    /** PUT /api/v1/admin/radio/stations/{station} */
    public function update(Request $request, RadioStation $station): JsonResponse
    {
        $this->guard($request);
        $data = $this->validated($request, $station);
        if (($data['is_active'] ?? $station->is_active) && ! ($data['stream_url'] ?? $station->stream_url)) {
            abort(422, 'Informe o endereço do áudio (ou crie a estação no AzuraCast) antes de ligar a rádio.');
        }
        if (array_key_exists('slug', $data) && ! $data['slug']) {
            unset($data['slug']);
        }
        $station->fill($data)->save();
        $this->audit->log('radio.station.updated', $station);

        return response()->json(['data' => $this->row($station->load('municipality:id,name,uf'))]);
    }

    /** PUT /api/v1/admin/radio/stations/{station}/default — a rádio que toca quando o ouvinte não escolheu */
    public function makeDefault(Request $request, RadioStation $station): JsonResponse
    {
        $this->guard($request);
        abort_unless($station->is_active, 422, 'Ligue a rádio antes de torná-la a padrão.');
        DB::transaction(function () use ($station) {
            RadioStation::query()->where('id', '!=', $station->id)->update(['is_default' => false]);
            $station->forceFill(['is_default' => true])->save();
        });
        $this->audit->log('radio.station.default', $station);

        return response()->json(['data' => $this->row($station->load('municipality:id,name,uf'))]);
    }

    /**
     * DELETE /api/v1/admin/radio/stations/{station} — apaga só o cadastro daqui (programação,
     * salas e eventos de saúde vão junto). A estação no AzuraCast NÃO é apagada.
     */
    public function destroy(Request $request, RadioStation $station): Response
    {
        $this->guard($request);
        abort_if($station->is_default && RadioStation::query()->count() > 1, 422, 'Escolha outra rádio padrão antes de apagar esta.');
        $this->audit->log('radio.station.deleted', $station, ['slug' => $station->slug]);
        $station->delete();

        return response()->noContent();
    }

    /** Endereço e chave de administrador: os informados agora ou os da rádio padrão. */
    private function adminClient(Request $request, RadioStation $station): array
    {
        $data = $request->validate([
            'base_url' => ['nullable', 'url', 'starts_with:https://', 'max:500'],
            'api_key' => ['nullable', 'string', 'max:200'],
        ]);
        $source = RadioStation::query()->whereNotNull('azuracast_base_url')->whereNotNull('azuracast_api_key')
            ->orderByDesc('is_default')->orderBy('id')->first();
        $base = rtrim((string) ($data['base_url'] ?? $station->azuracast_base_url ?? $source?->azuracast_base_url ?? ''), '/');
        $key = $data['api_key'] ?? $station->azuracast_api_key ?? $source?->azuracast_api_key;
        abort_if($base === '' || ! $key, 422, 'Informe o endereço do AzuraCast e uma chave de API de administrador.');

        return [AzuraCastClient::admin($base, $key), $base, $key];
    }

    /** POST /api/v1/admin/radio/stations/{station}/azuracast/list (chave no corpo, nunca na URL) — estações que já existem no AzuraCast (para ligar) */
    public function azuracastStations(Request $request, RadioStation $station): JsonResponse
    {
        $this->guard($request);
        [$client] = $this->adminClient($request, $station);
        try {
            $rows = $client->adminStations();
        } catch (AzuraCastException $e) {
            return response()->json(['error' => 'azuracast', 'message' => $e->errorCode === 'azuracast_forbidden' ? 'A chave não é de um administrador do AzuraCast.' : $e->getMessage()], 422);
        }
        $linked = RadioStation::query()->whereNotNull('azuracast_station')->pluck('azuracast_station')->all();

        return response()->json(['data' => array_values(array_map(fn ($r) => [
            'id' => $r['id'] ?? null, 'name' => $r['name'] ?? '', 'short_name' => $r['short_name'] ?? '',
            'timezone' => $r['timezone'] ?? null, 'is_enabled' => (bool) ($r['is_enabled'] ?? false),
            'enable_requests' => (bool) ($r['enable_requests'] ?? false),
            'linked' => in_array($r['short_name'] ?? '', $linked, true) || in_array((string) ($r['id'] ?? ''), $linked, true),
        ], $rows))]);
    }

    /**
     * POST /api/v1/admin/radio/stations/{station}/azuracast {mode: create|link, short_name, base_url?, api_key?}
     * create: cria a estação no AzuraCast (fuso de Brasília, pedidos ligados) e liga a esta rádio.
     * link: liga a uma estação que já existe lá.
     */
    public function provision(Request $request, RadioStation $station): JsonResponse
    {
        $this->guard($request);
        $data = $request->validate([
            'mode' => ['required', Rule::in(['create', 'link'])],
            'short_name' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9_]+$/'],
        ]);
        [$client, $base, $key] = $this->adminClient($request, $station);
        $short = ($data['short_name'] ?? null) ?: Str::of((string) $station->slug)->replace('-', '_')->limit(60, '')->toString();
        abort_if(RadioStation::query()->where('id', '!=', $station->id)->where('azuracast_station', $short)->exists(), 422, 'Essa estação do AzuraCast já está ligada a outra rádio.');

        try {
            if ($data['mode'] === 'create') {
                $res = $client->createStation($station->name, $short, $station->description, $station->public_site_url);
                $short = (string) ($res['short_name'] ?? $short);
            } else {
                $found = collect($client->adminStations())->first(fn ($r) => ($r['short_name'] ?? null) === $short);
                abort_unless($found, 422, 'Estação não encontrada no AzuraCast.');
            }
        } catch (AzuraCastException $e) {
            return response()->json(['error' => 'azuracast', 'message' => $e->errorCode === 'azuracast_forbidden' ? 'A chave não é de um administrador do AzuraCast.' : $e->getMessage()], 422);
        }

        $station->fill([
            'azuracast_base_url' => $base,
            'azuracast_station' => $short,
            // Com o proxy de rádio do AzuraCast ligado, o áudio sai em https pelo mesmo domínio
            'stream_url' => $station->stream_url ?: $base.'/listen/'.$short.'/radio.mp3',
        ]);
        $station->azuracast_api_key = $key;
        $station->save();
        $this->audit->log('radio.station.azuracast.'.$data['mode'], $station, ['short_name' => $short]);

        return response()->json(['data' => $this->row($station->load('municipality:id,name,uf'))], $data['mode'] === 'create' ? 201 : 200);
    }
}
