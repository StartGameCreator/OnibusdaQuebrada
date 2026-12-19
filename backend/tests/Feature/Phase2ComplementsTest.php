<?php

namespace Tests\Feature;

use App\Domains\Company\Models\Company;
use App\Domains\Fleet\Models\Vehicle;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use App\Domains\Notification\Services\ApproachingAlertService;
use App\Domains\Schedule\Models\Holiday;
use App\Domains\Schedule\Models\Schedule;
use App\Domains\Schedule\Models\ServiceCalendar;
use App\Domains\Transit\Models\BusStop;
use App\Domains\Transit\Models\LineVariant;
use App\Domains\Transit\Models\Terminal;
use App\Domains\Transit\Models\TransitLine;
use App\Integrations\GTFS\GtfsImporter;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use ZipArchive;

/** GTFS, feriados, favoritos, alerta de chegada ao ponto, convite de empresa, LGPD e rádio. */
class Phase2ComplementsTest extends TestCase
{
    use RefreshDatabase;

    private const DEVICE = ['X-Device-Id' => 'feedfacefeedfacefeedfacefeedface'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    private function gtfsZip(): string
    {
        $files = [
            'stops.txt' => "stop_id,stop_code,stop_name,stop_lat,stop_lon,location_type,parent_station\n"
                ."T1,,Rodoviária Teste,-15.7939,-47.8828,1,\n"
                ."S1,1001,Plataforma A,-15.7940,-47.8830,0,T1\n"
                ."S2,1002,Parada Meio,-15.8000,-47.9000,0,\n"
                ."S3,1003,Parada Fim,-15.8100,-47.9200,0,\n",
            'routes.txt' => "route_id,route_short_name,route_long_name,route_type,route_color\nR1,0.999,Linha de Teste GTFS,3,FFD500\n",
            'trips.txt' => "route_id,service_id,trip_id,trip_headsign,direction_id,shape_id\nR1,WK,TR1,Parada Fim,0,SH1\nR1,WK,TR2,Parada Fim,0,SH1\n",
            'stop_times.txt' => "trip_id,arrival_time,departure_time,stop_id,stop_sequence\n"
                ."TR1,06:00:00,06:00:00,S1,1\nTR1,06:10:00,06:10:00,S2,2\nTR1,06:25:00,06:25:00,S3,3\n"
                ."TR2,25:10:00,25:10:00,S1,1\nTR2,25:20:00,25:20:00,S2,2\nTR2,25:35:00,25:35:00,S3,3\n",
            'calendar.txt' => "service_id,monday,tuesday,wednesday,thursday,friday,saturday,sunday,start_date,end_date\nWK,1,1,1,1,1,0,0,20260101,20271231\n",
            'shapes.txt' => "shape_id,shape_pt_lat,shape_pt_lon,shape_pt_sequence\nSH1,-15.7940,-47.8830,1\nSH1,-15.8000,-47.9000,2\nSH1,-15.8100,-47.9200,3\n",
        ];
        $path = tempnam(sys_get_temp_dir(), 'gtfs').'.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();

        return $path;
    }

    public function test_gtfs_import_creates_catalog_as_pending_validation(): void
    {
        $result = app(GtfsImporter::class)->import($this->gtfsZip(), 'SEMOB-DF', Municipality::first()->id);

        $this->assertSame(['stops' => 3, 'terminals' => 1, 'lines' => 1, 'variants' => 1, 'route_stops' => 3, 'calendars' => 1, 'schedules' => 2], $result['stats']);

        $line = TransitLine::where('code', '0.999')->sole();
        $this->assertSame('gtfs:SEMOB-DF', $line->source);
        $this->assertSame('pending', $line->validation_status);
        $this->assertSame('#FFD500', $line->color);

        $variant = $line->variants()->sole();
        $this->assertSame('Parada Fim', $variant->destination);
        $this->assertSame(Terminal::where('name', 'Rodoviária Teste')->value('id'), $variant->origin_terminal_id);
        $this->assertCount(3, $variant->route_geojson['coordinates']);
        $this->assertSame(['Plataforma A', 'Parada Meio', 'Parada Fim'], $variant->stops->pluck('name')->all());

        // 25:10 do GTFS = 01:10 do dia seguinte
        $this->assertEqualsCanonicalizing(['06:00:00', '01:10:00'], Schedule::pluck('departure_time')->all());

        // Reimportar não duplica
        app(GtfsImporter::class)->import($this->gtfsZip(), 'SEMOB-DF', Municipality::first()->id);
        $this->assertSame(1, TransitLine::count());
        $this->assertSame(3, BusStop::count());
        $this->assertSame(2, Schedule::count());
    }

    public function test_gtfs_upload_requires_permission_and_queues_import(): void
    {
        Sanctum::actingAs(User::factory()->withRole('fleet_manager')->create());
        $this->postJson('/api/v1/admin/imports/gtfs', [])->assertForbidden();

        Sanctum::actingAs(User::factory()->withRole('regional_admin')->create());
        $file = new UploadedFile($this->gtfsZip(), 'gtfs.zip', 'application/zip', null, true);
        $this->post('/api/v1/admin/imports/gtfs', ['file' => $file, 'source' => 'SEMOB-DF', 'municipality_id' => Municipality::first()->id], ['Accept' => 'application/json'])
            ->assertStatus(202);

        // QUEUE_CONNECTION=sync nos testes: já processou
        $this->getJson('/api/v1/admin/imports')->assertJsonPath('data.0.status', 'done')->assertJsonPath('data.0.stats.lines', 1);
    }

    public function test_holiday_uses_holiday_calendar_for_next_departures(): void
    {
        $line = TransitLine::factory()->withVariants()->create();
        $variant = $line->variants()->where('direction', 0)->first();
        $du = ServiceCalendar::where('code', 'DU')->first();
        $fer = ServiceCalendar::where('code', 'FER')->first();
        Schedule::create(['line_variant_id' => $variant->id, 'service_calendar_id' => $du->id, 'departure_time' => '09:00:00', 'source' => 'test']);
        Schedule::create(['line_variant_id' => $variant->id, 'service_calendar_id' => $fer->id, 'departure_time' => '10:00:00', 'source' => 'test']);

        // Quarta-feira comum
        $this->travelTo(CarbonImmutable::parse('2026-12-09 08:00', 'America/Sao_Paulo'));
        $this->getJson("/api/v1/lines/{$line->id}")->assertJsonPath('data.variants.0.next_departures', ['09:00']);

        // Feriado nacional numa sexta (25/12/2026)
        Holiday::create(['date' => '2026-12-25', 'name' => 'Natal', 'scope' => 'national']);
        $this->travelTo(CarbonImmutable::parse('2026-12-25 08:00', 'America/Sao_Paulo'));
        $this->getJson("/api/v1/lines/{$line->id}")->assertJsonPath('data.variants.0.next_departures', ['10:00']);
    }

    public function test_favorites_per_device(): void
    {
        $line = TransitLine::factory()->create(['code' => '0.123']);
        $this->postJson('/api/v1/favorites', ['type' => 'line', 'ref_id' => $line->id], self::DEVICE)->assertCreated();
        $this->postJson('/api/v1/favorites', ['type' => 'line', 'ref_id' => $line->id], self::DEVICE)->assertCreated(); // idempotente
        $this->getJson('/api/v1/favorites', self::DEVICE)->assertJsonCount(1, 'data')->assertJsonPath('data.0.line.code', '0.123');
        $this->getJson('/api/v1/favorites', ['X-Device-Id' => str_repeat('1', 32)])->assertJsonCount(0, 'data');
    }

    public function test_approaching_alert_notifies_when_bus_is_near_the_stop(): void
    {
        $company = Company::factory()->create();
        $line = TransitLine::factory()->withVariants()->create(['company_id' => $company->id]);
        /** @var LineVariant $variant */
        $variant = $line->variants()->where('direction', 0)->first();
        $variant->update(['route_geojson' => ['type' => 'LineString', 'coordinates' => [[-47.90, -15.79], [-47.88, -15.79]]]]);
        $stop = BusStop::create(['municipality_id' => Municipality::first()->id, 'name' => 'Meu Ponto', 'lat' => -15.79, 'lng' => -47.88, 'source' => 'test']);
        $variant->stops()->attach($stop->id, ['sequence' => 1]);

        $this->postJson('/api/v1/passenger-alerts', ['event' => 'approaching', 'bus_stop_id' => $stop->id, 'line_id' => $line->id, 'minutes_before' => 3], self::DEVICE)
            ->assertCreated()->assertJsonPath('data.stop', 'Meu Ponto');

        // Ônibus a ~1 km (≈2 min a 30 km/h)
        $vehicle = Vehicle::factory()->create(['company_id' => $company->id]);
        Sanctum::actingAs($this->memberOf($company, 'driver', 'driver'));
        $sid = $this->postJson('/api/v1/operational/sessions', ['vehicle_id' => $vehicle->id, 'line_variant_id' => $variant->id, 'shift' => 'morning'])->json('data.id');
        $this->postJson("/api/v1/operational/sessions/{$sid}/positions", ['samples' => [
            ['lat' => -15.79, 'lng' => -47.8895, 'recorded_at' => now()->toIso8601String(), 'accuracy' => 8, 'speed' => 30],
        ]])->assertOk();

        $this->assertSame(1, app(ApproachingAlertService::class)->run());
        $this->assertSame(0, app(ApproachingAlertService::class)->run()); // "uma vez": não repete

        $this->getJson('/api/v1/notifications', self::DEVICE)->assertJsonPath('unread', 1)
            ->assertJsonPath('data.0.title', fn ($t) => str_contains($t, 'Meu Ponto'));
    }

    public function test_membership_request_by_invite_code(): void
    {
        $company = Company::factory()->create();
        $this->assertMatchesRegularExpression('/^[A-Z2-9]{8}$/', $company->invite_code);

        Sanctum::actingAs(User::factory()->withRole('passenger')->create());
        $this->postJson('/api/v1/me/memberships', ['invite_code' => 'ERRADO12', 'position' => 'driver'])->assertStatus(422);
        $this->postJson('/api/v1/me/memberships', ['invite_code' => strtolower($company->invite_code), 'position' => 'driver'])
            ->assertCreated()->assertJsonPath('status', 'pending');

        $old = $company->invite_code;
        Sanctum::actingAs($this->memberOf($company, 'fleet_manager', 'fleet_manager'));
        $new = $this->postJson("/api/v1/admin/companies/{$company->id}/invite-code")->assertOk()->json('invite_code');
        $this->assertNotSame($old, $new);
    }

    public function test_lgpd_deletion_anonymizes_account(): void
    {
        $user = User::factory()->withRole('passenger')->create(['name' => 'Maria da Silva', 'email' => 'maria@example.com']);
        $user->createToken('celular');
        $user->forceFill(['deletion_requested_at' => now()->subDays(20)])->save();

        $this->artisan('onibus:process-deletions')->assertSuccessful();

        $u = User::withTrashed()->find($user->id);
        $this->assertSame('Usuário removido', $u->name);
        $this->assertStringEndsWith('@anonimo.invalid', $u->email);
        $this->assertNull($u->google_id);
        $this->assertTrue($u->trashed());
        $this->assertSame(0, $u->tokens()->count());
    }

    public function test_radio_admin_and_public_player_data(): void
    {
        $this->getJson('/api/v1/radio')->assertOk()->assertJsonPath('data', null);

        Sanctum::actingAs(User::factory()->withRole('passenger')->create());
        $this->putJson('/api/v1/admin/radio', ['name' => 'X', 'stream_url' => 'https://x.test/s'])->assertForbidden();

        Sanctum::actingAs(User::factory()->withRole('radio_admin')->create());
        $this->putJson('/api/v1/admin/radio', ['name' => 'Rádio Quebrada', 'stream_url' => 'https://radio.exemplo/listen/quebrada/radio.mp3'])->assertOk();

        $this->travelTo(CarbonImmutable::parse('2026-12-09 08:30', 'America/Sao_Paulo')); // quarta = 3
        $this->postJson('/api/v1/admin/radio/programs', ['name' => 'Manhã na Quebrada', 'weekday' => 3, 'starts_at' => '08:00', 'ends_at' => '10:00'])->assertCreated();

        $this->getJson('/api/v1/radio')->assertJsonPath('data.name', 'Rádio Quebrada')
            ->assertJsonPath('data.current_program.name', 'Manhã na Quebrada');
    }
}
