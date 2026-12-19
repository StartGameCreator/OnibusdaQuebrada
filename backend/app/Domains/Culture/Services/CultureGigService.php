<?php

namespace App\Domains\Culture\Services;

use App\Domains\Culture\Models\CultureBooking;
use App\Domains\Culture\Models\CultureProfile;
use App\Domains\Culture\Models\CultureShow;
use App\Domains\Identity\Models\User;
use App\Domains\Messenger\Events\MessengerEvent;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/** Agenda de shows do artista e pedidos de orçamento (contratação). */
class CultureGigService
{
    public function __construct(private readonly CultureProfileService $profiles) {}

    private function fail(string $code, string $msg, int $status = 422): never
    {
        throw new TrackingException($code, $msg, $status);
    }

    private function notify(string $name, array $payload, array $ids): void
    {
        rescue(fn () => event(new MessengerEvent($name, $payload, array_values(array_filter($ids)))), report: false);
    }

    public function myProfile(User $u): CultureProfile
    {
        $this->profiles->requireMember($u);
        $p = CultureProfile::where('user_id', $u->id)->first();
        if (! $p) {
            $this->fail('profile_required', 'Crie seu perfil de artista primeiro.', 409);
        }
        if ($p->status !== 'active') {
            $this->fail('suspended', 'Este perfil foi suspenso pela moderação.', 403);
        }

        return $p;
    }

    public function saveShow(User $u, array $d, ?CultureShow $show = null): CultureShow
    {
        $p = $this->myProfile($u);
        if ($show && $show->culture_profile_id !== $p->id) {
            $this->fail('not_found', 'Show não encontrado.', 404);
        }
        if (! empty($d['ticket_url']) && ! preg_match('~^https://[^\s]+$~i', $d['ticket_url'])) {
            $this->fail('invalid_url', 'O link do ingresso precisa começar com https://');
        }
        $attrs = [
            'title' => Str::limit(strip_tags($d['title']), 120, ''), 'starts_at' => $d['starts_at'], 'venue' => Str::limit(strip_tags($d['venue']), 120, ''),
            'address' => isset($d['address']) ? Str::limit(strip_tags($d['address']), 160, '') : null, 'municipality_id' => $d['municipality_id'],
            'administrative_region_id' => $d['administrative_region_id'] ?? null, 'lat' => isset($d['lat']) ? round((float) $d['lat'], 6) : null, 'lng' => isset($d['lng']) ? round((float) $d['lng'], 6) : null,
            'free' => (bool) ($d['free'] ?? false), 'ticket_info' => isset($d['ticket_info']) ? Str::limit(strip_tags($d['ticket_info']), 120, '') : null, 'ticket_url' => $d['ticket_url'] ?? null,
        ];
        if (! $show && now()->parse($d['starts_at'])->lt(now()->subHour())) {
            $this->fail('past_date', 'A data do show já passou.');
        }
        $notifyChange = $show && $show->status === 'published' && ($show->starts_at->ne(now()->parse($d['starts_at'])) || $show->venue !== $attrs['venue']);
        if ($show) {
            $show->update($attrs);
        } else {
            $show = CultureShow::create([...$attrs, 'culture_profile_id' => $p->id]);
        }
        if ($notifyChange) {
            $this->notify('cultura.show_changed', ['show_id' => $show->id, 'title' => $show->title], DB::table('culture_show_rsvps')->where('culture_show_id', $show->id)->pluck('user_id')->all());
        }

        return $show;
    }

    public function cancelShow(User $u, CultureShow $show): CultureShow
    {
        $p = $this->myProfile($u);
        if ($show->culture_profile_id !== $p->id) {
            $this->fail('not_found', 'Show não encontrado.', 404);
        }
        $show->update(['status' => 'cancelled']);
        $this->notify('cultura.show_cancelled', ['show_id' => $show->id, 'title' => $show->title], DB::table('culture_show_rsvps')->where('culture_show_id', $show->id)->pluck('user_id')->all());

        return $show;
    }

    public function rsvp(User $u, CultureShow $show, bool $going): array
    {
        $this->profiles->requireMember($u);
        if ($show->status !== 'published' || $show->starts_at->lt(now()->subHours(5))) {
            $this->fail('unavailable', 'Este show não está aberto para confirmação.', 410);
        }
        $q = DB::table('culture_show_rsvps')->where('user_id', $u->id)->where('culture_show_id', $show->id);
        $going ? DB::table('culture_show_rsvps')->insertOrIgnore(['user_id' => $u->id, 'culture_show_id' => $show->id, 'created_at' => now()]) : $q->delete();
        $count = DB::table('culture_show_rsvps')->where('culture_show_id', $show->id)->count();
        $show->update(['going_count' => $count]);

        return ['going' => $going, 'going_count' => $count];
    }

    // Orçamentos

    public function requestBooking(User $u, CultureProfile $p, array $d): CultureBooking
    {
        $this->profiles->requireAdult($u, 'Pedir orçamento de show');
        if (! $p->hireable() || $p->status !== 'active') {
            $this->fail('not_hireable', 'Este perfil não está recebendo pedidos de show agora.', 422);
        }
        if ($p->user_id === $u->id) {
            $this->fail('own_profile', 'Esse perfil é seu.');
        }
        $key = "culture-booking:{$u->id}";
        if (RateLimiter::tooManyAttempts($key, (int) config('onibus.cultura.bookings_per_day'))) {
            $this->fail('slow_down', 'Você já pediu muitos orçamentos hoje. Tente amanhã.', 429);
        }
        RateLimiter::hit($key, 86400);
        $b = CultureBooking::create([
            'culture_profile_id' => $p->id, 'user_id' => $u->id, 'event_type' => $d['event_type'], 'event_date' => $d['event_date'], 'municipality_id' => $d['municipality_id'],
            'venue' => isset($d['venue']) ? Str::limit(strip_tags($d['venue']), 120, '') : null, 'audience' => $d['audience'] ?? null, 'duration_min' => $d['duration_min'] ?? null,
            'budget_cents' => $d['budget_cents'] ?? null, 'message' => Str::limit(strip_tags($d['message']), 2000, ''), 'contact_name' => Str::limit(strip_tags($d['contact_name']), 80, ''),
            'contact_phone' => isset($d['contact_phone']) ? preg_replace('/\D+/', '', $d['contact_phone']) : null, 'contact_email' => $d['contact_email'] ?? null,
        ]);
        $this->notify('cultura.booking', ['booking_id' => $b->id], [$p->user_id]);

        return $b;
    }

    /** Resposta do artista: aceito (com valor), recuso ou só respondo. */
    public function reply(User $u, CultureBooking $b, array $d): CultureBooking
    {
        $p = $this->myProfile($u);
        if ($b->culture_profile_id !== $p->id) {
            $this->fail('not_found', 'Pedido não encontrado.', 404);
        }
        if (in_array($b->status, ['cancelled'], true)) {
            $this->fail('cancelled', 'Quem pediu cancelou este pedido.');
        }
        $b->update(['status' => $d['status'], 'reply' => Str::limit(strip_tags($d['reply']), 2000, ''), 'quote_cents' => $d['quote_cents'] ?? $b->quote_cents, 'replied_at' => now(), 'read_at' => $b->read_at ?? now()]);
        $this->notify('cultura.booking_reply', ['booking_id' => $b->id, 'status' => $b->status, 'name' => $p->name], [$b->user_id]);

        return $b;
    }

    public function cancelBooking(User $u, CultureBooking $b): CultureBooking
    {
        if ($b->user_id !== $u->id) {
            $this->fail('not_found', 'Pedido não encontrado.', 404);
        }
        $b->update(['status' => 'cancelled']);

        return $b;
    }
}
