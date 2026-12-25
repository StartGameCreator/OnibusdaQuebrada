<?php

namespace App\Domains\Botecos\Services;

use App\Domains\Media\Services\WebpConverter;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Support\Security\UploadGuard;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/** Fotos em WebP sem metadados (o conversor dos outros portais). Públicas no guia; das visitas dos jurados, em disco privado. */
class BtMedia
{
    /** Fotos dos jurados: nunca no disco público. */
    public const PRIVATE_DISK = 'local';

    public function __construct(private readonly WebpConverter $converter, private readonly UploadGuard $guard) {}

    public static function diskName(): string
    {
        return (string) config('onibus.botecos.photo_disk', 'public');
    }

    public static function disk(): Filesystem
    {
        return Storage::disk(self::diskName());
    }

    /** @return array{files: array<int,string>, placeholder: string} */
    private function convert(UploadedFile $file, array $widths, int $minSide): array
    {
        $this->guard->check($file, 'photo');
        @ini_set('memory_limit', '512M');
        try {
            return $this->converter->convert($file->getRealPath(), $widths, (int) config('onibus.realestate.webp_quality', 82), $minSide);
        } catch (RuntimeException $e) {
            throw new TrackingException('invalid_photo', $e->getMessage(), 422);
        }
    }

    /** @return array{path:string, widths:int[], placeholder:string} */
    public function gallery(UploadedFile $file, string $dir): array
    {
        $r = $this->convert($file, [480, 1080], 400);
        $base = "{$dir}/".Str::uuid();
        foreach ($r['files'] as $w => $data) {
            $this->put("{$base}-{$w}.webp", $data);
        }

        return ['path' => $base, 'widths' => array_keys($r['files']), 'placeholder' => $r['placeholder']];
    }

    /** Uma largura só (logo, capa, prato, patrocinador): guarda o caminho completo. */
    public function single(UploadedFile $file, string $dir, int $width, int $minSide): string
    {
        $r = $this->convert($file, [$width], $minSide);
        $path = "{$dir}/".Str::uuid().'.webp';
        $this->put($path, reset($r['files']));

        return $path;
    }

    /** Foto da visita do jurado, em disco privado, com a impressão digital que entra no hash da ficha. */
    public function evidence(UploadedFile $file, int $editionId): array
    {
        $r = $this->convert($file, [1280], 300);
        $data = reset($r['files']);
        $path = "botecos/avaliacoes/{$editionId}/".Str::uuid().'.webp';
        Storage::disk(self::PRIVATE_DISK)->put($path, $data);

        return ['path' => $path, 'sha256' => hash('sha256', $data)];
    }

    private function put(string $path, string $data): void
    {
        self::disk()->put($path, $data, ['visibility' => 'public', 'ContentType' => 'image/webp', 'CacheControl' => 'public, max-age=31536000, immutable']);
    }

    public static function url(?string $path): ?string
    {
        return $path ? self::disk()->url($path) : null;
    }

    /** Menor versão da galeria com pelo menos a largura pedida. */
    public static function sized(string $base, array $widths, int $want): string
    {
        sort($widths);
        foreach ($widths as $w) {
            if ($w >= $want) {
                return self::disk()->url("{$base}-{$w}.webp");
            }
        }

        return self::disk()->url("{$base}-".end($widths).'.webp');
    }

    public static function delete(?string $path, ?array $widths = null): void
    {
        if ($path) {
            self::disk()->delete($widths ? array_map(fn ($w) => "{$path}-{$w}.webp", $widths) : [$path]);
        }
    }
}
