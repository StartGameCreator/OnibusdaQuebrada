<?php

namespace App\Console\Commands;

use App\Domains\Transit\Services\TimetableImporter;
use Illuminate\Console\Command;
use RuntimeException;

/** php artisan onibus:import-horarios [arquivo.json] */
class ImportTimetableCommand extends Command
{
    use PrintsTimetableResult;

    protected $signature = 'onibus:import-horarios
        {path? : arquivo .json (padrão: database/data/horarios-entorno.json; COOPTRO: database/data/horarios-cooptro.json)}';

    protected $description = 'Importa empresas, linhas, tarifas e horários oficiais da ANTT ou da AGR-GO para o Entorno (sem trajeto)';

    public function handle(TimetableImporter $importer): int
    {
        try {
            $result = $importer->import($this->argument('path') ?? database_path('data/horarios-entorno.json'));
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->printResult($result);

        return self::SUCCESS;
    }
}
