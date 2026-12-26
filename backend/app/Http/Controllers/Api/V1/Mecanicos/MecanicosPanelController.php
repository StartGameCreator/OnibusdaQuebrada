<?php

namespace App\Http\Controllers\Api\V1\Mecanicos;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Mecanica\Models\Member;
use App\Domains\Mecanica\Models\Review;
use App\Domains\Mecanica\Models\Video;
use App\Domains\Mecanica\Models\Workshop;
use App\Domains\Mecanica\Services\GoogleAgenda;
use App\Domains\Mecanica\Services\MeAccess;
use App\Domains\Mecanica\Services\MeMetrics;
use App\Domains\Mecanica\Services\MeView;
use App\Domains\Mecanica\Services\ReviewService;
use App\Domains\Mecanica\Services\WorkshopService;
use App\Domains\Mecanica\Support\MeCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Http\Controllers\Controller;
use App\Integrations\Google\PlacesClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Painel da oficina (ADR-102): cadastro, conteúdo, equipe, avaliações, números e Google. Toda rota passa por MeAccess::workshop. */
class MecanicosPanelController extends Controller
{
    private const PHOTO = ['required', 'file', 'image', 'max:12288'];

    public function __construct(private readonly MeAccess $access, private readonly WorkshopService $workshops, private readonly AuditLogger $audit) {}

    private function out(Request $r, Workshop $w, int $status = 200): JsonResponse
    {
        $w->refresh()->load([...MeView::CARD_WITH, 'services.category:id,name', 'videos', 'resources']);

        return response()->json(['data' => MeView::manage($w, $this->workshops->missing($w), MeAccess::workshopPerms($r->user(), $w))], $status);
    }

    /** GET /mecanicos/painel — oficinas da conta e convites em aberto. */
    public function mine(Request $r): JsonResponse
    {
        $u = $r->user();
        $roles = Member::where('user_id', $u->id)->where('status', 'active')->pluck('role', 'workshop_id');

        return response()->json(['data' => ['workshops' => Workshop::with(MeView::CARD_WITH)->whereIn('id', $roles->keys())->orderBy('name')->get()
            ->map(fn ($w) => MeView::card($w) + ['status' => $w->status, 'status_label' => MeCatalog::STATUS[$w->status], 'paused' => $w->paused, 'role' => MeCatalog::MEMBER_ROLES[$roles[$w->id]]]),
            'invites' => Member::with('workshop:id,name')->where('status', 'invited')->where('invited_email', mb_strtolower((string) $u->email))->get()->filter(fn ($m) => $m->workshop)->map(fn ($m) => ['id' => $m->id, 'workshop' => $m->workshop->name, 'role' => MeCatalog::MEMBER_ROLES[$m->role]])->values()]]);
    }

    private function rules(): array
    {
        $s = fn (int $max) => ['sometimes', 'nullable', 'string', "max:{$max}"];

        return ['legal_name' => $s(160), 'responsible_name' => $s(120), 'document' => $s(25), 'email' => ['sometimes', 'nullable', 'email', 'max:190'], 'phone' => $s(25), 'whatsapp' => $s(25), 'whatsapp_message' => $s(400), 'about' => $s(3000),
            'address' => $s(200), 'address_number' => $s(20), 'complement' => $s(100), 'neighborhood' => $s(120), 'zip' => $s(10), 'municipality_id' => ['sometimes', 'nullable', 'integer', 'exists:municipalities,id'],
            'lat' => ['sometimes', 'nullable', 'numeric', 'between:-34,6'], 'lng' => ['sometimes', 'nullable', 'numeric', 'between:-75,-28'], 'website' => $s(300), 'instagram' => $s(120), 'facebook' => $s(200), 'youtube' => $s(200), 'google_url' => $s(300),
            'hours' => ['sometimes', 'array'], 'category_ids' => ['sometimes', 'array', 'max:23'], 'category_ids.*' => ['integer'], 'main_category_id' => ['sometimes', 'nullable', 'integer']];
    }

    public function create(Request $r): JsonResponse
    {
        return $this->out($r, $this->workshops->create($r->user(), $r->validate(['name' => ['required', 'string', 'min:2', 'max:120']] + $this->rules())), 201);
    }

    public function show(Request $r, int $workshop): JsonResponse
    {
        return $this->out($r, $this->access->workshop($r->user(), $workshop));
    }

    public function update(Request $r, int $workshop): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'profile');

        return $this->out($r, $this->workshops->update($w, $r->validate(['name' => ['sometimes', 'string', 'min:2', 'max:120']] + $this->rules()), $r->user()->id));
    }

    public function submit(Request $r, int $workshop): JsonResponse
    {
        return $this->out($r, $this->workshops->submit($this->access->workshop($r->user(), $workshop, 'profile'), $r->user()->id));
    }

    public function pause(Request $r, int $workshop): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'profile');

        return $this->out($r, $this->workshops->pause($w, $r->validate(['on' => ['required', 'boolean']])['on'], $r->user()->id));
    }

    /** DELETE /mecanicos/painel/{id} — só o responsável (ou a equipe) apaga a oficina. */
    public function destroy(Request $r, int $workshop): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'profile');
        abort_unless($w->owner_user_id === $r->user()->id || MeAccess::staff($r->user(), 'workshops'), 403, 'Só o responsável pode apagar a oficina.');
        $this->workshops->delete($w, $r->user()->id);

        return response()->json(['ok' => true]);
    }

    // ------------------------------------------------------------------ fotos, vídeos e serviços

    public function logo(Request $r, int $workshop): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'content');
        $r->validate(['photo' => self::PHOTO]);
        $this->workshops->setLogo($w, $r->file('photo'));

        return $this->out($r, $w);
    }

    public function addPhoto(Request $r, int $workshop): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'content');
        $d = $r->validate(['photo' => self::PHOTO, 'kind' => ['required', Rule::in(array_keys(MeCatalog::PHOTO_KINDS))], 'caption' => ['nullable', 'string', 'max:140']]);
        $this->workshops->addPhoto($w, $r->file('photo'), $d['kind'], $d['caption'] ?? null);

        return $this->out($r, $w, 201);
    }

    /** POST /mecanicos/painel/{id}/fotos/{foto}/trocar */
    public function replacePhoto(Request $r, int $workshop, int $id): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'content');
        $r->validate(['photo' => self::PHOTO]);
        $this->workshops->replacePhoto($w, $id, $r->file('photo'));

        return $this->out($r, $w);
    }

    public function updatePhoto(Request $r, int $workshop, int $id): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'content');
        $this->workshops->updatePhoto($w, $id, $r->validate(['kind' => ['sometimes', Rule::in(array_keys(MeCatalog::PHOTO_KINDS))], 'caption' => ['sometimes', 'nullable', 'string', 'max:140'], 'is_main' => ['sometimes', 'accepted']]));

        return $this->out($r, $w);
    }

    public function deletePhoto(Request $r, int $workshop, int $id): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'content');
        $this->workshops->deletePhoto($w, $id);

        return $this->out($r, $w);
    }

    /** PUT /mecanicos/painel/{id}/ordem/{photos|videos|services} */
    public function reorder(Request $r, int $workshop, string $what): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'content');
        $this->workshops->reorder($w, $what, $r->validate(['ids' => ['required', 'array', 'max:200'], 'ids.*' => ['integer']])['ids']);

        return $this->out($r, $w);
    }

    public function saveVideo(Request $r, int $workshop, ?int $id = null): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'content');
        $d = $r->validate(['url' => [$id ? 'nullable' : 'required', 'string', 'max:300'], 'title' => ['required', 'string', 'min:2', 'max:120'], 'description' => ['nullable', 'string', 'max:600'], 'kind' => ['required', Rule::in(array_keys(MeCatalog::VIDEO_KINDS))], 'is_main' => ['nullable', 'boolean']]);
        $this->workshops->saveVideo($w, $d, $id);
        WorkshopService::forgetCache();

        return $this->out($r, $w, $id ? 200 : 201);
    }

    public function deleteVideo(Request $r, int $workshop, int $id): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'content');
        Video::where('workshop_id', $w->id)->findOrFail($id)->delete();

        return $this->out($r, $w);
    }

    public function saveService(Request $r, int $workshop, ?int $id = null): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'content');
        $d = $r->validate(['name' => ['required', 'string', 'min:2', 'max:100'], 'description' => ['nullable', 'string', 'max:600'], 'category_id' => ['nullable', 'integer', 'exists:me_categories,id'], 'price_from_cents' => ['nullable', 'integer', 'between:0,100000000'],
            'needs_assessment' => ['nullable', 'boolean'], 'estimated_time' => ['nullable', 'string', 'max:60'], 'bookable' => ['nullable', 'boolean'], 'duration_min' => ['nullable', 'integer', 'between:15,720'], 'needs' => ['nullable', 'array'], 'needs.*' => ['integer', 'between:0,5'],
            'active' => ['nullable', 'boolean']]);
        $this->workshops->saveService($w, $d, $id);

        return $this->out($r, $w, $id ? 200 : 201);
    }

    public function servicePhoto(Request $r, int $workshop, int $id): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'content');
        $r->validate(['photo' => self::PHOTO]);
        $this->workshops->servicePhoto($w, $id, $r->file('photo'));

        return $this->out($r, $w);
    }

    public function deleteService(Request $r, int $workshop, int $id): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'content');
        $this->workshops->deleteService($w, $id);

        return $this->out($r, $w);
    }

    // ------------------------------------------------------------------ equipe

    public function team(Request $r, int $workshop): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'team');

        return response()->json(['data' => $w->members()->with('user:id,name')->orderBy('id')->get()->map(fn ($m) => ['id' => $m->id, 'name' => $m->user?->name, 'email' => $m->invited_email, 'role' => $m->role, 'role_label' => MeCatalog::MEMBER_ROLES[$m->role], 'status' => $m->status])]);
    }

    public function invite(Request $r, int $workshop): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'team');
        $d = $r->validate(['email' => ['required', 'email', 'max:190'], 'role' => ['required', 'in:manager,attendant']]);
        $this->workshops->invite($w, $d['email'], $d['role'], $r->user()->id);

        return $this->team($r, $workshop)->setStatusCode(201);
    }

    public function removeMember(Request $r, int $workshop, int $id): JsonResponse
    {
        $this->workshops->removeMember($this->access->workshop($r->user(), $workshop, 'team'), $id, $r->user()->id);

        return $this->team($r, $workshop);
    }

    /** POST /mecanicos/convites/{id} — a pessoa convidada aceita ou recusa. */
    public function answerInvite(Request $r, int $id): JsonResponse
    {
        $this->workshops->answerInvite($r->user(), $id, $r->validate(['accept' => ['required', 'boolean']])['accept']);

        return $this->mine($r);
    }

    // ------------------------------------------------------------------ avaliações e números

    public function reviews(Request $r, int $workshop): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'reviews');
        $p = Review::with('user:id,name')->where('workshop_id', $w->id)->orderByDesc('id')->paginate(20);

        return response()->json(['data' => collect($p->items())->map(fn ($x) => MeView::review($x) + ['hidden' => $x->status === 'hidden']), 'meta' => ['total' => $p->total(), 'page' => $p->currentPage(), 'last' => $p->lastPage()]]);
    }

    public function reply(Request $r, int $workshop, int $id, ReviewService $reviews): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'reviews');
        $reviews->reply($w, $id, $r->validate(['reply' => ['nullable', 'string', 'max:1000']])['reply'] ?? null, $r->user()->id);

        return $this->reviews($r, $workshop);
    }

    public function metrics(Request $r, int $workshop, MeMetrics $metrics): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'metrics');

        return response()->json(['data' => $metrics->summary($w, $r->validate(['period' => ['nullable', Rule::in(array_keys(MeMetrics::PERIODS))]])['period'] ?? 'month')]);
    }

    // ------------------------------------------------------------------ Google

    /** GET /mecanicos/painel/{id}/google/buscar?q= — acha a oficina no Google. Nada desta resposta é gravado. */
    public function googleSearch(Request $r, int $workshop, PlacesClient $places): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'profile');
        $q = $r->validate(['q' => ['required', 'string', 'min:3', 'max:160']])['q'];
        $list = $places->search($q, $w->lat, $w->lng);
        if ($list === null) {
            throw new TrackingException('google_unavailable', 'A busca no Google não está disponível agora. Você pode continuar o cadastro sem ela.', 503);
        }

        return response()->json(['data' => $list])->header('Cache-Control', 'no-store');
    }

    /** GET /mecanicos/painel/{id}/google/local — dados do lugar vinculado, para conferir ao lado do cadastro. */
    public function googlePlace(Request $r, int $workshop, PlacesClient $places): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'profile');

        return response()->json(['data' => $w->google_place_id ? $places->details($w->google_place_id) : null])->header('Cache-Control', 'no-store');
    }

    /** PUT /mecanicos/painel/{id}/google/local — guarda só o Place ID. Escolher o lugar não prova propriedade. */
    public function setGooglePlace(Request $r, int $workshop): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'profile');
        $id = $r->validate(['place_id' => ['present', 'nullable', 'string', 'max:300', 'regex:/^[A-Za-z0-9_-]{10,300}$/']])['place_id'];
        if ($id && Workshop::where('google_place_id', $id)->where('id', '!=', $w->id)->exists()) {
            throw new TrackingException('place_taken', 'Este lugar do Google já está ligado a outra oficina daqui. Se ela é sua, fale com a equipe.', 409);
        }
        if ($id !== $w->google_place_id) {
            $w->update(['google_place_id' => $id, 'google_state' => $id ? 'found' : 'none', 'google_verified_at' => null, 'google_verified_by' => null]);
            $this->audit->log('mecanicos.google_place', $w, ['linked' => (bool) $id], $r->user()->id);
            WorkshopService::forgetCache();
        }

        return $this->out($r, $w);
    }

    /** POST /mecanicos/painel/{id}/google/reivindicar — a pessoa declara que é responsável; a prova vem depois. */
    public function claimGoogle(Request $r, int $workshop): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'google');
        if ($w->google_state !== 'found') {
            throw new TrackingException('invalid_status', $w->google_state === 'none' ? 'Antes, escolha a sua oficina na busca do Google.' : 'Este cadastro já foi reivindicado.', 409);
        }
        $w->update(['google_state' => 'claimed']);
        $this->audit->log('mecanicos.google_claimed', $w, [], $r->user()->id);

        return $this->out($r, $w);
    }

    /** GET /mecanicos/painel/{id}/google — situação das conexões desta oficina. */
    public function google(Request $r, int $workshop, GoogleAgenda $agenda): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'google');
        $conn = fn (string $p) => ($c = $w->connection($p)) ? ['email' => $c->email, 'status' => $c->status, 'calendar_id' => $c->calendar_id, 'calendar_name' => $c->calendar_name, 'last_sync_at' => $c->last_sync_at?->toIso8601String(), 'last_error' => $c->last_error] : null;

        return response()->json(['data' => ['calendar_enabled' => $agenda->enabled('calendar'), 'business_enabled' => $agenda->enabled('business'), 'calendar' => $conn('calendar'), 'business' => $conn('business'), 'state' => $w->google_state,
            'logs' => DB::table('me_sync_logs')->where('workshop_id', $w->id)->orderByDesc('id')->limit(20)->get(['action', 'ok', 'message', 'created_at'])->map(fn ($l) => ['action' => $l->action, 'ok' => (bool) $l->ok, 'message' => $l->message, 'at' => str_replace(' ', 'T', substr((string) $l->created_at, 0, 19)).'Z'])]]);
    }

    /** POST /mecanicos/painel/{id}/google/conectar — devolve o endereço de autorização do Google. */
    public function connectGoogle(Request $r, int $workshop, GoogleAgenda $agenda): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'google');

        return response()->json(['data' => ['url' => $agenda->authUrl($r->user(), $w, $r->validate(['purpose' => ['required', 'in:calendar,business']])['purpose'])]]);
    }

    public function finishGoogle(Request $r, int $workshop, GoogleAgenda $agenda): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'google');
        $c = $agenda->finish($r->user(), $w, $r->validate(['key' => ['required', 'string', 'size:48']])['key']);

        return response()->json(['data' => ['purpose' => $c->purpose, 'calendar_id' => $c->calendar_id]]);
    }

    public function calendars(Request $r, int $workshop, GoogleAgenda $agenda): JsonResponse
    {
        return response()->json(['data' => $agenda->calendars($this->access->workshop($r->user(), $workshop, 'google'))]);
    }

    public function chooseCalendar(Request $r, int $workshop, GoogleAgenda $agenda): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'google');
        $agenda->choose($w, $r->validate(['calendar_id' => ['required', 'string', 'max:200']])['calendar_id'], $r->user()->id);

        return $this->google($r, $workshop, $agenda);
    }

    public function disconnectGoogle(Request $r, int $workshop, string $purpose, GoogleAgenda $agenda): JsonResponse
    {
        $agenda->disconnect($this->access->workshop($r->user(), $workshop, 'google'), $purpose, $r->user()->id);

        return $this->google($r, $workshop, $agenda);
    }

    /** POST /mecanicos/painel/{id}/google/verificar — prova de propriedade pela API oficial do Perfil da Empresa. */
    public function verifyGoogle(Request $r, int $workshop, GoogleAgenda $agenda): JsonResponse
    {
        return $this->out($r, $agenda->verifyOwnership($this->access->workshop($r->user(), $workshop, 'google'), $r->user()->id));
    }
}
