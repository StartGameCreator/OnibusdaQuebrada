<?php

namespace App\Http\Controllers\Api\V1\Operational;

use App\Domains\Communication\Models\Conversation;
use App\Domains\Communication\Models\Message;
use App\Domains\Communication\Services\CompanyMessagingService;
use App\Domains\Company\Enums\MemberPosition;
use App\Domains\Company\Models\Company;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Mensagens do lado do motorista/cobrador. Ler e escrever na tela só com o ônibus parado. */
class DriverMessageController extends Controller
{
    public function __construct(private readonly CompanyMessagingService $messaging) {}

    /** GET /api/v1/operational/messages — conversas com cada empresa em que tem vínculo aprovado */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $companies = Company::whereIn('id', $user->approvedCompanyIds(MemberPosition::operators()))->get(['id', 'trade_name']);

        $data = $companies->map(function (Company $c) use ($user) {
            $conv = $this->messaging->conversation($c, $user->id);

            return [
                'company_id' => $c->id,
                'company' => $c->trade_name,
                'conversation_id' => $conv->id,
                'unread' => $conv->messages()->where('sender_side', 'company')->whereNull('read_at')->count(),
                'messages' => $conv->messages()->latest()->limit(30)->get()->reverse()->values()->map(fn (Message $m) => $m->toApiArray()),
            ];
        });

        return response()->json(['data' => $data, 'quick_replies' => CompanyMessagingService::QUICK_REPLIES]);
    }

    /** POST /api/v1/operational/messages/{company} {body, quick?, speed?} */
    public function send(Request $request, Company $company): JsonResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:500'],
            'quick' => ['sometimes', 'boolean'],
            'speed' => ['nullable', 'numeric', 'min:0'],
        ]);

        $msg = $this->messaging->sendFromDriver(
            $request->user(), $company, strip_tags($data['body']), (bool) ($data['quick'] ?? false),
            isset($data['speed']) ? (float) $data['speed'] : null,
        );

        return response()->json(['data' => $msg->toApiArray()], 201);
    }

    /** POST /api/v1/operational/conversations/{conversation}/read */
    public function read(Request $request, Conversation $conversation): JsonResponse
    {
        abort_unless($conversation->driver_user_id === $request->user()->id, 403);
        $this->messaging->markRead($conversation, 'driver');

        return response()->json(['ok' => true]);
    }
}
