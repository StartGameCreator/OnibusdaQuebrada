<?php

namespace App\Http\Controllers\Api\V1\Network;

use App\Domains\Communication\Models\MessageAttachment;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Entrega um arquivo privado. A rota exige assinatura válida e não expirada (middleware `signed`). */
class MediaController extends Controller
{
    /** GET /api/v1/media/{attachment}?expires=&signature= */
    public function __invoke(MessageAttachment $attachment): StreamedResponse
    {
        $disk = Storage::disk($attachment->disk);
        abort_unless($disk->exists($attachment->path), 404);

        return $disk->response($attachment->path, $attachment->original_name, [
            'Content-Type' => $attachment->mime,
            'Cache-Control' => 'private, max-age=600',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => ($attachment->kind === 'document' ? 'attachment' : 'inline').'; filename="'.addslashes((string) $attachment->original_name).'"',
        ]);
    }
}
