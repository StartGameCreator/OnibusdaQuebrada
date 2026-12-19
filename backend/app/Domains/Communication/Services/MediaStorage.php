<?php

namespace App\Domains\Communication\Services;

use App\Domains\Communication\Models\MessageAttachment;
use App\Domains\Identity\Models\User;
use App\Support\Security\UploadGuard;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Armazena mídias de forma privada (disco local privado ou S3 sem acesso público),
 * validando o tipo REAL do arquivo (conteúdo, não a extensão) e o tamanho por categoria.
 */
final class MediaStorage
{
    /** tipo => [mimes aceitos, tamanho máximo em MB] */
    private const RULES = [
        'image' => [['image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif'], 10],
        'audio' => [['audio/webm', 'audio/ogg', 'audio/mpeg', 'audio/mp4', 'audio/aac', 'audio/x-m4a', 'audio/wav', 'video/webm'], 10],
        'video' => [['video/mp4', 'video/webm', 'video/quicktime', 'video/3gpp'], 50],
        'document' => [['application/pdf', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'text/plain'], 15],
    ];

    public function store(UploadedFile $file, User $user, ?string $expectedKind = null, ?int $durationS = null): MessageAttachment
    {
        $mime = (string) $file->getMimeType(); // detectado pelo conteúdo (finfo)
        $kind = $expectedKind ?? $this->kindFor($mime);

        if (! $kind || ! isset(self::RULES[$kind]) || ! in_array($mime, self::RULES[$kind][0], true)) {
            throw ValidationException::withMessages(['file' => "Tipo de arquivo não permitido ({$mime})."]);
        }
        if ($file->getSize() > self::RULES[$kind][1] * 1024 * 1024) {
            throw ValidationException::withMessages(['file' => 'Arquivo maior que o limite de '.self::RULES[$kind][1].' MB.']);
        }

        app(UploadGuard::class)->check($file); // antivírus (ADR-071), quando configurado
        $disk = (string) config('onibus.media.disk', 'local');
        $path = $file->storeAs('media/'.now()->format('Y/m'), Str::uuid().'.'.($file->guessExtension() ?: 'bin'), $disk);

        return MessageAttachment::create([
            'uploaded_by' => $user->id,
            'kind' => $kind,
            'disk' => $disk,
            'path' => $path,
            'mime' => $mime,
            'size_bytes' => $file->getSize(),
            'duration_s' => $durationS,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
        ]);
    }

    private function kindFor(string $mime): ?string
    {
        foreach (self::RULES as $kind => [$mimes]) {
            if (in_array($mime, $mimes, true)) {
                return $kind;
            }
        }

        return null;
    }
}
