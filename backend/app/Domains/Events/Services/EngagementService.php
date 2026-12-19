<?php

namespace App\Domains\Events\Services;

use App\Domains\Events\Models\EvComment;
use App\Domains\Events\Models\EvCoverage;
use App\Domains\Events\Models\EvMedia;
use App\Domains\Events\Models\EvRemoval;
use App\Domains\Events\Support\EventCatalog;
use App\Domains\Identity\Models\User;
use App\Domains\Pros\Support\ProCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/** Curtir, comentar, "Me achei!" e pedidos de remoção (ADR-056). */
class EngagementService
{
    public function __construct(private readonly EvMediaService $media) {}

    /** Foto pública: pronta, no ar e de uma cobertura publicada. */
    public function publicPhoto(int $id): EvMedia
    {
        $m = EvMedia::where('owner_type', 'coverage')->where('role', 'photo')->visible()->findOrFail($id);
        abort_unless(EvCoverage::published()->whereKey($m->owner_id)->exists(), 404);

        return $m;
    }

    public function toggleLike(User $u, string $type, int $id, bool $on): array
    {
        $model = $type === 'photo' ? $this->publicPhoto($id) : EvCoverage::published()->findOrFail($id);
        $key = ['target_type' => $type, 'target_id' => $model->id, 'user_id' => $u->id];
        DB::transaction(function () use ($key, $on, $model) {
            $exists = DB::table('ev_likes')->where($key)->exists();
            if ($on && ! $exists) {
                DB::table('ev_likes')->insert($key + ['created_at' => now()]);
                $model->increment('likes_count');
            } elseif (! $on && $exists) {
                DB::table('ev_likes')->where($key)->delete();
                $model->decrement('likes_count');
            }
        });

        return ['liked' => $on, 'likes' => (int) $model->refresh()->likes_count];
    }

    public function comment(User $u, EvCoverage $c, string $body): EvComment
    {
        abort_unless($c->status === 'published', 404);
        if (! $c->comments_enabled) {
            throw new TrackingException('comments_closed', 'Os comentários desta cobertura estão fechados.', 422);
        }
        if (! RateLimiter::attempt("ev-comment:{$u->id}", (int) config('onibus.events.comments_per_minute'), fn () => true, 60)) {
            throw new TrackingException('slow_down', 'Calma! Espere um pouco para comentar de novo.', 429);
        }
        $body = trim(preg_replace('/\s+/u', ' ', strip_tags($body)) ?? '');
        if (mb_strlen($body) < 2) {
            throw new TrackingException('empty', 'Escreva o comentário.', 422);
        }
        if (ProCatalog::hasLink($body)) {
            throw new TrackingException('no_links', 'Comentários não podem ter links.', 422);
        }
        if ($t = ProCatalog::blockedTerm($body)) {
            throw new TrackingException('blocked_term', "Troque a palavra “{$t}”: aqui é lugar de respeito.", 422);
        }
        $cm = $c->hasMany(EvComment::class, 'ev_coverage_id')->create(['user_id' => $u->id, 'body' => mb_substr($body, 0, 600)]);
        $c->increment('comments_count');

        return $cm;
    }

    public function reportComment(User $u, EvComment $cm): void
    {
        if (Cache::add("ev-comment-report:{$cm->id}:{$u->id}", 1, 86400 * 30)) {
            $cm->increment('reports');
            if ($cm->reports >= 5 && $cm->status === 'visible') {
                // Muitas denúncias: sai do ar até a moderação olhar
                $cm->update(['status' => 'hidden']);
                $cm->coverage?->decrement('comments_count');
            }
        }
    }

    /** "Me achei!": marcar-se (ou desmarcar-se) numa foto. Só a própria pessoa vê a lista. */
    public function tag(User $u, int $mediaId, bool $on): array
    {
        $m = $this->publicPhoto($mediaId);
        DB::transaction(function () use ($m, $u, $on) {
            $q = DB::table('ev_photo_tags')->where('ev_media_id', $m->id)->where('user_id', $u->id);
            if ($on && ! $q->exists()) {
                DB::table('ev_photo_tags')->insert(['ev_media_id' => $m->id, 'user_id' => $u->id, 'created_at' => now()]);
                $m->increment('tags_count');
            } elseif (! $on && $q->exists()) {
                $q->delete();
                $m->decrement('tags_count');
            }
        });

        return ['tagged' => $on, 'tags' => (int) $m->refresh()->tags_count];
    }

    /**
     * Pedido de remoção: a foto sai do ar NA HORA (LGPD: a pessoa não precisa esperar) e vai para a
     * equipe, que confirma a remoção (apaga de vez) ou devolve a foto ao ar com justificativa.
     */
    public function requestRemoval(array $d, ?User $u, string $ip): EvRemoval
    {
        $ipHash = hash('sha256', $ip.config('app.key'));
        if (! RateLimiter::attempt("ev-removal:{$ipHash}", (int) config('onibus.events.removals_per_hour'), fn () => true, 3600)) {
            throw new TrackingException('slow_down', 'Muitos pedidos seguidos. Tente de novo mais tarde ou fale com o atendimento.', 429);
        }
        $m = EvMedia::where('owner_type', 'coverage')->where('role', 'photo')->findOrFail($d['photo_id']);
        $r = EvRemoval::create([
            'ev_media_id' => $m->id, 'user_id' => $u?->id, 'name' => trim($d['name']), 'contact' => trim($d['contact']), 'reason' => $d['reason'],
            'message' => isset($d['message']) ? mb_substr(strip_tags($d['message']), 0, 600) : null, 'ip_hash' => $ipHash,
        ]);
        if (! $m->hidden_at) {
            $m->update(['hidden_at' => now(), 'hidden_reason' => 'removal:'.$d['reason']]);
            $this->media->recount($m->owner_id);
        }

        return $r;
    }

    public function handleRemoval(User $admin, EvRemoval $r, string $decision): void
    {
        $m = $r->media;
        $pending = EvRemoval::where('ev_media_id', $r->ev_media_id)->where('status', 'pending');
        if ($decision === 'remove') {
            $pending->update(['status' => 'removed', 'handled_by' => $admin->id, 'handled_at' => now()]);
            if ($m) {
                $this->media->delete($m); // apaga os arquivos WebP e a foto
            }
        } else {
            $pending->update(['status' => 'restored', 'handled_by' => $admin->id, 'handled_at' => now()]);
            if ($m) {
                $m->update(['hidden_at' => null, 'hidden_reason' => null]);
                $this->media->recount($m->owner_id);
            }
        }
    }

    public static function reasons(): array
    {
        return EventCatalog::REMOVAL_REASONS;
    }
}
