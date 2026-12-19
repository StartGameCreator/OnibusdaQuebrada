<?php

namespace App\Integrations\Google;

use App\Domains\Meetings\Models\GoogleAccount;
use App\Integrations\Gemini\GeminiException;
use App\Integrations\Gemini\GoogleOAuth;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Google Calendar API v3 na agenda principal do organizador. Cria o evento com Google Meet
 * (conferenceData.createRequest + conferenceDataVersion=1) e envia os convites (sendUpdates=all).
 */
class GoogleCalendarClient
{
    private const BASE = 'https://www.googleapis.com/calendar/v3/calendars/primary/events';

    public function __construct(private readonly GoogleOAuth $oauth) {}

    private function call(GoogleAccount $acc, string $method, string $url, array $body = []): Response
    {
        try {
            $res = Http::acceptJson()->timeout(20)->withToken($this->oauth->accessToken($acc))->send($method, $url, $body ? ['json' => $body] : []);
        } catch (GeminiException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);
            throw new GeminiException('Não foi possível falar com o Google Agenda agora. Tente de novo.', 502, 'calendar_unreachable');
        }
        if ($res->status() === 401 || $res->status() === 403) {
            throw new GeminiException('O Google Agenda recusou o acesso. Conecte sua conta Google de novo (Reuniões → Conectar). Se continuar, a administração precisa ativar a Google Calendar API.', 403, 'calendar_forbidden');
        }
        if ($res->failed() && $res->status() !== 404 && $res->status() !== 410) {
            throw new GeminiException('O Google Agenda devolveu um erro: '.mb_substr((string) $res->json('error.message', 'desconhecido'), 0, 200), 502, 'calendar_error');
        }

        return $res;
    }

    /** @return array{event_id: string, html_link: ?string, meet_url: ?string, meet_code: ?string} */
    public function create(GoogleAccount $acc, array $event): array
    {
        $body = [
            ...$this->eventBody($event),
            'conferenceData' => ['createRequest' => ['requestId' => (string) Str::uuid(), 'conferenceSolutionKey' => ['type' => 'hangoutsMeet']]],
        ];
        $res = $this->call($acc, 'POST', self::BASE.'?conferenceDataVersion=1&sendUpdates=all', $body);
        $data = (array) $res->json();

        // A criação da conferência pode ficar "pending" por alguns instantes
        for ($i = 0; $i < 3 && ($data['conferenceData']['createRequest']['status']['statusCode'] ?? 'success') === 'pending'; $i++) {
            usleep(700_000);
            $data = (array) $this->call($acc, 'GET', self::BASE.'/'.rawurlencode($data['id']))->json();
        }

        return $this->parse($data);
    }

    public function update(GoogleAccount $acc, string $eventId, array $event): array
    {
        $res = $this->call($acc, 'PATCH', self::BASE.'/'.rawurlencode($eventId).'?conferenceDataVersion=1&sendUpdates=all', $this->eventBody($event));

        return $res->status() === 404 ? [] : $this->parse((array) $res->json());
    }

    public function cancel(GoogleAccount $acc, string $eventId): void
    {
        $this->call($acc, 'DELETE', self::BASE.'/'.rawurlencode($eventId).'?sendUpdates=all');
    }

    private function eventBody(array $e): array
    {
        $tz = (string) config('services.google_meet.timezone');

        return array_filter([
            'summary' => $e['title'],
            'description' => $e['description'] ?? null,
            'start' => ['dateTime' => $e['starts_at']->copy()->setTimezone($tz)->toIso8601String(), 'timeZone' => $tz],
            'end' => ['dateTime' => $e['ends_at']->copy()->setTimezone($tz)->toIso8601String(), 'timeZone' => $tz],
            'attendees' => array_map(fn ($email) => ['email' => $email], $e['attendees'] ?? []),
            'guestsCanModify' => false,
            'reminders' => ['useDefault' => true],
            'extendedProperties' => ['private' => ['odq_meeting_id' => (string) ($e['meeting_id'] ?? '')]],
        ], fn ($v) => $v !== null);
    }

    private function parse(array $d): array
    {
        $video = collect($d['conferenceData']['entryPoints'] ?? [])->firstWhere('entryPointType', 'video');
        $url = $d['hangoutLink'] ?? ($video['uri'] ?? null);

        return [
            'event_id' => (string) ($d['id'] ?? ''),
            'html_link' => $d['htmlLink'] ?? null,
            'meet_url' => is_string($url) && str_starts_with($url, 'https://meet.google.com/') ? $url : null,
            'meet_code' => $d['conferenceData']['conferenceId'] ?? null,
        ];
    }
}
