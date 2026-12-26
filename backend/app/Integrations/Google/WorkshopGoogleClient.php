<?php

namespace App\Integrations\Google;

use App\Domains\Mecanica\Models\GoogleConnection;
use App\Integrations\Gemini\GoogleOAuth;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Google por oficina (ADR-102): OAuth 2.0 próprio, Agenda (Calendar API v3) e Perfil da Empresa (Business Profile APIs).
 * Usa o mesmo cliente OAuth e o mesmo endereço de retorno já cadastrados no projeto. Cada pedido traz só os escopos da
 * finalidade (sem include_granted_scopes): o token da agenda não carrega outra permissão da mesma conta.
 */
class WorkshopGoogleClient
{
    public const SCOPES = [
        // Ver e editar eventos só nas agendas da própria conta + listar as agendas para a pessoa escolher
        'calendar' => ['https://www.googleapis.com/auth/calendar.events.owned', 'https://www.googleapis.com/auth/calendar.calendarlist.readonly'],
        'business' => ['https://www.googleapis.com/auth/business.manage'],
    ];

    private const CALENDAR = 'https://www.googleapis.com/calendar/v3';

    public function configured(): bool
    {
        return (bool) config('services.google.client_id') && (bool) config('services.google.client_secret');
    }

    public function authUrl(string $purpose, string $state): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query(['client_id' => config('services.google.client_id'), 'redirect_uri' => GoogleOAuth::redirectUri(), 'response_type' => 'code',
            'scope' => implode(' ', ['openid', 'email', ...self::SCOPES[$purpose]]), 'access_type' => 'offline', 'prompt' => 'consent select_account', 'state' => $state]);
    }

    /** Token válido, renovado com trava para dois processos não renovarem ao mesmo tempo. */
    private function token(GoogleConnection $c): string
    {
        $fresh = fn () => $c->access_token && $c->access_expires_at?->isAfter(now()->addMinutes(2));
        if ($fresh()) {
            return $c->access_token;
        }

        return Cache::lock("me:gtoken:{$c->id}", 20)->block(10, function () use ($c, $fresh) {
            $c->refresh();
            if ($fresh()) {
                return $c->access_token;
            }
            try {
                $res = Http::asForm()->timeout(15)->post('https://oauth2.googleapis.com/token', ['client_id' => config('services.google.client_id'), 'client_secret' => config('services.google.client_secret'),
                    'refresh_token' => $c->refresh_token, 'grant_type' => 'refresh_token']);
            } catch (Throwable) {
                throw new GoogleApiException('O Google não respondeu ao renovar o acesso.');
            }
            // invalid_grant = autorização retirada ou vencida; qualquer outro erro é tratado como temporário
            if ($res->json('error') === 'invalid_grant') {
                $c->update(['status' => 'reconnect', 'last_error' => 'A autorização do Google venceu ou foi retirada.']);
                throw new GoogleApiException('A autorização do Google venceu. Conecte de novo.', 401, true);
            }
            if ($res->failed() || ! $res->json('access_token')) {
                throw new GoogleApiException('O Google não renovou o acesso agora.', $res->status());
            }
            $c->update(['access_token' => (string) $res->json('access_token'), 'access_expires_at' => now()->addSeconds((int) $res->json('expires_in', 3600))]);

            return $c->access_token;
        });
    }

    /** @param int[] $accept códigos de erro que quem chamou sabe tratar */
    private function call(GoogleConnection $c, string $method, string $url, array $query = [], ?array $json = null, array $accept = []): Response
    {
        $token = $this->token($c);
        try {
            $res = Http::acceptJson()->timeout(15)->withToken($token)->send($method, $url.($query ? '?'.http_build_query($query) : ''), $json !== null ? ['json' => $json] : []);
        } catch (Throwable) {
            throw new GoogleApiException('O Google não respondeu.');
        }
        if ($res->failed() && ! in_array($res->status(), $accept, true)) {
            if ($res->status() === 401) {
                $c->update(['access_token' => null, 'access_expires_at' => null]);
            }
            throw new GoogleApiException('Google: '.mb_substr((string) $res->json('error.message', 'erro '.$res->status()), 0, 200), $res->status());
        }

        return $res;
    }

    // ------------------------------------------------------------------ agenda

    /** Agendas da própria conta em que dá para escrever. */
    public function calendars(GoogleConnection $c): array
    {
        $items = (array) $this->call($c, 'GET', self::CALENDAR.'/users/me/calendarList', ['minAccessRole' => 'owner', 'maxResults' => 250])->json('items', []);

        return array_map(fn ($x) => ['id' => (string) $x['id'], 'name' => (string) ($x['summaryOverride'] ?? $x['summary'] ?? $x['id']), 'primary' => (bool) ($x['primary'] ?? false)], $items);
    }

    private function events(string $calendar, string $id = ''): string
    {
        return self::CALENDAR.'/calendars/'.rawurlencode($calendar).'/events'.($id !== '' ? '/'.rawurlencode($id) : '');
    }

    /** Cria ou atualiza com identificação própria: repetir o envio nunca gera evento em dobro. */
    public function putEvent(GoogleConnection $c, string $calendar, string $id, array $body): void
    {
        $res = $this->call($c, 'POST', $this->events($calendar), ['sendUpdates' => 'none'], ['id' => $id] + $body, [409]);
        if ($res->status() === 409) {   // já existe (inclusive apagado no Google): volta com os dados do banco
            $this->call($c, 'PUT', $this->events($calendar, $id), ['sendUpdates' => 'none'], $body);
        }
    }

    public function deleteEvent(GoogleConnection $c, string $calendar, string $id): void
    {
        $this->call($c, 'DELETE', $this->events($calendar, $id), ['sendUpdates' => 'none'], null, [404, 410]);
    }

    /**
     * Mudanças desde a última leitura (syncToken) ou janela completa. Sem títulos nem convidados: só o necessário
     * para saber o que está ocupado.
     *
     * @return array{items: array, token: ?string, expired: bool}
     */
    public function changes(GoogleConnection $c, ?string $syncToken, string $from): array
    {
        $items = [];
        $page = null;
        do {
            $q = ['singleEvents' => 'true', 'showDeleted' => 'true', 'maxResults' => 2500, 'fields' => 'nextPageToken,nextSyncToken,items(id,status,transparency,start,end)'];
            $q += $syncToken ? ['syncToken' => $syncToken] : ['timeMin' => $from];
            $page && $q['pageToken'] = $page;
            $res = $this->call($c, 'GET', $this->events($c->calendar_id), $q, null, [410]);
            if ($res->status() === 410) {
                return ['items' => [], 'token' => null, 'expired' => true];
            }
            array_push($items, ...(array) $res->json('items', []));
            $page = $res->json('nextPageToken');
        } while ($page && count($items) < 20000);

        return ['items' => $items, 'token' => $res->json('nextSyncToken'), 'expired' => false];
    }

    // ------------------------------------------------------------------ Perfil da Empresa

    /** Locais que a conta administra: Place ID e se o Google reconhece a conta como voz do negócio. */
    public function businessLocations(GoogleConnection $c): array
    {
        $out = [];
        $accounts = (array) $this->call($c, 'GET', 'https://mybusinessaccountmanagement.googleapis.com/v1/accounts', ['pageSize' => 20])->json('accounts', []);
        foreach ($accounts as $a) {
            $page = null;
            for ($i = 0; $i < 10; $i++) {
                $res = $this->call($c, 'GET', "https://mybusinessbusinessinformation.googleapis.com/v1/{$a['name']}/locations", array_filter(['readMask' => 'name,title,metadata', 'pageSize' => 100, 'pageToken' => $page]));
                foreach ((array) $res->json('locations', []) as $l) {
                    $out[] = ['place_id' => $l['metadata']['placeId'] ?? null, 'title' => $l['title'] ?? '', 'verified' => (bool) ($l['metadata']['hasVoiceOfMerchant'] ?? false)];
                }
                if (! ($page = $res->json('nextPageToken'))) {
                    break;
                }
            }
        }

        return $out;
    }
}
