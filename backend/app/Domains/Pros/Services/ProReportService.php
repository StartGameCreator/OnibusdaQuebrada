<?php

namespace App\Domains\Pros\Services;

use App\Domains\Identity\Models\User;
use App\Domains\Pros\Models\ProMessage;
use App\Domains\Pros\Models\ProProfile;
use App\Domains\Pros\Models\ProQuote;
use App\Domains\Pros\Models\ProReport;
use App\Domains\Pros\Models\ProRequest;
use App\Domains\Pros\Models\ProReview;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/** Denúncia com cópia do conteúdo no momento (a moderação vê o que foi denunciado mesmo se apagarem). */
class ProReportService
{
    public function report(User $u, string $type, int $id, string $reason, ?string $details): ProReport
    {
        $key = "pros-report:{$u->id}";
        if (RateLimiter::tooManyAttempts($key, (int) config('onibus.pros.reports_per_hour'))) {
            throw new TrackingException('too_many', 'Muitas denúncias em pouco tempo.', 429);
        }
        $snap = match ($type) {
            'profile' => ($p = ProProfile::find($id)) ? ['name' => $p->name, 'headline' => $p->headline, 'bio' => $p->bio, 'slug' => $p->slug, 'user_id' => $p->user_id] : null,
            'request' => ($r = ProRequest::find($id)) ? ['title' => $r->title, 'description' => $r->description, 'user_id' => $r->user_id] : null,
            'quote' => ($q = ProQuote::with('profile')->find($id)) ? ['message' => $q->message, 'price_cents' => $q->price_cents, 'profile' => $q->profile?->name, 'user_id' => $q->profile?->user_id] : null,
            'review' => ($v = ProReview::find($id)) ? ['rating' => $v->rating, 'comment' => $v->comment, 'reply' => $v->reply, 'user_id' => $v->client_id] : null,
            'message' => ($m = ProMessage::with('thread.profile')->find($id)) && $m->thread->sideOf($u->id) ? ['body' => $m->body, 'user_id' => $m->sender_id, 'thread_id' => $m->pro_thread_id] : null,
            default => null,
        };
        if (! $snap) {
            throw new TrackingException('not_found', 'Conteúdo não encontrado.', 404);
        }
        RateLimiter::hit($key, 3600);

        return ProReport::create(['reporter_id' => $u->id, 'target_type' => $type, 'target_id' => $id, 'reason' => $reason, 'details' => $details ? Str::limit(strip_tags($details), 500, '') : null, 'snapshot' => $snap]);
    }
}
