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

/** Horários oficiais da ANTT e da AGR-GO (onibus:import-horarios). */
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

    private function write(array $ida, string $code = 'T1'): void
    {
        file_put_contents($this->file, json_encode(['source' => 'Teste', 'source_reference' => 'teste.xlsx', 'updated_at' => '2026-12-14', 'fare_note' => 'Teste',
            'companies' => [['trade_name' => 'Viação Teste', 'legal_name' => 'Viação Teste LTDA', 'cnpj' => '11222333000181']],
            'lines' => [[
                'company' => 'Viação Teste', 'code' => $code, 'name' => 'A/B', 'municipality' => 'novo-gama-go', 'origin' => 'A', 'destination' => 'B',
                'fare' => 'R$ 5,00', 'departures' => ['ida' => $ida, 'volta' => ['DOM' => ['07:00']]],
            ]]]));
    }

    public function test_real_file_imports_everything_as_pending_and_can_run_again(): void
    {
        $doc = json_decode(file_get_contents(database_path('data/horarios-entorno.json')), true);
        $count = fn (array $l) => array_sum(array_map(fn ($days) => array_sum(array_map(fn ($c, $t) => count($t) * ($c === 'DOM' ? 2 : 1), array_keys($days), $days)), $l['departures']));

        $this->artisan('onibus:import-horarios')->assertSuccessful();
        $ids = Schedule::orderBy('id')->pluck('id')->all();
        $this->assertSame(count($doc['lines']), TransitLine::count());
        $this->assertSame(array_sum(array_map($count, $doc['lines'])), count($ids)); // domingo vale também para feriado
        $this->assertSame(0, TransitLine::where('is_active', false)->orWhere('validation_status', '!=', 'pending')->orWhereNull('company_id')->count());
        $this->assertSame(count($doc['companies']), Company::count());

        // Hora digitada "09;30" na planilha, só aos domingos
        $line = TransitLine::where('code', '3004')->first();
        $this->assertStringStartsWith('R$ 10,75', $line->fare_info);
        $sunday = ServiceCalendar::where('code', 'DOM')->value('id');
        $this->assertTrue($line->variants->firstWhere('direction', 1)->schedules->contains(fn ($s) => $s->service_calendar_id === $sunday && str_starts_with($s->departure_time, '09:30')));

        $this->artisan('onibus:import-horarios')->assertSuccessful();
        $this->assertSame($ids, Schedule::orderBy('id')->pluck('id')->all());
    }

    public function test_cooptro_file_joins_the_entorno_lines_without_duplicates(): void
    {
        $path = ['path' => database_path('data/horarios-cooptro.json')];
        $this->artisan('onibus:import-horarios')->assertSuccessful();
        [$lines, $departures] = [TransitLine::count(), Schedule::count()];

        $this->artisan('onibus:import-horarios', $path)->assertSuccessful();
        $this->artisan('onibus:import-horarios', $path)->assertSuccessful();
        $cooptro = Company::where('trade_name', 'COOPTRO')->sole();
        $this->assertSame($lines + 8, TransitLine::count());
        $this->assertSame($departures + 428 + 104, Schedule::count()); // 104 de domingo valem também para feriado
        $this->assertSame(8, TransitLine::where('company_id', $cooptro->id)->where('fare_info', 'like', 'R$ 6,00%')->whereNotNull('municipality_id')->count());

        // Quadro da AGR-GO: só segunda a sexta, 6h e 9h20 na ida, 15h20 e 18h40 na volta
        $line = TransitLine::where('code', '6229.1252-01')->sole();
        $this->getJson('/api/v1/lines?q=6229.1252')->assertOk()->assertJsonPath('data.0.id', $line->id);
        $times = fn (int $direction) => $line->variants->firstWhere('direction', $direction)->schedules->map(fn ($s) => substr($s->departure_time, 0, 5))->sort()->values()->all();
        $this->assertSame([['06:00', '09:20'], ['15:20', '18:40']], [$times(0), $times(1)]);
    }

    public function test_reimport_keeps_validation_until_the_timetable_changes(): void
    {
        $company = Company::factory()->create(['trade_name' => 'Outro nome', 'cnpj' => '11222333000181']);
        $this->write(['DU' => ['05:00', '06:00']]);
        $this->artisan('onibus:import-horarios', ['path' => $this->file])->assertSuccessful();
        $line = TransitLine::first();
        $this->assertSame($company->id, $line->company_id);
        $this->assertSame('Outro nome', $company->fresh()->trade_name);
        $this->getJson("/api/v1/lines/{$line->id}")->assertOk();

        Sanctum::actingAs(User::factory()->withRole('regional_admin')->create());
        $this->getJson("/api/v1/admin/lines/{$line->id}")->assertOk()->assertJsonPath('data.variants.1.origin', 'B');
        $this->putJson("/api/v1/admin/lines/{$line->id}", ['code' => 'T1', 'name' => 'A/B', 'service_type' => 'metropolitan', 'source' => 'Teste', 'validation_status' => 'validated', 'is_active' => false])->assertOk();
        $this->assertSame(0, Schedule::where('validation_status', 'pending')->count());

        $this->artisan('onibus:import-horarios', ['path' => $this->file])->assertSuccessful();
        $this->assertSame('validated', $line->fresh()->validation_status);

        $this->write(['DU' => ['05:00', '06:30']]);
        $this->artisan('onibus:import-horarios', ['path' => $this->file])->assertSuccessful();
        $this->assertSame('pending', $line->fresh()->validation_status);
        $this->assertFalse($line->fresh()->is_active);
        $this->assertSame(['05:00', '06:30'], $line->variants()->where('direction', 0)->first()->schedules()->orderBy('departure_time')->get()->map(fn ($s) => substr($s->departure_time, 0, 5))->all());
    }

    public function test_manual_line_is_kept_and_line_gone_from_the_table_is_reported(): void
    {
        $company = Company::factory()->create(['cnpj' => '11222333000181']);
        $manual = TransitLine::factory()->create(['company_id' => $company->id, 'code' => 'T1', 'name' => 'Feita à mão', 'source' => 'manual', 'is_demo' => false]);
        $this->write(['DU' => ['05:00']]);
        $this->artisan('onibus:import-horarios', ['path' => $this->file])->expectsOutputToContain('Linha T1 já existe com outra fonte')->assertSuccessful();
        $this->assertSame('Feita à mão', $manual->fresh()->name);
        $this->assertSame(0, Schedule::count());

        $this->write(['DU' => ['05:00']], 'T2');
        $this->artisan('onibus:import-horarios', ['path' => $this->file])->assertSuccessful();
        $this->write(['DU' => ['05:00']], 'T3');
        $this->artisan('onibus:import-horarios', ['path' => $this->file])->expectsOutputToContain('T2')->assertSuccessful();
        $this->assertTrue(TransitLine::where('code', 'T2')->first()->is_active);
    }

    public function test_line_page_lists_weekdays_before_weekend_whatever_the_first_departure(): void
    {
        $this->write(['DOM' => ['04:00'], 'SAB' => ['05:00'], 'DU' => ['06:00'], 'SSSSSNN|2099-12-27' => ['03:00']]);
        $this->artisan('onibus:import-horarios', ['path' => $this->file])->assertSuccessful();
        $schedules = $this->getJson('/api/v1/lines/'.TransitLine::first()->id)->assertOk()->json('data.variants.0.schedules');
        $this->assertSame(['Dias úteis', 'Segunda a sexta, até 27/12/2099', 'Sábados', 'Domingos', 'Feriados'], array_column($schedules, 'calendar'));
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
