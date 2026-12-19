<?php

namespace App\Domains\Media\Services;

use GdImage;
use RuntimeException;

/**
 * Converte fotos (JPEG, PNG, WebP, GIF) em WebP em vários tamanhos, só com a extensão GD do PHP
 * (sem pacote extra). O que ela faz:
 * - corrige a rotação da foto do celular (EXIF Orientation) antes de converter;
 * - remove todos os metadados (EXIF/GPS: a foto não entrega onde foi tirada);
 * - gera versões com o lado maior em 480, 960 e 1600 px (nunca aumenta a foto);
 * - mantém transparência de PNG;
 * - cria uma miniatura borrada de ~20 px (data URI) para a página carregar sem "pulos".
 * Qualidade 82 no WebP fica visualmente igual ao JPEG original com 25–35% do tamanho.
 */
class WebpConverter
{
    public const MAX_PIXELS = 40_000_000;   // 40 MP: acima disso recusa (memória)

    /**
     * @param  int[]  $widths
     * @return array{width:int,height:int,files:array<int,string>,bytes:int,placeholder:string}
     *                                                                                          files: largura => conteúdo WebP binário
     */
    public function convert(string $path, array $widths, int $quality = 82, int $minSide = 600): array
    {
        if (! function_exists('imagewebp')) {
            throw new RuntimeException('O PHP deste servidor não tem suporte a WebP na extensão GD.');
        }
        $info = @getimagesize($path);
        if (! $info) {
            throw new RuntimeException('Arquivo não é uma imagem válida.');
        }
        [$w, $h] = $info;
        if ($w * $h > self::MAX_PIXELS) {
            throw new RuntimeException('Foto grande demais (máximo 40 megapixels).');
        }
        $img = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_WEBP => @imagecreatefromwebp($path),
            IMAGETYPE_GIF => @imagecreatefromgif($path),
            default => throw new RuntimeException('Formato não aceito. Envie JPG, PNG ou WebP (fotos HEIC do iPhone: ative "Mais compatível" na câmera ou exporte como JPG).'),
        };
        if (! $img instanceof GdImage) {
            throw new RuntimeException('Não foi possível ler a imagem (arquivo corrompido?).');
        }
        if ($info[2] === IMAGETYPE_JPEG) {
            $img = $this->applyOrientation($img, $path);
        }
        if (! imageistruecolor($img)) {
            imagepalettetotruecolor($img);
        }
        $w = imagesx($img);
        $h = imagesy($img);
        if (min($w, $h) < $minSide) {
            imagedestroy($img);
            throw new RuntimeException("Foto pequena demais: o menor lado precisa ter pelo menos {$minSide} px.");
        }

        $files = [];
        $bytes = 0;
        sort($widths);
        foreach ($widths as $target) {
            $scale = min(1, $target / max($w, $h));
            if ($scale === 1 && $files !== [] && max($w, $h) <= array_key_last($files)) {
                break;   // foto menor que este tamanho: a versão anterior já é a maior possível
            }
            $out = $scale < 1 ? $this->resize($img, (int) round($w * $scale), (int) round($h * $scale)) : $img;
            $data = $this->encode($out, $quality);
            if ($out !== $img) {
                imagedestroy($out);
            }
            $files[$scale < 1 ? $target : max($w, $h)] = $data;
            $bytes += strlen($data);
            if ($scale === 1) {
                break;
            }
        }
        $thumb = $this->resize($img, max(1, (int) round(20 * $w / max($w, $h))), max(1, (int) round(20 * $h / max($w, $h))));
        $placeholder = 'data:image/webp;base64,'.base64_encode($this->encode($thumb, 40));
        imagedestroy($thumb);
        imagedestroy($img);

        return ['width' => $w, 'height' => $h, 'files' => $files, 'bytes' => $bytes, 'placeholder' => $placeholder];
    }

    private function resize(GdImage $src, int $w, int $h): GdImage
    {
        $dst = imagecreatetruecolor($w, $h);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $w, $h, imagesx($src), imagesy($src));

        return $dst;
    }

    private function encode(GdImage $img, int $quality): string
    {
        imagesavealpha($img, true);
        ob_start();
        imagewebp($img, null, $quality);

        return (string) ob_get_clean();
    }

    /** Fotos de celular vêm "deitadas" com uma marca EXIF dizendo como girar. */
    private function applyOrientation(GdImage $img, string $path): GdImage
    {
        $o = function_exists('exif_read_data') ? (int) (@exif_read_data($path)['Orientation'] ?? 1) : 1;
        $rotated = match ($o) {
            3, 4 => imagerotate($img, 180, 0),
            5, 6 => imagerotate($img, -90, 0),
            7, 8 => imagerotate($img, 90, 0),
            default => $img,
        };
        if ($rotated !== $img && $rotated instanceof GdImage) {
            imagedestroy($img);
            $img = $rotated;
        }
        if (in_array($o, [2, 4, 5, 7], true)) {
            imageflip($img, IMG_FLIP_HORIZONTAL);
        }

        return $img;
    }
}
