<?php

namespace Tests\Feature;

use App\Domains\Identity\Models\User;
use App\Domains\Messenger\Models\MessengerMessage;
use App\Domains\Messenger\Services\MessengerService;
use App\Domains\Messenger\Services\PresenceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MessengerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    private function member(string $age = 'adult', string $name = 'Pessoa', array $extra = []): User
    {
        $u = User::factory()->withRole('passenger')->create();
        Sanctum::actingAs($u);
        $this->putJson('/api/v1/messenger/me', ['age' => $age, 'accept_terms' => true, 'display_name' => $name, ...$extra])->assertOk();

        return $u;
    }

    private function as(User $u): static
    {
        Sanctum::actingAs($u);

        return $this;
    }

    private function connect(User $a, User $b): int
    {
        $this->as($a)->postJson('/api/v1/messenger/invitations', ['user_id' => $b->id])->assertCreated();
        $id = $this->as($b)->getJson('/api/v1/messenger/invitations')->json('data.received.0.id');
        $this->as($b)->postJson("/api/v1/messenger/invitations/$id/respond", ['accept' => true])->assertOk();

        return $this->as($a)->postJson('/api/v1/messenger/conversations', ['user_id' => $b->id])->assertOk()->json('data.id');
    }

    public function test_under_min_age_cannot_join_and_presence_is_off_by_default(): void
    {
        Sanctum::actingAs(User::factory()->withRole('passenger')->create());
        $this->putJson('/api/v1/messenger/me', ['age' => 'under', 'accept_terms' => true])->assertForbidden();

        $u = $this->member();
        $me = $this->as($u)->getJson('/api/v1/messenger/me')->json('data');
        $this->assertFalse($me['show_online']);
        $this->assertFalse($me['show_app']);
        $this->assertFalse($me['show_listening']);
    }

    public function test_only_accepted_connections_can_message(): void
    {
        $a = $this->member(name: 'Ana');
        $b = $this->member(name: 'Bruno');
        $this->as($a)->postJson('/api/v1/messenger/conversations', ['user_id' => $b->id])->assertForbidden();

        $conv = $this->connect($a, $b);
        $this->as($a)->postJson("/api/v1/messenger/conversations/$conv/messages", ['body' => 'Fala, Bruno!'])->assertCreated();
        $list = $this->as($b)->getJson('/api/v1/messenger/conversations')->assertOk()->json('data');
        $this->assertSame(1, $list[0]['unread']);
        $this->assertSame('Fala, Bruno!', $list[0]['last_message']['text']);

        // Texto criptografado no banco
        $this->assertStringNotContainsString('Fala, Bruno', (string) DB::table('messenger_messages')->value('body'));

        // Desfeita a conexão, ninguém escreve mais
        $this->as($b)->deleteJson("/api/v1/messenger/connections/{$a->id}")->assertNoContent();
        $this->as($a)->postJson("/api/v1/messenger/conversations/$conv/messages", ['body' => 'oi?'])->assertForbidden();
    }

    public function test_teens_are_not_searchable_cannot_be_invited_by_adults_and_have_contact_filter(): void
    {
        $adult = $this->member(name: 'Carla Adulta');
        $teen = $this->member('teen', 'Carla Teen');
        $this->assertNotContains('Carla Teen', array_column($this->as($adult)->getJson('/api/v1/messenger/people?q=Carla')->json('data'), 'name'));
        $this->as($adult)->postJson('/api/v1/messenger/invitations', ['user_id' => $teen->id])->assertForbidden();
        $this->as($adult)->getJson("/api/v1/messenger/people/{$teen->id}")->assertNotFound();

        // O adolescente pode convidar; a conversa tem filtro de contatos e links
        $conv = $this->connect($teen, $adult);
        $this->as($adult)->postJson("/api/v1/messenger/conversations/$conv/messages", ['body' => 'me chama no whatsapp 61 99999-9999'])->assertStatus(422)->assertJsonPath('error', 'contact_blocked');
        $this->as($adult)->postJson("/api/v1/messenger/conversations/$conv/messages", ['body' => 'veja https://exemplo.com'])->assertStatus(422)->assertJsonPath('error', 'links_blocked');
        $this->as($adult)->postJson("/api/v1/messenger/conversations/$conv/messages", ['body' => 'Bom dia!'])->assertCreated();
    }

    public function test_block_removes_connection_and_hides_person(): void
    {
        $a = $this->member(name: 'Ana');
        $b = $this->member(name: 'Bia');
        $conv = $this->connect($a, $b);
        $this->as($b)->postJson("/api/v1/messenger/blocks/{$a->id}")->assertNoContent();
        $this->as($a)->postJson("/api/v1/messenger/conversations/$conv/messages", ['body' => 'oi'])->assertForbidden();
        $this->as($a)->getJson("/api/v1/messenger/people/{$b->id}")->assertNotFound();
        $this->as($a)->postJson('/api/v1/messenger/invitations', ['user_id' => $b->id])->assertForbidden();
    }

    public function test_presence_and_listening_line_visible_only_to_connections_when_enabled(): void
    {
        Cache::put('msgr:nowplaying', ['station' => 'Rádio da Quebrada', 'artist' => 'MC Teste', 'title' => 'Som da Quebrada', 'program' => null, 'is_live' => false], 60);
        $a = $this->member(name: 'Ana', extra: ['show_online' => true, 'show_app' => true, 'show_listening' => true]);
        $b = $this->member(name: 'Bia');
        $stranger = $this->member(name: 'Caio');
        app(PresenceService::class)->beat($a->id, 'radio_site', true);

        $this->assertNull($this->as($stranger)->getJson("/api/v1/messenger/people/{$a->id}")->json('data.presence'));

        $this->connect($a, $b);
        $p = $this->as($b)->getJson("/api/v1/messenger/people/{$a->id}")->assertOk()->json('data.presence');
        $this->assertTrue($p['online']);
        $this->assertSame('no site da Rádio da Quebrada', $p['where']);
        $this->assertSame('Som da Quebrada', $p['listening']['title']);

        // Desligou a opção: a linha "ouvindo" some
        $this->as($a)->putJson('/api/v1/messenger/me', ['show_listening' => false])->assertOk();
        $this->assertNull($this->as($b)->getJson("/api/v1/messenger/people/{$a->id}")->json('data.presence.listening'));
    }

    public function test_edit_delete_read_and_report_with_evidence(): void
    {
        $a = $this->member(name: 'Ana');
        $b = $this->member(name: 'Bia');
        $conv = $this->connect($a, $b);
        $id = $this->as($a)->postJson("/api/v1/messenger/conversations/$conv/messages", ['body' => 'mensagem ofensiva'])->json('data.id');
        $this->as($a)->patchJson("/api/v1/messenger/messages/$id", ['body' => 'mensagem editada'])->assertOk()->assertJsonPath('data.edited', true);
        $this->as($b)->patchJson("/api/v1/messenger/messages/$id", ['body' => 'x'])->assertForbidden();
        $this->as($a)->deleteJson("/api/v1/messenger/messages/$id")->assertNoContent();
        $this->assertNull($this->as($b)->getJson("/api/v1/messenger/conversations/$conv/messages")->json('data.0.body'));

        $this->as($b)->postJson("/api/v1/messenger/conversations/$conv/read", ['message_id' => $id])->assertNoContent();
        $this->assertSame($id, $this->as($a)->getJson("/api/v1/messenger/conversations/$conv/messages")->json('meta.other_read_id'));

        // Denúncia guarda o trecho (inclusive apagada) e pode bloquear junto
        $this->as($b)->postJson("/api/v1/messenger/conversations/$conv/report", ['message_id' => $id, 'reason' => 'harassment', 'block' => true])->assertCreated();
        $mod = User::factory()->withRole('moderator')->create();
        $r = $this->as($mod)->getJson('/api/v1/admin/messenger/reports')->assertOk()->json('data.0');
        $this->assertSame('mensagem editada', $r['evidence'][0]['body']);
        $this->as($mod)->postJson("/api/v1/admin/messenger/reports/{$r['id']}/resolve", ['action' => 'ban', 'note' => 'assédio'])->assertOk();
        $this->as($a)->getJson('/api/v1/messenger/conversations')->assertForbidden();

        // Passados 30 dias, o texto apagado é eliminado
        $this->travel(31)->days();
        app(MessengerService::class)->purgeDeleted();
        $this->assertNull(MessengerMessage::find($id)->body);
    }

    public function test_regular_users_cannot_see_reports(): void
    {
        $this->member();
        $this->getJson('/api/v1/admin/messenger/reports')->assertForbidden();
    }
}
