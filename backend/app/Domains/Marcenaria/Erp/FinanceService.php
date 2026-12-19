<?php

namespace App\Domains\Marcenaria\Erp;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Marcenaria\Engine\EngineError;
use App\Domains\Marcenaria\Engine\Finance;
use App\Domains\Marcenaria\Engine\Installments;
use App\Domains\Marcenaria\Models\ChartAccount;
use App\Domains\Marcenaria\Models\CostCenter;
use App\Domains\Marcenaria\Models\FinAccount;
use App\Domains\Marcenaria\Models\FinancialTransaction;
use App\Domains\Marcenaria\Models\FinMovement;
use App\Domains\Marcenaria\Models\FinRecurrence;
use App\Domains\Marcenaria\Models\FinRenegotiation;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\PosSale;
use App\Domains\Marcenaria\Models\Project;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Financeiro (ADR-078, seção 25) sobre `mc_financial_transactions`: títulos (a pagar/receber) com plano de contas, centro
 * de custo, competência e projeto; baixa parcial por movimento imutável em conta; estorno por movimento oposto (nada é
 * apagado); cancelamento só de título sem baixa; transferências; recorrências; renegociação; inadimplência; fluxo,
 * projeção e DRE por competência ou caixa. Títulos antigos sem conta continuam valendo pela situação e data de pagamento.
 */
class FinanceService
{
    public function __construct(private readonly AuditLogger $audit) {}

    private function fail(EngineError $e, int $status = 422): never
    {
        throw new TrackingException($e->key, $e->getMessage(), $status);
    }

    // ------------------------------------------------------------------ cadastros

    /** Plano de contas e centros de custo iniciais, na primeira vez. */
    public function setup(int $ws): void
    {
        if (! ChartAccount::where('workshop_id', $ws)->exists()) {
            foreach (McCatalog::DEFAULT_CHART as [$code, $name, $group, $legacy]) {
                ChartAccount::create(['workshop_id' => $ws, 'code' => $code, 'name' => $name, 'dre_group' => $group, 'legacy_category' => $legacy]);
            }
        }
        if (! CostCenter::where('workshop_id', $ws)->exists()) {
            foreach ([['FAB', 'Fábrica'], ['LOJA', 'Loja e balcão'], ['ADM', 'Administrativo']] as [$c, $n]) {
                CostCenter::create(['workshop_id' => $ws, 'code' => $c, 'name' => $n]);
            }
        }
    }

    public function catalogs(int $ws): array
    {
        $this->setup($ws);

        return ['chart' => ChartAccount::where('workshop_id', $ws)->orderBy('code')->get(['id', 'code', 'name', 'dre_group', 'legacy_category', 'active'])->toArray(),
            'centers' => CostCenter::where('workshop_id', $ws)->orderBy('code')->get(['id', 'code', 'name', 'active'])->toArray(),
            'accounts' => $this->accounts($ws), 'groups' => McCatalog::DRE_GROUPS, 'states' => Finance::STATES];
    }

    public function saveChart(WorkshopMember $m, ?int $id, array $d): ChartAccount
    {
        $this->setup($m->workshop_id);
        $c = $id ? ChartAccount::where('workshop_id', $m->workshop_id)->findOrFail($id) : new ChartAccount(['workshop_id' => $m->workshop_id]);
        if (ChartAccount::where('workshop_id', $m->workshop_id)->where('code', $d['code'] ?? $c->code)->when($c->id, fn ($q) => $q->where('id', '!=', $c->id))->exists()) {
            throw new TrackingException('duplicate_code', 'Já existe uma conta com esse código.', 422);
        }
        $c->fill(array_intersect_key($d, array_flip(['code', 'name', 'dre_group', 'active'])))->save();
        $this->audit->log('marcenaria.chart_saved', $c, $d, $m->user_id);

        return $c;
    }

    public function saveCenter(WorkshopMember $m, ?int $id, array $d): CostCenter
    {
        $c = $id ? CostCenter::where('workshop_id', $m->workshop_id)->findOrFail($id) : new CostCenter(['workshop_id' => $m->workshop_id]);
        if (CostCenter::where('workshop_id', $m->workshop_id)->where('code', $d['code'] ?? $c->code)->when($c->id, fn ($q) => $q->where('id', '!=', $c->id))->exists()) {
            throw new TrackingException('duplicate_code', 'Já existe um centro de custo com esse código.', 422);
        }
        $c->fill(array_intersect_key($d, array_flip(['code', 'name', 'active'])))->save();
        $this->audit->log('marcenaria.cost_center_saved', $c, $d, $m->user_id);

        return $c;
    }

    public function accounts(int $ws): array
    {
        $mov = FinMovement::where('workshop_id', $ws)->selectRaw("account_id, sum(case when direction = 'in' then amount_cents else -amount_cents end) as s")->groupBy('account_id')->pluck('s', 'account_id');

        return FinAccount::where('workshop_id', $ws)->orderBy('name')->get()->map(fn ($a) => ['id' => $a->id, 'kind' => $a->kind, 'name' => $a->name, 'bank_code' => $a->bank_code,
            'number_masked' => $a->number_masked, 'opening_balance_cents' => (int) $a->opening_balance_cents, 'opening_on' => $a->opening_on?->toDateString(), 'active' => $a->active,
            'balance_cents' => (int) $a->opening_balance_cents + (int) ($mov[$a->id] ?? 0)])->all();
    }

    public function saveAccount(WorkshopMember $m, ?int $id, array $d): FinAccount
    {
        $a = $id ? FinAccount::where('workshop_id', $m->workshop_id)->findOrFail($id) : new FinAccount(['workshop_id' => $m->workshop_id]);
        if ($a->id && array_key_exists('opening_balance_cents', $d) && (int) $d['opening_balance_cents'] !== (int) $a->opening_balance_cents && FinMovement::where('account_id', $a->id)->exists()) {
            throw new TrackingException('account_has_movements', 'A conta já tem movimentos: corrija o saldo com um lançamento de ajuste.', 422);
        }
        if (! empty($d['number_masked'])) {
            $d['number_masked'] = '…'.substr(preg_replace('/\D/', '', $d['number_masked']), -4); // nunca guarda a conta inteira
        }
        $a->fill(array_intersect_key($d, array_flip(['kind', 'name', 'bank_code', 'number_masked', 'opening_balance_cents', 'opening_on', 'active'])))->save();
        $this->audit->log('marcenaria.fin_account_saved', $a, array_keys($d), $m->user_id);

        return $a;
    }

    private function account(int $ws, int $id): FinAccount
    {
        return FinAccount::where('workshop_id', $ws)->where('active', true)->find($id) ?? throw new TrackingException('account_not_found', 'Conta não encontrada ou desativada.', 422);
    }

    // ------------------------------------------------------------------ títulos

    private function chartMap(int $ws): array
    {
        $this->setup($ws);
        $all = ChartAccount::where('workshop_id', $ws)->get();

        return [$all->keyBy('id'), $all->whereNotNull('legacy_category')->keyBy('legacy_category')];
    }

    public function txArray(FinancialTransaction $t, $byId, $byLegacy, array $names = []): array
    {
        $chart = $t->chart_account_id ? ($byId[$t->chart_account_id] ?? null) : ($byLegacy[$t->category] ?? null);
        $paid = $t->status === 'paid' && ! $t->paid_principal_cents ? (int) $t->amount_cents : (int) $t->paid_principal_cents;
        $state = Finance::state($t->status, (int) $t->amount_cents, $paid, $t->due_on->toDateString(), today()->toDateString());

        return $t->toApiArray() + ['state' => $state, 'state_label' => Finance::STATES[$state], 'paid_cents' => $paid,
            'open_cents' => in_array($state, ['forecast', 'overdue', 'partial'], true) ? (int) $t->amount_cents - $paid : 0,
            'chart_account_id' => $chart?->id, 'chart' => $chart ? "{$chart->code} {$chart->name}" : null, 'dre_group' => $chart?->dre_group, 'cost_center_id' => $t->cost_center_id,
            'cost_center' => $names['centers'][$t->cost_center_id] ?? null, 'account_id' => $t->account_id, 'project_id' => $t->project_id, 'project' => $names['projects'][$t->project_id] ?? null,
            'competence_on' => ($t->competence_on ?? $t->due_on)->toDateString(), 'document' => $t->document, 'notes' => $t->notes, 'locked' => (bool) $t->payment_id,
            'renegotiation_id' => $t->renegotiation_id, 'recurrence_id' => $t->recurrence_id, 'reversal_reason' => $t->reversal_reason];
    }

    public function list(int $ws, array $f): array
    {
        [$byId, $byLegacy] = $this->chartMap($ws);
        $today = today()->toDateString();
        $q = FinancialTransaction::where('workshop_id', $ws)->when($f['kind'] ?? null, fn ($q, $v) => $q->where('kind', $v))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('due_on', '>=', $v))->when($f['to'] ?? null, fn ($q, $v) => $q->where('due_on', '<=', $v))
            ->when($f['cost_center_id'] ?? null, fn ($q, $v) => $q->where('cost_center_id', $v))->when($f['project_id'] ?? null, fn ($q, $v) => $q->where('project_id', $v))
            ->when($f['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->whereLikeText('description', '%'.$v.'%')->orWhere(fn ($x) => $x->whereLikeText('counterparty', '%'.$v.'%'))));
        match ($f['state'] ?? null) {
            'open' => $q->whereIn('status', ['open', 'partial']),
            'overdue' => $q->whereIn('status', ['open', 'partial'])->where('due_on', '<', $today),
            'forecast' => $q->whereIn('status', ['open', 'partial'])->where('due_on', '>=', $today),
            'settled' => $q->where('status', 'paid'),
            'cancelled' => $q->whereIn('status', ['cancelled', 'reversed', 'renegotiated']),
            default => null,
        };
        $list = $q->orderBy('due_on')->orderBy('id')->limit(1000)->get();
        if ($f['chart_account_id'] ?? null) {
            $list = $list->filter(fn ($t) => (int) ($t->chart_account_id ?? ($byLegacy[$t->category]->id ?? 0)) === (int) $f['chart_account_id']);
        }
        $names = ['centers' => CostCenter::where('workshop_id', $ws)->pluck('name', 'id')->all(), 'projects' => Project::whereIn('id', $list->pluck('project_id')->filter())->pluck('title', 'id')->all()];
        $rows = $list->map(fn ($t) => $this->txArray($t, $byId, $byLegacy, $names))->values();

        return ['rows' => $rows->all(), 'totals' => ['open_cents' => $rows->sum('open_cents'), 'overdue_cents' => $rows->where('state', 'overdue')->sum('open_cents'),
            'paid_cents' => $rows->whereIn('state', ['settled', 'partial', 'overdue'])->sum('paid_cents')]];
    }

    private function refs(int $ws, array $d): void
    {
        foreach (['chart_account_id' => ChartAccount::class, 'cost_center_id' => CostCenter::class, 'account_id' => FinAccount::class, 'project_id' => Project::class] as $k => $cls) {
            if (! empty($d[$k]) && ! $cls::where('workshop_id', $ws)->whereKey($d[$k])->exists()) {
                throw new TrackingException('bad_ref', 'Conta, centro de custo ou projeto não é desta marcenaria.', 422);
            }
        }
    }

    /** Novo título; com parcelas, divide em meses mantendo a soma exata (`Engine/Installments`). */
    public function create(WorkshopMember $m, array $d): array
    {
        $this->setup($m->workshop_id);
        $this->refs($m->workshop_id, $d);
        $chart = ! empty($d['chart_account_id']) ? ChartAccount::find($d['chart_account_id']) : null;
        try {
            $parts = Installments::monthly((int) $d['amount_cents'], (int) ($d['installments'] ?? 1), $d['due_on']);
        } catch (EngineError $e) {
            $this->fail($e);
        }
        $n = count($parts);

        return DB::transaction(function () use ($m, $d, $chart, $parts, $n) {
            $ids = [];
            foreach ($parts as $p) {
                $t = FinancialTransaction::create(['workshop_id' => $m->workshop_id, 'kind' => $d['kind'], 'category' => $chart?->legacy_category ?? 'outros',
                    'description' => $n > 1 ? mb_substr($d['description'], 0, 190)." ({$p['number']}/{$n})" : $d['description'], 'amount_cents' => $p['amount_cents'], 'due_on' => $p['due_on'],
                    'competence_on' => $d['competence_on'] ?? null, 'status' => 'open', 'counterparty' => $d['counterparty'] ?? null, 'chart_account_id' => $chart?->id,
                    'cost_center_id' => $d['cost_center_id'] ?? null, 'account_id' => $d['account_id'] ?? null, 'project_id' => $d['project_id'] ?? null, 'document' => $d['document'] ?? null,
                    'notes' => $d['notes'] ?? null, 'installment_number' => $n > 1 ? $p['number'] : null, 'created_by_user_id' => $m->user_id]);
                $ids[] = $t->id;
            }
            $this->audit->log('marcenaria.fin_created', null, ['ids' => $ids], $m->user_id);

            return $ids;
        });
    }

    private function tx(int $ws, int $id, bool $lock = false): FinancialTransaction
    {
        return FinancialTransaction::where('workshop_id', $ws)->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($id);
    }

    /** Edita título ainda sem baixa; título liquidado só se corrige por estorno. Classificação (conta, centro, projeto) pode sempre. */
    public function update(WorkshopMember $m, int $id, array $d): FinancialTransaction
    {
        $t = $this->tx($m->workshop_id, $id);
        $this->refs($m->workshop_id, $d);
        $money = array_intersect_key($d, array_flip(['amount_cents', 'due_on', 'description', 'counterparty', 'competence_on', 'document']));
        if ($money && ($t->status !== 'open' || $t->paid_principal_cents > 0 || $t->payment_id || $t->pos_sale_id)) {
            throw new TrackingException('consolidated', 'Título com baixa, gerado por venda ou encerrado: valores só mudam por estorno e novo lançamento.', 422);
        }
        if (isset($d['chart_account_id'])) {
            $d['category'] = ChartAccount::whereKey($d['chart_account_id'])->value('legacy_category') ?? $t->category;
        }
        $t->update(array_intersect_key($d, array_flip(['amount_cents', 'due_on', 'description', 'counterparty', 'competence_on', 'document', 'notes', 'chart_account_id', 'category', 'cost_center_id', 'account_id', 'project_id'])));
        $this->audit->log('marcenaria.fin_updated', $t, array_keys($d), $m->user_id);

        return $t;
    }

    /** Baixa (total ou parcial) numa conta: gera movimento imutável. */
    public function settle(WorkshopMember $m, int $id, array $d): FinancialTransaction
    {
        $acc = $this->account($m->workshop_id, (int) $d['account_id']);

        return DB::transaction(function () use ($m, $id, $d, $acc) {
            $t = $this->tx($m->workshop_id, $id, true);
            if (! in_array($t->status, ['open', 'partial'], true)) {
                throw new TrackingException('not_open', 'Este título não está em aberto.', 409);
            }
            try {
                $r = Finance::settle((int) $t->amount_cents - (int) $t->paid_principal_cents, (int) $d['cash_cents'], (int) ($d['interest_cents'] ?? 0), (int) ($d['discount_cents'] ?? 0));
            } catch (EngineError $e) {
                $this->fail($e);
            }
            $on = $d['on'] ?? today()->toDateString();
            FinMovement::create(['workshop_id' => $m->workshop_id, 'account_id' => $acc->id, 'transaction_id' => $t->id, 'direction' => $t->kind === 'receivable' ? 'in' : 'out',
                'amount_cents' => (int) $d['cash_cents'], 'principal_cents' => $r['principal'], 'interest_cents' => (int) ($d['interest_cents'] ?? 0), 'discount_cents' => (int) ($d['discount_cents'] ?? 0),
                'on' => $on, 'description' => mb_substr(($t->kind === 'receivable' ? 'Recebimento — ' : 'Pagamento — ').$t->description, 0, 200), 'user_id' => $m->user_id, 'created_at' => now()]);
            $t->update(['paid_principal_cents' => (int) $t->paid_principal_cents + $r['principal'], 'status' => $r['remaining'] === 0 ? 'paid' : 'partial',
                'paid_on' => $r['remaining'] === 0 ? $on : $t->paid_on, 'account_id' => $t->account_id ?? $acc->id]);
            $this->audit->log('marcenaria.fin_settled', $t, ['cash' => (int) $d['cash_cents'], 'principal' => $r['principal'], 'account' => $acc->id], $m->user_id);

            return $t;
        });
    }

    /** Estorno: título com baixa volta pelo movimento oposto e fica "estornado" — nada é apagado. */
    public function reverse(WorkshopMember $m, int $id, string $reason): FinancialTransaction
    {
        return DB::transaction(function () use ($m, $id, $reason) {
            $t = $this->tx($m->workshop_id, $id, true);
            if ($t->payment_id || $t->pos_sale_id) {
                throw new TrackingException('linked_sale', 'Título gerado por venda: estorne pela própria venda ou pedido.', 422);
            }
            if (! in_array($t->status, ['paid', 'partial'], true)) {
                throw new TrackingException('not_settled', 'Só título com baixa se estorna; título em aberto se cancela.', 409);
            }
            foreach (FinMovement::where('transaction_id', $t->id)->where('reversed', false)->whereNull('reversal_of_id')->get() as $mv) {
                FinMovement::create(['workshop_id' => $mv->workshop_id, 'account_id' => $mv->account_id, 'transaction_id' => $t->id, 'direction' => $mv->direction === 'in' ? 'out' : 'in',
                    'amount_cents' => $mv->amount_cents, 'principal_cents' => $mv->principal_cents, 'on' => today(), 'description' => mb_substr('Estorno — '.$mv->description, 0, 200),
                    'reversal_of_id' => $mv->id, 'user_id' => $m->user_id, 'created_at' => now()]);
                $mv->update(['reversed' => true]);
            }
            $t->update(['status' => 'reversed', 'reversed_at' => now(), 'reversal_reason' => mb_substr($reason, 0, 300)]);
            $this->audit->log('marcenaria.fin_reversed', $t, ['reason' => $reason], $m->user_id);

            return $t;
        });
    }

    public function cancel(WorkshopMember $m, int $id, string $reason): FinancialTransaction
    {
        $t = $this->tx($m->workshop_id, $id);
        if ($t->status !== 'open' || $t->paid_principal_cents > 0 || $t->payment_id || $t->pos_sale_id) {
            throw new TrackingException('cannot_cancel', 'Só título em aberto, sem baixa e sem venda ligada se cancela.', 409);
        }
        $t->update(['status' => 'cancelled', 'reversal_reason' => mb_substr($reason, 0, 300), 'reversed_at' => now()]);
        $this->audit->log('marcenaria.fin_cancelled', $t, ['reason' => $reason], $m->user_id);

        return $t;
    }

    public function transfer(WorkshopMember $m, array $d): int
    {
        $from = $this->account($m->workshop_id, (int) $d['from_account_id']);
        $to = $this->account($m->workshop_id, (int) $d['to_account_id']);
        if ($from->id === $to->id) {
            throw new TrackingException('same_account', 'Escolha contas diferentes.', 422);
        }

        return DB::transaction(function () use ($m, $d, $from, $to) {
            $base = ['workshop_id' => $m->workshop_id, 'amount_cents' => (int) $d['amount_cents'], 'on' => $d['on'] ?? today()->toDateString(), 'user_id' => $m->user_id, 'created_at' => now()];
            $out = FinMovement::create($base + ['account_id' => $from->id, 'direction' => 'out', 'description' => mb_substr("Transferência para {$to->name}".(empty($d['note']) ? '' : " — {$d['note']}"), 0, 200)]);
            $out->update(['transfer_group' => $out->id]);
            FinMovement::create($base + ['account_id' => $to->id, 'direction' => 'in', 'transfer_group' => $out->id, 'description' => mb_substr("Transferência de {$from->name}".(empty($d['note']) ? '' : " — {$d['note']}"), 0, 200)]);
            $this->audit->log('marcenaria.fin_transfer', null, ['from' => $from->id, 'to' => $to->id, 'amount' => (int) $d['amount_cents']], $m->user_id);

            return $out->id;
        });
    }

    public function statement(WorkshopMember $m, int $accountId, string $from, string $to): array
    {
        $a = FinAccount::where('workshop_id', $m->workshop_id)->findOrFail($accountId);
        $before = (int) FinMovement::where('account_id', $a->id)->where('on', '<', $from)->selectRaw("coalesce(sum(case when direction = 'in' then amount_cents else -amount_cents end), 0) as s")->value('s');
        $bal = (int) $a->opening_balance_cents + $before;
        $rows = [];
        foreach (FinMovement::where('account_id', $a->id)->whereBetween('on', [$from, $to])->orderBy('on')->orderBy('id')->get() as $mv) {
            $bal += $mv->direction === 'in' ? $mv->amount_cents : -$mv->amount_cents;
            $rows[] = ['id' => $mv->id, 'on' => $mv->on->toDateString(), 'description' => $mv->description, 'direction' => $mv->direction, 'amount_cents' => (int) $mv->amount_cents,
                'balance_cents' => $bal, 'reversed' => $mv->reversed, 'is_reversal' => (bool) $mv->reversal_of_id, 'transaction_id' => $mv->transaction_id, 'transfer' => (bool) $mv->transfer_group];
        }

        return ['account' => ['id' => $a->id, 'name' => $a->name], 'opening_cents' => (int) $a->opening_balance_cents + $before, 'rows' => $rows, 'closing_cents' => $bal];
    }

    // ------------------------------------------------------------------ recorrência e renegociação

    public function saveRecurrence(WorkshopMember $m, ?int $id, array $d): FinRecurrence
    {
        $this->refs($m->workshop_id, $d);
        $r = $id ? FinRecurrence::where('workshop_id', $m->workshop_id)->findOrFail($id) : new FinRecurrence(['workshop_id' => $m->workshop_id, 'created_by' => $m->user_id]);
        $r->fill(array_intersect_key($d, array_flip(['kind', 'description', 'amount_cents', 'chart_account_id', 'cost_center_id', 'counterparty', 'frequency', 'next_on', 'ends_on', 'active'])))->save();
        $this->audit->log('marcenaria.fin_recurrence_saved', $r, array_keys($d), $m->user_id);
        $this->materialize($m->workshop_id);

        return $r;
    }

    /** Gera os títulos das recorrências até $days dias à frente (idempotente: um por recorrência e vencimento). */
    public function materialize(int $ws, int $days = 60): int
    {
        $until = today()->addDays($days)->toDateString();
        $n = 0;
        foreach (FinRecurrence::where('workshop_id', $ws)->where('active', true)->where('next_on', '<=', $until)->get() as $r) {
            $chart = $r->chart_account_id ? ChartAccount::find($r->chart_account_id) : null;
            $next = CarbonImmutable::parse($r->next_on);
            $guard = 0;
            while ($next->toDateString() <= $until && (! $r->ends_on || $next->lte($r->ends_on)) && $guard++ < 400) {
                $t = FinancialTransaction::firstOrCreate(['recurrence_id' => $r->id, 'due_on' => $next->toDateString()], ['workshop_id' => $ws, 'kind' => $r->kind,
                    'category' => $chart?->legacy_category ?? 'outros', 'description' => $r->description, 'amount_cents' => $r->amount_cents, 'status' => 'open', 'counterparty' => $r->counterparty,
                    'chart_account_id' => $r->chart_account_id, 'cost_center_id' => $r->cost_center_id, 'created_by_user_id' => $r->created_by]);
                $n += $t->wasRecentlyCreated ? 1 : 0;
                $next = match ($r->frequency) {
                    'weekly' => $next->addWeek(), 'yearly' => $next->addYearNoOverflow(), default => $next->addMonthNoOverflow()
                };
            }
            $r->update(['next_on' => $next->toDateString(), 'active' => ! $r->ends_on || $next->lte($r->ends_on)]);
        }

        return $n;
    }

    public function recurrences(int $ws): array
    {
        return FinRecurrence::where('workshop_id', $ws)->orderByDesc('active')->orderBy('next_on')->get()->map(fn ($r) => ['id' => $r->id, 'kind' => $r->kind, 'description' => $r->description,
            'amount_cents' => (int) $r->amount_cents, 'chart_account_id' => $r->chart_account_id, 'cost_center_id' => $r->cost_center_id, 'counterparty' => $r->counterparty,
            'frequency' => $r->frequency, 'next_on' => $r->next_on?->toDateString(), 'ends_on' => $r->ends_on?->toDateString(), 'active' => $r->active])->all();
    }

    /** Junta títulos em aberto/vencidos do mesmo tipo e os troca por novas parcelas (originais ficam "renegociados"). */
    public function renegotiate(WorkshopMember $m, array $d): array
    {
        return DB::transaction(function () use ($m, $d) {
            $list = FinancialTransaction::where('workshop_id', $m->workshop_id)->whereIn('id', $d['ids'])->lockForUpdate()->get();
            if ($list->count() !== count(array_unique($d['ids'])) || $list->pluck('kind')->unique()->count() !== 1 || $list->contains(fn ($t) => ! in_array($t->status, ['open', 'partial'], true) || $t->payment_id || $t->pos_sale_id)) {
                throw new TrackingException('bad_selection', 'Escolha títulos em aberto, do mesmo tipo e sem venda ligada.', 422);
            }
            $open = (int) $list->sum(fn ($t) => $t->amount_cents - $t->paid_principal_cents);
            $total = (int) ($d['new_total_cents'] ?? $open);
            try {
                $parts = Installments::monthly($total, (int) $d['installments'], $d['first_due_on']);
            } catch (EngineError $e) {
                $this->fail($e);
            }
            $first = $list->first();
            $rn = FinRenegotiation::create(['workshop_id' => $m->workshop_id, 'counterparty' => $first->counterparty, 'original_ids' => $list->pluck('id')->all(), 'original_cents' => $open,
                'new_total_cents' => $total, 'installments' => count($parts), 'note' => $d['note'] ?? null, 'user_id' => $m->user_id, 'created_at' => now()]);
            foreach ($list as $t) {
                $t->update(['status' => 'renegotiated', 'renegotiation_id' => $rn->id, 'reversed_at' => now()]);
            }
            $ids = [];
            foreach ($parts as $p) {
                $ids[] = FinancialTransaction::create(['workshop_id' => $m->workshop_id, 'kind' => $first->kind, 'category' => $first->category, 'chart_account_id' => $first->chart_account_id,
                    'cost_center_id' => $first->cost_center_id, 'project_id' => $first->project_id, 'order_id' => $first->order_id, 'counterparty' => $first->counterparty,
                    'description' => "Renegociação #{$rn->id} ({$p['number']}/".count($parts).')', 'amount_cents' => $p['amount_cents'], 'due_on' => $p['due_on'], 'status' => 'open',
                    'renegotiation_id' => $rn->id, 'installment_number' => $p['number'], 'created_by_user_id' => $m->user_id])->id;
            }
            $this->audit->log('marcenaria.fin_renegotiated', $rn, ['from' => $open, 'to' => $total], $m->user_id);

            return ['renegotiation_id' => $rn->id, 'ids' => $ids, 'original_cents' => $open, 'new_total_cents' => $total];
        });
    }

    /** Inadimplência: recebíveis vencidos por idade e por cliente. */
    public function delinquency(int $ws): array
    {
        $today = today()->toDateString();
        $rows = FinancialTransaction::where('workshop_id', $ws)->where('kind', 'receivable')->whereIn('status', ['open', 'partial'])->where('due_on', '<', $today)->orderBy('due_on')->get();
        $by = $rows->groupBy(fn ($t) => $t->counterparty ?: 'Sem cliente informado')->map(fn ($g, $who) => ['counterparty' => $who, 'count' => $g->count(),
            'open_cents' => (int) $g->sum(fn ($t) => $t->amount_cents - $t->paid_principal_cents), 'oldest_due' => $g->min('due_on')->toDateString(), 'ids' => $g->pluck('id')->all()])
            ->sortByDesc('open_cents')->values()->all();

        return ['aging' => Finance::aging($rows->map(fn ($t) => ['due' => $t->due_on->toDateString(), 'open' => (int) ($t->amount_cents - $t->paid_principal_cents)])->all(), $today), 'customers' => $by];
    }

    // ------------------------------------------------------------------ relatórios

    /** Valores que entraram/saíram por data: movimentos em conta + títulos antigos liquidados sem movimento. */
    /** Entradas e saídas de caixa realizadas no período (para relatórios): [{date, kind, cents}]. */
    public function cashMovements(int $ws, string $from, string $to): array
    {
        return $this->cashRows($ws, $from, $to)->map(fn ($r) => ['date' => $r['date'], 'kind' => $r['kind'], 'cents' => (int) $r['cents']])->values()->all();
    }

    private function cashRows(int $ws, string $from, string $to)
    {
        [$byId, $byLegacy] = $this->chartMap($ws);
        $rows = collect();
        $mov = FinMovement::where('workshop_id', $ws)->whereBetween('on', [$from, $to])->whereNotNull('transaction_id')->get();
        $txs = FinancialTransaction::whereIn('id', $mov->pluck('transaction_id'))->get()->keyBy('id');
        foreach ($mov as $mv) {
            $t = $txs[$mv->transaction_id] ?? null;
            if (! $t) {
                continue;
            }
            $sign = $mv->reversal_of_id ? -1 : 1;
            $chart = $t->chart_account_id ? ($byId[$t->chart_account_id] ?? null) : ($byLegacy[$t->category] ?? null);
            $rows->push(['date' => $mv->on->toDateString(), 'kind' => $t->kind, 'cents' => $sign * (int) $mv->principal_cents, 'chart' => $chart, 'center' => $t->cost_center_id]);
            if ($mv->interest_cents) { // juros recebidos/pagos vão para o financeiro
                $rows->push(['date' => $mv->on->toDateString(), 'kind' => $t->kind, 'cents' => $sign * (int) $mv->interest_cents, 'chart' => null, 'group' => 'financial', 'center' => $t->cost_center_id]);
            }
        }
        $legacy = FinancialTransaction::where('workshop_id', $ws)->where('status', 'paid')->whereBetween('paid_on', [$from, $to])
            ->whereNotIn('id', FinMovement::where('workshop_id', $ws)->whereNotNull('transaction_id')->select('transaction_id'))->get();
        foreach ($legacy as $t) { // títulos antigos liquidados direto (vendas, compras) sem movimento em conta
            $rows->push(['date' => $t->paid_on->toDateString(), 'kind' => $t->kind, 'cents' => (int) $t->amount_cents, 'chart' => $t->chart_account_id ? ($byId[$t->chart_account_id] ?? null) : ($byLegacy[$t->category] ?? null), 'center' => $t->cost_center_id]);
        }

        return $rows;
    }

    private function competenceRows(int $ws, string $from, string $to)
    {
        [$byId, $byLegacy] = $this->chartMap($ws);

        return FinancialTransaction::where('workshop_id', $ws)->whereNotIn('status', ['cancelled', 'reversed', 'renegotiated'])
            ->where(fn ($q) => $q->whereBetween('competence_on', [$from, $to])->orWhere(fn ($w) => $w->whereNull('competence_on')->whereBetween('due_on', [$from, $to])))->get()
            ->map(fn ($t) => ['date' => ($t->competence_on ?? $t->due_on)->toDateString(), 'kind' => $t->kind, 'cents' => (int) $t->amount_cents,
                'chart' => $t->chart_account_id ? ($byId[$t->chart_account_id] ?? null) : ($byLegacy[$t->category] ?? null), 'center' => $t->cost_center_id]);
    }

    /** DRE gerencial por competência ou caixa, com detalhe por conta e filtro por centro de custo. */
    public function dre(int $ws, string $from, string $to, string $basis, ?int $center): array
    {
        $rows = ($basis === 'cash' ? $this->cashRows($ws, $from, $to) : $this->competenceRows($ws, $from, $to))->when($center, fn ($c) => $c->where('center', $center));
        $res = Finance::dre($rows->map(fn ($r) => ['group' => $r['group'] ?? $r['chart']?->dre_group ?? 'unclassified', 'kind' => $r['kind'], 'cents' => $r['cents']])->values()->all());
        $lines = $rows->groupBy(fn ($r) => $r['chart'] ? $r['chart']->id : ($r['group'] ?? 'x'))->map(function ($g) {
            $c = $g->first()['chart'];
            $grp = $g->first()['group'] ?? $c?->dre_group ?? 'unclassified';
            $sign = fn ($r) => in_array($grp, ['revenue', 'financial'], true) ? ($r['kind'] === 'receivable' ? 1 : -1) : ($r['kind'] === 'payable' ? 1 : -1);

            return ['group' => $grp, 'code' => $c?->code, 'name' => $c?->name ?? ($grp === 'financial' ? 'Juros nas baixas' : 'Sem classificação'), 'cents' => (int) $g->sum(fn ($r) => $sign($r) * $r['cents'])];
        })->sortBy(fn ($l) => $l['code'] ?? 'zz')->values()->all();

        return ['basis' => $basis, 'from' => $from, 'to' => $to, 'result' => $res, 'lines' => $lines];
    }

    /** Fluxo mensal realizado (caixa) e previsto (em aberto) + projeção diária de saldo. */
    public function cashflow(int $ws, int $days = 90): array
    {
        $today = today();
        $from = $today->copy()->startOfMonth()->subMonths(5)->toDateString();
        $months = [];
        foreach ($this->cashRows($ws, $from, $today->toDateString()) as $r) {
            $k = substr($r['date'], 0, 7);
            $months[$k]['in'] = ($months[$k]['in'] ?? 0) + ($r['kind'] === 'receivable' ? $r['cents'] : 0);
            $months[$k]['out'] = ($months[$k]['out'] ?? 0) + ($r['kind'] === 'payable' ? $r['cents'] : 0);
        }
        $open = FinancialTransaction::where('workshop_id', $ws)->whereIn('status', ['open', 'partial'])->where('due_on', '<=', $today->copy()->addDays($days))->get();
        foreach ($open as $t) {
            $k = max($t->due_on->format('Y-m'), $today->format('Y-m'));
            $left = (int) ($t->amount_cents - $t->paid_principal_cents);
            $months[$k]['forecast_in'] = ($months[$k]['forecast_in'] ?? 0) + ($t->kind === 'receivable' ? $left : 0);
            $months[$k]['forecast_out'] = ($months[$k]['forecast_out'] ?? 0) + ($t->kind === 'payable' ? $left : 0);
        }
        ksort($months);
        $balance = array_sum(array_column($this->accounts($ws), 'balance_cents'));
        $proj = Finance::projection($balance, $open->map(fn ($t) => ['date' => $t->due_on->toDateString(), 'cents' => ($t->kind === 'receivable' ? 1 : -1) * (int) ($t->amount_cents - $t->paid_principal_cents)])->all(), $today->toDateString(), $days);

        return ['months' => collect($months)->map(fn ($v, $k) => ['month' => $k, 'in' => $v['in'] ?? 0, 'out' => $v['out'] ?? 0, 'forecast_in' => $v['forecast_in'] ?? 0, 'forecast_out' => $v['forecast_out'] ?? 0])->values()->all(),
            'balance_cents' => $balance, 'projection' => $proj, 'accounts_without_movements' => FinAccount::where('workshop_id', $ws)->doesntExist()];
    }

    /** Vendas por vendedor no período (balcão + pedidos) para gerar comissões. */
    public function commissions(int $ws, string $from, string $to): array
    {
        $pos = PosSale::where('workshop_id', $ws)->where('status', 'completed')->whereBetween('completed_at', [$from, $to.' 23:59:59'])->whereNotNull('seller_user_id')
            ->selectRaw('seller_user_id as u, count(*) as n, sum(total_cents) as s')->groupBy('seller_user_id')->get()->keyBy('u');
        $orders = Order::where('workshop_id', $ws)->whereNotNull('seller_user_id')->whereNotNull('paid_at')->whereNotIn('status', ['cancelled', 'refunded'])->whereBetween('paid_at', [$from, $to.' 23:59:59'])
            ->selectRaw('seller_user_id as u, count(*) as n, sum(total_cents) as s')->groupBy('seller_user_id')->get()->keyBy('u');
        $names = WorkshopMember::where('workshop_id', $ws)->with('user:id,name')->get()->mapWithKeys(fn ($x) => [$x->user_id => $x->user?->name]);

        return $pos->keys()->merge($orders->keys())->unique()->map(fn ($u) => ['user_id' => (int) $u, 'name' => $names[$u] ?? "#{$u}", 'pos_count' => (int) ($pos[$u]->n ?? 0),
            'pos_cents' => (int) ($pos[$u]->s ?? 0), 'orders_count' => (int) ($orders[$u]->n ?? 0), 'orders_cents' => (int) ($orders[$u]->s ?? 0)])->values()->all();
    }

    /** Lança as comissões como contas a pagar (percentual informado pela marcenaria; nada fixo no código). */
    public function payCommissions(WorkshopMember $m, array $d): array
    {
        $this->setup($m->workshop_id);
        $chart = ChartAccount::where('workshop_id', $m->workshop_id)->where('code', '4.05')->first();
        $sales = collect($this->commissions($m->workshop_id, $d['from'], $d['to']))->keyBy('user_id');
        $ids = [];
        foreach ($d['rows'] as $r) {
            $s = $sales[(int) $r['user_id']] ?? throw new TrackingException('no_sales', 'Vendedor sem vendas no período.', 422);
            $base = $s['pos_cents'] + $s['orders_cents'];
            $amount = intdiv($base * (int) $r['rate_bp'] + 5000, 10000);
            if ($amount <= 0) {
                continue;
            }
            $ids[] = FinancialTransaction::create(['workshop_id' => $m->workshop_id, 'kind' => 'payable', 'category' => 'outros', 'chart_account_id' => $chart?->id,
                'description' => mb_substr("Comissão {$s['name']} — ".implode('/', array_reverse(explode('-', $d['from']))).' a '.implode('/', array_reverse(explode('-', $d['to']))).' ('.($r['rate_bp'] / 100).'%)', 0, 200),
                'amount_cents' => $amount, 'due_on' => $d['due_on'], 'competence_on' => $d['to'], 'status' => 'open', 'counterparty' => $s['name'], 'created_by_user_id' => $m->user_id])->id;
        }
        $this->audit->log('marcenaria.fin_commissions', null, ['ids' => $ids], $m->user_id);

        return $ids;
    }
}
