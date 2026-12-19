<?php

namespace Tests\Feature;

use App\Domains\Company\Models\Company;
use App\Domains\Fleet\Models\Vehicle;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use App\Domains\Transit\Models\LineVariant;
use App\Domains\Transit\Models\Terminal;
use App\Domains\Transit\Models\TransitLine;
use App\Domains\Trip\Models\TerminalVisit;
use App\Domains\Trip\Models\Trip;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Painel de operação da empresa: frota, mensagens, rodoviárias, tempo de percurso e ocorrências. */
class CompanyOperationsTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Company $rival;

    private LineVariant $variant;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->company = Company::factory()->create(['trade_name' => 'Viação Quebrada']);
        $this->rival = Company::factory()->create(['trade_name' => 'Viação Rival']);
        $line = TransitLine::factory()->withVariants()->create(['company_id' => $this->company->id]);
        $this->variant = $line->variants()->where('direction', 0)->first();
        $this->manager = $this->memberOf($this->company, 'fleet_manager', 'fleet_manager');

        $m = Municipality::first()->id;
        Terminal::create(['municipality_id' => $m, 'name' => 'Rodoviária A', 'lat' => -15.7900, 'lng' => -47.9000, 'source' => 'test']);
        Terminal::create(['municipality_id' => $m, 'name' => 'Rodoviária B', 'lat' => -15.7900, 'lng' => -47.8600, 'source' => 'test']);
    }

    /** Motorista da empresa em operação; retorna [motorista, veículo, id da sessão]. */
    private function driverOperating(): array
    {
        $vehicle = Vehicle::factory()->create(['company_id' => $this->company->id, 'capacity' => 80]);
        $driver = $this->memberOf($this->company, 'driver', 'driver');
        Sanctum::actingAs($driver);
        $id = $this->postJson('/api/v1/operational/sessions', [
            'vehicle_id' => $vehicle->id, 'line_variant_id' => $this->variant->id, 'shift' => 'morning',
        ])->assertCreated()->json('data.id');

        return [$driver, $vehicle, $id];
    }

    private function ping(string $session, float $lng, int $secondsAgo = 0, float $speed = 0): void
    {
        $this->postJson("/api/v1/operational/sessions/{$session}/positions", ['samples' => [
            ['lat' => -15.7900, 'lng' => $lng, 'recorded_at' => now()->subSeconds($secondsAgo)->toIso8601String(), 'accuracy' => 8, 'speed' => $speed],
        ]])->assertOk();
    }

    public function test_fleet_shows_all_company_buses_with_operator_and_onboard(): void
    {
        [$driver, $vehicle, $session] = $this->driverOperating();
        $this->ping($session, -47.88);
        Vehicle::factory()->create(['company_id' => $this->company->id]); // parado
        Vehicle::factory()->create(['company_id' => $this->rival->id]);   // de outra empresa

        $this->postJson("/api/v1/vehicles/{$vehicle->id}/onboard", ['device_id' => str_repeat('a', 32), 'lat' => -15.79, 'lng' => -47.88])->assertCreated();

        Sanctum::actingAs($this->manager);
        $res = $this->getJson("/api/v1/admin/companies/{$this->company->id}/operations/fleet")->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('summary.in_operation', 1);
        $op = collect($res->json('data'))->firstWhere('id', $vehicle->id)['operation'];
        $this->assertSame($driver->name, $op['operator']);
        $this->assertSame('1–2', $op['onboard']['label']);

        $this->getJson("/api/v1/admin/companies/{$this->rival->id}/operations/fleet")->assertForbidden();
    }

    public function test_company_and_driver_exchange_messages(): void
    {
        [$driver, , $session] = $this->driverOperating();
        $this->ping($session, -47.88, 0, 0);

        Sanctum::actingAs($this->manager);
        $this->postJson("/api/v1/admin/companies/{$this->company->id}/messages", ['body' => 'Desvio na EPTG, siga pela via marginal.', 'driver_user_id' => $driver->id])
            ->assertCreated()->assertJsonPath('sent', 1);

        Sanctum::actingAs($driver);
        $inbox = $this->getJson('/api/v1/operational/messages')->assertOk()->assertJsonPath('data.0.unread', 1);
        $conv = $inbox->json('data.0.conversation_id');
        $this->postJson("/api/v1/operational/conversations/{$conv}/read")->assertOk();
        $this->postJson("/api/v1/operational/messages/{$this->company->id}", ['body' => 'Ok, entendido.', 'quick' => true])->assertCreated();

        Sanctum::actingAs($this->manager);
        $list = $this->getJson("/api/v1/admin/companies/{$this->company->id}/conversations")->assertOk();
        $row = collect($list->json('data'))->firstWhere('driver_user_id', $driver->id);
        $this->assertSame(1, $row['unread']);
        $this->assertNotNull($row['on_duty']);

        $this->getJson("/api/v1/admin/companies/{$this->company->id}/conversations/{$conv}/messages")
            ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.read_at', fn ($v) => $v !== null);

        // Outra empresa não lê esta conversa
        Sanctum::actingAs($this->memberOf($this->rival, 'fleet_manager', 'fleet_manager'));
        $this->getJson("/api/v1/admin/companies/{$this->company->id}/conversations/{$conv}/messages")->assertForbidden();
        $this->getJson("/api/v1/admin/companies/{$this->rival->id}/conversations/{$conv}/messages")->assertNotFound();
    }

    public function test_broadcast_reaches_all_approved_operators(): void
    {
        $this->memberOf($this->company, 'driver', 'driver');
        $this->memberOf($this->company, 'conductor', 'conductor');
        $this->memberOf($this->company, 'driver', 'driver', 'pending'); // não recebe

        Sanctum::actingAs($this->manager);
        $this->postJson("/api/v1/admin/companies/{$this->company->id}/messages", ['body' => 'Comunicado: reunião às 18h.'])
            ->assertCreated()->assertJsonPath('sent', 2)->assertJsonPath('data.0.is_broadcast', true);
    }

    public function test_driver_cannot_send_message_while_moving(): void
    {
        [, , $session] = $this->driverOperating();
        $this->ping($session, -47.88, 0, 40);
        $this->postJson("/api/v1/operational/messages/{$this->company->id}", ['body' => 'oi'])
            ->assertStatus(422)->assertJsonPath('error', 'vehicle_moving');
    }

    public function test_terminal_check_in_out_and_average_trip_time(): void
    {
        // Meio-dia em Brasília: todos os eventos caem no mesmo dia local
        $this->travelTo(now()->setTimezone('America/Sao_Paulo')->setTime(12, 0));
        [, , $session] = $this->driverOperating();
        // Rodoviária A (check-in) → sai → chega à Rodoviária B 30 min depois
        $this->ping($session, -47.9000, 2400);
        $this->ping($session, -47.8950, 2100); // ~535 m: check-out de A
        $this->ping($session, -47.8800, 1200);
        $this->ping($session, -47.8600, 300);  // check-in em B

        $this->assertSame(2, TerminalVisit::count());
        $this->assertSame(1, Trip::count());
        $this->assertEqualsWithDelta(1800, Trip::first()->duration_s, 1);

        Sanctum::actingAs($this->manager);
        $events = $this->getJson("/api/v1/admin/companies/{$this->company->id}/operations/terminal-events")->assertOk()->json('data');
        $this->assertSame('Rodoviária B', $events[0]['terminal']);
        $this->assertNull($events[0]['check_out']);
        $this->assertNotNull($events[1]['check_out']);

        $this->getJson("/api/v1/admin/companies/{$this->company->id}/operations/trip-times?days=7")->assertOk()
            ->assertJsonPath('data.0.trips', 1)
            ->assertJsonPath('data.0.avg_min', 30.0)
            ->assertJsonPath('data.0.route', 'Rodoviária A → Rodoviária B');
    }

    public function test_panel_sees_occurrences_from_any_company_without_foreign_names(): void
    {
        // Ocorrência registrada por motorista da empresa rival
        $rivalLine = TransitLine::factory()->withVariants()->create(['company_id' => $this->rival->id]);
        $rivalVehicle = Vehicle::factory()->create(['company_id' => $this->rival->id]);
        $rivalDriver = $this->memberOf($this->rival, 'driver', 'driver');
        Sanctum::actingAs($rivalDriver);
        $sid = $this->postJson('/api/v1/operational/sessions', [
            'vehicle_id' => $rivalVehicle->id, 'line_variant_id' => $rivalLine->variants()->first()->id, 'shift' => 'morning',
        ])->json('data.id');
        $this->ping($sid, -47.88);
        $this->postJson('/api/v1/operational/occurrences', ['category' => 'assistance', 'lat' => -15.79, 'lng' => -47.88, 'description' => 'Passageiro passando mal'])
            ->assertCreated();

        // Ocorrência do próprio motorista
        [$ownDriver, , $session] = $this->driverOperating();
        $this->ping($session, -47.89);
        $this->postJson('/api/v1/operational/occurrences', ['category' => 'broken_bus', 'lat' => -15.70, 'lng' => -47.89])->assertCreated();

        Sanctum::actingAs($this->manager);
        $res = $this->getJson("/api/v1/admin/companies/{$this->company->id}/operations/occurrences")->assertOk();
        $items = collect($res->json('data'));
        $this->assertCount(2, $items);

        $foreign = $items->firstWhere('category', 'assistance');
        $this->assertSame('Viação Rival', $foreign['reported_by_company']);
        $this->assertNull($foreign['reporter']);
        $this->assertTrue($foreign['urgent']);
        $this->assertStringNotContainsString($rivalDriver->name, $res->getContent());

        $own = $items->firstWhere('category', 'broken_bus');
        $this->assertSame($ownDriver->name, $own['reporter']);
        $this->assertTrue($own['own_company']);
    }
}
