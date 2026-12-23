<?php

namespace App\Console\Commands;

use App\Domains\Transit\Services\TimetableImporter;
use Illuminate\Console\Command;
use RuntimeException;

/** php artisan onibus:import-horarios [arquivo.json] [--company=ID] */
class ImportTimetableCommand extends Command
{
    protected $signature = 'onibus:import-horarios
        {path? : arquivo .json (padrão: database/data/horarios-utb.json)}
        {--company= : ID da empresa operadora (padrão: a que tiver o nome do arquivo)}';

    protected $description = 'Importa linhas e horários publicados por uma empresa de ônibus (sem trajeto)';

    public function handle(TimetableImporter $importer): int
    {
        try {
            $result = $importer->import($this->argument('path') ?? database_path('data/horarios-utb.json'), $this->option('company') ? (int) $this->option('company') : null);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $labels = ['lines_new' => 'Linhas novas', 'lines_updated' => 'Linhas atualizadas', 'lines_off_air' => 'Linhas fora do ar (falta conferir)', 'schedules' => 'Partidas'];
        $this->table(['Item', 'Quantidade'], collect($result['stats'])->map(fn ($v, $k) => [$labels[$k], $v])->values()->all());
        foreach ($result['warnings'] as $w) {
            $this->warn($w);
        }
        $this->info('Importação concluída. Os dados entram como "aguardando validação" até conferência no painel.');

        return self::SUCCESS;
    }
}
