<?php

namespace App\Domains\RealEstate\Services;

use App\Domains\Messenger\Events\MessengerEvent;
use App\Domains\RealEstate\Models\Property;
use App\Domains\RealEstate\Models\PropertyLead;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/** Contatos de interessados (formulário e clique no WhatsApp) e contagem de visualizações. */
class LeadService
{
    public function create(Property $p, array $d, ?int $userId, string $ip): PropertyLead
    {
        if ($p->status !== 'published') {
            throw new TrackingException('unavailable', 'Este anúncio não está mais disponível.', 410);
        }
        $key = 'imoveis-lead:'.sha1($ip.'|'.($userId ?? ''));
        if (RateLimiter::tooManyAttempts($key, (int) config('onibus.realestate.leads_per_hour'))) {
            throw new TrackingException('slow_down', 'Muitos contatos em pouco tempo. Tente de novo mais tarde.', 429);
        }
        RateLimiter::hit($key, 3600);
        $lead = PropertyLead::create([
            'property_id' => $p->id,
            'user_id' => $userId,
            'name' => Str::limit(strip_tags($d['name']), 80, ''),
            'email' => $d['email'] ?? null,
            'phone' => isset($d['phone']) ? preg_replace('/\D+/', '', $d['phone']) : null,
            'message' => Str::limit(strip_tags($d['message']), 2000, ''),
            'channel' => 'form',
        ]);
        $p->increment('leads_count');
        rescue(fn () => event(new MessengerEvent('imoveis.lead', ['property_id' => $p->id, 'title' => $p->title], [$p->user_id])), report: false);

        return $lead;
    }

    /** Link do WhatsApp com mensagem pronta (registra o clique como contato). */
    public function whatsapp(Property $p, ?int $userId): ?string
    {
        $a = $p->advertiser;
        if ($p->status !== 'published' || ! $a?->whatsapp || ! $a->phone) {
            return null;
        }
        PropertyLead::create(['property_id' => $p->id, 'user_id' => $userId, 'name' => 'Clique no WhatsApp', 'message' => '—', 'channel' => 'whatsapp']);
        $p->increment('leads_count');
        $phone = strlen($a->phone) <= 11 ? '55'.$a->phone : $a->phone;
        $url = rtrim((string) config('onibus.realestate_frontend_url'), '/')."/imovel/{$p->slug}-{$p->id}";
        $text = "Olá! Vi o anúncio \"{$p->title}\" no Imóveis da Quebrada e tenho interesse: {$url}";

        return 'https://wa.me/'.$phone.'?text='.rawurlencode($text);
    }

    /** Uma visualização por pessoa/IP por anúncio a cada 6 h. */
    public function view(Property $p, string $ip, ?int $userId): void
    {
        if (Cache::add('imoveis-view:'.$p->id.':'.sha1($ip.'|'.($userId ?? '')), 1, 6 * 3600)) {
            Property::whereKey($p->id)->increment('views');
        }
    }
}
