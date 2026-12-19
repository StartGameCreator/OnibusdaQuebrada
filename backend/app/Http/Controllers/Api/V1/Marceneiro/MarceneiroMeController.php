<?php

namespace App\Http\Controllers\Api\V1\Marceneiro;

use App\Domains\Marcenaria\Models\Conversation;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\QuoteRequest;
use App\Domains\Marcenaria\Models\Visit;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Marcenaria\Services\ConversationService;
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

/** Marceneiros da Quebrada — área do cliente (logado) e criação de vitrine. */
class MarceneiroMeController extends Controller
{
    /** GET /marceneiro/eu — marcenarias de que faço parte + contadores */
    public function me(Request $r, WorkshopAccess $access): JsonResponse
    {
        $u = $r->user();

        return response()->json(['data' => [
            'workshops' => $access->mine($u),
            'open_requests' => QuoteRequest::where('customer_user_id', $u->id)->whereIn('status', ['new', 'contacted', 'visit_scheduled', 'quoted'])->count(),
            'unread' => (int) Conversation::where('customer_user_id', $u->id)->sum('customer_unread'),
        ]]);
    }

    /** POST /marceneiro/vitrines — criar minha vitrine (vira dono do tenant) */
    public function createWorkshop(Request $r, WorkshopService $workshops): JsonResponse
    {
        $d = $r->validate(['kind' => ['required', Rule::in(array_keys(McCatalog::WORKSHOP_KINDS))], 'trade_name' => ['required', 'string', 'min:3', 'max:120'],
            'municipality_id' => ['required', 'integer', 'exists:municipalities,id']]);
        $w = $workshops->create($r->user(), $d);

        return response()->json(['data' => $workshops->panelView($w)], 201);
    }

    /** POST /marceneiro/convites/{token} — aceitar convite para equipe */
    public function acceptInvite(Request $r, string $token, WorkshopService $workshops): JsonResponse
    {
        $m = $workshops->acceptInvite($r->user(), $token);

        return response()->json(['data' => ['workshop_id' => $m->workshop_id, 'role' => $m->role]]);
    }

    /** POST /marceneiro/profissionais/{slug}/orcamento */
    public function requestQuote(Request $r, string $slug, QuoteRequestService $service): JsonResponse
    {
        $w = Workshop::public()->where('slug', $slug)->firstOrFail();
        $d = $r->validate([
            'title' => ['required', 'string', 'min:5', 'max:120'], 'description' => ['required', 'string', 'min:20', 'max:4000'],
            'category' => ['nullable', Rule::in(array_keys(McCatalog::FURNITURE))], 'budget_range' => ['nullable', Rule::in(array_keys(McCatalog::BUDGET_RANGES))],
            'municipality_id' => ['nullable', 'integer', 'exists:municipalities,id'], 'neighborhood' => ['nullable', 'string', 'max:80'], 'desired_date' => ['nullable', 'date', 'after:today'],
        ]);

        return response()->json(['data' => $service->create($r->user(), $w, $d)->toApiArray()], 201);
    }

    /** GET /marceneiro/meus-pedidos */
    public function myRequests(Request $r): JsonResponse
    {
        $p = QuoteRequest::where('customer_user_id', $r->user()->id)->with(['workshop', 'municipality'])->orderByDesc('id')->paginate(20);

        return response()->json(['data' => collect($p->items())->map->toApiArray(), 'meta' => ['page' => $p->currentPage(), 'last' => $p->lastPage()]]);
    }

    /** POST /marceneiro/meus-pedidos/{id}/cancelar */
    public function cancelRequest(Request $r, int $id, QuoteRequestService $service): JsonResponse
    {
        $qr = QuoteRequest::whereKey($id)->where('customer_user_id', $r->user()->id)->firstOrFail();

        return response()->json(['data' => $service->cancelByCustomer($qr)->toApiArray()]);
    }

    /** POST /marceneiro/profissionais/{slug}/visitas */
    public function requestVisit(Request $r, string $slug, VisitService $visits): JsonResponse
    {
        $w = Workshop::public()->where('slug', $slug)->firstOrFail();
        $d = $r->validate(['starts_at' => ['required', 'date'], 'address' => ['required', 'string', 'min:8', 'max:300'], 'notes' => ['nullable', 'string', 'max:500'],
            'quote_request_id' => ['nullable', 'integer']]);
        $v = $visits->request($r->user(), $w, $d);

        return response()->json(['data' => $v->load('workshop')->toApiArray(true)], 201);
    }

    /** GET /marceneiro/minhas-visitas */
    public function myVisits(Request $r): JsonResponse
    {
        $list = Visit::where('customer_user_id', $r->user()->id)->with('workshop')->orderByDesc('starts_at')->limit(100)->get();

        return response()->json(['data' => $list->map(fn ($v) => $v->toApiArray(true))]);
    }

    /** POST /marceneiro/minhas-visitas/{id}/cancelar */
    public function cancelVisit(Request $r, int $id, VisitService $visits): JsonResponse
    {
        $v = Visit::whereKey($id)->where('customer_user_id', $r->user()->id)->firstOrFail();

        return response()->json(['data' => $visits->cancelByCustomer($v, $r->input('reason'))->toApiArray(true)]);
    }

    /** GET /marceneiro/conversas */
    public function conversations(Request $r, ConversationService $chat): JsonResponse
    {
        $list = Conversation::where('customer_user_id', $r->user()->id)->orderByDesc('last_message_at')->limit(100)->get();

        return response()->json(['data' => $list->map(fn ($c) => $chat->view($c, 'customer'))]);
    }

    /** GET /marceneiro/conversas/{id}?before= */
    public function conversation(Request $r, int $id, ConversationService $chat): JsonResponse
    {
        $c = Conversation::whereKey($id)->where('customer_user_id', $r->user()->id)->firstOrFail();
        $chat->read($c, 'customer');

        return response()->json(['data' => $chat->view($c, 'customer') + ['messages' => $chat->messages($c, $r->integer('before') ?: null)]]);
    }

    /** POST /marceneiro/conversas/{id} {body} */
    public function send(Request $r, int $id, ConversationService $chat): JsonResponse
    {
        $c = Conversation::whereKey($id)->where('customer_user_id', $r->user()->id)->firstOrFail();
        $d = $r->validate(['body' => ['required', 'string', 'max:4000']]);

        return response()->json(['data' => $chat->send($c, $r->user(), 'customer', $d['body'])->toApiArray()], 201);
    }

    /** POST /marceneiro/profissionais/{slug}/conversa — abrir conversa direta com a marcenaria */
    public function startConversation(Request $r, string $slug, ConversationService $chat): JsonResponse
    {
        $w = Workshop::public()->where('slug', $slug)->firstOrFail();
        $c = $chat->open($w->id, $r->user()->id, null, null, 'Conversa');

        return response()->json(['data' => $chat->view($c, 'customer')]);
    }

    /** POST /marceneiro/pedidos/{id}/avaliar — só pedido concluído */
    public function review(Request $r, int $id, ReviewService $reviews): JsonResponse
    {
        $d = $r->validate(['rating' => ['required', 'integer', 'between:1,5'], 'quality' => ['nullable', 'integer', 'between:1,5'], 'punctuality' => ['nullable', 'integer', 'between:1,5'],
            'communication' => ['nullable', 'integer', 'between:1,5'], 'comment' => ['nullable', 'string', 'max:2000']]);

        return response()->json(['data' => $reviews->create($r->user(), Order::findOrFail($id), $d)->toApiArray()], 201);
    }

    /** GET/PUT /marceneiro/notificacoes — consentimento para avisos por WhatsApp (ADR-069). */
    public function notifications(Request $r, \App\Domains\Marcenaria\Services\WhatsAppNotifier $wa): JsonResponse
    {
        return response()->json(['data' => $wa->prefs($r->user()->id)]);
    }

    public function saveNotifications(Request $r, \App\Domains\Marcenaria\Services\WhatsAppNotifier $wa): JsonResponse
    {
        $d = $r->validate(['whatsapp_opt_in' => ['required', 'boolean'], 'phone' => ['nullable', 'string', 'max:20'], 'events' => ['nullable', 'array'], 'events.*' => ['string', 'max:40']]);
        $out = $wa->save($r->user()->id, (bool) $d['whatsapp_opt_in'], $d['phone'] ?? null, $d['events'] ?? null);
        app(\App\Domains\Administration\Services\AuditLogger::class)->log($d['whatsapp_opt_in'] ? 'marcenaria.whatsapp_opt_in' : 'marcenaria.whatsapp_opt_out', null, [], $r->user()->id);

        return response()->json(['data' => $out]);
    }

    /** GET /marceneiro/tutoriais — tutoriais já vistos/pulados por esta pessoa (ADR-072). */
    public function tours(Request $r): JsonResponse
    {
        return response()->json(['data' => \App\Domains\Marcenaria\Models\UserTour::where('user_id', $r->user()->id)->get(['tour', 'status', 'version'])
            ->mapWithKeys(fn ($t) => [$t->tour => ['status' => $t->status, 'version' => (int) $t->version]])]);
    }

    /** POST /marceneiro/tutoriais {items: [{tour, status, version}]} — aceita vários (sincroniza o que foi visto antes de entrar). */
    public function saveTours(Request $r): JsonResponse
    {
        $d = $r->validate(['items' => ['required', 'array', 'min:1', 'max:20'], 'items.*.tour' => ['required', 'string', 'regex:/^[a-z_]{3,40}$/'],
            'items.*.status' => ['required', 'in:done,skipped'], 'items.*.version' => ['nullable', 'integer', 'min:1', 'max:99']]);
        foreach ($d['items'] as $it) {
            \App\Domains\Marcenaria\Models\UserTour::updateOrCreate(['user_id' => $r->user()->id, 'tour' => $it['tour']], ['status' => $it['status'], 'version' => $it['version'] ?? 1]);
        }

        return $this->tours($r);
    }

    /** DELETE /marceneiro/tutoriais — mostrar todos de novo. */
    public function resetTours(Request $r): JsonResponse
    {
        \App\Domains\Marcenaria\Models\UserTour::where('user_id', $r->user()->id)->delete();

        return response()->json(['data' => []]);
    }
}
