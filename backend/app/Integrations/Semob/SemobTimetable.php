<?php

namespace App\Integrations\Semob;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Linhas internas do DF, publicadas pela SEMOB no GeoServer público (WFS em CSV). Lê duas camadas, "Horários das
 * Linhas" e "percuso das linhas" (nome e tarifa, sem o desenho do trajeto), e monta o documento do TimetableImporter.
 */
final class SemobTimetable
{
    private const SCHEDULES = ['cd_linha', 'nm_operadora', 'sentido', 'hr_prevista', 'dias_semana', 'dt_final_vigencia'];

    private const LINES = ['cd_linha', 'tx_linha', 'vl_tarifa', 'situacao'];

    /** Dias da semana (segunda a domingo) → calendários que já existem. Outras combinações vão como estão. */
    private const DAYS = ['SSSSSNN' => 'DU', 'NNNNNSN' => 'SAB', 'NNNNNNS' => 'DOM'];

    private const COMPANIES = [
        'PIONEIRA' => 'Viação Pioneira', 'PIRACICABANA' => 'Viação Piracicabana', 'URBI' => 'Urbi Mobilidade Urbana',
        'SÃO JOSÉ' => 'Expresso São José', 'MARECHAL' => 'Auto Viação Marechal', 'COOBRATAETE' => 'Coobrataete',
    ];

    /** Baixa uma camada para um arquivo temporário. Quem chama apaga. */
    public function download(string $layer): string
    {
        $query = ['service' => 'WFS', 'version' => '1.1.0', 'request' => 'GetFeature', 'outputFormat' => 'csv', 'typeName' => config("onibus.semob.layers.{$layer}")];
        if ($layer === 'lines') {
            $query['propertyName'] = 'cd_linha,lin_sentido,tx_linha,vl_tarifa,situacao';
        }
        $path = tempnam(sys_get_temp_dir(), 'semob');
        try {
            Http::timeout(180)->connectTimeout(20)->sink($path)->get(config('onibus.semob.wfs_url'), $query)->throw();
        } catch (ConnectionException|RequestException $e) {
            @unlink($path);
            throw new RuntimeException('Não consegui baixar os dados da SEMOB: '.Str::limit($e->getMessage(), 200));
        }

        return $path;
    }

    /** @return array documento no formato de database/data/horarios-*.json */
    public function document(string $schedulesPath, string $linesPath, string $date): array
    {
        $info = [];
        foreach ($this->rows($linesPath, self::LINES) as $r) {
            if ($r['situacao'] === 'ATIVA') {
                $info[$r['cd_linha']] ??= ['name' => Str::squish($r['tx_linha']), 'fare' => (float) $r['vl_tarifa']];
            }
        }

        $departures = [];
        $operators = [];
        foreach ($this->rows($schedulesPath, self::SCHEDULES) as $r) {
            $code = $r['cd_linha'];
            $time = $r['hr_prevista'];
            $week = $r['dias_semana'];
            if (preg_match('/^24:([0-5]\d)$/', $time, $m)) { // "sábado 24:10" é domingo 00:10
                $time = "00:{$m[1]}";
                $week = substr($week, -1).substr($week, 0, -1);
            }
            $days = self::DAYS[$week] ?? $week;
            if ($r['dt_final_vigencia'] !== '') {
                $days = $week.'|'.substr($r['dt_final_vigencia'], 0, 10);
            }
            $direction = ['C' => 'ida', 'I' => 'ida', 'V' => 'volta'][$r['sentido']] ?? throw new RuntimeException("Linha {$code}: sentido desconhecido ({$r['sentido']}).");
            $departures[$code][$direction][$days][$time] = true;
            $operators[$code]['circular'] = $r['sentido'] === 'C';
            $operators[$code]['names'][$r['nm_operadora']] = ($operators[$code]['names'][$r['nm_operadora']] ?? 0) + 1;
        }

        $companies = [];
        $lines = [];
        $warnings = [];
        $people = $shared = 0;
        ksort($departures, SORT_STRING);
        foreach ($departures as $code => $byDirection) {
            $code = (string) $code;
            if (empty($info[$code]['name'])) {
                $warnings[] = "Linha {$code} tem horário, mas está sem nome e tarifa na SEMOB: não importada.";

                continue;
            }
            $names = $operators[$code]['names'];
            arsort($names);
            $official = (string) array_key_first($names); // linha dividida entre empresas: fica com a que tem mais partidas
            $company = $this->company($official);
            $company === null ? $people++ : $companies[$company] = ['trade_name' => $company, 'legal_name' => $official, 'cnpj' => null];
            $shared += count($names) > 1 ? 1 : 0;
            [$origin, $destination] = $this->ends($info[$code]['name']);
            $lines[] = [
                'company' => $company, 'code' => $code, 'name' => $info[$code]['name'], 'municipality' => 'brasilia-df', 'service_type' => 'urban',
                'origin' => $origin, 'destination' => $destination, 'circular' => $operators[$code]['circular'],
                'fare' => $info[$code]['fare'] > 0 ? 'R$ '.number_format($info[$code]['fare'], 2, ',', '.') : null,
                'departures' => array_map(fn (array $days) => array_map(fn (array $times) => array_map('strval', array_keys($times)), $days), $byDirection),
            ];
        }
        if ($people) {
            $warnings[] = "{$people} linhas são de operadores pessoa física: entraram sem o nome da pessoa.";
        }
        if ($shared) {
            $warnings[] = "{$shared} linhas são divididas entre empresas: ficaram com a que tem mais partidas.";
        }

        return [
            'source' => 'SEMOB-DF', 'source_reference' => 'GeoServer SEMOB: Horários das Linhas', 'updated_at' => $date,
            'fare_note' => 'SEMOB-DF, consulta em '.date('d/m/Y', strtotime($date)),
            'companies' => array_values($companies), 'lines' => $lines, 'warnings' => $warnings,
        ];
    }

    /** Nome de empresa concessionária, ou null para pessoa física (LGPD: o nome dela não vai para o site). */
    private function company(string $official): ?string
    {
        foreach (self::COMPANIES as $key => $name) {
            if (str_contains($official, $key)) {
                return $name;
            }
        }

        return str_contains($official, 'BACIA')
            ? Str::title(trim((string) preg_replace('/\s*-?\s*BACIA.*$/u', '', $official)))
            : null;
    }

    /**
     * Primeiro e último lugar do nome oficial ("A / B (via X/Y) / C" → A e C).
     *
     * @return array{0: string, 1: string}
     */
    private function ends(string $name): array
    {
        foreach (['/', ' - '] as $separator) {
            // Separador dentro de parênteses é detalhe do caminho, não um lugar
            $masked = preg_replace_callback('/\([^)]*\)?/u', fn (array $m) => str_replace($separator, "\0", $m[0]), $name);
            $parts = array_values(array_filter(array_map(fn (string $p) => trim(str_replace("\0", $separator, $p)), explode($separator, $masked)), fn (string $p) => $p !== ''));
            if (count($parts) > 1) {
                return [$parts[0], $parts[count($parts) - 1]];
            }
        }

        return [$name, $name];
    }

    /** @return iterable<array<string, string>> */
    private function rows(string $path, array $columns): iterable
    {
        $file = is_file($path) ? fopen($path, 'r') : false;
        if (! $file) {
            throw new RuntimeException("Arquivo não encontrado: {$path}");
        }
        try {
            $header = array_map(fn ($c) => ltrim((string) $c, "\u{FEFF}"), fgetcsv($file, null, ',', '"', '') ?: []);
            if ($missing = array_diff($columns, $header)) {
                throw new RuntimeException('O arquivo da SEMOB mudou ou não é CSV. Faltam as colunas: '.implode(', ', $missing).'.');
            }
            while (($row = fgetcsv($file, null, ',', '"', '')) !== false) {
                if (count($row) === count($header)) {
                    yield array_map('trim', array_combine($header, $row));
                } elseif ($row !== [null]) {
                    throw new RuntimeException('O arquivo da SEMOB tem uma linha incompleta. Baixe de novo.');
                }
            }
        } finally {
            fclose($file);
        }
    }
}
