<?php

namespace App\Domains\Meetings\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Identity\Models\User;
use App\Domains\Meetings\Models\GoogleAccount;
use App\Domains\Meetings\Models\Meeting;
use App\Domains\Meetings\Models\MeetingParticipant;
use App\Domains\News\Services\NewsWorkflow;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Integrations\Google\GoogleCalendarClient;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Reuniões da redação. O Google Meet é criado pelo Google Agenda do organizador (conta conectada),
 * que envia os convites. Pauta, ata, tarefas e respostas ficam no painel.
 */
class MeetingService
{
    public function __construct(private readonly GoogleCalendarClient $calendar, private readonly AuditLogger $audit) {}

    private function fail(string $code, string $message, int $status = 422): never
    {
        throw new TrackingException($code, $message, $status);
    }

    public static function canUse(?User $u): bool
    {
        return NewsWorkflow::isNewsroom($u);
    }

    public function assertCanSee(User $u, Meeting $m): void
    {
        if (! NewsWorkflow::canPublish($u) && ! $m->isMember($u)) {
            $this->fail('forbidden', 'Você não participa desta reunião.', 403);
        }
    }

    private function assertOrganizer(User $u, Meeting $m): void
    {
        if ($m->organizer_id !== $u->id) {
            $this->fail('forbidden', 'Só quem organizou a reunião pode alterá-la (o convite está no Google Agenda dessa pessoa).', 403);
        }
    }

    private function account(User $u): GoogleAccount
    {
        return GoogleAccount::where('user_id', $u->id)->first()
            ?? $this->fail('google_not_connected', 'Conecte sua conta Google (Agenda) para criar reuniões com Google Meet.', 409);
    }

    /** Só pessoas da redação podem ser convidadas. */
    private function participants(array $ids, User $organizer): array
    {
        $users = User::whereIn('id', array_unique(array_map('intval', $ids)))->where('id', '!=', $organizer->id)->get()
            ->filter(fn (User $u) => NewsWorkflow::isNewsroom($u))->values();

        return $users->all();
    }

    private function description(Meeting $m): string
    {
        $panel = rtrim((string) config('onibus.frontend_url'), '/').'/admin/reunioes/'.$m->id;

        return trim(($m->agenda ? "Pauta:\n".$m->agenda."\n\n" : '')."Ata, tarefas e participantes no painel da redação:\n".$panel);
    }

    /** @param array{title: string, agenda?: ?string, starts_at?: ?string, duration_min: int, participant_ids?: array, instant?: bool, news_article_id?: ?int} $d */
    public function create(User $organizer, array $d): Meeting
    {
        $acc = $this->account($organizer);
        $instant = (bool) ($d['instant'] ?? false);
        $start = $instant ? now() : Carbon::parse($d['starts_at']);
        if (! $instant && $start->lt(now()->subMinutes(5))) {
            $this->fail('past', 'Escolha um horário no futuro ou use "Reunião agora".');
        }
        $people = $this->participants($d['participant_ids'] ?? [], $organizer);

        $m = Meeting::create([
            'title' => trim(strip_tags($d['title'])),
            'agenda' => isset($d['agenda']) ? trim(strip_tags($d['agenda'])) : null,
            'organizer_id' => $organizer->id,
            'news_article_id' => $d['news_article_id'] ?? null,
            'starts_at' => $start,
            'ends_at' => $start->copy()->addMinutes($d['duration_min']),
            'is_instant' => $instant,
        ]);
        foreach ($people as $p) {
            MeetingParticipant::create(['meeting_id' => $m->id, 'user_id' => $p->id]);
        }

        try {
            $ev = $this->calendar->create($acc, [
                'meeting_id' => $m->id, 'title' => $m->title, 'description' => $this->description($m),
                'starts_at' => $m->starts_at, 'ends_at' => $m->ends_at,
                'attendees' => array_map(fn (User $u) => $u->email, $people),
            ]);
        } catch (Throwable $e) {
            $m->delete(); // nada fica pela metade: sem evento no Google, sem reunião no painel
            throw $e;
        }
        if (! $ev['meet_url']) {
            $m->delete();
            if ($ev['event_id']) {
                rescue(fn () => $this->calendar->cancel($acc, $ev['event_id']), report: true);
            }
            $this->fail('meet_not_created', 'O Google Agenda criou o evento, mas não gerou o link do Meet. Confira se a conta tem Google Meet ativado.', 502);
        }
        $m->update(['google_event_id' => $ev['event_id'], 'google_event_link' => $ev['html_link'], 'meet_url' => $ev['meet_url'], 'meet_code' => $ev['meet_code']]);
        $this->audit->log('meeting.created', $m, ['participants' => count($people), 'instant' => $instant]);

        return $m;
    }

    public function update(User $u, Meeting $m, array $d): Meeting
    {
        $this->assertOrganizer($u, $m);
        if ($m->status === 'canceled') {
            $this->fail('canceled', 'Reunião cancelada não pode ser alterada.');
        }
        $start = isset($d['starts_at']) ? Carbon::parse($d['starts_at']) : $m->starts_at;
        $duration = (int) ($d['duration_min'] ?? $m->starts_at->diffInMinutes($m->ends_at));
        $m->fill([
            'title' => isset($d['title']) ? trim(strip_tags($d['title'])) : $m->title,
            'agenda' => array_key_exists('agenda', $d) ? ($d['agenda'] !== null ? trim(strip_tags($d['agenda'])) : null) : $m->agenda,
            'starts_at' => $start,
            'ends_at' => $start->copy()->addMinutes($duration),
        ])->save();

        if (array_key_exists('participant_ids', $d)) {
            $people = $this->participants($d['participant_ids'] ?? [], $u);
            $keep = array_map(fn (User $p) => $p->id, $people);
            $m->participants()->whereNotIn('user_id', $keep)->delete();
            foreach ($keep as $id) {
                MeetingParticipant::firstOrCreate(['meeting_id' => $m->id, 'user_id' => $id]);
            }
        }
        if ($m->google_event_id) {
            $emails = $m->participants()->with('user:id,email')->get()->pluck('user.email')->filter()->values()->all();
            $this->calendar->update($this->account($u), $m->google_event_id, [
                'meeting_id' => $m->id, 'title' => $m->title, 'description' => $this->description($m),
                'starts_at' => $m->starts_at, 'ends_at' => $m->ends_at, 'attendees' => $emails,
            ]);
        }
        $this->audit->log('meeting.updated', $m);

        return $m;
    }

    public function cancel(User $u, Meeting $m): Meeting
    {
        $this->assertOrganizer($u, $m);
        if ($m->google_event_id) {
            $this->calendar->cancel($this->account($u), $m->google_event_id);
        }
        $m->update(['status' => 'canceled']);
        $this->audit->log('meeting.canceled', $m);

        return $m;
    }

    public function respond(User $u, Meeting $m, string $response): void
    {
        $p = $m->participants()->where('user_id', $u->id)->first() ?? $this->fail('not_invited', 'Você não foi convidado para esta reunião.', 403);
        $p->update(['response' => $response]);
    }

    /** Registra a entrada pelo painel e devolve o link do Meet. */
    public function join(User $u, Meeting $m): string
    {
        $this->assertCanSee($u, $m);
        if ($m->status === 'canceled' || ! $m->meet_url) {
            $this->fail('unavailable', 'Esta reunião foi cancelada.', 410);
        }
        $m->participants()->where('user_id', $u->id)->whereNull('joined_at')->update(['joined_at' => now()]);

        return $m->meet_url;
    }

    /** Ata com controle de versão: quem salvou por cima de outra pessoa recebe 409 com o texto atual. */
    public function saveNotes(User $u, Meeting $m, string $notes, int $version): Meeting
    {
        $this->assertCanSee($u, $m);
        $updated = Meeting::whereKey($m->id)->where('notes_version', $version)
            ->update(['notes' => trim(strip_tags($notes)), 'notes_version' => $version + 1, 'notes_updated_by' => $u->id, 'updated_at' => now()]);
        if (! $updated) {
            throw new TrackingException('notes_conflict', 'Outra pessoa atualizou a ata enquanto você escrevia. Copie seu trecho, recarregue e junte as versões.', 409);
        }

        return $m->refresh();
    }
}
