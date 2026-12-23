<?php

namespace App\Console\Commands;

use App\Domains\Schedule\Services\ScheduleQuery;
use App\Domains\Transit\Services\TimetableImporter;
use App\Integrations\Semob\SemobTimetable;
use Illuminate\Console\Command;
use RuntimeException;

/** php artisan onibus:import-df [--horarios=arquivo.csv --linhas=arquivo.csv] */
class ImportSemobCommand extends Command
{
    use PrintsTimetableResult;

    /** Menos linhas do que isto é download pela metade, não a tabela do DF. */
    private const MIN_LINES = 500;

    protected $signature = 'onibus:import-df
        {--horarios= : CSV da camada "Horários das Linhas" (padrão: baixa da SEMOB)}
        {--linhas= : CSV da camada "percuso das linhas" (padrão: baixa da SEMOB)}
        {--consulta= : data em que os arquivos foram baixados, AAAA-MM-DD (padrão: hoje)}
        {--parcial : aceita arquivo com poucas linhas}';

    protected $description = 'Importa linhas, tarifas e horários das linhas internas do DF publicados pela SEMOB (sem trajeto)';

    public function handle(SemobTimetable $semob, TimetableImporter $importer): int
    {
        $temporary = [];
        try {
            $date = $this->option('consulta') ?? now(ScheduleQuery::TZ)->toDateString();
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                throw new RuntimeException('Data da consulta inválida. Use AAAA-MM-DD.');
            }
            $schedules = $this->option('horarios') ?? $temporary[] = $semob->download('schedules');
            $lines = $this->option('linhas') ?? $temporary[] = $semob->download('lines');
            $doc = $semob->document($schedules, $lines, $date);
            if (count($doc['lines']) < self::MIN_LINES && ! $this->option('parcial')) {
                throw new RuntimeException('Só '.count($doc['lines']).' linhas no arquivo: parece incompleto. Nada foi importado.');
            }
            $result = $importer->importDocument($doc);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } finally {
            array_map('unlink', $temporary);
        }
        $this->printResult(['stats' => $result['stats'], 'warnings' => [...$doc['warnings'], ...$result['warnings']]]);

        return self::SUCCESS;
    }
}
