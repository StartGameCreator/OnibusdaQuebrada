<?php

namespace App\Domains\Events\Services;

use App\Domains\Events\Models\EvMedia;
use GdImage;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Imagens geradas a partir do WebP guardado (só GD):
 * - download: JPEG da versão "alta" (2400 px) com a marca d'água da Daquebrada no canto (gerado uma vez e
 *   guardado em cache);
 * - prévia de link: JPEG 1200×630 recortado da capa (WhatsApp/Facebook não leem WebP em todo lugar).
 */
class EventImageService
{
    private function sourceGd(EvMedia $m): GdImage
    {
        $w = (int) collect($m->widths ?? [])->max();
        abort_unless($w > 0, 404);
        $bin = Storage::disk(config('onibus.realestate.photo_disk'))->get($m->path($w));
        $img = $bin ? @imagecreatefromstring($bin) : false;
        if (! $img) {
            throw new RuntimeException('Não foi possível abrir a foto.');
        }

        return $img;
    }

    private function font(): string
    {
        return resource_path('fonts/Inter-ExtraBold.otf');
    }

    /** Caminho (no disco de cache) do JPEG com marca d'água. */
    public function download(EvMedia $m): string
    {
        $disk = Storage::disk(config('onibus.events.download_disk'));
        $path = "eventos-download/{$m->uuid}.jpg";
        if ($disk->exists($path)) {
            return $path;
        }
        @ini_set('memory_limit', '768M');
        $im = $this->sourceGd($m);
        $W = imagesx($im);
        $H = imagesy($im);
        $text = (string) config('onibus.events.watermark');
        $size = max(12, (int) round(min($W, $H) * 0.028));
        $pad = (int) round($size * 0.9);
        $box = imagettfbbox($size, 0, $this->font(), $text);
        $tw = abs($box[2] - $box[0]);
        $th = abs($box[7] - $box[1]);
        // Faixa escura translúcida no canto inferior direito + selo amarelo + texto branco
        $bx1 = $W - $tw - $pad * 3 - $th;
        $by1 = $H - $th - $pad * 2;
        imagealphablending($im, true);
        imagefilledrectangle($im, $bx1, $by1, $W, $H, imagecolorallocatealpha($im, 0, 0, 0, 70));
        imagefilledrectangle($im, $bx1 + $pad, $by1 + $pad, $bx1 + $pad + $th, $by1 + $pad + $th, imagecolorallocate($im, 255, 213, 0));
        imagettftext($im, $size, 0, $bx1 + $pad * 2 + $th, $H - $pad, imagecolorallocatealpha($im, 255, 255, 255, 10), $this->font(), $text);
        ob_start();
        imagejpeg($im, null, 88);
        $disk->put($path, (string) ob_get_clean());
        imagedestroy($im);

        return $path;
    }

    /** JPEG 1200×630 para a prévia de link (cache por foto). */
    public function og(EvMedia $m): string
    {
        $disk = Storage::disk(config('onibus.events.download_disk'));
        $path = "eventos-og/{$m->uuid}.jpg";
        if ($disk->exists($path)) {
            return $path;
        }
        $src = $this->sourceGd($m);
        [$sw, $sh] = [imagesx($src), imagesy($src)];
        [$tw, $th] = [1200, 630];
        $scale = max($tw / $sw, $th / $sh);
        [$cw, $ch] = [(int) round($tw / $scale), (int) round($th / $scale)];
        // Recorte centralizado um pouco acima do meio (rostos costumam ficar no terço de cima)
        $sx = (int) max(0, ($sw - $cw) / 2);
        $sy = (int) max(0, min($sh - $ch, ($sh - $ch) * 0.35));
        $dst = imagecreatetruecolor($tw, $th);
        imagecopyresampled($dst, $src, 0, 0, $sx, $sy, $tw, $th, $cw, $ch);
        // Faixa amarela fina embaixo, na identidade da Daquebrada
        imagefilledrectangle($dst, 0, $th - 10, $tw, $th, imagecolorallocate($dst, 255, 213, 0));
        ob_start();
        imagejpeg($dst, null, 85);
        $disk->put($path, (string) ob_get_clean());
        imagedestroy($src);
        imagedestroy($dst);

        return $path;
    }
}
