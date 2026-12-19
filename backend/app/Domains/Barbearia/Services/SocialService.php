<?php

namespace App\Domains\Barbearia\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Barbearia\Models\Appointment;
use App\Domains\Barbearia\Models\Member;
use App\Domains\Barbearia\Models\Post;
use App\Domains\Barbearia\Models\PostComment;
use App\Domains\Barbearia\Models\Report;
use App\Domains\Barbearia\Models\Review;
use App\Domains\Barbearia\Models\Shop;
use App\Domains\Barbearia\Support\BbCatalog;
use App\Domains\Identity\Models\User;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Avaliações (só de quem foi atendido) e o feed de cortes — uma mini rede social:
 * foto do corte com legenda e estilo, marcação da barbearia/barbeiro, curtidas, comentários e denúncias.
 * Post feito a partir de um atendimento concluído recebe o selo "corte verificado". Denúncias de 3 pessoas
 * escondem o conteúdo até a moderação da plataforma decidir.
 */
class SocialService
{
    public function __construct(private readonly BbMedia $media, private readonly BbNotifier $notifier, private readonly ShopAccess $access,
        private readonly AuditLogger $audit) {}

    // ------------------------------------------------------------------ avaliações

    public function review(User $u, Appointment $ap, int $rating, ?string $comment): Review
    {
        if ($ap->customer_user_id !== $u->id) {
            throw new TrackingException('not_found', 'Atendimento não encontrado.', 404);
        }
        if ($ap->status !== 'done') {
            throw new TrackingException('not_done', 'Só dá para avaliar depois do atendimento concluído.', 422);
        }
        if ($ap->starts_at->lt(now()->subDays(30))) {
            throw new TrackingException('too_late', 'O prazo para avaliar este atendimento (30 dias) acabou.', 422);
        }
        if (Review::where('appointment_id', $ap->id)->exists()) {
            throw new TrackingException('already_reviewed', 'Você já avaliou este atendimento.', 409);
        }
        $r = Review::create(['appointment_id' => $ap->id, 'shop_id' => $ap->shop_id, 'member_id' => $ap->member_id, 'user_id' => $u->id,
            'rating' => max(1, min(5, $rating)), 'comment' => BbCatalog::clean($comment, 800)]);
        $this->recompute($ap->shop_id);
        $this->notifier->live('bb.review', ['shop_id' => $ap->shop_id, 'rating' => $r->rating], $this->access->notifyIds($ap->shop_id, 'reviews.reply'));

        return $r;
    }

    public function reply(Shop $shop, int $reviewId, string $text): Review
    {
        $r = Review::where('shop_id', $shop->id)->findOrFail($reviewId);
        $r->update(['reply' => BbCatalog::clean($text, 800), 'replied_at' => now()]);
        $this->notifier->notice($r->user_id, 'review', "{$shop->name} respondeu sua avaliação", mb_substr((string) $r->reply, 0, 200), '/b/'.$shop->slug, $shop->id);

        return $r;
    }

    private function recompute(int $shopId): void
    {
        $agg = Review::where('shop_id', $shopId)->where('hidden', false)->selectRaw('avg(rating) as a, count(*) as n')->first();
        Shop::whereKey($shopId)->update(['rating_avg' => $agg->n ? round((float) $agg->a, 2) : null, 'rating_count' => (int) $agg->n]);
    }

    // ------------------------------------------------------------------ feed

    public function post(User $u, UploadedFile $photo, array $d): Post
    {
        if (Post::where('user_id', $u->id)->where('created_at', '>=', now()->subDay())->count() >= (int) config('onibus.barbearia.posts_per_day', 10)) {
            throw new TrackingException('post_limit', 'Limite de posts por dia atingido. Volte amanhã.', 429);
        }
        $shop = null;
        $member = null;
        $ap = null;
        $verified = false;
        if (! empty($d['appointment_id'])) {   // corte de um atendimento meu: marca barbearia e barbeiro e ganha o selo
            $ap = Appointment::where('customer_user_id', $u->id)->where('status', 'done')->find($d['appointment_id'])
                ?? throw new TrackingException('invalid_appointment', 'Atendimento não encontrado entre os seus concluídos.', 422);
            $shop = Shop::find($ap->shop_id);
            $member = Member::find($ap->member_id);
            $verified = true;
        } elseif (! empty($d['shop_id'])) {
            $shop = Shop::where('status', 'published')->find($d['shop_id']) ?? throw new TrackingException('invalid_shop', 'Barbearia não encontrada.', 422);
            // barbeiro postando o próprio trabalho
            $member = Member::where('shop_id', $shop->id)->where('user_id', $u->id)->where('status', 'active')->first();
            if (! empty($d['member_id']) && ! $member) {
                $member = Member::where('shop_id', $shop->id)->where('status', 'active')->find($d['member_id']);
            }
        }
        $tags = array_values(array_intersect(BbCatalog::STYLE_TAGS, array_map('strval', (array) ($d['tags'] ?? []))));
        $r = $this->media->store($photo, 'barbeiros/feed/'.now()->format('Y/m'), [480, 1080], 480);

        return Post::create(['user_id' => $u->id, 'shop_id' => $shop?->id, 'member_id' => $member?->id, 'appointment_id' => $ap?->id, 'verified' => $verified,
            'path' => $r['path'], 'widths' => $r['widths'], 'width' => min(32767, $r['width']), 'height' => min(32767, $r['height']), 'placeholder' => $r['placeholder'],
            'caption' => BbCatalog::clean($d['caption'] ?? null, 600), 'tags' => array_slice($tags, 0, 5), 'status' => 'published']);
    }

    public function deletePost(User $u, int $postId): void
    {
        $p = Post::where('user_id', $u->id)->findOrFail($postId);
        BbMedia::delete($p->path, $p->widths);
        $p->delete();
    }

    /** A barbearia pode tirar a marcação dela de um post (não apaga o post de ninguém). */
    public function untag(Shop $shop, int $postId, int $by): void
    {
        Post::where('shop_id', $shop->id)->findOrFail($postId)->update(['shop_id' => null, 'member_id' => null, 'verified' => false]);
        $this->audit->log('barbearia.post_untagged', $shop, ['post_id' => $postId], $by);
    }

    public function like(User $u, int $postId): array
    {
        $p = Post::where('status', 'published')->findOrFail($postId);

        return DB::transaction(function () use ($u, $p) {
            $exists = DB::table('bb_post_likes')->where('post_id', $p->id)->where('user_id', $u->id)->exists();
            if ($exists) {
                DB::table('bb_post_likes')->where('post_id', $p->id)->where('user_id', $u->id)->delete();
                Post::whereKey($p->id)->where('likes_count', '>', 0)->decrement('likes_count');
            } else {
                DB::table('bb_post_likes')->insertOrIgnore(['post_id' => $p->id, 'user_id' => $u->id, 'created_at' => now()]);
                Post::whereKey($p->id)->increment('likes_count');
            }

            return ['liked' => ! $exists, 'likes' => (int) Post::whereKey($p->id)->value('likes_count')];
        });
    }

    public function comment(User $u, int $postId, string $body): PostComment
    {
        $p = Post::where('status', 'published')->findOrFail($postId);
        $text = BbCatalog::clean($body, 500) ?? throw new TrackingException('empty', 'Comentário vazio.', 422);
        if (PostComment::where('user_id', $u->id)->where('created_at', '>=', now()->subMinute())->count() >= 5) {
            throw new TrackingException('slow_down', 'Calma: muitos comentários em seguida.', 429);
        }
        $c = PostComment::create(['post_id' => $p->id, 'user_id' => $u->id, 'body' => $text]);
        Post::whereKey($p->id)->increment('comments_count');
        if ($p->user_id !== $u->id) {
            $this->notifier->live('bb.feed', ['post_id' => $p->id, 'kind' => 'comment'], [$p->user_id]);
        }

        return $c;
    }

    public function deleteComment(User $u, int $commentId): void
    {
        $c = PostComment::findOrFail($commentId);
        $post = Post::findOrFail($c->post_id);
        if ($c->user_id !== $u->id && $post->user_id !== $u->id) {
            throw new TrackingException('forbidden', 'Só quem comentou ou o dono do post apaga.', 403);
        }
        $c->delete();
        Post::whereKey($post->id)->where('comments_count', '>', 0)->decrement('comments_count');
    }

    /** Denúncia: uma por pessoa; 3 denúncias escondem até a moderação decidir. */
    public function report(User $u, string $type, int $id, string $reason, ?string $details): void
    {
        $model = match ($type) {
            'post' => Post::findOrFail($id),
            'comment' => PostComment::findOrFail($id),
            'review' => Review::findOrFail($id),
            default => throw new TrackingException('invalid_target', 'Conteúdo inválido.', 422),
        };
        if (! array_key_exists($reason, BbCatalog::REPORT_REASONS)) {
            throw new TrackingException('invalid_reason', 'Escolha um motivo.', 422);
        }
        $new = DB::table('bb_reports')->insertOrIgnore(['target_type' => $type, 'target_id' => $id, 'user_id' => $u->id, 'reason' => $reason,
            'details' => BbCatalog::clean($details, 300), 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
        if (! $new) {
            return;
        }
        $model->increment('reports');
        if ($model->reports >= (int) config('onibus.barbearia.reports_to_hide', 3)) {
            $type === 'post' ? $model->update(['status' => 'hidden']) : $model->update(['hidden' => true]);
            if ($type === 'review') {
                $this->recompute($model->shop_id);
            }
        }
    }

    /** Moderação da plataforma: mantém (volta a aparecer) ou remove. */
    public function moderate(string $type, int $id, string $decision, int $by): void
    {
        $model = match ($type) {
            'post' => Post::findOrFail($id),
            'comment' => PostComment::findOrFail($id),
            'review' => Review::findOrFail($id),
            default => throw new TrackingException('invalid_target', 'Conteúdo inválido.', 422),
        };
        $keep = $decision === 'keep';
        if ($type === 'post') {
            $model->update(['status' => $keep ? 'published' : 'removed', 'reports' => $keep ? 0 : $model->reports]);
        } else {
            $model->update(['hidden' => ! $keep, 'reports' => $keep ? 0 : $model->reports]);
            if ($type === 'review') {
                $this->recompute($model->shop_id);
            }
        }
        Report::where('target_type', $type)->where('target_id', $id)->where('status', 'open')->update(['status' => $keep ? 'kept' : 'removed']);
        $this->audit->log('barbearia.moderation', null, ['type' => $type, 'id' => $id, 'decision' => $decision], $by);
    }

    // ------------------------------------------------------------------ leitura

    /** Feed: recentes, das barbearias que sigo, de uma barbearia ou de um estilo. Paginação por cursor (id). */
    public function feed(?User $viewer, array $f): array
    {
        $q = Post::with(['user:id,name,avatar_url', 'shop:id,name,slug', 'member:id,display_name'])->where('status', 'published');
        if (($f['tab'] ?? '') === 'seguindo' && $viewer) {
            $q->whereIn('shop_id', DB::table('bb_follows')->where('user_id', $viewer->id)->pluck('shop_id'));
        }
        if (! empty($f['shop_id'])) {
            $q->where('shop_id', (int) $f['shop_id']);
        }
        if (! empty($f['tag']) && in_array($f['tag'], BbCatalog::STYLE_TAGS, true)) {
            $q->whereJsonContains('tags', $f['tag']);
        }
        if (! empty($f['user_id'])) {
            $q->where('user_id', (int) $f['user_id']);
        }
        if (! empty($f['before'])) {
            $q->where('id', '<', (int) $f['before']);
        }
        $rows = $q->orderByDesc('id')->limit(19)->get();
        $more = $rows->count() > 18;
        $rows = $rows->take(18);
        $liked = $viewer ? DB::table('bb_post_likes')->where('user_id', $viewer->id)->whereIn('post_id', $rows->pluck('id'))->pluck('post_id')->flip() : collect();

        return ['data' => $rows->map(fn (Post $p) => self::postView($p, $viewer, isset($liked[$p->id])))->values(),
            'next' => $more ? $rows->last()?->id : null];
    }

    public static function postView(Post $p, ?User $viewer, bool $liked): array
    {
        return ['id' => $p->id, 'image' => BbMedia::url($p->path, $p->widths, 1080), 'thumb' => BbMedia::url($p->path, $p->widths, 480),
            'width' => $p->width, 'height' => $p->height, 'placeholder' => $p->placeholder, 'caption' => $p->caption, 'tags' => $p->tags ?? [],
            'verified' => $p->verified, 'likes' => $p->likes_count, 'comments' => $p->comments_count, 'liked' => $liked,
            'mine' => $viewer?->id === $p->user_id, 'at' => $p->created_at->toIso8601String(),
            'author' => ['id' => $p->user_id, 'name' => $p->user?->name ? explode(' ', $p->user->name)[0] : 'Alguém', 'avatar_url' => $p->user?->avatar_url],
            'shop' => $p->shop ? ['id' => $p->shop->id, 'name' => $p->shop->name, 'slug' => $p->shop->slug] : null,
            'barber' => $p->member?->display_name];
    }

    public function comments(int $postId): array
    {
        Post::where('status', 'published')->findOrFail($postId);

        return PostComment::with('user:id,name,avatar_url')->where('post_id', $postId)->where('hidden', false)->orderBy('id')->limit(200)->get()
            ->map(fn (PostComment $c) => ['id' => $c->id, 'body' => $c->body, 'at' => $c->created_at->toIso8601String(), 'user_id' => $c->user_id,
                'author' => ['name' => $c->user?->name ? explode(' ', $c->user->name)[0] : 'Alguém', 'avatar_url' => $c->user?->avatar_url]])->all();
    }
}
