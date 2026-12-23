<?php

namespace App\Domains\Transit\Services;

use App\Domains\Company\Models\Company;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Schedule\Models\Schedule;
use App\Domains\Schedule\Models\ServiceCalendar;
use App\Domains\Transit\Models\LineVariant;
use App\Domains\Transit\Models\TransitLine;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Importa a tabela de horários publicada por uma empresa (database/data/horarios-*.json): linhas, sentidos e partidas,
 * sem trajeto nem paradas. Tudo entra "aguardando validação". Linha sem nenhuma partida confirmada pelas viagens
 * reais da ANTT entra fora do ar; validar no painel coloca no ar. Reimportar atualiza (chave: source + número da
 * linha), só mexe no que mudou na tabela e nunca altera se a linha está no ar.
 */
final class TimetableImporter
{
    /** Calendários do arquivo → códigos no banco. O site da empresa trata domingo e feriado como uma tabela só. */
    private const CALENDARS = ['DU' => ['DU'], 'SAB' => ['SAB'], 'DOM' => ['DOM', 'FER'], 'SEGQUI' => ['SEGQUI'], 'SEX' => ['SEX']];

    private const EXTRA_CALENDARS = [
        'SEGQUI' => ['name' => 'Segunda a quinta', 'monday' => true, 'tuesday' => true, 'wednesday' => true, 'thursday' => true],
        'SEX' => ['name' => 'Sextas-feiras', 'friday' => true],
    ];

    /** @return array{stats: array<string, int>, warnings: list<string>} */
    public function import(string $path, ?int $companyId = null): array
    {
        $doc = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
        if (! is_array($doc) || empty($doc['source']) || empty($doc['source_url']) || empty($doc['collected_at']) || empty($doc['lines'])) {
            throw new RuntimeException('Arquivo de horários inválido: faltam fonte, data de consulta ou linhas.');
        }

        return DB::transaction(fn () => $this->run($doc, $companyId));
    }

    private function run(array $doc, ?int $companyId): array
    {
        $stats = ['lines_new' => 0, 'lines_updated' => 0, 'lines_off_air' => 0, 'schedules' => 0];
        $warnings = [];
        $calendars = $this->calendars();
        $municipalities = Municipality::pluck('id', 'slug');
        $collected = Carbon::parse($doc['collected_at']);
        $companyId ??= Company::where('trade_name', $doc['company'])->value('id');
        if (! $companyId) {
            $warnings[] = "Empresa {$doc['company']} não cadastrada: as linhas entraram sem empresa. Cadastre a empresa e rode de novo.";
        }

        foreach ($doc['lines'] as $l) {
            $line = TransitLine::withTrashed()->where('source', $doc['source'])->where('source_reference', $l['code'])->first();
            if ($line?->trashed()) {
                $warnings[] = "Linha {$l['code']} foi excluída no painel: não importada.";

                continue;
            }
            $isNew = ! $line;
            $line ??= new TransitLine(['source' => $doc['source'], 'source_reference' => $l['code'], 'is_active' => $l['confirmed'] > 0, 'validation_status' => 'pending', 'is_demo' => false]);
            $line->fill([
                'code' => $l['code'], 'name' => $l['name'], 'service_type' => 'metropolitan',
                'fare_info' => $l['fare'] ? "{$l['fare']} (site da empresa, consultado em {$collected->format('d/m/Y')})" : null,
                'source_updated_at' => $collected,
            ]);
            $line->company_id ??= $companyId;
            $line->municipality_id ??= $municipalities[$l['municipality']] ?? null;
            $line->save();
            $stats[$isNew ? 'lines_new' : 'lines_updated']++;
            if (! $line->is_active) {
                $stats['lines_off_air']++;
            }

            $changed = false;
            foreach (['ida' => 0, 'volta' => 1] as $key => $direction) {
                $wanted = $this->departures($l['departures'][$key] ?? [], $calendars);
                $variant = LineVariant::where('transit_line_id', $line->id)->where('direction', $direction)->orderBy('id')->first();
                if (! $variant) {
                    if (! $wanted) {
                        continue;
                    }
                    [$from, $to] = $direction === 0 ? [$l['origin'], $l['destination']] : [$l['destination'], $l['origin']];
                    $variant = $line->variants()->create(['direction' => $direction, 'origin' => $from, 'destination' => $to]);
                }
                $changed = $this->sync($variant, $wanted, $doc['source'], $l['url'], $collected) || $changed;
                $stats['schedules'] += count($wanted);
            }
            if ($changed && ! $isNew && $line->validation_status === 'validated') {
                $line->update(['validation_status' => 'pending']);
            }
        }

        return ['stats' => $stats, 'warnings' => $warnings];
    }

    /** @return array<string, int> */
    private function calendars(): array
    {
        foreach (self::EXTRA_CALENDARS as $code => $attributes) {
            ServiceCalendar::firstOrCreate(['code' => $code], $attributes);
        }
        $ids = ServiceCalendar::pluck('id', 'code')->all();
        foreach (array_merge(...array_values(self::CALENDARS)) as $code) {
            if (! isset($ids[$code])) {
                throw new RuntimeException("Calendário {$code} não encontrado. Rode o ServiceCalendarSeeder.");
            }
        }

        return $ids;
    }

    /** @return array<string, array{0: int, 1: string}> "calendário|HH:MM:SS" => [calendário, hora] */
    private function departures(array $byCalendar, array $calendars): array
    {
        $out = [];
        foreach ($byCalendar as $calendar => $times) {
            foreach (self::CALENDARS[$calendar] ?? throw new RuntimeException("Tipo de dia desconhecido: {$calendar}") as $code) {
                foreach ($times as $time) {
                    if (! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
                        throw new RuntimeException("Horário inválido no arquivo: {$time}");
                    }
                    $out["{$calendars[$code]}|{$time}:00"] = [$calendars[$code], "{$time}:00"];
                }
            }
        }

        return $out;
    }

    /** Troca só o que mudou nas partidas desta fonte; horário cadastrado à mão por outra fonte fica. */
    private function sync(LineVariant $variant, array $wanted, string $source, string $url, Carbon $collected): bool
    {
        $current = $variant->schedules()->get()->keyBy(fn (Schedule $s) => $s->service_calendar_id.'|'.substr((string) $s->departure_time, 0, 8));
        $remove = $current->where('source', $source)->diffKeys($wanted)->pluck('id');
        $add = array_diff_key($wanted, $current->all());

        Schedule::whereIn('id', $remove)->delete();
        $variant->schedules()->where('source', $source)->update(['source_updated_at' => $collected]);
        $now = now();
        Schedule::insert(array_map(fn (array $d) => [
            'line_variant_id' => $variant->id, 'service_calendar_id' => $d[0], 'departure_time' => $d[1],
            'source' => $source, 'source_reference' => $url, 'source_updated_at' => $collected,
            'validation_status' => 'pending', 'is_demo' => false, 'created_at' => $now, 'updated_at' => $now,
        ], array_values($add)));

        return $remove->isNotEmpty() || $add !== [];
    }
}
