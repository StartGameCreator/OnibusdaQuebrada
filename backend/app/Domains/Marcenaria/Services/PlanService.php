<?php

namespace App\Domains\Marcenaria\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Models\FinancialTransaction;
use App\Domains\Marcenaria\Models\Plan;
use App\Domains\Marcenaria\Models\Subscription;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\DB;

/**
 * Planos pagos da marcenaria (ADR-068). Mesmo padrão do Profissionais: sem cobrança online por enquanto —
 * a marcenaria pede o plano, a equipe ativa depois de receber (fica registrado), e o plano vence sozinho.
 * Preço e período vêm de mc_plans (cadastro do superadmin).
 */
class PlanService
{
    public function __construct(private readonly AuditLogger $audit, private readonly McNotifier $notify, private readonly WorkshopAccess $access) {}

    public function freeSlug(): string
    {
        return Plan::where('price_cents', 0)->where('active', true)->orderBy('position')->value('slug') ?? 'gratis';
    }

    public function summary(Workshop $w): array
    {
        $plan = Plan::where('slug', $w->plan_slug)->first();

        return ['current' => $plan ? ['slug' => $plan->slug, 'name' => $plan->name, 'price_cents' => (int) $plan->price_cents, 'interval' => $plan->interval, 'limits' => $plan->limits,
            'features' => $plan->features] : null,
            'expires_at' => $w->plan_expires_at?->toIso8601String(), 'requested_slug' => $w->plan_requested_slug,
            'plans' => Plan::where('active', true)->orderBy('position')->get(['slug', 'name', 'description', 'price_cents', 'interval', 'features', 'limits']),
            'history' => Subscription::where('workshop_id', $w->id)->with('plan:id,name')->orderByDesc('id')->limit(12)->get()
                ->map(fn ($s) => ['plan' => $s->plan?->name, 'status' => $s->status, 'price_cents' => (int) $s->price_cents, 'started_at' => $s->started_at?->toIso8601String(),
                    'ends_at' => $s->ends_at?->toIso8601String()]),
            'online_payment' => app(\App\Domains\Marcenaria\Payments\PlatformCheckout::class)->enabled(),
            'how' => app(\App\Domains\Marcenaria\Payments\PlatformCheckout::class)->enabled()
                ? 'Pague pelo site (Pix, cartão ou boleto pelo Mercado Pago): o plano é ativado assim que o pagamento for confirmado.'
                : 'Peça o plano aqui. A equipe do Marceneiros entra em contato com a forma de pagamento e ativa assim que receber.'];
    }

    public function request(Workshop $w, User $u, ?string $slug): Workshop
    {
        if ($slug !== null && ! Plan::where('slug', $slug)->where('active', true)->where('price_cents', '>', 0)->exists()) {
            throw new TrackingException('plan_invalid', 'Plano não disponível.', 422);
        }
        $w->update(['plan_requested_slug' => $slug]);
        $this->audit->log('marcenaria.plan_requested', $w, ['plan' => $slug], $u->id);
        if ($slug) {
            $staff = User::whereHas('roles', fn ($q) => $q->whereIn('slug', [RoleSlug::SuperAdmin->value, RoleSlug::WoodworkAdmin->value]))->pluck('id')->all();
            $this->notify->send('mc.plan_request', ['workshop_id' => $w->id, 'trade_name' => $w->trade_name, 'plan' => $slug], $staff);
        }

        return $w;
    }

    /** Equipe ativa (ou renova) depois de receber. Renovar o mesmo plano soma ao período que ainda resta. */
    public function activate(Workshop $w, Plan $plan, int $periods, ?int $priceCents, ?string $note, ?User $by): Subscription
    {
        if ($periods < 1 || $periods > 24) {
            throw new TrackingException('periods_invalid', 'Períodos entre 1 e 24.', 422);
        }

        return DB::transaction(function () use ($w, $plan, $periods, $priceCents, $note, $by) {
            $start = $w->plan_slug === $plan->slug && $w->plan_expires_at?->isFuture() ? $w->plan_expires_at->copy() : now();
            $end = $plan->interval === 'year' ? $start->copy()->addYearsNoOverflow($periods) : $start->copy()->addMonthsNoOverflow($periods);
            $price = $priceCents ?? (int) $plan->price_cents * $periods;
            Subscription::where('workshop_id', $w->id)->where('status', 'active')->where('plan_id', '!=', $plan->id)->update(['status' => 'cancelled', 'ends_at' => now()]);
            $s = Subscription::create(['workshop_id' => $w->id, 'plan_id' => $plan->id, 'status' => 'active', 'price_cents' => $price, 'started_at' => $start, 'ends_at' => $end,
                'source' => 'manual', 'note' => $note ? mb_substr($note, 0, 300) : null, 'created_by_user_id' => $by?->id]);
            $w->update(['plan_slug' => $plan->slug, 'plan_expires_at' => $end, 'plan_requested_slug' => null]);
            if ($price > 0) {
                // a mensalidade entra como despesa já paga no financeiro da marcenaria
                FinancialTransaction::create(['workshop_id' => $w->id, 'kind' => 'payable', 'category' => 'assinatura_plataforma', 'description' => "Plano {$plan->name} até ".$end->format('d/m/Y'),
                    'amount_cents' => $price, 'due_on' => today(), 'paid_on' => today(), 'status' => 'paid', 'counterparty' => 'Marceneiros da Quebrada', 'created_by_user_id' => $by?->id]);
            }
            $this->audit->log('marcenaria.plan_activated', $w, ['plan' => $plan->slug, 'until' => $end->toIso8601String(), 'price' => $price], $by?->id);
            $this->notify->send('mc.plan', ['workshop_id' => $w->id, 'plan' => $plan->name, 'until' => $end->toIso8601String()], $this->access->notifyIds($w->id, 'workshop.edit'));

            return $s;
        });
    }

    public function cancel(Workshop $w, string $note, User $by): void
    {
        Subscription::where('workshop_id', $w->id)->where('status', 'active')->update(['status' => 'cancelled', 'ends_at' => now(), 'note' => mb_substr($note, 0, 300)]);
        $w->update(['plan_slug' => $this->freeSlug(), 'plan_expires_at' => null]);
        $this->audit->log('marcenaria.plan_cancelled', $w, [], $by->id);
    }

    /** Agendado: planos vencidos voltam ao gratuito. */
    public function expire(): int
    {
        Subscription::where('status', 'active')->where('ends_at', '<=', now())->update(['status' => 'expired']);
        $free = $this->freeSlug();
        $n = 0;
        Workshop::whereNotNull('plan_expires_at')->where('plan_expires_at', '<=', now())->each(function ($w) use ($free, &$n) {
            $w->update(['plan_slug' => $free, 'plan_expires_at' => null]);
            $this->notify->send('mc.plan', ['workshop_id' => $w->id, 'expired' => true], $this->access->notifyIds($w->id, 'workshop.edit'));
            $n++;
        });

        return $n;
    }
}
