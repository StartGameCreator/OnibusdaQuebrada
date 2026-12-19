<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\RadioAudience\Services\RadioAudienceService;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Painel de audiência da rádio (administração da rádio, comercial e superadmin). */
class RadioAudienceController extends Controller
{
    public function __construct(private readonly RadioAudienceService $audience) {}

    /** GET /api/v1/admin/radio/audience?from=Y-m-d&to=Y-m-d&source= */
    public function show(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasRole(RoleSlug::RadioAdmin, RoleSlug::CommercialManager, RoleSlug::SuperAdmin), 403);
        $today = CarbonImmutable::now(RadioAudienceService::TZ)->toDateString();
        $d = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:to'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'source' => ['nullable', Rule::in(RadioAudienceService::SOURCES)],
        ]);
        $from = $d['from'] ?? $today;
        $to = $d['to'] ?? $today;
        abort_if(CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) > 366, 422, 'Escolha um período de até 1 ano.');

        return response()->json(['data' => $this->audience->report($from, $to, $d['source'] ?? null)]);
    }

    /** GET /api/v1/admin/radio/audience/live — só os ouvintes agora (para atualizar a cada 15 s) */
    public function live(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasRole(RoleSlug::RadioAdmin, RoleSlug::CommercialManager, RoleSlug::SuperAdmin), 403);

        return response()->json(['data' => $this->audience->live()]);
    }
}
