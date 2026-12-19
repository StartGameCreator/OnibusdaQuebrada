<?php

namespace App\Http\Controllers\Api\V1\Marceneiro;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Marcenaria\Models\Conversation;
use App\Domains\Marcenaria\Models\FinancialTransaction;
use App\Domains\Marcenaria\Models\Inventory;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\Visit;
use App\Domains\Marcenaria\Models\Warranty;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Services\ConversationService;
use App\Domains\Marcenaria\Services\OperationsService;
use App\Domains\Marcenaria\Services\VisitService;
use App\Domains\Marcenaria\Services\WorkshopAccess;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** ADR-067: agenda de montagem, anexos e aprovações na conversa, produção (Kanban), estoque, financeiro, garantias e relatórios. */
class MarceneiroOpsController extends Controller
{
    public function __construct(private readonly WorkshopAccess $access, private readonly OperationsService $ops, private readonly ConversationService $chat) {}

    private function m(Request $r, int $w, string $perm): WorkshopMember
    {
        return $this->access->member($r->user(), $w, $perm);
    }

    private const FILE_RULE = ['required', 'file', 'max:25600', 'mimetypes:image/jpeg,image/png,image/webp,audio/webm,audio/ogg,audio/mpeg,audio/mp4,audio/x-m4a,video/webm,video/mp4,video/quicktime,application/pdf'];

    // ------------------------------------------------------------------ cliente: montagem, anexos, aprovações

    public function scheduleAssembly(Request $r, int $orderId, VisitService $visits): JsonResponse
    {
        $d = $r->validate(['starts_at' => ['required', 'date'], 'notes' => ['nullable', 'string', 'max:500']]);
        $o = Order::where('customer_user_id', $r->user()->id)->with('workshop')->findOrFail($orderId);

        return response()->json(['data' => $visits->requestAssembly($o, $r->user(), $d)->toApiArray(true)], 201);
    }

    private function myConversation(Request $r, int $id): Conversation
    {
        return Conversation::where('customer_user_id', $r->user()->id)->findOrFail($id);
    }

    public function customerAttach(Request $r, int $id): JsonResponse
    {
        $r->validate(['file' => self::FILE_RULE, 'caption' => ['nullable', 'string', 'max:500']]);

        return response()->json(['data' => $this->chat->attach($this->myConversation($r, $id), $r->user(), 'customer', $r->file('file'), $r->input('caption'))->toApiArray()], 201);
    }

    public function customerFile(Request $r, int $id, int $mid): \Symfony\Component\HttpFoundation\Response
    {
        $f = $this->chat->attachment($this->myConversation($r, $id), $mid);

        return \App\Domains\Marcenaria\Support\PrivateFiles::respond($f['disk'], $f['path'], $f['name'], $f['mime'], true);
    }

    public function customerApproval(Request $r, int $id, int $mid): JsonResponse
    {
        $d = $r->validate(['approved' => ['required', 'boolean'], 'comment' => ['nullable', 'string', 'max:500']]);

        return response()->json(['data' => $this->chat->decideApproval($this->myConversation($r, $id), $r->user(), $mid, (bool) $d['approved'], $d['comment'] ?? null)->toApiArray()]);
    }

    // ------------------------------------------------------------------ painel: anexos e aprovações

    private function panelConversation(Request $r, int $w, int $id, string $perm = 'chat'): Conversation
    {
        $m = $this->m($r, $w, $perm);

        return Conversation::where('workshop_id', $m->workshop_id)->findOrFail($id);
    }

    public function panelAttach(Request $r, int $workshop, int $id): JsonResponse
    {
        $r->validate(['file' => self::FILE_RULE, 'caption' => ['nullable', 'string', 'max:500']]);

        return response()->json(['data' => $this->chat->attach($this->panelConversation($r, $workshop, $id), $r->user(), 'workshop', $r->file('file'), $r->input('caption'))->toApiArray()], 201);
    }

    public function panelFile(Request $r, int $workshop, int $id, int $mid): \Symfony\Component\HttpFoundation\Response
    {
        $f = $this->chat->attachment($this->panelConversation($r, $workshop, $id), $mid);

        return \App\Domains\Marcenaria\Support\PrivateFiles::respond($f['disk'], $f['path'], $f['name'], $f['mime'], true);
    }

    public function panelApproval(Request $r, int $workshop, int $id): JsonResponse
    {
        $d = $r->validate(['title' => ['required', 'string', 'max:120'], 'description' => ['required', 'string', 'max:2000']]);

        return response()->json(['data' => $this->chat->requestApproval($this->panelConversation($r, $workshop, $id, 'projects.manage'), $r->user(), $d['title'], $d['description'])->toApiArray()], 201);
    }

    // ------------------------------------------------------------------ produção

    public function board(Request $r, int $workshop): JsonResponse
    {
        $m = $this->m($r, $workshop, 'production.view');

        return response()->json(['data' => $this->ops->board($m->workshop_id)]);
    }

    public function moveCard(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->m($r, $workshop, 'production.manage');
        $d = $r->validate(['stage' => ['sometimes', Rule::in(array_keys(McCatalog::PRODUCTION_STAGES))], 'position' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'assigned_user_id' => ['sometimes', 'nullable', 'integer'], 'due_on' => ['sometimes', 'nullable', 'date'], 'notes' => ['sometimes', 'nullable', 'string', 'max:500']]);
        $this->ops->moveCard($m->workshop_id, $id, $d, $r->user()->id);

        return response()->json(['data' => $this->ops->board($m->workshop_id)]);
    }

    // ------------------------------------------------------------------ estoque

    public function stock(Request $r, int $workshop): JsonResponse
    {
        $m = $this->m($r, $workshop, 'production.view');

        return response()->json(['data' => $this->ops->stock($m->workshop_id)]);
    }

    public function stockMove(Request $r, int $workshop): JsonResponse
    {
        $m = $this->m($r, $workshop, 'production.manage');
        $d = $r->validate(['item_type' => ['required', 'in:material,hardware,product'], 'item_id' => ['required', 'integer'], 'kind' => ['required', 'in:in,out,adjust'],
            'quantity' => ['required', 'numeric', 'min:0', 'max:1000000'], 'note' => ['nullable', 'string', 'max:200']]);
        if ($d['kind'] === 'adjust' && ! $m->can('stock.adjust')) { // ajuste de inventário é permissão própria (ADR-074, seção 41)
            throw new \App\Domains\Tracking\Exceptions\TrackingException('forbidden', 'Seu acesso não permite ajustar o estoque.', 403);
        }
        $inv = $this->ops->move($m->workshop_id, $d['item_type'], (int) $d['item_id'], $d['kind'], (float) $d['quantity'], $d['note'] ?? null, $r->user()->id, 'manual');

        return response()->json(['data' => ['id' => $inv->id, 'quantity' => $inv->quantity]], 201);
    }

    public function stockItem(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->m($r, $workshop, 'production.manage');
        $d = $r->validate(['min_quantity' => ['nullable', 'numeric', 'min:0', 'max:1000000'], 'location' => ['nullable', 'string', 'max:60']]);
        Inventory::where('workshop_id', $m->workshop_id)->findOrFail($id)->update($d);

        return response()->json(['data' => $this->ops->stock($m->workshop_id)]);
    }

    // ------------------------------------------------------------------ financeiro

    public function finance(Request $r, int $workshop): JsonResponse
    {
        $m = $this->m($r, $workshop, 'finance.view');
        $list = FinancialTransaction::where('workshop_id', $m->workshop_id)->when($r->query('kind'), fn ($q, $k) => $q->where('kind', $k))
            ->when($r->query('status'), fn ($q, $s) => $q->where('status', $s))->orderBy('due_on')->orderBy('id')->limit(500)->get();

        return response()->json(['data' => $list->map->toApiArray(), 'categories' => McCatalog::FINANCE_CATEGORIES]);
    }

    public function financeSave(Request $r, int $workshop, AuditLogger $audit, ?int $id = null): JsonResponse
    {
        $m = $this->m($r, $workshop, 'finance.manage');
        if ($id) {
            $t = FinancialTransaction::where('workshop_id', $m->workshop_id)->findOrFail($id);
            if ($t->payment_id) {
                throw new TrackingException('locked', 'Lançamento gerado por pagamento não se edita: faça um estorno ou ajuste.', 422);
            }
            $d = $r->validate(['status' => ['sometimes', 'in:open,paid,cancelled'], 'paid_on' => ['nullable', 'date'], 'due_on' => ['sometimes', 'date'],
                'amount_cents' => ['sometimes', 'integer', 'min:1', 'max:10000000000'], 'description' => ['sometimes', 'string', 'max:200'], 'counterparty' => ['nullable', 'string', 'max:120']]);
            if (($d['status'] ?? null) === 'paid' && empty($d['paid_on'])) {
                $d['paid_on'] = today()->toDateString();
            }
            $t->update($d);
            $audit->log('marcenaria.finance_updated', $t, array_keys($d), $r->user()->id);

            return response()->json(['data' => $t->toApiArray()]);
        }
        $d = $r->validate(['kind' => ['required', 'in:receivable,payable'], 'category' => ['required', Rule::in(array_keys(McCatalog::FINANCE_CATEGORIES))],
            'description' => ['required', 'string', 'max:200'], 'amount_cents' => ['required', 'integer', 'min:1', 'max:10000000000'], 'due_on' => ['required', 'date'],
            'paid_on' => ['nullable', 'date'], 'counterparty' => ['nullable', 'string', 'max:120']]);
        $t = FinancialTransaction::create($d + ['workshop_id' => $m->workshop_id, 'status' => empty($d['paid_on']) ? 'open' : 'paid', 'created_by_user_id' => $r->user()->id]);
        $audit->log('marcenaria.finance_created', $t, ['kind' => $t->kind], $r->user()->id);

        return response()->json(['data' => $t->toApiArray()], 201);
    }

    public function cashflow(Request $r, int $workshop): JsonResponse
    {
        $m = $this->m($r, $workshop, 'finance.view');

        return response()->json(['data' => $this->ops->cashflow($m->workshop_id)]);
    }

    public function reports(Request $r, int $workshop): JsonResponse
    {
        $m = $this->m($r, $workshop, 'finance.view');

        return response()->json(['data' => $this->ops->reports($m->workshop_id)]);
    }

    // ------------------------------------------------------------------ garantias

    public function warranties(Request $r, int $workshop): JsonResponse
    {
        $m = $this->m($r, $workshop, 'quotes.manage');

        return response()->json(['data' => $this->ops->warranties($m->workshop_id)]);
    }

    public function warrantyStatus(Request $r, int $workshop, int $id, AuditLogger $audit): JsonResponse
    {
        $m = $this->m($r, $workshop, 'quotes.manage');
        $d = $r->validate(['status' => ['required', 'in:active,claimed,expired']]);
        $w = Warranty::where('workshop_id', $m->workshop_id)->findOrFail($id);
        $w->update($d);
        $audit->log('marcenaria.warranty_'.$d['status'], $w, [], $r->user()->id);

        return response()->json(['data' => $this->ops->warranties($m->workshop_id)]);
    }

    /** Montagens do pedido (cliente). */
    public static function assemblies(int $orderId): array
    {
        return Visit::where('order_id', $orderId)->where('kind', 'assembly')->orderByDesc('starts_at')->get()->map(fn ($v) => $v->toApiArray(true))->all();
    }

    // ------------------------------------------------------------------ chamadas (ADR-071)

    public function callConfig(Request $r, \App\Domains\Marcenaria\Services\CallService $calls): JsonResponse
    {
        return response()->json(['data' => $calls->config($r->user())]);
    }

    public function customerCall(Request $r, int $id, \App\Domains\Marcenaria\Services\CallService $calls): JsonResponse
    {
        $calls->signal($this->myConversation($r, $id), $r->user(), 'customer', $r->validate(\App\Domains\Marcenaria\Services\CallService::rules()));

        return response()->json(['data' => ['ok' => true]]);
    }

    public function panelCall(Request $r, int $workshop, int $id, \App\Domains\Marcenaria\Services\CallService $calls): JsonResponse
    {
        $calls->signal($this->panelConversation($r, $workshop, $id)->load('workshop'), $r->user(), 'workshop', $r->validate(\App\Domains\Marcenaria\Services\CallService::rules()));

        return response()->json(['data' => ['ok' => true]]);
    }
}
