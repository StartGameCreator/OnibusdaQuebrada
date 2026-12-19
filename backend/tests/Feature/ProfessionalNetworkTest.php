<?php

namespace Tests\Feature;

use App\Domains\Communication\Models\ChatMessage;
use App\Domains\Company\Models\Company;
use App\Domains\Fleet\Models\Vehicle;
use App\Domains\Identity\Models\User;
use App\Domains\Transit\Models\TransitLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Fase 3 — rede de comunicação entre profissionais verificados. */
class ProfessionalNetworkTest extends TestCase
{
    use RefreshDatabase;

    private Company $a;

    private Company $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->a = Company::factory()->create(['trade_name' => 'Viação A']);
        $this->b = Company::factory()->create(['trade_name' => 'Viação B']);
    }

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('escala.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
    }

    public function test_only_verified_professionals_use_the_network(): void
    {
        Sanctum::actingAs(User::factory()->withRole('passenger')->create());
        $this->getJson('/api/v1/network/rooms')->assertForbidden()->assertJsonPath('error', 'not_verified');

        Sanctum::actingAs($this->memberOf($this->a, 'driver', 'driver', 'pending'));
        $this->getJson('/api/v1/network/rooms')->assertForbidden();
    }

    public function test_direct_message_across_companies_with_read_receipt(): void
    {
        $ana = $this->memberOf($this->a, 'driver', 'driver');
        $beto = $this->memberOf($this->b, 'conductor', 'conductor');

        Sanctum::actingAs($ana);
        $this->getJson('/api/v1/network/directory?q='.urlencode(substr($beto->name, 0, 4)))->assertOk()->assertJsonFragment(['id' => $beto->id]);
        $room = $this->postJson("/api/v1/network/direct/{$beto->id}")->assertCreated()->json('data.id');
        $this->postJson("/api/v1/network/rooms/{$room}/messages", ['body' => 'Trânsito parado na EPTG'])->assertCreated();

        Sanctum::actingAs($beto);
        $this->getJson('/api/v1/network/rooms')->assertJsonPath('data.0.unread', 1)->assertJsonPath('data.0.name', $ana->name);
        $this->getJson("/api/v1/network/rooms/{$room}/messages")->assertJsonPath('data.0.body', 'Trânsito parado na EPTG');

        Sanctum::actingAs($ana);
        $this->getJson("/api/v1/network/rooms/{$room}/messages")->assertJsonPath('data.0.read', true);
        $this->getJson('/api/v1/network/search?q=EPTG')->assertJsonCount(1, 'data');
    }

    public function test_groups_by_company_line_terminal_and_official_channel(): void
    {
        TransitLine::factory()->create(['company_id' => $this->a->id, 'code' => '0.110']);
        $driver = $this->memberOf($this->a, 'driver', 'driver');
        $manager = $this->memberOf($this->a, 'fleet_manager', 'fleet_manager');

        Sanctum::actingAs($driver);
        $groups = collect($this->getJson('/api/v1/network/groups')->assertOk()->json('data'));
        $this->assertTrue($groups->contains(fn ($g) => $g['scope'] === 'line' && $g['name'] === 'Linha 0.110'));
        $this->assertFalse($groups->contains(fn ($g) => $g['scope'] === 'company' && $g['scope_id'] === $this->b->id));

        $this->postJson('/api/v1/network/groups/join', ['scope' => 'company', 'scope_id' => $this->b->id])->assertForbidden();
        $official = $this->postJson('/api/v1/network/groups/join', ['scope' => 'official', 'scope_id' => $this->a->id])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/network/rooms/{$official}/messages", ['body' => 'oi'])->assertForbidden()->assertJsonPath('error', 'announcements_only');

        Sanctum::actingAs($manager);
        $this->postJson('/api/v1/network/groups/join', ['scope' => 'official', 'scope_id' => $this->a->id])->assertCreated();
        $this->postJson("/api/v1/network/rooms/{$official}/messages", ['body' => 'Comunicado: escala de domingo publicada.'])
            ->assertCreated()->assertJsonPath('data.is_announcement', true);
    }

    public function test_private_media_is_served_only_by_signed_url(): void
    {
        Storage::fake('local');
        $ana = $this->memberOf($this->a, 'driver', 'driver');
        $bia = $this->memberOf($this->a, 'driver', 'driver');
        Sanctum::actingAs($ana);
        $room = $this->postJson("/api/v1/network/direct/{$bia->id}")->json('data.id');

        $res = $this->post("/api/v1/network/rooms/{$room}/messages", ['file' => $this->pdf()], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.kind', 'document');
        $url = $res->json('data.attachment.url');

        $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(strtok($url, '?'))->assertForbidden(); // sem assinatura

        // Tipo proibido
        $this->post("/api/v1/network/rooms/{$room}/messages", ['file' => UploadedFile::fake()->createWithContent('x.html', '<html><script>alert(1)</script></html>')], ['Accept' => 'application/json'])
            ->assertStatus(422);
    }

    public function test_cannot_send_while_driving_and_block_works(): void
    {
        $ana = $this->memberOf($this->a, 'driver', 'driver');
        $bia = $this->memberOf($this->a, 'conductor', 'conductor');
        $line = TransitLine::factory()->withVariants()->create(['company_id' => $this->a->id]);
        $vehicle = Vehicle::factory()->create(['company_id' => $this->a->id]);

        Sanctum::actingAs($ana);
        $room = $this->postJson("/api/v1/network/direct/{$bia->id}")->json('data.id');
        $sid = $this->postJson('/api/v1/operational/sessions', ['vehicle_id' => $vehicle->id, 'line_variant_id' => $line->variants()->first()->id, 'shift' => 'morning'])->json('data.id');
        $this->postJson("/api/v1/operational/sessions/{$sid}/positions", ['samples' => [['lat' => -15.79, 'lng' => -47.88, 'recorded_at' => now()->toIso8601String(), 'accuracy' => 8, 'speed' => 45]]]);
        $this->postJson("/api/v1/network/rooms/{$room}/messages", ['body' => 'oi'])->assertStatus(422)->assertJsonPath('error', 'vehicle_moving');

        Sanctum::actingAs($bia);
        $this->postJson("/api/v1/network/blocks/{$ana->id}")->assertOk();
        $this->postJson("/api/v1/network/rooms/{$room}/messages", ['body' => 'oi'])->assertForbidden()->assertJsonPath('error', 'blocked');
    }

    public function test_report_and_moderation_removes_message_and_suspends(): void
    {
        $ana = $this->memberOf($this->a, 'driver', 'driver');
        $bia = $this->memberOf($this->a, 'driver', 'driver');
        Sanctum::actingAs($ana);
        $room = $this->postJson("/api/v1/network/direct/{$bia->id}")->json('data.id');
        $msgId = $this->postJson("/api/v1/network/rooms/{$room}/messages", ['body' => 'conteúdo ofensivo'])->json('data.id');

        Sanctum::actingAs($bia);
        $this->postJson("/api/v1/network/messages/{$msgId}/report", ['reason' => 'harassment'])->assertCreated();

        Sanctum::actingAs(User::factory()->withRole('moderator')->create());
        $report = $this->getJson('/api/v1/admin/chat-reports')->assertOk()->assertJsonPath('data.0.message.original_body', 'conteúdo ofensivo')->json('data.0.id');
        $this->patchJson("/api/v1/admin/chat-reports/{$report}", ['action' => 'remove', 'suspend_days' => 3])->assertOk();

        $this->assertTrue(ChatMessage::withTrashed()->find($msgId)->trashed());
        Sanctum::actingAs($ana->fresh());
        $this->getJson('/api/v1/network/rooms')->assertForbidden()->assertJsonPath('error', 'chat_suspended');
    }
}
