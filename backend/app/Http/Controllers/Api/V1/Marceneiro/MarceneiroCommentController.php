<?php

namespace App\Http\Controllers\Api\V1\Marceneiro;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Models\Comment;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\ProductionOrder;
use App\Domains\Marcenaria\Models\Project;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Services\McNotifier;
use App\Domains\Marcenaria\Services\WorkshopAccess;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/** Comentários internos da equipe (ADR-084, seção 33). Quem vê o alvo comenta; @menção avisa a pessoa. */
class MarceneiroCommentController extends Controller
{
    /** alvo => [model, permissões que dão acesso (qualquer uma)] */
    private const TARGETS = [
        'project' => [Project::class, ['projects.view']],
        'order' => [Order::class, ['quotes.manage', 'finance.view', 'production.view']],
        'production_order' => [ProductionOrder::class, ['production.view']],
    ];

    public function __construct(private readonly WorkshopAccess $access, private readonly AuditLogger $audit) {}

    private function target(Request $r, int $workshop, string $type, int $id): WorkshopMember
    {
        $m = $this->access->member($r->user(), $workshop);
        [$cls, $perms] = self::TARGETS[$type] ?? throw new TrackingException('bad_target', 'Alvo inválido.', 404);
        if (! array_filter($perms, fn ($p) => $m->can($p))) {
            throw new TrackingException('forbidden', 'Sem acesso a este item.', 403);
        }
        $cls::where('workshop_id', $m->workshop_id)->findOrFail($id);

        return $m;
    }

    public function index(Request $r, int $workshop, string $type, int $id): JsonResponse
    {
        $m = $this->target($r, $workshop, $type, $id);
        $list = Comment::where('workshop_id', $m->workshop_id)->where('target_type', $type)->where('target_id', $id)->orderBy('id')->limit(300)->get();
        $names = User::whereIn('id', $list->pluck('user_id')->filter())->pluck('name', 'id');

        return response()->json(['data' => $list->map(fn ($c) => ['id' => $c->id, 'body' => $c->body, 'user' => $names[$c->user_id] ?? '—', 'mine' => $c->user_id === $m->user_id,
            'at' => $c->created_at?->toIso8601String(), 'can_delete' => $c->user_id === $m->user_id && $c->created_at?->gt(now()->subMinutes(15))])->all()]);
    }

    public function store(Request $r, int $workshop, string $type, int $id): JsonResponse
    {
        $m = $this->target($r, $workshop, $type, $id);
        $d = $r->validate(['body' => ['required', 'string', 'min:1', 'max:2000']]);
        $c = Comment::create(['workshop_id' => $m->workshop_id, 'target_type' => $type, 'target_id' => $id, 'user_id' => $m->user_id, 'body' => trim($d['body']), 'created_at' => now()]);
        // @nome avisa quem é da equipe (só pelo nome exato de alguém da marcenaria)
        $team = WorkshopMember::where('workshop_id', $m->workshop_id)->where('status', 'active')->where('user_id', '!=', $m->user_id)->with('user:id,name')->get();
        $mentioned = $team->filter(fn ($x) => $x->user && mb_stripos($c->body, '@'.$x->user->name) !== false)->pluck('user_id')->all();
        if ($mentioned) {
            try {
                app(McNotifier::class)->send('mc.notice', ['workshop_id' => $m->workshop_id, 'event' => 'comment', 'title' => "{$r->user()->name} citou você", 'link' => null], $mentioned);
            } catch (Throwable) {
            }
        }
        $this->audit->log('marcenaria.comment', null, ['target' => "{$type}:{$id}", 'mentions' => count($mentioned)], $m->user_id);

        return response()->json(['data' => ['id' => $c->id]], 201);
    }

    public function destroy(Request $r, int $workshop, int $comment): JsonResponse
    {
        $m = $this->access->member($r->user(), $workshop);
        $c = Comment::where('workshop_id', $m->workshop_id)->findOrFail($comment);
        if ($c->user_id !== $m->user_id || $c->created_at->lt(now()->subMinutes(15))) {
            throw new TrackingException('locked', 'Só quem escreveu apaga, e em até 15 minutos.', 403);
        }
        $c->delete();

        return response()->json(['data' => ['ok' => true]]);
    }
}
