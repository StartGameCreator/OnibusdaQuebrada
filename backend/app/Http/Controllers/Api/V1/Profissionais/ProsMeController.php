<?php

namespace App\Http\Controllers\Api\V1\Profissionais;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Pros\Models\ProAvailability;
use App\Domains\Pros\Models\ProCreditEntry;
use App\Domains\Pros\Models\ProCreditPackage;
use App\Domains\Pros\Models\ProLicense;
use App\Domains\Pros\Models\ProMedia;
use App\Domains\Pros\Models\ProOrder;
use App\Domains\Pros\Models\ProPlan;
use App\Domains\Pros\Models\ProProfile;
use App\Domains\Pros\Models\ProQuote;
use App\Domains\Pros\Models\ProRequest;
use App\Domains\Pros\Models\ProReview;
use App\Domains\Pros\Models\ProService;
use App\Domains\Pros\Models\ProSubscription;
use App\Domains\Pros\Models\ProTimeOff;
use App\Domains\Pros\Models\ProVerificationFile;
use App\Domains\Pros\Services\ProAvailabilityService;
use App\Domains\Pros\Services\ProBillingService;
use App\Domains\Pros\Services\ProMediaService;
use App\Domains\Pros\Services\ProOrderService;
use App\Domains\Pros\Services\ProProfileService;
use App\Domains\Pros\Services\ProRequestService;
use App\Domains\Pros\Services\ProReviewService;
use App\Domains\Pros\Services\ProThreadService;
use App\Domains\Pros\Support\ProCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Painel do profissional. */
class ProsMeController extends Controller
{
    public function __construct(
        private readonly ProProfileService $profiles,
        private readonly ProBillingService $billing,
        private readonly ProMediaService $media,
        private readonly AuditLogger $audit,
    ) {}

    private function mine(Request $r): ProProfile
    {
        return $this->profiles->mine($r->user()) ?? throw new TrackingException('no_profile', 'Crie seu perfil de profissional primeiro.', 404);
    }

    private function photoRule(): array
    {
        return ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:'.(1024 * (int) config('onibus.realestate.max_upload_mb'))];
    }

    private function full(ProProfile $p): array
    {
        $p->loadMissing(['categories', 'mainCategory', 'municipality', 'region', 'avatar', 'cover', 'licenses', 'plan']);

        return [...$p->card(),
            'bio' => $p->bio, 'cover' => $p->cover?->status === 'ready' ? $p->cover->toApiArray() : null, 'avatar_status' => $p->avatar?->status, 'status' => $p->status, 'suspended_reason' => $p->suspended_reason,
            'categories' => $p->categories->pluck('id'), 'main_category_id' => $p->main_category_id, 'municipality_id' => $p->municipality_id, 'administrative_region_id' => $p->administrative_region_id,
            'neighborhood' => $p->neighborhood, 'gps' => $p->lat !== null ? ['lat' => $p->lat, 'lng' => $p->lng, 'updated_at' => $p->geo_updated_at?->toIso8601String()] : null,
            'ibge' => ['state' => $p->municipality?->state()->first(['uf', 'name', 'ibge_code'])?->only(['uf', 'name', 'ibge_code']), 'municipality_code' => $p->municipality?->ibge_code],
            'service_radius_km' => $p->service_radius_km, 'whatsapp' => $p->whatsapp ? substr($p->whatsapp, 2) : null, 'show_whatsapp' => $p->show_whatsapp, 'socials' => (object) ($p->socials ?? []), 'whatsapp_clicks' => $p->whatsapp_clicks,
            'document' => ['type' => $p->document_type, 'last' => $p->document_last, 'status' => $p->document_status, 'note' => $p->document_status === 'rejected' ? $p->document_note : null],
            'licenses' => $p->licenses->map->card()->values(),
            'needs_license' => $p->categories->filter(fn ($c) => $c->council)->map(fn ($c) => ['category' => $c->name, 'council' => $c->council,
                'ok' => $p->licenses->where('council', $c->council)->where('status', 'verified')->isNotEmpty()])->values(),
            'portfolio' => ProMedia::where('owner_type', 'profile')->where('owner_id', $p->id)->where('role', 'portfolio')->orderBy('position')->get()->map->toApiArray()->values(),
            'views' => $p->views];
    }

    /** GET /profissionais/me — perfil, situação do plano e contadores. */
    public function me(Request $r, ProRequestService $requests, ProThreadService $threads): JsonResponse
    {
        $p = $this->profiles->mine($r->user());

        return response()->json(['data' => [
            'profile' => $p ? $this->full($p) : null,
            'billing' => $p ? $this->billing->summary($p) : ['billing_enabled' => $this->billing->enabled()],
            'availability' => $p ? app(ProAvailabilityService::class)->status($p) : null,
            'counts' => [
                'leads' => $p && $p->status === 'active' ? count($requests->leads($p)) : 0,
                'orders_pending' => $p ? ProOrder::where('pro_profile_id', $p->id)->where('status', 'requested')->count() : 0,
                'unread' => $threads->unreadCount($r->user(), $p),
                'client_requests_open' => ProRequest::where('user_id', $r->user()->id)->where('status', 'open')->count(),
            ],
        ]]);
    }

    /** PUT /profissionais/me/profile */
    public function saveProfile(Request $r): JsonResponse
    {
        $isNew = ! $this->profiles->mine($r->user());
        $d = $r->validate([
            'kind' => ['required', Rule::in(['person', 'company'])], 'name' => ['required', 'string', 'min:3', 'max:100'], 'headline' => ['nullable', 'string', 'max:140'], 'bio' => ['nullable', 'string', 'max:3000'],
            'categories' => ['required', 'array', 'min:1', 'max:'.(int) config('onibus.pros.max_categories')], 'categories.*' => ['integer'], 'main_category_id' => ['nullable', 'integer'],
            'municipality_id' => ['required', 'integer', 'exists:municipalities,id'], 'administrative_region_id' => ['nullable', 'integer', 'exists:administrative_regions,id'],
            'neighborhood' => ['nullable', 'string', 'max:80'], 'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'], 'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
            'service_radius_km' => ['nullable', 'integer', 'min:1', 'max:'.(int) config('onibus.pros.max_radius_km')], 'serves_remote' => ['nullable', 'boolean'], 'years_experience' => ['nullable', 'integer', 'min:0', 'max:70'],
            'whatsapp' => ['nullable', 'string', 'max:20'], 'show_whatsapp' => ['nullable', 'boolean'], 'socials' => ['nullable', 'array', 'max:10'], 'socials.*' => ['nullable', 'string', 'max:200'], 'status' => ['nullable', Rule::in(['active', 'paused'])],
            'adult' => [$isNew ? 'accepted' : 'nullable'], 'accept_rules' => [$isNew ? 'accepted' : 'nullable'],
        ], ['adult.accepted' => 'Para oferecer serviços é preciso ter 18 anos ou mais.', 'accept_rules.accepted' => 'Aceite as regras do Profissionais da Quebrada.']);
        $p = $this->profiles->save($r->user(), $d);
        if ($isNew) {
            $this->audit->log('pros.profile_created', $p, [], $r->user()->id);
        }

        return response()->json(['data' => $this->full($p)], $isNew ? 201 : 200);
    }

    /** POST /profissionais/me/photo {role: avatar|cover|portfolio, photo, caption?, category_id?} */
    public function photo(Request $r): JsonResponse
    {
        $p = $this->mine($r);
        $d = $r->validate(['role' => ['required', Rule::in(['avatar', 'cover', 'portfolio'])], 'photo' => $this->photoRule(), 'caption' => ['nullable', 'string', 'max:160'], 'category_id' => ['nullable', 'integer']]);
        if (! empty($d['caption'])) {
            $this->profiles->guardText($d['caption'], 'Legenda');
        }
        $max = $d['role'] === 'portfolio' ? (int) ($p->currentPlan()?->max_portfolio ?? 12) : null;
        $cat = ! empty($d['category_id']) && $p->categories()->whereKey($d['category_id'])->exists() ? (int) $d['category_id'] : null;

        return response()->json(['data' => $this->media->upload('profile', $p->id, $d['role'], $r->file('photo'), $d['caption'] ?? null, $cat, $max)->toApiArray()], 201);
    }

    /** DELETE /profissionais/me/portfolio/{id} */
    public function deletePortfolio(Request $r, int $id): Response
    {
        $m = ProMedia::where('owner_type', 'profile')->where('owner_id', $this->mine($r)->id)->where('role', 'portfolio')->findOrFail($id);
        $this->media->delete($m);

        return response()->noContent();
    }

    /** PUT /profissionais/me/portfolio/order {ids} */
    public function orderPortfolio(Request $r): Response
    {
        $p = $this->mine($r);
        $ids = $r->validate(['ids' => ['required', 'array', 'max:100'], 'ids.*' => ['integer']])['ids'];
        foreach (array_values($ids) as $i => $id) {
            ProMedia::where('owner_type', 'profile')->where('owner_id', $p->id)->whereKey($id)->update(['position' => $i]);
        }

        return response()->noContent();
    }

    private function docRule(): array
    {
        return ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp,application/pdf', 'max:8192'];
    }

    /** POST /profissionais/me/document {type, number, file} — vai para conferência; a foto fica em disco privado. */
    public function document(Request $r): JsonResponse
    {
        $p = $this->mine($r);
        $d = $r->validate(['type' => ['required', Rule::in(['cpf', 'cnpj'])], 'number' => ['required', 'string', 'max:20'], 'file' => $this->docRule()]);
        $this->profiles->submitDocument($p, $d['type'], $d['number'], $r->file('file'));
        $this->audit->log('pros.document_submitted', $p, ['type' => $d['type']], $r->user()->id);

        return response()->json(['data' => $this->full($p->fresh())]);
    }

    /** POST /profissionais/me/licenses {council, number, uf, file?} */
    public function addLicense(Request $r): JsonResponse
    {
        $p = $this->mine($r);
        $d = $r->validate(['council' => ['required', Rule::in(array_keys(ProCatalog::COUNCILS))], 'number' => ['required', 'string', 'max:30'], 'uf' => ['required', 'string', 'size:2', 'alpha'], 'file' => ['nullable', ...array_slice($this->docRule(), 1)]]);

        return response()->json(['data' => $this->profiles->addLicense($p, $d, $r->file('file'))->card()], 201);
    }

    /** DELETE /profissionais/me/licenses/{id} */
    public function deleteLicense(Request $r, int $id): Response
    {
        $l = ProLicense::where('pro_profile_id', $this->mine($r)->id)->findOrFail($id);
        ProVerificationFile::where('license_id', $l->id)->get()->each(fn ($f) => $this->profiles->dropFile($f));
        $l->delete();

        return response()->noContent();
    }

    // ── Serviços com preço ───────────────────────────────────────────────

    public function services(Request $r): JsonResponse
    {
        return response()->json(['data' => ProService::with('category')->where('pro_profile_id', $this->mine($r)->id)->orderBy('sort')->get()->map->card()->values()]);
    }

    public function saveService(Request $r, ?int $id = null): JsonResponse
    {
        $p = $this->mine($r);
        $s = $id ? ProService::where('pro_profile_id', $p->id)->findOrFail($id) : null;
        $d = $r->validate([
            'title' => ['required', 'string', 'min:3', 'max:100'], 'description' => ['nullable', 'string', 'max:600'], 'pro_category_id' => ['nullable', 'integer'],
            'price_cents' => ['required', 'integer', 'min:100', 'max:100000000'], 'price_type' => ['required', Rule::in(['fixed', 'from'])], 'unit' => ['required', Rule::in(array_keys(ProCatalog::UNITS))],
            'duration_minutes' => ['nullable', 'integer', 'min:15', 'max:720'], 'bookable' => ['nullable', 'boolean'], 'is_active' => ['nullable', 'boolean'],
        ]);

        return response()->json(['data' => $this->profiles->saveService($p, $d, $s)->load('category')->card()], $s ? 200 : 201);
    }

    public function deleteService(Request $r, int $id): Response
    {
        ProService::where('pro_profile_id', $this->mine($r)->id)->findOrFail($id)->delete();

        return response()->noContent();
    }

    // ── Agenda ───────────────────────────────────────────────────────────

    /** GET /profissionais/me/agenda — janelas semanais, folgas e horários marcados das próximas semanas. */
    public function agenda(Request $r): JsonResponse
    {
        $p = $this->mine($r);

        return response()->json(['data' => [
            'windows' => ProAvailability::where('pro_profile_id', $p->id)->orderBy('weekday')->orderBy('start_time')->get()->map(fn ($a) => ['weekday' => $a->weekday, 'start' => substr($a->start_time, 0, 5), 'end' => substr($a->end_time, 0, 5)])->values(),
            'time_off' => ProTimeOff::where('pro_profile_id', $p->id)->where('ends_at', '>', now())->orderBy('starts_at')->get()->map(fn ($t) => ['id' => $t->id, 'starts_at' => $t->starts_at->toIso8601String(), 'ends_at' => $t->ends_at->toIso8601String(), 'note' => $t->note])->values(),
            'bookings' => ProOrder::with(['client:id,name', 'municipality:id,name'])->where('pro_profile_id', $p->id)->whereIn('status', ['requested', 'accepted'])->whereNotNull('starts_at')
                ->where('starts_at', '>', now()->subDay())->orderBy('starts_at')->limit(200)->get()->map(fn ($o) => $o->card('pro'))->values(),
            'timezone' => config('onibus.pros.timezone'),
        ]]);
    }

    /** PUT /profissionais/me/agenda {windows: [{weekday, start, end}]} — troca toda a semana. */
    public function saveAgenda(Request $r): JsonResponse
    {
        $p = $this->mine($r);
        $d = $r->validate(['windows' => ['present', 'array', 'max:42'], 'windows.*.weekday' => ['required', 'integer', 'between:0,6'], 'windows.*.start' => ['required', 'date_format:H:i'], 'windows.*.end' => ['required', 'date_format:H:i']]);
        foreach ($d['windows'] as $w) {
            if ($w['end'] <= $w['start']) {
                throw new TrackingException('invalid_window', 'O horário de fim precisa ser depois do início.', 422);
            }
        }
        DB::transaction(function () use ($p, $d) {
            ProAvailability::where('pro_profile_id', $p->id)->delete();
            foreach ($d['windows'] as $w) {
                ProAvailability::create(['pro_profile_id' => $p->id, 'weekday' => $w['weekday'], 'start_time' => $w['start'].':00', 'end_time' => $w['end'].':00']);
            }
        });

        return $this->agenda($r);
    }

    /** POST /profissionais/me/time-off {starts_at, ends_at, note} (horário local) */
    public function addTimeOff(Request $r): JsonResponse
    {
        $p = $this->mine($r);
        $d = $r->validate(['starts_at' => ['required', 'date'], 'ends_at' => ['required', 'date', 'after:starts_at'], 'note' => ['nullable', 'string', 'max:100']]);
        $tz = config('onibus.pros.timezone');
        $t = ProTimeOff::create(['pro_profile_id' => $p->id, 'starts_at' => Carbon::parse($d['starts_at'], $tz)->utc(), 'ends_at' => Carbon::parse($d['ends_at'], $tz)->utc(), 'note' => $d['note'] ?? null]);

        return response()->json(['data' => ['id' => $t->id]], 201);
    }

    public function deleteTimeOff(Request $r, int $id): Response
    {
        ProTimeOff::where('pro_profile_id', $this->mine($r)->id)->findOrFail($id)->delete();

        return response()->noContent();
    }

    // ── Pedidos na área e propostas ──────────────────────────────────────

    /** GET /profissionais/me/leads */
    public function leads(Request $r, ProRequestService $requests): JsonResponse
    {
        $p = $this->mine($r);
        if ($p->status !== 'active') {
            return response()->json(['data' => [], 'meta' => ['paused' => true]]);
        }

        return response()->json(['data' => $requests->leads($p, $r->only('category_id')), 'meta' => ['billing' => $this->billing->summary($p)]]);
    }

    /** POST /profissionais/me/leads/{id}/quote */
    public function quote(Request $r, int $id, ProRequestService $requests): JsonResponse
    {
        $p = $this->mine($r);
        $req = ProRequest::with('category.parent')->findOrFail($id);
        $d = $r->validate(['message' => ['required', 'string', 'min:20', 'max:2000'], 'price_cents' => ['nullable', 'integer', 'min:100', 'max:100000000', 'required_unless:price_type,visit'],
            'price_type' => ['required', Rule::in(array_keys(ProCatalog::QUOTE_PRICE_TYPES))], 'available_from' => ['nullable', 'date', 'after_or_equal:today'], 'duration_days' => ['nullable', 'integer', 'min:1', 'max:365']],
            ['message.min' => 'Explique o que está incluso, como vai fazer e o prazo (pelo menos 20 letras).']);

        return response()->json(['data' => $requests->quote($p, $req, $d)->card(), 'billing' => $this->billing->summary($p->fresh())], 201);
    }

    /** GET /profissionais/me/quotes — propostas que enviei. */
    public function quotes(Request $r): JsonResponse
    {
        $p = $this->mine($r);
        $rows = ProQuote::with(['request.category', 'request.municipality:id,name,uf', 'request.user:id,name'])->where('pro_profile_id', $p->id)->latest('id')->limit(100)->get();

        return response()->json(['data' => $rows->map(fn ($q) => [...$q->card(), 'request' => $q->request?->leadCard(), 'charged' => $q->charged, 'credits_spent' => $q->credits_spent,
            'thread_id' => \App\Domains\Pros\Models\ProThread::where('pro_profile_id', $p->id)->where('pro_request_id', $q->pro_request_id)->value('id')])->values()]);
    }

    /** POST /profissionais/me/quotes/{id}/withdraw */
    public function withdraw(Request $r, int $id): JsonResponse
    {
        $q = ProQuote::where('pro_profile_id', $this->mine($r)->id)->findOrFail($id);
        if (in_array($q->status, ['sent', 'viewed'], true)) {
            $q->update(['status' => 'withdrawn']);
        }

        return response()->json(['data' => $q->card()]);
    }

    // ── Contratações do profissional ─────────────────────────────────────

    /** GET /profissionais/me/orders?status= */
    public function orders(Request $r): JsonResponse
    {
        $p = $this->mine($r);
        $rows = ProOrder::with(['client:id,name', 'municipality:id,name', 'review'])->where('pro_profile_id', $p->id)
            ->when($r->query('status'), fn ($q, $s) => $q->where('status', $s))->latest('id')->limit(200)->get();

        return response()->json(['data' => $rows->map(fn ($o) => [...$o->card('pro'),
            'thread_id' => \App\Domains\Pros\Models\ProThread::where('pro_order_id', $o->id)->value('id')])->values()]);
    }

    /** POST /profissionais/me/orders/{id}/{action} */
    public function orderAction(Request $r, int $id, string $action, ProOrderService $orders): JsonResponse
    {
        $o = ProOrder::where('pro_profile_id', $this->mine($r)->id)->findOrFail($id);
        $reason = $r->validate(['reason' => ['nullable', 'string', 'max:200']])['reason'] ?? null;

        return response()->json(['data' => $orders->act($r->user(), $o, $action, $reason)->card('pro')]);
    }

    // ── Avaliações e cobrança ────────────────────────────────────────────

    public function reviews(Request $r): JsonResponse
    {
        $p = $this->mine($r);

        return response()->json(['data' => ProReview::with(['client:id,name', 'order:id,title'])->where('pro_profile_id', $p->id)->latest('id')->limit(200)->get()
            ->map(fn ($v) => [...$v->card(), 'status' => $v->status])->values()]);
    }

    public function reply(Request $r, int $id, ProReviewService $reviews): JsonResponse
    {
        $p = $this->mine($r);
        $text = $r->validate(['reply' => ['required', 'string', 'min:2', 'max:1000']])['reply'];

        return response()->json(['data' => $reviews->reply($p, ProReview::findOrFail($id), $text)->card()]);
    }

    /** GET /profissionais/me/billing — plano, créditos, extrato e o que a equipe oferece (preços do banco). */
    public function billing(Request $r): JsonResponse
    {
        $p = $this->mine($r);

        return response()->json(['data' => [
            ...$this->billing->summary($p),
            'plans' => ProPlan::where('is_active', true)->orderBy('sort')->orderBy('price_cents')->get()->map->card()->values(),
            'packages' => ProCreditPackage::where('is_active', true)->orderBy('sort')->get(['id', 'name', 'credits', 'price_cents']),
            'ledger' => ProCreditEntry::where('pro_profile_id', $p->id)->latest('id')->limit(50)->get(['id', 'delta', 'balance_after', 'reason', 'note', 'created_at']),
            'subscriptions' => ProSubscription::with('plan:id,name')->where('pro_profile_id', $p->id)->latest('id')->limit(20)->get()
                ->map(fn ($s) => ['plan' => $s->plan?->name, 'starts_at' => $s->starts_at->toIso8601String(), 'ends_at' => $s->ends_at->toIso8601String(), 'status' => $s->status, 'price_cents' => $s->price_cents]),
        ]]);
    }

    // ── "Estou disponível" (localização obrigatória enquanto disponível) ──

    private function gpsRules(): array
    {
        return ['lat' => ['required', 'numeric', 'between:-90,90'], 'lng' => ['required', 'numeric', 'between:-180,180'], 'accuracy' => ['nullable', 'numeric', 'min:0']];
    }

    /** POST /profissionais/me/available {lat, lng, accuracy} — liga e já grava a posição. */
    public function available(Request $r, ProAvailabilityService $av): JsonResponse
    {
        $p = $this->mine($r);
        $av->start($p, $r->validate($this->gpsRules(), ['lat.required' => 'Para ficar disponível, a localização do aparelho é obrigatória.']));
        $this->audit->log('pros.available_on', $p, [], $r->user()->id);

        return response()->json(['data' => $av->status($p->fresh())]);
    }

    /** POST /profissionais/me/available/ping {lat, lng, accuracy} — posição enquanto disponível. */
    public function availablePing(Request $r, ProAvailabilityService $av): JsonResponse
    {
        $p = $this->mine($r);

        return response()->json(['data' => $av->status($av->ping($p, $r->validate($this->gpsRules())))]);
    }

    /** POST /profissionais/me/unavailable {reason?: manual|gps_denied} — desliga e apaga a posição ao vivo. */
    public function unavailable(Request $r, ProAvailabilityService $av): JsonResponse
    {
        $p = $this->mine($r);
        $reason = $r->validate(['reason' => ['nullable', Rule::in(['manual', 'gps_denied'])]])['reason'] ?? 'manual';
        $av->stop($p, $reason);
        $this->audit->log('pros.available_off', $p, ['reason' => $reason], $r->user()->id);

        return response()->json(['data' => $av->status($p->fresh())]);
    }

    /** POST /profissionais/me/busy {on: bool, order_id?} — "Em atendimento" (online, mas ocupado). */
    public function busy(Request $r, ProAvailabilityService $av): JsonResponse
    {
        $p = $this->mine($r);
        $d = $r->validate(['on' => ['required', 'boolean'], 'order_id' => ['nullable', 'integer']]);

        return response()->json(['data' => $av->status($av->busy($p, (bool) $d['on'], $d['order_id'] ?? null))]);
    }

    // ---------- Currículo e linha do tempo (ADR-052) ----------

    private function credentialRules(): array
    {
        return [
            'type' => ['required', Rule::in(array_keys(ProCatalog::CREDENTIAL_TYPES))], 'title' => ['required', 'string', 'min:3', 'max:160'], 'issuer' => ['nullable', 'string', 'max:160'],
            'year' => ['required', 'integer'], 'month' => ['nullable', 'integer'], 'hours' => ['nullable', 'integer', 'min:1', 'max:20000'], 'valid_until' => ['nullable', 'date'],
            'credential_code' => ['nullable', 'string', 'max:80'], 'description' => ['nullable', 'string', 'max:600'], 'remove_photo' => ['nullable', 'boolean'],
            'photo' => ['nullable', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:'.(1024 * (int) config('onibus.realestate.max_upload_mb'))],
        ];
    }

    private function experienceRules(): array
    {
        return [
            'kind' => ['required', Rule::in(array_keys(ProCatalog::EXPERIENCE_KINDS))], 'title' => ['required', 'string', 'min:2', 'max:120'], 'organization' => ['nullable', 'string', 'max:160'],
            'municipality_id' => ['nullable', 'integer', 'exists:municipalities,id'], 'start_year' => ['required', 'integer'], 'start_month' => ['nullable', 'integer'],
            'end_year' => ['nullable', 'integer'], 'end_month' => ['nullable', 'integer'], 'current' => ['nullable', 'boolean'], 'description' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** GET /profissionais/me/resume — certificados e experiências (com fotos ainda processando). */
    public function resume(Request $r, \App\Domains\Pros\Services\ProResumeService $resume): JsonResponse
    {
        return response()->json(['data' => $resume->forProfile($this->mine($r), true), 'meta' => ['credential_types' => ProCatalog::CREDENTIAL_TYPES, 'experience_kinds' => ProCatalog::EXPERIENCE_KINDS]]);
    }

    /** POST /profissionais/me/credentials (multipart, foto opcional) */
    public function credentialStore(Request $r, \App\Domains\Pros\Services\ProResumeService $resume): JsonResponse
    {
        $p = $this->mine($r);
        $c = $resume->saveCredential($p, $r->validate($this->credentialRules()), $r->file('photo'));

        return response()->json(['data' => $c->card(true)], 201);
    }

    /** POST /profissionais/me/credentials/{id} (multipart; POST para aceitar arquivo) */
    public function credentialUpdate(Request $r, int $id, \App\Domains\Pros\Services\ProResumeService $resume): JsonResponse
    {
        $p = $this->mine($r);
        $c = $p->credentials()->findOrFail($id);

        return response()->json(['data' => $resume->saveCredential($p, $r->validate($this->credentialRules()), $r->file('photo'), $c)->card(true)]);
    }

    public function credentialDelete(Request $r, int $id, \App\Domains\Pros\Services\ProResumeService $resume): Response
    {
        $resume->deleteCredential($this->mine($r)->credentials()->findOrFail($id));

        return response()->noContent();
    }

    public function experienceStore(Request $r, \App\Domains\Pros\Services\ProResumeService $resume): JsonResponse
    {
        $e = $resume->saveExperience($this->mine($r), $r->validate($this->experienceRules()));

        return response()->json(['data' => $e->load('municipality')->card()], 201);
    }

    public function experienceUpdate(Request $r, int $id, \App\Domains\Pros\Services\ProResumeService $resume): JsonResponse
    {
        $p = $this->mine($r);
        $e = $resume->saveExperience($p, $r->validate($this->experienceRules()), $p->experiences()->findOrFail($id));

        return response()->json(['data' => $e->load('municipality')->card()]);
    }

    public function experienceDelete(Request $r, int $id): Response
    {
        $this->mine($r)->experiences()->findOrFail($id)->delete();

        return response()->noContent();
    }

    /** GET /profissionais/me/timeline — minha linha do tempo (inclui serviços que tirei do público). */
    public function timeline(Request $r, \App\Domains\Pros\Services\ProResumeService $resume): JsonResponse
    {
        $d = $r->validate(['page' => ['nullable', 'integer', 'min:1'], 'filter' => ['nullable', Rule::in(['all', 'platform', 'career', 'credentials'])]]);

        return response()->json($resume->timeline($this->mine($r), (int) ($d['page'] ?? 1), 25, true, $d['filter'] ?? 'all'));
    }

    /** POST /profissionais/me/orders/{id}/history {show} — mostrar/ocultar um serviço feito na linha do tempo pública. */
    public function orderHistory(Request $r, int $id): JsonResponse
    {
        $o = ProOrder::where('pro_profile_id', $this->mine($r)->id)->where('status', 'done')->findOrFail($id);
        $o->update(['in_history' => $r->validate(['show' => ['required', 'boolean']])['show']]);

        return response()->json(['data' => ['id' => $o->id, 'in_history' => $o->in_history]]);
    }
}
