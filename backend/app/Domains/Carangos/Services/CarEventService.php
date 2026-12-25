<?php

namespace App\Domains\Carangos\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Administration\Services\PrepublishModeration;
use App\Domains\Carangos\Models\CarEvent;
use App\Domains\Carangos\Models\CarEventUpdate;
use App\Domains\Carangos\Support\EventCatalog;
use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Identity\Models\User;
use App\Domains\Messenger\Events\MessengerEvent;
use App\Domains\Tracking\Exceptions\TrackingException;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Agenda dos Antigos. Todo evento novo passa pela moderação (moderador/editor publica direto).
 * Mudança de data ou local num evento publicado vira atualização no feed e avisa quem marcou
 * "Vou"; mudança de texto volta para a moderação. Cancelado continua visível com aviso.
 */
class CarEventService
{
    public const WITH = ['photos', 'municipality:id,name,uf', 'region:id,name'];

    public function __construct(private readonly AuditLogger $audit, private readonly PrepublishModeration $moderation) {}

    private function fail(string $code, string $msg, int $status = 422): never
    {
        throw new TrackingException($code, $msg, $status);
    }

    private function trusted(User $u): bool
    {
        // Análise prévia desligada no painel: todo mundo publica direto
        return ! $this->moderation->on('carangos_events') || $u->hasRole(RoleSlug::Moderator, RoleSlug::NewsEditor, RoleSlug::SuperAdmin);
    }

    // Feed público

    public function agenda(array $f, int $perPage = 20): LengthAwarePaginator
    {
        $now = CarbonImmutable::now();
        $q = CarEvent::visible()->with(self::WITH);
        match ($f['when'] ?? 'upcoming') {
            'past' => $q->where('starts_at', '<', $now->subHours(6))->orderByDesc('starts_at'),
            'weekend' => $q->whereBetween('starts_at', $this->weekend($now))->orderBy('starts_at'),
            'month' => $q->whereBetween('starts_at', [$now->subHours(6), $now->addDays(30)])->orderBy('starts_at'),
            default => $q->where(fn ($w) => $w->where('starts_at', '>=', $now->subHours(6))->orWhere('ends_at', '>=', $now))->orderBy('starts_at'),
        };
        $q->when($f['municipality_id'] ?? null, fn ($q, $v) => $q->where('municipality_id', $v))
            ->when($f['kind'] ?? null, fn ($q, $v) => $q->where('kind', $v))
            ->when($f['theme'] ?? null, fn ($q, $v) => $q->whereJsonContains('themes', $v))
            ->when($f['free'] ?? null, fn ($q) => $q->where('free', true));

        return $q->paginate(min(50, $perPage));
    }

    /** Sábado 00:00 até domingo 23:59 deste fim de semana (se já é fim de semana, a partir de hoje). */
    public function weekend(CarbonImmutable $now): array
    {
        $dow = $now->dayOfWeek;   // 0 = domingo … 6 = sábado
        $start = $dow === 0 || $dow === 6 ? $now->startOfDay() : $now->addDays(6 - $dow)->startOfDay();
        $end = $dow === 0 ? $now->endOfDay() : $now->addDays(7 - $dow)->endOfDay();

        return [$start, $end];
    }

    /** "Novidades": eventos recém-divulgados e atualizações dos organizadores, do mais novo para o mais antigo. */
    public function feed(int $limit = 30): array
    {
        $events = CarEvent::visible()->where('starts_at', '>=', now()->subDays(2))->with(self::WITH)->latest('published_at')->limit($limit)->get();
        $updates = CarEventUpdate::whereHas('event', fn ($e) => $e->visible()->where('starts_at', '>=', now()->subDays(2)))
            ->latest('created_at')->limit($limit)->get();
        $byId = CarEvent::with(self::WITH)->whereIn('id', $updates->pluck('car_event_id'))->get()->keyBy('id');

        return collect()
            ->merge($events->map(fn ($e) => ['type' => 'event', 'at' => $e->published_at?->toIso8601String(), 'event' => $e->card(), 'update' => null]))
            ->merge($updates->filter(fn ($u) => isset($byId[$u->car_event_id]))->map(fn ($u) => ['type' => 'update', 'at' => $u->created_at?->toIso8601String(), 'event' => $byId[$u->car_event_id]->card(), 'update' => $u->toApiArray()]))
            ->sortByDesc('at')->take($limit)->values()->all();
    }

    // Organizador

    public function create(User $u, array $d): CarEvent
    {
        if (empty($d['accept_terms'])) {
            $this->fail('terms_required', 'Confirme que o evento é real, legal e que você pode divulgá-lo.');
        }
        $key = "carango-event:{$u->id}";
        if (RateLimiter::tooManyAttempts($key, (int) config('onibus.carangos.events_per_day'))) {
            $this->fail('too_many', 'Você já divulgou muitos eventos hoje. Tente amanhã.', 429);
        }
        $e = new CarEvent(['user_id' => $u->id, 'slug' => 'evento', 'status' => 'pending']);
        $e->fill($this->clean($d));
        $this->check($e);
        $e->slug = $e->makeSlug();
        if ($this->trusted($u)) {
            $e->status = 'published';
            $e->published_at = now();
        }
        $e->save();
        RateLimiter::hit($key, 86400);

        return $e;
    }

    public function update(User $u, CarEvent $e, array $d): CarEvent
    {
        $this->owns($u, $e);
        if ($e->status === 'cancelled') {
            $this->fail('cancelled', 'Evento cancelado não pode ser editado.');
        }
        $before = ['when' => $e->starts_at?->format('d/m H:i'), 'venue' => $e->venue, 'address' => $e->address, 'text' => [$e->title, $e->summary, $e->body]];
        $e->fill($this->clean($d));
        $this->check($e);
        $e->slug = $e->makeSlug();
        $changes = [];
        if ($before['when'] !== $e->starts_at?->format('d/m H:i')) {
            $changes[] = 'nova data: '.$e->starts_at->format('d/m \à\s H\hi');
        }
        if ($before['venue'] !== $e->venue || $before['address'] !== $e->address) {
            $changes[] = 'novo local: '.trim($e->venue.($e->address ? ", {$e->address}" : ''));
        }
        if ($e->status === 'published' && ! $this->trusted($u) && $before['text'] !== [$e->title, $e->summary, $e->body]) {
            $e->status = 'pending';   // texto novo volta para a moderação
        }
        if ($e->status === 'rejected') {
            $e->status = 'pending';
            $e->rejection_reason = null;
        }
        if ($e->status === 'pending' && $this->trusted($u)) {
            $e->status = 'published';
            $e->published_at ??= now();
        }
        $e->save();
        if ($changes && $e->status === 'published') {
            $this->postUpdate($u, $e, 'changed', 'Mudança: '.implode('; ', $changes).'.');
        }

        return $e;
    }

    public function postUpdate(User $u, CarEvent $e, string $kind, string $body): CarEventUpdate
    {
        $this->owns($u, $e);
        if ($e->status !== 'published') {
            $this->fail('invalid_status', 'Só eventos publicados recebem atualizações.');
        }
        $body = Str::limit(trim(strip_tags($body)), 1000, '');
        if ($b = EventCatalog::block($body)) {
            $this->fail($b['code'], $b['message']);
        }
        $up = CarEventUpdate::create(['car_event_id' => $e->id, 'kind' => $kind, 'body' => $body]);
        if ($kind === 'cancelled') {
            $e->update(['status' => 'cancelled', 'cancel_reason' => Str::limit($body, 255, ''), 'featured_until' => null]);
        }
        $this->notifyGoing($e, $up);

        return $up;
    }

    public function cancel(User $u, CarEvent $e, string $reason): CarEvent
    {
        if ($e->status === 'pending' || $e->status === 'rejected') {
            $this->owns($u, $e);
            $e->update(['status' => 'cancelled', 'cancel_reason' => Str::limit($reason, 255, '')]);

            return $e;
        }
        $this->postUpdate($u, $e, 'cancelled', 'Evento cancelado: '.$reason);

        return $e->refresh();
    }

    /** Avisa quem marcou "Vou" pelo canal privado (tempo real). Em lotes, sem bloquear a resposta. */
    private function notifyGoing(CarEvent $e, CarEventUpdate $up): void
    {
        DB::table('car_event_rsvps')->where('car_event_id', $e->id)->orderBy('user_id')
            ->chunk((int) config('onibus.carangos.event_notify_chunk'), function ($rows) use ($e, $up) {
                rescue(fn () => event(new MessengerEvent('carangos.event_update', ['event_id' => $e->id, 'title' => $e->title, 'kind' => $up->kind, 'body' => $up->body], $rows->pluck('user_id')->all())), report: false);
            });
    }

    public function rsvp(User $u, CarEvent $e, bool $going, bool $exhibiting): array
    {
        if ($e->status !== 'published') {
            $this->fail('unavailable', 'Este evento não está aberto para confirmação.', 410);
        }
        $q = DB::table('car_event_rsvps')->where('user_id', $u->id)->where('car_event_id', $e->id);
        if ($going) {
            DB::table('car_event_rsvps')->updateOrInsert(['user_id' => $u->id, 'car_event_id' => $e->id], ['exhibiting' => $exhibiting && $e->exhibitors_welcome, 'created_at' => now()]);
        } else {
            $q->delete();
        }
        $count = DB::table('car_event_rsvps')->where('car_event_id', $e->id)->count();
        $e->update(['going_count' => $count]);

        return ['going' => $going, 'exhibiting' => $going && $exhibiting && $e->exhibitors_welcome, 'going_count' => $count];
    }

    // Moderação

    public function approve(User $mod, CarEvent $e): CarEvent
    {
        $e->update(['status' => 'published', 'rejection_reason' => null, 'published_at' => $e->published_at ?? now()]);
        $this->audit->log('carangos.event_approved', $e, [], $mod->id);

        return $e;
    }

    public function reject(User $mod, CarEvent $e, string $reason): CarEvent
    {
        $e->update(['status' => 'rejected', 'rejection_reason' => Str::limit($reason, 255, ''), 'featured_until' => null]);
        $this->audit->log('carangos.event_rejected', $e, ['reason' => $reason], $mod->id);

        return $e;
    }

    public function feature(User $mod, CarEvent $e, ?int $days): CarEvent
    {
        $e->update(['featured_until' => $days ? now()->addDays($days) : null]);
        $this->audit->log('carangos.event_featured', $e, ['days' => $days], $mod->id);

        return $e;
    }

    /** Arquivo de calendário (.ics) para "Salvar na agenda" no celular. */
    public function ics(CarEvent $e): string
    {
        $fmt = fn ($d) => $d->copy()->utc()->format('Ymd\THis\Z');
        $esc = fn (?string $s) => str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\;', '\,', '\n', '\n'], (string) $s);
        $url = rtrim((string) config('onibus.carangos_frontend_url'), '/')."/antigos/evento/{$e->slug}-{$e->id}";
        $end = $e->ends_at ?? $e->starts_at->copy()->addHours(4);
        $lines = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Daquebrada//Agenda dos Antigos//PT', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH', 'BEGIN:VEVENT',
            "UID:car-event-{$e->id}@daquebrada.app.br", 'DTSTAMP:'.$fmt(now()), 'DTSTART:'.$fmt($e->starts_at), 'DTEND:'.$fmt($end),
            'SUMMARY:'.$esc($e->title), 'LOCATION:'.$esc(trim($e->venue.($e->address ? ", {$e->address}" : '').', '.$e->municipality?->name)),
            'DESCRIPTION:'.$esc($e->summary."\n\n".$url), "URL:{$url}", 'STATUS:'.($e->status === 'cancelled' ? 'CANCELLED' : 'CONFIRMED'), 'END:VEVENT', 'END:VCALENDAR',
        ];

        return implode("\r\n", array_map(fn ($l) => $this->fold($l), $lines))."\r\n";
    }

    /** Dobra linhas longas em até 75 octetos sem quebrar caractere acentuado (RFC 5545). */
    private function fold(string $line): string
    {
        $out = '';
        $len = 0;
        foreach (mb_str_split($line) as $ch) {
            $b = strlen($ch);
            if ($len + $b > 74) {
                $out .= "\r\n ";
                $len = 1;
            }
            $out .= $ch;
            $len += $b;
        }

        return $out;
    }

    private function owns(User $u, CarEvent $e): void
    {
        if ($e->user_id !== $u->id && ! $this->trusted($u)) {
            $this->fail('not_found', 'Evento não encontrado.', 404);
        }
    }

    private function check(CarEvent $e): void
    {
        $now = now();
        if (! $e->exists || $e->isDirty('starts_at')) {
            if ($e->starts_at->lt($now->copy()->subHour())) {
                $this->fail('past_date', 'A data do evento já passou.');
            }
            if ($e->starts_at->gt($now->copy()->addDays((int) config('onibus.carangos.event_max_days_ahead')))) {
                $this->fail('too_far', 'Divulgue eventos com até um ano de antecedência.');
            }
        }
        if ($e->ends_at && ($e->ends_at->lt($e->starts_at) || $e->ends_at->gt($e->starts_at->copy()->addDays(7)))) {
            $this->fail('invalid_end', 'O término precisa ser depois do início e em até 7 dias.');
        }
        if ($b = EventCatalog::block($e->title, $e->summary, $e->body, (string) $e->entry_info, $e->venue)) {
            $this->fail($b['code'], $b['message']);
        }
        if ($e->organizer_url && ! preg_match('~^https://[^\s]+$~i', $e->organizer_url)) {
            $this->fail('invalid_url', 'O site ou perfil do organizador precisa começar com https://');
        }
        $e->themes = array_values(array_intersect($e->themes ?? [], array_keys(EventCatalog::THEMES)));
    }

    private function clean(array $d): array
    {
        $out = [];
        foreach (['kind', 'themes', 'starts_at', 'ends_at', 'municipality_id', 'administrative_region_id', 'free', 'exhibitors_welcome', 'organizer_url'] as $k) {
            if (array_key_exists($k, $d)) {
                $out[$k] = $d[$k];
            }
        }
        foreach (['title' => 120, 'summary' => 280, 'body' => 5000, 'venue' => 120, 'address' => 160, 'entry_info' => 120, 'organizer' => 80] as $k => $n) {
            if (array_key_exists($k, $d)) {
                $out[$k] = $d[$k] === null ? null : Str::limit(trim(strip_tags((string) $d[$k])), $n, '');
            }
        }
        foreach (['lat', 'lng'] as $k) {
            if (array_key_exists($k, $d)) {
                $out[$k] = $d[$k] === null ? null : round((float) $d[$k], 6);   // lugar público: ponto exato
            }
        }

        return $out;
    }
}
