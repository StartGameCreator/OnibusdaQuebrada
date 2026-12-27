<?php

namespace App\Domains\Barbearia\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Barbearia\Engine\Coupon as CouponRule;
use App\Domains\Barbearia\Engine\Policy;
use App\Domains\Barbearia\Engine\Slots;
use App\Domains\Barbearia\Models\Appointment;
use App\Domains\Barbearia\Models\AppointmentItem;
use App\Domains\Barbearia\Models\Block;
use App\Domains\Barbearia\Models\Coupon;
use App\Domains\Barbearia\Models\DepositPayment;
use App\Domains\Barbearia\Models\Member;
use App\Domains\Barbearia\Models\PaymentAccount;
use App\Domains\Barbearia\Models\Service;
use App\Domains\Barbearia\Models\Shop;
use App\Domains\Barbearia\Payments\BbMercadoPago;
use App\Domains\Barbearia\Support\BbCatalog;
use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Payments\MpSignature;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Agenda e agendamento: horários livres calculados pelo motor (Slots), reserva dentro de transação com trava nos
 * barbeiros (dois clientes não pegam o mesmo horário), cupom, sinal online opcional, cancelamento e mudança de situação.
 */
class BookingService
{
    public function __construct(private readonly BbMercadoPago $mp, private readonly BbNotifier $notifier, private readonly ShopAccess $access,
        private readonly AuditLogger $audit) {}

    private function tz(): string
    {
        return (string) config('onibus.barbearia.timezone', 'America/Sao_Paulo');
    }

    /** @return Collection<int, Service> */
    private function services(Shop $shop, array $ids): Collection
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $list = Service::where('shop_id', $shop->id)->where('active', true)->whereIn('id', $ids)->get();
        if (! $ids || $list->count() !== count($ids) || count($ids) > 4) {
            throw new TrackingException('invalid_services', 'Escolha de 1 a 4 serviços desta barbearia.', 422);
        }

        return $list->sortBy(fn ($s) => array_search($s->id, $ids, true))->values();
    }

    /** Membros que atendem por agenda (todos ou um). */
    private function barbers(Shop $shop, ?int $memberId): Collection
    {
        $q = Member::where('shop_id', $shop->id)->where('status', 'active')->where('takes_bookings', true);
        if ($memberId) {
            $q->where('id', $memberId);
        }
        $list = $q->orderBy('position')->get();
        if ($memberId && $list->isEmpty()) {
            throw new TrackingException('invalid_member', 'Esse barbeiro não atende por agendamento.', 422);
        }

        return $list;
    }

    /**
     * Horários livres de cada barbeiro no dia.
     *
     * @return list<array{member_id:int, name:string, photo:?string, times:list<string>}>
     */
    public function availability(Shop $shop, array $serviceIds, ?int $memberId, string $date, bool $staff = false): array
    {
        $services = $this->services($shop, $serviceIds);
        $duration = (int) $services->sum('duration_min');
        $rules = $shop->bookingRules();
        $tz = $this->tz();
        try {
            $day = Carbon::createFromFormat('Y-m-d', $date, $tz)->startOfDay();
        } catch (Throwable) {
            throw new TrackingException('invalid_date', 'Data inválida.', 422);
        }
        $today = Carbon::now($tz)->startOfDay();
        if ($day->lt($today) || (! $staff && $day->gt($today->copy()->addDays($rules['max_days'])))) {
            return [];
        }
        $notBeforeTs = now()->addMinutes($staff ? 0 : $rules['min_advance_min'])->timestamp;
        $notBefore = (int) max(0, ceil(($notBeforeTs - $day->timestamp) / 60));
        $dow = strtolower($day->format('D'));
        $out = [];
        foreach ($this->barbers($shop, $memberId) as $m) {
            $busy = $this->busy($shop, $m, $day);
            $times = Slots::available((array) $shop->hours, (array) $m->schedule, $dow, $busy, $duration, $rules['step_min'], min(1440, $notBefore));
            $out[] = ['member_id' => $m->id, 'name' => $m->display_name, 'photo' => BbMedia::single($m->photo_path), 'times' => $times];
        }

        return $out;
    }

    /** Faixas ocupadas do barbeiro no dia, em minutos (atendimentos que seguram agenda + bloqueios dele e da barbearia). */
    private function busy(Shop $shop, Member $m, Carbon $day): array
    {
        $start = $day->copy()->utc();
        $end = $day->copy()->addDay()->utc();
        $toMin = fn (Carbon $t) => (int) max(0, min(1440, floor(($t->timestamp - $day->timestamp) / 60)));
        $toMinEnd = fn (Carbon $t) => (int) max(0, min(1440, ceil(($t->timestamp - $day->timestamp) / 60)));
        $busy = [];
        Appointment::where('member_id', $m->id)->whereIn('status', Appointment::BUSY)->where('starts_at', '<', $end)->where('ends_at', '>', $start)
            ->get(['starts_at', 'ends_at', 'status', 'payment_expires_at'])
            ->each(function (Appointment $a) use (&$busy, $toMin, $toMinEnd) {
                if ($a->status === 'pending_payment' && $a->payment_expires_at && $a->payment_expires_at->isPast()) {
                    return;   // pagamento expirado já não segura o horário
                }
                $busy[] = [$toMin($a->starts_at), $toMinEnd($a->ends_at)];
            });
        Block::where('shop_id', $shop->id)->where(fn ($q) => $q->whereNull('member_id')->orWhere('member_id', $m->id))
            ->where('starts_at', '<', $end)->where('ends_at', '>', $start)->get(['starts_at', 'ends_at'])
            ->each(function (Block $b) use (&$busy, $toMin, $toMinEnd) {
                $busy[] = [$toMin($b->starts_at), $toMinEnd($b->ends_at)];
            });

        return $busy;
    }

    /**
     * Agendamento pelo cliente (site). $d: service_ids, member_id|null, date, time, coupon?, notes?, offers?
     */
    public function book(User $u, Shop $shop, array $d): Appointment
    {
        if ($shop->status !== 'published') {
            throw new TrackingException('shop_unavailable', 'Esta barbearia não está recebendo agendamentos agora.', 422);
        }
        $active = Appointment::where('shop_id', $shop->id)->where('customer_user_id', $u->id)->whereIn('status', ['pending_payment', 'confirmed'])
            ->where('starts_at', '>', now())->count();
        if ($active >= (int) config('onibus.barbearia.max_active_bookings', 3)) {
            throw new TrackingException('too_many_bookings', 'Você já tem horários marcados nesta barbearia. Compareça ou cancele um antes de marcar outro.', 422);
        }
        $ap = $this->reserve($shop, $d, false, ['customer_user_id' => $u->id, 'source' => 'online', 'notes' => BbCatalog::clean($d['notes'] ?? null, 300)], $u->id);
        if (array_key_exists('offers', $d)) {
            app(CrmService::class)->follow($u, $shop, (bool) $d['offers']);
        }
        $this->afterBooking($ap);

        return $ap;
    }

    /** Encaixe ou marcação pela barbearia (cliente avulso ou com conta), sem antecedência mínima e sem sinal. */
    public function bookByStaff(Member $actor, Shop $shop, array $d): Appointment
    {
        $memberId = (int) ($d['member_id'] ?? 0);
        if (! ShopAccess::can($actor, 'agenda.all') && $memberId !== $actor->id) {
            throw new TrackingException('forbidden', 'Você só marca horários na sua própria agenda.', 403);
        }
        $ap = $this->reserve($shop, $d + ['member_id' => $memberId], true, ['customer_name' => BbCatalog::clean($d['customer_name'] ?? null, 80) ?? 'Cliente',
            'customer_phone' => isset($d['customer_phone']) ? preg_replace('/\D/', '', (string) $d['customer_phone']) ?: null : null, 'source' => 'panel',
            'notes' => BbCatalog::clean($d['notes'] ?? null, 300)], $actor->user_id);
        $this->audit->log('barbearia.appointment_by_staff', $ap, [], $actor->user_id);
        $this->notifier->live('bb.agenda', ['shop_id' => $shop->id, 'appointment_id' => $ap->id], $this->access->notifyIds($shop->id, 'agenda.all'));

        return $ap;
    }

    private function reserve(Shop $shop, array $d, bool $staff, array $extra, ?int $userId): Appointment
    {
        $services = $this->services($shop, (array) ($d['service_ids'] ?? []));
        $duration = (int) $services->sum('duration_min');
        $time = (string) ($d['time'] ?? '');
        if (! preg_match('/^\d{2}:\d{2}$/', $time)) {
            throw new TrackingException('invalid_time', 'Escolha um horário.', 422);
        }
        $start = Carbon::createFromFormat('Y-m-d H:i', ($d['date'] ?? '').' '.$time, $this->tz());
        if (! $start) {
            throw new TrackingException('invalid_date', 'Data inválida.', 422);
        }
        $subtotal = (int) $services->sum('price_cents');

        return DB::transaction(function () use ($shop, $d, $staff, $extra, $userId, $services, $duration, $time, $start, $subtotal) {
            $candidates = $this->barbers($shop, ! empty($d['member_id']) ? (int) $d['member_id'] : null);
            // trava as agendas dos candidatos: quem chegar depois espera e recalcula
            Member::whereIn('id', $candidates->pluck('id'))->lockForUpdate()->get();
            $chosen = null;
            if (count($candidates) > 1) {   // "qualquer barbeiro": quem tem menos atendimentos no dia
                $count = Appointment::whereIn('member_id', $candidates->pluck('id'))->whereIn('status', Appointment::BUSY)
                    ->whereBetween('starts_at', [$start->copy()->startOfDay()->utc(), $start->copy()->endOfDay()->utc()])
                    ->selectRaw('member_id, count(*) as n')->groupBy('member_id')->pluck('n', 'member_id');
                $candidates = $candidates->sortBy(fn ($m) => [(int) ($count[$m->id] ?? 0), $m->position])->values();
            }
            foreach ($candidates as $m) {
                $free = $this->availability($shop, $services->pluck('id')->all(), $m->id, $start->format('Y-m-d'), $staff)[0]['times'] ?? [];
                if (in_array($time, $free, true)) {
                    $chosen = $m;
                    break;
                }
            }
            if (! $chosen) {
                throw new TrackingException('slot_taken', 'Esse horário não está mais livre. Escolha outro.', 409);
            }
            $discount = 0;
            $coupon = null;
            if (! empty($d['coupon'])) {
                $coupon = Coupon::where('shop_id', $shop->id)->where('code', CouponRule::normalizeCode((string) $d['coupon']))->first();
                if (! $coupon) {
                    throw new TrackingException('invalid_coupon', 'Cupom não encontrado nesta barbearia.', 422);
                }
                $uses = DB::table('bb_coupon_uses')->where('coupon_id', $coupon->id);
                $r = CouponRule::apply(['active' => $coupon->active, 'kind' => $coupon->kind, 'value' => $coupon->value, 'min_cents' => $coupon->min_cents,
                    'max_uses' => $coupon->max_uses, 'per_user' => $coupon->per_user, 'starts_at' => $coupon->starts_at?->timestamp, 'ends_at' => $coupon->ends_at?->timestamp],
                    $subtotal, now()->timestamp, $userId ? (clone $uses)->where('user_id', $userId)->count() : 0, (clone $uses)->count());
                if (! $r['ok']) {
                    throw new TrackingException('invalid_coupon', $r['reason'], 422);
                }
                $discount = $r['cents'];
            }
            $total = $subtotal - $discount;
            $rules = $shop->bookingRules();
            $deposit = ! $staff && $this->mp->available($shop) ? Policy::deposit($total, $rules['deposit_mode'], $rules['deposit_bp']) : 0;
            $ap = Appointment::create($extra + ['shop_id' => $shop->id, 'member_id' => $chosen->id, 'starts_at' => $start->copy()->utc(),
                'ends_at' => $start->copy()->addMinutes($duration)->utc(), 'status' => $deposit > 0 ? 'pending_payment' : 'confirmed',
                'subtotal_cents' => $subtotal, 'discount_cents' => $discount, 'total_cents' => $total, 'deposit_cents' => $deposit, 'coupon_id' => $coupon?->id,
                'payment_expires_at' => $deposit > 0 ? now()->addMinutes($rules['pay_timeout_min']) : null]);
            foreach ($services as $s) {
                AppointmentItem::create(['appointment_id' => $ap->id, 'service_id' => $s->id, 'name' => $s->name, 'duration_min' => $s->duration_min, 'price_cents' => $s->price_cents]);
            }
            if ($coupon) {
                DB::table('bb_coupon_uses')->insert(['coupon_id' => $coupon->id, 'user_id' => $userId, 'appointment_id' => $ap->id, 'discount_cents' => $discount, 'created_at' => now()]);
            }

            return $ap->load('items', 'member', 'shop');
        });
    }

    private function afterBooking(Appointment $ap): void
    {
        $when = $ap->starts_at->copy()->tz($this->tz())->format('d/m \à\s H:i');
        $staff = array_unique(array_merge($this->access->notifyIds($ap->shop_id, 'agenda.all'), array_filter([$ap->member->user_id])));
        DB::afterCommit(function () use ($ap, $when, $staff) {
            $this->notifier->live('bb.agenda', ['shop_id' => $ap->shop_id, 'appointment_id' => $ap->id, 'title' => "Novo horário {$when}"], $staff);
            if ($ap->status === 'confirmed' && $ap->customer_user_id) {
                $this->notifier->notice($ap->customer_user_id, 'appointment', 'Horário confirmado', "{$ap->shop->name}, {$when} com {$ap->member->display_name}.", '/meus-horarios', $ap->shop_id);
            }
        });
    }

    // ------------------------------------------------------------------ pagamento do sinal

    public function checkout(User $u, Appointment $ap): array
    {
        if ($ap->customer_user_id !== $u->id) {
            throw new TrackingException('not_found', 'Horário não encontrado.', 404);
        }
        if ($ap->status !== 'pending_payment' || ! $ap->payment_expires_at || $ap->payment_expires_at->isPast()) {
            throw new TrackingException('not_payable', 'Este horário não está aguardando pagamento.', 409);
        }
        $account = $ap->shop->paymentAccount ?? throw new TrackingException('mp_not_connected', 'A barbearia não recebe pagamentos online agora.', 422);
        $p = DepositPayment::where('appointment_id', $ap->id)->whereIn('status', ['created', 'pending'])->whereNotNull('checkout_url')->latest('id')->first();
        if (! $p) {
            $p = DepositPayment::create(['appointment_id' => $ap->id, 'kind' => $ap->deposit_cents >= $ap->total_cents ? 'full' : 'deposit',
                'amount_cents' => $ap->deposit_cents, 'status' => 'created', 'idempotency_key' => 'bb_'.Str::random(40)]);
            $pref = $this->mp->preference($account, $ap, $p, (string) $u->email);
            $p->update(['preference_id' => $pref['id'], 'checkout_url' => $pref['url'], 'status' => 'pending']);
        }

        return ['url' => $p->checkout_url];
    }

    /** Notificação do Mercado Pago (assinada). Confirma consultando a API com o token da barbearia. */
    public function webhook(array $headers, array $query, array $body): string
    {
        $requestId = (string) ($headers['x-request-id'] ?? '');
        $dataId = (string) ($query['data.id'] ?? $query['data_id'] ?? ($body['data']['id'] ?? ''));
        $topic = (string) ($query['type'] ?? $body['type'] ?? $query['topic'] ?? '');
        if ($requestId === '' || ! Cache::add('bb:mp:req:'.sha1($requestId), 1, now()->addDays(2))) {
            return 'ignored';
        }
        if (! MpSignature::verify($headers['x-signature'] ?? null, $requestId, $dataId, (string) config('services.mercadopago.webhook_secret'))) {
            Cache::forget('bb:mp:req:'.sha1($requestId));

            return 'invalid_signature';
        }
        if ($topic !== 'payment' || $dataId === '') {
            return 'ignored';
        }
        $account = PaymentAccount::where('mp_user_id', (string) ($body['user_id'] ?? ''))->where('status', 'connected')->first();
        if (! $account) {
            return 'ignored';
        }
        try {
            $this->apply($this->mp->payment($account, $dataId));
        } catch (Throwable $e) {
            Log::warning('barbearia.webhook_failed', ['request_id' => $requestId, 'error' => $e->getMessage()]);
            if ($e instanceof TrackingException && $e->status < 500) {
                return 'error';   // recusa definitiva: reenviar não muda nada
            }
            Cache::forget('bb:mp:req:'.sha1($requestId));

            return 'retry';   // o controller responde 500 e o Mercado Pago manda de novo
        }

        return 'processed';
    }

    /** Aplica o pagamento consultado na API. Valor e moeda precisam bater com o cobrado. */
    public function apply(array $mp): void
    {
        $p = DepositPayment::with('appointment.shop.paymentAccount', 'appointment.member')->where('idempotency_key', (string) ($mp['external_reference'] ?? ''))->first();
        if (! $p) {
            return;
        }
        $status = (string) ($mp['status'] ?? '');
        $amount = (int) round(((float) ($mp['transaction_amount'] ?? 0)) * 100);
        DB::transaction(function () use ($p, $mp, $status, $amount) {
            $p = DepositPayment::lockForUpdate()->find($p->id);
            $ap = Appointment::lockForUpdate()->find($p->appointment_id);
            $p->mp_payment_id = (string) ($mp['id'] ?? $p->mp_payment_id);
            if ($status === 'approved') {
                if ($amount !== $p->amount_cents || ($mp['currency_id'] ?? 'BRL') !== 'BRL') {
                    Log::error('barbearia.payment_amount_mismatch', ['payment' => $p->id, 'mp' => $amount, 'expected' => $p->amount_cents]);
                    $p->save();

                    return;
                }
                if ($p->status !== 'approved') {
                    $p->status = 'approved';
                    $p->approved_at = now();
                    $ap->paid_cents = $p->amount_cents;
                    if ($ap->status === 'pending_payment') {
                        $ap->status = 'confirmed';
                        $ap->payment_expires_at = null;
                    }
                    $ap->save();
                }
            } elseif (in_array($status, ['rejected', 'cancelled'], true) && $p->status !== 'approved') {
                $p->status = $status;
            } elseif ($status === 'refunded') {
                $p->status = 'refunded';
                $p->refunded_at ??= now();
            }
            $p->save();
        });
        $p->refresh();
        $ap = $p->appointment->refresh();
        if ($p->status === 'approved' && in_array($ap->status, ['cancelled'], true)) {
            $this->refund($ap, 'pagamento chegou depois do cancelamento');   // pagou depois de expirar: devolve
        } elseif ($p->status === 'approved' && $ap->status === 'confirmed' && $ap->customer_user_id) {
            $when = $ap->starts_at->copy()->tz($this->tz())->format('d/m \à\s H:i');
            $this->notifier->notice($ap->customer_user_id, 'appointment', 'Pagamento confirmado', "Seu horário em {$ap->shop->name} ({$when}) está confirmado.", '/meus-horarios', $ap->shop_id);
            $this->notifier->live('bb.agenda', ['shop_id' => $ap->shop_id, 'appointment_id' => $ap->id], $this->access->notifyIds($ap->shop_id, 'agenda.all'));
        }
    }

    private function refund(Appointment $ap, string $why): bool
    {
        $done = false;
        foreach (DepositPayment::where('appointment_id', $ap->id)->where('status', 'approved')->whereNotNull('mp_payment_id')->get() as $p) {
            try {
                $this->mp->refund($ap->shop->paymentAccount, $p->mp_payment_id, 'bbref_'.$p->id);
                $p->update(['status' => 'refunded', 'refunded_at' => now()]);
                $done = true;
            } catch (Throwable $e) {
                Log::warning('barbearia.refund_failed', ['payment' => $p->id, 'error' => $e->getMessage()]);
            }
        }
        if ($done) {
            $ap->update(['paid_cents' => 0]);
            $this->audit->log('barbearia.deposit_refunded', $ap, ['why' => $why]);
        }

        return $done;
    }

    // ------------------------------------------------------------------ cancelamento e situação

    public function cancelByCustomer(User $u, Appointment $ap): Appointment
    {
        if ($ap->customer_user_id !== $u->id) {
            throw new TrackingException('not_found', 'Horário não encontrado.', 404);
        }
        if (! in_array($ap->status, ['pending_payment', 'confirmed'], true)) {
            throw new TrackingException('not_cancellable', 'Este horário não pode mais ser cancelado.', 409);
        }
        $window = $ap->shop->bookingRules()['cancel_window_hours'];
        if ($ap->status === 'confirmed' && ! Policy::customerCanCancel($ap->starts_at->timestamp, now()->timestamp, $window)) {
            throw new TrackingException('too_late', "Cancelamento pelo site só até {$window} h antes. Fale com a barbearia.", 422);
        }
        $ap->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => 'customer']);
        if ($ap->paid_cents > 0) {
            $this->refund($ap, 'cancelado pelo cliente no prazo');
        }
        $this->notifier->live('bb.agenda', ['shop_id' => $ap->shop_id, 'appointment_id' => $ap->id], array_merge($this->access->notifyIds($ap->shop_id, 'agenda.all'), [$ap->member->user_id]));

        return $ap;
    }

    public const STAFF_MOVES = ['confirmed' => ['in_service', 'no_show', 'cancelled', 'done'], 'pending_payment' => ['cancelled'], 'in_service' => ['done', 'cancelled']];

    public function setStatus(Member $actor, Appointment $ap, string $to, ?string $reason = null): Appointment
    {
        if (! ShopAccess::can($actor, 'agenda.all') && $ap->member_id !== $actor->id) {
            throw new TrackingException('forbidden', 'Este horário é da agenda de outro barbeiro.', 403);
        }
        if (! in_array($to, self::STAFF_MOVES[$ap->status] ?? [], true)) {
            throw new TrackingException('invalid_move', 'Não dá para mudar de "'.(Appointment::LABELS[$ap->status] ?? $ap->status).'" para "'.(Appointment::LABELS[$to] ?? $to).'".', 409);
        }
        if ($to === 'no_show' && $ap->starts_at->isFuture()) {
            throw new TrackingException('too_early', 'Só dá para marcar falta depois do horário.', 422);
        }
        $f = ['status' => $to];
        if ($to === 'cancelled') {
            $f += ['cancelled_at' => now(), 'cancelled_by' => 'shop', 'cancel_reason' => BbCatalog::clean($reason, 200)];
        }
        $ap->update($f);
        if ($to === 'cancelled' && $ap->paid_cents > 0) {
            $this->refund($ap, 'cancelado pela barbearia');
        }
        if ($ap->customer_user_id && in_array($to, ['cancelled', 'done'], true)) {
            $to === 'cancelled'
                ? $this->notifier->notice($ap->customer_user_id, 'appointment', 'Horário cancelado pela barbearia', $ap->shop->name.($reason ? ": {$reason}" : '.'), '/meus-horarios', $ap->shop_id)
                : $this->notifier->notice($ap->customer_user_id, 'review', 'Como foi o seu corte?', "Avalie o atendimento em {$ap->shop->name} e poste o resultado no feed.", '/meus-horarios', $ap->shop_id);
        }
        $this->audit->log('barbearia.appointment_'.$to, $ap, [], $actor->user_id);

        return $ap;
    }

    /** Pendentes de pagamento que passaram do prazo liberam o horário (agendado a cada 5 min). */
    public function expirePending(): int
    {
        return Appointment::where('status', 'pending_payment')->where('payment_expires_at', '<', now())
            ->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => 'system', 'cancel_reason' => 'Pagamento não concluído a tempo']);
    }

    /** Agenda do dia no painel: barbeiros visíveis, horários e bloqueios. */
    public function agenda(Member $actor, Shop $shop, string $date): array
    {
        $tz = $this->tz();
        $day = Carbon::createFromFormat('Y-m-d', $date, $tz)->startOfDay();
        $members = Member::where('shop_id', $shop->id)->where('status', 'active')->where('takes_bookings', true)->orderBy('position')->get();
        if (! ShopAccess::can($actor, 'agenda.all')) {
            $members = $members->where('id', $actor->id)->values();
        }
        $ids = $members->pluck('id');
        $aps = Appointment::with('items', 'customer:id,name')->whereIn('member_id', $ids)
            ->whereBetween('starts_at', [$day->copy()->utc(), $day->copy()->addDay()->utc()])->orderBy('starts_at')->get();
        $blocks = Block::where('shop_id', $shop->id)->where(fn ($q) => $q->whereNull('member_id')->orWhereIn('member_id', $ids))
            ->where('starts_at', '<', $day->copy()->addDay()->utc())->where('ends_at', '>', $day->copy()->utc())->get();
        $dow = strtolower($day->format('D'));

        return [
            'date' => $date,
            'shop_hours' => $shop->hours[$dow] ?? [],
            'members' => $members->map(fn (Member $m) => ['id' => $m->id, 'name' => $m->display_name, 'photo' => BbMedia::single($m->photo_path),
                'hours' => array_map(fn ($r) => [Slots::fmt($r[0]), Slots::fmt($r[1])],
                    Slots::intersect(Slots::day((array) $shop->hours, $dow), Slots::day((array) $m->schedule, $dow)))])->values(),
            'appointments' => $aps->map(fn (Appointment $a) => self::view($a, $tz, true))->values(),
            'blocks' => $blocks->map(fn (Block $b) => ['id' => $b->id, 'member_id' => $b->member_id, 'reason' => $b->reason,
                'start' => $b->starts_at->copy()->tz($tz)->format('Y-m-d H:i'), 'end' => $b->ends_at->copy()->tz($tz)->format('Y-m-d H:i')])->values(),
        ];
    }

    public static function view(Appointment $a, string $tz, bool $staff = false): array
    {
        $v = ['id' => $a->id, 'code' => $a->code, 'status' => $a->status, 'status_label' => Appointment::LABELS[$a->status] ?? $a->status,
            'member_id' => $a->member_id, 'start' => $a->starts_at->copy()->tz($tz)->format('Y-m-d H:i'), 'end' => $a->ends_at->copy()->tz($tz)->format('Y-m-d H:i'),
            'services' => $a->items->map(fn ($i) => ['name' => $i->name, 'duration_min' => $i->duration_min, 'price_cents' => $i->price_cents])->values(),
            'subtotal_cents' => $a->subtotal_cents, 'discount_cents' => $a->discount_cents, 'total_cents' => $a->total_cents,
            'deposit_cents' => $a->deposit_cents, 'paid_cents' => $a->paid_cents,
            'payment_expires_at' => $a->payment_expires_at?->toIso8601String(), 'notes' => $a->notes, 'source' => $a->source];
        if ($staff) {
            $v['customer'] = $a->customer_user_id ? ($a->customer?->name ?? 'Cliente') : ($a->customer_name ?? 'Cliente');
            $v['customer_phone'] = $a->customer_phone;
            $v['has_account'] = (bool) $a->customer_user_id;
        }

        return $v;
    }
}
