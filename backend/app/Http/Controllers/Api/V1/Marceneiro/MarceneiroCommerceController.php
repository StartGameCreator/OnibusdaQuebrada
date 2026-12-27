<?php

namespace App\Http\Controllers\Api\V1\Marceneiro;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Marcenaria\Engine\OrderFlow;
use App\Domains\Marcenaria\Engine\QuoteCalculator;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\PaymentAccount;
use App\Domains\Marcenaria\Models\Project;
use App\Domains\Marcenaria\Models\Quote;
use App\Domains\Marcenaria\Models\Review;
use App\Domains\Marcenaria\Models\Warranty;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Payments\MercadoPagoMarketplace;
use App\Domains\Marcenaria\Services\ChargeService;
use App\Domains\Marcenaria\Services\CommerceService;
use App\Domains\Marcenaria\Services\WorkshopAccess;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

/** Fase 4 (ADR-066): orçamentos, pedidos, pagamentos (Mercado Pago marketplace), webhook e estorno. */
class MarceneiroCommerceController extends Controller
{
    public function __construct(private readonly WorkshopAccess $access, private readonly CommerceService $commerce, private readonly MercadoPagoMarketplace $mp) {}

    private function m(Request $r, int $w, string $perm): WorkshopMember
    {
        return $this->access->member($r->user(), $w, $perm);
    }

    private static function quoteRules(): array
    {
        return ['commercial_mode' => ['required', Rule::in(array_keys(McCatalog::COMMERCIAL_MODES))], 'services' => ['present', 'array', 'max:40'],
            'services.*.kind' => ['required', Rule::in(QuoteCalculator::KINDS)], 'services.*.description' => ['required', 'string', 'max:200'],
            'services.*.quantity' => ['required', 'numeric', 'min:0.001', 'max:100000'], 'services.*.unit' => ['required', 'string', 'max:8'],
            'services.*.unit_price_cents' => ['required', 'integer', 'min:0', 'max:100000000'], 'overhead_bp' => ['nullable', 'integer', 'between:0,10000'],
            'margin_bp' => ['nullable', 'integer', 'between:0,30000'], 'discount_cents' => ['nullable', 'integer', 'min:0', 'max:1000000000'], 'tax_bp' => ['nullable', 'integer', 'between:0,3000'],
            'notes' => ['nullable', 'string', 'max:3000']];
    }

    // ------------------------------------------------------------------ painel: orçamentos

    public function quotes(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->m($r, $workshop, 'projects.view');
        $p = Project::where('workshop_id', $m->workshop_id)->findOrFail($id);

        return response()->json(['data' => Quote::where('project_id', $p->id)->orderByDesc('version')->get()->map(fn ($q) => $q->toApiArray(true)),
            'modes' => McCatalog::COMMERCIAL_MODES]);
    }

    public function previewQuote(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->m($r, $workshop, 'quotes.manage');
        $p = Project::where('workshop_id', $m->workshop_id)->with('currentVersion')->findOrFail($id);

        return response()->json(['data' => $this->commerce->preview($p, $r->validate(self::quoteRules()))]);
    }

    public function storeQuote(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->m($r, $workshop, 'quotes.manage');
        $p = Project::where('workshop_id', $m->workshop_id)->with('currentVersion')->findOrFail($id);

        $d = $r->validate(self::quoteRules());
        // segundo nível (ADR-070): registra antes para que, se o cliente for quem paga, a taxa deste orçamento já entre nele;
        // se o orçamento falhar, o uso é cancelado (e estornado da carteira, se tiver saído dela)
        $charges = app(ChargeService::class);
        $event = $charges->record($charges->authorize('quote_create', $m->workshop, $r->user(), $p), $m->workshop, $r->user(), $p);
        try {
            $q = $this->commerce->createQuote($p, $r->user(), $d);
        } catch (Throwable $e) {
            $charges->cancel($event, $r->user());
            throw $e;
        }

        return response()->json(['data' => $q->toApiArray(true)], 201);
    }

    public function sendQuote(Request $r, int $workshop, int $quoteId): JsonResponse
    {
        $m = $this->m($r, $workshop, 'quotes.manage');
        $q = Quote::where('workshop_id', $m->workshop_id)->with('project')->findOrFail($quoteId);

        return response()->json(['data' => $this->commerce->sendQuote($q, $r->user())->toApiArray(true)]);
    }

    // ------------------------------------------------------------------ painel: vendas

    public function orders(Request $r, int $workshop): JsonResponse
    {
        $m = $this->m($r, $workshop, 'quotes.manage');
        $list = Order::where('workshop_id', $m->workshop_id)->when($r->query('status'), fn ($q, $s) => $q->where('status', $s))->orderByDesc('id')->limit(300)->get();

        return response()->json(['data' => $list->map(fn ($o) => $o->toApiArray(true)), 'labels' => OrderFlow::LABELS,
            'counts' => Order::where('workshop_id', $m->workshop_id)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')]);
    }

    public function order(Request $r, int $workshop, int $orderId): JsonResponse
    {
        $m = $this->m($r, $workshop, 'quotes.manage');
        $o = Order::where('workshop_id', $m->workshop_id)->findOrFail($orderId);

        return response()->json(['data' => $o->toApiArray(true) + ['delivery_address' => $o->delivery_address, 'payments' => $o->payments()->get()->map(fn ($p) => ['id' => $p->id,
            'provider' => $p->provider, 'status' => $p->status, 'method' => $p->method, 'amount_cents' => $p->amount_cents, 'fee_cents' => $p->fee_cents, 'marketplace_fee_cents' => $p->marketplace_fee_cents,
            'net_cents' => $p->net_cents, 'approved_at' => $p->approved_at?->toIso8601String()])]]);
    }

    public function orderStatus(Request $r, int $workshop, int $orderId): JsonResponse
    {
        $m = $this->m($r, $workshop, 'production.manage');
        $d = $r->validate(['status' => ['required', Rule::in(OrderFlow::MANUAL)]]);
        $o = Order::where('workshop_id', $m->workshop_id)->findOrFail($orderId);

        return response()->json(['data' => $this->commerce->setStatus($o, $r->user(), $d['status'])->toApiArray(true)]);
    }

    public function offlinePayment(Request $r, int $workshop, int $orderId): JsonResponse
    {
        $m = $this->m($r, $workshop, 'finance.view');
        if ($m->role !== 'owner' && $m->role !== 'manager') {
            throw new TrackingException('forbidden', 'Só dono ou gerente dá baixa de pagamento.', 403);
        }
        $d = $r->validate(['method' => ['required', 'in:pix,dinheiro,cartao,transferencia']]);
        $o = Order::where('workshop_id', $m->workshop_id)->findOrFail($orderId);

        return response()->json(['data' => $this->commerce->offlinePayment($o, $r->user(), $d['method'])->toApiArray(true)]);
    }

    public function refund(Request $r, int $workshop, int $orderId): JsonResponse
    {
        $m = $this->m($r, $workshop, 'finance.view');
        if ($m->role !== 'owner') {
            throw new TrackingException('forbidden', 'Só o dono da marcenaria pode estornar.', 403);
        }
        $d = $r->validate(['reason' => ['nullable', 'string', 'max:200']]);
        $o = Order::where('workshop_id', $m->workshop_id)->findOrFail($orderId);

        return response()->json(['data' => $this->commerce->refund($o, $r->user(), $d['reason'] ?? null)->toApiArray(true)]);
    }

    // ------------------------------------------------------------------ painel: conta Mercado Pago

    public function account(Request $r, int $workshop): JsonResponse
    {
        $m = $this->m($r, $workshop, 'finance.view');

        return response()->json(['data' => $this->commerce->accountStatus($m->workshop)]);
    }

    public function connect(Request $r, int $workshop): JsonResponse
    {
        $m = $this->m($r, $workshop, 'finance.view');
        if ($m->role !== 'owner') {
            throw new TrackingException('forbidden', 'Só o dono liga a conta que recebe o dinheiro.', 403);
        }

        return response()->json(['data' => ['url' => $this->mp->authorizeUrl($m->workshop, $r->user()->id)]]);
    }

    public function disconnect(Request $r, int $workshop, AuditLogger $audit): JsonResponse
    {
        $m = $this->m($r, $workshop, 'finance.view');
        if ($m->role !== 'owner') {
            throw new TrackingException('forbidden', 'Só o dono pode desligar.', 403);
        }
        PaymentAccount::where('workshop_id', $m->workshop_id)->update(['status' => 'revoked', 'access_token' => null, 'refresh_token' => null]);
        $audit->log('marcenaria.mp_disconnected', $m->workshop, [], $r->user()->id);

        return response()->json(['data' => $this->commerce->accountStatus($m->workshop)]);
    }

    /** GET /marceneiro/mercadopago/retorno — volta do OAuth (público; o state criptografado diz a marcenaria e quem pediu). */
    public function oauthReturn(Request $r, AuditLogger $audit): RedirectResponse
    {
        $front = rtrim((string) config('onibus.marceneiro_frontend_url'), '/');
        try {
            $s = $this->mp->readState((string) $r->query('state'));
            $member = WorkshopMember::where('workshop_id', $s['workshop_id'])->where('user_id', $s['user_id'])->where('status', 'active')->where('role', 'owner')->first();
            if (! $member || ! $r->query('code')) {
                throw new TrackingException('mp_denied', 'Ligação não autorizada.', 403);
            }
            $acc = $this->mp->exchange($s['workshop_id'], (string) $r->query('code'));
            $audit->log('marcenaria.mp_connected', $member->workshop, ['mp_user_id' => $acc->mp_user_id, 'live' => $acc->live_mode], $s['user_id']);

            return redirect()->away("{$front}/painel/{$s['workshop_id']}/vendas?mp=ok");
        } catch (Throwable $e) {
            report($e);

            return redirect()->away("{$front}/painel?mp=erro");
        }
    }

    /** POST /marceneiro/mercadopago/webhook — sempre 200 rápido; o processamento confere assinatura e consulta a API. */
    public function webhook(Request $r): JsonResponse
    {
        $headers = ['x-signature' => $r->header('x-signature'), 'x-request-id' => $r->header('x-request-id')];
        $out = $this->commerce->webhook($headers, $r->query(), (array) $r->json()->all());

        return response()->json(['ok' => $out['status'] !== 'retry', 'status' => $out['status']], ['invalid_signature' => 401, 'retry' => 500][$out['status']] ?? 200);
    }

    // ------------------------------------------------------------------ cliente

    public function myQuote(Request $r, int $quoteId): JsonResponse
    {
        $q = Quote::with('project', 'workshop')->findOrFail($quoteId);
        if ($q->project->customer_user_id !== $r->user()->id || $q->status === 'draft') {
            throw new TrackingException('not_found', 'Orçamento não encontrado.', 404);
        }
        // cliente abriu o orçamento enviado: projeto passa a "Aguardando aprovação"
        if ($q->status === 'sent' && $q->project->status === 'quote_sent' && ! $q->isExpired()) {
            $q->project->update(['status' => 'awaiting_approval']);
        }

        return response()->json(['data' => $q->toApiArray(false) + ['project' => ['id' => $q->project->id, 'title' => $q->project->title, 'code' => $q->project->code],
            'workshop' => ['slug' => $q->workshop->slug, 'trade_name' => $q->workshop->trade_name, 'warranty_policy' => $q->workshop->warranty_policy, 'payment_terms' => $q->workshop->payment_terms]]]);
    }

    public function myProjectQuotes(Request $r, int $id): JsonResponse
    {
        $p = Project::where('customer_user_id', $r->user()->id)->findOrFail($id);

        return response()->json(['data' => Quote::where('project_id', $p->id)->where('status', '!=', 'draft')->orderByDesc('version')->get()->map(fn ($q) => $q->toApiArray(false))]);
    }

    public function acceptQuote(Request $r, int $quoteId): JsonResponse
    {
        $d = $r->validate(['delivery_address' => ['required', 'string', 'min:8', 'max:300'], 'terms' => ['accepted']]);
        $q = Quote::with('project', 'items')->findOrFail($quoteId);

        return response()->json(['data' => $this->commerce->acceptQuote($q, $r->user(), $d['delivery_address'])->toApiArray(false)], 201);
    }

    public function rejectQuote(Request $r, int $quoteId): JsonResponse
    {
        $d = $r->validate(['reason' => ['nullable', 'string', 'max:300']]);
        $q = Quote::with('project')->findOrFail($quoteId);

        return response()->json(['data' => $this->commerce->rejectQuote($q, $r->user(), $d['reason'] ?? null)->toApiArray(false)]);
    }

    public function myOrders(Request $r): JsonResponse
    {
        return response()->json(['data' => Order::where('customer_user_id', $r->user()->id)->orderByDesc('id')->limit(100)->get()->map(fn ($o) => $o->toApiArray(false))]);
    }

    public function myOrder(Request $r, int $orderId): JsonResponse
    {
        $o = Order::where('customer_user_id', $r->user()->id)->findOrFail($orderId);
        $w = Warranty::where('order_id', $o->id)->first();
        $last = $o->payments()->first();

        return response()->json(['data' => $o->toApiArray(false) + [
            'payment' => $last ? ['status' => $last->status, 'provider' => $last->provider, 'approved_at' => $last->approved_at?->toIso8601String()] : null,
            'checkout_enabled' => $this->mp->checkoutEnabled() && PaymentAccount::where('workshop_id', $o->workshop_id)->where('status', 'connected')->exists(),
            'warranty' => $w ? ['starts_on' => $w->starts_on->toDateString(), 'ends_on' => $w->ends_on->toDateString(), 'terms' => $w->terms] : null,
            'reviewed' => Review::where('order_id', $o->id)->exists(),
            'assemblies' => MarceneiroOpsController::assemblies($o->id), 'can_schedule_assembly' => in_array($o->status, ['ready', 'in_transit'], true) && $o->kind !== 'project_only',
            'note' => 'O pagamento só aparece como aprovado depois que o Mercado Pago confirma para a plataforma (pode levar alguns minutos).']]);
    }

    public function pay(Request $r, int $orderId): JsonResponse
    {
        $o = Order::findOrFail($orderId);

        return response()->json(['data' => $this->commerce->checkout($o, $r->user())]);
    }
}
