<?php

namespace App\Domains\Marcenaria\Erp;

use App\Domains\Marcenaria\Engine\OrderFlow;
use App\Domains\Marcenaria\Models\Contract;
use App\Domains\Marcenaria\Models\Delivery;
use App\Domains\Marcenaria\Models\FinancialTransaction;
use App\Domains\Marcenaria\Models\FiscalDocument;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\OrderPaymentStage;
use App\Domains\Marcenaria\Models\ProductionOperation;
use App\Domains\Marcenaria\Models\ProductionOrder;
use App\Domains\Marcenaria\Models\ProductionPiece;
use App\Domains\Marcenaria\Models\Project;
use App\Domains\Marcenaria\Models\Quote;
use App\Domains\Marcenaria\Models\ServiceTicket;
use App\Domains\Marcenaria\Models\Visit;
use App\Domains\Marcenaria\Models\Warranty;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Marcenaria\Services\ProductionService;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use Throwable;

/**
 * Portal do cliente (ADR-081, seção 30): uma visão só, montada com os mesmos dados do ERP e do marketplace — projetos,
 * orçamentos, contratos, parcelas, fabricação, entregas, montagens, notas, manuais, assistência, garantias e avaliação.
 * Tudo filtrado pelo usuário dono (`customer_user_id`); nada de custo, margem ou dado interno da marcenaria.
 */
class PortalService
{
    public function overview(int $userId): array
    {
        $orders = Order::where('customer_user_id', $userId)->whereNull('digital_product_id')->orderByDesc('id')->limit(50)->get();
        $projects = Project::where('customer_user_id', $userId)->orderByDesc('id')->limit(50)->get();
        $ws = Workshop::whereIn('id', $orders->pluck('workshop_id')->merge($projects->pluck('workshop_id'))->filter()->unique())->get(['id', 'trade_name', 'slug'])->keyBy('id');
        $quotes = Quote::whereIn('project_id', $projects->pluck('id'))->whereIn('status', ['sent', 'accepted', 'changes_requested', 'rejected', 'expired'])->orderByDesc('id')->get();
        $oids = $orders->pluck('id');
        $stages = OrderPaymentStage::whereIn('order_id', $oids)->orderBy('position')->get()->groupBy('order_id');
        $txStatus = FinancialTransaction::whereIn('id', $stages->flatten()->pluck('transaction_id')->filter())->pluck('status', 'id');
        $pos = ProductionOrder::whereIn('order_id', $oids)->get()->keyBy('order_id');
        $ops = ProductionOperation::whereIn('production_order_id', $pos->pluck('id'))->where('status', '!=', 'skipped')->selectRaw("production_order_id, count(*) as n, sum(case when status = 'done' then 1 else 0 end) as d")
            ->groupBy('production_order_id')->get()->keyBy('production_order_id');
        $deliveries = Delivery::whereIn('order_id', $oids)->whereNotIn('status', ['cancelled'])->orderBy('scheduled_start')->get()->groupBy('order_id');
        $contracts = Contract::where(fn ($q) => $q->whereIn('order_id', $oids)->orWhereIn('quote_id', $quotes->pluck('id')))->whereIn('status', ['sent', 'signed'])->orderByDesc('id')->get();
        $warranties = Warranty::whereIn('order_id', $oids)->get()->keyBy('order_id');
        $tickets = ServiceTicket::whereIn('order_id', $oids)->where('customer_user_id', $userId)->whereNotIn('status', ['closed', 'rejected', 'resolved'])->selectRaw('order_id, count(*) as n')->groupBy('order_id')->pluck('n', 'order_id');
        $fiscal = FiscalDocument::whereIn('order_id', $oids)->where('status', 'authorized')->get()->groupBy('order_id'); // só documento autorizado pela SEFAZ/prefeitura (hoje: nenhum)
        $wsArr = fn ($id) => ($w = $ws[$id] ?? null) ? ['id' => $w->id, 'name' => $w->trade_name, 'slug' => $w->slug] : null;

        $orderRows = $orders->map(function ($o) use ($stages, $txStatus, $pos, $ops, $deliveries, $contracts, $warranties, $tickets, $fiscal, $wsArr) {
            $po = $pos[$o->id] ?? null;
            $op = $po ? ($ops[$po->id] ?? null) : null;

            return ['id' => $o->id, 'code' => $o->code, 'status' => $o->status, 'status_label' => OrderFlow::LABELS[$o->status] ?? $o->status, 'total_cents' => $o->total_cents, 'workshop' => $wsArr($o->workshop_id),
                'project_id' => $o->project_id, 'created_at' => $o->created_at?->toIso8601String(),
                'installments' => collect($stages[$o->id] ?? [])->map(fn ($s) => ['label' => $s->label, 'amount_cents' => $s->amount_cents, 'due_on' => $s->due_on?->toDateString(),
                    'status' => $s->status === 'cancelled' ? 'cancelled' : (($txStatus[$s->transaction_id] ?? null) === 'paid' ? 'paid' : ($s->status === 'billed' ? 'billed' : 'pending'))])->values()->all(),
                'production' => $po ? ['code' => $po->code, 'stage' => $po->stage, 'stage_label' => McCatalog::PRODUCTION_STAGES[$po->stage] ?? $po->stage,
                    'steps_done' => (int) ($op->d ?? 0), 'steps_total' => (int) ($op->n ?? 0), 'due_on' => $po->due_on?->toDateString()] : null,
                'deliveries' => collect($deliveries[$o->id] ?? [])->map(fn ($d) => ['code' => $d->code, 'kind_label' => McCatalog::DELIVERY_KINDS[$d->kind] ?? $d->kind, 'status' => $d->status,
                    'status_label' => McCatalog::DELIVERY_STATUSES[$d->status] ?? $d->status, 'scheduled_start' => $d->scheduled_start?->toIso8601String(), 'completed_at' => $d->completed_at?->toIso8601String(),
                    'completion_hash' => $d->completion_hash])->values()->all(),
                'contracts' => $contracts->where('order_id', $o->id)->map(fn ($k) => ['id' => $k->id, 'code' => $k->code, 'title' => $k->title, 'status' => $k->status, 'signed_at' => $k->signed_at?->toIso8601String()])->values()->all(),
                'warranty' => ($w = $warranties[$o->id] ?? null) ? ['ends_on' => $w->ends_on?->toDateString(), 'status' => $w->status] : null,
                'open_tickets' => (int) ($tickets[$o->id] ?? 0),
                'invoices' => collect($fiscal[$o->id] ?? [])->map(fn ($f) => ['model' => $f->model, 'number' => $f->number, 'access_key' => $f->access_key])->values()->all(),
                'has_manual' => (bool) $o->project_id && in_array($o->status, ['ready', 'in_transit', 'assembling', 'completed'], true)];
        })->values()->all();

        $next = [];
        foreach ($orderRows as $o) {
            if ($o['status'] === 'awaiting_payment') {
                $next[] = ['kind' => 'pay', 'text' => "Pagamento pendente do pedido {$o['code']}.", 'link' => "/minhas-compras/{$o['id']}"];
            }
            foreach ($o['contracts'] as $k) {
                if ($k['status'] === 'sent') {
                    $next[] = ['kind' => 'contract', 'text' => "Contrato {$k['code']} aguardando seu aceite.", 'link' => "/meu-portal?contrato={$k['id']}"];
                }
            }
        }
        foreach ($quotes->where('status', 'sent') as $q) {
            $next[] = ['kind' => 'quote', 'text' => "Orçamento {$q->number} aguardando sua resposta.", 'link' => "/orcamentos/{$q->id}"];
        }

        return ['next' => $next, 'orders' => $orderRows,
            'projects' => $projects->map(fn ($p) => ['id' => $p->id, 'code' => $p->code, 'title' => $p->title, 'status' => $p->status, 'workshop' => $p->workshop_id ? $wsArr($p->workshop_id) : null,
                'has_3d' => (bool) $p->current_version_id])->values()->all(),
            'quotes' => $quotes->map(fn ($q) => ['id' => $q->id, 'number' => $q->number, 'version' => $q->version, 'status' => $q->status, 'total_cents' => $q->total_cents, 'valid_until' => $q->valid_until?->toDateString(),
                'project_id' => $q->project_id])->values()->all(),
            'visits' => Visit::where('customer_user_id', $userId)->whereIn('status', ['requested', 'confirmed'])->where('starts_at', '>=', now()->subDay())->orderBy('starts_at')->get()
                ->map(fn ($v) => ['id' => $v->id, 'kind' => $v->kind, 'status' => $v->status, 'starts_at' => $v->starts_at?->toIso8601String(), 'order_id' => $v->order_id])->values()->all(),
            'fiscal_note' => config('onibus.marcenaria.fiscal_enabled') ? null : 'Notas fiscais aparecem aqui quando a marcenaria emitir. Comprovantes do sistema não têm valor fiscal.'];
    }

    private function myOrder(int $userId, int $orderId): Order
    {
        return Order::where('customer_user_id', $userId)->findOrFail($orderId);
    }

    /** Manual de montagem e lista de ferragens do pedido (depois de pronto). */
    public function manual(int $userId, int $orderId): array
    {
        $o = $this->myOrder($userId, $orderId);
        if (! $o->project_id || ! in_array($o->status, ['ready', 'in_transit', 'assembling', 'completed'], true)) {
            throw new TrackingException('manual_not_ready', 'O manual fica disponível quando o móvel estiver pronto.', 409);
        }
        $p = Project::findOrFail($o->project_id);
        $prod = app(ProductionService::class);
        try {
            $manual = $prod->assembly($p);
            $hardware = array_values(array_map(fn ($l) => ['name' => $l['name'], 'quantity' => $l['quantity']], array_filter($prod->bom($p)['lines'], fn ($l) => $l['type'] === 'hardware')));
        } catch (Throwable) {
            throw new TrackingException('manual_unavailable', 'Manual indisponível para este projeto. Fale com a marcenaria.', 409);
        }
        $pieces = ProductionPiece::whereIn('production_order_id', ProductionOrder::where('order_id', $o->id)->pluck('id'))->where('status', '!=', 'scrapped')->count();

        return ['order' => $o->code, 'project' => $p->title, 'manual' => $manual, 'hardware' => $hardware, 'pieces' => $pieces,
            'care' => 'Limpe com pano úmido e sabão neutro; evite álcool, solventes e água parada nas bordas. Regule as dobradiças pelo parafuso frontal.'];
    }

    public function contract(int $userId, int $contractId): Contract
    {
        $k = Contract::whereIn('status', ['sent', 'signed'])->findOrFail($contractId);
        $mine = ($k->order_id && Order::where('customer_user_id', $userId)->whereKey($k->order_id)->exists())
            || ($k->quote_id && Quote::whereKey($k->quote_id)->whereHas('project', fn ($q) => $q->where('customer_user_id', $userId))->exists());
        if (! $mine) {
            throw new TrackingException('not_found', 'Contrato não encontrado.', 404);
        }

        return $k;
    }

    public function contractView(int $userId, int $contractId): array
    {
        $k = $this->contract($userId, $contractId);

        return ['id' => $k->id, 'code' => $k->code, 'title' => $k->title, 'body' => $k->body, 'content_hash' => $k->content_hash, 'status' => $k->status,
            'company' => Workshop::whereKey($k->workshop_id)->value('trade_name'),
            'signed' => $k->status === 'signed' ? ['name' => $k->signer_name, 'document' => $k->signer_document_masked, 'at' => $k->signed_at?->toIso8601String()] : null];
    }
}
