<?php

namespace Tests\Feature;

use App\Domains\Carangos\Models\CarEvent;
use App\Domains\Carangos\Services\CarEventService;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CarangosEventsTest extends TestCase
{
    use RefreshDatabase;

    private int $bsb;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        Storage::fake('public');
        Storage::fake('local');
        $this->bsb = Municipality::where('slug', 'brasilia-df')->value('id');
    }

    private function as(User $u): static
    {
        Sanctum::actingAs($u);

        return $this;
    }

    private function payload(array $over = []): array
    {
        return [
            'kind' => 'meetup', 'title' => 'Encontro de Fuscas da Ceilândia', 'summary' => 'Encontro mensal de VW a ar com exposição, troca de peças e música.',
            'body' => 'Traga seu antigo! Entrada livre para o público. Expositor chega a partir das 7h.', 'themes' => ['vw_air', 'cars', 'xyz'],
            'starts_at' => now()->addDays(10)->setTime(8, 0)->toDateTimeString(), 'ends_at' => now()->addDays(10)->setTime(14, 0)->toDateTimeString(),
            'venue' => 'Praça do Cidadão', 'address' => 'QNN 13, Ceilândia', 'municipality_id' => $this->bsb, 'lat' => -15.8123456, 'lng' => -48.1098765,
            'free' => true, 'exhibitors_welcome' => true, 'organizer' => 'Clube do Fusca DF', 'organizer_url' => 'https://instagram.com/clubedofuscadf', 'accept_terms' => true, ...$over,
        ];
    }

    private function published(User $owner, array $over = []): int
    {
        $id = $this->as($owner)->postJson('/api/v1/carangos/me/events', $this->payload($over))->assertCreated()->json('data.id');
        $this->as(User::factory()->withRole('moderator')->create())->postJson("/api/v1/admin/carangos/events/$id/decide", ['action' => 'approve'])->assertOk();

        return $id;
    }

    public function test_events_are_moderated_and_illegal_or_bad_events_are_refused(): void
    {
        $org = User::factory()->withRole('passenger')->create();
        $this->as($org)->postJson('/api/v1/carangos/me/events', $this->payload(['accept_terms' => false]))->assertStatus(422);
        $this->postJson('/api/v1/carangos/me/events', $this->payload(['summary' => 'Racha na avenida depois do encontro, vem geral!']))->assertStatus(422)->assertJsonPath('error', 'illegal_event');
        $this->postJson('/api/v1/carangos/me/events', $this->payload(['body' => 'Mais info em https://exemplo.com e no grupo do zap']))->assertStatus(422)->assertJsonPath('error', 'link_in_text');
        $this->postJson('/api/v1/carangos/me/events', $this->payload(['starts_at' => now()->subDays(2)->toDateTimeString(), 'ends_at' => null]))->assertStatus(422)->assertJsonPath('error', 'past_date');
        $this->postJson('/api/v1/carangos/me/events', $this->payload(['organizer_url' => 'http://inseguro.com']))->assertStatus(422)->assertJsonPath('error', 'invalid_url');

        $id = $this->postJson('/api/v1/carangos/me/events', $this->payload())->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.themes', ['vw_air', 'cars'])->json('data.id');
        $this->as(User::factory()->withRole('passenger')->create())->getJson("/api/v1/carangos/events/$id")->assertNotFound();
        $this->getJson('/api/v1/carangos/events')->assertOk()->assertJsonPath('meta.total', 0);

        $this->as(User::factory()->withRole('moderator')->create())->postJson("/api/v1/admin/carangos/events/$id/decide", ['action' => 'approve'])->assertOk()->assertJsonPath('data.status', 'published');
        $this->getJson('/api/v1/carangos/events')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.kind_label', 'Encontro');
        $this->getJson('/api/v1/carangos/events/feed')->assertOk()->assertJsonPath('data.0.type', 'event');
    }

    public function test_rsvp_updates_notify_going_and_date_change_becomes_an_update(): void
    {
        Event::fake([\App\Domains\Messenger\Events\MessengerEvent::class]);
        $org = User::factory()->withRole('passenger')->create();
        $id = $this->published($org);
        $fan = User::factory()->withRole('passenger')->create();
        $this->as($fan)->postJson("/api/v1/carangos/me/events/$id/rsvp", ['going' => true, 'exhibiting' => true])->assertOk()->assertJsonPath('data.going_count', 1)->assertJsonPath('data.exhibiting', true);
        $this->getJson("/api/v1/carangos/events/$id")->assertOk()->assertJsonPath('data.going', true);
        $this->getJson('/api/v1/carangos/me/events/going')->assertOk()->assertJsonPath('data.0.id', $id);

        $this->as($org)->patchJson("/api/v1/carangos/me/events/$id", ['starts_at' => now()->addDays(17)->setTime(9, 0)->toDateTimeString(), 'ends_at' => now()->addDays(17)->setTime(15, 0)->toDateTimeString()])
            ->assertOk()->assertJsonPath('data.status', 'published')->assertJsonPath('data.updates.0.kind', 'changed');
        $this->postJson("/api/v1/carangos/me/events/$id/updates", ['body' => 'Vai ter food truck e sorteio de miniaturas.'])->assertCreated();
        Event::assertDispatched(\App\Domains\Messenger\Events\MessengerEvent::class, fn ($e) => $e->name === 'carangos.event_update' && in_array($fan->id, $e->userIds, true));
        $this->getJson('/api/v1/carangos/me/events')->assertOk()->assertJsonPath('data.0.exhibitors_count', 1);

        // Texto novo volta para a moderação
        $this->patchJson("/api/v1/carangos/me/events/$id", ['summary' => 'Encontro mensal de VW a ar, agora com concurso de originalidade.'])->assertOk()->assertJsonPath('data.status', 'pending');
    }

    public function test_cancel_keeps_event_visible_with_notice_and_ics_and_og_work(): void
    {
        $org = User::factory()->withRole('passenger')->create();
        $id = $this->published($org, ['title' => 'Exposição de Opalas e Caravans no Taguaparque', 'kind' => 'exhibition']);
        $ics = $this->get("/api/v1/carangos/events/$id/ics")->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8')->getContent();
        $this->assertStringContainsString("BEGIN:VEVENT\r\n", $ics);
        $this->assertStringContainsString('STATUS:CONFIRMED', $ics);
        foreach (explode("\r\n", $ics) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line));
            $this->assertTrue(mb_check_encoding($line, 'UTF-8'));
        }
        $this->get("/api/v1/carangos/events/og/$id")->assertOk()->assertSee('Exposição de Opalas e Caravans no Taguaparque', false);

        $this->as($org)->postJson("/api/v1/carangos/me/events/$id/cancel", ['reason' => 'Previsão de chuva forte no domingo.'])->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->getJson("/api/v1/carangos/events/$id")->assertOk()->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.cancel_reason', 'Evento cancelado: Previsão de chuva forte no domingo.');
        $this->assertStringContainsString('STATUS:CANCELLED', $this->get("/api/v1/carangos/events/$id/ics")->getContent());
        $this->as(User::factory()->withRole('passenger')->create())->postJson("/api/v1/carangos/me/events/$id/rsvp", ['going' => true])->assertStatus(410);
        $this->as($org)->deleteJson("/api/v1/carangos/me/events/$id")->assertStatus(422);
    }

    public function test_weekend_range_and_cover_photo_and_reports(): void
    {
        $svc = app(CarEventService::class);
        [$s, $e] = $svc->weekend(CarbonImmutable::parse('2026-12-09 10:00'));   // quarta
        $this->assertSame(['2026-12-12 00:00', '2026-12-13 23:59'], [$s->format('Y-m-d H:i'), $e->format('Y-m-d H:i')]);
        [$s, $e] = $svc->weekend(CarbonImmutable::parse('2026-12-13 10:00'));   // domingo
        $this->assertSame(['2026-12-13', '2026-12-13'], [$s->format('Y-m-d'), $e->format('Y-m-d')]);

        $org = User::factory()->withRole('passenger')->create();
        $id = $this->published($org);
        $im = imagecreatetruecolor(1080, 1350);
        $p = tempnam(sys_get_temp_dir(), 'e').'.jpg';
        imagejpeg($im, $p, 90);
        $this->as($org)->post("/api/v1/carangos/me/events/$id/photos", ['photo' => new UploadedFile($p, 'cartaz.jpg', 'image/jpeg', null, true)], ['Accept' => 'application/json'])->assertCreated();
        $this->assertNotNull(CarEvent::find($id)->cover_photo_id);
        $this->getJson("/api/v1/carangos/events/$id")->assertOk()->assertJsonPath('data.cover.status', 'ready');

        $this->postJson("/api/v1/carangos/events/$id/report", ['reason' => 'fake', 'details' => 'Esse lugar nem existe'])->assertNoContent();
        $this->as(User::factory()->withRole('moderator')->create())->getJson('/api/v1/admin/carangos/event-reports')->assertOk()->assertJsonPath('data.0.reason', 'fake');
        $this->getJson('/api/v1/admin/carangos/events?status=published')->assertOk()->assertJsonPath('data.0.reports', 1);
        $this->as(User::factory()->withRole('passenger')->create())->getJson('/api/v1/admin/carangos/events')->assertForbidden();
    }
}
