<?php

namespace App\Domains\Barbearia\Services;

use App\Domains\Barbearia\Engine\Slots;
use App\Domains\Barbearia\Models\Member;
use App\Domains\Barbearia\Models\QueueEntry;
use App\Domains\Barbearia\Models\Review;
use App\Domains\Barbearia\Models\Service;
use App\Domains\Barbearia\Models\Shop;
use App\Domains\Barbearia\Models\StoreProduct;
use App\Domains\Barbearia\Support\BbCatalog;
use Illuminate\Support\Carbon;

/** Formatos públicos (só o que a vitrine mostra: nada de dados internos, comissão ou caixa). */
final class ShopView
{
    public static function card(Shop $s, ?float $km = null): array
    {
        $tz = (string) config('onibus.barbearia.timezone', 'America/Sao_Paulo');

        return ['id' => $s->id, 'slug' => $s->slug, 'name' => $s->name, 'neighborhood' => $s->neighborhood,
            'city' => $s->municipality?->name, 'uf' => $s->municipality?->uf, 'logo' => BbMedia::single($s->logo_path), 'cover' => BbMedia::single($s->cover_path),
            'rating_avg' => $s->rating_avg, 'rating_count' => $s->rating_count, 'open_now' => self::openNow($s, $tz), 'km' => $km,
            'queue_open' => (bool) ($s->queue_enabled && $s->queue_open),
            'from_cents' => $s->relationLoaded('services') ? $s->services->where('active', true)->min('price_cents') : null];
    }

    public static function openNow(Shop $s, string $tz): bool
    {
        $now = Carbon::now($tz);
        $min = $now->hour * 60 + $now->minute;
        foreach (Slots::day((array) $s->hours, strtolower($now->format('D'))) as [$a, $b]) {
            if ($min >= $a && $min < $b) {
                return true;
            }
        }

        return false;
    }

    public static function full(Shop $s, bool $payOnline): array
    {
        $tz = (string) config('onibus.barbearia.timezone', 'America/Sao_Paulo');
        $team = Member::where('shop_id', $s->id)->where('status', 'active')->orderBy('position')->get();
        $services = Service::where('shop_id', $s->id)->where('active', true)->orderBy('position')->orderBy('id')->get();
        $rules = $s->bookingRules();
        $waiting = $s->queue_enabled && $s->queue_open
            ? QueueEntry::where('shop_id', $s->id)->where('day', Carbon::now($tz)->format('Y-m-d'))->where('status', 'waiting')->count() : null;
        $reviews = Review::with('user:id,name,avatar_url')->where('shop_id', $s->id)->where('hidden', false)->orderByDesc('id')->limit(10)->get();
        $dist = Review::where('shop_id', $s->id)->where('hidden', false)->selectRaw('rating, count(*) as n')->groupBy('rating')->pluck('n', 'rating');

        return self::card($s) + [
            'about' => $s->about, 'address' => $s->address, 'lat' => $s->lat, 'lng' => $s->lng, 'whatsapp' => $s->whatsapp, 'instagram' => $s->instagram,
            'google_maps_url' => $s->google_maps_url, 'status' => $s->status, 'hours' => $s->hours,
            'photos' => $s->photos->map(fn ($p) => ['id' => $p->id, 'url' => BbMedia::url($p->path, $p->widths, 1080), 'thumb' => BbMedia::url($p->path, $p->widths, 480),
                'placeholder' => $p->placeholder])->values(),
            'team' => $team->map(fn (Member $m) => ['id' => $m->id, 'name' => $m->display_name, 'bio' => $m->bio, 'photo' => BbMedia::single($m->photo_path),
                'role' => $m->role, 'takes_bookings' => $m->takes_bookings])->values(),
            'services' => $services->map(fn (Service $x) => ['id' => $x->id, 'name' => $x->name, 'description' => $x->description, 'category' => $x->category,
                'category_label' => BbCatalog::SERVICE_CATEGORIES[$x->category] ?? $x->category, 'duration_min' => $x->duration_min,
                'price_cents' => $x->price_cents, 'price_from' => $x->price_from])->values(),
            'booking' => ['max_days' => $rules['max_days'], 'cancel_window_hours' => $rules['cancel_window_hours'],
                'deposit' => $payOnline && $rules['deposit_mode'] !== 'none' ? ['mode' => $rules['deposit_mode'], 'bp' => $rules['deposit_bp'], 'timeout_min' => $rules['pay_timeout_min']] : null],
            'queue' => ['enabled' => (bool) $s->queue_enabled, 'open' => (bool) $s->queue_open, 'waiting' => $waiting],
            'reviews' => $reviews->map(fn (Review $r) => self::review($r))->values(),
            'rating_dist' => collect([5, 4, 3, 2, 1])->mapWithKeys(fn ($k) => [$k => (int) ($dist[$k] ?? 0)]),
        ];
    }

    public static function review(Review $r): array
    {
        return ['id' => $r->id, 'rating' => $r->rating, 'comment' => $r->comment, 'reply' => $r->reply, 'at' => $r->created_at->toIso8601String(),
            'author' => ['name' => $r->user?->name ? explode(' ', $r->user->name)[0] : 'Cliente', 'avatar_url' => $r->user?->avatar_url]];
    }

    public static function product(StoreProduct $p): array
    {
        return ['id' => $p->id, 'name' => $p->name, 'summary' => $p->summary, 'brand' => $p->brand, 'url' => $p->url, 'image' => $p->image_url,
            'price_cents' => $p->price_cents, 'promo_cents' => $p->promo_cents, 'in_stock' => $p->in_stock, 'featured' => $p->featured,
            'category_ids' => $p->category_ids ?? []];
    }
}
