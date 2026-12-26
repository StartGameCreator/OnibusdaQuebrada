<?php

namespace App\Domains\Delivery\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Botecos\Services\BtMedia;
use App\Domains\Delivery\Engine\DlError;
use App\Domains\Delivery\Engine\Rating;
use App\Domains\Delivery\Models\Member;
use App\Domains\Delivery\Models\Order;
use App\Domains\Delivery\Models\Product;
use App\Domains\Delivery\Models\Report;
use App\Domains\Delivery\Models\Review;
use App\Domains\Delivery\Models\Store;
use App\Domains\Delivery\Support\DlCatalog;
use App\Domains\Delivery\Support\DlSettings;
use App\Domains\Identity\Models\User;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\DB;

/** Avaliação só de pedido entregue, uma por pedido, com resposta da loja, denúncia e moderação. */
class ReviewService
{
    /** Denúncias de pessoas diferentes que escondem a avaliação até a equipe olhar. */
    private const HIDE_AFTER = 3;

    public function __construct(private readonly AuditLogger $audit, private readonly DlNotifier $notifier) {}

    public function save(User $u, Order $o, array $scores, ?string $comment, ?array $courier): Review
    {
        if ($o->status !== 'delivered' || ! $o->delivered_at || $o->delivered_at->lt(now()->subDays(DlSettings::int('review_days')))) {
            throw new TrackingException('not_reviewable', 'Só dá para avaliar pedido entregue, dentro do prazo.', 409);
        }
        if (Member::where('store_id', $o->store_id)->where('user_id', $u->id)->exists()) {
            throw new TrackingException('own_store', 'Quem trabalha na loja não avalia a própria loja.', 403);
        }
        if (Review::where('order_id', $o->id)->exists()) {
            throw new TrackingException('already_reviewed', 'Este pedido já foi avaliado.', 409);
        }
        $comment = DlCatalog::clean($comment, 1000);
        if ($comment && DlCatalog::hasContact($comment)) {
            throw new TrackingException('contact_in_comment', 'Tire links, telefones e perfis do comentário.', 422);
        }
        $courierId = $o->delivery?->courier_id;
        try {
            $score = Rating::score(Rating::STORE, $scores);
            $courierScore = $courierId && $courier ? Rating::score(Rating::COURIER, $courier) : null;
        } catch (DlError $e) {
            throw new TrackingException($e->key, $e->getMessage(), 422);
        }
        $r = Review::create(['order_id' => $o->id, 'store_id' => $o->store_id, 'courier_id' => $courierScore ? $courierId : null, 'user_id' => $u->id, 'scores' => array_intersect_key($scores, Rating::STORE), 'score' => $score, 'comment' => $comment,
            'courier_scores' => $courierScore ? array_intersect_key($courier, Rating::COURIER) : null, 'courier_score' => $courierScore, 'status' => 'visible']);
        $this->recompute($r);
        $this->notifier->send(DlAccess::userIds($o->store_id, ['reviews']), 'store', 'review', 'Nova avaliação', 'Um cliente avaliou o pedido '.$o->code.'.', "/painel/{$o->store_id}?aba=avaliacoes", $o);

        return $r;
    }

    public function reply(Store $s, int $id, ?string $text, int $by): Review
    {
        $r = Review::where('store_id', $s->id)->where('status', 'visible')->findOrFail($id);
        $text = DlCatalog::clean($text, 1000);
        $r->update(['reply' => $text, 'replied_at' => $text ? now() : null]);
        $this->audit->log('delivery.review_replied', $r, [], $by);

        return $r;
    }

    private function recompute(Review $r): void
    {
        $avg = fn (string $col, string $score, int $id) => Review::where($col, $id)->where('status', 'visible')->whereNotNull($score)->selectRaw("AVG({$score}) AS a, COUNT(*) AS n")->toBase()->first();
        $x = $avg('store_id', 'score', $r->store_id);
        DB::table('dl_stores')->where('id', $r->store_id)->update(['rating_avg' => $x->n ? (int) round((float) $x->a) : null, 'rating_count' => (int) $x->n]);
        if ($r->courier_id) {
            $x = $avg('courier_id', 'courier_score', $r->courier_id);
            DB::table('dl_couriers')->where('id', $r->courier_id)->update(['rating_avg' => $x->n ? (int) round((float) $x->a) : null, 'rating_count' => (int) $x->n]);
        }
    }

    /** LGPD: tira as avaliações da pessoa e refaz as médias. */
    public function forget(User $u): void
    {
        foreach (Review::where('user_id', $u->id)->get() as $r) {
            $r->delete();
            $this->recompute($r);
        }
        Report::where('user_id', $u->id)->delete();
    }

    // ------------------------------------------------------------------ denúncias

    public function report(User $u, Store $s, string $target, int $id, string $reason, ?string $note): void
    {
        $snapshot = match ($target) {
            'store' => $s->id === $id ? "{$s->name}: {$s->about}" : null,
            'product' => ($p = Product::where('store_id', $s->id)->find($id)) ? "{$p->name}: {$p->description}" : null,
            'review' => ($r = Review::where('store_id', $s->id)->find($id)) ? ($r->comment ?? '(avaliação sem comentário)') : null,
        };
        if ($snapshot === null) {
            throw new TrackingException('not_found', 'Conteúdo não encontrado.', 404);
        }
        Report::firstOrCreate(['target' => $target, 'target_id' => $id, 'user_id' => $u->id], ['store_id' => $s->id, 'reason' => $reason, 'note' => DlCatalog::clean($note, 400), 'snapshot' => mb_substr($snapshot, 0, 1000), 'status' => 'open']);
        // Quem trabalha na loja denuncia, mas não conta para esconder sozinho a avaliação ruim
        $staff = Member::where('store_id', $s->id)->whereNotNull('user_id')->pluck('user_id');
        if ($target === 'review' && Report::where('target', 'review')->where('target_id', $id)->where('status', 'open')->whereNotIn('user_id', $staff)->count() >= self::HIDE_AFTER) {
            $this->visible('review', $id, false);
        }
    }

    public function visible(string $target, int $id, bool $on): void
    {
        if ($target === 'review' && ($r = Review::find($id))) {
            $r->update(['status' => $on ? 'visible' : 'hidden']);
            $this->recompute($r);
        } elseif ($target === 'product') {
            Product::whereKey($id)->update(['hidden' => ! $on]);
        }
    }

    /** Decisão da equipe: aceitar tira do ar; recusar devolve. Loja denunciada é tratada na tela de lojas. */
    public function decide(Report $r, bool $accept, int $by): void
    {
        DB::transaction(function () use ($r, $accept, $by) {
            $this->visible($r->target, $r->target_id, ! $accept);
            Report::where('target', $r->target)->where('target_id', $r->target_id)->where('status', 'open')->update(['status' => $accept ? 'accepted' : 'dismissed', 'decided_by' => $by, 'decided_at' => now()]);
        });
        $this->audit->log($accept ? 'delivery.report_accepted' : 'delivery.report_dismissed', $r, ['target' => $r->target, 'target_id' => $r->target_id], $by);
    }

    /** Foto trocada depois de denúncia volta a aparecer; usado só pela equipe para apagar de vez. */
    public function erasePhoto(Product $p): void
    {
        BtMedia::delete($p->photo_path);
        $p->update(['photo_path' => null]);
    }
}
