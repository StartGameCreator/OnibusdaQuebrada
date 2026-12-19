<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Occurrence\Models\Occurrence;
use App\Domains\Occurrence\Services\OccurrenceService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OccurrenceModerationController extends Controller
{
    public function __construct(private readonly OccurrenceService $occurrences) {}

    /** GET /api/v1/admin/occurrences?status= — fila de moderação (inclui quem relatou) */
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('occurrences.moderate'), 403);

        $page = Occurrence::query()
            ->when($request->filled('status'), fn ($q) => $q->where('status', (string) $request->input('status')),
                fn ($q) => $q->whereIn('status', Occurrence::VISIBLE)->where('expires_at', '>', now()))
            ->with(['reporter:id,name', 'company:id,trade_name', 'line:id,code', 'photos'])
            ->latest()
            ->paginate(50);

        return response()->json([
            'data' => collect($page->items())->map(fn (Occurrence $o) => [
                ...$o->toPublicArray(),
                'reporter' => $o->reporter?->name,
                'company' => $o->company?->trade_name,
                'dismissals' => $o->dismissals,
                'photos' => $o->photos->map(fn ($p) => $p->temporaryUrl())->values(),
            ]),
            'meta' => ['total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    /** PATCH /api/v1/admin/occurrences/{occurrence} {status: official|dismissed|resolved} */
    public function update(Request $request, Occurrence $occurrence): JsonResponse
    {
        abort_unless($request->user()->hasPermission('occurrences.moderate'), 403);
        $data = $request->validate([
            'status' => ['required', Rule::in([Occurrence::STATUS_OFFICIAL, Occurrence::STATUS_DISMISSED, Occurrence::STATUS_RESOLVED])],
        ]);

        return response()->json(['data' => $this->occurrences->moderate($request->user(), $occurrence, $data['status'])->toPublicArray()]);
    }
}
