<?php

namespace App\Domains\Delivery\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Delivery\Models\Category;
use App\Domains\Delivery\Models\CommissionRule;
use App\Domains\Delivery\Models\LedgerEntry;
use App\Domains\Delivery\Models\Plan;
use App\Domains\Delivery\Models\Store;
use App\Domains\Delivery\Models\Subscription;
use App\Domains\Delivery\Support\DlCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Comissão, planos, serviços e acerto. Sem regra cadastrada nada é cobrado; o acerto é registro, não cobrança automática. */
class CommercialService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function saveRule(array $d, ?int $id, int $by): CommissionRule
    {
        $scopeId = $d['scope'] === 'global' ? null : (int) ($d['scope_id'] ?? 0);
        $ok = match ($d['scope']) {
            'global' => true, 'store' => Store::whereKey($scopeId)->exists(), 'plan' => Plan::whereKey($scopeId)->exists(), 'category' => Category::whereKey($scopeId)->exists(),
        };
        if (! $ok) {
            throw new TrackingException('invalid_scope', 'Escolha para quem a regra vale.', 422);
        }
        $r = $id ? CommissionRule::findOrFail($id) : new CommissionRule;
        $r->fill(['scope' => $d['scope'], 'scope_id' => $scopeId, 'name' => DlCatalog::clean($d['name'], 100) ?? 'Regra', 'percent_bp' => (int) ($d['percent_bp'] ?? 0), 'fixed_cents' => (int) ($d['fixed_cents'] ?? 0), 'promo' => (bool) ($d['promo'] ?? false), 'starts_at' => $d['starts_at'] ?? null, 'ends_at' => $d['ends_at'] ?? null, 'active' => (bool) ($d['active'] ?? true)])->save();
        $this->audit->log('delivery.commission_saved', $r, $r->only(['scope', 'scope_id', 'percent_bp', 'fixed_cents', 'promo', 'active']), $by);

        return $r;
    }

    /** Contrata um plano: um lançamento no acerto com o preço do dia. A equipe recebe por fora e marca como quitado. */
    public function subscribe(Store $s, Plan $p, int $months, ?string $note, int $by): Subscription
    {
        return DB::transaction(function () use ($s, $p, $months, $note, $by) {
            $last = Subscription::where('store_id', $s->id)->where('ends_on', '>=', today())->max('ends_on');
            $from = $last ? Carbon::parse($last)->addDay() : today();
            $x = Subscription::create(['store_id' => $s->id, 'plan_id' => $p->id, 'monthly_cents' => $p->monthly_cents, 'starts_on' => $from, 'ends_on' => $from->copy()->addMonthsNoOverflow($months)->subDay(), 'note' => DlCatalog::clean($note, 200), 'created_by' => $by]);
            $s->update(['plan_id' => $p->id]);
            $p->monthly_cents * $months > 0 && LedgerEntry::create(['store_id' => $s->id, 'kind' => 'plan', 'amount_cents' => $p->monthly_cents * $months, 'status' => 'open', 'note' => "{$p->name}, {$months} ".($months === 1 ? 'mês' : 'meses')]);
            $this->audit->log('delivery.plan_assigned', $s, ['plan' => $p->id, 'months' => $months, 'monthly_cents' => $p->monthly_cents], $by);

            return $x;
        });
    }

    public function endPlans(): void
    {
        foreach (Store::whereNotNull('plan_id')->whereNotIn('id', Subscription::where('ends_on', '>=', today())->select('store_id'))->get() as $s) {
            $s->update(['plan_id' => null]);
        }
    }

    /** Serviço extra (cadastro, fotos, impulsionamento) ou correção: sempre lançamento novo, com motivo. */
    public function addEntry(Store $s, int $cents, string $note, int $by): LedgerEntry
    {
        if ($cents === 0) {
            throw new TrackingException('invalid_value', 'Informe o valor.', 422);
        }
        $e = LedgerEntry::create(['store_id' => $s->id, 'kind' => 'service', 'amount_cents' => $cents, 'status' => 'open', 'note' => DlCatalog::clean($note, 200)]);
        $this->audit->log('delivery.ledger_added', $e, ['store' => $s->id, 'cents' => $cents, 'note' => $note], $by);

        return $e;
    }

    /** Marca como acertado tudo o que está em aberto até agora. Devolve o saldo quitado. */
    public function settle(Store $s, int $by): int
    {
        return DB::transaction(function () use ($s, $by) {
            $rows = LedgerEntry::where('store_id', $s->id)->where('status', 'open')->lockForUpdate()->get();
            $sum = (int) $rows->sum('amount_cents');
            LedgerEntry::whereIn('id', $rows->pluck('id'))->update(['status' => 'settled', 'settled_at' => now(), 'settled_by' => $by]);
            $this->audit->log('delivery.ledger_settled', $s, ['cents' => $sum, 'entries' => $rows->count()], $by);

            return $sum;
        });
    }

    /** @return array{open_cents:int, rows:list<array>} */
    public static function balance(int $storeId, int $limit = 100): array
    {
        return ['open_cents' => (int) LedgerEntry::where('store_id', $storeId)->where('status', 'open')->sum('amount_cents'),
            'rows' => LedgerEntry::with('order:id,code')->where('store_id', $storeId)->orderByDesc('id')->limit($limit)->get()->map(fn ($e) => ['id' => $e->id, 'kind' => $e->kind, 'amount_cents' => $e->amount_cents, 'status' => $e->status, 'note' => $e->note, 'order' => $e->order?->code, 'at' => DlView::iso($e->created_at)])->all()];
    }
}
