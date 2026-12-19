<?php

namespace App\Domains\Marcenaria\Erp;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Marcenaria\Engine\EngineError;
use App\Domains\Marcenaria\Engine\Finance;
use App\Domains\Marcenaria\Engine\StatementParser;
use App\Domains\Marcenaria\Models\BankStatement;
use App\Domains\Marcenaria\Models\BankStatementLine;
use App\Domains\Marcenaria\Models\ChartAccount;
use App\Domains\Marcenaria\Models\FinAccount;
use App\Domains\Marcenaria\Models\FinancialTransaction;
use App\Domains\Marcenaria\Models\FinMovement;
use App\Domains\Marcenaria\Models\Payment;
use App\Domains\Marcenaria\Models\PosCharge;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Conciliação bancária (ADR-078): importa OFX, CSV ou o relatório de dinheiro liberado do Mercado Pago, sem duplicar linhas
 * (`fitid` único por conta), sugere títulos (valor exato, data próxima, texto; no Mercado Pago, pelo SOURCE_ID do pagamento) e,
 * ao conciliar, baixa o título com movimento na conta — ou cria o lançamento, registra transferência, ou ignora a linha.
 */
class ReconciliationService
{
    public function __construct(private readonly AuditLogger $audit, private readonly FinanceService $finance) {}

    public function import(WorkshopMember $m, int $accountId, string $source, UploadedFile $file, ?array $map): array
    {
        $acc = FinAccount::where('workshop_id', $m->workshop_id)->findOrFail($accountId);
        $text = (string) file_get_contents($file->getRealPath());
        if (! mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'ISO-8859-1'); // OFX de banco brasileiro costuma vir em Latin-1
        }
        try {
            $lines = match ($source) {
                'ofx' => StatementParser::ofx($text), 'mercadopago' => StatementParser::mercadoPago($text), default => StatementParser::csv($text, $map ?? [])
            };
        } catch (EngineError $e) {
            throw new TrackingException($e->key, $e->getMessage(), 422);
        }

        return DB::transaction(function () use ($m, $acc, $source, $file, $lines) {
            $have = BankStatementLine::where('account_id', $acc->id)->whereIn('fitid', array_column($lines, 'fitid'))->pluck('fitid')->flip();
            $dates = array_column($lines, 'posted_on');
            $st = BankStatement::create(['workshop_id' => $m->workshop_id, 'account_id' => $acc->id, 'source' => $source, 'filename' => mb_substr($file->getClientOriginalName(), 0, 160),
                'from_on' => min($dates), 'to_on' => max($dates), 'user_id' => $m->user_id, 'created_at' => now()]);
            $n = $dup = 0;
            foreach ($lines as $l) {
                if (isset($have[$l['fitid']])) {
                    $dup++;

                    continue;
                }
                $have[$l['fitid']] = true;
                BankStatementLine::create($l + ['statement_id' => $st->id, 'account_id' => $acc->id]);
                $n++;
            }
            $st->update(['lines' => $n, 'duplicates' => $dup]);
            $this->audit->log('marcenaria.statement_imported', $st, ['lines' => $n, 'duplicates' => $dup], $m->user_id);

            return ['statement_id' => $st->id, 'lines' => $n, 'duplicates' => $dup];
        });
    }

    /** Título ligado a um pagamento do Mercado Pago pelo SOURCE_ID (pedido do marketplace ou cobrança do PDV). */
    private function byReference(int $ws, ?string $ref): ?FinancialTransaction
    {
        if (! $ref) {
            return null;
        }
        if ($p = Payment::where('workshop_id', $ws)->where('provider_payment_id', $ref)->first()) {
            return FinancialTransaction::where('payment_id', $p->id)->where('kind', 'receivable')->first();
        }
        if (($c = PosCharge::where('workshop_id', $ws)->where('mp_payment_id', $ref)->first()) && $c->sale_id) {
            return FinancialTransaction::where('pos_sale_id', $c->sale_id)->where('kind', 'receivable')->where('amount_cents', $c->amount_cents)->first();
        }

        return null;
    }

    public function lines(WorkshopMember $m, int $accountId, string $status): array
    {
        $acc = FinAccount::where('workshop_id', $m->workshop_id)->findOrFail($accountId);
        $lines = BankStatementLine::where('account_id', $acc->id)->where('status', $status)->orderBy('posted_on')->orderBy('id')->limit(400)->get();
        $withMov = FinMovement::where('workshop_id', $m->workshop_id)->whereNotNull('transaction_id')->select('transaction_id');
        $cand = FinancialTransaction::where('workshop_id', $m->workshop_id)->where(fn ($q) => $q->whereIn('status', ['open', 'partial'])
            ->orWhere(fn ($w) => $w->where('status', 'paid')->whereNotIn('id', $withMov)->where('paid_on', '>=', now()->subDays(120))))->get();
        $pool = $cand->map(fn ($t) => ['id' => $t->id, 'cents' => ($t->kind === 'receivable' ? 1 : -1) * (int) ($t->status === 'paid' ? $t->amount_cents : $t->amount_cents - $t->paid_principal_cents),
            'date' => ($t->status === 'paid' ? $t->paid_on : $t->due_on)->toDateString(), 'text' => trim($t->description.' '.$t->counterparty)])->all();
        $byId = $cand->keyBy('id');

        return $lines->map(function ($l) use ($m, $pool, $byId) {
            $sug = [];
            if ($l->status === 'unmatched') {
                if ($ref = $this->byReference($m->workshop_id, $l->reference)) {
                    $sug[] = ['id' => $ref->id, 'score' => 200, 'days' => 0];
                }
                $sug = array_merge($sug, array_slice(Finance::match((int) $l->amount_cents, $l->posted_on->toDateString(), $l->description, $pool), 0, 3));
            }
            $seen = [];

            return ['id' => $l->id, 'posted_on' => $l->posted_on->toDateString(), 'amount_cents' => (int) $l->amount_cents, 'fee_cents' => (int) $l->fee_cents, 'description' => $l->description,
                'reference' => $l->reference, 'status' => $l->status, 'transaction_id' => $l->transaction_id, 'is_payout' => str_contains(strtolower($l->description), 'payout'),
                'suggestions' => array_values(array_filter(array_map(function ($s) use ($byId, &$seen, $m) {
                    if (isset($seen[$s['id']])) {
                        return null;
                    }
                    $seen[$s['id']] = true;
                    $t = $byId[$s['id']] ?? FinancialTransaction::where('workshop_id', $m->workshop_id)->find($s['id']);

                    return $t ? ['id' => $t->id, 'description' => $t->description, 'counterparty' => $t->counterparty, 'amount_cents' => (int) $t->amount_cents, 'kind' => $t->kind,
                        'due_on' => $t->due_on->toDateString(), 'status' => $t->status, 'by_reference' => $s['score'] >= 200] : null;
                }, $sug)))];
        })->all();
    }

    /** match (com título) | create (novo lançamento já liquidado) | transfer (para outra conta) | ignore | restore. */
    public function reconcile(WorkshopMember $m, int $lineId, array $d): array
    {
        return DB::transaction(function () use ($m, $lineId, $d) {
            $l = BankStatementLine::whereIn('account_id', FinAccount::where('workshop_id', $m->workshop_id)->select('id'))->lockForUpdate()->findOrFail($lineId);
            if ($d['action'] === 'restore') {
                if ($l->status !== 'ignored') {
                    throw new TrackingException('not_ignored', 'Só linha ignorada volta para conciliar.', 409);
                }
                $l->update(['status' => 'unmatched']);

                return ['status' => 'unmatched'];
            }
            if ($l->status !== 'unmatched') {
                throw new TrackingException('line_done', 'Linha já conciliada ou ignorada.', 409);
            }
            $abs = abs((int) $l->amount_cents);
            $dir = $l->amount_cents >= 0 ? 'in' : 'out';
            $base = ['workshop_id' => $m->workshop_id, 'account_id' => $l->account_id, 'direction' => $dir, 'amount_cents' => $abs, 'on' => $l->posted_on, 'user_id' => $m->user_id, 'created_at' => now()];
            $mv = null;
            $tx = null;
            switch ($d['action']) {
                case 'ignore':
                    $l->update(['status' => 'ignored']);
                    $this->audit->log('marcenaria.statement_line_ignored', $l, [], $m->user_id);

                    return ['status' => 'ignored'];
                case 'transfer':
                    $to = FinAccount::where('workshop_id', $m->workshop_id)->where('id', '!=', $l->account_id)->findOrFail($d['to_account_id']);
                    $mv = FinMovement::create($base + ['description' => mb_substr('Transferência — '.$l->description, 0, 200)]);
                    $mv->update(['transfer_group' => $mv->id]);
                    FinMovement::create(array_merge($base, ['account_id' => $to->id, 'direction' => $dir === 'in' ? 'out' : 'in', 'transfer_group' => $mv->id, 'description' => mb_substr('Transferência — '.$l->description, 0, 200)]));
                    break;
                case 'create':
                    $chart = ChartAccount::where('workshop_id', $m->workshop_id)->findOrFail($d['chart_account_id']);
                    $tx = FinancialTransaction::create(['workshop_id' => $m->workshop_id, 'kind' => $dir === 'in' ? 'receivable' : 'payable', 'category' => $chart->legacy_category ?? 'outros',
                        'chart_account_id' => $chart->id, 'cost_center_id' => $d['cost_center_id'] ?? null, 'description' => mb_substr($d['description'] ?? $l->description, 0, 200), 'amount_cents' => $abs,
                        'due_on' => $l->posted_on, 'paid_on' => $l->posted_on, 'status' => 'paid', 'paid_principal_cents' => $abs, 'account_id' => $l->account_id, 'created_by_user_id' => $m->user_id]);
                    $mv = FinMovement::create($base + ['transaction_id' => $tx->id, 'principal_cents' => $abs, 'description' => mb_substr($tx->description, 0, 200)]);
                    break;
                case 'match':
                    $tx = FinancialTransaction::where('workshop_id', $m->workshop_id)->lockForUpdate()->findOrFail($d['transaction_id']);
                    if (($tx->kind === 'receivable') !== ($dir === 'in')) {
                        throw new TrackingException('wrong_side', 'Entrada no extrato só concilia com conta a receber (e saída com conta a pagar).', 422);
                    }
                    $fee = (int) $l->fee_cents;
                    $open = $tx->status === 'paid' ? (FinMovement::where('transaction_id', $tx->id)->exists() ? 0 : (int) $tx->amount_cents) : (int) ($tx->amount_cents - $tx->paid_principal_cents);
                    if ($open <= 0 || ! in_array($tx->status, ['open', 'partial', 'paid'], true)) {
                        throw new TrackingException('nothing_open', 'Este título já está conciliado ou encerrado.', 409);
                    }
                    // líquido do Mercado Pago: valor + tarifa fecha o título; a tarifa vira despesa (se ainda não houver)
                    $principal = ($fee > 0 && $abs + $fee === $open) ? $open : $abs;
                    if ($principal > $open) {
                        throw new TrackingException('over_settlement', 'O valor da linha passa do saldo do título.', 422);
                    }
                    if ($tx->status === 'paid' && $principal !== $open) {
                        throw new TrackingException('amount_mismatch', 'Título já liquidado: o valor da linha precisa bater com ele.', 422);
                    }
                    $mv = FinMovement::create($base + ['transaction_id' => $tx->id, 'principal_cents' => $principal, 'description' => mb_substr('Conciliado — '.$tx->description, 0, 200)]);
                    if ($tx->status !== 'paid') {
                        $paid = (int) $tx->paid_principal_cents + $principal;
                        $tx->update(['paid_principal_cents' => $paid, 'status' => $paid >= $tx->amount_cents ? 'paid' : 'partial', 'paid_on' => $paid >= $tx->amount_cents ? $l->posted_on : $tx->paid_on, 'account_id' => $tx->account_id ?? $l->account_id]);
                    } else {
                        $tx->update(['paid_principal_cents' => $principal, 'account_id' => $tx->account_id ?? $l->account_id]);
                    }
                    if ($principal !== $abs && $fee > 0 && ! ($tx->payment_id && FinancialTransaction::where('payment_id', $tx->payment_id)->where('category', 'tarifas')->exists())) {
                        $chart = ChartAccount::where('workshop_id', $m->workshop_id)->where('legacy_category', 'tarifas')->first();
                        FinancialTransaction::create(['workshop_id' => $m->workshop_id, 'kind' => 'payable', 'category' => 'tarifas', 'chart_account_id' => $chart?->id, 'description' => mb_substr('Tarifa Mercado Pago — '.$tx->description, 0, 200),
                            'amount_cents' => $fee, 'due_on' => $l->posted_on, 'paid_on' => $l->posted_on, 'status' => 'paid', 'counterparty' => 'Mercado Pago', 'order_id' => $tx->order_id,
                            'pos_sale_id' => $tx->pos_sale_id, 'created_by_user_id' => $m->user_id]); // já descontada do líquido: sem movimento próprio
                    }
                    break;
                default:
                    throw new TrackingException('bad_action', 'Ação inválida.', 422);
            }
            $l->update(['status' => 'matched', 'movement_id' => $mv?->id, 'transaction_id' => $tx?->id]);
            $this->audit->log('marcenaria.statement_line_matched', $l, ['action' => $d['action'], 'transaction' => $tx?->id], $m->user_id);

            return ['status' => 'matched', 'transaction_id' => $tx?->id];
        });
    }

    public function statements(WorkshopMember $m, int $accountId): array
    {
        return BankStatement::where('workshop_id', $m->workshop_id)->where('account_id', $accountId)->orderByDesc('id')->limit(50)->get()
            ->map(fn ($s) => ['id' => $s->id, 'source' => $s->source, 'filename' => $s->filename, 'from_on' => $s->from_on?->toDateString(), 'to_on' => $s->to_on?->toDateString(),
                'lines' => $s->lines, 'duplicates' => $s->duplicates, 'created_at' => $s->created_at?->toIso8601String(),
                'pending' => BankStatementLine::where('statement_id', $s->id)->where('status', 'unmatched')->count()])->all();
    }
}
