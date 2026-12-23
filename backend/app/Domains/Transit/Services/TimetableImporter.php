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
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Importa horários oficiais (database/data/horarios-*.json ou SemobTimetable): empresas, linhas, sentidos, tarifas e partidas, sem
 * trajeto nem paradas. Tudo entra no ar com o aviso "aguardando validação". Reimportar atualiza (chave: empresa +
 * número da linha) e só mexe no que mudou na tabela: nunca altera se a linha está no ar nem linha cadastrada por
 * outra fonte.
 */
final class TimetableImporter
{
    /** Dias do arquivo → calendários no banco. Em feriado vale a tabela de domingo, como em ScheduleQuery. */
    private const CALENDARS = ['DU' => ['DU'], 'SAB' => ['SAB'], 'DOM' => ['DOM', 'FER']];

    /** @return array{stats: array<string, int>, warnings: list<string>} */
    public function import(string $path): array
    {
        return $this->importDocument(is_file($path) ? (array) json_decode((string) file_get_contents($path), true) : []);
    }

    /** @return array{stats: array<string, int>, warnings: list<string>} */
    public function importDocument(array $doc): array
    {
        foreach (['source', 'source_reference', 'updated_at', 'fare_note', 'companies', 'lines'] as $key) {
            if (empty($doc[$key])) {
                throw new RuntimeException("Arquivo de horários inválido: falta {$key}.");
            }
        }

        return DB::transaction(fn () => $this->run($doc));
    }

    private function run(array $doc): array
    {
        $stats = ['companies_new' => 0, 'lines_new' => 0, 'lines_updated' => 0, 'schedules' => 0];
        $warnings = [];
        $calendars = $this->calendars();
        $municipalities = Municipality::pluck('id', 'slug');
        $updated = Carbon::parse($doc['updated_at']);
        $companies = [];
        foreach ($doc['companies'] as $c) {
            $company = $this->company($c);
            $companies[$c['trade_name']] = $company->id;
            $stats['companies_new'] += (int) $company->wasRecentlyCreated;
        }

        $seen = [];
        foreach ($doc['lines'] as $l) {
            // Sem empresa: operador pessoa física, cujo nome não é guardado
            $companyId = $l['company'] === null ? null : ($companies[$l['company']] ?? throw new RuntimeException("Linha {$l['code']}: empresa {$l['company']} não está no arquivo."));
            $line = TransitLine::withTrashed()->where('source', $doc['source'])->where('code', $l['code'])->where('is_demo', false)->first()
                ?? TransitLine::withTrashed()->where('company_id', $companyId)->where('code', $l['code'])->where('is_demo', false)->first();
            if ($line?->trashed()) {
                $warnings[] = "Linha {$l['code']} foi excluída no painel: não importada.";

                continue;
            }
            if ($line && $line->source !== $doc['source']) {
                $warnings[] = "Linha {$l['code']} já existe com outra fonte ({$line->source}): não alterada.";

                continue;
            }
            $isNew = ! $line;
            $line ??= new TransitLine(['company_id' => $companyId, 'source' => $doc['source'], 'is_active' => true, 'validation_status' => 'pending', 'is_demo' => false]);
            $line->fill([
                'code' => $l['code'], 'name' => $l['name'], 'service_type' => $l['service_type'] ?? 'metropolitan',
                'fare_info' => $l['fare'] ? "{$l['fare']} ({$doc['fare_note']})" : null,
                'source_reference' => $doc['source_reference'], 'source_updated_at' => $updated,
            ]);
            $line->municipality_id ??= $municipalities[$l['municipality']] ?? null;
            $line->save();
            $seen[] = $line->id;
            $stats[$isNew ? 'lines_new' : 'lines_updated']++;

            $changed = false;
            foreach (['ida' => 0, 'volta' => 1] as $key => $direction) {
                $wanted = $this->departures($l['departures'][$key] ?? [], $calendars);
                $variant = LineVariant::where('transit_line_id', $line->id)->where('direction', $direction)->orderBy('id')->first();
                if (! $variant) {
                    if (! $wanted) {
                        continue;
                    }
                    [$from, $to] = $direction === 0 ? [$l['origin'], $l['destination']] : [$l['destination'], $l['origin']];
                    $variant = $line->variants()->create([
                        'direction' => $direction, 'origin' => $from, 'destination' => $to,
                        'headsign' => ($l['circular'] ?? false) ? LineVariant::CIRCULAR : null,
                    ]);
                }
                $changed = $this->sync($variant, $wanted, $doc['source'], $doc['source_reference'], $updated) || $changed;
                $stats['schedules'] += count($wanted);
            }
            if ($changed && ! $isNew && $line->validation_status === 'validated') {
                $line->update(['validation_status' => 'pending']);
            }
        }

        $gone = TransitLine::where('source', $doc['source'])->where('is_active', true)->whereNotIn('id', $seen)->orderBy('code')->pluck('code');
        if ($gone->isNotEmpty()) {
            $warnings[] = 'Linhas no ar que saíram da tabela (confira e tire do ar no painel): '.$gone->implode(', ').'.';
        }

        return ['stats' => $stats, 'warnings' => $warnings];
    }

    /** Acha pelo CNPJ ou pelo nome fantasia; só cria se não existir e nunca muda o que a equipe cadastrou. */
    private function company(array $c): Company
    {
        return ($c['cnpj'] ? Company::where('is_demo', false)->where('cnpj', $c['cnpj'])->first() : null)
            ?? Company::where('is_demo', false)->where('trade_name', $c['trade_name'])->first()
            ?? Company::create(['trade_name' => $c['trade_name'], 'legal_name' => $c['legal_name'], 'cnpj' => $c['cnpj'], 'operational_status' => 'active', 'is_demo' => false]);
    }

    /** @return array<string, int> */
    private function calendars(): array
    {
        $ids = ServiceCalendar::pluck('id', 'code')->all();
        foreach (array_merge(...array_values(self::CALENDARS)) as $code) {
            if (! isset($ids[$code])) {
                throw new RuntimeException("Calendário {$code} não encontrado. Rode o ServiceCalendarSeeder.");
            }
        }

        return $ids;
    }

    /** @return array<string, array{0: int, 1: string}> "calendário|HH:MM:SS" => [calendário, hora] */
    private function departures(array $byCalendar, array &$calendars): array
    {
        $out = [];
        foreach ($byCalendar as $calendar => $times) {
            foreach (self::CALENDARS[$calendar] ?? [$calendar] as $code) {
                $calendars[$code] ??= $this->calendar($code);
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

    /** Calendário para dias fora do padrão ou com fim de validade: "SSSSSNN" (segunda a domingo) ou "SSSSSNN|2026-12-27". */
    private function calendar(string $key): int
    {
        if (! preg_match('/^([SN]{7})(?:\|(\d{4}-\d{2}-\d{2}))?$/', $key, $m) || ! str_contains($m[1], 'S')) {
            throw new RuntimeException("Tipo de dia desconhecido: {$key}");
        }
        $runs = array_map(fn (string $d) => $d === 'S', str_split($m[1]));
        $until = $m[2] ?? null;
        $names = array_values(array_intersect_key(['segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado', 'domingo'], array_filter($runs)));
        $range = preg_match('/^N*SSS+N*$/', $m[1]); // três dias seguidos ou mais: "segunda a sexta"
        $name = $range ? $names[0].' a '.end($names) : implode(', ', array_slice($names, 0, -1)).(count($names) > 1 ? ' e ' : '').end($names);

        return ServiceCalendar::firstOrCreate(['code' => $key], [
            'name' => Str::ucfirst($name).($until ? ', até '.Carbon::parse($until)->format('d/m/Y') : ''),
            ...array_combine(ServiceCalendar::DAYS, $runs), 'holidays' => $runs[6], 'ends_on' => $until,
        ])->id;
    }

    /** Troca só o que mudou nas partidas desta fonte; horário cadastrado à mão por outra fonte fica. */
    private function sync(LineVariant $variant, array $wanted, string $source, string $reference, Carbon $updated): bool
    {
        $current = $variant->schedules()->get()->keyBy(fn (Schedule $s) => $s->service_calendar_id.'|'.substr((string) $s->departure_time, 0, 8));
        $remove = $current->where('source', $source)->diffKeys($wanted)->pluck('id');
        $add = array_diff_key($wanted, $current->all());

        Schedule::whereIn('id', $remove)->delete();
        $variant->schedules()->where('source', $source)->update(['source_updated_at' => $updated]);
        $now = now();
        Schedule::insert(array_map(fn (array $d) => [
            'line_variant_id' => $variant->id, 'service_calendar_id' => $d[0], 'departure_time' => $d[1],
            'source' => $source, 'source_reference' => $reference, 'source_updated_at' => $updated,
            'validation_status' => 'pending', 'is_demo' => false, 'created_at' => $now, 'updated_at' => $now,
        ], array_values($add)));

        return $remove->isNotEmpty() || $add !== [];
    }
}
