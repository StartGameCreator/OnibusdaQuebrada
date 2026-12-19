<?php

namespace App\Domains\Carangos\Services;

use App\Domains\Carangos\Models\CarLead;
use App\Domains\Carangos\Models\CarListing;
use App\Domains\Messenger\Events\MessengerEvent;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/** Contatos de interessados (formulário com proposta/troca/financiamento e clique no WhatsApp). */
class CarLeadService
{
    private function guard(CarListing $l, ?int $userId, string $ip): void
    {
        if ($l->status !== 'published') {
            throw new TrackingException('unavailable', 'Este anúncio não está mais disponível.', 410);
        }
        if ($userId && $userId === $l->user_id) {
            throw new TrackingException('own_listing', 'Este anúncio é seu.', 422);
        }
        $key = 'carangos-lead:'.sha1($ip.'|'.($userId ?? ''));
        if (RateLimiter::tooManyAttempts($key, (int) config('onibus.carangos.leads_per_hour'))) {
            throw new TrackingException('slow_down', 'Muitos contatos em pouco tempo. Tente de novo mais tarde.', 429);
        }
        RateLimiter::hit($key, 3600);
    }

    public function create(CarListing $l, array $d, ?int $userId, string $ip): CarLead
    {
        $this->guard($l, $userId, $ip);
        $lead = CarLead::create([
            'car_listing_id' => $l->id,
            'user_id' => $userId,
            'name' => Str::limit(strip_tags($d['name']), 80, ''),
            'email' => $d['email'] ?? null,
            'phone' => isset($d['phone']) ? preg_replace('/\D+/', '', $d['phone']) : null,
            'message' => Str::limit(strip_tags($d['message']), 2000, ''),
            'offer_cents' => $d['offer_cents'] ?? null,
            'trade_vehicle' => isset($d['trade_vehicle']) ? Str::limit(strip_tags($d['trade_vehicle']), 120, '') : null,
            'wants_financing' => (bool) ($d['wants_financing'] ?? false),
            'channel' => 'form',
        ]);
        $l->increment('leads_count');
        rescue(fn () => event(new MessengerEvent('carangos.lead', ['listing_id' => $l->id, 'title' => $l->title], [$l->user_id])), report: false);

        return $lead;
    }

    /** Link do WhatsApp com mensagem pronta (o telefone não aparece na página). */
    public function whatsapp(CarListing $l, ?int $userId, string $ip): ?string
    {
        $a = $l->advertiser;
        if (! $a?->whatsapp || ! $a->phone) {
            return null;
        }
        $this->guard($l, $userId, $ip);
        CarLead::create(['car_listing_id' => $l->id, 'user_id' => $userId, 'name' => 'Clique no WhatsApp', 'message' => '—', 'channel' => 'whatsapp']);
        $l->increment('leads_count');
        $phone = strlen($a->phone) <= 11 ? '55'.$a->phone : $a->phone;
        $url = rtrim((string) config('onibus.carangos_frontend_url'), '/')."/veiculo/{$l->slug}-{$l->id}";
        $text = "Olá! Vi o {$l->title} no Carangos da Quebrada e tenho interesse: {$url}";

        return 'https://wa.me/'.$phone.'?text='.rawurlencode($text);
    }

    /** Uma visualização por pessoa/IP por anúncio a cada 6 h. */
    public function view(CarListing $l, string $ip, ?int $userId): void
    {
        if (Cache::add('carangos-view:'.$l->id.':'.sha1($ip.'|'.($userId ?? '')), 1, 6 * 3600)) {
            CarListing::whereKey($l->id)->increment('views');
        }
    }
}
