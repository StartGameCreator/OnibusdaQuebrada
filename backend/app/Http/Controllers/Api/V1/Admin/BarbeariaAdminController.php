<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Barbearia\Models\Appointment;
use App\Domains\Barbearia\Models\Post;
use App\Domains\Barbearia\Models\PostComment;
use App\Domains\Barbearia\Models\Report;
use App\Domains\Barbearia\Models\Review;
use App\Domains\Barbearia\Models\Shop;
use App\Domains\Barbearia\Models\StoreProduct;
use App\Domains\Barbearia\Services\BbMedia;
use App\Domains\Barbearia\Services\ShopView;
use App\Domains\Barbearia\Services\SocialService;
use App\Domains\Barbearia\Store\NuvemshopStore;
use App\Domains\Identity\Enums\RoleSlug;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Superadmin do Barbeiros da Quebrada (ADR-088): barbearias, moderação do feed e das avaliações, e a loja Nuvemshop. */
class BarbeariaAdminController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    private function guard(Request $r, bool $moderation = false): void
    {
        $roles = $moderation ? [RoleSlug::SuperAdmin, RoleSlug::Moderator] : [RoleSlug::SuperAdmin];
        abort_unless($r->user()->hasRole(...$roles), 403);
    }

    public function overview(Request $r, NuvemshopStore $store): JsonResponse
    {
        $this->guard($r, true);
        $i = $store->integration();

        return response()->json(['data' => [
            'shops' => Shop::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'appointments_30d' => Appointment::where('created_at', '>=', now()->subDays(30))->count(),
            'done_30d' => Appointment::where('status', 'done')->where('starts_at', '>=', now()->subDays(30))->count(),
            'posts_30d' => Post::where('created_at', '>=', now()->subDays(30))->count(),
            'open_reports' => Report::where('status', 'open')->count(),
            'store' => ['configured' => $store->configured(), 'connected' => (bool) $i?->connected_at, 'store_id' => $i?->store_id, 'scope' => $i?->scope,
                'last_sync_at' => $i?->last_sync_at?->toIso8601String(), 'last_error' => $i?->last_error, 'products' => (int) ($i?->products_count ?? 0)],
            'checkout_enabled' => (bool) config('onibus.barbearia.checkout_enabled'),
        ]]);
    }

    public function shops(Request $r): JsonResponse
    {
        $this->guard($r);
        $q = Shop::with('municipality:id,name,uf')->orderByDesc('id');
        if ($r->filled('status')) {
            $q->where('status', $r->query('status'));
        }
        if ($r->filled('q')) {
            $q->whereRaw('lower(name) like ?', ['%'.mb_strtolower((string) $r->query('q')).'%']);
        }

        return response()->json(['data' => $q->limit(200)->get()->map(fn (Shop $s) => ShopView::card($s) + ['status' => $s->status, 'suspended_reason' => $s->suspended_reason,
            'created_at' => $s->created_at->toIso8601String()])->values()]);
    }

    public function suspend(Request $r, int $id): JsonResponse
    {
        $this->guard($r);
        $d = $r->validate(['on' => ['required', 'boolean'], 'reason' => ['required_if:on,true', 'nullable', 'string', 'max:300']]);
        $s = Shop::findOrFail($id);
        $s->update($d['on'] ? ['status' => 'suspended', 'suspended_reason' => $d['reason']] : ['status' => 'draft', 'suspended_reason' => null]);
        $this->audit->log($d['on'] ? 'admin.barbearia_suspended' : 'admin.barbearia_unsuspended', $s, ['reason' => $d['reason'] ?? null], $r->user()->id);

        return response()->json(['data' => ['status' => $s->status]]);
    }

    /** Fila de moderação: conteúdo com denúncia aberta. */
    public function reports(Request $r): JsonResponse
    {
        $this->guard($r, true);
        $groups = Report::where('status', 'open')->selectRaw('target_type, target_id, count(*) as n, max(created_at) as last')->groupBy('target_type', 'target_id')
            ->orderByDesc('last')->limit(100)->get();
        $out = $groups->map(function ($g) {
            $reasons = Report::where('target_type', $g->target_type)->where('target_id', $g->target_id)->where('status', 'open')->pluck('reason')->countBy();
            $item = match ($g->target_type) {
                'post' => ($p = Post::find($g->target_id)) ? ['text' => $p->caption, 'image' => BbMedia::url($p->path, $p->widths, 480), 'state' => $p->status] : null,
                'comment' => ($c = PostComment::find($g->target_id)) ? ['text' => $c->body, 'state' => $c->hidden ? 'hidden' : 'visible'] : null,
                'review' => ($v = Review::find($g->target_id)) ? ['text' => $v->comment, 'rating' => $v->rating, 'state' => $v->hidden ? 'hidden' : 'visible'] : null,
                default => null,
            };

            return $item ? ['type' => $g->target_type, 'id' => (int) $g->target_id, 'reports' => (int) $g->n, 'reasons' => $reasons] + $item : null;
        })->filter()->values();

        return response()->json(['data' => $out]);
    }

    public function moderate(Request $r, string $type, int $id, SocialService $social): JsonResponse
    {
        $this->guard($r, true);
        $d = $r->validate(['decision' => ['required', 'in:keep,remove']]);
        abort_unless(in_array($type, ['post', 'comment', 'review'], true), 404);
        $social->moderate($type, $id, $d['decision'], $r->user()->id);

        return response()->json(['ok' => true]);
    }

    public function storeConnect(Request $r, NuvemshopStore $store): JsonResponse
    {
        $this->guard($r);

        return response()->json(['data' => ['url' => $store->authorizeUrl($r->user()->id)]]);
    }

    public function storeSync(Request $r, NuvemshopStore $store): JsonResponse
    {
        $this->guard($r);
        $out = $store->sync();
        $this->audit->log('admin.barbearia_store_synced', null, $out, $r->user()->id);

        return response()->json(['data' => $out]);
    }

    public function storeProducts(Request $r): JsonResponse
    {
        $this->guard($r);

        return response()->json(['data' => StoreProduct::orderByDesc('featured')->orderBy('name')->limit(500)->get()->map(fn ($p) => ShopView::product($p))->values()]);
    }

    public function feature(Request $r, int $id): JsonResponse
    {
        $this->guard($r);
        $p = StoreProduct::findOrFail($id);
        $p->update(['featured' => $r->boolean('on')]);

        return response()->json(['data' => ShopView::product($p)]);
    }
}
