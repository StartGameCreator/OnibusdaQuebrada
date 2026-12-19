<?php

namespace App\Domains\Marcenaria\Erp;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Marcenaria\Engine\OrderFlow;
use App\Domains\Marcenaria\Models\AutomationLog;
use App\Domains\Marcenaria\Models\Delivery;
use App\Domains\Marcenaria\Models\EmployeeDocument;
use App\Domains\Marcenaria\Models\FinancialTransaction;
use App\Domains\Marcenaria\Models\Notice;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\OrderPaymentStage;
use App\Domains\Marcenaria\Models\Quote;
use App\Domains\Marcenaria\Models\Training;
use App\Domains\Marcenaria\Models\Warranty;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Services\McNotifier;
use App\Domains\Marcenaria\Services\WorkshopAccess;
use App\Domains\Marcenaria\Support\McCatalog;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Avisos automáticos (ADR-082, seção 33). Cada aviso vai para a caixa de entrada (`mc_notifications`) e, em tempo real,
 * pelo canal do usuário (`mc.notice`); WhatsApp continua só pelas regras do ADR-069. A marcenaria liga/desliga cada um.
 * Um aviso nunca se repete para a mesma referência e marco (`mc_automation_logs` único) e nunca derruba a ação que o
 * disparou (falha vira log).
 */
class AutomationService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function settings(int $ws): array
    {
        $s = Workshop::whereKey($ws)->value('pos_settings');
        $s = is_string($s) ? json_decode($s, true) : ($s ?? []);
        $a = $s['automations'] ?? [];

        return ['enabled' => array_map(fn ($k) => (bool) ($a['enabled'][$k] ?? true), array_combine(array_keys(McCatalog::AUTOMATIONS), array_keys(McCatalog::AUTOMATIONS))),
            'installment_days' => (int) ($a['installment_days'] ?? 3), 'warranty_days' => (int) ($a['warranty_days'] ?? 30)];
    }

    public function saveSettings(WorkshopMember $m, array $d): array
    {
        $w = Workshop::findOrFail($m->workshop_id);
        $cur = $this->settings($w->id);
        $new = ['enabled' => array_merge($cur['enabled'], array_intersect_key(array_map('boolval', $d['enabled'] ?? []), McCatalog::AUTOMATIONS)),
            'installment_days' => (int) ($d['installment_days'] ?? $cur['installment_days']), 'warranty_days' => (int) ($d['warranty_days'] ?? $cur['warranty_days'])];
        $w->update(['pos_settings' => array_merge($w->pos_settings ?? [], ['automations' => $new])]);
        $this->audit->log('marcenaria.automations_saved', $w, $new, $m->user_id);

        return $this->settings($w->id);
    }

    /** Dispara um aviso (uma vez por referência + marco). Devolve quantas pessoas receberam. */
    public function fire(int $ws, string $key, string $refType, int $refId, string $period, array $userIds, string $title, ?string $body, ?string $link): int
    {
        try {
            if (! ($this->settings($ws)['enabled'][$key] ?? false)) {
                return 0;
            }
            $ids = array_values(array_unique(array_filter(array_map('intval', $userIds))));
            if (! $ids) {
                return 0;
            }
            // ON CONFLICT DO NOTHING: não quebra a transação de quem chamou e não repete aviso
            if (! AutomationLog::insertOrIgnore(['workshop_id' => $ws, 'key' => $key, 'ref_type' => $refType, 'ref_id' => $refId, 'period' => mb_substr($period, 0, 10), 'recipients' => count($ids), 'created_at' => now()])) {
                return 0; // já avisado
            }
            foreach ($ids as $u) {
                Notice::create(['user_id' => $u, 'workshop_id' => $ws, 'event' => $key, 'title' => mb_substr($title, 0, 120), 'body' => $body ? mb_substr($body, 0, 300) : null,
                    'link' => $link ? mb_substr($link, 0, 200) : null, 'created_at' => now()]);
            }
            try {
                app(McNotifier::class)->send('mc.notice', ['workshop_id' => $ws, 'event' => $key, 'title' => $title, 'link' => $link], $ids);
            } catch (Throwable) {
                // tempo real é cortesia: o aviso já está na caixa de entrada
            }

            return count($ids);
        } catch (Throwable $e) {
            Log::warning('marcenaria.automation', ['key' => $key, 'ref' => "{$refType}:{$refId}", 'e' => $e->getMessage()]);

            return 0;
        }
    }

    private function staff(int $ws, string $perm): array
    {
        return app(WorkshopAccess::class)->notifyIds($ws, $perm);
    }

    private function wsName(int $ws): string
    {
        return (string) Workshop::whereKey($ws)->value('trade_name');
    }

    // ------------------------------------------------------------------ por evento

    public function onQuoteSent(Quote $q): void
    {
        $p = $q->project;
        if ($p?->customer_user_id) {
            $this->fire($q->workshop_id, 'quote_sent', 'quote', $q->id, 'v'.$q->version, [$p->customer_user_id], 'Orçamento recebido', $this->wsName($q->workshop_id)." enviou o orçamento {$q->number} de {$p->title}.", "/orcamentos/{$q->id}");
        }
    }

    public function onQuoteAccepted(Quote $q, Order $o): void
    {
        $this->fire($q->workshop_id, 'quote_approved', 'quote', $q->id, 'v'.$q->version, $this->staff($q->workshop_id, 'quotes.manage'), 'Orçamento aprovado',
            "O cliente aprovou o orçamento {$q->number}. Pedido {$o->code} criado.", "/painel/{$q->workshop_id}/vendas");
    }

    public function onOrderStatus(Order $o, string $to): void
    {
        $name = $this->wsName($o->workshop_id);
        match ($to) {
            'paid' => [
                $this->fire($o->workshop_id, 'payment_confirmed', 'order', $o->id, 'paid', [$o->customer_user_id], 'Pagamento confirmado', "Recebemos o pagamento do pedido {$o->code}. {$name} já pode produzir.", "/minhas-compras/{$o->id}"),
                $this->fire($o->workshop_id, 'payment_confirmed', 'order_staff', $o->id, 'paid', $this->staff($o->workshop_id, 'finance.view'), 'Pagamento confirmado', "Pedido {$o->code} pago.", "/painel/{$o->workshop_id}/vendas"),
            ],
            'in_production' => $this->fire($o->workshop_id, 'production_started', 'order', $o->id, 'start', [$o->customer_user_id], 'Produção iniciada', "{$name} começou a fabricar o pedido {$o->code}.", '/meu-portal'),
            'ready' => $this->fire($o->workshop_id, 'production_finished', 'order', $o->id, 'ready', [$o->customer_user_id], 'Produção concluída', "O pedido {$o->code} ficou pronto. Combine a entrega e a montagem.", "/minhas-compras/{$o->id}"),
            default => null,
        };
    }

    public function onDeliveryScheduled(Delivery $x): void
    {
        if (! $x->order_id || ! $x->scheduled_start) {
            return;
        }
        $o = Order::find($x->order_id);
        $key = in_array($x->kind, ['installation', 'both'], true) ? 'assembly_scheduled' : ($x->kind === 'delivery' ? 'delivery_scheduled' : null);
        if ($o && $key) {
            $label = McCatalog::DELIVERY_KINDS[$x->kind] ?? 'Entrega';
            $this->fire($o->workshop_id, $key, 'delivery', $x->id, $x->scheduled_start->format('ymdHi'), [$o->customer_user_id], "{$label} agendada",
                "{$label} do pedido {$o->code} em ".$x->scheduled_start->format('d/m/Y \à\s H:i').'.', '/meu-portal');
        }
    }

    // ------------------------------------------------------------------ diários (agendador)

    /** Varre todas as marcenarias ativas. Devolve contagem por aviso. */
    public function daily(?string $today = null): array
    {
        $today ??= today()->toDateString();
        $out = array_fill_keys(['installment_due', 'warranty_expiring', 'material_short', 'documents_expiring'], 0);
        foreach (Workshop::whereNotIn('status', ['suspended'])->pluck('id') as $ws) {
            try {
                foreach ($this->dailyFor((int) $ws, $today) as $k => $n) {
                    $out[$k] += $n;
                }
            } catch (Throwable $e) {
                Log::warning('marcenaria.automation_daily', ['workshop' => $ws, 'e' => $e->getMessage()]);
            }
        }

        return $out;
    }

    public function dailyFor(int $ws, string $today): array
    {
        $cfg = $this->settings($ws);
        $out = ['installment_due' => 0, 'warranty_expiring' => 0, 'material_short' => 0, 'documents_expiring' => 0];
        if (! array_filter($cfg['enabled'])) {
            return $out;
        }
        $until = date('Y-m-d', strtotime($today.' +'.$cfg['installment_days'].' days'));
        // parcelas do cronograma já cobradas, em aberto, vencendo até N dias
        $stages = OrderPaymentStage::where('workshop_id', $ws)->where('status', 'billed')->whereNotNull('transaction_id')->get();
        $txs = FinancialTransaction::whereIn('id', $stages->pluck('transaction_id'))->whereIn('status', ['open', 'partial'])->whereBetween('due_on', [$today, $until])->get()->keyBy('id');
        $orders = Order::whereIn('id', $stages->pluck('order_id'))->get()->keyBy('id');
        foreach ($stages as $s) {
            if (($t = $txs[$s->transaction_id] ?? null) && ($o = $orders[$s->order_id] ?? null)) {
                $out['installment_due'] += $this->fire($ws, 'installment_due', 'stage', $s->id, $t->due_on->toDateString(), [$o->customer_user_id], 'Parcela perto do vencimento',
                    "{$s->label} do pedido {$o->code}: R$ ".number_format(($t->amount_cents - $t->paid_principal_cents) / 100, 2, ',', '.').' até '.$t->due_on->format('d/m/Y').'.', "/minhas-compras/{$o->id}");
            }
        }
        // garantia termina em N dias (um aviso por garantia)
        $wUntil = date('Y-m-d', strtotime($today.' +'.$cfg['warranty_days'].' days'));
        foreach (Warranty::where('workshop_id', $ws)->where('status', 'active')->whereBetween('ends_on', [$today, $wUntil])->get() as $w) {
            $o = Order::find($w->order_id);
            if ($o) {
                $out['warranty_expiring'] += $this->fire($ws, 'warranty_expiring', 'warranty', $w->id, $w->ends_on->toDateString(), [$o->customer_user_id], 'Garantia perto do fim',
                    "A garantia do pedido {$o->code} vai até ".$w->ends_on->format('d/m/Y').'. Notou algo? Peça assistência antes.', "/minhas-compras/{$o->id}");
            }
        }
        // material em falta: um resumo por dia para compras
        if ($cfg['enabled']['material_short']) {
            $mrp = app(MrpService::class)->run($ws);
            if (($n = $mrp['alerts']['short_items'] ?? 0) > 0) {
                $out['material_short'] += $this->fire($ws, 'material_short', 'mrp', $ws, $today, $this->staff($ws, 'purchasing.manage'), 'Material em falta',
                    "{$n} item(ns) faltando para os pedidos em carteira".(($b = $mrp['alerts']['buy_now'] ?? 0) ? ", {$b} para comprar já" : '').'.', "/painel/{$ws}/mrp");
            }
        }
        // documentos e treinamentos vencendo em 30 dias (um aviso por item e validade)
        $soon = date('Y-m-d', strtotime($today.' +30 days'));
        $people = $this->staff($ws, 'people.manage');
        foreach ([[EmployeeDocument::class, 'document', 'name'], [Training::class, 'training', 'title']] as [$cls, $ref, $col]) {
            foreach ($cls::where('workshop_id', $ws)->whereNotNull('expires_on')->whereBetween('expires_on', [$today, $soon])->get() as $d) {
                $out['documents_expiring'] += $this->fire($ws, 'documents_expiring', $ref, $d->id, $d->expires_on->toDateString(), $people, 'Vencendo em breve',
                    "{$d->{$col}} vence em ".$d->expires_on->format('d/m/Y').'.', "/painel/{$ws}/pessoas");
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------ caixa de entrada

    public function inbox(int $userId, bool $unread): array
    {
        $q = Notice::where('user_id', $userId)->when($unread, fn ($q) => $q->whereNull('read_at'))->orderByDesc('id')->limit(100)->get();

        return ['unread' => Notice::where('user_id', $userId)->whereNull('read_at')->count(),
            'items' => $q->map(fn ($n) => ['id' => $n->id, 'event' => $n->event, 'title' => $n->title, 'body' => $n->body, 'link' => $n->link, 'read' => (bool) $n->read_at,
                'at' => $n->created_at?->toIso8601String(), 'label' => McCatalog::AUTOMATIONS[$n->event][0] ?? null])->all()];
    }

    public function markRead(int $userId, ?array $ids): int
    {
        return Notice::where('user_id', $userId)->whereNull('read_at')->when($ids, fn ($q) => $q->whereIn('id', $ids))->update(['read_at' => now()]);
    }

    /** Status do pedido em texto (para quem não tem o rótulo à mão). */
    public static function statusLabel(string $s): string
    {
        return OrderFlow::LABELS[$s] ?? $s;
    }
}
