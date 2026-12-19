<?php

namespace App\Http\Controllers\Api\V1\Operational;

use App\Domains\Communication\Services\MediaStorage;
use App\Domains\Occurrence\Enums\OccurrenceCategory;
use App\Domains\Occurrence\Models\Occurrence;
use App\Domains\Occurrence\Services\OccurrenceService;
use App\Domains\Tracking\Models\OperationalSession;
use App\Domains\Tracking\Support\StoppedGuard;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Motoristas, cobradores e fiscais registram e confirmam ocorrências na via (somente parados). */
class OccurrenceReportController extends Controller
{
    public function __construct(private readonly OccurrenceService $occurrences) {}

    /** POST /api/v1/operational/occurrences */
    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('occurrences.report'), 403);

        $data = $request->validate([
            'category' => ['required', Rule::enum(OccurrenceCategory::class)],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'description' => ['nullable', 'string', 'max:500'],
            'speed' => ['nullable', 'numeric', 'min:0'],
        ]);

        $result = $this->occurrences->report(
            $request->user(),
            OccurrenceCategory::from($data['category']),
            (float) $data['lat'],
            (float) $data['lng'],
            $data['description'] ?? null,
            isset($data['speed']) ? (float) $data['speed'] : null,
        );

        return response()->json([
            'data' => $result['occurrence']->toPublicArray(),
            'merged' => $result['merged'],
            'message' => $result['merged'] ? 'Já havia um alerta igual aqui. Contamos sua confirmação.' : 'Ocorrência registrada. Obrigado!',
        ], $result['merged'] ? 200 : 201);
    }

    /** POST /api/v1/operational/occurrences/{occurrence}/photos (multipart: photo) — somente parado */
    public function photo(Request $request, Occurrence $occurrence, MediaStorage $media, StoppedGuard $stopped): JsonResponse
    {
        abort_unless($request->user()->hasPermission('occurrences.report'), 403);
        $request->validate(['photo' => ['required', 'file', 'max:10240'], 'speed' => ['nullable', 'numeric', 'min:0']]);
        abort_if($occurrence->photos()->count() >= 5, 422, 'Limite de 5 fotos por ocorrência.');

        $session = OperationalSession::active()->where('user_id', $request->user()->id)->first();
        $stopped->assert($session, $request->filled('speed') ? (float) $request->input('speed') : null, 'envie fotos');

        $attachment = $media->store($request->file('photo'), $request->user(), 'image');
        $occurrence->photos()->attach($attachment->id);

        return response()->json(['data' => ['id' => $attachment->id, 'url' => $attachment->temporaryUrl()]], 201);
    }

    /** POST /api/v1/operational/occurrences/{occurrence}/vote {vote: confirm|dismiss} */
    public function vote(Request $request, Occurrence $occurrence): JsonResponse
    {
        abort_unless($request->user()->hasPermission('occurrences.report'), 403);

        $data = $request->validate([
            'vote' => ['required', Rule::in(['confirm', 'dismiss'])],
            'speed' => ['nullable', 'numeric', 'min:0'],
        ]);

        $o = $this->occurrences->vote($request->user(), $occurrence, $data['vote'], isset($data['speed']) ? (float) $data['speed'] : null);

        return response()->json(['data' => $o->toPublicArray()]);
    }
}
