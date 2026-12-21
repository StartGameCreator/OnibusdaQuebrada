<?php

namespace App\Support\Og;

use GdImage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Converte uma capa (JPEG, PNG ou WebP) na imagem de prévia: JPEG 1200×630, recorte central, abaixo de
 * 300 KB (limite prático do WhatsApp). WebP não é lido por todos os robôs, por isso nunca vai no og:image.
 * O nome do arquivo deriva do caminho da capa: trocou a capa, muda a URL e as redes buscam a imagem nova.
 */
class OgCoverImage
{
    public const W = 1200;

    public const H = 630;

    private const MAX_BYTES = 290_000;

    /**
     * @return array{url: string, type: string, width: int, height: int}|null null quando não dá para gerar (sem GD, arquivo ausente ou ilegível)
     */
    public static function from(string $disk, string $path, string $folder): ?array
    {
        try {
            $d = Storage::disk($disk);
            $out = trim($folder, '/').'/'.substr(sha1($path), 0, 20).'.jpg';
            if (! $d->exists($out)) {
                if (! function_exists('imagecreatefromstring') || ! $d->exists($path)) {
                    return null;
                }
                $jpg = self::render((string) $d->get($path));
                if ($jpg === null) {
                    return null;
                }
                $d->put($out, $jpg, ['visibility' => 'public', 'ContentType' => 'image/jpeg', 'CacheControl' => 'public, max-age=31536000, immutable']);
            }

            return ['url' => $d->url($out), 'type' => 'image/jpeg', 'width' => self::W, 'height' => self::H];
        } catch (Throwable $e) {
            Log::warning('og.cover_image_failed', ['path' => $path, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /** Apaga a versão de prévia de uma capa (ao trocar ou remover a capa). */
    public static function forget(string $disk, string $path, string $folder): void
    {
        try {
            Storage::disk($disk)->delete(trim($folder, '/').'/'.substr(sha1($path), 0, 20).'.jpg');
        } catch (Throwable) {
            // sem prévia gerada: nada a apagar
        }
    }

    /** Recorte central em 1200×630 (preenche o quadro), JPEG progressivo, sem metadados (GD não copia EXIF). */
    public static function render(string $bytes): ?string
    {
        $src = @imagecreatefromstring($bytes);
        if (! $src instanceof GdImage) {
            return null;
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $scale = max(self::W / $w, self::H / $h);
        $cw = (int) round(self::W / $scale);
        $ch = (int) round(self::H / $scale);
        $dst = imagecreatetruecolor(self::W, self::H);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255)); // fundo branco para PNG/WebP com transparência
        imagecopyresampled($dst, $src, 0, 0, (int) (($w - $cw) / 2), (int) (($h - $ch) / 2), self::W, self::H, $cw, $ch);
        imageinterlace($dst, true);
        $jpg = '';
        foreach ([84, 76, 68, 60] as $q) {
            ob_start();
            imagejpeg($dst, null, $q);
            $jpg = (string) ob_get_clean();
            if (strlen($jpg) <= self::MAX_BYTES) {
                break;
            }
        }
        imagedestroy($src);
        imagedestroy($dst);

        return $jpg;
    }
}
