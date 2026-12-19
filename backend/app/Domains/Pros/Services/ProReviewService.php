<?php

namespace App\Domains\Pros\Services;

use App\Domains\Identity\Models\User;
use App\Domains\Pros\Models\ProOrder;
use App\Domains\Pros\Models\ProProfile;
use App\Domains\Pros\Models\ProReview;
use App\Domains\Pros\Support\ProCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Str;

/** Avaliação só de quem contratou e confirmou o serviço concluído (uma por contratação). */
class ProReviewService
{
    public function __construct(private readonly ProNotifier $notify) {}

    public function create(User $u, ProOrder $o, array $d): ProReview
    {
        if ($o->client_id !== $u->id) {
            throw new TrackingException('not_found', 'Contratação não encontrada.', 404);
        }
        if ($o->status !== 'done') {
            throw new TrackingException('not_done', 'Confirme que o serviço foi concluído antes de avaliar.', 422);
        }
        if (ProReview::where('pro_order_id', $o->id)->exists()) {
            throw new TrackingException('already_reviewed', 'Você já avaliou esta contratação.', 422);
        }
        $comment = isset($d['comment']) ? trim(strip_tags($d['comment'])) : null;
        if ($comment && ProCatalog::hasLink($comment)) {
            throw new TrackingException('link_in_text', 'Tire o link da avaliação.', 422);
        }
        $criteria = collect($d['criteria'] ?? [])->only(array_keys(ProCatalog::CRITERIA))->map(fn ($v) => max(1, min(5, (int) $v)))->all();
        $r = ProReview::create(['pro_order_id' => $o->id, 'pro_profile_id' => $o->pro_profile_id, 'client_id' => $u->id, 'rating' => $d['rating'], 'criteria' => $criteria ?: null,
            'comment' => $comment ? Str::limit($comment, 2000, '') : null, 'would_hire_again' => (bool) ($d['would_hire_again'] ?? true)]);
        $this->recompute($o->profile);
        $this->notify->send('review', ['review_id' => $r->id, 'rating' => $r->rating], [$o->profile->user_id]);

        return $r;
    }

    public function reply(ProProfile $p, ProReview $r, string $text): ProReview
    {
        if ($r->pro_profile_id !== $p->id) {
            throw new TrackingException('not_found', 'Avaliação não encontrada.', 404);
        }
        $text = trim(strip_tags($text));
        if (ProCatalog::hasLink($text)) {
            throw new TrackingException('link_in_text', 'Tire o link da resposta.', 422);
        }
        $r->update(['reply' => Str::limit($text, 1000, ''), 'replied_at' => now()]);

        return $r;
    }

    public function recompute(ProProfile $p): void
    {
        $q = ProReview::where('pro_profile_id', $p->id)->where('status', 'visible');
        $p->update(['rating_avg' => round((float) $q->avg('rating'), 2), 'rating_count' => $q->count()]);
    }

    /** Resumo para o perfil: média por critério e distribuição de estrelas. */
    public function summary(ProProfile $p): array
    {
        $rows = ProReview::where('pro_profile_id', $p->id)->where('status', 'visible')->get(['rating', 'criteria', 'would_hire_again']);
        $crit = [];
        foreach (ProCatalog::CRITERIA as $k => $label) {
            $vals = $rows->pluck("criteria.{$k}")->filter();
            if ($vals->isNotEmpty()) {
                $crit[] = ['key' => $k, 'label' => $label, 'avg' => round($vals->avg(), 1)];
            }
        }

        return ['avg' => round((float) $rows->avg('rating'), 1), 'count' => $rows->count(), 'criteria' => $crit,
            'stars' => collect([5, 4, 3, 2, 1])->map(fn ($s) => ['stars' => $s, 'count' => $rows->where('rating', $s)->count()])->all(),
            'would_hire_again' => $rows->count() ? (int) round($rows->where('would_hire_again', true)->count() / $rows->count() * 100) : null];
    }
}
