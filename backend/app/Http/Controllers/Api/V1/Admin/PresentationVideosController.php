<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Administration\Services\PresentationVideos;
use App\Domains\Identity\Enums\RoleSlug;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Vídeos do YouTube da página de apresentação (ADR-106). Só o superadmin; cada troca vai para a auditoria. */
class PresentationVideosController extends Controller
{
    public function __construct(private readonly PresentationVideos $videos, private readonly AuditLogger $audit) {}

    private function guard(Request $r): void
    {
        abort_unless($r->user()->hasRole(RoleSlug::SuperAdmin), 403, 'Só o superadministrador troca os vídeos da apresentação.');
    }

    /** GET /admin/apresentacao */
    public function show(Request $r): JsonResponse
    {
        $this->guard($r);

        return response()->json(['data' => $this->videos->describe()]);
    }

    /** PUT /admin/apresentacao {slot, url: link do YouTube ou null para tirar, caption?} */
    public function update(Request $r): JsonResponse
    {
        $this->guard($r);
        $d = $r->validate([
            'slot' => ['required', 'string', Rule::in(array_keys(PresentationVideos::SLOTS))],
            'url' => ['present', 'nullable', 'string', 'max:2000'],
            'caption' => ['nullable', 'string', 'max:80'],
        ]);
        $ref = filled($d['url']) ? PresentationVideos::refFrom($d['url']) : null;
        if (filled($d['url']) && $ref === null) {
            throw ValidationException::withMessages(['url' => 'Cole o link de um vídeo do YouTube, como https://youtu.be/… ou https://www.youtube.com/watch?v=…']);
        }
        $this->videos->set($d['slot'], $ref, $d['caption'] ?? null, $r->user()->id);
        $this->audit->log('presentation.video.'.($ref ? 'updated' : 'removed'), null, ['slot' => $d['slot'], 'ref' => $ref]);

        return $this->show($r);
    }
}
