<?php

namespace App\Http\Controllers\Api\V1\Marceneiro;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Models\SupportMessage;
use App\Domains\Marcenaria\Models\SupportTicket;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Services\WorkshopAccess;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Suporte da plataforma (ADR-085, seção 42): a marcenaria abre chamado e conversa com a equipe da plataforma.
 * Quem edita a empresa vê todos os chamados dela; os demais, os próprios. A plataforma responde pelo superadmin.
 */
class MarceneiroSupportController extends Controller
{
    public function __construct(private readonly WorkshopAccess $access, private readonly AuditLogger $audit) {}

    private function scoped(WorkshopMember $m)
    {
        return SupportTicket::where('workshop_id', $m->workshop_id)->when(! $m->can('workshop.edit'), fn ($q) => $q->where('user_id', $m->user_id));
    }

    public static function view(SupportTicket $t, bool $withMessages): array
    {
        $out = ['id' => $t->id, 'code' => $t->code, 'category' => $t->category, 'category_label' => McCatalog::SUPPORT_CATEGORIES[$t->category] ?? $t->category, 'subject' => $t->subject,
            'status' => $t->status, 'priority' => $t->priority, 'last_message_at' => $t->last_message_at?->toIso8601String(), 'created_at' => $t->created_at?->toIso8601String()];
        if ($withMessages) {
            $msgs = SupportMessage::where('ticket_id', $t->id)->orderBy('id')->get();
            $names = User::whereIn('id', $msgs->pluck('user_id')->filter())->pluck('name', 'id');
            $out['messages'] = $msgs->map(fn ($x) => ['body' => $x->body, 'from_platform' => $x->from_platform, 'user' => $x->from_platform ? 'Equipe da plataforma' : ($names[$x->user_id] ?? '—'),
                'at' => $x->created_at?->toIso8601String()])->all();
        }

        return $out;
    }

    public function index(Request $r, int $workshop): JsonResponse
    {
        $m = $this->access->member($r->user(), $workshop);

        return response()->json(['data' => ['categories' => McCatalog::SUPPORT_CATEGORIES,
            'tickets' => $this->scoped($m)->orderByDesc('last_message_at')->limit(100)->get()->map(fn ($t) => self::view($t, false))->all()]]);
    }

    public function show(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->access->member($r->user(), $workshop);

        return response()->json(['data' => self::view($this->scoped($m)->findOrFail($id), true)]);
    }

    public function store(Request $r, int $workshop): JsonResponse
    {
        $m = $this->access->member($r->user(), $workshop);
        $d = $r->validate(['category' => ['required', 'in:'.implode(',', array_keys(McCatalog::SUPPORT_CATEGORIES))], 'subject' => ['required', 'string', 'min:5', 'max:160'],
            'body' => ['required', 'string', 'min:10', 'max:4000']]);
        if (SupportTicket::where('workshop_id', $m->workshop_id)->whereIn('status', ['open', 'waiting'])->count() >= 20) {
            throw new TrackingException('too_many_open', 'Muitos chamados abertos: responda ou encerre os anteriores.', 429);
        }
        $t = DB::transaction(function () use ($m, $d) {
            $t = SupportTicket::create(['workshop_id' => $m->workshop_id, 'user_id' => $m->user_id, 'category' => $d['category'], 'subject' => $d['subject'], 'status' => 'open', 'last_message_at' => now()]);
            SupportMessage::create(['ticket_id' => $t->id, 'user_id' => $m->user_id, 'from_platform' => false, 'body' => $d['body'], 'created_at' => now()]);

            return $t;
        });
        $this->audit->log('marcenaria.support_opened', $t, ['category' => $t->category], $m->user_id);

        return response()->json(['data' => ['id' => $t->id, 'code' => $t->fresh()->code]], 201);
    }

    public function reply(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->access->member($r->user(), $workshop);
        $t = $this->scoped($m)->findOrFail($id);
        $d = $r->validate(['body' => ['nullable', 'string', 'min:2', 'max:4000'], 'close' => ['nullable', 'boolean']]);
        if ($t->status === 'closed') {
            throw new TrackingException('ticket_closed', 'Chamado encerrado: abra outro.', 409);
        }
        if (! empty($d['body'])) {
            SupportMessage::create(['ticket_id' => $t->id, 'user_id' => $m->user_id, 'from_platform' => false, 'body' => $d['body'], 'created_at' => now()]);
            $t->update(['status' => 'open', 'last_message_at' => now()]);
        }
        if (! empty($d['close'])) {
            $t->update(['status' => 'closed']);
        }

        return response()->json(['data' => self::view($t->fresh(), true)]);
    }
}
