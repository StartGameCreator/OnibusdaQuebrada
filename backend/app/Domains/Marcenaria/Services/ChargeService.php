<?php

namespace App\Domains\Marcenaria\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Engine\ChargeDecision;
use App\Domains\Marcenaria\Models\ChargeRule;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\Plan;
use App\Domains\Marcenaria\Models\Project;
use App\Domains\Marcenaria\Models\UsageEvent;
use App\Domains\Marcenaria\Models\Wallet;
use App\Domains\Marcenaria\Models\WalletEntry;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Marcenaria\Payments\PlatformCheckout;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\DB;

/**
 * Cobrança de serviços de segundo nível (ADR-070). Hoje tudo liberado: as regras nascem desligadas e sem preço,
 * e cada uso só é medido (mc_usage_events) para a decisão futura de quanto e de quem cobrar.
 * Ligada uma regra: franquia do mês (regra ou plano) → depois cobra da carteira de quem paga, ou leva para o
 * orçamento do projeto quando quem paga é o cliente. Nada de valor no código.
 */
class ChargeService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function rule(string $feature): array
    {
        $r = ChargeRule::where('feature', $feature)->first();

        return ['enabled' => (bool) $r?->enabled, 'payer' => $r?->payer ?? 'workshop', 'price_cents' => $r?->price_cents, 'free_quota_month' => $r?->free_quota_month];
    }

    private function wallet(string $type, int $id): Wallet
    {
        return Wallet::firstOrCreate(['owner_type' => $type, 'owner_id' => $id], ['balance_cents' => 0]);
    }

    /** Quem é dono do saldo e da contagem: marcenaria (payer workshop) ou pessoa (payer customer). */
    private function owner(string $feature, array $rule, ?Workshop $w, ?User $u, ?Project $p): array
    {
        if ($rule['payer'] !== 'customer') {
            return ['workshop', $w?->id];
        }

        return ['user', McCatalog::PAID_FEATURES[$feature]['trigger'] === 'workshop' ? $p?->customer_user_id : $u?->id];
    }

    /**
     * Antes de executar: decide e, se bloquear, para aqui (402).
     *
     * @return array{mode:string, amount_cents:int, payer:string, reason:string, feature:string, owner_type:string, owner_id:?int}
     */
    public function authorize(string $feature, ?Workshop $w, ?User $u, ?Project $p = null): array
    {
        if (! isset(McCatalog::PAID_FEATURES[$feature])) {
            throw new \InvalidArgumentException("Serviço desconhecido: {$feature}");
        }
        $rule = $this->rule($feature);
        [$ownerType, $ownerId] = $this->owner($feature, $rule, $w, $u, $p);
        $workshopTriggered = McCatalog::PAID_FEATURES[$feature]['trigger'] === 'workshop';
        if ($rule['payer'] === 'customer' && $workshopTriggered && ! $ownerId) {
            // projeto sem cliente vinculado: não há de quem cobrar — fica liberado e medido
            return ['mode' => 'free', 'amount_cents' => 0, 'payer' => 'customer', 'reason' => 'Projeto sem cliente vinculado', 'feature' => $feature, 'owner_type' => 'user', 'owner_id' => null];
        }
        $period = now()->format('Y-m');
        $used = $ownerId ? UsageEvent::where('feature', $feature)->where('period', $period)->where($ownerType === 'workshop' ? 'workshop_id' : 'user_id', $ownerId)
            ->where('payer', $rule['payer'])->where('status', '!=', 'cancelled')->count() : 0;
        $planQuota = null;
        if ($ownerType === 'workshop' && $w) {
            $limits = Plan::where('slug', $w->plan_slug)->value('limits');
            $limits = is_string($limits) ? json_decode($limits, true) : $limits;
            $planQuota = isset($limits["free_{$feature}"]) ? (int) $limits["free_{$feature}"] : null;
        }
        $hasProject = $rule['payer'] === 'customer' && $workshopTriggered && $p && $p->customer_user_id;
        $balance = $ownerId ? (int) (Wallet::where('owner_type', $ownerType)->where('owner_id', $ownerId)->value('balance_cents') ?? 0) : 0;
        $d = ChargeDecision::decide($rule, $used, $planQuota, (bool) $hasProject, $balance);
        if ($d['mode'] !== 'free' && ! $ownerId) {
            throw new TrackingException('login_required', 'Entre na sua conta para usar este serviço.', 401);
        }
        if ($d['mode'] === 'blocked') {
            $label = McCatalog::PAID_FEATURES[$feature]['label'];
            throw new TrackingException('payment_required', "{$label}: R$ ".number_format($d['amount_cents'] / 100, 2, ',', '.').' por uso e a carteira não tem saldo. Fale com a equipe do Marceneiros para recarregar.', 402);
        }

        return $d + ['feature' => $feature, 'owner_type' => $ownerType, 'owner_id' => $ownerId];
    }

    /** Depois de executar com sucesso: registra o uso e, se for o caso, desconta da carteira. */
    public function record(array $d, ?Workshop $w, ?User $u, ?Project $p = null): UsageEvent
    {
        return DB::transaction(function () use ($d, $w, $u, $p) {
            $e = UsageEvent::create(['feature' => $d['feature'], 'workshop_id' => $w?->id, 'user_id' => $d['owner_type'] === 'user' ? $d['owner_id'] : $u?->id,
                'project_id' => $p?->id, 'payer' => $d['payer'], 'mode' => $d['mode'], 'amount_cents' => $d['amount_cents'],
                'status' => $d['mode'] === 'order' ? 'pending' : 'done', 'period' => now()->format('Y-m')]);
            if ($d['mode'] === 'wallet' && $d['amount_cents'] > 0) {
                // saldo pode ficar negativo numa corrida entre a checagem e o débito; o extrato mostra
                $wal = Wallet::where('owner_type', $d['owner_type'])->where('owner_id', $d['owner_id'])->lockForUpdate()->first() ?? $this->wallet($d['owner_type'], (int) $d['owner_id']);
                $wal->update(['balance_cents' => $wal->balance_cents - $d['amount_cents']]);
                WalletEntry::create(['wallet_id' => $wal->id, 'delta_cents' => -$d['amount_cents'], 'balance_after_cents' => $wal->balance_cents, 'reason' => 'usage',
                    'usage_event_id' => $e->id, 'note' => McCatalog::PAID_FEATURES[$d['feature']]['label'], 'created_by_user_id' => $u?->id]);
            }

            return $e;
        });
    }

    /** Desfaz um uso (a ação falhou): cancela e devolve à carteira o que saiu dela. */
    public function cancel(UsageEvent $e, ?User $by): void
    {
        DB::transaction(function () use ($e, $by) {
            if ($e->status === 'cancelled') {
                return;
            }
            $e->update(['status' => 'cancelled']);
            if ($e->mode === 'wallet' && $e->amount_cents > 0) {
                $entry = WalletEntry::where('usage_event_id', $e->id)->where('reason', 'usage')->first();
                $wal = $entry ? Wallet::whereKey($entry->wallet_id)->lockForUpdate()->first() : null;
                if ($wal) {
                    $wal->update(['balance_cents' => $wal->balance_cents + $e->amount_cents]);
                    WalletEntry::create(['wallet_id' => $wal->id, 'delta_cents' => $e->amount_cents, 'balance_after_cents' => $wal->balance_cents, 'reason' => 'refund',
                        'usage_event_id' => $e->id, 'note' => 'Uso cancelado', 'created_by_user_id' => $by?->id]);
                }
            }
        });
    }

    /** Atalho: autoriza, executa e registra. */
    public function run(string $feature, ?Workshop $w, ?User $u, ?Project $p, callable $action): mixed
    {
        $d = $this->authorize($feature, $w, $u, $p);
        $out = $action();
        $this->record($d, $w, $u, $p);

        return $out;
    }

    // ------------------------------------------------------------------ repasse ao cliente pelo orçamento

    /** @return array{cents:int, ids:list<int>} */
    public function pendingForProject(Project $p): array
    {
        $ev = UsageEvent::where('project_id', $p->id)->where('status', 'pending')->get(['id', 'amount_cents']);

        return ['cents' => (int) $ev->sum('amount_cents'), 'ids' => $ev->pluck('id')->map(fn ($x) => (int) $x)->all()];
    }

    /** Pedido pago: as cobranças que estavam no orçamento viram faturadas. */
    public function settleOrder(Order $o): void
    {
        $ids = $o->quote?->price_snapshot['platform_fee_event_ids'] ?? [];
        if ($ids) {
            UsageEvent::whereIn('id', $ids)->where('status', 'pending')->update(['status' => 'billed', 'order_id' => $o->id]);
        }
    }

    // ------------------------------------------------------------------ carteira (recarga pela equipe)

    public function topUp(string $ownerType, int $ownerId, int $cents, string $reason, string $note, ?User $by): Wallet
    {
        if (! in_array($ownerType, ['workshop', 'user'], true) || $cents === 0) {
            throw new TrackingException('invalid', 'Lançamento inválido.', 422);
        }

        return DB::transaction(function () use ($ownerType, $ownerId, $cents, $reason, $note, $by) {
            $this->wallet($ownerType, $ownerId);
            $wal = Wallet::where('owner_type', $ownerType)->where('owner_id', $ownerId)->lockForUpdate()->first();
            $wal->update(['balance_cents' => $wal->balance_cents + $cents]);
            WalletEntry::create(['wallet_id' => $wal->id, 'delta_cents' => $cents, 'balance_after_cents' => $wal->balance_cents, 'reason' => $reason,
                'note' => mb_substr($note, 0, 300), 'created_by_user_id' => $by?->id]);
            $this->audit->log('marcenaria.wallet_'.$reason, $wal, ['delta' => $cents], $by?->id);

            return $wal;
        });
    }

    public function walletView(string $ownerType, int $ownerId): array
    {
        $w = Wallet::where('owner_type', $ownerType)->where('owner_id', $ownerId)->first();

        return ['online_topup' => app(PlatformCheckout::class)->enabled(), 'balance_cents' => (int) ($w?->balance_cents ?? 0), 'entries' => $w ? WalletEntry::where('wallet_id', $w->id)->orderByDesc('id')->limit(30)->get()
            ->map(fn ($e) => ['delta_cents' => (int) $e->delta_cents, 'balance_after_cents' => (int) $e->balance_after_cents, 'reason' => $e->reason, 'note' => $e->note,
                'at' => $e->created_at?->toIso8601String()]) : []];
    }

    // ------------------------------------------------------------------ painéis

    /** Consumo da marcenaria no mês (o que ela usou e quanto custaria pelas regras atuais). */
    public function workshopSummary(Workshop $w): array
    {
        $period = now()->format('Y-m');
        $used = UsageEvent::where('workshop_id', $w->id)->where('period', $period)->selectRaw('feature, count(*) as n, sum(amount_cents) as cents')->groupBy('feature')->get()->keyBy('feature');
        $rules = ChargeRule::all()->keyBy('feature');

        return ['period' => $period, 'wallet' => $this->walletView('workshop', $w->id),
            'features' => collect(McCatalog::PAID_FEATURES)->filter(fn ($f) => $f['trigger'] === 'workshop')->map(fn ($f, $k) => ['feature' => $k, 'label' => $f['label'],
                'charging' => (bool) ($rules[$k]->enabled ?? false) && ($rules[$k]->price_cents ?? 0) > 0, 'payer' => $rules[$k]->payer ?? 'workshop',
                'price_cents' => ($rules[$k]->enabled ?? false) ? $rules[$k]->price_cents : null, 'free_quota_month' => ($rules[$k]->enabled ?? false) ? $rules[$k]->free_quota_month : null,
                'used' => (int) ($used[$k]->n ?? 0), 'charged_cents' => (int) ($used[$k]->cents ?? 0)])->values()];
    }

    /** Superadmin: regras + uso dos últimos 30 dias, para decidir preço e pagador com números. */
    public function adminOverview(): array
    {
        $since = now()->subDays(30);
        $stats = UsageEvent::where('created_at', '>=', $since)->selectRaw('feature, count(*) as uses, count(distinct workshop_id) as workshops, count(distinct user_id) as users, sum(amount_cents) as cents')
            ->groupBy('feature')->get()->keyBy('feature');
        $rules = ChargeRule::all()->keyBy('feature');

        return ['features' => collect(McCatalog::PAID_FEATURES)->map(fn ($f, $k) => ['feature' => $k, 'label' => $f['label'], 'trigger' => $f['trigger'], 'payers' => $f['payers'],
            'enabled' => (bool) ($rules[$k]->enabled ?? false), 'payer' => $rules[$k]->payer ?? $f['payers'][0], 'price_cents' => $rules[$k]->price_cents ?? null,
            'free_quota_month' => $rules[$k]->free_quota_month ?? null, 'notes' => $rules[$k]->notes ?? null, 'updated_at' => $rules[$k]?->updated_at?->toIso8601String(),
            'last30' => ['uses' => (int) ($stats[$k]->uses ?? 0), 'workshops' => (int) ($stats[$k]->workshops ?? 0), 'users' => (int) ($stats[$k]->users ?? 0), 'charged_cents' => (int) ($stats[$k]->cents ?? 0)]])->values(),
            'wallets' => Wallet::where('balance_cents', '!=', 0)->orderByDesc('balance_cents')->limit(100)->get()->map(fn ($w) => ['owner_type' => $w->owner_type, 'owner_id' => $w->owner_id,
                'name' => $w->owner_type === 'workshop' ? Workshop::whereKey($w->owner_id)->value('trade_name') : User::whereKey($w->owner_id)->value('name'), 'balance_cents' => (int) $w->balance_cents]),
            'pending_order_cents' => (int) UsageEvent::where('status', 'pending')->sum('amount_cents')];
    }

    public function saveRule(string $feature, array $d, User $by): ChargeRule
    {
        $meta = McCatalog::PAID_FEATURES[$feature] ?? throw new TrackingException('not_found', 'Serviço desconhecido.', 404);
        if (isset($d['payer']) && ! in_array($d['payer'], $meta['payers'], true)) {
            throw new TrackingException('payer_invalid', 'Quem paga não se aplica a este serviço.', 422);
        }
        if (! empty($d['enabled']) && empty($d['price_cents'])) {
            throw new TrackingException('price_required', 'Defina o preço antes de ligar a cobrança.', 422);
        }
        $r = ChargeRule::updateOrCreate(['feature' => $feature], $d + ['updated_by_user_id' => $by->id]);
        $this->audit->log('marcenaria.charge_rule_saved', $r, $d, $by->id);

        return $r;
    }
}
