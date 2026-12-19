<?php

namespace App\Domains\Pros\Services;

use App\Domains\Pros\Models\ProCategory;
use App\Domains\Pros\Models\ProCreditEntry;
use App\Domains\Pros\Models\ProPlan;
use App\Domains\Pros\Models\ProProfile;
use App\Domains\Pros\Models\ProQuote;
use App\Domains\Pros\Models\ProRequest;
use App\Domains\Pros\Models\ProSetting;
use App\Domains\Pros\Models\ProSubscription;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Cobrança do profissional: planos mensais, créditos por pedido e destaque pago.
 * Nada de valor em código: preços e limites vêm de pro_plans, pro_credit_packages e pro_settings.
 * Com `billing_enabled = false` ("gratuito por enquanto") toda proposta é grátis e sem limite de plano.
 * Não há pagamento online: a equipe ativa plano e créditos no painel depois de receber (fica registrado).
 */
class ProBillingService
{
    public function enabled(): bool
    {
        return (bool) ProSetting::get('billing_enabled');
    }

    /** Início do período do plano: assinatura vigente ou começo do mês (plano padrão). */
    private function periodStart(ProProfile $p): Carbon
    {
        $plan = $p->currentPlan();
        if ($p->plan_id && $p->plan_expires_at?->isFuture() && $plan) {
            return $p->plan_expires_at->copy()->subDays($plan->period_days);
        }

        return now()->startOfMonth();
    }

    public function quotesUsed(ProProfile $p): int
    {
        return ProQuote::where('pro_profile_id', $p->id)->where('charged', 'plan')->where('created_at', '>=', $this->periodStart($p))->count();
    }

    public function creditCost(ProRequest $r): int
    {
        $c = ProCategory::find($r->pro_category_id);

        return max(0, (int) ($c?->quote_credits ?? ($c?->parent?->quote_credits ?? 1)));
    }

    /** Como a proposta será cobrada. @return array{mode:string, credits:int} */
    public function quoteCharge(ProProfile $p, ProRequest $r): array
    {
        if (! $this->enabled()) {
            return ['mode' => 'free', 'credits' => 0];
        }
        $plan = $p->currentPlan();
        if ($plan && $plan->monthly_quotes === null) {
            return ['mode' => 'plan', 'credits' => 0];
        }
        if ($plan && $plan->monthly_quotes > 0 && $this->quotesUsed($p) < $plan->monthly_quotes) {
            return ['mode' => 'plan', 'credits' => 0];
        }
        $cost = $this->creditCost($r);
        if ($cost === 0) {
            return ['mode' => 'free', 'credits' => 0];
        }
        if ($p->credits >= $cost) {
            return ['mode' => 'credits', 'credits' => $cost];
        }
        throw new TrackingException('no_quota', "Suas propostas do plano acabaram e este pedido custa {$cost} crédito(s). Veja planos e créditos no painel.", 402);
    }

    /** Lança no extrato de créditos (dentro de transação, com trava no perfil). */
    public function move(ProProfile $p, int $delta, string $reason, ?string $ref = null, ?string $note = null, ?int $by = null): ProCreditEntry
    {
        return DB::transaction(function () use ($p, $delta, $reason, $ref, $note, $by) {
            $fresh = ProProfile::whereKey($p->id)->lockForUpdate()->first();
            if ($fresh->credits + $delta < 0) {
                throw new TrackingException('no_credits', 'Créditos insuficientes.', 402);
            }
            $fresh->increment('credits', $delta);
            $p->credits = $fresh->credits + 0;

            return ProCreditEntry::create(['pro_profile_id' => $p->id, 'delta' => $delta, 'balance_after' => $fresh->credits, 'reason' => $reason, 'ref' => $ref, 'note' => $note, 'created_by' => $by]);
        });
    }

    /** Ativa um plano (pagamento recebido fora da plataforma) e soma os créditos incluídos. */
    public function activatePlan(ProProfile $p, ProPlan $plan, ?int $days, ?int $priceCents, ?string $note, int $by): ProSubscription
    {
        return DB::transaction(function () use ($p, $plan, $days, $priceCents, $note, $by) {
            $start = $p->plan_id === $plan->id && $p->plan_expires_at?->isFuture() ? $p->plan_expires_at : now();   // renovação soma ao período atual
            $end = $start->copy()->addDays($days ?: $plan->period_days);
            ProSubscription::where('pro_profile_id', $p->id)->where('status', 'active')->where('pro_plan_id', '!=', $plan->id)->update(['status' => 'ended', 'ends_at' => now()]);
            $s = ProSubscription::create(['pro_profile_id' => $p->id, 'pro_plan_id' => $plan->id, 'starts_at' => $start, 'ends_at' => $end, 'price_cents' => $priceCents ?? $plan->price_cents,
                'source' => 'manual', 'status' => 'active', 'note' => $note, 'created_by' => $by]);
            $p->update(['plan_id' => $plan->id, 'plan_expires_at' => $end]);
            if ($plan->credits_included > 0) {
                $this->move($p, $plan->credits_included, 'plan', "sub:{$s->id}", "Créditos do plano {$plan->name}", $by);
            }

            return $s;
        });
    }

    public function cancelPlan(ProProfile $p, string $note, int $by): void
    {
        ProSubscription::where('pro_profile_id', $p->id)->where('status', 'active')->update(['status' => 'cancelled', 'ends_at' => now(), 'note' => $note]);
        $p->update(['plan_id' => null, 'plan_expires_at' => null]);
    }

    /** Planos vencidos voltam ao padrão. */
    public function expirePlans(): int
    {
        ProSubscription::where('status', 'active')->where('ends_at', '<=', now())->update(['status' => 'ended']);

        return ProProfile::whereNotNull('plan_id')->where('plan_expires_at', '<=', now())->update(['plan_id' => null, 'plan_expires_at' => null]);
    }

    /** Situação do profissional para o painel. */
    public function summary(ProProfile $p): array
    {
        $plan = $p->currentPlan();

        return [
            'billing_enabled' => $this->enabled(),
            'plan' => $plan?->card(), 'plan_expires_at' => $p->plan_id ? $p->plan_expires_at?->toIso8601String() : null,
            'quotes_used' => $this->quotesUsed($p), 'quotes_included' => $plan?->monthly_quotes, 'credits' => $p->credits,
            'support_contact' => ProSetting::get('support_contact'),
        ];
    }
}
