<?php

namespace App\Domains\Mecanica\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Identity\Models\User;
use App\Domains\Mecanica\Engine\MeError;
use App\Domains\Mecanica\Engine\Reputation;
use App\Domains\Mecanica\Models\Booking;
use App\Domains\Mecanica\Models\Member;
use App\Domains\Mecanica\Models\Photo;
use App\Domains\Mecanica\Models\Report;
use App\Domains\Mecanica\Models\Review;
use App\Domains\Mecanica\Models\Video;
use App\Domains\Mecanica\Models\Workshop;
use App\Domains\Mecanica\Support\MeCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\DB;

/** Avaliações feitas dentro do Da Quebrada: uma por pessoa em cada oficina, com resposta, denúncia e moderação. */
class ReviewService
{
    /** Denúncias de pessoas diferentes que escondem a avaliação até a equipe olhar. */
    private const HIDE_AFTER = 3;

    public function __construct(private readonly AuditLogger $audit) {}

    public function save(User $u, Workshop $w, array $scores, ?string $comment): Review
    {
        if (Member::where('workshop_id', $w->id)->where('user_id', $u->id)->exists()) {
            throw new TrackingException('own_workshop', 'Quem trabalha na oficina não avalia a própria oficina.', 403);
        }
        $comment = MeCatalog::clean($comment, 1000);
        if ($comment && MeCatalog::hasContact($comment)) {
            throw new TrackingException('contact_in_comment', 'Tire links, telefones e perfis do comentário.', 422);
        }
        try {
            $score = Reputation::score($scores);
        } catch (MeError $e) {
            throw new TrackingException($e->key, $e->getMessage(), 422);
        }
        $old = Review::where('workshop_id', $w->id)->where('user_id', $u->id)->first();
        if (! $old && Review::where('user_id', $u->id)->where('created_at', '>', now()->subDay())->count() >= 5) {
            throw new TrackingException('too_many_reviews', 'Você já avaliou várias oficinas hoje. Tente de novo amanhã.', 429);
        }
        if ($old?->status === 'hidden') {
            throw new TrackingException('review_hidden', 'Sua avaliação desta oficina está em análise pela equipe.', 409);
        }
        // Serviço realizado: agendamento concluído pela oficina e ligado à conta de quem avalia
        $done = Booking::where('workshop_id', $w->id)->where('customer_user_id', $u->id)->where('status', 'done')->latest('done_at')->value('id');
        $r = Review::updateOrCreate(['workshop_id' => $w->id, 'user_id' => $u->id], ['booking_id' => $done, 'service_score' => $scores['service'], 'quality_score' => $scores['quality'], 'deadline_score' => $scores['deadline'],
            'organization_score' => $scores['organization'], 'value_score' => $scores['value'], 'score' => $score, 'comment' => $comment]);
        $this->recompute($w->id);

        return $r;
    }

    public function delete(User $u, Workshop $w): void
    {
        Review::where('workshop_id', $w->id)->where('user_id', $u->id)->delete();
        $this->recompute($w->id);
    }

    public function reply(Workshop $w, int $id, ?string $text, int $by): Review
    {
        $r = Review::where('workshop_id', $w->id)->where('status', 'visible')->findOrFail($id);
        $text = MeCatalog::clean($text, 1000);
        $r->update(['reply' => $text, 'replied_at' => $text ? now() : null]);
        $this->audit->log('mecanicos.review_replied', $r, [], $by);

        return $r;
    }

    public function recompute(int $workshopId): void
    {
        $scores = Review::where('workshop_id', $workshopId)->where('status', 'visible')->pluck('score')->map(fn ($x) => (int) $x)->all();
        DB::table('me_workshops')->where('id', $workshopId)->update(['rating_avg' => Reputation::average($scores), 'rating_count' => count($scores)]);
        WorkshopService::forgetCache();
    }

    // ------------------------------------------------------------------ denúncias

    public function report(User $u, Workshop $w, string $target, int $id, string $reason, ?string $note): void
    {
        $snapshot = match ($target) {
            'workshop' => $w->id === $id ? "{$w->name}: {$w->about}" : null,
            'review' => Review::where('workshop_id', $w->id)->find($id)?->comment ?? (Review::where('workshop_id', $w->id)->whereKey($id)->exists() ? '(avaliação sem comentário)' : null),
            'photo' => Photo::where('workshop_id', $w->id)->find($id)?->path,
            'video' => ($v = Video::where('workshop_id', $w->id)->find($id)) ? "{$v->title} ({$v->youtube_id})" : null,
        };
        if ($snapshot === null) {
            throw new TrackingException('not_found', 'Conteúdo não encontrado.', 404);
        }
        Report::firstOrCreate(['target' => $target, 'target_id' => $id, 'user_id' => $u->id], ['workshop_id' => $w->id, 'reason' => $reason, 'note' => MeCatalog::clean($note, 400), 'snapshot' => mb_substr($snapshot, 0, 1000), 'status' => 'open']);
        // Quem trabalha na oficina denuncia, mas não conta para esconder sozinho a avaliação ruim
        $staff = Member::where('workshop_id', $w->id)->whereNotNull('user_id')->pluck('user_id');
        if ($target === 'review' && Report::where('target', 'review')->where('target_id', $id)->where('status', 'open')->whereNotIn('user_id', $staff)->count() >= self::HIDE_AFTER) {
            $this->visible($w->id, 'review', $id, false);
        }
    }

    private function visible(int $workshopId, string $target, int $id, bool $on): void
    {
        if ($target === 'review') {
            Review::whereKey($id)->update(['status' => $on ? 'visible' : 'hidden']);
            $this->recompute($workshopId);
        } elseif ($target !== 'workshop') {
            ($target === 'photo' ? Photo::whereKey($id) : Video::whereKey($id))->update(['hidden' => ! $on]);
            WorkshopService::forgetCache();
        }
    }

    /** Decisão da equipe: aceitar tira do ar; recusar devolve. Vale para todas as denúncias abertas do mesmo conteúdo. */
    public function decide(Report $r, bool $accept, int $by): void
    {
        DB::transaction(function () use ($r, $accept, $by) {
            $this->visible($r->workshop_id, $r->target, $r->target_id, ! $accept);
            Report::where('target', $r->target)->where('target_id', $r->target_id)->where('status', 'open')->update(['status' => $accept ? 'accepted' : 'dismissed', 'decided_by' => $by, 'decided_at' => now()]);
        });
        $this->audit->log($accept ? 'mecanicos.report_accepted' : 'mecanicos.report_dismissed', $r, ['target' => $r->target, 'target_id' => $r->target_id], $by);
    }
}
