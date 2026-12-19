<?php

namespace Tests\Feature;

use App\Domains\Communication\Models\Message;
use App\Domains\Company\Models\Company;
use App\Domains\Fleet\Models\Vehicle;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use App\Domains\Transit\Models\LineVariant;
use App\Domains\Transit\Models\Terminal;
use App\Domains\Transit\Models\TransitLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Avisos automáticos da empresa e alertas do passageiro na chegada/saída de terminais. */
class AlertsTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private TransitLine $line;

    private LineVariant $variant; // A → "B"

    private Terminal $a;

    private Terminal $b;

    private User $manager;

    private const DEVICE = 'abcdef0123456789abcdef0123456789';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->travelTo(now()->setTimezone('America/Sao_Paulo')->setTime(12, 0));

        $m = Municipality::first()->id;
        $this->a = Terminal::create(['municipality_id' => $m, 'name' => 'Rodoviária A', 'lat' => -15.7900, 'lng' => -47.9000, 'source' => 'test']);
        $this->b = Terminal::create(['municipality_id' => $m, 'name' => 'Rodoviária B', 'lat' => -15.7900, 'lng' => -47.8600, 'source' => 'test']);

        $this->company = Company::factory()->create();
        $this->line = TransitLine::factory()->withVariants()->create(['company_id' => $this->company->id, 'code' => '0.110']);
        $this->variant = $this->line->variants()->where('direction', 0)->first();
        $this->variant->update(['origin_terminal_id' => $this->a->id, 'destination_terminal_id' => $this->b->id]);
        $this->manager = $this->memberOf($this->company, 'fleet_manager', 'fleet_manager');
    }

    private function device(): array
    {
        return ['X-Device-Id' => self::DEVICE];
    }

    /** Ônibus sai da Rodoviária A e chega à Rodoviária B. Retorna o motorista. */
    private function runTrip(?LineVariant $variant = null): User
    {
        $vehicle = Vehicle::factory()->create(['company_id' => $this->company->id, 'prefix' => '12345']);
        $driver = $this->memberOf($this->company, 'driver', 'driver');
        Sanctum::actingAs($driver);
        $id = $this->postJson('/api/v1/operational/sessions', [
            'vehicle_id' => $vehicle->id, 'line_variant_id' => ($variant ?? $this->variant)->id, 'shift' => 'morning',
        ])->assertCreated()->json('data.id');

        foreach ([[-47.9000, 1800], [-47.8950, 1500], [-47.8800, 900], [-47.8600, 300]] as [$lng, $ago]) {
            $this->postJson("/api/v1/operational/sessions/{$id}/positions", ['samples' => [
                ['lat' => -15.79, 'lng' => $lng, 'recorded_at' => now()->subSeconds($ago)->toIso8601String(), 'accuracy' => 8, 'speed' => 0],
            ]])->assertOk();
        }
        app('auth')->forgetGuards();

        return $driver;
    }

    public function test_company_rule_sends_automatic_message_to_driver_on_arrival(): void
    {
        Sanctum::actingAs($this->manager);
        $this->postJson("/api/v1/admin/companies/{$this->company->id}/alert-rules", [
            'name' => 'Chegada na B', 'event' => 'arrival', 'terminal_id' => $this->b->id,
            'message' => 'Ônibus {prefixo} da linha {linha} chegou em {terminal} às {hora}. Aguarde 10 min.',
            'notify_driver' => true, 'notify_company' => true,
        ])->assertCreated();

        $driver = $this->runTrip();

        $msg = Message::where('is_automatic', true)->sole();
        $this->assertStringContainsString('Ônibus 12345 da linha 0.110 chegou em Rodoviária B às', $msg->body);
        $this->assertSame($driver->id, $msg->conversation->driver_user_id);

        Sanctum::actingAs($driver);
        $this->getJson('/api/v1/operational/messages')->assertJsonPath('data.0.messages.0.sender_name', 'Aviso automático');

        Sanctum::actingAs($this->manager);
        $this->getJson("/api/v1/admin/companies/{$this->company->id}/notifications")
            ->assertOk()->assertJsonPath('unread', 1)
            ->assertJsonPath('data.0.title', fn ($t) => str_contains($t, '12345 chegou a Rodoviária B'));
    }

    public function test_rule_for_other_terminal_or_event_does_not_fire(): void
    {
        Sanctum::actingAs($this->manager);
        $this->postJson("/api/v1/admin/companies/{$this->company->id}/alert-rules", [
            'name' => 'Saída da B', 'event' => 'departure', 'terminal_id' => $this->b->id, 'message' => 'x',
        ])->assertCreated();
        $this->runTrip();
        $this->assertSame(0, Message::where('is_automatic', true)->count());
    }

    public function test_departure_rule_fires_when_leaving_terminal(): void
    {
        Sanctum::actingAs($this->manager);
        $this->postJson("/api/v1/admin/companies/{$this->company->id}/alert-rules", [
            'name' => 'Saída da A', 'event' => 'departure', 'terminal_id' => $this->a->id, 'message' => 'Boa viagem, {destino}!',
        ])->assertCreated();
        $this->runTrip();
        $this->assertSame('Boa viagem, B!', Message::where('is_automatic', true)->sole()->body);
    }

    public function test_other_company_cannot_manage_rules(): void
    {
        $rival = Company::factory()->create();
        Sanctum::actingAs($this->memberOf($rival, 'fleet_manager', 'fleet_manager'));
        $this->postJson("/api/v1/admin/companies/{$this->company->id}/alert-rules", ['name' => 'x', 'event' => 'arrival', 'message' => 'x'])
            ->assertForbidden();

        // Driver não gerencia regras
        Sanctum::actingAs($this->memberOf($this->company, 'driver', 'driver'));
        $this->postJson("/api/v1/admin/companies/{$this->company->id}/alert-rules", ['name' => 'x', 'event' => 'arrival', 'message' => 'x'])
            ->assertForbidden();
    }

    public function test_passenger_alert_for_destination_departure_fires_once(): void
    {
        $this->postJson('/api/v1/passenger-alerts', ['terminal_id' => $this->a->id, 'event' => 'departure', 'destination' => 'b'], $this->device())
            ->assertCreated()->assertJsonPath('data.active', true);
        // Outro destino: não deve disparar
        $this->postJson('/api/v1/passenger-alerts', ['terminal_id' => $this->a->id, 'event' => 'departure', 'destination' => 'Outro Lugar'], $this->device())
            ->assertCreated();

        $this->runTrip();

        $res = $this->getJson('/api/v1/notifications', $this->device())->assertOk()->assertJsonPath('unread', 1);
        $this->assertStringContainsString('0.110 → B saiu de Rodoviária A', $res->json('data.0.title'));

        $alerts = collect($this->getJson('/api/v1/passenger-alerts', $this->device())->json('data'));
        $this->assertFalse($alerts->firstWhere('destination', 'b')['active']); // "uma vez": desativado
        $this->assertTrue($alerts->firstWhere('destination', 'Outro Lugar')['active']);

        $this->postJson('/api/v1/notifications/read', [], $this->device())->assertOk();
        $this->getJson('/api/v1/notifications', $this->device())->assertJsonPath('unread', 0);
    }

    public function test_passenger_alert_on_arrival_by_line_with_repeat(): void
    {
        $this->postJson('/api/v1/passenger-alerts', ['terminal_id' => $this->b->id, 'event' => 'arrival', 'line_id' => $this->line->id, 'repeat' => true], $this->device())
            ->assertCreated();
        $this->runTrip();

        $this->getJson('/api/v1/notifications', $this->device())->assertJsonPath('unread', 1);
        $this->assertTrue($this->getJson('/api/v1/passenger-alerts', $this->device())->json('data.0.active'));
    }

    public function test_alerts_are_private_per_device_and_limited(): void
    {
        $id = $this->postJson('/api/v1/passenger-alerts', ['terminal_id' => $this->a->id, 'event' => 'departure'], $this->device())->json('data.id');

        $other = ['X-Device-Id' => str_repeat('9', 32)];
        $this->getJson('/api/v1/passenger-alerts', $other)->assertJsonCount(0, 'data');
        $this->deleteJson("/api/v1/passenger-alerts/{$id}", [], $other)->assertNotFound();
        $this->getJson('/api/v1/passenger-alerts')->assertStatus(422); // sem cabeçalho

        for ($i = 0; $i < 9; $i++) {
            $this->postJson('/api/v1/passenger-alerts', ['terminal_id' => $this->a->id, 'event' => 'departure'], $this->device())->assertCreated();
        }
        $this->postJson('/api/v1/passenger-alerts', ['terminal_id' => $this->a->id, 'event' => 'departure'], $this->device())
            ->assertStatus(422)->assertJsonPath('error', 'too_many_alerts');
    }

    public function test_terminals_list_shows_departing_and_arriving_lines(): void
    {
        $data = collect($this->getJson('/api/v1/terminals')->assertOk()->json('data'))->keyBy('name');
        $this->assertSame('B', $data['Rodoviária A']['departures'][0]['destination']);
        $this->assertSame('0.110', $data['Rodoviária B']['arrivals'][0]['line_code']);
    }
}
