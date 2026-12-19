<?php

namespace App\Domains\Marcenaria\Support;

use App\Support\Security\UploadGuard;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Arquivos privados do Marceneiros (anexos da conversa, arquivos de projeto digital) no disco privado configurado
 * (`ONIBUS_MEDIA_DISK`: local ou S3 sem acesso público), sempre passando pelo antivírus (ADR-071).
 * Cada arquivo guarda o disco em que foi gravado, para trocar de disco sem perder os antigos.
 */
final class PrivateFiles
{
    public static function disk(): string
    {
        return (string) config('onibus.media.disk', 'local');
    }

    /** @return array{disk:string, path:string} */
    public static function put(UploadedFile $file, string $dir, string $name): array
    {
        app(UploadGuard::class)->check($file);
        $disk = self::disk();

        return ['disk' => $disk, 'path' => $file->storeAs($dir, $name, $disk)];
    }

    public static function exists(?string $disk, string $path): bool
    {
        return Storage::disk($disk ?: 'local')->exists($path);
    }

    public static function delete(?string $disk, string $path): void
    {
        Storage::disk($disk ?: 'local')->delete($path);
    }

    public static function respond(?string $disk, string $path, string $name, ?string $mime, bool $inline): Response
    {
        $safe = str_replace(['"', '\\'], '_', $name);

        return Storage::disk($disk ?: 'local')->response($path, $safe, array_filter(['Content-Type' => $mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']),
            $inline ? 'inline' : 'attachment');
    }
}
