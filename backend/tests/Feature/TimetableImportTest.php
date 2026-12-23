<?php

namespace Tests\Feature;

use App\Domains\Company\Models\Company;
use App\Domains\Identity\Models\User;
use App\Domains\Schedule\Models\Schedule;
use App\Domains\Schedule\Models\ServiceCalendar;
use App\Domains\Transit\Models\TransitLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Horários publicados pela empresa (onibus:import-horarios). */
class TimetableImportTest extends TestCase
{
    use RefreshDatabase;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->file = tempnam(sys_get_temp_dir(), 'horarios');
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        parent::tearDown();
    }

    private function write(array $ida, int $confirmed = 1): void
    {
        file_put_contents($this->file, json_encode(['source' => 'Teste', 'source_url' => 'https://exemplo.test', 'collected_at' => '2026-12-23', 'company' => 'Viação Teste', 'lines' => [[
            'code' => 'T1', 'name' => 'A/B', 'municipality' => 'novo-gama-go', 'origin' => 'A', 'destination' => 'B', 'fare' => 'R$ 5,00',
            'url' => 'https://exemplo.test/T1', 'confirmed' => $confirmed, 'departures' => ['ida' => $ida, 'volta' => ['DOM' => ['07:00']]],
        ]]]));
    }

    public function test_real_file_imports_everything_as_pending_and_can_run_again(): void
    {
        $doc = json_decode(file_get_contents(database_path('data/horarios-utb.json')), true);
        $count = fn (array $l) => array_sum(array_map(fn ($days) => array_sum(array_map(fn ($c, $t) => count($t) * ($c === 'DOM' ? 2 : 1), array_keys($days), $days)), $l['departures']));

        $this->artisan('onibus:import-horarios')->assertSuccessful();
        $ids = Schedule::orderBy('id')->pluck('id')->all();
        $this->assertSame(count($doc['lines']), TransitLine::count());
        $this->assertSame(array_sum(array_map($count, $doc['lines'])), count($ids)); // domingo vale também para feriado
        $this->assertSame(count(array_filter($doc['lines'], fn ($l) => $l['confirmed'] > 0)), TransitLine::where('is_active', true)->count());
        $this->assertSame(0, TransitLine::where('validation_status', '!=', 'pending')->count());

        // Partida só de sexta fica no calendário de sexta
        $friday = ServiceCalendar::where('code', 'SEX')->value('id');
        $this->assertTrue(TransitLine::where('code', '2012')->first()->variants->flatMap->schedules->contains(fn ($s) => $s->service_calendar_id === $friday && str_starts_with($s->departure_time, '17:30')));

        $this->artisan('onibus:import-horarios')->assertSuccessful();
        $this->assertSame($ids, Schedule::orderBy('id')->pluck('id')->all());
    }

    public function test_reimport_keeps_validation_until_the_timetable_changes(): void
    {
        $company = Company::factory()->create(['trade_name' => 'Viação Teste']);
        $this->write(['DU' => ['05:00', '06:00']], confirmed: 0);
        $this->artisan('onibus:import-horarios', ['path' => $this->file])->assertSuccessful();
        $line = TransitLine::first();
        $this->assertSame($company->id, $line->company_id);
        $this->assertFalse($line->is_active);
        $this->getJson("/api/v1/lines/{$line->id}")->assertNotFound();

        Sanctum::actingAs(User::factory()->withRole('regional_admin')->create());
        $this->getJson("/api/v1/admin/lines/{$line->id}")->assertOk()->assertJsonPath('data.variants.1.origin', 'B');
        $this->putJson("/api/v1/admin/lines/{$line->id}", ['code' => 'T1', 'name' => 'A/B', 'service_type' => 'metropolitan', 'source' => 'Teste', 'validation_status' => 'validated', 'is_active' => true])->assertOk();
        $this->assertSame(0, Schedule::where('validation_status', 'pending')->count());

        $this->artisan('onibus:import-horarios', ['path' => $this->file])->assertSuccessful();
        $this->assertSame('validated', $line->fresh()->validation_status);

        $this->write(['DU' => ['05:00', '06:30']], confirmed: 0);
        $this->artisan('onibus:import-horarios', ['path' => $this->file])->assertSuccessful();
        $this->assertSame('pending', $line->fresh()->validation_status);
        $this->assertTrue($line->fresh()->is_active);
        $this->assertSame(['05:00', '06:30'], $line->variants()->where('direction', 0)->first()->schedules()->orderBy('departure_time')->get()->map(fn ($s) => substr($s->departure_time, 0, 5))->all());
    }

    public function test_bad_time_imports_nothing(): void
    {
        $this->write(['DU' => ['05:00', '25:00']]);
        $this->artisan('onibus:import-horarios', ['path' => $this->file])->assertFailed();
        $this->assertSame(0, TransitLine::count());
    }

    public function test_admin_list_searches_and_details_are_protected(): void
    {
        $line = TransitLine::factory()->create(['code' => '777', 'name' => 'Ceu Azul']);
        TransitLine::factory()->create(['code' => '888', 'name' => 'Outra']);
        Sanctum::actingAs(User::factory()->withRole('regional_admin')->create());
        $this->getJson('/api/v1/admin/lines?q=azul&per_page=1000')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $line->id);

        Sanctum::actingAs(User::factory()->withRole('passenger')->create());
        $this->getJson("/api/v1/admin/lines/{$line->id}")->assertForbidden();
    }
}
