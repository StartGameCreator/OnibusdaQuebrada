<?php

namespace App\Console\Commands;

use App\Domains\Culture\Models\CultureNewsSource;
use App\Domains\Culture\Services\CultureNewsService;
use Illuminate\Console\Command;

/**
 * Lê os feeds RSS/Atom cadastrados para as Notícias da cultura.
 *   php artisan cultura:news            (fontes na hora de ler; agendado a cada 15 min)
 *   php artisan cultura:news --source=3 (uma fonte agora)
 *   php artisan cultura:news --prune    (apaga itens além do prazo de guarda)
 */
class CulturaNewsCommand extends Command
{
    protected $signature = 'cultura:news {--source= : ID da fonte} {--prune}';

    protected $description = 'Lê os feeds de notícias da cultura (sites oficiais)';

    public function handle(CultureNewsService $news): int
    {
        if ($this->option('prune')) {
            $this->info($news->prune().' notícia(s) antiga(s) apagada(s)');

            return self::SUCCESS;
        }
        if ($id = $this->option('source')) {
            $s = CultureNewsSource::find($id);
            if (! $s) {
                $this->error('Fonte não encontrada.');

                return self::FAILURE;
            }
            $r = $news->run($s);
            $this->line("{$s->name}: {$r['status']} · lidos {$r['read']} · aceitos {$r['kept']} · novos {$r['new']}");

            return str_starts_with($r['status'], 'erro') ? self::FAILURE : self::SUCCESS;
        }
        $n = $news->runDue(fn ($m) => $this->line($m));
        $this->info("{$n} notícia(s) nova(s)");

        return self::SUCCESS;
    }
}
