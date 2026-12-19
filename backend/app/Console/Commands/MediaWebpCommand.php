<?php

namespace App\Console\Commands;

use App\Domains\Media\Services\WebpConverter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Converte imagens JPG/PNG já guardadas no disco público para WebP (ex.: capas do portal de
 * notícias). Por padrão só simula. Com --apply grava o .webp ao lado; com --news também troca
 * o caminho das capas em news_articles; --delete-originals apaga o JPG/PNG depois.
 *
 *   php artisan media:webp news/covers                      (simulação)
 *   php artisan media:webp news/covers --apply --news       (converte e atualiza as matérias)
 */
class MediaWebpCommand extends Command
{
    protected $signature = 'media:webp {dir : Pasta no disco público} {--apply} {--news : Atualiza news_articles.cover_path} {--delete-originals} {--max=1600 : Lado maior máximo} {--quality=82}';

    protected $description = 'Converte imagens antigas do disco público para WebP';

    public function handle(WebpConverter $converter): int
    {
        $disk = Storage::disk('public');
        $files = array_values(array_filter($disk->allFiles(trim($this->argument('dir'), '/')), fn ($f) => preg_match('/\.(jpe?g|png)$/i', $f)));
        $this->info(count($files).' imagem(ns) JPG/PNG encontradas'.($this->option('apply') ? '' : ' (simulação: use --apply para gravar)'));
        $before = $after = 0;
        foreach ($files as $f) {
            try {
                $r = $converter->convert($disk->path($f), [(int) $this->option('max')], (int) $this->option('quality'), 1);
                $data = reset($r['files']);
                $to = preg_replace('/\.(jpe?g|png)$/i', '.webp', $f);
                $before += $disk->size($f);
                $after += strlen($data);
                if ($this->option('apply')) {
                    $disk->put($to, $data, ['visibility' => 'public', 'ContentType' => 'image/webp']);
                    if ($this->option('news')) {
                        DB::table('news_articles')->where('cover_path', $f)->update(['cover_path' => $to]);
                    }
                    if ($this->option('delete-originals')) {
                        $disk->delete($f);
                    }
                }
                $this->line("  $f → $to");
            } catch (Throwable $e) {
                $this->warn("  $f: ".$e->getMessage());
            }
        }
        if ($before) {
            $this->info(sprintf('Tamanho: %.1f MB → %.1f MB (%d%% menor)', $before / 1048576, $after / 1048576, round((1 - $after / $before) * 100)));
        }

        return self::SUCCESS;
    }
}
