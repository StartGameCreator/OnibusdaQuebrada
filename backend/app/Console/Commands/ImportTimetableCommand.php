<?php

namespace App\Console\Commands;

use App\Domains\Transit\Services\TimetableImporter;
use Illuminate\Console\Command;
use RuntimeException;

/** php artisan onibus:import-horarios [arquivo.json] */
class ImportTimetableCommand extends Command
{
    protected $signature = 'onibus:import-horarios
        {path? : arquivo .json (padrão: database/data/horarios-entorno.json)}';

    protected $description = 'Importa empresas, linhas, tarifas e horários oficiais da ANTT para o Entorno (sem trajeto)';

    public function handle(TimetableImporter $importer): int
    {
        try {
            $result = $importer->import($this->argument('path') ?? database_path('data/horarios-entorno.json'));
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $labels = ['companies_new' => 'Empresas novas', 'lines_new' => 'Linhas novas', 'lines_updated' => 'Linhas atualizadas', 'schedules' => 'Partidas'];
        $this->table(['Item', 'Quantidade'], collect($result['stats'])->map(fn ($v, $k) => [$labels[$k], $v])->values()->all());
        foreach ($result['warnings'] as $w) {
            $this->warn($w);
        }
        $this->info('Importação concluída. Os dados entram como "aguardando validação" até conferência no painel.');

        return self::SUCCESS;
    }
}
