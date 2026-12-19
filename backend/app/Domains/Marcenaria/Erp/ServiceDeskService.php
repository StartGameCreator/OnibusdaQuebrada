<?php

namespace App\Domains\Marcenaria\Erp;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Engine\AfterSales;
use App\Domains\Marcenaria\Models\Customer;
use App\Domains\Marcenaria\Models\Delivery;
use App\Domains\Marcenaria\Models\FinancialTransaction;
use App\Domains\Marcenaria\Models\LogisticsPhoto;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\ProductionOrder;
use App\Domains\Marcenaria\Models\ProductionPiece;
use App\Domains\Marcenaria\Models\Project;
use App\Domains\Marcenaria\Models\ServiceTicket;
use App\Domains\Marcenaria\Models\TicketEvent;
use App\Domains\Marcenaria\Models\Warranty;
use App\Domains\Marcenaria\Models\WorkCenter;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Services\McNotifier;
use App\Domains\Marcenaria\Services\ProductionService;
use App\Domains\Marcenaria\Services\WorkshopAccess;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Assistência técnica e garantia (ADR-080, seção 25): chamados do painel, da ocorrência da montagem ou do próprio cliente;
 * sugestão de cobertura pela garantia do pedido (a decisão é de quem atende), especificação original (projeto, materiais,
 * ferragens, peças com lote de chapa), peças de reposição (ordem de produção RP- e rascunho de compra), visita técnica
 * (agendamento do tipo assistência na agenda de entregas), custos (peças sem preço = incompleto), cobrança ao cliente
 * quando fora da garantia (vira conta a receber no financeiro), histórico imutável e avaliação.
 */
class ServiceDeskService
{
    public function __construct(private readonly AuditLogger $audit) {}

    private function event(ServiceTicket $t, string $kind, ?string $body, ?int $userId, bool $byCustomer = false): void
    {
        TicketEvent::create(['ticket_id' => $t->id, 'kind' => $kind, 'body' => $body ? mb_substr($body, 0, 2000) : null, 'user_id' => $userId, 'by_customer' => $byCustomer, 'created_at' => now()]);
    }

    private function notify(string $event, array $payload, array $ids): void
    {
        try {
            app(McNotifier::class)->send($event, $payload, $ids);
        } catch (Throwable) {
            // aviso é cortesia: o chamado já está gravado
        }
    }

    private function parts(array $parts): array
    {
        return array_values(array_map(fn ($p) => ['name' => mb_substr((string) $p['name'], 0, 120), 'quantity' => max(1, (int) ($p['quantity'] ?? 1)), 'ref' => isset($p['ref']) ? mb_substr((string) $p['ref'], 0, 40) : null,
            'unit_cents' => isset($p['unit_cents']) && $p['unit_cents'] !== '' ? max(0, (int) $p['unit_cents']) : null], array_slice($parts, 0, 50)));
    }

    /** Abre pelo painel (ou ocorrência). Cliente usa `openByCustomer`. */
    public function open(WorkshopMember $m, array $d): ServiceTicket
    {
        $o = ! empty($d['order_id']) ? Order::where('workshop_id', $m->workshop_id)->findOrFail($d['order_id']) : null;
        $cust = ! empty($d['customer_id']) ? Customer::where('workshop_id', $m->workshop_id)->findOrFail($d['customer_id']) : null;
        if (! $o && ! $cust) {
            throw new TrackingException('no_target', 'Informe o pedido ou o cliente.', 422);
        }

        return $this->create($m->workshop_id, $o, $cust, $d, $m->user_id, false);
    }

    public function openByCustomer(int $userId, int $orderId, array $d): ServiceTicket
    {
        $o = Order::where('customer_user_id', $userId)->findOrFail($orderId);
        if (! in_array($o->status, ['completed', 'assembling', 'in_transit', 'ready'], true)) {
            throw new TrackingException('order_not_delivered', 'A assistência abre depois que o pedido é entregue.', 422);
        }
        if (ServiceTicket::where('order_id', $o->id)->where('customer_user_id', $userId)->whereNotIn('status', ['resolved', 'closed', 'rejected'])->count() >= 3) {
            throw new TrackingException('too_many_open', 'Você já tem chamados abertos para este pedido.', 429);
        }
        $t = $this->create($o->workshop_id, $o, null, $d + ['channel' => 'portal'], null, true, $userId);
        $this->notify('mc.ticket_opened', ['ticket_id' => $t->id, 'workshop_id' => $o->workshop_id, 'code' => $t->code], app(WorkshopAccess::class)->notifyIds($o->workshop_id, 'service.manage'));

        return $t;
    }

    private function create(int $ws, ?Order $o, ?Customer $cust, array $d, ?int $actor, bool $byCustomer, ?int $customerUserId = null): ServiceTicket
    {
        $w = $o ? Warranty::where('order_id', $o->id)->orderByDesc('id')->first() : null;
        $sug = AfterSales::warranty($w?->starts_on?->toDateString(), $w?->ends_on?->toDateString(), today()->toDateString());

        return DB::transaction(function () use ($ws, $o, $cust, $d, $actor, $byCustomer, $customerUserId, $w, $sug) {
            $t = ServiceTicket::create(['workshop_id' => $ws, 'order_id' => $o?->id, 'project_id' => $o?->project_id, 'warranty_id' => $w?->id,
                'customer_user_id' => $customerUserId ?? $o?->customer_user_id, 'customer_id' => $cust?->id, 'channel' => $d['channel'] ?? 'panel',
                'category' => $d['category'], 'priority' => $d['priority'] ?? 'normal', 'description' => mb_substr($d['description'], 0, 2000), 'status' => 'open',
                'warranty_note' => $sug['reason'], 'parts' => $this->parts($d['parts'] ?? []), 'created_by' => $actor]);
            $this->event($t, 'opened', $t->description, $actor, $byCustomer);
            $this->audit->log('marcenaria.ticket_opened', $t, ['channel' => $t->channel, 'warranty_suggestion' => $sug['covered']], $actor);

            return $t;
        });
    }

    private function find(int $ws, int $id, bool $lock = false): ServiceTicket
    {
        return ServiceTicket::where('workshop_id', $ws)->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($id);
    }

    public function list(int $ws, array $f): array
    {
        $q = ServiceTicket::where('workshop_id', $ws)->when($f['status'] ?? null, fn ($q, $v) => $q->whereIn('status', explode(',', $v)))
            ->when($f['order_id'] ?? null, fn ($q, $v) => $q->where('order_id', $v));
        $list = $q->orderByRaw("case priority when 'urgent' then 0 when 'high' then 1 else 2 end")->orderByDesc('id')->limit(300)->get();
        $orders = Order::whereIn('id', $list->pluck('order_id')->filter())->with('customer:id,name')->get()->keyBy('id');
        $custs = Customer::whereIn('id', $list->pluck('customer_id')->filter())->pluck('name', 'id');

        return $list->map(fn ($t) => $this->row($t, $orders[$t->order_id] ?? null, $custs[$t->customer_id] ?? null))->values()->all();
    }

    private function row(ServiceTicket $t, ?Order $o, ?string $custName): array
    {
        return ['id' => $t->id, 'code' => $t->code, 'status' => $t->status, 'status_label' => McCatalog::TICKET_STATUSES[$t->status] ?? $t->status, 'category' => $t->category,
            'category_label' => McCatalog::SERVICE_CATEGORIES[$t->category] ?? $t->category, 'priority' => $t->priority, 'channel' => $t->channel, 'description' => $t->description,
            'order' => $o ? ['id' => $o->id, 'code' => $o->code] : null, 'customer' => $o?->customer?->name ?? $custName, 'under_warranty' => $t->under_warranty, 'warranty_note' => $t->warranty_note,
            'total_cost_cents' => $t->total_cost_cents, 'cost_complete' => $t->cost_complete, 'charged_to' => $t->charged_to, 'customer_rating' => $t->customer_rating,
            'created_at' => $t->created_at?->toIso8601String(), 'resolved_at' => $t->resolved_at?->toIso8601String()];
    }

    public function show(WorkshopMember $m, int $id): array
    {
        $t = $this->find($m->workshop_id, $id);
        $o = $t->order_id ? Order::with('customer:id,name')->find($t->order_id) : null;
        $w = $t->warranty_id ? Warranty::find($t->warranty_id) : null;

        return $this->row($t, $o, $t->customer_id ? Customer::whereKey($t->customer_id)->value('name') : null) + [
            'parts' => $t->parts ?? [], 'labor_minutes' => $t->labor_minutes, 'parts_cost_cents' => $t->parts_cost_cents, 'labor_cost_cents' => $t->labor_cost_cents,
            'travel_cost_cents' => $t->travel_cost_cents, 'extra_cost_cents' => $t->extra_cost_cents, 'receivable_id' => $t->receivable_id, 'resolution' => $t->resolution,
            'customer_comment' => $t->customer_comment, 'assigned_user_id' => $t->assigned_user_id, 'production_order' => $t->production_order_id ? ProductionOrder::find($t->production_order_id)?->only(['id', 'code', 'stage']) : null,
            'warranty' => $w ? ['starts_on' => $w->starts_on?->toDateString(), 'ends_on' => $w->ends_on?->toDateString(), 'status' => $w->status, 'terms' => $w->terms] : null,
            'events' => TicketEvent::where('ticket_id', $t->id)->orderBy('id')->get()->map(fn ($e) => ['kind' => $e->kind, 'body' => $e->body, 'by_customer' => $e->by_customer,
                'user' => $e->user_id ? User::whereKey($e->user_id)->value('name') : null, 'at' => $e->created_at?->toIso8601String()])->all(),
            'visits' => Delivery::where('ticket_id', $t->id)->orderBy('id')->get(['id', 'code', 'status', 'scheduled_start'])->toArray(),
            'photos' => LogisticsPhoto::where('ticket_id', $t->id)->orderBy('id')->get(['id', 'kind', 'by_customer'])->toArray()];
    }

    /** Especificação original para não errar a reposição: projeto, materiais e ferragens do BOM, peças produzidas com chapa/lote. */
    public function specs(WorkshopMember $m, int $id): array
    {
        $t = $this->find($m->workshop_id, $id);
        $p = $t->project_id ? Project::find($t->project_id) : null;
        $bom = [];
        if ($p?->current_version_id) {
            try {
                $bom = app(ProductionService::class)->bom($p)['lines'] ?? [];
            } catch (Throwable) {
                $bom = [];
            }
        }
        $po = ProductionOrder::where('order_id', $t->order_id ?? 0)->pluck('id');
        $pieces = ProductionPiece::whereIn('production_order_id', $po)->with('sheet:id,code,lot')->orderBy('id')->get()
            ->map(fn ($pc) => ['uid' => $pc->uid, 'name' => $pc->name, 'length_mm' => $pc->length_mm, 'width_mm' => $pc->width_mm, 'thickness_mm' => $pc->thickness_mm,
                'material_id' => $pc->material_id, 'sheet' => $pc->sheet?->code, 'lot' => $pc->sheet?->lot])->all();

        return ['project' => $p ? ['id' => $p->id, 'title' => $p->title, 'material_choices' => $p->material_choices] : null,
            'materials' => array_values(array_filter($bom, fn ($l) => in_array($l['type'], ['sheet', 'edge'], true))),
            'hardware' => array_values(array_filter($bom, fn ($l) => $l['type'] === 'hardware')), 'pieces' => $pieces];
    }

    public function update(WorkshopMember $m, int $id, array $d): ServiceTicket
    {
        return DB::transaction(function () use ($m, $id, $d) {
            $t = $this->find($m->workshop_id, $id, true);
            if (in_array($t->status, ['closed', 'rejected'], true)) {
                throw new TrackingException('ticket_closed', 'Chamado encerrado.', 409);
            }
            if (! empty($d['assigned_user_id']) && ! WorkshopMember::where('workshop_id', $m->workshop_id)->where('user_id', $d['assigned_user_id'])->where('status', 'active')->exists()) {
                throw new TrackingException('not_member', 'Responsável precisa ser da equipe.', 422);
            }
            $from = $t->status;
            $fill = array_intersect_key($d, array_flip(['priority', 'category', 'assigned_user_id', 'under_warranty', 'status']));
            if (array_key_exists('parts', $d)) {
                $fill['parts'] = $this->parts($d['parts'] ?? []);
            }
            if (($d['status'] ?? null) === 'resolved') {
                if (trim((string) ($d['resolution'] ?? '')) === '') {
                    throw new TrackingException('resolution_required', 'Descreva a solução.', 422);
                }
                $fill += ['resolution' => mb_substr($d['resolution'], 0, 2000), 'resolved_at' => now()];
            }
            if (($d['status'] ?? null) === 'rejected' && trim((string) ($d['note'] ?? '')) === '') {
                throw new TrackingException('reason_required', 'Explique por que o chamado não procede.', 422);
            }
            if (($d['status'] ?? null) === 'closed') {
                $fill['closed_at'] = now();
            }
            if (array_key_exists('under_warranty', $d) && $d['under_warranty'] && $t->charged_to === 'customer' && $t->receivable_id) {
                throw new TrackingException('already_charged', 'Já há cobrança ao cliente lançada; cancele-a no financeiro antes.', 409);
            }
            $t->update($fill);
            if (isset($d['status']) && $d['status'] !== $from) {
                $this->event($t, 'status', (McCatalog::TICKET_STATUSES[$d['status']] ?? $d['status']).($d['note'] ?? $d['resolution'] ?? null ? ': '.($d['note'] ?? $d['resolution']) : ''), $m->user_id);
                if ($t->customer_user_id) {
                    $this->notify('mc.ticket_status', ['ticket_id' => $t->id, 'order_id' => $t->order_id, 'code' => $t->code, 'status' => $t->status], [$t->customer_user_id]);
                }
            } elseif (array_key_exists('under_warranty', $d)) {
                $this->event($t, 'warranty', $d['under_warranty'] ? 'Atendimento coberto pela garantia.' : 'Atendimento fora da garantia.', $m->user_id);
            } elseif (! empty($d['note'])) {
                $this->event($t, 'note', $d['note'], $m->user_id);
            }
            $this->audit->log('marcenaria.ticket_updated', $t, ['from' => $from, 'fields' => array_keys($fill)], $m->user_id);

            return $t;
        });
    }

    /** Custos do atendimento. Mão de obra pelo custo/hora do centro escolhido; sem centro ou peça sem preço = incompleto. */
    public function costs(WorkshopMember $m, int $id, array $d): ServiceTicket
    {
        $t = $this->find($m->workshop_id, $id);
        $rate = ! empty($d['work_center_id']) ? WorkCenter::where('workshop_id', $m->workshop_id)->findOrFail($d['work_center_id'])->hourly_cost_cents : null;
        $parts = array_map(fn ($p) => $p['unit_cents'] === null ? null : $p['unit_cents'] * $p['quantity'], $t->parts ?? []);
        $c = AfterSales::cost($parts, (int) ($d['labor_minutes'] ?? 0), $rate !== null ? (int) $rate : null, (int) ($d['travel_cost_cents'] ?? 0), (int) ($d['extra_cost_cents'] ?? 0));
        $t->update(['parts_cost_cents' => $c['parts'], 'labor_minutes' => (int) ($d['labor_minutes'] ?? 0), 'labor_cost_cents' => $c['labor'], 'travel_cost_cents' => $c['travel'],
            'extra_cost_cents' => $c['extra'], 'total_cost_cents' => $c['total'], 'cost_complete' => $c['complete']]);
        $this->audit->log('marcenaria.ticket_costs', $t, $c, $m->user_id);

        return $t;
    }

    /** Fora da garantia: lança conta a receber do cliente com o valor informado (decisão humana; nunca automática). */
    public function charge(WorkshopMember $m, int $id, array $d): ServiceTicket
    {
        return DB::transaction(function () use ($m, $id, $d) {
            $t = $this->find($m->workshop_id, $id, true);
            if ($t->under_warranty) {
                throw new TrackingException('under_warranty', 'Atendimento marcado como garantia: não se cobra do cliente.', 409);
            }
            if ($t->receivable_id) {
                throw new TrackingException('already_charged', 'Cobrança já lançada.', 409);
            }
            $o = $t->order_id ? Order::with('customer:id,name')->find($t->order_id) : null;
            $ids = app(FinanceService::class)->create($m, ['kind' => 'receivable', 'description' => "Assistência {$t->code}".($o ? " — pedido {$o->code}" : ''), 'amount_cents' => (int) $d['amount_cents'],
                'due_on' => $d['due_on'], 'counterparty' => $o?->customer?->name ?? Customer::whereKey($t->customer_id)->value('name'), 'project_id' => $t->project_id, 'installments' => 1]);
            FinancialTransaction::whereKey($ids[0])->update(['order_id' => $t->order_id]);
            $t->update(['charged_to' => 'customer', 'receivable_id' => $ids[0], 'under_warranty' => false]);
            $this->event($t, 'charged', 'Cobrança lançada: R$ '.number_format($d['amount_cents'] / 100, 2, ',', '.'), $m->user_id);

            return $t;
        });
    }

    /** Reposição: ordem de produção RP- (vai para o PCP) com as peças escolhidas da especificação original. */
    public function sparePartsOrder(WorkshopMember $m, int $id, array $uids, ?string $notes): ProductionOrder
    {
        return DB::transaction(function () use ($m, $id, $uids, $notes) {
            $t = $this->find($m->workshop_id, $id, true);
            if ($t->production_order_id) {
                throw new TrackingException('already_ordered', 'Já existe ordem de reposição para este chamado.', 409);
            }
            $po = ProductionOrder::where('order_id', $t->order_id ?? 0)->pluck('id');
            $pieces = ProductionPiece::whereIn('production_order_id', $po)->whereIn('uid', $uids)->get();
            if ($uids && $pieces->count() !== count(array_unique($uids))) {
                throw new TrackingException('bad_piece', 'Há peça que não é deste pedido.', 422);
            }
            $desc = $pieces->map(fn ($p) => "{$p->uid} {$p->name} {$p->length_mm}×{$p->width_mm}×{$p->thickness_mm}")->implode('; ');
            $rp = ProductionOrder::create(['workshop_id' => $m->workshop_id, 'order_id' => null, 'project_id' => $t->project_id, 'code' => 'RP-'.str_pad((string) $t->id, 6, '0', STR_PAD_LEFT),
                'stage' => 'backlog', 'priority' => $t->priority === 'urgent' ? 1 : 2, 'notes' => mb_substr("Reposição {$t->code}: ".($desc ?: '').($notes ? " — {$notes}" : ''), 0, 500)]);
            $t->update(['production_order_id' => $rp->id, 'status' => 'waiting_parts']);
            $this->event($t, 'spare_parts', "Ordem de reposição {$rp->code} aberta".($desc ? ": {$desc}" : '.'), $m->user_id);
            $this->audit->log('marcenaria.ticket_spare_parts', $t, ['po' => $rp->code, 'pieces' => $uids], $m->user_id);

            return $rp;
        });
    }

    /** Visita técnica entra na agenda de entregas/montagens como "assistência". */
    public function scheduleVisit(WorkshopMember $m, int $id, array $d): Delivery
    {
        $t = $this->find($m->workshop_id, $id);
        $x = app(LogisticsService::class)->schedule($m, $d + ['kind' => 'assistance', 'order_id' => $t->order_id, 'ticket_id' => $t->id,
            'instructions' => $d['instructions'] ?? "Chamado {$t->code}: {$t->description}"]);
        if (in_array($t->status, ['open'], true)) {
            $t->update(['status' => 'scheduled']);
        }
        $this->event($t, 'visit', 'Visita técnica agendada'.($x->scheduled_start ? ' para '.$x->scheduled_start->format('d/m/Y H:i') : '').'.', $m->user_id);

        return $x;
    }

    public function photo(WorkshopMember $m, int $id, UploadedFile $file): LogisticsPhoto
    {
        $t = $this->find($m->workshop_id, $id);

        return app(LogisticsService::class)->photo($m, ['ticket_id' => $t->id], 'ticket', $file);
    }

    // ------------------------------------------------------------------ cliente

    public function customerTickets(int $userId, int $orderId): array
    {
        $o = Order::where('customer_user_id', $userId)->findOrFail($orderId);
        $w = Warranty::where('order_id', $o->id)->orderByDesc('id')->first();

        return ['warranty' => $w ? ['ends_on' => $w->ends_on?->toDateString(), 'status' => $w->status] : null,
            'tickets' => ServiceTicket::where('order_id', $o->id)->where('customer_user_id', $userId)->orderByDesc('id')->get()->map(fn ($t) => ['id' => $t->id, 'code' => $t->code,
                'status' => $t->status, 'status_label' => McCatalog::TICKET_STATUSES[$t->status] ?? $t->status, 'category_label' => McCatalog::SERVICE_CATEGORIES[$t->category] ?? $t->category,
                'description' => $t->description, 'resolution' => $t->resolution, 'customer_rating' => $t->customer_rating, 'created_at' => $t->created_at?->toIso8601String(),
                'events' => TicketEvent::where('ticket_id', $t->id)->whereIn('kind', ['opened', 'status', 'visit', 'customer_note'])->orderBy('id')->get(['kind', 'body', 'created_at', 'by_customer'])->toArray()])->all()];
    }

    public function customerAct(int $userId, int $ticketId, array $d): void
    {
        $t = ServiceTicket::where('customer_user_id', $userId)->findOrFail($ticketId);
        if (isset($d['rating'])) {
            if (! in_array($t->status, ['resolved', 'closed'], true)) {
                throw new TrackingException('not_resolved', 'Avalie depois que o chamado for resolvido.', 422);
            }
            $t->update(['customer_rating' => (int) $d['rating'], 'customer_comment' => isset($d['comment']) ? mb_substr($d['comment'], 0, 500) : null]);
            $this->event($t, 'rating', "Nota {$d['rating']}".(! empty($d['comment']) ? ": {$d['comment']}" : ''), null, true);
        } elseif (! empty($d['note'])) {
            if (in_array($t->status, ['closed', 'rejected'], true)) {
                throw new TrackingException('ticket_closed', 'Chamado encerrado.', 409);
            }
            $this->event($t, 'customer_note', $d['note'], null, true);
        }
    }

    public function customerPhoto(int $userId, int $ticketId, UploadedFile $file): LogisticsPhoto
    {
        $t = ServiceTicket::where('customer_user_id', $userId)->findOrFail($ticketId);
        if (LogisticsPhoto::where('ticket_id', $t->id)->where('by_customer', true)->count() >= 8) {
            throw new TrackingException('too_many_photos', 'Limite de 8 fotos por chamado.', 422);
        }
        $m = new WorkshopMember(['workshop_id' => $t->workshop_id, 'user_id' => $userId]);

        return app(LogisticsService::class)->photo($m, ['ticket_id' => $t->id], 'ticket', $file, true);
    }
}
