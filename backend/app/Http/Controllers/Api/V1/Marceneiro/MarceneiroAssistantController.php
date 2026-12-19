<?php

namespace App\Http\Controllers\Api\V1\Marceneiro;

use App\Domains\AI\Models\AiCredential;
use App\Domains\Marcenaria\Erp\AssistantService;
use App\Domains\Marcenaria\Erp\AutomationService;
use App\Domains\Marcenaria\Services\WorkshopAccess;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Assistente do ERP com ferramentas fechadas, avisos automáticos e caixa de entrada (ADR-082). */
class MarceneiroAssistantController extends Controller
{
    public function __construct(private readonly WorkshopAccess $access, private readonly AssistantService $assistant, private readonly AutomationService $auto) {}

    public function meta(Request $r, int $workshop): JsonResponse
    {
        $m = $this->access->member($r->user(), $workshop);
        $this->access->requireModule($m->workshop, 'ai');

        return response()->json(['data' => ['tools' => $this->assistant->available($m), 'examples' => AssistantService::EXAMPLES, 'ai_connected' => AiCredential::where('user_id', $r->user()->id)->exists(),
            'history' => $this->assistant->history($m)]]);
    }

    public function ask(Request $r, int $workshop): JsonResponse
    {
        $m = $this->access->member($r->user(), $workshop);
        $this->access->requireModule($m->workshop, 'ai');
        $d = $r->validate(['question' => ['required', 'string', 'min:3', 'max:500'], 'mode' => ['nullable', 'in:rules,ai']]);

        return response()->json(['data' => $this->assistant->ask($m, $r->user(), $d['question'], $d['mode'] ?? 'rules')]);
    }

    public function automations(Request $r, int $workshop): JsonResponse
    {
        $m = $this->access->member($r->user(), $workshop, 'workshop.edit');

        return response()->json(['data' => ['settings' => $this->auto->settings($m->workshop_id),
            'catalog' => array_map(fn ($a) => ['label' => $a[0], 'audience' => $a[1]], McCatalog::AUTOMATIONS)]]);
    }

    public function saveAutomations(Request $r, int $workshop): JsonResponse
    {
        $m = $this->access->member($r->user(), $workshop, 'workshop.edit');
        $d = $r->validate(['enabled' => ['nullable', 'array'], 'enabled.*' => ['boolean'], 'installment_days' => ['nullable', 'integer', 'between:1,30'], 'warranty_days' => ['nullable', 'integer', 'between:1,120']]);

        return response()->json(['data' => $this->auto->saveSettings($m, $d)]);
    }

    public function inbox(Request $r): JsonResponse
    {
        return response()->json(['data' => $this->auto->inbox($r->user()->id, $r->boolean('unread'))]);
    }

    public function markRead(Request $r): JsonResponse
    {
        $d = $r->validate(['ids' => ['nullable', 'array', 'max:200'], 'ids.*' => ['integer']]);

        return response()->json(['data' => ['updated' => $this->auto->markRead($r->user()->id, $d['ids'] ?? null)]]);
    }
}
