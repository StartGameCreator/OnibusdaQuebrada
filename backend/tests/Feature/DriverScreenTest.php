<?php

namespace Tests\Feature;

use App\Domains\Company\Models\Company;
use App\Domains\Fleet\Models\Vehicle;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use App\Domains\Occurrence\Models\Occurrence;
use App\Domains\Transit\Models\BusStop;
use App\Domains\Transit\Models\LineVariant;
use App\Domains\Transit\Models\TransitLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Tela do motorista: rota, frota da empresa, passageiros nos pontos e ocorrências. */
class DriverScreenTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private LineVariant $variant;

    private BusStop $stop;

    private const ROUTE = [[-47.90, -15.79], [-47.88, -15.79], [-47.86, -15.79]];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->company = Company::factory()->create();
        $line = TransitLine::factory()->withVariants()->create(['company_id' => $this->company->id]);
        $this->variant = $line->variants()->where('direction', 0)->first();
        $this->variant->update(['route_geojson' => ['type' => 'LineString', 'coordinates' => self::ROUTE]]);

        $this->stop = BusStop::create([
            'municipality_id' => Municipality::first()->id, 'name' => 'Ponto Teste', 'lat' => -15.79, 'lng' => -47.88, 'source' => 'test',
        ]);
        $this->variant->stops()->attach($this->stop->id, ['sequence' => 1]);
    }

    /** Inicia operação e envia uma posição parada; retorna [usuário, id da sessão]. */
    private function operating(string $role = 'driver', float $speed = 0, float $lng = -47.90): array
    {
        $vehicle = Vehicle::factory()->create(['company_id' => $this->company->id]);
        $user = $this->memberOf($this->company, $role, $role);
        Sanctum::actingAs($user);
        $id = $this->postJson('/api/v1/operational/sessions', [
            'vehicle_id' => $vehicle->id, 'line_variant_id' => $this->variant->id, 'shift' => 'morning',
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/operational/sessions/{$id}/positions", ['samples' => [
            ['lat' => -15.79, 'lng' => $lng, 'recorded_at' => now()->toIso8601String(), 'accuracy' => 8, 'speed' => $speed],
        ]])->assertOk();

        return [$user, $id];
    }

    public function test_overview_shows_route_stops_and_only_own_company_fleet(): void
    {
        [, $colleagueSession] = $this->operating('driver', 0, -47.88);

        // Ônibus de outra empresa operando ao mesmo tempo
        $other = Company::factory()->create();
        $otherLine = TransitLine::factory()->withVariants()->create(['company_id' => $other->id]);
        $otherVehicle = Vehicle::factory()->create(['company_id' => $other->id, 'prefix' => 'ALHEIO']);
        $otherDriver = $this->memberOf($other, 'driver', 'driver');
        Sanctum::actingAs($otherDriver);
        $oid = $this->postJson('/api/v1/operational/sessions', [
            'vehicle_id' => $otherVehicle->id, 'line_variant_id' => $otherLine->variants()->first()->id, 'shift' => 'morning',
        ])->json('data.id');
        $this->postJson("/api/v1/operational/sessions/{$oid}/positions", ['samples' => [
            ['lat' => -15.80, 'lng' => -47.88, 'recorded_at' => now()->toIso8601String(), 'accuracy' => 8],
        ]])->assertOk();

        [, $mySession] = $this->operating();

        $res = $this->getJson("/api/v1/operational/sessions/{$mySession}/overview")->assertOk();
        $res->assertJsonCount(3, 'data.route.coordinates')
            ->assertJsonPath('data.stops.0.name', 'Ponto Teste')
            ->assertJsonCount(1, 'data.fleet'); // só o colega da mesma empresa
        $this->assertStringNotContainsString('ALHEIO', $res->getContent());
        $this->assertNotNull($colleagueSession);
    }

    public function test_overview_is_private_to_session_owner(): void
    {
        [, $session] = $this->operating();
        Sanctum::actingAs($this->memberOf($this->company, 'conductor', 'conductor'));
        $this->getJson("/api/v1/operational/sessions/{$session}/overview")->assertForbidden();
    }

    public function test_passengers_waiting_are_counted_anonymously_and_bucketed(): void
    {
        $line = $this->variant->transit_line_id;
        $this->postJson("/api/v1/stops/{$this->stop->id}/waiting", ['device_id' => str_repeat('a', 32), 'line_id' => $line])
            ->assertCreated()->assertJsonPath('waiting.label', '1–2');

        // O mesmo aparelho não conta duas vezes
        $this->postJson("/api/v1/stops/{$this->stop->id}/waiting", ['device_id' => str_repeat('a', 32)])->assertCreated();
        $this->postJson("/api/v1/stops/{$this->stop->id}/waiting", ['device_id' => str_repeat('b', 32)])->assertCreated();
        $this->postJson("/api/v1/stops/{$this->stop->id}/waiting", ['device_id' => str_repeat('c', 32)])
            ->assertJsonPath('waiting.label', '3');

        [, $session] = $this->operating();
        $this->getJson("/api/v1/operational/sessions/{$session}/overview")
            ->assertJsonPath('data.stops.0.waiting.label', '3')
            ->assertJsonMissingPath('data.stops.0.device_hash');

        // Cancelar ("já embarquei") reduz a contagem; aviso vencido deixa de contar
        $this->deleteJson('/api/v1/stops/waiting', ['device_id' => str_repeat('c', 32)])->assertNoContent();
        $this->travel(21)->minutes();
        $this->getJson("/api/v1/operational/sessions/{$session}/overview")->assertJsonPath('data.stops.0.waiting.label', '0');
    }

    public function test_line_that_does_not_serve_stop_is_rejected(): void
    {
        $foreign = TransitLine::factory()->create();
        $this->postJson("/api/v1/stops/{$this->stop->id}/waiting", ['device_id' => str_repeat('a', 32), 'line_id' => $foreign->id])
            ->assertStatus(422)->assertJsonValidationErrors('line_id');
    }

    public function test_driver_reports_occurrence_only_when_stopped(): void
    {
        $this->operating('driver', 40); // em movimento
        $this->postJson('/api/v1/operational/occurrences', ['category' => 'accident', 'lat' => -15.79, 'lng' => -47.88])
            ->assertStatus(422)->assertJsonPath('error', 'vehicle_moving');

        $this->postJson('/api/v1/operational/occurrences', ['category' => 'accident', 'lat' => -15.79, 'lng' => -47.88, 'speed' => 30])
            ->assertStatus(422)->assertJsonPath('error', 'vehicle_moving');
    }

    public function test_occurrence_flow_report_merge_confirm_and_alert_on_route(): void
    {
        [$reporter] = $this->operating();
        $id = $this->postJson('/api/v1/operational/occurrences', [
            'category' => 'road_hazard', 'lat' => -15.7905, 'lng' => -47.885, 'description' => 'Árvore caída na faixa da direita',
        ])->assertCreated()->assertJsonPath('data.source_label', 'Relato colaborativo')->json('data.id');

        // Público vê o alerta, sem quem relatou
        $public = $this->getJson('/api/v1/occurrences')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->assertStringNotContainsString($reporter->name, $public->getContent());

        // Relator não confirma o próprio relato
        $this->postJson("/api/v1/operational/occurrences/{$id}/vote", ['vote' => 'confirm'])->assertStatus(422);

        // Colega relata a mesma coisa perto → vira confirmação; segundo colega confirma → "confirmado"
        $this->operating('conductor');
        $this->postJson('/api/v1/operational/occurrences', ['category' => 'road_hazard', 'lat' => -15.7906, 'lng' => -47.8851])
            ->assertOk()->assertJsonPath('merged', true);
        [, $session] = $this->operating('driver');
        $this->postJson("/api/v1/operational/occurrences/{$id}/vote", ['vote' => 'confirm'])
            ->assertOk()->assertJsonPath('data.status', 'confirmed');

        // Aparece no mapa do motorista porque está a menos de 400 m da rota
        $this->getJson("/api/v1/operational/sessions/{$session}/overview")
            ->assertJsonPath('data.occurrences.0.id', $id)
            ->assertJsonPath('data.occurrences.0.road_alert', true);

        $this->assertSame(1, Occurrence::count());
    }

    public function test_far_occurrences_are_not_shown_to_driver(): void
    {
        [, $session] = $this->operating();
        $this->postJson('/api/v1/operational/occurrences', ['category' => 'accident', 'lat' => -15.75, 'lng' => -47.88])->assertCreated();
        $this->getJson("/api/v1/operational/sessions/{$session}/overview")->assertJsonCount(0, 'data.occurrences');
    }

    public function test_passenger_cannot_report_and_inspector_can_make_official(): void
    {
        Sanctum::actingAs(User::factory()->withRole('passenger')->create());
        $this->postJson('/api/v1/operational/occurrences', ['category' => 'accident', 'lat' => -15.79, 'lng' => -47.88])->assertForbidden();

        $this->operating();
        $id = $this->postJson('/api/v1/operational/occurrences', ['category' => 'accident', 'lat' => -15.79, 'lng' => -47.88])->json('data.id');

        Sanctum::actingAs($this->memberOf($this->company, 'inspector', 'inspector'));
        $this->patchJson("/api/v1/admin/occurrences/{$id}", ['status' => 'official'])
            ->assertOk()->assertJsonPath('data.is_official', true)->assertJsonPath('data.source_label', 'Oficial');
    }

    public function test_occurrences_expire(): void
    {
        $this->operating();
        $this->postJson('/api/v1/operational/occurrences', ['category' => 'congestion', 'lat' => -15.79, 'lng' => -47.88])->assertCreated();
        $this->travel(46)->minutes();
        $this->getJson('/api/v1/occurrences')->assertJsonCount(0, 'data');
    }
}
