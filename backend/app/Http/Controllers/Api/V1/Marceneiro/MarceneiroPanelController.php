<?php

namespace App\Http\Controllers\Api\V1\Marceneiro;

use App\Domains\Marcenaria\Models\Availability;
use App\Domains\Marcenaria\Models\Conversation;
use App\Domains\Marcenaria\Models\Customer;
use App\Domains\Marcenaria\Models\Offering;
use App\Domains\Marcenaria\Models\Portfolio;
use App\Domains\Marcenaria\Models\PortfolioMedia;
use App\Domains\Marcenaria\Models\QuoteRequest;
use App\Domains\Marcenaria\Models\Review;
use App\Domains\Marcenaria\Models\Visit;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Services\ConversationService;
use App\Domains\Marcenaria\Services\McMediaService;
use App\Domains\Marcenaria\Services\QuoteRequestService;
use App\Domains\Marcenaria\Services\ReviewService;
use App\Domains\Marcenaria\Services\VisitService;
use App\Domains\Marcenaria\Services\WorkshopAccess;
use App\Domains\Marcenaria\Services\WorkshopService;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Painel da marcenaria (tenant). Toda rota recebe {workshop} e passa por WorkshopAccess::member com a permissão
 * do papel; as consultas filtram pelo workshop_id resolvido ali (nunca por id vindo do corpo).
 */
class MarceneiroPanelController extends Controller
{
    public function __construct(private readonly WorkshopAccess $access, private readonly WorkshopService $workshops) {}

    private function m(Request $r, int $workshop, ?string $perm = null): WorkshopMember
    {
        return $this->access->member($r->user(), $workshop, $perm);
    }

    /** GET /marceneiro/painel/{workshop} */
    public function show(Request $r, int $workshop): JsonResponse
    {
        $m = $this->m($r, $workshop);
        $w = $m->workshop;

        return response()->json(['data' => $this->workshops->panelView($w) + [
            'me' => ['role' => $m->role, 'permissions' => $m->permissions(), 'profile_id' => $m->profile_id],
            'modules' => app(\App\Domains\Marcenaria\Services\WorkshopAccess::class)->modules($w), // ERP (ADR-073): menu mostra só o liberado
            'stats' => [
                'leads_new' => QuoteRequest::where('workshop_id', $w->id)->where('status', 'new')->count(),
                'leads_open' => QuoteRequest::where('workshop_id', $w->id)->whereIn('status', ['new', 'contacted', 'visit_scheduled', 'quoted'])->count(),
                'visits_upcoming' => Visit::where('workshop_id', $w->id)->whereIn('status', ['requested', 'confirmed'])->where('starts_at', '>', now())->count(),
                'unread' => (int) Conversation::where('workshop_id', $w->id)->sum('workshop_unread'),
                'customers' => Customer::where('workshop_id', $w->id)->count(),
                'portfolio' => Portfolio::where('workshop_id', $w->id)->count(),
            ],
        ]]);
    }

    /** PUT /marceneiro/painel/{workshop} */
    public function update(Request $r, int $workshop): JsonResponse
    {
        $m = $this->m($r, $workshop, 'workshop.edit');
        $d = $r->validate([
            'kind' => ['sometimes', Rule::in(array_keys(McCatalog::WORKSHOP_KINDS))], 'trade_name' => ['sometimes', 'string', 'min:3', 'max:120'], 'legal_name' => ['nullable', 'string', 'max:160'],
            'document' => ['nullable', 'string', 'max:20'], 'document_type' => ['nullable', 'in:cpf,cnpj'], 'tagline' => ['nullable', 'string', 'max:160'], 'about' => ['nullable', 'string', 'max:5000'],
            'phone' => ['nullable', 'string', 'max:20'], 'whatsapp' => ['nullable', 'string', 'max:20'], 'public_email' => ['nullable', 'email', 'max:160'], 'website' => ['nullable', 'url', 'max:200'],
            'instagram' => ['nullable', 'string', 'max:80'], 'municipality_id' => ['sometimes', 'integer', 'exists:municipalities,id'], 'neighborhood' => ['nullable', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:300'], 'lat' => ['nullable', 'numeric', 'between:-34.5,5.6'], 'lng' => ['nullable', 'numeric', 'between:-74.5,-28'],
            'service_radius_km' => ['sometimes', 'integer', 'between:1,500'], 'service_municipalities' => ['nullable', 'array', 'max:60'], 'service_municipalities.*' => ['integer'],
            'avg_production_days' => ['nullable', 'integer', 'between:1,365'], 'price_from_cents' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'warranty_policy' => ['nullable', 'string', 'max:3000'], 'payment_terms' => ['nullable', 'string', 'max:2000'], 'accepting_orders' => ['sometimes', 'boolean'],
            'next_available_on' => ['nullable', 'date'], 'specialties' => ['sometimes', 'array', 'max:12'], 'specialties.*' => ['string', 'max:40'],
        ]);

        return response()->json(['data' => $this->workshops->panelView($this->workshops->update($m->workshop, $d, $r->user()->id))]);
    }

    /** POST /marceneiro/painel/{workshop}/publicar */
    public function submit(Request $r, int $workshop): JsonResponse
    {
        $m = $this->m($r, $workshop, 'workshop.edit');

        return response()->json(['data' => $this->workshops->panelView($this->workshops->submit($m->workshop, $r->user()->id))]);
    }

    /** POST /marceneiro/painel/{workshop}/imagem {role: logo|cover, file} */
    public function image(Request $r, int $workshop, McMediaService $media): JsonResponse
    {
        $m = $this->m($r, $workshop, 'workshop.edit');
        $d = $r->validate(['role' => ['required', 'in:logo,cover'], 'file' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:15360']]);

        return response()->json(['data' => $media->upload($m->workshop, $d['role'], $r->file('file'))->toApiArray()], 201);
    }

    // ------------------------------------------------------------------ serviços

    /** POST /marceneiro/painel/{workshop}/servicos  PUT …/servicos/{id}  DELETE …/servicos/{id} */
    public function offeringSave(Request $r, int $workshop, ?int $id = null): JsonResponse
    {
        $m = $this->m($r, $workshop, 'services.manage');
        $d = $r->validate(['name' => ['required', 'string', 'max:120'], 'description' => ['nullable', 'string', 'max:600'], 'price_from_cents' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'unit' => ['nullable', Rule::in(array_keys(McCatalog::SERVICE_UNITS))], 'active' => ['nullable', 'boolean'], 'position' => ['nullable', 'integer', 'min:0', 'max:999']]);
        $o = $id ? Offering::where('workshop_id', $m->workshop_id)->findOrFail($id) : null;

        return response()->json(['data' => $this->workshops->saveOffering($m->workshop, $d, $o)], $id ? 200 : 201);
    }

    public function offeringDelete(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->m($r, $workshop, 'services.manage');
        Offering::where('workshop_id', $m->workshop_id)->findOrFail($id)->delete();

        return response()->json(['data' => ['ok' => true]]);
    }

    // ------------------------------------------------------------------ portfólio

    /** GET /marceneiro/painel/{workshop}/portfolio */
    public function portfolio(Request $r, int $workshop): JsonResponse
    {
        $m = $this->m($r, $workshop, 'portfolio.view');

        return response()->json(['data' => Portfolio::where('workshop_id', $m->workshop_id)->with('media')->orderBy('position')->orderByDesc('id')->get()->map(function ($p) {
            $a = $p->toApiArray();
            $a['media'] = $p->media->map->toApiArray()->values(); // no painel aparecem também as fotos em processamento/falha

            return $a;
        })]);
    }

    /** POST /marceneiro/painel/{workshop}/portfolio  PUT …/portfolio/{id} */
    public function portfolioSave(Request $r, int $workshop, ?int $id = null): JsonResponse
    {
        $m = $this->m($r, $workshop, 'portfolio.manage');
        $d = $r->validate(['title' => ['required', 'string', 'max:120'], 'category' => ['required', Rule::in(array_keys(McCatalog::FURNITURE))], 'environment' => ['nullable', 'string', 'max:40'],
            'description' => ['nullable', 'string', 'max:3000'], 'materials' => ['nullable', 'string', 'max:300'], 'year' => ['nullable', 'integer', 'between:1950,'.(now()->year)],
            'featured' => ['nullable', 'boolean'], 'position' => ['nullable', 'integer', 'min:0', 'max:999'], 'status' => ['nullable', 'in:draft,published'], 'cover_media_id' => ['nullable', 'integer']]);
        $d['description'] = isset($d['description']) ? trim(strip_tags($d['description'])) : null;
        if (! empty($d['cover_media_id']) && ! PortfolioMedia::where('workshop_id', $m->workshop_id)->whereKey($d['cover_media_id'])->exists()) {
            unset($d['cover_media_id']);
        }
        if ($id) {
            $p = Portfolio::where('workshop_id', $m->workshop_id)->findOrFail($id);
            $p->update($d);
        } else {
            abort_if(Portfolio::where('workshop_id', $m->workshop_id)->count() >= 200, 422, 'Limite de 200 trabalhos no portfólio.');
            $p = Portfolio::create($d + ['workshop_id' => $m->workshop_id, 'status' => $d['status'] ?? 'published']);
        }

        return response()->json(['data' => $p->load('media')->toApiArray()], $id ? 200 : 201);
    }

    public function portfolioDelete(Request $r, int $workshop, int $id, McMediaService $media): JsonResponse
    {
        $m = $this->m($r, $workshop, 'portfolio.manage');
        $p = Portfolio::where('workshop_id', $m->workshop_id)->findOrFail($id);
        $p->media()->get()->each(fn ($x) => $media->delete($x));
        $p->delete();

        return response()->json(['data' => ['ok' => true]]);
    }

    /** POST /marceneiro/painel/{workshop}/portfolio/{id}/midia (file | video_url, caption) */
    public function portfolioMedia(Request $r, int $workshop, int $id, McMediaService $media): JsonResponse
    {
        $m = $this->m($r, $workshop, 'portfolio.manage');
        $p = Portfolio::where('workshop_id', $m->workshop_id)->findOrFail($id);
        $d = $r->validate(['file' => ['required_without:video_url', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:15360'], 'video_url' => ['required_without:file', 'nullable', 'url', 'max:300'],
            'caption' => ['nullable', 'string', 'max:160']]);
        $x = $r->hasFile('file') ? $media->upload($m->workshop, 'portfolio', $r->file('file'), $p->id, $d['caption'] ?? null)
            : $media->addVideo($m->workshop, $p->id, $d['video_url'], $d['caption'] ?? null);

        return response()->json(['data' => $x->toApiArray()], 201);
    }

    public function mediaDelete(Request $r, int $workshop, int $mediaId, McMediaService $media): JsonResponse
    {
        $m = $this->m($r, $workshop, 'portfolio.manage');
        $x = PortfolioMedia::where('workshop_id', $m->workshop_id)->findOrFail($mediaId);
        abort_if(in_array($x->id, [$m->workshop->logo_media_id, $m->workshop->cover_media_id], true), 422, 'Troque o logo ou a capa enviando outra imagem.');
        $media->delete($x);

        return response()->json(['data' => ['ok' => true]]);
    }

    // ------------------------------------------------------------------ leads e clientes (CRM)

    /** GET /marceneiro/painel/{workshop}/pedidos?status= */
    public function leads(Request $r, int $workshop): JsonResponse
    {
        $m = $this->m($r, $workshop, 'leads.view');
        $p = QuoteRequest::where('workshop_id', $m->workshop_id)->with(['customer', 'municipality'])
            ->when($r->query('status'), fn ($q, $s) => $q->where('status', $s))->orderByDesc('id')->paginate(30);

        return response()->json(['data' => collect($p->items())->map->toApiArray(), 'meta' => ['page' => $p->currentPage(), 'last' => $p->lastPage(), 'total' => $p->total(),
            'by_status' => QuoteRequest::where('workshop_id', $m->workshop_id)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')]]);
    }

    /** POST /marceneiro/painel/{workshop}/pedidos/{id}/situacao {status, reason} */
    public function leadStatus(Request $r, int $workshop, int $id, QuoteRequestService $service): JsonResponse
    {
        $m = $this->m($r, $workshop, 'leads.manage');
        $d = $r->validate(['status' => ['required', 'string', 'max:20'], 'reason' => ['nullable', 'string', 'max:200']]);
        $qr = QuoteRequest::where('workshop_id', $m->workshop_id)->findOrFail($id);

        return response()->json(['data' => $service->setStatus($qr, $d['status'], $d['reason'] ?? null, $r->user()->id)->load(['customer', 'municipality'])->toApiArray()]);
    }

    /** GET /marceneiro/painel/{workshop}/clientes?q= */
    public function customers(Request $r, int $workshop): JsonResponse
    {
        $m = $this->m($r, $workshop, 'customers.view');
        $p = Customer::where('workshop_id', $m->workshop_id)->with('municipality')
            ->when($r->query('q'), fn ($q, $t) => $q->whereLikeText('name', '%'.str_replace(['%', '_'], ['\\%', '\\_'], $t).'%'))->orderByDescNullsLast('last_contact_at')->paginate(30);

        return response()->json(['data' => collect($p->items())->map(fn ($c) => [
            'id' => $c->id, 'name' => $c->name, 'email' => $c->email, 'phone' => $c->phone, 'city' => $c->municipality ? $c->municipality->name.'/'.$c->municipality->uf : null,
            'neighborhood' => $c->neighborhood, 'source' => $c->source, 'person_type' => $c->person_type ?? 'pf', 'document_masked' => $c->document_masked, 'tags' => $c->tags ?? [], 'notes' => $c->notes, 'last_contact_at' => $c->last_contact_at?->toIso8601String(),
            'requests' => QuoteRequest::where('customer_id', $c->id)->count(),
        ]), 'meta' => ['page' => $p->currentPage(), 'last' => $p->lastPage(), 'total' => $p->total()]]);
    }

    /** POST /marceneiro/painel/{workshop}/clientes  PUT …/clientes/{id} */
    public function customerSave(Request $r, int $workshop, ?int $id = null): JsonResponse
    {
        $m = $this->m($r, $workshop, 'customers.manage');
        $d = $r->validate(['name' => ['required', 'string', 'max:120'], 'email' => ['nullable', 'email', 'max:160'], 'phone' => ['nullable', 'string', 'max:20'],
            'municipality_id' => ['nullable', 'integer', 'exists:municipalities,id'], 'neighborhood' => ['nullable', 'string', 'max:80'],
            'source' => ['nullable', \Illuminate\Validation\Rule::in(array_keys(McCatalog::LEAD_SOURCES))], 'tags' => ['nullable', 'array', 'max:10'], 'tags.*' => ['string', 'max:30'], 'notes' => ['nullable', 'string', 'max:3000'],
            // CRM completo (ADR-075): PF/PJ, documento e endereço criptografados, contato responsável, preferências
            'person_type' => ['nullable', 'in:pf,pj'], 'document' => ['nullable', 'string', 'max:20'], 'address' => ['nullable', 'string', 'max:300'], 'contact_name' => ['nullable', 'string', 'max:120'],
            'preferences' => ['nullable', 'array'], 'preferences.materials' => ['nullable', 'array', 'max:20'], 'preferences.materials.*' => ['string', 'max:60'],
            'preferences.finishes' => ['nullable', 'array', 'max:20'], 'preferences.finishes.*' => ['string', 'max:60'], 'preferences.notes' => ['nullable', 'string', 'max:1000']]);
        $d['phone'] = isset($d['phone']) ? (preg_replace('/\D/', '', $d['phone']) ?: null) : null;
        if (array_key_exists('document', $d)) {
            $doc = preg_replace('/\D/', '', (string) $d['document']) ?: null;
            if ($doc !== null) {
                $type = strlen($doc) === 14 ? 'cnpj' : 'cpf';
                if (! ($type === 'cnpj' ? McCatalog::validCnpj($doc) : McCatalog::validCpf($doc))) {
                    throw new \App\Domains\Tracking\Exceptions\TrackingException('invalid_document', $type === 'cnpj' ? 'CNPJ inválido.' : 'CPF inválido.', 422);
                }
                $d['document_masked'] = McCatalog::maskDocument($type, $doc);
                $d['person_type'] ??= $type === 'cnpj' ? 'pj' : 'pf';
            } else {
                $d['document_masked'] = null;
            }
            $d['document'] = $doc;
        }
        $c = $id ? Customer::where('workshop_id', $m->workshop_id)->findOrFail($id) : new Customer(['workshop_id' => $m->workshop_id, 'source' => 'manual']);
        $c->fill($d)->save();

        return response()->json(['data' => ['id' => $c->id]], $id ? 200 : 201);
    }

    // ------------------------------------------------------------------ visitas e agenda

    /** GET /marceneiro/painel/{workshop}/visitas */
    public function visits(Request $r, int $workshop): JsonResponse
    {
        $m = $this->m($r, $workshop, 'visits.view');
        $list = Visit::where('workshop_id', $m->workshop_id)->with('customer')->where('starts_at', '>', now()->subDays(30))->orderBy('starts_at')->limit(300)->get();

        return response()->json(['data' => $list->map(fn ($v) => $v->toApiArray(true)),
            'availability' => Availability::where('workshop_id', $m->workshop_id)->orderBy('weekday')->orderBy('start_time')->get(['weekday', 'start_time', 'end_time', 'slot_minutes'])]);
    }

    /** POST /marceneiro/painel/{workshop}/visitas/{id}/{action} — confirmar | concluir | cancelar */
    public function visitAction(Request $r, int $workshop, int $id, string $action, VisitService $visits): JsonResponse
    {
        $m = $this->m($r, $workshop, 'visits.manage');
        $v = Visit::where('workshop_id', $m->workshop_id)->findOrFail($id);
        $map = ['confirmar' => 'confirm', 'concluir' => 'done', 'cancelar' => 'cancel'];

        return response()->json(['data' => $visits->decide($v, $map[$action], $r->input('reason'))->load('customer')->toApiArray(true)]);
    }

    /** PUT /marceneiro/painel/{workshop}/agenda {windows: [{weekday,start_time,end_time,slot_minutes}]} */
    public function availability(Request $r, int $workshop, VisitService $visits): JsonResponse
    {
        $m = $this->m($r, $workshop, 'visits.manage');
        $d = $r->validate(['windows' => ['present', 'array', 'max:28'], 'windows.*.weekday' => ['required', 'integer', 'between:0,6'],
            'windows.*.start_time' => ['required', 'date_format:H:i'], 'windows.*.end_time' => ['required', 'date_format:H:i'], 'windows.*.slot_minutes' => ['nullable', 'integer', 'in:30,45,60,90,120']]);
        $visits->setAvailability($m->workshop, $d['windows']);

        return response()->json(['data' => Availability::where('workshop_id', $m->workshop_id)->orderBy('weekday')->get(['weekday', 'start_time', 'end_time', 'slot_minutes'])]);
    }

    // ------------------------------------------------------------------ conversas

    /** GET /marceneiro/painel/{workshop}/conversas */
    public function conversations(Request $r, int $workshop, ConversationService $chat): JsonResponse
    {
        $m = $this->m($r, $workshop, 'chat');

        return response()->json(['data' => Conversation::where('workshop_id', $m->workshop_id)->orderByDescNullsLast('last_message_at')->limit(200)->get()->map(fn ($c) => $chat->view($c, 'workshop'))]);
    }

    /** GET /marceneiro/painel/{workshop}/conversas/{id} */
    public function conversation(Request $r, int $workshop, int $id, ConversationService $chat): JsonResponse
    {
        $m = $this->m($r, $workshop, 'chat');
        $c = Conversation::where('workshop_id', $m->workshop_id)->findOrFail($id);
        $chat->read($c, 'workshop');

        return response()->json(['data' => $chat->view($c, 'workshop') + ['messages' => $chat->messages($c, $r->integer('before') ?: null)]]);
    }

    /** POST /marceneiro/painel/{workshop}/conversas/{id} {body} */
    public function send(Request $r, int $workshop, int $id, ConversationService $chat): JsonResponse
    {
        $m = $this->m($r, $workshop, 'chat');
        $c = Conversation::where('workshop_id', $m->workshop_id)->findOrFail($id);
        $d = $r->validate(['body' => ['required', 'string', 'max:4000']]);

        return response()->json(['data' => $chat->send($c, $r->user(), 'workshop', $d['body'])->toApiArray()], 201);
    }

    // ------------------------------------------------------------------ equipe

    /** GET /marceneiro/painel/{workshop}/equipe */
    public function members(Request $r, int $workshop): JsonResponse
    {
        $m = $this->m($r, $workshop, 'members.view');

        return response()->json(['data' => WorkshopMember::where('workshop_id', $m->workshop_id)->whereIn('status', ['active', 'invited'])->with('user:id,name,email,avatar_url')->orderBy('id')->get()
            ->map(fn ($x) => ['id' => $x->id, 'role' => $x->role, 'role_label' => McCatalog::MEMBER_ROLES[$x->role] ?? $x->role, 'status' => $x->status,
                'name' => $x->user?->name, 'email' => $m->can('members.manage') ? ($x->user?->email ?? $x->invited_email) : null, 'avatar' => $x->user?->avatar_url,
                'invite_expires_at' => $x->invite_expires_at?->toIso8601String(), 'is_me' => $x->user_id === $r->user()->id,
                'profile_id' => $x->profile_id, 'branch_ids' => $x->branch_ids])]); // ERP (ADR-073)
    }

    /** POST /marceneiro/painel/{workshop}/equipe {email, role} → devolve o link do convite (enviar pelo WhatsApp/e-mail) */
    public function invite(Request $r, int $workshop): JsonResponse
    {
        $m = $this->m($r, $workshop, 'members.manage');
        $d = $r->validate(['email' => ['required', 'email', 'max:160'], 'role' => ['required', Rule::in(array_keys(McCatalog::MEMBER_ROLES))]]);
        $inv = $this->workshops->invite($m->workshop, $d['email'], $d['role'], $r->user()->id);

        return response()->json(['data' => ['id' => $inv['member']->id, 'url' => $inv['url'], 'expires_at' => $inv['member']->invite_expires_at?->toIso8601String()]], 201);
    }

    /** PUT /marceneiro/painel/{workshop}/equipe/{id} {role}  DELETE …/equipe/{id} */
    public function memberRole(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->m($r, $workshop, 'members.manage');
        $d = $r->validate(['role' => ['required', 'string', 'max:20']]);
        $this->workshops->changeRole($m, WorkshopMember::where('workshop_id', $m->workshop_id)->with('workshop')->findOrFail($id), $d['role']);

        return response()->json(['data' => ['ok' => true]]);
    }

    public function memberRemove(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->m($r, $workshop, 'members.manage');
        $this->workshops->remove($m, WorkshopMember::where('workshop_id', $m->workshop_id)->with('workshop')->findOrFail($id));

        return response()->json(['data' => ['ok' => true]]);
    }

    // ------------------------------------------------------------------ avaliações

    /** GET /marceneiro/painel/{workshop}/avaliacoes  POST …/avaliacoes/{id}/resposta */
    public function reviews(Request $r, int $workshop): JsonResponse
    {
        $m = $this->m($r, $workshop);

        return response()->json(['data' => Review::where('workshop_id', $m->workshop_id)->with('customer:id,name')->orderByDesc('id')->limit(200)->get()->map->toApiArray()]);
    }

    public function reviewReply(Request $r, int $workshop, int $id, ReviewService $reviews): JsonResponse
    {
        $m = $this->m($r, $workshop, 'workshop.edit');
        $d = $r->validate(['reply' => ['required', 'string', 'max:2000']]);

        return response()->json(['data' => $reviews->reply(Review::where('workshop_id', $m->workshop_id)->findOrFail($id), $d['reply'])->toApiArray()]);
    }
}
