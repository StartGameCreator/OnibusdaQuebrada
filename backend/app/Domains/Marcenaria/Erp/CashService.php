<?php

namespace App\Domains\Marcenaria\Erp;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Marcenaria\Engine\CashCount;
use App\Domains\Marcenaria\Engine\EngineError;
use App\Domains\Marcenaria\Models\Branch;
use App\Domains\Marcenaria\Models\CashMovement;
use App\Domains\Marcenaria\Models\CashRegister;
use App\Domains\Marcenaria\Models\CashSession;
use App\Domains\Marcenaria\Models\PosSale;
use App\Domains\Marcenaria\Models\Warehouse;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Caixa (ADR-074, seção 10): vários caixas por filial, um turno aberto por caixa, movimentos imutáveis com operador,
 * hora, origem e justificativa; fechamento com contagem por cédula e diferença justificada.
 */
class CashService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function registers(int $workshopId): array
    {
        $open = CashSession::where('workshop_id', $workshopId)->where('status', 'open')->get()->keyBy('register_id');
        $names = \App\Domains\Identity\Models\User::whereIn('id', $open->pluck('opened_by')->filter())->pluck('name', 'id');

        return CashRegister::where('workshop_id', $workshopId)->orderBy('name')->get()->map(fn ($r) => [
            'id' => $r->id, 'name' => $r->name, 'code' => $r->code, 'branch_id' => $r->branch_id, 'warehouse_id' => $r->warehouse_id, 'active' => $r->active, 'mp_terminal_id' => $r->mp_terminal_id,
            'session' => ($s = $open[$r->id] ?? null) ? ['id' => $s->id, 'opened_at' => $s->opened_at->toIso8601String(), 'opened_by' => $names[$s->opened_by] ?? null, 'opened_by_id' => $s->opened_by] : null,
        ])->all();
    }

    public function saveRegister(int $workshopId, array $d, ?int $id, callable $requireModule): CashRegister
    {
        foreach (['branch_id' => Branch::class, 'warehouse_id' => Warehouse::class] as $k => $cls) {
            if (! empty($d[$k]) && ! $cls::where('workshop_id', $workshopId)->whereKey($d[$k])->exists()) {
                throw new TrackingException('not_found', $k === 'branch_id' ? 'Filial não encontrada.' : 'Depósito não encontrado.', 404);
            }
        }
        if (! $id && CashRegister::where('workshop_id', $workshopId)->count() >= 1) {
            $requireModule('multi_cash');
        }
        if (CashRegister::where('workshop_id', $workshopId)->where('code', $d['code'])->when($id, fn ($q) => $q->whereKeyNot($id))->exists()) {
            throw new TrackingException('code_taken', 'Já existe um caixa com este código.', 422);
        }
        $r = $id ? CashRegister::where('workshop_id', $workshopId)->findOrFail($id) : new CashRegister(['workshop_id' => $workshopId, 'active' => true]);
        if ($id && array_key_exists('active', $d) && ! $d['active'] && CashSession::where('register_id', $r->id)->where('status', 'open')->exists()) {
            throw new TrackingException('register_open', 'Feche o caixa antes de desativar.', 422);
        }
        $r->fill($d)->save();

        return $r;
    }

    /** Caixa padrão criado no primeiro uso do PDV (Caixa 1 na matriz, baixando do depósito principal). */
    public function ensureDefaultRegister(int $workshopId): void
    {
        if (! CashRegister::where('workshop_id', $workshopId)->exists()) {
            $def = ErpSetup::defaults($workshopId);
            CashRegister::create(['workshop_id' => $workshopId, 'branch_id' => $def['branch']->id, 'warehouse_id' => $def['warehouse']->id, 'name' => 'Caixa 1', 'code' => 'CX1', 'active' => true]);
        }
    }

    public function open(int $workshopId, int $registerId, int $openingCents, int $userId): CashSession
    {
        $r = CashRegister::where('workshop_id', $workshopId)->where('active', true)->findOrFail($registerId);
        try {
            return DB::transaction(function () use ($r, $openingCents, $userId) {
                if (CashSession::where('register_id', $r->id)->where('status', 'open')->lockForUpdate()->exists()) {
                    throw new TrackingException('already_open', 'Este caixa já está aberto.', 422);
                }
                $s = CashSession::create(['workshop_id' => $r->workshop_id, 'register_id' => $r->id, 'opened_by' => $userId, 'opened_at' => now(), 'opening_cents' => $openingCents, 'status' => 'open']);
                CashMovement::create(['workshop_id' => $r->workshop_id, 'session_id' => $s->id, 'kind' => 'opening', 'method' => 'cash', 'amount_cents' => $openingCents, 'user_id' => $userId, 'note' => 'Saldo inicial']);
                $this->audit->log('marcenaria.cash_opened', $s, ['register' => $r->code, 'opening_cents' => $openingCents], $userId);

                return $s;
            });
        } catch (QueryException) { // índice parcial: outro operador abriu no mesmo instante
            throw new TrackingException('already_open', 'Este caixa já está aberto.', 422);
        }
    }

    public function openSession(int $workshopId, int $sessionId, bool $lock = false): CashSession
    {
        $q = CashSession::where('workshop_id', $workshopId)->where('status', 'open')->whereKey($sessionId);

        return ($lock ? $q->lockForUpdate() : $q)->first() ?? throw new TrackingException('session_closed', 'Este caixa não está aberto.', 422);
    }

    /** Suprimento (entra), sangria (sai) ou transferência para outro caixa aberto. Sangria e transferência exigem justificativa. */
    public function movement(int $workshopId, int $sessionId, string $kind, int $amount, ?string $note, int $userId, ?int $toSessionId = null): array
    {
        if ($amount <= 0) {
            throw new TrackingException('invalid_amount', 'Informe um valor maior que zero.', 422);
        }
        if (in_array($kind, ['withdrawal', 'transfer'], true) && trim((string) $note) === '') {
            throw new TrackingException('justification_required', 'Informe o motivo.', 422);
        }

        return DB::transaction(function () use ($workshopId, $sessionId, $kind, $amount, $note, $userId, $toSessionId) {
            $s = $this->openSession($workshopId, $sessionId, true);
            if (in_array($kind, ['withdrawal', 'transfer'], true)) {
                $cash = CashCount::expected(CashMovement::where('session_id', $s->id)->get(['method', 'amount_cents'])->toArray());
                if ($amount > $cash) {
                    throw new TrackingException('insufficient_cash', 'Não há esse valor em dinheiro no caixa.', 422);
                }
            }
            $base = ['workshop_id' => $workshopId, 'method' => 'cash', 'user_id' => $userId, 'note' => $note ? mb_substr($note, 0, 300) : null];
            if ($kind === 'transfer') {
                $to = $toSessionId && $toSessionId !== $s->id ? $this->openSession($workshopId, $toSessionId, true) : throw new TrackingException('invalid_target', 'Escolha outro caixa aberto.', 422);
                $out = CashMovement::create($base + ['session_id' => $s->id, 'kind' => 'transfer_out', 'amount_cents' => -$amount, 'related_session_id' => $to->id]);
                CashMovement::create($base + ['session_id' => $to->id, 'kind' => 'transfer_in', 'amount_cents' => $amount, 'related_session_id' => $s->id]);
            } else {
                $out = CashMovement::create($base + ['session_id' => $s->id, 'kind' => $kind, 'amount_cents' => $kind === 'withdrawal' ? -$amount : $amount]);
            }
            $this->audit->log('marcenaria.cash_'.$kind, $s, ['amount_cents' => $amount, 'note' => $note], $userId);

            return ['id' => $out->id];
        });
    }

    /** Resumo do turno: dinheiro esperado na gaveta, totais por forma e por tipo, vendas e cancelamentos. */
    public function summary(CashSession $s): array
    {
        $mov = CashMovement::where('session_id', $s->id)->orderBy('id')->get();
        $sales = PosSale::where('session_id', $s->id);
        $byKind = [];
        foreach ($mov as $m) {
            $byKind[$m->kind] = ($byKind[$m->kind] ?? 0) + (int) $m->amount_cents;
        }

        return ['expected_cash_cents' => CashCount::expected($mov->toArray()), 'by_method' => CashCount::byMethod($mov->where('kind', '!=', 'opening')->toArray()), 'by_kind' => $byKind,
            'sales_count' => (clone $sales)->where('status', 'completed')->count(), 'sales_cents' => (int) (clone $sales)->where('status', 'completed')->sum('total_cents'),
            'cancelled_count' => (clone $sales)->where('status', 'cancelled')->count(), 'receivable_cents' => (int) (clone $sales)->where('status', 'completed')->sum('receivable_cents')];
    }

    public function sessionArray(CashSession $s, bool $withMovements): array
    {
        $users = \App\Domains\Identity\Models\User::whereIn('id', array_filter([$s->opened_by, $s->closed_by]))->pluck('name', 'id');
        $out = ['id' => $s->id, 'register_id' => $s->register_id, 'register' => $s->register?->name, 'status' => $s->status, 'opened_at' => $s->opened_at->toIso8601String(),
            'opened_by' => $users[$s->opened_by] ?? null, 'opening_cents' => (int) $s->opening_cents, 'closed_at' => $s->closed_at?->toIso8601String(), 'closed_by' => $users[$s->closed_by] ?? null,
            'expected_cents' => $s->expected_cents, 'counted_cents' => $s->counted_cents, 'difference_cents' => $s->difference_cents, 'justification' => $s->justification,
            'count_detail' => $s->count_detail, 'summary' => $s->status === 'open' ? $this->summary($s) : $s->summary];
        if ($withMovements) {
            $mov = CashMovement::where('session_id', $s->id)->orderBy('id')->get();
            $names = \App\Domains\Identity\Models\User::whereIn('id', $mov->pluck('user_id')->filter()->unique())->pluck('name', 'id');
            $codes = PosSale::whereIn('id', $mov->pluck('sale_id')->filter()->unique())->pluck('code', 'id');
            $out['movements'] = $mov->map(fn ($m) => ['id' => $m->id, 'kind' => $m->kind, 'kind_label' => McCatalog::CASH_MOVEMENT_KINDS[$m->kind] ?? $m->kind, 'method' => $m->method,
                'amount_cents' => (int) $m->amount_cents, 'user' => $names[$m->user_id] ?? null, 'sale' => $codes[$m->sale_id] ?? null, 'note' => $m->note, 'at' => $m->created_at?->toIso8601String()])->all();
        }

        return $out;
    }

    /** Fechamento: contagem por cédula/moeda; diferença exige justificativa; o resumo fica congelado no turno. */
    public function close(int $workshopId, int $sessionId, array $counts, ?string $justification, int $userId): CashSession
    {
        return DB::transaction(function () use ($workshopId, $sessionId, $counts, $justification, $userId) {
            $s = $this->openSession($workshopId, $sessionId, true);
            if (PosSale::where('session_id', $s->id)->where('status', 'suspended')->exists()) {
                // venda suspensa não prende o caixa: ela fica sem turno e é retomada no próximo
                PosSale::where('session_id', $s->id)->where('status', 'suspended')->update(['session_id' => null]);
            }
            try {
                $counted = CashCount::total($counts);
            } catch (EngineError $e) {
                throw new TrackingException($e->key, $e->getMessage(), 422);
            }
            $sum = $this->summary($s);
            $res = CashCount::close($sum['expected_cash_cents'], $counted);
            if ($res['difference_cents'] !== 0 && mb_strlen(trim((string) $justification)) < 5) {
                throw new TrackingException('justification_required', 'Há diferença de '.number_format(abs($res['difference_cents']) / 100, 2, ',', '.').' ('.($res['status'] === 'over' ? 'sobra' : 'falta').'). Explique o motivo.', 422);
            }
            $s->update(['status' => 'closed', 'closed_by' => $userId, 'closed_at' => now(), 'expected_cents' => $res['expected_cents'], 'counted_cents' => $counted,
                'difference_cents' => $res['difference_cents'], 'count_detail' => array_filter($counts, fn ($n) => (int) $n > 0), 'summary' => $sum, 'justification' => $justification ? mb_substr($justification, 0, 500) : null]);
            $this->audit->log('marcenaria.cash_closed', $s, ['difference_cents' => $res['difference_cents']], $userId);

            return $s;
        });
    }

    /** Relatório por operador e por caixa no período (turnos fechados e abertos). */
    public function report(int $workshopId, string $from, string $to): array
    {
        $sales = PosSale::where('workshop_id', $workshopId)->whereIn('status', ['completed', 'cancelled'])->whereBetween('completed_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->get(['id', 'status', 'operator_user_id', 'seller_user_id', 'register_id', 'total_cents', 'discount_cents']);
        $users = \App\Domains\Identity\Models\User::whereIn('id', $sales->pluck('operator_user_id')->merge($sales->pluck('seller_user_id'))->filter()->unique())->pluck('name', 'id');
        $regs = CashRegister::where('workshop_id', $workshopId)->pluck('name', 'id');
        $group = fn (string $key, $names) => $sales->groupBy($key)->map(fn ($g, $k) => ['id' => $k ?: null, 'name' => $names[$k] ?? '—',
            'sales' => $g->where('status', 'completed')->count(), 'total_cents' => (int) $g->where('status', 'completed')->sum('total_cents'),
            'discount_cents' => (int) $g->where('status', 'completed')->sum('discount_cents'), 'cancelled' => $g->where('status', 'cancelled')->count()])->sortByDesc('total_cents')->values()->all();
        $sessions = CashSession::where('workshop_id', $workshopId)->whereBetween('opened_at', [$from.' 00:00:00', $to.' 23:59:59'])->get();
        $members = WorkshopMember::where('workshop_id', $workshopId)->pluck('user_id');

        return ['by_operator' => $group('operator_user_id', $users), 'by_seller' => $group('seller_user_id', $users), 'by_register' => $group('register_id', $regs),
            'sessions' => $sessions->count(), 'differences_cents' => (int) $sessions->sum('difference_cents'), 'sessions_with_difference' => $sessions->where('difference_cents', '!=', 0)->whereNotNull('difference_cents')->count(),
            'members' => $members->count()];
    }
}
