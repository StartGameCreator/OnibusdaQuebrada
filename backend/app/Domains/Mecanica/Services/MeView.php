<?php

namespace App\Domains\Mecanica\Services;

use App\Domains\Botecos\Engine\Hours;
use App\Domains\Botecos\Services\BtMedia;
use App\Domains\Identity\Models\User;
use App\Domains\Learning\Services\CourseVideo;
use App\Domains\Mecanica\Models\Booking;
use App\Domains\Mecanica\Models\Photo;
use App\Domains\Mecanica\Models\Review;
use App\Domains\Mecanica\Models\Service;
use App\Domains\Mecanica\Models\Video;
use App\Domains\Mecanica\Models\Workshop;
use App\Domains\Mecanica\Support\MeCatalog;
use Illuminate\Support\Carbon;

/** Formatos da API. O público nunca recebe dado do responsável, número de WhatsApp, cliente ou situação interna. */
final class MeView
{
    public const CARD_WITH = ['municipality:id,name,uf,slug', 'categories:id,slug,name,icon', 'mainCategory:id,slug,name,icon', 'photos'];

    public static function site(string $path = ''): string
    {
        return rtrim((string) config('onibus.mecanicos_frontend_url'), '/').$path;
    }

    public static function trackPath(Booking $b): string
    {
        return '/agendamento/'.BookingService::token($b->code);
    }

    public static function address(Workshop $w): string
    {
        $street = implode(', ', array_filter([$w->address, $w->address_number, $w->complement]));

        return implode(' - ', array_filter([$street, $w->neighborhood, $w->municipality ? "{$w->municipality->name}/{$w->municipality->uf}" : null]));
    }

    public static function openStatus(Workshop $w): ?array
    {
        if (collect($w->hours ?? [])->flatten()->isEmpty()) {
            return null;
        }
        $n = Carbon::now($w->timezone);

        return Hours::status($w->hours, strtolower($n->format('D')), $n->hour * 60 + $n->minute);
    }

    /** Centésimos → 4.6; sem avaliação, null. */
    private static function stars(?int $x): ?float
    {
        return $x === null ? null : round($x / 100, 1);
    }

    public static function card(Workshop $w, ?float $km = null): array
    {
        $cover = $w->photos->firstWhere('hidden', false);
        $cat = fn ($c) => $c ? ['slug' => $c->slug, 'name' => $c->name, 'icon' => $c->icon] : null;

        return ['id' => $w->id, 'slug' => $w->slug, 'name' => $w->name, 'category' => $cat($w->mainCategory), 'categories' => $w->categories->map($cat)->values(), 'neighborhood' => $w->neighborhood, 'city' => $w->municipality?->name,
            'uf' => $w->municipality?->uf, 'city_slug' => $w->municipality?->slug, 'address' => implode(', ', array_filter([$w->address, $w->address_number])), 'logo' => BtMedia::url($w->logo_path), 'cover' => $cover ? BtMedia::sized($cover->path, $cover->widths, 480) : null,
            'open' => self::openStatus($w), 'rating' => self::stars($w->rating_avg), 'reviews' => $w->rating_count, 'verified' => $w->google_state === 'verified', 'has_whatsapp' => (bool) $w->whatsapp, 'has_google' => (bool) $w->google_place_id,
            'booking' => $w->booking_enabled, 'lat' => $w->lat, 'lng' => $w->lng, 'km' => $km === null ? null : round($km, 1), 'sponsored' => $w->isFeatured()];
    }

    public static function photo(Photo $x): array
    {
        return ['id' => $x->id, 'kind' => $x->kind, 'caption' => $x->caption, 'placeholder' => $x->placeholder, 'is_main' => $x->is_main, 'hidden' => $x->hidden, 'url' => BtMedia::sized($x->path, $x->widths, 1080), 'thumb' => BtMedia::sized($x->path, $x->widths, 480)];
    }

    /** O endereço do iframe é sempre montado aqui (youtube-nocookie); nada enviado pelo usuário vira HTML. */
    public static function video(Video $v): array
    {
        $y = CourseVideo::toArray($v->vertical ? 'youtube_short' : 'youtube', $v->youtube_id);

        return $v->only('id', 'title', 'description', 'kind', 'is_main', 'hidden', 'vertical') + ['kind_label' => MeCatalog::VIDEO_KINDS[$v->kind] ?? $v->kind, 'embed_url' => $y['embed_url'], 'watch_url' => $y['watch_url'], 'thumbnail_url' => $y['thumbnail_url']];
    }

    public static function service(Service $s): array
    {
        return $s->only('id', 'name', 'description', 'price_from_cents', 'needs_assessment', 'estimated_time', 'bookable', 'duration_min', 'active', 'hidden', 'category_id') + ['category' => $s->category?->name, 'photo' => BtMedia::url($s->photo_path), 'needs' => (object) ($s->needs ?? [])];
    }

    /** Primeiro nome e inicial: quem avalia não tem o nome completo exposto. */
    private static function shortName(?User $u): string
    {
        $p = preg_split('/\s+/', trim((string) $u?->name)) ?: [];

        return $u && $p[0] !== '' ? $p[0].(count($p) > 1 ? ' '.mb_substr(end($p), 0, 1).'.' : '') : 'Cliente';
    }

    public static function review(Review $r, ?int $viewer = null): array
    {
        return ['id' => $r->id, 'author' => self::shortName($r->user), 'score' => self::stars($r->score), 'scores' => ['service' => $r->service_score, 'quality' => $r->quality_score, 'deadline' => $r->deadline_score, 'organization' => $r->organization_score, 'value' => $r->value_score],
            'comment' => $r->comment, 'verified_service' => $r->booking_id !== null, 'reply' => $r->reply, 'replied_at' => $r->replied_at?->toIso8601String(), 'created_at' => $r->created_at?->toIso8601String(), 'mine' => $viewer !== null && $r->user_id === $viewer];
    }

    /** Página pública. */
    public static function full(Workshop $w, bool $bookable): array
    {
        return ['booking' => $bookable, 'photos' => $w->photos->where('hidden', false)->map(fn ($x) => self::photo($x))->values(), 'videos' => $w->videos->where('hidden', false)->map(fn ($x) => self::video($x))->values(),
            'services' => $w->services->where('active', true)->where('hidden', false)->map(fn ($s) => self::service($s))->values()] + self::card($w) + ['about' => $w->about, 'full_address' => self::address($w), 'zip' => $w->zip, 'phone' => $w->phone, 'hours' => $w->hours,
                'website' => $w->website, 'instagram' => $w->instagram, 'facebook' => $w->facebook, 'youtube' => $w->youtube, 'google_state' => $w->google_state, 'google_verified_by' => $w->google_verified_by, 'url' => self::site("/oficina/{$w->slug}")];
    }

    /** Painel: tudo o que a oficina preencheu, conforme o acesso da pessoa. */
    public static function manage(Workshop $w, array $missing, array $perms): array
    {
        $base = self::card($w) + ['perms' => $perms, 'status' => $w->status, 'status_label' => MeCatalog::STATUS[$w->status], 'review_note' => $w->review_note, 'paused' => $w->paused, 'timezone' => $w->timezone, 'url' => self::site("/oficina/{$w->slug}"),
            'services' => $w->services->map(fn ($s) => self::service($s))->values(), 'resources' => $w->resources->map->only('id', 'kind', 'name', 'active')->values()];
        if (! in_array('profile', $perms, true)) {
            return $base;
        }

        return $base + ['missing' => $missing, 'category_ids' => $w->categories->pluck('id'), 'main_category_id' => $w->main_category_id, 'legal_name' => $w->legal_name, 'responsible_name' => $w->responsible_name, 'document' => $w->document, 'email' => $w->email, 'phone' => $w->phone,
            'whatsapp' => $w->whatsapp, 'whatsapp_message' => $w->whatsapp_message, 'about' => $w->about, 'street' => $w->address, 'address_number' => $w->address_number, 'complement' => $w->complement, 'zip' => $w->zip, 'municipality_id' => $w->municipality_id,
            'website' => $w->website, 'instagram' => $w->instagram, 'facebook' => $w->facebook, 'youtube' => $w->youtube, 'hours' => $w->hours, 'google_url' => $w->google_url, 'google_state' => $w->google_state, 'google_state_label' => MeCatalog::GOOGLE_STATES[$w->google_state],
            'booking_enabled' => $w->booking_enabled, 'rules' => $w->rules(), 'photos' => $w->photos->map(fn ($x) => self::photo($x))->values(), 'videos' => $w->videos->map(fn ($x) => self::video($x))->values(),
            'featured_until' => $w->isFeatured() ? $w->featured_until->toIso8601String() : null];
    }

    // ------------------------------------------------------------------ agendamento

    private static function bookingBase(Booking $b, string $tz): array
    {
        $s = $b->starts_at->copy()->tz($tz);
        $e = $b->ends_at->copy()->tz($tz);

        return ['id' => $b->id, 'code' => $b->code, 'status' => $b->status, 'status_label' => MeCatalog::BOOKING_STATUS[$b->status], 'service' => $b->service_name, 'service_id' => $b->service_id, 'date' => $s->format('Y-m-d'), 'time' => $s->format('H:i'), 'ends' => $e->format('H:i'),
            'reason' => $b->reason, 'closed_by' => $b->closed_by, 'vehicle' => $b->vehicle(), 'created_at' => $b->created_at?->toIso8601String()];
    }

    /** Para o cliente, pelo link pessoal ou pela conta. */
    public static function customerBooking(Booking $b): array
    {
        $w = $b->workshop;
        $open = in_array($b->status, ['pending', 'confirmed'], true);
        $limit = $w->rules()['cancel_hours'];

        return self::bookingBase($b, $w->timezone) + ['token' => BookingService::token($b->code), 'workshop' => ['name' => $w->name, 'slug' => $w->slug, 'live' => $w->isLive(), 'address' => self::address($w), 'phone' => $w->phone, 'has_whatsapp' => (bool) $w->whatsapp],
            'can_change' => $open && ($b->status === 'pending' || $b->starts_at->gte(now()->addHours($limit))), 'cancel_hours' => $limit, 'linked' => $b->customer_user_id !== null, 'anonymized' => $b->anonymized_at !== null,
            'history' => $b->events->map(fn ($e) => ['action' => $e->action, 'actor' => $e->actor, 'at' => $e->created_at->toIso8601String()])->values()];
    }

    /** Para a oficina: inclui contato, veículo e a situação do Google Agenda. */
    public static function workshopBooking(Booking $b, Workshop $w, bool $full = false): array
    {
        $out = self::bookingBase($b, $w->timezone) + ['customer' => $b->customer_name ?? 'Dados apagados', 'phone' => $b->customer_phone, 'source' => $b->source, 'sync_status' => $b->sync_status, 'sync_note' => $b->sync_note,
            'external_at' => $b->external_starts_at?->copy()->tz($w->timezone)->format('Y-m-d H:i'), 'resources' => $b->resources->pluck('name')->all()];

        return $full ? $out + ['whatsapp' => $b->customer_whatsapp, 'email' => $b->customer_email, 'plate' => $b->vehicle_plate, 'km' => $b->vehicle_km, 'problem' => $b->problem, 'notes' => $b->notes,
            'history' => $b->events->map(fn ($e) => ['action' => $e->action, 'actor' => $e->actor, 'note' => $e->note, 'by' => $e->actor === 'workshop' ? self::shortName($e->user) : null, 'at' => $e->created_at->toIso8601String()])->values()] : $out;
    }
}
