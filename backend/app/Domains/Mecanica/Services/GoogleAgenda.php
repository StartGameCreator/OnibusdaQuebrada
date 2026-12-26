<?php

namespace App\Domains\Mecanica\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Identity\Models\User;
use App\Domains\Mecanica\Models\Booking;
use App\Domains\Mecanica\Models\GoogleConnection;
use App\Domains\Mecanica\Models\Workshop;
use App\Domains\Mecanica\Support\MeCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Integrations\Gemini\GoogleOAuth;
use App\Integrations\Google\GoogleApiException;
use App\Integrations\Google\WorkshopGoogleClient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Conexão Google de cada oficina e espelho da agenda. O banco é a fonte principal: o que a oficina confirma aqui vai
 * para o Google; compromissos criados lá só ocupam horário; mudança feita lá em agendamento nosso vira aviso para a
 * oficina decidir, nunca altera nada sozinha.
 */
class GoogleAgenda
{
    public function __construct(private readonly WorkshopGoogleClient $google, private readonly GoogleOAuth $oauth, private readonly AuditLogger $audit) {}

    // ------------------------------------------------------------------ conexão

    public function enabled(string $purpose): bool
    {
        return $this->google->configured() && ($purpose === 'calendar' || (bool) config('onibus.mecanicos.business_profile_enabled'));
    }

    public function authUrl(User $u, Workshop $w, string $purpose): string
    {
        if (! $this->enabled($purpose)) {
            throw new TrackingException('google_unavailable', $purpose === 'calendar' ? 'A conexão com o Google Agenda ainda não está disponível neste site.' : 'A verificação pelo Perfil da Empresa depende da liberação do Google e ainda não está disponível.', 503);
        }
        $state = Str::random(48);
        Cache::put("ai_oauth:{$state}", ['purpose' => "me_{$purpose}", 'user' => $u->id, 'workshop' => $w->id], now()->addMinutes(10));

        return $this->google->authUrl($purpose, $state);
    }

    /**
     * Volta do Google. Os tokens ficam 5 minutos em espera, criptografados; a conexão só é gravada quando a mesma pessoa,
     * com login ativo, conclui no painel (finish). Assim um link enviado por terceiro não prende a conta de ninguém.
     */
    public function receive(array $state, ?string $code, bool $denied): string
    {
        $purpose = substr((string) $state['purpose'], 3);
        $back = MeView::site("/painel/{$state['workshop']}?aba=google&google=");
        if ($denied || ! $code) {
            return $back.'cancelado';
        }
        try {
            $tok = $this->oauth->exchange($code);
        } catch (Throwable) {
            return $back.'erro';
        }
        if (! $tok['refresh_token']) {
            return $back.'sem_permissao_offline';
        }
        if (array_diff(WorkshopGoogleClient::SCOPES[$purpose], explode(' ', $tok['scope']))) {
            return $back.'escopo_negado';
        }
        $key = Str::random(48);
        Cache::put("me:oauth:{$key}", Crypt::encryptString((string) json_encode($tok + ['purpose' => $purpose, 'user' => $state['user'], 'workshop' => $state['workshop']])), now()->addMinutes(5));

        return $back."concluir&chave={$key}";
    }

    public function finish(User $u, Workshop $w, string $key): GoogleConnection
    {
        $raw = Cache::pull("me:oauth:{$key}");
        $tok = $raw ? json_decode(Crypt::decryptString($raw), true) : null;
        if (! $tok || $tok['user'] !== $u->id || $tok['workshop'] !== $w->id) {
            throw new TrackingException('oauth_expired', 'A autorização expirou. Toque em conectar de novo.', 409);
        }
        $old = GoogleConnection::where('workshop_id', $w->id)->where('purpose', $tok['purpose'])->first();
        $same = $old && $old->email_hash === MeCatalog::hash('email', (string) $tok['email']);
        $c = GoogleConnection::updateOrCreate(['workshop_id' => $w->id, 'purpose' => $tok['purpose']], ['connected_by' => $u->id, 'email' => $tok['email'], 'email_hash' => MeCatalog::hash('email', (string) $tok['email']),
            'refresh_token' => $tok['refresh_token'], 'access_token' => $tok['access_token'], 'access_expires_at' => now()->addSeconds($tok['expires_in']), 'scopes' => $tok['scope'], 'status' => 'active', 'last_error' => null]
            + ($same ? [] : ['calendar_id' => null, 'calendar_name' => null, 'sync_token' => null, 'last_sync_at' => null]));
        if (! $same && $tok['purpose'] === 'calendar') {
            DB::table('me_google_busy')->where('workshop_id', $w->id)->delete();
        }
        $this->audit->log('mecanicos.google_connected', $w, ['purpose' => $tok['purpose']], $u->id);

        return $c;
    }

    public function disconnect(Workshop $w, string $purpose, int $by): void
    {
        $c = GoogleConnection::where('workshop_id', $w->id)->where('purpose', $purpose)->first();
        if (! $c) {
            return;
        }
        // O Google retira a autorização da conta inteira: só pedimos isso quando nada mais do ecossistema usa a conta
        $shared = GoogleConnection::where('email_hash', $c->email_hash)->where('id', '!=', $c->id)->exists() || DB::table('google_accounts')->whereRaw('lower(email) = ?', [mb_strtolower((string) $c->email)])->exists()
            || DB::table('ai_credentials')->where('mode', 'google_oauth')->whereRaw('lower(google_email) = ?', [mb_strtolower((string) $c->email)])->exists();
        $shared || $this->oauth->revoke($c);
        $c->delete();
        if ($purpose === 'calendar') {
            DB::table('me_google_busy')->where('workshop_id', $w->id)->delete();
            Booking::where('workshop_id', $w->id)->whereIn('sync_status', ['pending', 'conflict', 'error'])->update(['sync_status' => 'none', 'sync_note' => null, 'external_starts_at' => null, 'external_ends_at' => null]);
        }
        $this->audit->log('mecanicos.google_disconnected', $w, ['purpose' => $purpose, 'revoked' => ! $shared], $by);
    }

    private function calendar(int $workshopId): ?GoogleConnection
    {
        return GoogleConnection::where('workshop_id', $workshopId)->where('purpose', 'calendar')->where('status', 'active')->whereNotNull('calendar_id')->first();
    }

    public function calendars(Workshop $w): array
    {
        $c = GoogleConnection::where('workshop_id', $w->id)->where('purpose', 'calendar')->first() ?? throw new TrackingException('not_connected', 'Conecte o Google Agenda primeiro.', 409);
        try {
            return $this->google->calendars($c);
        } catch (GoogleApiException $e) {
            $this->log($w->id, null, 'calendars', false, $e->getMessage());
            throw new TrackingException($e->reconnect ? 'google_reconnect' : 'google_failed', $e->reconnect ? $e->getMessage() : 'O Google Agenda não respondeu agora. Tente de novo em instantes.', 502);
        }
    }

    public function choose(Workshop $w, string $calendarId, int $by): void
    {
        $cal = collect($this->calendars($w))->firstWhere('id', $calendarId) ?? throw new TrackingException('invalid_calendar', 'Escolha uma agenda da lista.', 422);
        GoogleConnection::where('workshop_id', $w->id)->where('purpose', 'calendar')->first()->update(['calendar_id' => $cal['id'], 'calendar_name' => mb_substr($cal['name'], 0, 200), 'sync_token' => null, 'last_sync_at' => null]);
        DB::table('me_google_busy')->where('workshop_id', $w->id)->delete();
        // Os próximos atendimentos confirmados passam para a agenda escolhida
        Booking::where('workshop_id', $w->id)->whereIn('status', ['confirmed', 'in_service'])->where('ends_at', '>', now())->update(['sync_status' => 'pending', 'sync_attempts' => 0]);
        $this->audit->log('mecanicos.google_calendar_chosen', $w, [], $by);
        $this->pull($w->id);
        $this->pushPending($w->id);
    }

    // ------------------------------------------------------------------ leitura do Google

    /** Atualiza a leitura se estiver velha. Devolve null sem conexão, true se está em dia, false se o Google falhou. */
    public function fresh(int $workshopId, int $maxAgeSeconds = 60): ?bool
    {
        $c = $this->calendar($workshopId);
        if (! $c) {
            return GoogleConnection::where('workshop_id', $workshopId)->where('purpose', 'calendar')->exists() ? false : null;
        }

        return $c->last_sync_at?->isAfter(now()->subSeconds($maxAgeSeconds)) || $this->pull($workshopId);
    }

    public function pull(int $workshopId): bool
    {
        $c = $this->calendar($workshopId);
        $lock = Cache::lock("me:pull:{$workshopId}", 60);
        if (! $c || ! $lock->get()) {
            return false;
        }
        try {
            $from = now()->subDay()->startOfDay()->toRfc3339String();
            $r = $this->google->changes($c, $c->sync_token, $from);
            $full = ! $c->sync_token;
            if ($r['expired']) {      // leitura incremental venceu no Google: refaz a completa
                $r = $this->google->changes($c, null, $from);
                $full = true;
            }
            DB::transaction(function () use ($c, $r, $full) {
                $full && DB::table('me_google_busy')->where('workshop_id', $c->workshop_id)->delete();
                foreach ($r['items'] as $e) {
                    $this->apply($c, $e);
                }
                $c->update(['sync_token' => $r['token'], 'last_sync_at' => now(), 'last_error' => null]);
            });
            $full && $this->log($workshopId, null, 'pull_full', true, count($r['items']).' compromissos lidos');

            return true;
        } catch (GoogleApiException $e) {
            $c->update(['last_error' => mb_substr($e->getMessage(), 0, 300)]);
            $this->log($workshopId, null, 'pull', false, $e->getMessage());

            return false;
        } finally {
            $lock->release();
        }
    }

    private function apply(GoogleConnection $c, array $e): void
    {
        $id = (string) ($e['id'] ?? '');
        $gone = ($e['status'] ?? '') === 'cancelled';
        $start = $this->at($e['start'] ?? [], $c);
        $end = $this->at($e['end'] ?? [], $c);
        if (preg_match('/^mq\d+h[0-9a-f]{16}$/', $id)) {
            $b = Booking::where('workshop_id', $c->workshop_id)->where('google_event_id', $id)->first();
            if (! $b || ! in_array($b->status, ['confirmed', 'in_service'], true) || ! in_array($b->sync_status, ['synced', 'conflict'], true)) {
                return;
            }
            if ($gone) {
                $b->update(['sync_status' => 'conflict', 'sync_note' => 'Este compromisso foi apagado no Google Agenda.', 'external_starts_at' => null, 'external_ends_at' => null]);
            } elseif ($start && $end && ($start->timestamp !== $b->starts_at->timestamp || $end->timestamp !== $b->ends_at->timestamp)) {
                $b->update(['sync_status' => 'conflict', 'sync_note' => 'O horário foi mudado direto no Google Agenda.', 'external_starts_at' => $start, 'external_ends_at' => $end]);
            } elseif ($b->sync_status === 'conflict') {
                $b->update(['sync_status' => 'synced', 'sync_note' => null, 'external_starts_at' => null, 'external_ends_at' => null]);
            }

            return;
        }
        $key = ['workshop_id' => $c->workshop_id, 'event_hash' => hash('sha256', $id)];
        if ($gone || ($e['transparency'] ?? '') === 'transparent' || ! $start || ! $end || $end->lte($start)) {
            DB::table('me_google_busy')->where($key)->delete();
        } else {
            DB::table('me_google_busy')->updateOrInsert($key, ['starts_at' => $start->toDateTimeString(), 'ends_at' => $end->toDateTimeString()]);
        }
    }

    /** Evento de dia inteiro vale a partir da meia-noite no fuso da oficina. */
    private function at(array $x, GoogleConnection $c): ?Carbon
    {
        if (! empty($x['dateTime'])) {
            return Carbon::parse($x['dateTime'])->utc();
        }

        return empty($x['date']) ? null : Carbon::parse($x['date'], $c->workshop->timezone)->utc();
    }

    // ------------------------------------------------------------------ envio para o Google

    /** Marca para enviar. Sem agenda conectada não há o que sincronizar. */
    public function queue(Booking $b): void
    {
        $has = GoogleConnection::where('workshop_id', $b->workshop_id)->where('purpose', 'calendar')->whereNotNull('calendar_id')->exists();
        $b->update(['sync_status' => $has ? 'pending' : 'none', 'sync_attempts' => 0, 'sync_note' => null, 'external_starts_at' => null, 'external_ends_at' => null]);
    }

    public function push(Booking $b): bool
    {
        $c = $this->calendar($b->workshop_id);
        if (! $c || $b->sync_status !== 'pending') {
            return false;
        }
        $lock = Cache::lock("me:push:{$b->id}", 60);
        if (! $lock->get()) {
            return false;
        }
        try {
            $b->refresh()->loadMissing('workshop.municipality');
            $keep = $b->anonymized_at === null && in_array($b->status, ['confirmed', 'in_service', 'done', 'no_show'], true);
            $id = $b->google_event_id ?: "mq{$b->id}h".substr(MeCatalog::hash('event', $b->code), 0, 16);
            if ($b->google_event_id && $b->google_calendar_id && (! $keep || $b->google_calendar_id !== $c->calendar_id)) {
                $this->google->deleteEvent($c, $b->google_calendar_id, $id);
            }
            if ($keep) {
                $this->google->putEvent($c, $c->calendar_id, $id, $this->event($b));
            }
            // A situação pode ter mudado durante a chamada: só fecha se ainda for a mesma versão
            Booking::whereKey($b->id)->where('updated_at', $b->updated_at)->where('status', $b->status)->where('starts_at', $b->starts_at)->update(['sync_status' => $keep ? 'synced' : 'none', 'google_event_id' => $keep ? $id : null, 'google_calendar_id' => $keep ? $c->calendar_id : null,
                'synced_at' => now(), 'sync_note' => null, 'sync_attempts' => 0]);
            $this->log($b->workshop_id, $b->id, $keep ? 'push' : 'delete', true, null);

            return true;
        } catch (GoogleApiException $e) {
            $n = $b->sync_attempts + 1;
            $b->update(['sync_attempts' => $n, 'sync_status' => $n >= 40 ? 'error' : 'pending', 'sync_note' => mb_substr($e->getMessage(), 0, 300)]);
            $c->update(['last_error' => mb_substr($e->getMessage(), 0, 300)]);
            $this->log($b->workshop_id, $b->id, 'push', false, $e->getMessage());

            return false;
        } finally {
            $lock->release();
        }
    }

    private function event(Booking $b): array
    {
        $tz = $b->workshop->timezone;
        $lines = array_filter(['Cliente: '.$b->customer_name, $b->customer_phone ? 'Telefone: '.$b->customer_phone : null, $b->vehicle() ? 'Veículo: '.$b->vehicle() : null, 'Serviço: '.$b->service_name,
            $b->problem ? 'Problema: '.$b->problem : null, $b->notes ? 'Observações: '.$b->notes : null, 'Agendamento '.$b->code.' no Mecânicos da Quebrada', MeView::site("/painel/{$b->workshop_id}?aba=agenda&agendamento={$b->id}")]);

        return ['status' => 'confirmed', 'summary' => "{$b->service_name} · {$b->customer_name}", 'description' => implode("\n", $lines), 'location' => MeView::address($b->workshop),
            'start' => ['dateTime' => $b->starts_at->copy()->tz($tz)->toRfc3339String(), 'timeZone' => $tz], 'end' => ['dateTime' => $b->ends_at->copy()->tz($tz)->toRfc3339String(), 'timeZone' => $tz],
            'extendedProperties' => ['private' => ['mecanicos_booking' => (string) $b->id]]];
    }

    public function pushPending(?int $workshopId = null): int
    {
        $n = 0;
        Booking::where('sync_status', 'pending')->when($workshopId, fn ($q) => $q->where('workshop_id', $workshopId))->orderBy('sync_attempts')->orderBy('id')->limit(200)->get()
            ->each(function (Booking $b) use (&$n) {
                // Espera crescente entre tentativas: 5 min, 10, 15… até 1 h
                if ($b->sync_attempts === 0 || $b->updated_at->lt(now()->subMinutes(min(60, 5 * $b->sync_attempts)))) {
                    $n += (int) $this->push($b);
                }
            });

        return $n;
    }

    /** Rotina de reconciliação (a cada 5 min): lê as mudanças do Google e envia o que ficou pendente. */
    public function reconcile(): int
    {
        GoogleConnection::where('purpose', 'calendar')->where('status', 'active')->whereNotNull('calendar_id')->where(fn ($q) => $q->whereNull('last_sync_at')->orWhere('last_sync_at', '<', now()->subMinutes(9)))
            ->orderByRaw('CASE WHEN last_sync_at IS NULL THEN 0 ELSE 1 END')->orderBy('last_sync_at')->limit(200)->pluck('workshop_id')->each(fn ($id) => $this->pull((int) $id));
        DB::table('me_google_busy')->where('ends_at', '<', now()->subDays(2))->delete();
        DB::table('me_sync_logs')->where('created_at', '<', now()->subDays(60))->delete();

        return $this->pushPending();
    }

    /** Decisão da oficina sobre mudança feita no Google: manter o horário do site e refazer lá. */
    public function restore(Booking $b): void
    {
        $this->queue($b);
        $this->push($b->refresh());
    }

    private function log(int $workshopId, ?int $bookingId, string $action, bool $ok, ?string $message): void
    {
        DB::table('me_sync_logs')->insert(['workshop_id' => $workshopId, 'booking_id' => $bookingId, 'action' => $action, 'ok' => $ok, 'message' => $message ? mb_substr($message, 0, 300) : null, 'created_at' => now()]);
    }

    // ------------------------------------------------------------------ propriedade no Perfil da Empresa

    /** Confere na API oficial se a conta conectada administra o lugar escolhido e se o Google a reconhece como dona. */
    public function verifyOwnership(Workshop $w, int $by): Workshop
    {
        if (! $w->google_place_id) {
            throw new TrackingException('no_place', 'Antes, escolha a sua oficina na busca do Google.', 422);
        }
        $c = GoogleConnection::where('workshop_id', $w->id)->where('purpose', 'business')->first() ?? throw new TrackingException('not_connected', 'Conecte a conta que administra o Perfil da Empresa.', 409);
        try {
            $mine = collect($this->google->businessLocations($c))->firstWhere('place_id', $w->google_place_id);
        } catch (GoogleApiException $e) {
            $this->log($w->id, null, 'verify', false, $e->getMessage());
            throw new TrackingException('google_failed', 'O Google não respondeu à conferência agora. Tente de novo mais tarde.', 502);
        }
        if (! $mine) {
            throw new TrackingException('not_manager', 'A conta conectada não administra este lugar no Google. Confira a conta ou o lugar escolhido.', 422);
        }
        $w->update($mine['verified'] ? ['google_state' => 'verified', 'google_verified_at' => now(), 'google_verified_by' => 'business'] : ['google_state' => 'claimed', 'google_verified_at' => null, 'google_verified_by' => null]);
        $this->audit->log('mecanicos.google_ownership', $w, ['state' => $w->google_state], $by);

        return $w;
    }
}
