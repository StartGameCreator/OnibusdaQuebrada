<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Communication\Models\Conversation;
use App\Domains\Communication\Models\Message;
use App\Domains\Communication\Services\CompanyMessagingService;
use App\Domains\Company\Enums\MemberPosition;
use App\Domains\Company\Enums\MemberStatus;
use App\Domains\Company\Models\Company;
use App\Domains\Company\Models\CompanyMember;
use App\Domains\Tracking\Models\OperationalSession;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Central de mensagens da empresa com seus motoristas e cobradores. */
class CompanyMessageController extends Controller
{
    public function __construct(private readonly CompanyMessagingService $messaging) {}

    /** GET /api/v1/admin/companies/{company}/conversations — um item por profissional aprovado */
    public function index(Company $company): JsonResponse
    {
        $this->authorize('monitorFleet', $company);

        $operators = CompanyMember::where('company_id', $company->id)
            ->where('status', MemberStatus::Approved->value)
            ->whereIn('position', MemberPosition::operators())
            ->with('user:id,name,avatar_url')
            ->get();

        $convs = Conversation::where('company_id', $company->id)->get()->keyBy('driver_user_id');
        $unread = Message::whereIn('conversation_id', $convs->pluck('id'))
            ->where('sender_side', 'driver')->whereNull('read_at')
            ->selectRaw('conversation_id, COUNT(*) as n')->groupBy('conversation_id')->pluck('n', 'conversation_id');
        $onDuty = OperationalSession::active()->where('company_id', $company->id)->with('vehicle:id,prefix')->get()->keyBy('user_id');

        $data = $operators->map(function (CompanyMember $m) use ($convs, $unread, $onDuty) {
            $c = $convs->get($m->user_id);
            $last = $c?->messages()->latest()->first();
            $s = $onDuty->get($m->user_id);

            return [
                'driver_user_id' => $m->user_id,
                'name' => $m->user->name,
                'position' => $m->position->value,
                'conversation_id' => $c?->id,
                'unread' => (int) ($c ? ($unread[$c->id] ?? 0) : 0),
                'last_message' => $last?->toApiArray(),
                'on_duty' => $s ? ['vehicle_prefix' => $s->vehicle->prefix, 'since' => $s->started_at->toIso8601ZuluString()] : null,
            ];
        })->sortByDesc(fn ($r) => ($r['unread'] > 0 ? '1|' : '0|').($r['last_message']['created_at'] ?? ''))->values();

        return response()->json(['data' => $data, 'quick_replies' => CompanyMessagingService::QUICK_REPLIES]);
    }

    /** GET /api/v1/admin/companies/{company}/conversations/{conversation}/messages — marca como lidas */
    public function messages(Company $company, Conversation $conversation): JsonResponse
    {
        $this->authorize('monitorFleet', $company);
        abort_unless($conversation->company_id === $company->id, 404);

        $this->messaging->markRead($conversation, 'company');

        return response()->json([
            'data' => $conversation->messages()->with('sender:id,name')->latest()->limit(100)->get()->reverse()->values()
                ->map(fn (Message $m) => $m->toApiArray()),
        ]);
    }

    /** POST /api/v1/admin/companies/{company}/messages {body, driver_user_id?} — sem destinatário = comunicado a todos */
    public function send(Request $request, Company $company): JsonResponse
    {
        $this->authorize('monitorFleet', $company);
        $data = $request->validate([
            'body' => ['required', 'string', 'max:1000'],
            'driver_user_id' => ['nullable', 'integer'],
        ]);

        $messages = $this->messaging->sendFromCompany($company, $request->user(), strip_tags($data['body']), $data['driver_user_id'] ?? null);

        return response()->json(['sent' => count($messages), 'data' => array_map(fn (Message $m) => $m->toApiArray(), $messages)], 201);
    }
}
