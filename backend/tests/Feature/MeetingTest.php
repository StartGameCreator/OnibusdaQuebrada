<?php

namespace Tests\Feature;

use App\Domains\Identity\Models\User;
use App\Domains\Meetings\Models\GoogleAccount;
use App\Domains\Meetings\Models\Meeting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MeetingTest extends TestCase
{
    use RefreshDatabase;

    private User $organizer;

    private User $guest;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        config(['services.google.client_id' => 'cliente.apps.googleusercontent.com', 'services.google.client_secret' => 'segredo']);
        $this->organizer = User::factory()->withRole('news_editor')->create(['email' => 'editora@exemplo.com']);
        $this->guest = User::factory()->withRole('news_reporter')->create(['email' => 'reporter@exemplo.com']);
    }

    private function connect(User $u): void
    {
        GoogleAccount::create(['user_id' => $u->id, 'email' => $u->email, 'refresh_token' => '1//r', 'access_token' => 'ya29.ok', 'access_expires_at' => now()->addHour()]);
    }

    private function fakeCalendar(?string $meet = 'https://meet.google.com/abc-defg-hij'): void
    {
        Http::fake([
            'www.googleapis.com/calendar/v3/calendars/primary/events?*' => Http::response([
                'id' => 'evento123', 'htmlLink' => 'https://www.google.com/calendar/event?eid=x', 'hangoutLink' => $meet,
                'conferenceData' => ['conferenceId' => 'abc-defg-hij', 'createRequest' => ['status' => ['statusCode' => 'success']], 'entryPoints' => $meet ? [['entryPointType' => 'video', 'uri' => $meet]] : []],
            ]),
            'www.googleapis.com/calendar/v3/calendars/primary/events/*' => Http::response([], 204),
        ]);
    }

    private function create(array $extra = []): TestResponse
    {
        Sanctum::actingAs($this->organizer);

        return $this->postJson('/api/v1/admin/meetings', [
            'title' => 'Reunião de pauta da manhã', 'agenda' => '1. Mobilidade', 'starts_at' => now()->addDay()->setTime(9, 0)->toIso8601String(),
            'duration_min' => 30, 'participant_ids' => [$this->guest->id], ...$extra,
        ]);
    }

    public function test_requires_google_connection(): void
    {
        $this->create()->assertStatus(409)->assertJsonPath('error', 'google_not_connected');
    }

    public function test_creates_meet_through_google_calendar_and_invites_newsroom(): void
    {
        $this->connect($this->organizer);
        $this->fakeCalendar();
        $id = $this->create()->assertCreated()
            ->assertJsonPath('data.meet_url', 'https://meet.google.com/abc-defg-hij')
            ->assertJsonPath('data.participants.0.user.id', $this->guest->id)
            ->json('data.id');

        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST'
            && str_contains($r->url(), 'conferenceDataVersion=1') && str_contains($r->url(), 'sendUpdates=all')
            && $r->hasHeader('Authorization', 'Bearer ya29.ok')
            && $r['conferenceData']['createRequest']['conferenceSolutionKey']['type'] === 'hangoutsMeet'
            && $r['attendees'][0]['email'] === 'reporter@exemplo.com'
            && $r['start']['timeZone'] === 'America/Sao_Paulo');

        // Convidado vê, responde e entra; quem não foi convidado não vê
        Sanctum::actingAs($this->guest);
        $this->getJson("/api/v1/admin/meetings/{$id}")->assertOk()->assertJsonPath('data.google_event_link', null);
        $this->postJson("/api/v1/admin/meetings/{$id}/respond", ['response' => 'yes'])->assertOk()->assertJsonPath('data.my_response', 'yes');
        $this->postJson("/api/v1/admin/meetings/{$id}/join")->assertOk()->assertJsonPath('data.meet_url', 'https://meet.google.com/abc-defg-hij');
        $this->assertDatabaseMissing('meeting_participants', ['user_id' => $this->guest->id, 'joined_at' => null]);

        Sanctum::actingAs(User::factory()->withRole('news_reporter')->create());
        $this->getJson("/api/v1/admin/meetings/{$id}")->assertForbidden();
        Sanctum::actingAs(User::factory()->withRole('passenger')->create());
        $this->getJson('/api/v1/admin/meetings')->assertForbidden();
    }

    public function test_notes_have_version_control_and_only_organizer_cancels(): void
    {
        $this->connect($this->organizer);
        $this->fakeCalendar();
        $id = $this->create()->json('data.id');

        Sanctum::actingAs($this->guest);
        $this->putJson("/api/v1/admin/meetings/{$id}/notes", ['notes' => 'Primeira versão da ata', 'version' => 0])->assertOk()->assertJsonPath('data.notes_version', 1);
        // Salvar por cima de uma versão antiga gera conflito
        $this->putJson("/api/v1/admin/meetings/{$id}/notes", ['notes' => 'Versão desatualizada', 'version' => 0])->assertStatus(409)->assertJsonPath('error', 'notes_conflict');
        $this->postJson("/api/v1/admin/meetings/{$id}/tasks", ['text' => 'Ligar para a Secretaria', 'assignee_id' => $this->guest->id])->assertCreated();

        $this->postJson("/api/v1/admin/meetings/{$id}/cancel")->assertForbidden();

        Sanctum::actingAs($this->organizer);
        $this->postJson("/api/v1/admin/meetings/{$id}/cancel")->assertOk()->assertJsonPath('data.status', 'canceled')->assertJsonPath('data.meet_url', null);
        Http::assertSent(fn (HttpRequest $r) => $r->method() === 'DELETE' && str_contains($r->url(), 'events/evento123') && str_contains($r->url(), 'sendUpdates=all'));
    }

    public function test_no_meeting_is_left_behind_when_meet_link_is_not_created(): void
    {
        $this->connect($this->organizer);
        $this->fakeCalendar(null);
        $this->create()->assertStatus(502)->assertJsonPath('error', 'meet_not_created');
        $this->assertSame(0, Meeting::count());
    }

    public function test_instant_meeting_and_soon_banner(): void
    {
        $this->connect($this->organizer);
        $this->fakeCalendar();
        $this->create(['instant' => true, 'starts_at' => null])->assertCreated()->assertJsonPath('data.phase', 'live');
        Sanctum::actingAs($this->guest);
        $this->getJson('/api/v1/admin/meetings/soon')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_google_calendar_connection_uses_same_account_as_login(): void
    {
        Sanctum::actingAs($this->guest);
        $url = $this->postJson('/api/v1/admin/meetings/google/connect')->assertOk()->json('data.url');
        $this->assertStringContainsString('calendar.events', urldecode($url));
        parse_str(parse_url($url, PHP_URL_QUERY), $q);
        $b = fn (array $a) => rtrim(strtr(base64_encode(json_encode($a)), '+/', '-_'), '=');
        Http::fake(['oauth2.googleapis.com/token' => Http::response([
            'access_token' => 'ya29.z', 'refresh_token' => '1//z', 'expires_in' => 3600,
            'scope' => 'openid email https://www.googleapis.com/auth/calendar.events',
            'id_token' => $b(['alg' => 'RS256']).'.'.$b(['email' => 'reporter@exemplo.com', 'email_verified' => true]).'.x',
        ])]);
        $this->get('/api/v1/ai/google/callback?state='.$q['state'].'&code=abc')->assertRedirectContains('/admin/reunioes?google=conectado');
        $this->assertSame('reporter@exemplo.com', GoogleAccount::first()->email);
        $this->getJson('/api/v1/admin/meetings/google')->assertJsonPath('data.connected', true);
    }
}
