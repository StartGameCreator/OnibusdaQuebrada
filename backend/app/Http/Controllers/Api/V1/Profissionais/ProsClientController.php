<?php

namespace App\Http\Controllers\Api\V1\Profissionais;

use App\Domains\Pros\Models\ProMedia;
use App\Domains\Pros\Models\ProOrder;
use App\Domains\Pros\Models\ProProfile;
use App\Domains\Pros\Models\ProQuote;
use App\Domains\Pros\Models\ProRequest;
use App\Domains\Pros\Models\ProThread;
use App\Domains\Pros\Services\ProMediaService;
use App\Domains\Pros\Services\ProOrderService;
use App\Domains\Pros\Services\ProProfileService;
use App\Domains\Pros\Services\ProReportService;
use App\Domains\Pros\Services\ProRequestService;
use App\Domains\Pros\Services\ProReviewService;
use App\Domains\Pros\Services\ProSearchService;
use App\Domains\Pros\Services\ProThreadService;
use App\Domains\Pros\Support\ProCatalog;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Lado do cliente: pedidos de orçamento, propostas, contratações, conversas, avaliações e favoritos. */
class ProsClientController extends Controller
{
    public function __construct(private readonly ProRequestService $requests, private readonly ProThreadService $threads) {}

    private function proBySlug(string $slug): ProProfile
    {
        return ProProfile::where('slug', $slug)->where('status', 'active')->firstOrFail();
    }

    // ── Pedido de orçamento ──────────────────────────────────────────────

    /** POST /profissionais/requests  (target = slug do profissional para pedido direto) */
    public function createRequest(Request $r): JsonResponse
    {
        $d = $r->validate([
            'pro_category_id' => ['required', 'integer'], 'title' => ['required', 'string', 'min:5', 'max:120'], 'description' => ['required', 'string', 'min:20', 'max:3000'],
            'answers' => ['nullable', 'array', 'max:10'], 'answers.*' => ['nullable', 'string', 'max:120'],
            'municipality_id' => ['required', 'integer', 'exists:municipalities,id'], 'administrative_region_id' => ['nullable', 'integer', 'exists:administrative_regions,id'], 'neighborhood' => ['nullable', 'string', 'max:80'], 'lat' => ['nullable', 'numeric', 'required_with:lng'], 'lng' => ['nullable', 'numeric', 'required_with:lat'],
            'urgency' => ['required', Rule::in(array_keys(ProCatalog::URGENCY))], 'budget_cents' => ['nullable', 'integer', 'min:0', 'max:100000000'], 'remote_ok' => ['nullable', 'boolean'],
            'target' => ['nullable', 'string', 'max:80'], 'adult' => ['accepted'],
        ], ['description.min' => 'Conte com mais detalhes o que precisa (pelo menos 20 letras): ajuda a receber propostas certas.', 'adult.accepted' => 'Para contratar serviços é preciso ter 18 anos ou mais.']);
        $target = ! empty($d['target']) ? $this->proBySlug($d['target']) : null;
        $req = $this->requests->create($r->user(), $d, $target);

        return response()->json(['data' => [...$req->leadCard(), 'notified' => $req->notified_count]], 201);
    }

    /** POST /profissionais/requests/{id}/photos */
    public function requestPhoto(Request $r, int $id, ProMediaService $media): JsonResponse
    {
        $req = ProRequest::where('user_id', $r->user()->id)->findOrFail($id);
        $r->validate(['photo' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:'.(1024 * (int) config('onibus.realestate.max_upload_mb'))]]);

        return response()->json(['data' => $media->upload('request', $req->id, 'photo', $r->file('photo'), null, null, (int) config('onibus.pros.request_max_photos'))->toApiArray()], 201);
    }

    /** GET /profissionais/requests — meus pedidos */
    public function myRequests(Request $r): JsonResponse
    {
        $rows = ProRequest::with(['category', 'municipality:id,name,uf', 'region:id,name', 'photos'])->where('user_id', $r->user()->id)->latest('id')->limit(100)->get();
        $unseen = ProQuote::whereIn('pro_request_id', $rows->pluck('id'))->whereNull('viewed_at')->select('pro_request_id', DB::raw('count(*) as n'))->groupBy('pro_request_id')->pluck('n', 'pro_request_id');

        return response()->json(['data' => $rows->map(fn ($q) => [...$q->leadCard(), 'new_quotes' => (int) ($unseen[$q->id] ?? 0), 'notified' => $q->notified_count])->values()]);
    }

    /** GET /profissionais/requests/{id} — pedido + propostas para comparar */
    public function showRequest(Request $r, int $id): JsonResponse
    {
        $req = ProRequest::with(['category', 'municipality:id,name,uf', 'region:id,name', 'photos'])->where('user_id', $r->user()->id)->findOrFail($id);

        return response()->json(['data' => [...$req->leadCard(), 'notified' => $req->notified_count, 'hired_quote_id' => $req->hired_quote_id,
            'order_id' => ProOrder::where('pro_request_id', $req->id)->value('id'), 'quotes' => $this->requests->quotesFor($r->user(), $req)]]);
    }

    /** POST /profissionais/requests/{id}/close  {cancel?} */
    public function closeRequest(Request $r, int $id): JsonResponse
    {
        $req = ProRequest::findOrFail($id);
        $this->requests->close($r->user(), $req, $r->boolean('cancel'));

        return response()->json(['data' => $req->fresh()->leadCard()]);
    }

    /** POST /profissionais/quotes/{id}/accept {address?} */
    public function acceptQuote(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['address' => ['nullable', 'string', 'max:300']]);
        $order = $this->requests->accept($r->user(), ProQuote::with(['request', 'profile'])->findOrFail($id), $d['address'] ?? null);

        return response()->json(['data' => $order->load('profile.avatar', 'profile.mainCategory', 'profile.municipality')->card('client')], 201);
    }

    /** POST /profissionais/quotes/{id}/decline */
    public function declineQuote(Request $r, int $id): JsonResponse
    {
        $q = ProQuote::with('request')->findOrFail($id);
        $this->requests->decline($r->user(), $q);

        return response()->json(['data' => $q->fresh()->card()]);
    }

    // ── Contratação direta e minhas contratações ─────────────────────────

    /** POST /profissionais/p/{slug}/hire {pro_service_id?, starts_at?, title?, details?, address?, municipality_id?} */
    public function hire(Request $r, string $slug, ProOrderService $orders): JsonResponse
    {
        $d = $r->validate(['pro_service_id' => ['nullable', 'integer'], 'starts_at' => ['nullable', 'date_format:Y-m-d H:i'], 'title' => ['nullable', 'required_without:pro_service_id', 'string', 'min:3', 'max:120'],
            'details' => ['nullable', 'string', 'max:2000'], 'address' => ['nullable', 'string', 'max:300'], 'municipality_id' => ['nullable', 'integer', 'exists:municipalities,id'], 'adult' => ['accepted']],
            ['adult.accepted' => 'Para contratar serviços é preciso ter 18 anos ou mais.']);
        $o = $orders->create($r->user(), $this->proBySlug($slug), $d);

        return response()->json(['data' => $o->load('profile.avatar', 'profile.mainCategory', 'profile.municipality')->card('client'),
            'thread_id' => ProThread::where('pro_order_id', $o->id)->value('id')], 201);
    }

    /** GET /profissionais/orders — contratações em que sou cliente */
    public function myOrders(Request $r): JsonResponse
    {
        $rows = ProOrder::with(['profile.avatar', 'profile.mainCategory', 'profile.municipality:id,name,uf', 'profile.licenses', 'review', 'municipality:id,name'])
            ->where('client_id', $r->user()->id)->latest('id')->limit(200)->get();

        return response()->json(['data' => $rows->map(fn ($o) => [...$o->card('client'), 'thread_id' => ProThread::where('pro_order_id', $o->id)->value('id')])->values()]);
    }

    /** POST /profissionais/orders/{id}/{action}  (cancel | done) */
    public function orderAction(Request $r, int $id, string $action, ProOrderService $orders): JsonResponse
    {
        abort_unless(in_array($action, ['cancel', 'done'], true), 404);
        $o = ProOrder::where('client_id', $r->user()->id)->findOrFail($id);
        $reason = $r->validate(['reason' => ['nullable', 'string', 'max:200']])['reason'] ?? null;

        return response()->json(['data' => $orders->act($r->user(), $o, $action, $reason)->card('client')]);
    }

    /** POST /profissionais/orders/{id}/review */
    public function review(Request $r, int $id, ProReviewService $reviews): JsonResponse
    {
        $d = $r->validate(['rating' => ['required', 'integer', 'between:1,5'], 'criteria' => ['nullable', 'array'], 'criteria.*' => ['integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:2000'], 'would_hire_again' => ['nullable', 'boolean']]);

        return response()->json(['data' => $reviews->create($r->user(), ProOrder::with('profile')->findOrFail($id), $d)->load('client', 'order')->card()], 201);
    }

    // ── Conversas ────────────────────────────────────────────────────────

    /** POST /profissionais/p/{slug}/contact {body} */
    public function contact(Request $r, string $slug): JsonResponse
    {
        $body = $r->validate(['body' => ['required', 'string', 'min:2', 'max:2000']])['body'];

        return response()->json(['data' => ['thread_id' => $this->threads->contact($r->user(), $this->proBySlug($slug), $body)->id]], 201);
    }

    /** GET /profissionais/threads */
    public function inbox(Request $r, ProProfileService $profiles): JsonResponse
    {
        return response()->json(['data' => $this->threads->inbox($r->user(), $profiles->mine($r->user()))]);
    }

    /** GET /profissionais/threads/{id}?before= */
    public function thread(Request $r, int $id): JsonResponse
    {
        $t = ProThread::with(['profile.avatar', 'client:id,name'])->findOrFail($id);
        $side = $t->sideOf($r->user()->id);
        abort_unless($side, 404);

        return response()->json(['data' => $this->threads->messages($r->user(), $t, $r->integer('before') ?: null), 'meta' => [
            'id' => $t->id, 'side' => $side, 'subject' => $t->subject, 'pro_request_id' => $t->pro_request_id, 'pro_order_id' => $t->pro_order_id,
            'with' => $side === 'client' ? ['name' => $t->profile->name, 'url_path' => "/p/{$t->profile->slug}", 'avatar' => $t->profile->avatar?->status === 'ready' ? $t->profile->avatar->toApiArray() : null]
                : ['name' => str((string) $t->client?->name)->explode(' ')->first() ?: 'Cliente', 'url_path' => null, 'avatar' => null],
        ]]);
    }

    /** POST /profissionais/threads/{id} {body} */
    public function send(Request $r, int $id): JsonResponse
    {
        $body = $r->validate(['body' => ['required', 'string', 'max:2000']])['body'];
        $m = $this->threads->post($r->user(), ProThread::with('profile')->findOrFail($id), $body);

        return response()->json(['data' => ['id' => $m->id, 'mine' => true, 'kind' => 'text', 'body' => $m->body, 'at' => $m->created_at?->toIso8601String()]], 201);
    }

    // ── Favoritos e denúncias ────────────────────────────────────────────

    public function favorites(Request $r): JsonResponse
    {
        $ids = DB::table('pro_favorites')->where('user_id', $r->user()->id)->orderByDesc('created_at')->pluck('pro_profile_id');

        return response()->json(['data' => ProProfile::with(ProSearchService::WITH)->whereIn('id', $ids)->get()->map(fn ($p) => [...$p->card(), 'available' => $p->status === 'active'])->values()]);
    }

    /** POST /profissionais/p/{slug}/favorite — liga/desliga */
    public function favorite(Request $r, string $slug): JsonResponse
    {
        $p = ProProfile::where('slug', $slug)->firstOrFail();
        $q = DB::table('pro_favorites')->where('user_id', $r->user()->id)->where('pro_profile_id', $p->id);
        $on = ! $q->exists();
        $on ? DB::table('pro_favorites')->insert(['user_id' => $r->user()->id, 'pro_profile_id' => $p->id, 'created_at' => now()]) : $q->delete();

        return response()->json(['data' => ['favorite' => $on]]);
    }

    /** POST /profissionais/reports {type, id, reason, details} */
    public function report(Request $r, ProReportService $reports): JsonResponse
    {
        $d = $r->validate(['type' => ['required', Rule::in(['profile', 'request', 'quote', 'review', 'message'])], 'id' => ['required', 'integer'],
            'reason' => ['required', Rule::in(array_keys(ProCatalog::REPORT_REASONS))], 'details' => ['nullable', 'string', 'max:500']]);
        $reports->report($r->user(), $d['type'], $d['id'], $d['reason'], $d['details'] ?? null);

        return response()->json(['data' => ['ok' => true]], 201);
    }
}
