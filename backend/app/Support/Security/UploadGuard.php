<?php

namespace App\Support\Security;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Passa o arquivo enviado pelo antivírus antes de gravar (ADR-071). Desligado = segue; infectado ou fora do ar = recusa. */
final class UploadGuard
{
    public function __construct(private readonly VirusScanner $scanner) {}

    public function check(UploadedFile $file, string $field = 'file'): void
    {
        if (! $this->scanner->enabled()) {
            return;
        }
        try {
            $r = $this->scanner->scanFile($file->getRealPath());
        } catch (Throwable $e) {
            Log::warning('antivirus.unavailable', ['e' => $e->getMessage()]);
            throw ValidationException::withMessages([$field => 'Não foi possível verificar o arquivo agora. Tente de novo em instantes.']);
        }
        if ($r['status'] === 'infected') {
            Log::warning('antivirus.blocked', ['signature' => $r['signature'], 'name' => mb_substr($file->getClientOriginalName(), 0, 120)]);
            throw ValidationException::withMessages([$field => 'O arquivo foi bloqueado pelo antivírus.']);
        }
    }
}
