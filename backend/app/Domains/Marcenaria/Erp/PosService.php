<?php

namespace App\Domains\Marcenaria\Erp;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Marcenaria\Engine\EngineError;
use App\Domains\Marcenaria\Engine\Installments;
use App\Domains\Marcenaria\Engine\PosPricing;
use App\Domains\Marcenaria\Models\Branch;
use App\Domains\Marcenaria\Models\CashMovement;
use App\Domains\Marcenaria\Models\CashRegister;
use App\Domains\Marcenaria\Models\CashSession;
use App\Domains\Marcenaria\Models\Customer;
use App\Domains\Marcenaria\Models\FinancialTransaction;
use App\Domains\Marcenaria\Models\Inventory;
use App\Domains\Marcenaria\Models\Offcut;
use App\Domains\Marcenaria\Models\PosCharge;
use App\Domains\Marcenaria\Models\PosPayment;
use App\Domains\Marcenaria\Models\PosSale;
use App\Domains\Marcenaria\Models\PosSaleItem;
use App\Domains\Marcenaria\Models\PriceTable;
use App\Domains\Marcenaria\Models\Product;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Services\OperationsService;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Venda de balcão (ADR-074, seções 7, 8, 10, 11 e 34).
 * - O servidor recalcula tudo (preço, desconto, total); o total enviado pelo aparelho nunca é aceito como está.
 * - Idempotente por client_uuid: reenviar a mesma venda (rede caiu, fila offline) devolve a venda já gravada.
 * - Venda feita sem internet: vale o preço que o cliente pagou, mas toda diferença vira aviso para conferência;
 *   só formas conferidas pelo operador na hora (dinheiro, maquininha) podem ser offline — nunca Pix/boleto/a prazo.
 * - "Confirmado pelo operador" nunca é apresentado como pagamento eletrônico confirmado por API.
 */
class PosService
{
    public function __construct(private readonly PosCatalogService $catalog, private readonly OperationsService $ops, private readonly AuditLogger $audit,
        private readonly CreditService $credits, private readonly PosChargeService $charges) {}

    private function fail(string $code, string $msg, int $status = 422): never
    {
        throw new TrackingException($code, $msg, $status);
    }

    /** Monta os itens recalculando preços. Devolve [itens, linhas para o motor, avisos]. */
    private function buildItems(WorkshopMember $m, Workshop $w, array $items, ?PriceTable $table, bool $offline): array
    {
        $s = PosCatalogService::settings($w);
        $out = [];
        $lines = [];
        $warn = [];
        $canPrice = $m->can('prices.edit');
        foreach (array_values($items) as $pos => $it) {
            $kind = $it['kind'];
            $disc = (int) ($it['discount_cents'] ?? 0);
            $sent = isset($it['unit_price_cents']) ? (int) $it['unit_price_cents'] : null;
            $priceCheck = function (int $resolved, string $label) use ($sent, $canPrice, $offline, &$warn): int {
                if ($sent === null || $sent === $resolved) {
                    return $resolved;
                }
                if ($offline) {
                    $warn[] = "{$label}: vendido a ".number_format($sent / 100, 2, ',', '.').' (preço atual '.number_format($resolved / 100, 2, ',', '.').').';

                    return $sent;
                }
                if (! $canPrice) {
                    $this->fail('price_locked', "Seu acesso não permite alterar o preço de {$label}.", 403);
                }

                return $sent;
            };
            try {
                if ($kind === 'product') {
                    $p = Product::where('workshop_id', $w->id)->findOrFail((int) $it['product_id']);
                    if (! $p->active && ! $offline) {
                        $this->fail('product_inactive', "{$p->name} está inativo.");
                    }
                    $qty = PosPricing::milli($it['quantity'] ?? 1);
                    $unit = $priceCheck($this->catalog->priceOf($p, $table), $p->name);
                    $ln = PosPricing::line($qty, $unit, $disc);
                    $out[] = ['product_id' => $p->id, 'kind' => 'product', 'description' => $p->name, 'unit' => $p->unit, 'quantity' => $qty / 1000, 'unit_price_cents' => $unit,
                        'cost_cents' => $p->cost_cents !== null ? intdiv($qty * (int) $p->cost_cents + 500, 1000) : null, '_product' => $p, '_qty' => $qty / 1000] + $ln;
                } elseif ($kind === 'cut_piece') {
                    $p = Product::where('workshop_id', $w->id)->where('kind', 'sheet')->findOrFail((int) $it['product_id']);
                    $sheet = $this->catalog->sheetFor($p);
                    $c = $it['cut'] ?? [];
                    $policy = in_array($c['policy'] ?? null, ['proportional', 'full_sheet'], true) ? $c['policy'] : $s['cut_policy'];
                    $res = PosPricing::cutPiece($sheet + ['length_mm' => (int) ($c['length_mm'] ?? 0), 'width_mm' => (int) ($c['width_mm'] ?? 0), 'quantity' => (int) ($c['quantity'] ?? 1),
                        'price_sheet_cents' => $this->catalog->priceOf($p, $table), 'price_m2_cents' => $p->price_m2_cents, 'policy' => $policy,
                        'edges_long' => (int) ($c['edges_long'] ?? 0), 'edges_short' => (int) ($c['edges_short'] ?? 0), 'edge_price_m_cents' => $s['edge_price_m_cents'],
                        'edge_waste_pct' => $s['edge_waste_pct'], 'cut_price_cents' => $s['cut_price_cents'] ?? 0]);
                    $q = (int) ($c['quantity'] ?? 1);
                    $gross = $priceCheck($res['total_cents'], "Peça {$c['length_mm']}×{$c['width_mm']}");
                    if ($disc > $gross) {
                        $this->fail('discount_too_high', 'O desconto não pode passar do valor do item.');
                    }
                    $out[] = ['product_id' => $p->id, 'kind' => 'cut_piece', 'description' => "{$p->name} — peça {$c['length_mm']} × {$c['width_mm']} mm", 'unit' => 'peca', 'quantity' => $q,
                        'unit_price_cents' => intdiv($gross + intdiv($q, 2), $q), 'gross_cents' => $gross, 'discount_cents' => $disc, 'total_cents' => $gross - $disc,
                        'spec' => ['length_mm' => (int) $c['length_mm'], 'width_mm' => (int) $c['width_mm'], 'thickness_mm' => $sheet['thickness_mm'], 'quantity' => $q, 'policy' => $policy,
                            'edges_long' => (int) ($c['edges_long'] ?? 0), 'edges_short' => (int) ($c['edges_short'] ?? 0), 'cuts' => $res['cuts'], 'area_m2' => $res['area_m2'],
                            'edge_mm' => $res['edge_mm_with_waste'], 'sheets' => $res['sheets'], 'rotated' => $res['rotated'], 'lines' => $res['lines'],
                            'material_qty' => $policy === 'full_sheet' ? (float) $res['sheets'] : $res['sheet_fraction_milli'] / 1000],
                        'cut_status' => 'pending', '_material' => [$sheet['material_id'], $policy === 'full_sheet' ? (float) $res['sheets'] : $res['sheet_fraction_milli'] / 1000]];
                } elseif ($kind === 'offcut') {
                    $o = Offcut::where('workshop_id', $w->id)->findOrFail((int) $it['offcut_id']);
                    if ($o->status !== 'available' && ! $offline) {
                        $this->fail('offcut_unavailable', 'Esta sobra não está mais disponível.');
                    }
                    $prod = Product::where('workshop_id', $w->id)->where('kind', 'sheet')->where('material_id', $o->material_id)->whereNotNull('price_m2_cents')->where('active', true)->first();
                    $resolved = $prod ? intdiv($o->length_mm * $o->width_mm * (int) $prod->price_m2_cents + 999_999, 1_000_000) : null;
                    if ($resolved === null && $sent === null) {
                        $this->fail('no_price', 'Cadastre o preço do m² deste material (produto do tipo chapa) ou informe o preço da sobra.');
                    }
                    $unit = $resolved === null ? ($canPrice || $offline ? $sent : $this->fail('price_locked', 'Seu acesso não permite dar preço à sobra.', 403)) : $priceCheck($resolved, 'Sobra');
                    $ln = PosPricing::line(1000, $unit, $disc);
                    $out[] = ['offcut_id' => $o->id, 'kind' => 'offcut', 'description' => "Sobra {$o->length_mm} × {$o->width_mm} × {$o->thickness_mm} mm", 'unit' => 'un', 'quantity' => 1,
                        'unit_price_cents' => $unit, 'spec' => ['length_mm' => $o->length_mm, 'width_mm' => $o->width_mm, 'thickness_mm' => $o->thickness_mm], '_offcut' => $o] + $ln;
                } elseif ($kind === 'custom') {
                    if (! $canPrice && ! $offline) {
                        $this->fail('price_locked', 'Seu acesso não permite lançar item avulso com preço livre.', 403);
                    }
                    $qty = PosPricing::milli($it['quantity'] ?? 1);
                    $ln = PosPricing::line($qty, (int) ($sent ?? 0), $disc);
                    $unitCode = isset(McCatalog::SALE_UNITS[$it['unit'] ?? '']) ? $it['unit'] : 'un';
                    $out[] = ['kind' => 'custom', 'description' => mb_substr(trim((string) ($it['description'] ?? 'Item avulso')), 0, 200) ?: 'Item avulso', 'unit' => $unitCode,
                        'quantity' => $qty / 1000, 'unit_price_cents' => (int) $sent] + $ln;
                } else {
                    $this->fail('invalid_item', 'Tipo de item inválido.');
                }
            } catch (EngineError $e) {
                $this->fail($e->key, 'Item '.($pos + 1).': '.$e->getMessage());
            }
            $last = $out[array_key_last($out)];
            $lines[] = ['gross_cents' => $last['gross_cents'], 'discount_cents' => $last['discount_cents'], 'total_cents' => $last['total_cents']];
        }
        if (! $out) {
            $this->fail('empty_sale', 'A venda não tem itens.');
        }

        return [$out, $lines, $warn];
    }

    /**
     * Grava venda: action = complete (fecha e recebe) ou suspend (guarda para retomar).
     * $d = [client_uuid, register_id, customer_id?, seller_user_id?, price_table_id?, items[], discount_cents, surcharge_cents, notes?, payments[], offline_created_at?]
     */
    public function save(WorkshopMember $m, array $d, string $action): PosSale
    {
        $w = $m->workshop;
        $existing = PosSale::where('workshop_id', $w->id)->where('client_uuid', $d['client_uuid'])->first();
        if ($existing && $existing->status !== 'suspended') {
            return $existing; // reenvio (rede/offline): nada é gravado duas vezes
        }
        $offline = ! empty($d['offline_created_at']);
        $register = CashRegister::where('workshop_id', $w->id)->findOrFail((int) $d['register_id']);
        if (! $register->active && ! $offline) {
            $this->fail('register_inactive', 'Este caixa está desativado.');
        }
        $table = ! empty($d['price_table_id']) ? PriceTable::where('workshop_id', $w->id)->findOrFail((int) $d['price_table_id'])
            : PriceTable::where('workshop_id', $w->id)->where('is_default', true)->where('active', true)->first();
        $customer = ! empty($d['customer_id']) ? Customer::where('workshop_id', $w->id)->findOrFail((int) $d['customer_id']) : null;
        if (! empty($d['seller_user_id']) && ! WorkshopMember::where('workshop_id', $w->id)->where('user_id', $d['seller_user_id'])->where('status', 'active')->exists()) {
            $this->fail('not_member', 'O vendedor escolhido não é da equipe.');
        }
        [$items, $lines, $warn] = $this->buildItems($m, $w, $d['items'] ?? [], $table, $offline);
        try {
            $t = PosPricing::totals($lines, (int) ($d['discount_cents'] ?? 0), (int) ($d['surcharge_cents'] ?? 0));
        } catch (EngineError $e) {
            $this->fail($e->key, $e->getMessage());
        }
        $s = PosCatalogService::settings($w);
        if ($t['discount_bp'] > $s['discount_limit_bp'] && ($t['item_discount_cents'] + $t['discount_cents']) > 0 && ! $m->can('pos.discount')) {
            if (! $offline) {
                $this->fail('discount_not_allowed', 'Desconto acima do limite de '.number_format($s['discount_limit_bp'] / 100, 2, ',', '.').'%. Peça a alguém com permissão.', 403);
            }
            $warn[] = 'Desconto de '.number_format($t['discount_bp'] / 100, 2, ',', '.').'% acima do limite, sem permissão.';
        }
        $base = ['workshop_id' => $w->id, 'client_uuid' => $d['client_uuid'], 'branch_id' => $register->branch_id, 'register_id' => $register->id, 'customer_id' => $customer?->id,
            'price_table_id' => $table?->id, 'seller_user_id' => $d['seller_user_id'] ?? $m->user_id, 'operator_user_id' => $m->user_id, 'gross_cents' => $t['gross_cents'],
            'subtotal_cents' => $t['subtotal_cents'], 'discount_cents' => $t['item_discount_cents'] + $t['discount_cents'], 'surcharge_cents' => $t['surcharge_cents'],
            'total_cents' => $t['total_cents'], 'notes' => isset($d['notes']) ? mb_substr((string) $d['notes'], 0, 500) : null, 'offline' => $offline,
            'offline_created_at' => $offline ? $d['offline_created_at'] : null, 'cost_cents' => $this->cost($items)];
        $general = $t['discount_cents'];

        if ($action === 'suspend') {
            return DB::transaction(function () use ($existing, $base, $d, $items, $m) {
                $sale = $existing ?? new PosSale(['code' => $this->nextCode($base['workshop_id'])]);
                $sale->fill($base + ['status' => 'suspended', 'draft' => array_intersect_key($d, array_flip(['items', 'discount_cents', 'surcharge_cents', 'customer_id', 'seller_user_id', 'price_table_id', 'notes']))])->save();
                $this->writeItems($sale, $items);
                $this->audit->log('marcenaria.pos_suspended', $sale, ['total_cents' => $sale->total_cents], $m->user_id);

                return $sale;
            });
        }

        // ---- fechamento: pagamentos
        $payments = $d['payments'] ?? [];
        foreach ($payments as $i => $p) {
            $cfg = McCatalog::PAYMENT_METHODS[$p['method']] ?? $this->fail('invalid_method', 'Forma de pagamento inválida.');
            if ($offline && ! $cfg['offline']) {
                $this->fail('method_needs_online', "{$cfg['label']} precisa de internet para ser conferido.");
            }
            if ($cfg['confirm'] === 'receivable' && ! $customer) {
                $this->fail('customer_required', 'Venda a prazo ou no boleto precisa de cliente identificado.');
            }
            if ($p['method'] === 'store_credit' && ! $customer) {
                $this->fail('customer_required', 'Para usar crédito, identifique o cliente.');
            }
            if ($p['method'] === 'voucher' && empty($p['voucher_code'])) {
                $this->fail('voucher_required', 'Informe o código do vale-compra.');
            }
            if ($cfg['confirm'] === 'api') { // só cobrança aprovada pela API do Mercado Pago, desta venda e deste valor
                $ch = PosCharge::where('workshop_id', $w->id)->find((int) ($p['charge_id'] ?? 0));
                if (! $ch || $ch->method !== $p['method'] || $ch->status !== 'approved' || (int) $ch->amount_cents !== (int) $p['amount_cents']
                    || $ch->sale_client_uuid !== $d['client_uuid'] || ($ch->sale_id && $ch->sale_id !== $existing?->id)) {
                    $this->fail('charge_not_approved', "{$cfg['label']}: pagamento ainda não confirmado pelo Mercado Pago.");
                }
            }
        }
        try {
            $settle = PosPricing::settle($t['total_cents'], $payments);
        } catch (EngineError $e) {
            $this->fail($e->key, $e->getMessage());
        }
        if ($settle['remaining_cents'] > 0) {
            $this->fail('payment_incomplete', 'Faltam '.number_format($settle['remaining_cents'] / 100, 2, ',', '.').' para fechar a venda.');
        }

        try {
            return DB::transaction(function () use ($m, $w, $existing, $base, $items, $payments, $settle, $register, $offline, $warn, $customer, $general, $s) {
                $session = CashSession::where('register_id', $register->id)->where('status', 'open')->lockForUpdate()->first();
                if (! $session) {
                    $this->fail('no_open_session', $offline ? 'Abra o caixa para sincronizar as vendas feitas sem internet.' : 'Abra o caixa antes de vender.');
                }
                if ($offline && $session->opened_at->gt($base['offline_created_at'])) {
                    $warn[] = 'Venda feita sem internet antes da abertura deste turno: entrou no turno aberto agora.';
                }
                // estoque: confere antes de gravar (offline vira aviso; o estoque real manda)
                foreach ($items as $it) {
                    if (isset($it['_product']) && $it['_product']->track_stock) {
                        $bal = (float) (Inventory::where('workshop_id', $w->id)->where('item_type', 'product')->where('item_id', $it['_product']->id)->value('quantity') ?? 0);
                        if ($bal < $it['_qty']) {
                            $msg = "Estoque de {$it['_product']->name}: {$bal} disponível, vendido {$it['_qty']}.";
                            if (! $offline && ! $s['allow_negative_stock']) {
                                $this->fail('insufficient_stock', $msg);
                            }
                            $warn[] = $msg;
                        }
                    }
                    if (isset($it['_offcut']) && $it['_offcut']->status !== 'available') {
                        $warn[] = "Sobra #{$it['_offcut']->id} já não estava disponível quando a venda sincronizou.";
                    }
                }
                $sale = $existing ?? new PosSale(['code' => $this->nextCode($w->id)]);
                $sale->fill($base + ['status' => 'completed', 'session_id' => $session->id, 'paid_cents' => $settle['paid_cents'], 'change_cents' => $settle['change_cents'],
                    'completed_at' => now(), 'draft' => null, 'sync_warnings' => $warn ?: null])->save();
                $this->writeItems($sale, $items, $general);
                $this->writePayments($m, $w, $sale, $session, $payments, $settle['change_cents'], $customer);
                $this->moveStock($sale, $items, $m->user_id);
                $customer?->update(['last_contact_at' => now()]);
                $this->audit->log('marcenaria.pos_sale', $sale, ['total_cents' => $sale->total_cents, 'offline' => $offline, 'warnings' => count($warn)], $m->user_id);

                return $sale;
            });
        } catch (QueryException $e) {
            // duas abas/aparelhos mandando a mesma venda ao mesmo tempo: a primeira vale
            $dup = PosSale::where('workshop_id', $w->id)->where('client_uuid', $base['client_uuid'])->where('status', 'completed')->first();

            return $dup ?? throw $e;
        }
    }

    private function cost(array $items): ?int
    {
        $known = array_filter(array_column($items, 'cost_cents'), fn ($v) => $v !== null);

        return $known ? array_sum($known) : null;
    }

    /** PDV-000001, sequência por marcenaria (trava a marcenaria para não repetir número). */
    private function nextCode(int $workshopId): string
    {
        Workshop::whereKey($workshopId)->lockForUpdate()->first();
        $last = PosSale::where('workshop_id', $workshopId)->orderByDesc('id')->value('code');
        $n = $last && preg_match('/(\d+)$/', $last, $mm) ? (int) $mm[1] + 1 : 1;

        return 'PDV-'.str_pad((string) $n, 6, '0', STR_PAD_LEFT);
    }

    private function writeItems(PosSale $sale, array $items, int $generalDiscount = 0): void
    {
        PosSaleItem::where('sale_id', $sale->id)->delete();
        foreach ($items as $i => $it) {
            PosSaleItem::create(array_intersect_key($it, array_flip(['product_id', 'offcut_id', 'kind', 'description', 'unit', 'quantity', 'unit_price_cents', 'gross_cents', 'discount_cents',
                'total_cents', 'cost_cents', 'spec', 'cut_status'])) + ['sale_id' => $sale->id, 'position' => $i, 'cut_status' => $sale->status === 'completed' ? ($it['cut_status'] ?? null) : null]);
        }
    }

    private function writePayments(WorkshopMember $m, Workshop $w, PosSale $sale, CashSession $session, array $payments, int $change, ?Customer $customer): void
    {
        $who = $customer?->name ?? 'Venda de balcão';
        $receivable = 0;
        $changeLeft = $change;
        foreach ($payments as $p) {
            $cfg = McCatalog::PAYMENT_METHODS[$p['method']];
            $amount = (int) $p['amount_cents'];
            $n = max(1, min(48, (int) ($p['installments'] ?? 1)));
            if ($cfg['confirm'] === 'receivable') {
                $pay = PosPayment::create(['workshop_id' => $w->id, 'sale_id' => $sale->id, 'method' => $p['method'], 'amount_cents' => $amount, 'status' => 'scheduled',
                    'confirmation' => 'receivable', 'installments' => $n, 'provider' => 'manual']);
                $first = $p['first_due_on'] ?? today()->addDays(30)->toDateString();
                foreach (Installments::monthly($amount, $n, $first) as $inst) {
                    FinancialTransaction::create(['workshop_id' => $w->id, 'kind' => 'receivable', 'category' => 'venda_pdv', 'description' => "{$sale->code} — {$cfg['label']} {$inst['number']}/{$n}",
                        'amount_cents' => $inst['amount_cents'], 'due_on' => $inst['due_on'], 'status' => 'open', 'counterparty' => $who, 'pos_sale_id' => $sale->id,
                        'installment_number' => $inst['number'], 'created_by_user_id' => $m->user_id]);
                }
                $receivable += $amount;

                continue;
            }
            if ($cfg['confirm'] === 'internal') { // crédito do cliente ou vale: saldo da própria marcenaria, sem dinheiro novo
                $voucherId = null;
                if ($p['method'] === 'store_credit') {
                    $this->credits->spend($w->id, (int) $customer?->id, $amount, $sale->id, $m->user_id);
                } else {
                    $voucherId = $this->credits->spendVoucher($w->id, (string) $p['voucher_code'], $amount)->id;
                }
                PosPayment::create(['workshop_id' => $w->id, 'sale_id' => $sale->id, 'method' => $p['method'], 'amount_cents' => $amount, 'status' => 'confirmed', 'confirmation' => 'internal',
                    'installments' => 1, 'provider' => 'internal', 'voucher_id' => $voucherId, 'confirmed_at' => now(), 'confirmed_by' => $m->user_id]);
                CashMovement::create(['workshop_id' => $w->id, 'session_id' => $session->id, 'kind' => 'sale', 'method' => $p['method'], 'amount_cents' => $amount, 'user_id' => $m->user_id, 'sale_id' => $sale->id]);

                continue;
            }
            $charge = $cfg['confirm'] === 'api' ? PosCharge::where('workshop_id', $w->id)->lockForUpdate()->find((int) $p['charge_id']) : null;
            if ($charge) {
                if ($charge->sale_id && $charge->sale_id !== $sale->id) {
                    $this->fail('charge_used', 'Esta cobrança já entrou em outra venda.');
                }
                $charge->update(['sale_id' => $sale->id]);
            }
            $net = $amount;
            if ($p['method'] === 'cash' && $changeLeft > 0) {
                $net = $amount - min($amount, $changeLeft);
            }
            PosPayment::create(['workshop_id' => $w->id, 'sale_id' => $sale->id, 'method' => $p['method'], 'amount_cents' => $amount, 'status' => 'confirmed',
                'confirmation' => $charge ? 'api' : 'operator', 'installments' => $n, 'auth_code' => isset($p['auth_code']) ? mb_substr((string) $p['auth_code'], 0, 40) : null,
                'provider' => $charge ? 'mercadopago' : 'manual', 'provider_ref' => $charge?->mp_order_id, 'charge_id' => $charge?->id,
                'confirmed_at' => $charge?->approved_at ?? now(), 'confirmed_by' => $m->user_id]);
            CashMovement::create(['workshop_id' => $w->id, 'session_id' => $session->id, 'kind' => 'sale', 'method' => $p['method'], 'amount_cents' => $amount, 'user_id' => $m->user_id, 'sale_id' => $sale->id]);
            if ($net > 0) {
                FinancialTransaction::create(['workshop_id' => $w->id, 'kind' => 'receivable', 'category' => 'venda_pdv', 'description' => "{$sale->code} — ".McCatalog::PAYMENT_METHODS[$p['method']]['label'],
                    'amount_cents' => $net, 'due_on' => today(), 'paid_on' => today(), 'status' => 'paid', 'counterparty' => $who, 'pos_sale_id' => $sale->id, 'created_by_user_id' => $m->user_id]);
            }
        }
        if ($change > 0) {
            CashMovement::create(['workshop_id' => $w->id, 'session_id' => $session->id, 'kind' => 'change', 'method' => 'cash', 'amount_cents' => -$change, 'user_id' => $m->user_id, 'sale_id' => $sale->id]);
        }
        $sale->update(['receivable_cents' => $receivable]);
    }

    private function moveStock(PosSale $sale, array $items, int $userId, bool $reverse = false): void
    {
        $dir = $reverse ? 'in' : 'out';
        $note = ($reverse ? 'Cancelamento ' : 'Venda ').$sale->code;
        foreach ($items as $it) {
            if (isset($it['_product']) && $it['_product']->track_stock) {
                $this->ops->move($sale->workshop_id, 'product', $it['_product']->id, $dir, $it['_qty'], $note, $userId, 'pos_sale', $sale->id);
            }
            if (isset($it['_material']) && Inventory::where('workshop_id', $sale->workshop_id)->where('item_type', 'material')->where('item_id', $it['_material'][0])->exists() && $it['_material'][1] > 0) {
                $this->ops->move($sale->workshop_id, 'material', $it['_material'][0], $dir, $it['_material'][1], $note, $userId, 'pos_sale', $sale->id);
            }
            if (isset($it['_offcut'])) {
                Offcut::whereKey($it['_offcut']->id)->update(['status' => $reverse ? 'available' : 'used']);
            }
        }
    }

    /** Cancela venda fechada: devolve estoque, estorna no caixa aberto e no financeiro. Cartão/Pix: o estorno real é feito na maquininha/banco. */
    public function cancel(WorkshopMember $m, int $saleId, string $reason, ?int $sessionId): PosSale
    {
        if (mb_strlen(trim($reason)) < 5) {
            $this->fail('reason_required', 'Explique o motivo do cancelamento.');
        }

        $pre = PosSale::where('workshop_id', $m->workshop_id)->findOrFail($saleId);
        if ($pre->status !== 'completed') {
            $this->fail('not_completed', 'Só venda fechada pode ser cancelada.');
        }
        if (\App\Domains\Marcenaria\Models\PosReturn::where('sale_id', $pre->id)->exists()) {
            $this->fail('has_returns', 'Esta venda já teve troca ou devolução; cancele pelas devoluções dos itens restantes.');
        }
        // Pix/Point do Mercado Pago: estorna na API ANTES de mexer no sistema (se o estorno falhar, nada muda aqui)
        foreach (PosPayment::where('sale_id', $pre->id)->where('status', 'confirmed')->whereNotNull('charge_id')->get() as $p) {
            $this->charges->refundForSale(PosCharge::findOrFail($p->charge_id));
        }

        return DB::transaction(function () use ($m, $saleId, $reason, $sessionId) {
            $sale = PosSale::where('workshop_id', $m->workshop_id)->lockForUpdate()->findOrFail($saleId);
            if ($sale->status !== 'completed') {
                $this->fail('not_completed', 'Só venda fechada pode ser cancelada.');
            }
            $pays = PosPayment::where('sale_id', $sale->id)->where('status', 'confirmed')->get();
            $session = null;
            if ($pays->isNotEmpty()) {
                $session = CashSession::where('workshop_id', $m->workshop_id)->where('status', 'open')
                    ->where(fn ($q) => $sessionId ? $q->whereKey($sessionId) : $q->where('register_id', $sale->register_id))->lockForUpdate()->first()
                    ?? $this->fail('no_open_session', 'Abra um caixa para devolver o dinheiro ao cliente.');
            }
            foreach ($pays as $p) {
                if ($p->method === 'store_credit' && $sale->customer_id) {
                    $this->credits->add($m->workshop_id, (int) $sale->customer_id, (int) $p->amount_cents, 'refund', $sale->id, 'Cancelamento '.$sale->code, $m->user_id);
                }
                if ($p->method === 'voucher' && $p->voucher_id) {
                    $this->credits->restoreVoucher((int) $p->voucher_id, (int) $p->amount_cents);
                }
                $amount = $p->method === 'cash' ? (int) $p->amount_cents - (int) $sale->change_cents : (int) $p->amount_cents;
                if ($amount > 0) {
                    CashMovement::create(['workshop_id' => $m->workshop_id, 'session_id' => $session->id, 'kind' => 'refund', 'method' => $p->method, 'amount_cents' => -$amount,
                        'user_id' => $m->user_id, 'sale_id' => $sale->id, 'note' => mb_substr($reason, 0, 300)]);
                }
                $p->update(['status' => 'refunded']);
            }
            PosPayment::where('sale_id', $sale->id)->where('status', 'scheduled')->update(['status' => 'cancelled']);
            $paid = (int) FinancialTransaction::where('pos_sale_id', $sale->id)->where('status', 'paid')->where('kind', 'receivable')->sum('amount_cents');
            FinancialTransaction::where('pos_sale_id', $sale->id)->where('status', 'open')->update(['status' => 'cancelled']);
            if ($paid > 0) {
                FinancialTransaction::create(['workshop_id' => $m->workshop_id, 'kind' => 'payable', 'category' => 'estorno_pdv', 'description' => "Cancelamento {$sale->code}",
                    'amount_cents' => $paid, 'due_on' => today(), 'paid_on' => today(), 'status' => 'paid', 'pos_sale_id' => $sale->id, 'created_by_user_id' => $m->user_id]);
            }
            $items = PosSaleItem::where('sale_id', $sale->id)->get()->map(function ($i) {
                $row = [];
                if ($i->product_id && $i->kind === 'product' && ($p = Product::find($i->product_id))) {
                    $row = ['_product' => $p, '_qty' => (float) $i->quantity];
                }
                if ($i->kind === 'cut_piece' && $i->product_id && ($p = Product::find($i->product_id)) && $p->material_id && $i->cut_status !== 'done') {
                    $sp = $i->spec ?? [];
                    $row['_material'] = [$p->material_id, (float) ($sp['material_qty'] ?? 0)]; // ainda não cortada: o material volta; já cortada, não
                }
                if ($i->offcut_id) {
                    $row['_offcut'] = Offcut::find($i->offcut_id);
                }

                return array_filter($row);
            })->all();
            $this->moveStock($sale, array_filter($items, fn ($r) => ! isset($r['_offcut']) || $r['_offcut']), $m->user_id, true);
            PosSaleItem::where('sale_id', $sale->id)->where('cut_status', 'pending')->update(['cut_status' => 'cancelled']);
            $sale->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => $m->user_id, 'cancel_reason' => mb_substr($reason, 0, 300)]);
            $this->audit->log('marcenaria.pos_cancelled', $sale, ['reason' => $reason], $m->user_id);

            return $sale;
        });
    }

    /**
     * Troca/devolução parcial (seção 7): devolve itens ao estoque e o valor proporcional (descontos rateados; acréscimo não volta)
     * em dinheiro (caixa aberto), crédito do cliente ou vale-compra. Peça já cortada volta como valor, não como chapa.
     * $items = [['item_id' => int, 'quantity' => float]]
     */
    public function returnItems(WorkshopMember $m, int $saleId, array $items, string $refundTo, string $reason, ?int $sessionId, ?string $voucherExpiresOn): array
    {
        if (mb_strlen(trim($reason)) < 5) {
            $this->fail('reason_required', 'Explique o motivo da troca ou devolução.');
        }

        return DB::transaction(function () use ($m, $saleId, $items, $refundTo, $reason, $sessionId, $voucherExpiresOn) {
            $sale = PosSale::where('workshop_id', $m->workshop_id)->lockForUpdate()->findOrFail($saleId);
            if ($sale->status !== 'completed') {
                $this->fail('not_completed', 'Só venda fechada aceita troca ou devolução.');
            }
            $all = PosSaleItem::where('sale_id', $sale->id)->orderBy('position')->get();
            $share = PosPricing::allocate((int) $sale->discount_cents - (int) $all->sum('discount_cents'), $all->map(fn ($i) => (int) $i->total_cents)->all());
            $byId = $all->keyBy('id');
            $index = $all->pluck('id')->flip();
            $amount = 0;
            $rows = [];
            foreach ($items as $r) {
                $it = $byId[(int) $r['item_id']] ?? $this->fail('not_found', 'Item não é desta venda.', 404);
                $q = PosPricing::milli($r['quantity']);
                $left = PosPricing::milli($it->quantity) - PosPricing::milli($it->returned_quantity);
                if ($q <= 0 || $q > $left) {
                    $this->fail('invalid_quantity', "{$it->description}: dá para devolver até ".rtrim(rtrim(number_format($left / 1000, 3, ',', ''), '0'), ',').'.');
                }
                $refundable = (int) $it->total_cents - $share[$index[$it->id]];
                $value = intdiv($refundable * $q + intdiv(PosPricing::milli($it->quantity), 2), PosPricing::milli($it->quantity));
                $amount += $value;
                $it->update(['returned_quantity' => round((float) $it->returned_quantity + $q / 1000, 3)]);
                $rows[] = ['item_id' => $it->id, 'description' => $it->description, 'quantity' => $q / 1000, 'amount_cents' => $value];
                if ($it->kind === 'product' && $it->product_id && ($p = Product::find($it->product_id)) && $p->track_stock) {
                    $this->ops->move($sale->workshop_id, 'product', $p->id, 'in', $q / 1000, 'Devolução '.$sale->code, $m->user_id, 'pos_sale', $sale->id);
                }
                if ($it->kind === 'offcut' && $it->offcut_id) {
                    Offcut::whereKey($it->offcut_id)->update(['status' => 'available']);
                }
            }
            if ($amount <= 0) {
                $this->fail('nothing_to_return', 'Nada a devolver.');
            }
            $session = null;
            $voucher = null;
            if ($refundTo === 'cash') {
                $session = CashSession::where('workshop_id', $m->workshop_id)->where('status', 'open')
                    ->where(fn ($q) => $sessionId ? $q->whereKey($sessionId) : $q->where('register_id', $sale->register_id))->lockForUpdate()->first()
                    ?? $this->fail('no_open_session', 'Abra um caixa para devolver o dinheiro.');
                CashMovement::create(['workshop_id' => $m->workshop_id, 'session_id' => $session->id, 'kind' => 'refund', 'method' => 'cash', 'amount_cents' => -$amount,
                    'user_id' => $m->user_id, 'sale_id' => $sale->id, 'note' => mb_substr('Devolução: '.$reason, 0, 300)]);
                FinancialTransaction::create(['workshop_id' => $m->workshop_id, 'kind' => 'payable', 'category' => 'devolucao_pdv', 'description' => "Devolução {$sale->code}",
                    'amount_cents' => $amount, 'due_on' => today(), 'paid_on' => today(), 'status' => 'paid', 'pos_sale_id' => $sale->id, 'created_by_user_id' => $m->user_id]);
            } elseif ($refundTo === 'store_credit') {
                if (! $sale->customer_id) {
                    $this->fail('customer_required', 'Para virar crédito, a venda precisa ter cliente identificado. Use vale-compra.');
                }
                $this->credits->add($m->workshop_id, (int) $sale->customer_id, $amount, 'return', $sale->id, $reason, $m->user_id);
            } else {
                $voucher = $this->credits->issue($m->workshop_id, $amount, $sale->customer_id, $voucherExpiresOn, $sale->id, $m->user_id);
            }
            $ret = \App\Domains\Marcenaria\Models\PosReturn::create(['workshop_id' => $m->workshop_id, 'sale_id' => $sale->id, 'refund_to' => $refundTo, 'amount_cents' => $amount,
                'reason' => mb_substr($reason, 0, 300), 'session_id' => $session?->id, 'voucher_id' => $voucher?->id, 'user_id' => $m->user_id, 'items' => $rows, 'created_at' => now()]);
            $this->audit->log('marcenaria.pos_return', $sale, ['amount_cents' => $amount, 'refund_to' => $refundTo], $m->user_id);

            return ['id' => $ret->id, 'amount_cents' => $amount, 'refund_to' => $refundTo, 'items' => $rows,
                'voucher' => $voucher ? ['code' => $voucher->code, 'amount_cents' => (int) $voucher->balance_cents, 'expires_on' => $voucher->expires_on?->toDateString()] : null];
        });
    }

    public function discard(WorkshopMember $m, int $saleId): void
    {
        $sale = PosSale::where('workshop_id', $m->workshop_id)->where('status', 'suspended')->findOrFail($saleId);
        $sale->update(['status' => 'discarded', 'draft' => null]);
        $this->audit->log('marcenaria.pos_discarded', $sale, [], $m->user_id);
    }

    public function saleArray(PosSale $s, bool $full = false): array
    {
        $users = \App\Domains\Identity\Models\User::whereIn('id', array_filter([$s->operator_user_id, $s->seller_user_id, $s->cancelled_by]))->pluck('name', 'id');
        $out = ['id' => $s->id, 'code' => $s->code, 'client_uuid' => $s->client_uuid, 'status' => $s->status, 'total_cents' => (int) $s->total_cents, 'gross_cents' => (int) $s->gross_cents,
            'subtotal_cents' => (int) $s->subtotal_cents, 'discount_cents' => (int) $s->discount_cents, 'surcharge_cents' => (int) $s->surcharge_cents, 'paid_cents' => (int) $s->paid_cents,
            'change_cents' => (int) $s->change_cents, 'receivable_cents' => (int) $s->receivable_cents, 'customer' => $s->customer ? ['id' => $s->customer->id, 'name' => $s->customer->name] : null,
            'operator' => $users[$s->operator_user_id] ?? null, 'seller' => $users[$s->seller_user_id] ?? null, 'register_id' => $s->register_id, 'session_id' => $s->session_id,
            'offline' => $s->offline, 'sync_warnings' => $s->sync_warnings, 'completed_at' => $s->completed_at?->toIso8601String(), 'created_at' => $s->created_at?->toIso8601String(),
            'cancelled_at' => $s->cancelled_at?->toIso8601String(), 'cancel_reason' => $s->cancel_reason, 'cancelled_by' => $users[$s->cancelled_by] ?? null, 'notes' => $s->notes];
        if ($full) {
            $out['items'] = $s->items()->get()->map(fn ($i) => ['id' => $i->id, 'kind' => $i->kind, 'product_id' => $i->product_id, 'offcut_id' => $i->offcut_id, 'description' => $i->description,
                'unit' => $i->unit, 'quantity' => (float) $i->quantity, 'unit_price_cents' => (int) $i->unit_price_cents, 'gross_cents' => (int) $i->gross_cents,
                'discount_cents' => (int) $i->discount_cents, 'total_cents' => (int) $i->total_cents, 'spec' => $i->spec, 'cut_status' => $i->cut_status,
                'returned_quantity' => (float) $i->returned_quantity])->all();
            $out['returns'] = \App\Domains\Marcenaria\Models\PosReturn::where('sale_id', $s->id)->orderBy('id')->get()->map(fn ($r) => ['id' => $r->id, 'refund_to' => $r->refund_to,
                'amount_cents' => (int) $r->amount_cents, 'reason' => $r->reason, 'items' => $r->items, 'at' => $r->created_at?->toIso8601String(),
                'voucher' => $r->voucher_id ? \App\Domains\Marcenaria\Models\Voucher::whereKey($r->voucher_id)->value('code') : null])->all();
            $out['payments'] = $s->payments()->get()->map(fn ($p) => ['method' => $p->method, 'label' => McCatalog::PAYMENT_METHODS[$p->method]['label'] ?? $p->method, 'amount_cents' => (int) $p->amount_cents,
                'status' => $p->status, 'confirmation' => $p->confirmation, 'installments' => $p->installments, 'auth_code' => $p->auth_code])->all();
            $out['receivables'] = FinancialTransaction::where('pos_sale_id', $s->id)->where('kind', 'receivable')->where('status', '!=', 'paid')->orderBy('due_on')
                ->get(['description', 'amount_cents', 'due_on', 'status'])->map(fn ($t) => ['description' => $t->description, 'amount_cents' => (int) $t->amount_cents, 'due_on' => $t->due_on?->toDateString(), 'status' => $t->status])->all();
            $out['draft'] = $s->status === 'suspended' ? $s->draft : null;
        }

        return $out;
    }

    /** Dados do cupom (comprovante NÃO fiscal enquanto o módulo fiscal estiver desligado). */
    public function receipt(PosSale $s): array
    {
        $w = Workshop::find($s->workshop_id);
        $b = $s->branch_id ? Branch::find($s->branch_id) : null;
        $set = PosCatalogService::settings($w);

        return $this->saleArray($s, true) + ['receipt' => ['company' => $w->legal_name ?: $w->trade_name, 'trade_name' => $w->trade_name, 'document' => $b?->document_masked ?? $w->document_masked,
            'address' => $b?->address ?? $w->address, 'phone' => $b?->phone ?? $w->phone, 'branch' => $b?->name, 'register' => CashRegister::whereKey($s->register_id)->value('name'),
            'width' => $set['receipt_width'], 'header' => $set['receipt_header'], 'footer' => $set['receipt_footer'], 'fiscal' => false,
            'fiscal_notice' => 'DOCUMENTO SEM VALOR FISCAL — não substitui nota fiscal.']];
    }

    /** Fila de corte do balcão: peças vendidas no PDV esperando a serra. */
    public function cutQueue(int $workshopId, bool $includeDone = false): array
    {
        return PosSaleItem::query()->join('mc_pos_sales as s', 's.id', '=', 'mc_pos_sale_items.sale_id')->where('s.workshop_id', $workshopId)->where('s.status', 'completed')
            ->whereIn('mc_pos_sale_items.cut_status', $includeDone ? ['pending', 'done'] : ['pending'])->orderBy('s.completed_at')->limit(300)
            ->get(['mc_pos_sale_items.*', 's.code as sale_code', 's.completed_at as sold_at', 's.customer_id as customer_id'])
            ->map(fn ($i) => ['id' => $i->id, 'sale_code' => $i->sale_code, 'sold_at' => $i->sold_at, 'description' => $i->description, 'spec' => $i->spec, 'cut_status' => $i->cut_status,
                'customer' => $i->customer_id ? Customer::whereKey($i->customer_id)->value('name') : null])->all();
    }

    public function cutDone(WorkshopMember $m, int $itemId): void
    {
        $i = PosSaleItem::query()->whereKey($itemId)->whereIn('sale_id', PosSale::where('workshop_id', $m->workshop_id)->select('id'))->where('cut_status', 'pending')->firstOrFail();
        $i->update(['cut_status' => 'done', 'cut_done_at' => now(), 'cut_done_by' => $m->user_id]);
    }

    /** Cupom por e-mail (seção 7). Usa o e-mail configurado na VPS (MAIL_*); sem SMTP, o Laravel só registra no log. */
    public function emailReceipt(PosSale $s, string $email): void
    {
        $d = $this->receipt($s);
        $r = $d['receipt'];
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES);
        $money = fn (int $c) => 'R$ '.number_format($c / 100, 2, ',', '.');
        $rows = implode('', array_map(fn ($i) => '<tr><td>'.$e($i['description']).'<br><small>'.$e(rtrim(rtrim(number_format($i['quantity'], 3, ',', ''), '0'), ',')).' × '.$money($i['unit_price_cents']).'</small></td><td style="text-align:right">'.$money($i['total_cents']).'</td></tr>', $d['items']));
        $pays = implode('', array_map(fn ($p) => '<tr><td>'.$e($p['label']).'</td><td style="text-align:right">'.$money($p['amount_cents']).'</td></tr>', $d['payments']));
        $html = '<div style="font-family:Arial,sans-serif;max-width:480px;margin:auto"><h2 style="margin:0">'.$e($r['trade_name']).'</h2>'
            .($r['document'] ? '<p style="margin:4px 0;color:#555">CNPJ/CPF '.$e($r['document']).'</p>' : '')
            .'<p style="padding:8px;background:#fff3c4;font-weight:bold">'.$e($r['fiscal_notice']).'</p>'
            .'<p>Venda '.$e($d['code']).' · '.$e($s->completed_at?->format('d/m/Y H:i')).'</p><table style="width:100%;border-collapse:collapse">'.$rows
            .'<tr><td style="border-top:1px solid #ccc"><b>Total</b></td><td style="border-top:1px solid #ccc;text-align:right"><b>'.$money($d['total_cents']).'</b></td></tr>'.$pays
            .($d['change_cents'] > 0 ? '<tr><td>Troco</td><td style="text-align:right">'.$money($d['change_cents']).'</td></tr>' : '').'</table>'
            .($r['footer'] ? '<p style="color:#555">'.nl2br($e($r['footer'])).'</p>' : '').'</div>';
        \Illuminate\Support\Facades\Mail::html($html, fn ($msg) => $msg->to($email)->subject('Comprovante da compra '.$d['code'].' — '.$r['trade_name']));
    }
}
