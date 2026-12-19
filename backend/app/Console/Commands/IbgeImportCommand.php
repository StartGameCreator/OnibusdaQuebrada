<?php

namespace App\Console\Commands;

use App\Domains\Geolocation\Models\State;
use App\Domains\Geolocation\Services\IbgeImporter;
use Illuminate\Console\Command;
use Throwable;

/**
 * Importa estados e municípios do IBGE (API de Localidades) e o centro de cada município
 * (malha municipal). Municípios novos entram INATIVOS por padrão: aparecem nos filtros de
 * estado/cidade da Cultura, mas não nas listas do Ônibus e dos portais regionais.
 *
 *   php artisan geo:ibge                     (todos os estados e municípios)
 *   php artisan geo:ibge --uf=DF --uf=GO --centroids
 *   php artisan geo:ibge --centroids-only    (só os centros, para quem já importou)
 */
class IbgeImportCommand extends Command
{
    protected $signature = 'geo:ibge {--uf=* : Só estas UFs} {--centroids : Também calcula o centro de cada município} {--centroids-only} {--force : Recalcula centros já existentes} {--activate : Municípios novos entram ativos}';

    protected $description = 'Importa estados e municípios oficiais do IBGE (e o centro de cada município)';

    public function handle(IbgeImporter $ibge): int
    {
        $ufs = (array) $this->option('uf');
        try {
            if (! $this->option('centroids-only')) {
                $r = $ibge->import($ufs, (bool) $this->option('activate'), fn ($m) => $this->line($m));
                $this->info("{$r['states']} estado(s) · {$r['created']} município(s) novos · {$r['updated']} atualizados");
            }
            if ($this->option('centroids') || $this->option('centroids-only')) {
                $list = $ufs ?: State::orderBy('uf')->pluck('uf')->all();
                $n = $ibge->centroids($list, (bool) $this->option('force'), fn ($m) => $this->line($m));
                $this->info("{$n} centro(s) de município gravados");
            }
        } catch (Throwable $e) {
            $this->error('Falha ao falar com o IBGE: '.$e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
