<?php

namespace App\Domains\Pros\Services;

use App\Domains\Communication\Models\UserBlock;
use App\Domains\Identity\Models\User;
use App\Domains\Pros\Models\ProAvailability;
use App\Domains\Pros\Models\ProOrder;
use App\Domains\Pros\Models\ProProfile;
use App\Domains\Pros\Models\ProService;
use App\Domains\Pros\Models\ProTimeOff;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Contratação direta (serviço com preço fixo, horário na agenda ou "contratar" pelo perfil) e o
 * ciclo de toda contratação: pedido → combinado → concluído (só o cliente fecha, e aí pode avaliar).
 * O pagamento é sempre direto entre cliente e profissional.
 */
class ProOrderService
{
    public function __construct(private readonly ProThreadService $threads, private readonly ProNotifier $notify) {}

    private function tz(): string
    {
        return (string) config('onibus.pros.timezone', 'America/Sao_Paulo');
    }

    public function create(User $u, ProProfile $p, array $d): ProOrder
    {
        if ($p->user_id === $u->id) {
            throw new TrackingException('own_profile', 'Você não pode contratar o próprio perfil.', 422);
        }
        if ($p->status !== 'active' || UserBlock::between($u->id, $p->user_id)) {
            throw new TrackingException('cannot_hire', 'Não é possível contratar este profissional agora.', 403);
        }
        $key = "pros-order:{$u->id}";
        if (RateLimiter::tooManyAttempts($key, (int) config('onibus.pros.orders_per_day'))) {
            throw new TrackingException('too_many', 'Muitos pedidos hoje. Tente amanhã.', 429);
        }
        $service = ! empty($d['pro_service_id']) ? ProService::where('pro_profile_id', $p->id)->where('is_active', true)->find($d['pro_service_id']) : null;
        if (! empty($d['pro_service_id']) && ! $service) {
            throw new TrackingException('service_unavailable', 'Este serviço não está mais disponível.', 422);
        }
        $start = $end = null;
        if (! empty($d['starts_at'])) {
            if (! $service?->bookable) {
                throw new TrackingException('not_bookable', 'Este serviço não tem agenda online. Combine o dia pela conversa.', 422);
            }
            $start = Carbon::parse($d['starts_at'], $this->tz())->utc();
            $end = $start->copy()->addMinutes($service->duration_minutes);
            if (! $this->slotFree($p, $start, $end) || ! $this->insideAvailability($p, $start, $end)) {
                throw new TrackingException('slot_taken', 'Esse horário acabou de ser ocupado. Escolha outro.', 409);
            }
        }
        $order = DB::transaction(function () use ($u, $p, $d, $service, $start, $end) {
            if ($start) {
                ProProfile::whereKey($p->id)->lockForUpdate()->first();   // evita duas reservas no mesmo horário
                if (! $this->slotFree($p, $start, $end)) {
                    throw new TrackingException('slot_taken', 'Esse horário acabou de ser ocupado. Escolha outro.', 409);
                }
            }

            return ProOrder::create([
                'pro_profile_id' => $p->id, 'client_id' => $u->id, 'source' => $start ? 'booking' : ($service ? 'service' : 'direct'), 'pro_service_id' => $service?->id,
                'title' => Str::limit($service?->title ?? strip_tags($d['title'] ?? 'Serviço'), 120, ''), 'details' => isset($d['details']) ? Str::limit(strip_tags($d['details']), 2000, '') : null,
                'price_cents' => $service?->price_type === 'fixed' ? $service->price_cents : null, 'starts_at' => $start, 'ends_at' => $end,
                'address' => isset($d['address']) ? Str::limit(strip_tags($d['address']), 300, '') : null, 'municipality_id' => $d['municipality_id'] ?? null, 'status' => 'requested',
            ]);
        });
        RateLimiter::hit($key, 86400);
        $t = $this->threads->open($u->id, $p, $order->title, null, $order->id);
        $when = $start ? ' para '.$start->copy()->setTimezone($this->tz())->translatedFormat('d/m \à\s H:i') : '';
        $this->threads->system($t, $u->id, "Pedido de contratação: {$order->title}{$when}.".($order->details ? "\n\n{$order->details}" : ''));
        $this->notify->send('order', ['order_id' => $order->id, 'title' => $order->title, 'status' => 'requested'], [$p->user_id]);

        return $order;
    }

    private function slotFree(ProProfile $p, Carbon $start, Carbon $end): bool
    {
        $busy = ProOrder::where('pro_profile_id', $p->id)->whereIn('status', ['requested', 'accepted'])->whereNotNull('starts_at')
            ->where('starts_at', '<', $end)->where('ends_at', '>', $start)->exists();
        $off = ProTimeOff::where('pro_profile_id', $p->id)->where('starts_at', '<', $end)->where('ends_at', '>', $start)->exists();

        return ! $busy && ! $off;
    }

    private function insideAvailability(ProProfile $p, Carbon $start, Carbon $end): bool
    {
        $s = $start->copy()->setTimezone($this->tz());
        $e = $end->copy()->setTimezone($this->tz());
        if (! $s->isSameDay($e) || $s->lt(now()->addMinutes((int) config('onibus.pros.booking_lead_minutes')))) {
            return false;
        }

        return ProAvailability::where('pro_profile_id', $p->id)->where('weekday', $s->dayOfWeek)
            ->where('start_time', '<=', $s->format('H:i:s'))->where('end_time', '>=', $e->format('H:i:s'))->exists();
    }

    /** Horários livres dos próximos dias para um serviço com agenda. @return array<string, list<string>> (data local → horários "HH:MM") */
    public function slots(ProProfile $p, ProService $s, int $days = 14): array
    {
        if (! $s->bookable || ! $s->duration_minutes) {
            return [];
        }
        $tz = $this->tz();
        $windows = ProAvailability::where('pro_profile_id', $p->id)->get()->groupBy('weekday');
        $from = now()->setTimezone($tz)->startOfDay();
        $to = $from->copy()->addDays($days);
        $busy = ProOrder::where('pro_profile_id', $p->id)->whereIn('status', ['requested', 'accepted'])->whereNotNull('starts_at')
            ->whereBetween('starts_at', [$from->copy()->utc(), $to->copy()->utc()])->get(['starts_at', 'ends_at'])
            ->map(fn ($o) => [$o->starts_at->getTimestamp(), $o->ends_at->getTimestamp()]);
        $off = ProTimeOff::where('pro_profile_id', $p->id)->where('ends_at', '>', $from->copy()->utc())->where('starts_at', '<', $to->copy()->utc())->get()
            ->map(fn ($o) => [$o->starts_at->getTimestamp(), $o->ends_at->getTimestamp()]);
        $blocked = $busy->merge($off);
        $lead = now()->addMinutes((int) config('onibus.pros.booking_lead_minutes'))->getTimestamp();
        $step = max(15, min(60, $s->duration_minutes));
        $out = [];
        for ($day = $from->copy(); $day->lt($to); $day->addDay()) {
            foreach ($windows[$day->dayOfWeek] ?? [] as $w) {
                $cur = Carbon::parse($day->toDateString().' '.$w->start_time, $tz);
                $limit = Carbon::parse($day->toDateString().' '.$w->end_time, $tz);
                for (; $cur->copy()->addMinutes($s->duration_minutes)->lte($limit); $cur->addMinutes($step)) {
                    $a = $cur->getTimestamp();
                    $b = $a + $s->duration_minutes * 60;
                    if ($a < $lead || $blocked->contains(fn ($x) => $x[0] < $b && $x[1] > $a)) {
                        continue;
                    }
                    $out[$day->toDateString()][] = $cur->format('H:i');
                }
            }
        }

        return array_map(fn ($l) => array_values(array_unique($l)), $out);
    }

    private function sideOf(User $u, ProOrder $o): string
    {
        if ($o->client_id === $u->id) {
            return 'client';
        }
        if ($o->profile->user_id === $u->id) {
            return 'pro';
        }
        throw new TrackingException('not_found', 'Contratação não encontrada.', 404);
    }

    /** Ações: accept/decline (profissional), cancel (os dois), done (profissional marca; cliente confirma e fecha). */
    public function act(User $u, ProOrder $o, string $action, ?string $reason = null): ProOrder
    {
        $side = $this->sideOf($u, $o);
        $other = $side === 'client' ? $o->profile->user_id : $o->client_id;
        $msg = null;
        switch ($action) {
            case 'accept':
                $this->guard($side === 'pro' && $o->status === 'requested');
                $o->update(['status' => 'accepted', 'accepted_at' => now()]);
                $msg = 'O profissional aceitou. Combinem os detalhes por aqui.';
                break;
            case 'decline':
                $this->guard($side === 'pro' && $o->status === 'requested');
                $o->update(['status' => 'declined', 'cancel_reason' => $reason ? Str::limit(strip_tags($reason), 200, '') : null]);
                $msg = 'O profissional não pode atender este pedido.'.($reason ? " Motivo: {$reason}" : '');
                break;
            case 'cancel':
                $this->guard(in_array($o->status, ['requested', 'accepted'], true));
                $o->update(['status' => 'cancelled', 'cancelled_by' => $u->id, 'cancel_reason' => $reason ? Str::limit(strip_tags($reason), 200, '') : null]);
                $msg = ($side === 'client' ? 'O cliente' : 'O profissional').' cancelou.'.($reason ? " Motivo: {$reason}" : '');
                break;
            case 'done':
                $this->guard($o->status === 'accepted');
                if ($side === 'pro') {
                    $o->update(['pro_done_at' => now()]);
                    $msg = 'O profissional marcou o serviço como feito. Confirme em "Meus serviços" para fechar e avaliar.';
                } else {
                    $o->update(['client_done_at' => now(), 'status' => 'done']);
                    $o->profile->increment('jobs_done');
                    $msg = 'O cliente confirmou que o serviço foi feito.';
                }
                break;
            default:
                throw new TrackingException('invalid_action', 'Ação inválida.', 422);
        }
        $t = $this->threads->open($o->client_id, $o->profile, $o->title, $o->pro_request_id, $o->id);
        $this->threads->system($t, $u->id, $msg);
        $this->notify->send('order', ['order_id' => $o->id, 'title' => $o->title, 'status' => $o->status], [$other]);

        return $o->fresh(['profile.avatar', 'profile.mainCategory', 'profile.municipality', 'review', 'municipality']);
    }

    private function guard(bool $ok): void
    {
        if (! $ok) {
            throw new TrackingException('invalid_state', 'Esta ação não vale para a situação atual da contratação.', 422);
        }
    }
}
