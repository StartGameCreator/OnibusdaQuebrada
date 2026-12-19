<?php

namespace App\Console\Commands;

use App\Domains\Geolocation\Models\Municipality;
use App\Integrations\GTFS\GtfsImporter;
use Illuminate\Console\Command;

/** php artisan onibus:import-gtfs caminho/gtfs.zip --source=SEMOB-DF [--company=ID] [--municipality=brasilia-df] */
class ImportGtfsCommand extends Command
{
    protected $signature = 'onibus:import-gtfs
        {path : arquivo .zip do GTFS}
        {--source= : nome da fonte oficial (obrigatório), ex.: SEMOB-DF}
        {--company= : ID da empresa operadora (opcional)}
        {--municipality=brasilia-df : slug do município principal}';

    protected $description = 'Importa linhas, pontos, trajetos, terminais e horários de um feed GTFS oficial';

    public function handle(GtfsImporter $importer): int
    {
        $source = trim((string) $this->option('source'));
        if ($source === '') {
            $this->error('Informe --source com a fonte oficial dos dados.');

            return self::FAILURE;
        }
        $municipality = Municipality::where('slug', $this->option('municipality'))->first();
        if (! $municipality) {
            $this->error('Município não encontrado. Rode os seeders ou use --municipality=<slug>.');

            return self::FAILURE;
        }

        $result = $importer->import($this->argument('path'), $source, $municipality->id, $this->option('company') ? (int) $this->option('company') : null);

        $this->table(['Item', 'Quantidade'], collect($result['stats'])->map(fn ($v, $k) => [$k, $v])->values()->all());
        foreach ($result['warnings'] as $w) {
            $this->warn($w);
        }
        $this->info('Importação concluída. Os dados entram como "aguardando validação" até conferência no painel.');

        return self::SUCCESS;
    }
}
