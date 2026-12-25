<?php

namespace App\Domains\Events\Services;

use App\Domains\Events\Models\EvCoverage;
use App\Domains\Events\Models\EvEvent;
use App\Domains\Events\Models\EvPartner;
use App\Domains\Events\Support\EventCatalog;
use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Identity\Models\User;
use App\Domains\Learning\Services\CourseVideo;
use App\Domains\Pros\Support\ProCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Regras do Eventos da Quebrada (ADR-056).
 * - Equipe: Superadministrador e Editor do portal publicam direto; Repórter envia para revisão.
 * - Parceiros (fotógrafo/produtor) pedem cadastro; aprovados enviam coberturas e eventos para revisão.
 */
class EventsService
{
    public function __construct(private readonly EvMediaService $media) {}

    public function isEditor(User $u): bool
    {
        return $u->hasRole(RoleSlug::SuperAdmin, RoleSlug::NewsEditor);
    }

    public function isTeam(User $u): bool
    {
        return $u->hasRole(RoleSlug::SuperAdmin, RoleSlug::NewsEditor, RoleSlug::NewsReporter);
    }

    public function partnerOf(User $u): ?EvPartner
    {
        return EvPartner::where('user_id', $u->id)->first();
    }

    public function canCreate(User $u): bool
    {
        return $this->isTeam($u) || $u->hasRole(RoleSlug::BotecoCoordinator) || (bool) $this->partnerOf($u)?->approved();
    }

    /** Coordenador municipal do Botecos (ADR-101) divulga só a própria cidade, sempre com revisão da equipe. */
    private function ownCity(User $u, mixed $municipalityId): void
    {
        if ($this->isTeam($u) || $this->partnerOf($u)?->approved()) {
            return;
        }
        if (! $u->roles->where('slug', RoleSlug::BotecoCoordinator->value)->contains(fn ($r) => (int) $r->pivot->municipality_id === (int) $municipalityId)) {
            throw new TrackingException('other_city', 'Escolha um município da sua coordenação.', 403);
        }
    }

    public function owns(User $u, Model $m): bool
    {
        return $this->isEditor($u) || (int) $m->created_by === (int) $u->id;
    }

    private function slug(string $class, string $title, ?int $exceptId = null): string
    {
        $base = Str::slug(Str::limit($title, 110, '')) ?: 'evento';
        $slug = $base;
        for ($i = 2; $class::where('slug', $slug)->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    private function guard(?string $text, string $label): void
    {
        if ($text && ($t = ProCatalog::blockedTerm($text))) {
            throw new TrackingException('blocked_term', "{$label}: troque a palavra “{$t}”.", 422);
        }
    }

    // ── Parceiros ─────────────────────────────────────────────────────────

    public function apply(User $u, array $d): EvPartner
    {
        $p = $this->partnerOf($u);
        if ($p && in_array($p->status, ['approved', 'suspended'], true) && ($d['kind'] ?? $p->kind) !== $p->kind) {
            throw new TrackingException('kind_locked', 'Para mudar de fotógrafo para produtor (ou o contrário), fale com a equipe.', 422);
        }
        $this->guard($d['name'].' '.($d['bio'] ?? ''), 'Cadastro');
        $data = [
            'kind' => $d['kind'], 'name' => trim($d['name']), 'bio' => $d['bio'] ?? null, 'instagram' => EventCatalog::instagram($d['instagram'] ?? null),
            'municipality_id' => $d['municipality_id'] ?? null,
        ];
        if ($p) {
            // Rejeitado pode pedir de novo; aprovado continua aprovado ao editar
            $p->update($data + ($p->status === 'rejected' ? ['status' => 'pending', 'review_note' => null] : []));

            return $p->refresh();
        }

        return EvPartner::create($data + ['user_id' => $u->id, 'slug' => $this->slug(EvPartner::class, $d['name']), 'status' => 'pending']);
    }

    // ── Agenda ────────────────────────────────────────────────────────────

    public function saveEvent(User $u, array $d, ?EvEvent $e = null): EvEvent
    {
        if (! $this->canCreate($u)) {
            throw new TrackingException('not_partner', 'Só a equipe e parceiros aprovados divulgam eventos.', 403);
        }
        $this->ownCity($u, $d['municipality_id']);
        $ticket = null;
        if (! empty($d['ticket_url']) && ! ($ticket = EventCatalog::ticketUrl($d['ticket_url']))) {
            throw new TrackingException('ticket_host', 'Link de ingresso só de plataformas conhecidas (Sympla, Ingresse, Eventim, Shotgun, Blueticket, Bilheteria Digital…), com https.', 422);
        }
        $this->guard($d['title'].' '.($d['description'] ?? ''), 'Evento');
        $partner = $this->partnerOf($u);
        $data = [
            'title' => trim($d['title']), 'description' => $d['description'] ?? null, 'starts_at' => $d['starts_at'], 'ends_at' => $d['ends_at'] ?? null,
            'venue' => trim($d['venue']), 'address' => $d['address'] ?? null, 'municipality_id' => $d['municipality_id'], 'lat' => $d['lat'] ?? null, 'lng' => $d['lng'] ?? null,
            'price_text' => $d['price_text'] ?? null, 'ticket_url' => $ticket, 'genres' => array_values(array_intersect($d['genres'] ?? [], array_keys(EventCatalog::GENRES))),
            'age_rating' => $d['age_rating'] ?? null,
        ];
        if ($e) {
            // Editado por quem não é editor volta para revisão
            $e->update($data + ($this->isEditor($u) || $e->status === 'draft' ? [] : ['status' => 'pending']));

            return $e->refresh();
        }

        return EvEvent::create($data + [
            'slug' => $this->slug(EvEvent::class, $d['title'].' '.substr((string) $d['starts_at'], 0, 10)), 'created_by' => $u->id,
            'partner_id' => $partner?->approved() ? $partner->id : null, 'status' => $this->isEditor($u) ? 'published' : 'pending',
        ]);
    }

    // ── Coberturas ────────────────────────────────────────────────────────

    public function saveCoverage(User $u, array $d, ?EvCoverage $c = null): EvCoverage
    {
        if (! $this->canCreate($u)) {
            throw new TrackingException('not_partner', 'Só a equipe e parceiros aprovados publicam coberturas.', 403);
        }
        $this->ownCity($u, $d['municipality_id'] ?? null);
        $video = null;
        if (trim((string) ($d['video'] ?? '')) !== '' && ! ($video = CourseVideo::parse($d['video']))) {
            throw new TrackingException('invalid_video', 'Não reconheci o vídeo. Aceitamos YouTube, Instagram, TikTok, Facebook, Vimeo, Dailymotion e Google Drive (link completo ou código de incorporar).', 422);
        }
        $this->guard($d['title'].' '.($d['subtitle'] ?? '').' '.($d['body'] ?? ''), 'Cobertura');
        $partner = $this->partnerOf($u);
        $data = [
            'title' => trim($d['title']), 'subtitle' => $d['subtitle'] ?? null, 'body' => $d['body'] ?? null, 'event_id' => $d['event_id'] ?? null,
            'venue' => $d['venue'] ?? null, 'municipality_id' => $d['municipality_id'] ?? null, 'happened_on' => $d['happened_on'],
            'video_provider' => $video['provider'] ?? null, 'video_ref' => $video['ref'] ?? null,
            'photographer_credit' => $d['photographer_credit'] ?? ($partner?->approved() ? $partner->name : null),
            'comments_enabled' => (bool) ($d['comments_enabled'] ?? true),
        ];
        if ($this->isEditor($u) && array_key_exists('featured', $d)) {
            $data['featured'] = (bool) $d['featured'];
        }
        if ($c) {
            $c->update($data + ($this->isEditor($u) || $c->status === 'draft' ? [] : ['status' => 'pending']));

            return $c->refresh();
        }

        return EvCoverage::create($data + [
            'slug' => $this->slug(EvCoverage::class, $d['title']), 'created_by' => $u->id, 'status' => 'draft',
            'partner_id' => $partner?->approved() ? $partner->id : null,
        ]);
    }

    /** Enviar (parceiro/repórter → revisão) ou publicar (editor). */
    public function submitCoverage(User $u, EvCoverage $c): EvCoverage
    {
        if (! $c->photos_count && ! $c->video_provider && mb_strlen((string) $c->body) < 200) {
            throw new TrackingException('empty_coverage', 'Coloque fotos, um vídeo ou um texto antes de enviar.', 422);
        }
        $c->update($this->isEditor($u) ? ['status' => 'published', 'published_at' => $c->published_at ?? now(), 'reviewed_by' => $u->id] : ['status' => 'pending', 'review_note' => null]);

        return $c->refresh();
    }

    public function deleteCoverage(EvCoverage $c): void
    {
        $this->media->deleteAllOf('coverage', $c->id);
        $c->delete();
    }

    public function deleteEvent(EvEvent $e): void
    {
        $this->media->deleteAllOf('event', $e->id);
        $e->delete();
    }

    /** Decisão da equipe (coberturas, eventos e parceiros). */
    public function review(User $admin, Model $m, string $decision, ?string $note = null): Model
    {
        if ($m instanceof EvPartner) {
            $m->update(['status' => $decision === 'approve' ? 'approved' : ($decision === 'suspend' ? 'suspended' : 'rejected'), 'review_note' => $note, 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);
            if ($decision === 'approve') {
                // Coberturas e eventos já criados passam a levar o crédito do parceiro
                EvCoverage::where('created_by', $m->user_id)->whereNull('partner_id')->update(['partner_id' => $m->id]);
                EvEvent::where('created_by', $m->user_id)->whereNull('partner_id')->update(['partner_id' => $m->id]);
            }
        } elseif ($m instanceof EvCoverage) {
            $m->update($decision === 'approve'
                ? ['status' => 'published', 'published_at' => $m->published_at ?? now(), 'review_note' => $note, 'reviewed_by' => $admin->id]
                : ['status' => $decision === 'unpublish' ? 'draft' : 'rejected', 'review_note' => $note, 'reviewed_by' => $admin->id]);
        } elseif ($m instanceof EvEvent) {
            $m->update(['status' => match ($decision) {
                'approve' => 'published', 'cancel' => 'cancelled', 'unpublish' => 'draft', default => 'rejected'
            }, 'review_note' => $note]);
        }

        return $m->refresh();
    }
}
