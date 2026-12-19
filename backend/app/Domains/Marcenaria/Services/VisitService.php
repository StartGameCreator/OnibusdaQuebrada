<?php

namespace App\Domains\Marcenaria\Services;

use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Models\Availability;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\QuoteRequest;
use App\Domains\Marcenaria\Models\Visit;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Tracking\Exceptions\TrackingException;
use Carbon\CarbonImmutable;

/** Agenda de visitas técnicas: horários semanais da marcenaria menos as visitas já marcadas. */
class VisitService
{
    public const TZ = 'America/Sao_Paulo';

    public function __construct(private readonly WorkshopAccess $access, private readonly McNotifier $notify) {}

    /** Horários livres nos próximos dias (mínimo 24 h de antecedência). */
    public function slots(Workshop $w, int $days = 14): array
    {
        $windows = Availability::where('workshop_id', $w->id)->get()->groupBy('weekday');
        if ($windows->isEmpty()) {
            return [];
        }
        $start = CarbonImmutable::now(self::TZ)->addDay()->startOfHour();
        $end = $start->addDays($days);
        $busy = Visit::where('workshop_id', $w->id)->whereIn('status', ['requested', 'confirmed'])->whereBetween('starts_at', [$start->utc(), $end->utc()])
            ->get(['starts_at', 'ends_at'])->map(fn ($v) => [$v->starts_at->getTimestamp(), $v->ends_at->getTimestamp()]);
        $out = [];
        for ($d = $start->startOfDay(); $d->lt($end); $d = $d->addDay()) {
            foreach ($windows->get($d->dayOfWeek, collect()) as $win) {
                [$h1, $m1] = array_map('intval', explode(':', substr((string) $win->start_time, 0, 5)));
                [$h2, $m2] = array_map('intval', explode(':', substr((string) $win->end_time, 0, 5)));
                $step = max(30, (int) $win->slot_minutes);
                for ($t = $d->setTime($h1, $m1); $t->addMinutes($step)->lte($d->setTime($h2, $m2)); $t = $t->addMinutes($step)) {
                    if ($t->lt($start)) {
                        continue;
                    }
                    $a = $t->getTimestamp();
                    $b = $t->addMinutes($step)->getTimestamp();
                    if ($busy->contains(fn ($x) => $a < $x[1] && $b > $x[0])) {
                        continue;
                    }
                    $out[] = ['starts_at' => $t->toIso8601String(), 'ends_at' => $t->addMinutes($step)->toIso8601String()];
                }
            }
        }

        return array_slice($out, 0, 200);
    }

    public function request(User $u, Workshop $w, array $d): Visit
    {
        if (! $w->isPublic()) {
            throw new TrackingException('not_public', 'Marcenaria indisponível.', 422);
        }
        $starts = CarbonImmutable::parse($d['starts_at']);
        $slot = collect($this->slots($w, 30))->first(fn ($s) => CarbonImmutable::parse($s['starts_at'])->equalTo($starts));
        if (! $slot) {
            throw new TrackingException('slot_taken', 'Esse horário não está mais livre. Escolha outro.', 409);
        }
        $qrId = $d['quote_request_id'] ?? null;
        if ($qrId && ! QuoteRequest::whereKey($qrId)->where('customer_user_id', $u->id)->where('workshop_id', $w->id)->exists()) {
            throw new TrackingException('invalid_request', 'Pedido de orçamento não encontrado.', 404);
        }
        if (Visit::where('customer_user_id', $u->id)->where('workshop_id', $w->id)->whereIn('status', ['requested', 'confirmed'])->where('starts_at', '>', now())->count() >= 2) {
            throw new TrackingException('too_many', 'Você já tem visitas marcadas com esta marcenaria.', 422);
        }
        $v = Visit::create(['workshop_id' => $w->id, 'quote_request_id' => $qrId, 'customer_user_id' => $u->id, 'starts_at' => $starts, 'ends_at' => CarbonImmutable::parse($slot['ends_at']),
            'address' => mb_substr(trim(strip_tags($d['address'])), 0, 300), 'notes' => isset($d['notes']) ? mb_substr(trim(strip_tags($d['notes'])), 0, 500) : null, 'status' => 'requested']);
        if ($qrId) {
            QuoteRequest::whereKey($qrId)->whereIn('status', ['new', 'contacted'])->update(['status' => 'visit_scheduled']);
        }
        $this->notify->send('mc.visit', ['workshop_id' => $w->id, 'visit_id' => $v->id, 'status' => 'requested'], $this->access->notifyIds($w->id, 'visits.manage'));

        return $v;
    }

    public function decide(Visit $v, string $action, ?string $reason): Visit
    {
        $map = ['confirm' => ['requested' => 'confirmed'], 'done' => ['confirmed' => 'done'], 'cancel' => ['requested' => 'cancelled', 'confirmed' => 'cancelled']];
        $to = $map[$action][$v->status] ?? throw new TrackingException('invalid_state', 'Essa visita mudou de situação.', 409);
        $v->update(['status' => $to, 'cancel_reason' => $to === 'cancelled' ? ($reason ? mb_substr($reason, 0, 200) : 'Cancelada pela marcenaria') : $v->cancel_reason]);
        $this->notify->send('mc.visit', ['visit_id' => $v->id, 'status' => $to], [$v->customer_user_id]);

        return $v;
    }

    public function cancelByCustomer(Visit $v, ?string $reason): Visit
    {
        if (! in_array($v->status, ['requested', 'confirmed'], true)) {
            throw new TrackingException('invalid_state', 'Essa visita já foi encerrada.', 409);
        }
        $v->update(['status' => 'cancelled', 'cancel_reason' => $reason ? mb_substr($reason, 0, 200) : 'Cancelada pelo cliente']);
        $this->notify->send('mc.visit', ['workshop_id' => $v->workshop_id, 'visit_id' => $v->id, 'status' => 'cancelled'], $this->access->notifyIds($v->workshop_id, 'visits.manage'));

        return $v;
    }

    /** @param list<array{weekday:int,start_time:string,end_time:string,slot_minutes?:int}> $windows */
    public function setAvailability(Workshop $w, array $windows): void
    {
        Availability::where('workshop_id', $w->id)->delete();
        foreach (array_slice($windows, 0, 28) as $win) {
            if ($win['start_time'] >= $win['end_time']) {
                throw new TrackingException('invalid_window', 'O horário final precisa ser depois do inicial.', 422);
            }
            Availability::create(['workshop_id' => $w->id, 'weekday' => (int) $win['weekday'], 'start_time' => $win['start_time'], 'end_time' => $win['end_time'],
                'slot_minutes' => (int) ($win['slot_minutes'] ?? 60)]);
        }
    }

    /** Montagem (ADR-067): o cliente escolhe um horário livre quando o pedido está pronto ou em transporte. */
    public function requestAssembly(Order $o, User $u, array $d): Visit
    {
        if ($o->customer_user_id !== $u->id) {
            throw new TrackingException('not_yours', 'Pedido não encontrado.', 404);
        }
        if (! in_array($o->status, ['ready', 'in_transit'], true) || $o->kind === 'project_only') {
            throw new TrackingException('not_ready', 'A montagem pode ser agendada quando o móvel estiver pronto.', 422);
        }
        if (Visit::where('order_id', $o->id)->where('kind', 'assembly')->whereIn('status', ['requested', 'confirmed'])->exists()) {
            throw new TrackingException('already', 'Já existe uma montagem agendada para este pedido.', 422);
        }
        $w = $o->workshop;
        $starts = CarbonImmutable::parse($d['starts_at']);
        $slot = collect($this->slots($w, 30))->first(fn ($s) => CarbonImmutable::parse($s['starts_at'])->equalTo($starts));
        if (! $slot) {
            throw new TrackingException('slot_taken', 'Esse horário não está mais livre. Escolha outro.', 409);
        }
        $v = Visit::create(['workshop_id' => $w->id, 'kind' => 'assembly', 'order_id' => $o->id, 'customer_user_id' => $u->id, 'starts_at' => $starts,
            'ends_at' => CarbonImmutable::parse($slot['ends_at']), 'address' => (string) $o->delivery_address, 'status' => 'requested',
            'notes' => isset($d['notes']) ? mb_substr(trim(strip_tags($d['notes'])), 0, 500) : null]);
        $this->notify->send('mc.visit', ['workshop_id' => $w->id, 'visit_id' => $v->id, 'status' => 'requested', 'kind' => 'assembly'], $this->access->notifyIds($w->id, 'visits.manage'));

        return $v;
    }
}
