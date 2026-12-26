<?php

namespace App\Domains\Mecanica\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Barbearia\Engine\Slots;
use App\Domains\Identity\Models\User;
use App\Domains\Mecanica\Engine\Planner;
use App\Domains\Mecanica\Jobs\SyncBooking;
use App\Domains\Mecanica\Models\Booking;
use App\Domains\Mecanica\Models\BookingEvent;
use App\Domains\Mecanica\Models\Service;
use App\Domains\Mecanica\Models\Workshop;
use App\Domains\Mecanica\Support\MeCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Agendamento: horários calculados pelo motor (Planner), reserva dentro de transação com trava na oficina (dois
 * clientes não pegam o mesmo horário nem o mesmo elevador), histórico de cada mudança e espelho no Google Agenda.
 */
class BookingService
{
    /** ação da oficina => [de quais situações, para qual] */
    public const MOVES = ['confirm' => [['pending'], 'confirmed'], 'refuse' => [['pending'], 'refused'], 'start' => [['confirmed'], 'in_service'], 'complete' => [['confirmed', 'in_service'], 'done'],
        'cancel' => [['confirmed', 'in_service'], 'cancelled'], 'no_show' => [['confirmed'], 'no_show']];

    public function __construct(private readonly GoogleAgenda $agenda, private readonly MeNotifier $notifier, private readonly AuditLogger $audit) {}

    // ------------------------------------------------------------------ horários

    public function bookable(Workshop $w): bool
    {
        return $w->isLive() && $w->booking_enabled && Service::where('workshop_id', $w->id)->where('active', true)->where('hidden', false)->where('bookable', true)->exists();
    }

    public function service(Workshop $w, int $id, bool $staff = false): Service
    {
        $s = Service::where('workshop_id', $w->id)->where('active', true)->when(! $staff, fn ($q) => $q->where('bookable', true)->where('hidden', false))->find($id);

        return $s ?? throw new TrackingException('invalid_service', 'Este serviço não está disponível para agendamento.', 422);
    }

    /** Retrato da agenda de vários dias, no formato do motor. Uma consulta por tabela. */
    private function days(Workshop $w, Carbon $first, int $n, ?int $except = null): array
    {
        $rules = $w->rules();
        $week = $rules['week'] ?? $w->hours ?? [];
        $from = $first->copy()->utc();
        $to = $first->copy()->addDays($n)->utc();
        $within = fn ($q) => $q->where('starts_at', '<', $to)->where('ends_at', '>', $from);
        $resources = $w->resources()->where('active', true)->pluck('kind', 'id')->all();
        $bookings = $within(Booking::with('resources:id'))->where('workshop_id', $w->id)->whereIn('status', Booking::HOLDS)->when($except, fn ($q) => $q->where('id', '!=', $except))->get(['id', 'starts_at', 'ends_at']);
        $blocks = $within(DB::table('me_blocks'))->where('workshop_id', $w->id)->get(['resource_id', 'starts_at', 'ends_at']);
        $google = $within(DB::table('me_google_busy'))->where('workshop_id', $w->id)->get(['starts_at', 'ends_at']);
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $day = $first->copy()->addDays($i);
            $clip = function ($a, $b) use ($day): ?array {
                $s = (int) floor((Carbon::parse($a, 'UTC')->timestamp - $day->timestamp) / 60);
                $e = (int) ceil((Carbon::parse($b, 'UTC')->timestamp - $day->timestamp) / 60);

                return $e > 0 && $s < 1440 ? [max(0, $s), min(1440, $e)] : null;
            };
            $d = ['windows' => Slots::day($week, strtolower($day->format('D'))), 'busy' => $rules['lunch'] ? [array_map(Slots::toMin(...), $rules['lunch'])] : [], 'bookings' => [], 'resource_busy' => [], 'resources' => $resources,
                'capacity' => $rules['capacity'], 'buffer' => $rules['buffer_min'], 'daily_limit' => $rules['daily_limit']];
            foreach ($bookings as $b) {
                ($r = $clip($b->starts_at, $b->ends_at)) && $d['bookings'][] = [...$r, $b->resources->pluck('id')->all()];
            }
            foreach ($blocks as $b) {
                if ($r = $clip($b->starts_at, $b->ends_at)) {
                    $b->resource_id ? $d['resource_busy'][$b->resource_id][] = $r : $d['busy'][] = $r;
                }
            }
            foreach ($google as $g) {
                ($r = $clip($g->starts_at, $g->ends_at)) && $d['busy'][] = $r;
            }
            $out[$day->format('Y-m-d')] = $d;
        }

        return $out;
    }

    private static function date(Workshop $w, string $ymd): Carbon
    {
        try {
            return Carbon::createFromFormat('!Y-m-d', $ymd, $w->timezone);
        } catch (Throwable) {
            throw new TrackingException('invalid_date', 'Data inválida.', 422);
        }
    }

    /** Minuto do dia a partir do qual o horário pode ser oferecido. */
    private static function notBefore(Workshop $w, Carbon $day, bool $staff): int
    {
        return (int) max(0, ceil((now()->addHours($staff ? 0 : $w->rules()['min_notice_hours'])->timestamp - $day->timestamp) / 60));
    }

    /** Horários livres de um período (até 31 dias). Dia sem horário volta com lista vazia. */
    public function availability(Workshop $w, Service $s, string $from, int $n, bool $staff = false, ?int $except = null): array
    {
        $rules = $w->rules();
        $day = self::date($w, $from);
        $today = Carbon::now($w->timezone)->startOfDay();
        $last = $today->copy()->addDays($staff ? 365 : $rules['max_days']);
        $out = [];
        foreach ($this->days($w, $day, max(1, min(31, $n)), $except) as $ymd => $state) {
            $d = self::date($w, $ymd);
            $out[$ymd] = $d->lt($today) || $d->gt($last) ? [] : array_map(Slots::fmt(...), Planner::starts($state, $s->duration_min, $s->needs ?? [], $rules['step_min'], self::notBefore($w, $d, $staff)));
        }

        return $out;
    }

    /** Confere e reserva dentro da transação. Devolve [início, fim, recursos]. */
    private function claim(Workshop $w, Service $s, string $date, string $time, bool $staff, ?int $except = null): array
    {
        $day = self::date($w, $date);
        $rules = $w->rules();
        if (! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) || $day->gt(Carbon::now($w->timezone)->startOfDay()->addDays($staff ? 365 : $rules['max_days']))) {
            throw new TrackingException('invalid_time', 'Escolha um dia e um horário da lista.', 422);
        }
        Workshop::whereKey($w->id)->lockForUpdate()->first();     // quem chegar depois espera e recalcula
        $state = $this->days($w, $day, 1, $except)[$day->format('Y-m-d')];
        $picked = Planner::reserve($state, Slots::toMin($time), $s->duration_min, $s->needs ?? [], self::notBefore($w, $day, $staff));
        // O site só aceita os horários que ele mesmo oferece; a oficina pode encaixar em qualquer minuto livre
        $offered = $staff || in_array(Slots::toMin($time), Planner::starts($state, $s->duration_min, $s->needs ?? [], $rules['step_min']), true);
        if ($picked === null || ! $offered) {
            throw new TrackingException('slot_taken', 'Este horário não está mais livre. Escolha outro.', 409);
        }
        $start = Carbon::createFromFormat('!Y-m-d H:i', $day->format('Y-m-d')." {$time}", $w->timezone)->utc();

        return [$start, $start->copy()->addMinutes($s->duration_min), $picked];
    }

    // ------------------------------------------------------------------ pedido

    /** Pedido do site (com ou sem conta) ou marcação feita pela oficina. O mesmo request_key devolve o pedido já criado. */
    public function create(Workshop $w, array $d, ?User $u, bool $staff = false): Booking
    {
        if (! $staff && ! $this->bookable($w)) {
            throw new TrackingException('booking_off', 'Esta oficina não está recebendo agendamentos pelo site agora.', 422);
        }
        if ($old = Booking::where('workshop_id', $w->id)->where('request_key', $d['request_key'])->first()) {
            return $old;
        }
        $s = $this->service($w, (int) $d['service_id'], $staff);
        $phone = MeCatalog::phone($d['phone']) ?? throw new TrackingException('invalid_phone', 'Telefone inválido. Informe com DDD, por exemplo (61) 99999-9999.', 422);
        $zap = empty($d['whatsapp']) ? null : (MeCatalog::phone($d['whatsapp']) ?? throw new TrackingException('invalid_phone', 'WhatsApp inválido. Informe com DDD.', 422));
        $hash = MeCatalog::hash('phone', $phone);
        // Lê o Google antes de reservar. Se ele falhar, vale o banco, mas ninguém confirma no escuro: o pedido espera a oficina
        $auto = $this->agenda->fresh($w->id) !== false && $w->rules()['auto_confirm'] || $staff;

        $b = DB::transaction(function () use ($w, $s, $d, $u, $staff, $phone, $zap, $hash, $auto) {
            Workshop::whereKey($w->id)->lockForUpdate()->first();
            if ($old = Booking::where('workshop_id', $w->id)->where('request_key', $d['request_key'])->first()) {
                return $old;                                      // segundo toque no botão, que esperou o primeiro terminar
            }
            [$start, $end, $resources] = $this->claim($w, $s, $d['date'], $d['time'], $staff);
            if (! $staff && Booking::where('workshop_id', $w->id)->where('phone_hash', $hash)->whereIn('status', ['pending', 'confirmed'])->where('starts_at', '>', now())->count() >= (int) config('onibus.mecanicos.max_active_bookings')) {
                throw new TrackingException('too_many_bookings', 'Já existem agendamentos abertos com este telefone nesta oficina. Conclua ou cancele um antes de pedir outro.', 422);
            }
            $code = MeCatalog::code();
            $b = Booking::create(['code' => $code, 'token_hash' => hash('sha256', self::token($code)), 'request_key' => $d['request_key'], 'workshop_id' => $w->id, 'service_id' => $s->id, 'category_id' => $s->category_id, 'service_name' => $s->name,
                'customer_user_id' => $staff ? null : $u?->id, 'customer_name' => MeCatalog::clean($d['name'], 100), 'customer_phone' => $phone, 'phone_hash' => $hash, 'customer_whatsapp' => $zap, 'customer_email' => $d['email'] ?? null,
                'vehicle_make' => MeCatalog::clean($d['vehicle_make'] ?? null, 40), 'vehicle_model' => MeCatalog::clean($d['vehicle_model'] ?? null, 60), 'vehicle_year' => $d['vehicle_year'] ?? null,
                'vehicle_plate' => empty($d['vehicle_plate']) ? null : strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $d['vehicle_plate'])), 'vehicle_km' => $d['vehicle_km'] ?? null,
                'problem' => MeCatalog::clean($d['problem'] ?? null, 1000), 'notes' => MeCatalog::clean($d['notes'] ?? null, 600), 'starts_at' => $start, 'ends_at' => $end, 'status' => $auto ? 'confirmed' : 'pending', 'source' => $staff ? 'panel' : 'site',
                'confirmed_at' => $auto ? now() : null, 'consent_at' => $staff ? null : now()]);
            $b->resources()->sync($resources);
            $this->history($b, $staff ? 'workshop' : 'customer', 'created', null, $u?->id);

            return $b;
        });
        $b->setRelation('workshop', $w);
        if (! $b->wasRecentlyCreated) {
            return $b;
        }
        $auto && $this->mirror($b);
        $staff || $this->notifier->booking($b, $auto ? 'confirmed' : 'received', 'customer');

        return $b;
    }

    /** Link de acompanhamento: refeito a partir do código e da chave do servidor, nunca guardado aberto. */
    public static function token(string $code): string
    {
        return MeCatalog::hash('token', $code);
    }

    public function byToken(string $token): Booking
    {
        return Booking::with('workshop.municipality', 'events')->where('token_hash', hash('sha256', $token))->first() ?? throw new TrackingException('not_found', 'Agendamento não encontrado. Confira o link.', 404);
    }

    private function history(Booking $b, string $actor, string $action, ?string $note, ?int $userId): void
    {
        BookingEvent::create(['booking_id' => $b->id, 'user_id' => $userId, 'actor' => $actor, 'action' => $action, 'note' => $note ? mb_substr($note, 0, 300) : null, 'created_at' => now()]);
    }

    private function mirror(Booking $b): void
    {
        $this->agenda->queue($b);
        $b->sync_status === 'pending' && SyncBooking::dispatch($b->id);
    }

    // ------------------------------------------------------------------ ações da oficina

    public function act(Workshop $w, int $id, string $action, ?string $reason, User $by): Booking
    {
        [$from, $to] = self::MOVES[$action];
        $reason = MeCatalog::clean($reason, 300);
        if (in_array($action, ['refuse', 'cancel'], true) && ! $reason) {
            throw new TrackingException('reason_required', 'Escreva o motivo: o cliente vê este texto.', 422);
        }
        $action === 'confirm' && $this->agenda->fresh($w->id);
        $b = DB::transaction(function () use ($w, $id, $action, $from, $to, $reason, $by) {
            Workshop::whereKey($w->id)->lockForUpdate()->first();
            $b = Booking::where('workshop_id', $w->id)->lockForUpdate()->findOrFail($id);
            if (! in_array($b->status, $from, true)) {
                throw new TrackingException('invalid_move', 'Este agendamento está como "'.MeCatalog::BOOKING_STATUS[$b->status].'" e não aceita essa ação.', 409);
            }
            if ($action === 'no_show' && $b->starts_at->isFuture()) {
                throw new TrackingException('too_early', 'Só dá para marcar falta depois do horário.', 422);
            }
            if ($action === 'confirm') {
                $this->recheck($w, $b);
            }
            $b->update(['status' => $to] + match ($action) {
                'confirm' => ['confirmed_at' => now()], 'complete' => ['done_at' => now()], 'refuse', 'cancel' => ['reason' => $reason, 'closed_by' => 'workshop'], default => []
            });
            $this->history($b, 'workshop', $action, $reason, $by->id);

            return $b;
        });
        $b->setRelation('workshop', $w);
        if ($action !== 'refuse') {
            $this->mirror($b);
        }
        if ($event = ['confirm' => 'confirmed', 'refuse' => 'refused', 'cancel' => 'cancelled', 'complete' => 'done'][$action] ?? null) {
            $this->notifier->booking($b, $event, 'workshop');
        }
        $this->audit->log("mecanicos.booking_{$action}", $b, [], $by->id);

        return $b;
    }

    /** Antes de confirmar, confere de novo: horário já passou, bloqueio, compromisso do Google ou vaga tomada. */
    private function recheck(Workshop $w, Booking $b): void
    {
        if ($b->starts_at->isPast()) {
            throw new TrackingException('slot_past', 'O horário pedido já passou. Remarque ou recuse.', 409);
        }
        $local = $b->starts_at->copy()->tz($w->timezone);
        $state = $this->days($w, $local->copy()->startOfDay(), 1, $b->id)[$local->format('Y-m-d')];
        $needs = $b->resources()->pluck('kind')->countBy()->all();
        $picked = Planner::reserve($state, $local->hour * 60 + $local->minute, (int) $b->starts_at->diffInMinutes($b->ends_at), $needs);
        if ($picked === null) {
            throw new TrackingException('slot_conflict', 'Este horário entrou em conflito com um bloqueio, com outro atendimento ou com um compromisso do Google Agenda. Remarque ou recuse.', 409);
        }
        $b->resources()->sync($picked);
    }

    /** Novo horário. Pela oficina, vale na hora; pelo cliente, volta a aguardar confirmação (salvo confirmação automática). */
    public function reschedule(Workshop $w, Booking $b, string $date, string $time, string $actor, ?User $by): Booking
    {
        $staff = $actor === 'workshop';
        if (! $staff) {
            $this->assertWindow($w, $b, 'remarcar');
        }
        $auto = $this->agenda->fresh($w->id) !== false && $w->rules()['auto_confirm'] || $staff;
        $b = DB::transaction(function () use ($w, $b, $date, $time, $staff, $auto, $actor, $by) {
            Workshop::whereKey($w->id)->lockForUpdate()->first();
            $b = Booking::where('workshop_id', $w->id)->lockForUpdate()->findOrFail($b->id);
            if (! in_array($b->status, ['pending', 'confirmed'], true)) {
                throw new TrackingException('invalid_move', 'Este agendamento não pode mais ser remarcado.', 409);
            }
            $s = $b->service ?? throw new TrackingException('invalid_service', 'O serviço deste agendamento não existe mais. Cancele e faça outro.', 422);
            [$start, $end, $resources] = $this->claim($w, $s, $date, $time, $staff, $b->id);
            $before = $b->starts_at->copy()->tz($w->timezone)->format('d/m/Y H:i');
            $b->update(['starts_at' => $start, 'ends_at' => $end, 'status' => $auto ? 'confirmed' : 'pending', 'confirmed_at' => $auto ? ($b->confirmed_at ?? now()) : null, 'reminded_at' => null]);
            $b->resources()->sync($resources);
            $this->history($b, $actor, 'rescheduled', "Antes: {$before}", $by?->id);

            return $b;
        });
        $b->setRelation('workshop', $w);
        $this->mirror($b);
        $this->notifier->booking($b, 'rescheduled', $actor);

        return $b;
    }

    /** Aceita o horário que a oficina mudou direto no Google, se ele couber na agenda. */
    public function acceptExternal(Workshop $w, int $id, User $by): Booking
    {
        $b = Booking::where('workshop_id', $w->id)->where('sync_status', 'conflict')->findOrFail($id);
        $s = $b->external_starts_at?->copy()->tz($w->timezone) ?? throw new TrackingException('no_change', 'O compromisso foi apagado no Google. Cancele aqui também ou refaça o compromisso lá.', 409);

        return $this->reschedule($w, $b, $s->format('Y-m-d'), $s->format('H:i'), 'workshop', $by);
    }

    // ------------------------------------------------------------------ cliente

    private function assertWindow(Workshop $w, Booking $b, string $verb): void
    {
        $hours = $w->rules()['cancel_hours'];
        if ($b->status === 'confirmed' && $b->starts_at->lt(now()->addHours($hours))) {
            throw new TrackingException('too_late', "Pelo site dá para {$verb} até {$hours} h antes. Fale com a oficina.", 422);
        }
    }

    public function cancelByCustomer(Booking $b, ?string $reason, ?User $u): Booking
    {
        $w = $b->workshop;
        $this->assertWindow($w, $b, 'cancelar');
        DB::transaction(function () use ($b, $reason, $u) {
            $fresh = Booking::lockForUpdate()->findOrFail($b->id);
            if (! in_array($fresh->status, ['pending', 'confirmed'], true)) {
                throw new TrackingException('invalid_move', 'Este agendamento não pode mais ser cancelado.', 409);
            }
            $b->update(['status' => 'cancelled', 'closed_by' => 'customer', 'reason' => MeCatalog::clean($reason, 300)]);
            $this->history($b, 'customer', 'cancel', $b->reason, $u?->id);
        });
        $this->mirror($b);
        $this->notifier->booking($b, 'cancelled', 'customer');

        return $b;
    }

    /** Guarda na conta um agendamento feito sem login (quem tem o link é quem pediu). */
    public function attach(Booking $b, User $u): void
    {
        if ($b->customer_user_id !== null && $b->customer_user_id !== $u->id) {
            throw new TrackingException('already_linked', 'Este agendamento já está em outra conta.', 409);
        }
        $b->update(['customer_user_id' => $u->id]);
    }

    /** LGPD: apaga os dados do cliente de um agendamento encerrado; ficam só serviço, data e situação. */
    public function anonymize(Booking $b): void
    {
        if (in_array($b->status, Booking::HOLDS, true)) {
            throw new TrackingException('still_open', 'Cancele o agendamento antes de apagar os dados.', 409);
        }
        $b->update(['customer_name' => null, 'customer_phone' => null, 'phone_hash' => null, 'customer_whatsapp' => null, 'customer_email' => null, 'vehicle_plate' => null, 'vehicle_km' => null, 'problem' => null, 'notes' => null,
            'reason' => null, 'customer_user_id' => null, 'anonymized_at' => now()]);
        BookingEvent::where('booking_id', $b->id)->update(['note' => null]);
        if ($b->google_event_id) {
            // O compromisso também sai do Google Agenda da oficina
            $b->update(['sync_status' => 'pending', 'sync_attempts' => 0]);
            SyncBooking::dispatch($b->id);
        }
    }

    // ------------------------------------------------------------------ rotinas

    /** Lembrete um dia antes, uma vez. */
    public function remind(): int
    {
        $list = Booking::with('workshop')->where('status', 'confirmed')->whereNull('reminded_at')->whereBetween('starts_at', [now()->addHours(2), now()->addHours(24)])->limit(500)->get();
        foreach ($list as $b) {
            if (Booking::whereKey($b->id)->whereNull('reminded_at')->update(['reminded_at' => now()])) {
                $this->notifier->booking($b, 'reminder', 'system');
            }
        }

        return $list->count();
    }

    /** Pedido que ninguém respondeu até a hora marcada é encerrado e o cliente fica sabendo. */
    public function expire(): int
    {
        $list = Booking::with('workshop')->where('status', 'pending')->where('starts_at', '<', now())->limit(500)->get();
        foreach ($list as $b) {
            $b->update(['status' => 'cancelled', 'closed_by' => 'system', 'reason' => 'A oficina não respondeu a tempo.']);
            $this->history($b, 'system', 'cancel', $b->reason, null);
            $this->mirror($b);
            $this->notifier->booking($b, 'cancelled', 'system');
        }

        return $list->count();
    }

    public function purgeOld(): int
    {
        $list = Booking::whereNull('anonymized_at')->whereNotIn('status', Booking::HOLDS)->where('ends_at', '<', now()->subDays((int) config('onibus.mecanicos.booking_retention_days')))->limit(1000)->get();
        $list->each(fn (Booking $b) => $this->anonymize($b));

        return $list->count();
    }
}
