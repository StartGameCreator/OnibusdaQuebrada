<?php

namespace App\Console\Commands;

use App\Domains\RealEstate\Models\PropertyPhoto;
use App\Domains\RealEstate\Services\PhotoService;
use Illuminate\Console\Command;

/**
 * Banco de fotos dos imóveis em WebP.
 *   php artisan imoveis:webp --pending      converte fotos que ficaram na fila (ex.: worker parado)
 *   php artisan imoveis:webp --reencode     refaz todas as versões (mudou qualidade/tamanhos; perde um pouco de qualidade)
 *   php artisan imoveis:webp --stats        mostra quanto espaço o WebP economizou
 */
class ImoveisWebpCommand extends Command
{
    protected $signature = 'imoveis:webp {--pending : Converte as fotos aguardando conversão} {--reencode : Reconverte as fotos prontas} {--property= : Só um anúncio} {--stats : Relatório de economia}';

    protected $description = 'Converte/reconverte o banco de fotos dos imóveis para WebP (480/960/1600 px)';

    public function handle(PhotoService $photos): int
    {
        $base = PropertyPhoto::query()->when($this->option('property'), fn ($q, $id) => $q->where('property_id', $id));

        if ($this->option('pending')) {
            $n = 0;
            (clone $base)->where('status', 'processing')->where('updated_at', '<', now()->subMinutes(5))->orderBy('id')
                ->each(function (PropertyPhoto $p) use ($photos, &$n) {
                    $photos->process($p);
                    $n++;
                });
            $this->info("Fotos pendentes processadas: $n");
        }

        if ($this->option('reencode')) {
            if (! $this->option('no-interaction') && ! $this->confirm('Reconverter a partir da maior versão WebP perde um pouco de qualidade. Continuar?')) {
                return self::SUCCESS;
            }
            $ok = $fail = 0;
            (clone $base)->where('status', 'ready')->orderBy('id')->each(function (PropertyPhoto $p) use ($photos, &$ok, &$fail) {
                $photos->reencode($p) ? $ok++ : $fail++;
            });
            $this->info("Reconvertidas: $ok · falhas: $fail");
        }

        if ($this->option('stats') || (! $this->option('pending') && ! $this->option('reencode'))) {
            $r = (clone $base)->where('status', 'ready')->selectRaw('count(*) as n, sum(original_bytes) as o, sum(webp_bytes) as w')->first();
            $o = (int) $r->o;
            $w = (int) $r->w;
            $this->table(['Fotos prontas', 'Originais enviados', 'WebP (todas as versões)', 'Economia'], [[
                $r->n, $this->mb($o), $this->mb($w), $o ? round((1 - $w / $o) * 100).'%' : '—',
            ]]);
            $this->line('Falharam: '.(clone $base)->where('status', 'failed')->count().' · Na fila: '.(clone $base)->where('status', 'processing')->count());
        }

        return self::SUCCESS;
    }

    private function mb(int $b): string
    {
        return number_format($b / 1048576, 1, ',', '.').' MB';
    }
}
