<?php

namespace App\Domains\Barbearia\Services;

use App\Domains\Media\Services\WebpConverter;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/** Fotos públicas (vitrine, equipe, feed) em WebP sem metadados — o mesmo conversor dos outros portais. */
class BbMedia
{
    public function __construct(private readonly WebpConverter $converter) {}

    public static function disk()
    {
        return Storage::disk((string) config('onibus.barbearia.photo_disk', 'public'));
    }

    /** @return array{path:string, widths:int[], width:int, height:int, placeholder:string} */
    public function store(UploadedFile $file, string $dir, array $widths, int $minSide = 400): array
    {
        if ($file->getSize() > 12 * 1024 * 1024) {
            throw new TrackingException('photo_too_big', 'Foto acima de 12 MB.', 422);
        }
        @ini_set('memory_limit', '512M');
        try {
            $r = $this->converter->convert($file->getRealPath(), $widths, (int) config('onibus.realestate.webp_quality', 82), $minSide);
        } catch (RuntimeException $e) {
            throw new TrackingException('invalid_photo', $e->getMessage(), 422);
        }
        $base = trim($dir, '/').'/'.Str::uuid();
        foreach ($r['files'] as $w => $data) {
            self::disk()->put("{$base}-{$w}.webp", $data, ['visibility' => 'public', 'ContentType' => 'image/webp', 'CacheControl' => 'public, max-age=31536000, immutable']);
        }

        return ['path' => $base, 'widths' => array_keys($r['files']), 'width' => (int) $r['width'], 'height' => (int) $r['height'], 'placeholder' => (string) $r['placeholder']];
    }

    public static function url(?string $base, ?array $widths, int $want = 1080): ?string
    {
        if (! $base || ! $widths) {
            return null;
        }
        sort($widths);
        $w = $widths[array_key_last($widths)];
        foreach ($widths as $x) {
            if ($x >= $want) {
                $w = $x;
                break;
            }
        }

        return self::disk()->url("{$base}-{$w}.webp");
    }

    /** Logo, capa e foto de barbeiro guardam o caminho completo de uma largura só. */
    public static function single(?string $path): ?string
    {
        return $path ? self::disk()->url($path) : null;
    }

    public function storeSingle(UploadedFile $file, string $dir, int $width, int $minSide = 200): string
    {
        $r = $this->store($file, $dir, [$width], $minSide);

        return $r['path'].'-'.$r['widths'][0].'.webp';
    }

    public static function delete(?string $base, ?array $widths = null): void
    {
        if (! $base) {
            return;
        }
        $files = $widths ? array_map(fn ($w) => "{$base}-{$w}.webp", $widths) : [$base];
        self::disk()->delete($files);
    }
}
