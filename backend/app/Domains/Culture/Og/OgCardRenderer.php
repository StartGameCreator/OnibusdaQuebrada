<?php

namespace App\Domains\Culture\Og;

use GdImage;
use RuntimeException;

/**
 * Desenha o cartão de compartilhamento (1200×630, JPEG) do perfil cultural, no tamanho que
 * Facebook, WhatsApp, LinkedIn e X usam na prévia grande. Desenha em 2× e reduz, para bordas lisas.
 * Só GD + FreeType e a fonte Inter (OFL) em resources/fonts.
 */
class OgCardRenderer
{
    public const W = 1200;

    public const H = 630;

    private const S = 2;            // escala de desenho

    private const INK = [20, 20, 20];

    private const YELLOW = [255, 213, 0];

    private const PINK = [255, 46, 136];

    private const WHITE = [255, 255, 255];

    private const GREY = [200, 200, 200];

    private const CHIP = [44, 44, 44];

    public function __construct(private readonly string $fontDir) {}

    private function font(string $w): string
    {
        $f = rtrim($this->fontDir, '/')."/Inter-{$w}.otf";
        if (! is_file($f)) {
            throw new RuntimeException("Fonte não encontrada: {$f}");
        }

        return $f;
    }

    private function color(GdImage $im, array $c, int $alpha = 0): int
    {
        return imagecolorallocatealpha($im, $c[0], $c[1], $c[2], $alpha);
    }

    /** Tira o que a fonte não desenha (emoji, símbolos raros). */
    public static function safe(string $s): string
    {
        $s = preg_replace('/[^\p{L}\p{M}\p{N}\p{P}\p{Zs}+=<>$%&@#|~^`°ºª§]/u', '', $s) ?? '';

        return trim(preg_replace('/\s+/u', ' ', $s) ?? '');
    }

    private function width(string $text, string $font, float $size): float
    {
        $b = imagettfbbox($size, 0, $font, $text);

        return $b ? abs($b[2] - $b[0]) : 0.0;
    }

    /** Quebra em até $lines linhas; reduz a fonte até caber. @return array{0: list<string>, 1: float} */
    private function fit(string $text, string $font, float $size, float $min, float $maxW, int $lines): array
    {
        for (; $size >= $min; $size -= 2 * self::S) {
            $out = [];
            $cur = '';
            foreach (explode(' ', $text) as $w) {
                $try = $cur === '' ? $w : "{$cur} {$w}";
                if ($this->width($try, $font, $size) <= $maxW) {
                    $cur = $try;
                } else {
                    if ($cur !== '') {
                        $out[] = $cur;
                    }
                    $cur = $w;
                }
            }
            $out[] = $cur;
            if (count($out) <= $lines && max(array_map(fn ($l) => $this->width($l, $font, $size), $out)) <= $maxW) {
                return [$out, $size];
            }
        }
        // Não coube: corta a última linha com reticências
        $out = array_slice($out, 0, $lines);
        $last = $out[$lines - 1] ?? '';
        while ($last !== '' && $this->width($last.'…', $font, $min) > $maxW) {
            $last = mb_substr($last, 0, -1);
        }
        $out[$lines - 1] = rtrim($last).'…';

        return [$out, $min];
    }

    private function text(GdImage $im, string $t, string $font, float $size, int $x, int $y, array $c): void
    {
        imagettftext($im, $size, 0, $x, $y, $this->color($im, $c), $font, $t);
    }

    private function rounded(GdImage $im, int $x1, int $y1, int $x2, int $y2, int $r, int $col): void
    {
        imagefilledrectangle($im, $x1 + $r, $y1, $x2 - $r, $y2, $col);
        imagefilledrectangle($im, $x1, $y1 + $r, $x2, $y2 - $r, $col);
        foreach ([[$x1 + $r, $y1 + $r], [$x2 - $r, $y1 + $r], [$x1 + $r, $y2 - $r], [$x2 - $r, $y2 - $r]] as [$cx, $cy]) {
            imagefilledellipse($im, $cx, $cy, 2 * $r, 2 * $r, $col);
        }
    }

    /** Recorta a imagem em círculo, centralizada (cover). */
    private function circle(GdImage $im, GdImage $src, int $cx, int $cy, int $d): void
    {
        $sw = imagesx($src);
        $sh = imagesy($src);
        $side = min($sw, $sh);
        $sq = imagecreatetruecolor($d, $d);
        imagecopyresampled($sq, $src, 0, 0, (int) (($sw - $side) / 2), (int) (($sh - $side) / 4), $d, $d, $side, $side);   // um pouco acima do centro: rosto
        $r = $d / 2;
        $r2 = $r * $r;
        $x0 = $cx - (int) $r;
        $y0 = $cy - (int) $r;
        for ($y = 0; $y < $d; $y++) {
            $dy = $y - $r + 0.5;
            for ($x = 0; $x < $d; $x++) {
                $dx = $x - $r + 0.5;
                if ($dx * $dx + $dy * $dy <= $r2) {
                    imagesetpixel($im, $x0 + $x, $y0 + $y, imagecolorat($sq, $x, $y));
                }
            }
        }
        imagedestroy($sq);
    }

    /**
     * @param  array{name:string, kicker:?string, subtitle:?string, location:?string, chips:list<string>, highlight:?string, verified:bool, host:string, path:string, brand?:string}  $d
     */
    public function profile(array $d, ?string $avatarBytes = null): string
    {
        $S = self::S;
        $W = self::W * $S;
        $H = self::H * $S;
        $im = imagecreatetruecolor($W, $H);
        imagealphablending($im, true);
        imagefilledrectangle($im, 0, 0, $W, $H, $this->color($im, self::INK));
        // Manchas de cor da marca
        imagefilledellipse($im, (int) (1130 * $S), (int) (-30 * $S), 760 * $S, 760 * $S, $this->color($im, self::PINK, 88));
        imagefilledellipse($im, (int) (180 * $S), (int) (640 * $S), 560 * $S, 560 * $S, $this->color($im, self::YELLOW, 104));

        // Foto em círculo (ou iniciais)
        $cx = 250 * $S;
        $cy = 262 * $S;
        imagefilledellipse($im, $cx, $cy, 336 * $S, 336 * $S, $this->color($im, self::YELLOW));
        $src = $avatarBytes ? @imagecreatefromstring($avatarBytes) : false;
        if ($src) {
            $this->circle($im, $src, $cx, $cy, 316 * $S);
            imagedestroy($src);
        } else {
            imagefilledellipse($im, $cx, $cy, 316 * $S, 316 * $S, $this->color($im, self::PINK));
            $ini = mb_strtoupper(implode('', array_map(fn ($w) => mb_substr($w, 0, 1), array_slice(preg_split('/\s+/u', self::safe($d['name'])) ?: ['?'], 0, 2))));
            $f = $this->font('ExtraBold');
            $sz = 120 * $S;
            $this->text($im, $ini, $f, $sz, (int) ($cx - $this->width($ini, $f, $sz) / 2), (int) ($cy + 44 * $S), self::WHITE);
        }
        if ($d['verified']) {
            imagefilledellipse($im, (int) ($cx + 112 * $S), (int) ($cy + 112 * $S), 64 * $S, 64 * $S, $this->color($im, self::INK));
            imagefilledellipse($im, (int) ($cx + 112 * $S), (int) ($cy + 112 * $S), 52 * $S, 52 * $S, $this->color($im, [10, 172, 35]));
            imagesetthickness($im, 7 * $S);
            $g = $this->color($im, self::WHITE);
            $bx = (int) ($cx + 112 * $S);
            $by = (int) ($cy + 112 * $S);
            imageline($im, $bx - 12 * $S, $by, $bx - 3 * $S, $by + 10 * $S, $g);
            imageline($im, $bx - 3 * $S, $by + 10 * $S, $bx + 14 * $S, $by - 10 * $S, $g);
            imagesetthickness($im, 1);
        }

        // Textos
        $x = 470 * $S;
        $maxW = 670 * $S;
        $y = 120 * $S;
        if ($d['kicker']) {
            $k = mb_strtoupper(self::safe($d['kicker']));
            [$kl, $ks] = $this->fit($k, $this->font('Bold'), 22 * $S, 16 * $S, $maxW, 1);
            $this->text($im, $kl[0], $this->font('Bold'), $ks, $x, $y, self::YELLOW);
            $y += 24 * $S;
        }
        [$lines, $ns] = $this->fit(self::safe($d['name']) ?: 'Artista', $this->font('ExtraBold'), 66 * $S, 42 * $S, $maxW, 2);
        foreach ($lines as $l) {
            $y += (int) ($ns * 1.18);
            $this->text($im, $l, $this->font('ExtraBold'), $ns, $x, $y, self::WHITE);
        }
        $y += 16 * $S;
        foreach (array_filter([$d['subtitle'], $d['location']]) as $line) {
            [$sl, $ss] = $this->fit(self::safe($line), $this->font('Medium'), 28 * $S, 20 * $S, $maxW, 1);
            $y += (int) ($ss * 1.45);
            $this->text($im, $sl[0], $this->font('Medium'), $ss, $x, $y, self::GREY);
        }

        // Selos (prêmios, certificados…)
        $chips = array_values(array_filter(array_map([self::class, 'safe'], $d['chips'])));
        if ($d['highlight']) {
            array_unshift($chips, '*'.self::safe($d['highlight']));
        }
        $cy2 = max($y + 34 * $S, 400 * $S);
        $cx2 = $x;
        $cf = $this->font('Bold');
        $cs = 22 * $S;
        foreach ($chips as $chip) {
            $hl = str_starts_with($chip, '*');
            $t = ltrim($chip, '*');
            $w = (int) $this->width($t, $cf, $cs) + 36 * $S;
            if ($cx2 + $w > $x + $maxW) {
                break;
            }
            $this->rounded($im, $cx2, $cy2, $cx2 + $w, $cy2 + 50 * $S, 25 * $S, $this->color($im, $hl ? self::YELLOW : self::CHIP));
            $this->text($im, $t, $cf, $cs, $cx2 + 18 * $S, $cy2 + 34 * $S, $hl ? self::INK : self::WHITE);
            $cx2 += $w + 12 * $S;
        }

        // Faixa de baixo: marca + endereço do perfil
        $by = 548 * $S;
        imagefilledrectangle($im, 0, $by, $W, $H, $this->color($im, self::YELLOW));
        $brand = $d['brand'] ?? 'Cultura da Quebrada';
        $this->text($im, $brand, $this->font('ExtraBold'), 30 * $S, 60 * $S, $by + 54 * $S, self::INK);
        $url = $d['host'].$d['path'];
        $avail = $W - 120 * $S - $this->width($brand, $this->font('ExtraBold'), 30 * $S) - 50 * $S;
        [$ul, $us] = $this->fit($url, $this->font('Bold'), 26 * $S, 16 * $S, $avail, 1);
        $this->text($im, $ul[0], $this->font('Bold'), $us, (int) ($W - 60 * $S - $this->width($ul[0], $this->font('Bold'), $us)), $by + 52 * $S, self::INK);

        $out = imagecreatetruecolor(self::W, self::H);
        imagecopyresampled($out, $im, 0, 0, 0, 0, self::W, self::H, $W, $H);
        imagedestroy($im);
        ob_start();
        imageinterlace($out, true);          // JPEG progressivo
        imagejpeg($out, null, 84);
        imagedestroy($out);

        return (string) ob_get_clean();
    }

    /** Converte qualquer imagem (WebP etc.) em JPEG de até 1200 px de largura, para redes que não leem WebP. */
    public static function toJpeg(string $bytes, int $maxW = 1200): ?string
    {
        $src = @imagecreatefromstring($bytes);
        if (! $src) {
            return null;
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $nw = min($maxW, $w);
        $nh = (int) round($h * $nw / $w);
        $dst = imagecreatetruecolor($nw, $nh);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        ob_start();
        imageinterlace($dst, true);
        imagejpeg($dst, null, 84);
        imagedestroy($src);
        imagedestroy($dst);

        return (string) ob_get_clean();
    }
}
