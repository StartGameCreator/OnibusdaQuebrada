<?php

namespace Tests\Feature;

use App\Domains\Company\Models\Company;
use App\Domains\Schedule\Models\Schedule;
use App\Domains\Schedule\Models\ServiceCalendar;
use App\Domains\Schedule\Services\ScheduleQuery;
use App\Domains\Transit\Models\TransitLine;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Linhas internas do DF (onibus:import-df), com um recorte no formato do GeoServer da SEMOB. */
class SemobImportTest extends TestCase
{
    use RefreshDatabase;

    private const SCHEDULES = "\u{FEFF}FID,id_linha,id_operadora,cd_linha,nm_operadora,sentido,hr_prevista,tempo_percurso,dias_semana,dia_label,dt_inicio_vigencia,dt_final_vigencia\n"
        ."a.1,1,10,0.111,VIAÇÃO PIONEIRA BACIA - 02,I,05:45,60,SSSSSNN,Segunda a Sexta,2024-11-04,\n"
        ."a.2,1,10,0.111,VIAÇÃO PIONEIRA BACIA - 02,I,06:45,60,SSSSSNN,Segunda a Sexta,2024-11-04,\n"
        ."a.3,1,10,0.111,VIAÇÃO PIONEIRA BACIA - 02,I,08:00,60,NNNNNNS,Domingo,2024-11-04,\n"
        ."a.4,1,10,0.111,VIAÇÃO PIONEIRA BACIA - 02,I,23:30,60,SSSSSNN,Segunda a Sexta,2026-12-21,2026-12-27\n"
        ."a.5,1,11,0.111,EXPRESSO SÃO JOSÉ BACIA - 05,V,07:00,60,SSNSSNN,\"Segunda, Terça, Quinta e Sexta\",2024-11-04,\n"
        ."a.8,1,11,0.111,EXPRESSO SÃO JOSÉ BACIA - 05,V,24:10,60,NNNNNSN,Sábado,2024-11-04,\n"
        ."a.6,2,12,222.2,FULANA DE TAL,C,05:00,60,NNNNNSN,Sábado,2024-11-04,\n"
        ."a.7,3,10,333.3,VIAÇÃO PIONEIRA BACIA - 02,C,05:00,60,NNNNNSN,Sábado,2024-11-04,\n";

    private const LINES = "FID,cd_linha,lin_sentido,tx_linha,vl_tarifa,situacao\n"
        ."b.1,0.111,IDA,GAMA (LESTE/OESTE) / EPIA / PLANO  PILOTO (W3,5.5,ATIVA\n"
        ."b.2,0.111,VOLTA,GAMA (LESTE/OESTE) / EPIA / PLANO  PILOTO (W3,5.5,ATIVA\n"
        ."b.3,222.2,CIRCULAR,\"Setor \"\"P\"\" - NÚCLEO RURAL\",2.7,ATIVA\n";

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->travelTo('2026-12-23 12:00:00');
    }

    private function fakeSemob(string $schedules = self::SCHEDULES, int $status = 200): void
    {
        Http::fake(fn ($request) => Http::response(str_contains(urldecode($request->url()), 'Horários das Linhas') ? $schedules : self::LINES, $status));
    }

    public function test_imports_lines_fares_and_departures_without_personal_names(): void
    {
        $this->fakeSemob();
        $this->artisan('onibus:import-df', ['--parcial' => true])
            ->expectsOutputToContain('Linha 333.3 tem horário, mas está sem nome')
            ->expectsOutputToContain('1 linhas são de operadores pessoa física')
            ->assertSuccessful();

        $line = TransitLine::where('code', '0.111')->first();
        $this->assertSame(['GAMA (LESTE/OESTE) / EPIA / PLANO PILOTO (W3', 'urban', 'pending', true], [$line->name, $line->service_type, $line->validation_status, $line->is_active]);
        $this->assertSame('R$ 5,50 (SEMOB-DF, consulta em 23/12/2026)', $line->fare_info);
        $this->assertSame('Viação Pioneira', $line->company->trade_name);
        $this->assertNull($line->company->cnpj);
        $this->assertSame('brasilia-df', $line->municipality->slug);
        $going = $line->variants->firstWhere('direction', 0);
        $this->assertSame(['GAMA (LESTE/OESTE)', 'PLANO PILOTO (W3'], [$going->origin, $going->destination]);

        $circular = TransitLine::where('code', '222.2')->first();
        $this->assertNull($circular->company_id);
        $this->assertSame('Circular', $circular->variants->first()->directionLabel());
        $this->assertSame(0, Company::where('legal_name', 'like', '%FULANA%')->count());

        $this->assertSame('Segunda, terça, quinta e sexta', ServiceCalendar::where('code', 'SSNSSNN')->value('name'));
        // Sábado 24:10 é domingo 00:10
        $sunday = ServiceCalendar::where('code', 'DOM')->value('id');
        $this->assertTrue($line->variants->firstWhere('direction', 1)->schedules->contains(fn ($s) => $s->service_calendar_id === $sunday && str_starts_with($s->departure_time, '00:10')));
        $ids = Schedule::orderBy('id')->pluck('id')->all();
        $this->artisan('onibus:import-df', ['--parcial' => true])->assertSuccessful();
        $this->assertSame($ids, Schedule::orderBy('id')->pluck('id')->all());
        $this->assertSame(2, TransitLine::count());
    }

    public function test_departure_disappears_when_its_validity_ends(): void
    {
        $this->fakeSemob();
        $this->artisan('onibus:import-df', ['--parcial' => true])->assertSuccessful();
        $line = TransitLine::where('code', '0.111')->first();
        $going = $line->variants->firstWhere('direction', 0)->id;
        $next = fn (string $at) => app(ScheduleQuery::class)->nextDepartures([$going], 5, CarbonImmutable::parse($at, ScheduleQuery::TZ))[$going] ?? [];

        $this->assertSame(['23:30'], $next('2026-12-24 12:00'));
        $this->assertSame([], $next('2026-12-28 12:00'));
        $this->getJson("/api/v1/lines/{$line->id}")->assertOk()->assertSee('27\/12\/2026"', false);

        $this->travelTo('2026-12-28 12:00:00');
        $this->getJson("/api/v1/lines/{$line->id}")->assertOk()->assertDontSee('27\/12\/2026', false)->assertSee('05:45');
    }

    public function test_incomplete_or_broken_download_imports_nothing(): void
    {
        $this->fakeSemob();
        $this->artisan('onibus:import-df')->expectsOutputToContain('parece incompleto')->assertFailed();
        $this->assertSame(0, TransitLine::count());
    }

    public function test_error_page_imports_nothing(): void
    {
        $this->fakeSemob('<html>Manutenção</html>');
        $this->artisan('onibus:import-df', ['--parcial' => true])->expectsOutputToContain('Faltam as colunas')->assertFailed();
        $this->assertSame(0, TransitLine::count());
    }
}
