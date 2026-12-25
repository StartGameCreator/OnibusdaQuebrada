<?php

namespace App\Domains\Gambiras\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Administration\Services\PrepublishModeration;
use App\Domains\Gambiras\Models\GambiraCategory;
use App\Domains\Gambiras\Models\GambiraListing;
use App\Domains\Gambiras\Models\GambiraProfile;
use App\Domains\Gambiras\Support\ListingRules;
use App\Domains\Geolocation\Support\Geo;
use App\Domains\Identity\Models\User;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Domains\Transit\Models\Terminal;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Anúncios do Gambiras. Publicação na hora, exceto quando há sinais de risco (golpe, valor
 * alto, conta nova com valor alto, link externo): aí vai para análise. Veículos, imóveis e
 * itens proibidos são recusados com explicação. Anúncio fica 30 dias e pode "subir" grátis
 * a cada 7 dias.
 */
class GambiraListingService
{
    public function __construct(private readonly AuditLogger $audit, private readonly PrepublishModeration $moderation) {}

    private function fail(string $code, string $msg, int $status = 422): never
    {
        throw new TrackingException($code, $msg, $status);
    }

    public function profile(User $u): ?GambiraProfile
    {
        return GambiraProfile::find($u->id);
    }

    public function requireProfile(User $u): GambiraProfile
    {
        $p = $this->profile($u);
        if (! $p) {
            $this->fail('profile_required', 'Complete seu perfil no Gambiras (maior de 18 anos) para continuar.', 409);
        }
        if ($p->banned_at) {
            $this->fail('banned', 'Sua conta no Gambiras foi suspensa pela moderação.', 403);
        }

        return $p;
    }

    public function saveProfile(User $u, array $d): GambiraProfile
    {
        $p = $this->profile($u);
        if (! $p && (empty($d['adult']) || empty($d['accept_terms']))) {
            $this->fail('adult_required', 'O Gambiras é para maiores de 18 anos e exige aceitar as regras.', 403);
        }
        $attrs = ['display_name' => Str::limit(strip_tags($d['display_name']), 60, ''), 'municipality_id' => $d['municipality_id'] ?? null];

        return $p ? tap($p)->update($attrs) : GambiraProfile::create([...$attrs, 'user_id' => $u->id, 'adult_confirmed_at' => now(), 'terms_accepted_at' => now()]);
    }

    public function create(User $u, array $d): GambiraListing
    {
        $profile = $this->requireProfile($u);
        $key = "gambira-new:{$u->id}";
        if (RateLimiter::tooManyAttempts($key, (int) config('onibus.gambiras.listings_per_day'))) {
            $this->fail('too_many', 'Você já criou muitos anúncios hoje. Tente amanhã.', 429);
        }
        if (GambiraListing::where('user_id', $u->id)->whereIn('status', ['active', 'review', 'paused'])->count() >= (int) config('onibus.gambiras.active_listings')) {
            $this->fail('too_many_active', 'Limite de anúncios ativos atingido. Encerre ou apague alguns.');
        }
        RateLimiter::hit($key, 86400);
        $l = new GambiraListing(['user_id' => $u->id, 'slug' => 'anuncio', 'status' => 'paused']);   // pausado até ter foto/ser publicado
        $l->fill($this->clean($d));
        $this->check($l, $profile);
        $l->slug = $l->makeSlug();
        $l->save();

        return $l;
    }

    public function update(User $u, GambiraListing $l, array $d): GambiraListing
    {
        $this->owns($u, $l);
        $profile = $this->requireProfile($u);
        if (in_array($l->status, ['sold', 'removed'], true)) {
            $this->fail('closed', 'Este anúncio foi encerrado.');
        }
        $l->fill($this->clean($d));
        $this->check($l, $profile);
        $l->slug = $l->makeSlug();
        if ($l->status === 'active' && ($reasons = $this->reviewReasons($l, $profile))) {
            $l->status = 'review';
            $l->review_reasons = $reasons;
        }
        $l->save();

        return $l;
    }

    /** Coloca no ar (ou em análise). Precisa de pelo menos uma foto, exceto serviços e doações. */
    public function publish(User $u, GambiraListing $l): GambiraListing
    {
        $this->owns($u, $l);
        $profile = $this->requireProfile($u);
        if (! in_array($l->status, ['paused', 'expired'], true)) {
            $this->fail('invalid_status', 'Este anúncio não pode ser publicado agora.');
        }
        $isService = (bool) $l->category?->services;
        if (! $isService && $l->photos()->where('status', 'ready')->count() === 0) {
            $this->fail('photos_required', 'Coloque pelo menos uma foto do produto.');
        }
        $reasons = $this->reviewReasons($l, $profile);
        $l->update([
            'status' => $reasons ? 'review' : 'active', 'review_reasons' => $reasons ?: null,
            'published_at' => $l->published_at ?? now(), 'bumped_at' => now(), 'expires_at' => now()->addDays((int) config('onibus.gambiras.listing_days')),
        ]);

        return $l;
    }

    public function pause(User $u, GambiraListing $l): GambiraListing
    {
        $this->owns($u, $l);
        if ($l->status !== 'active') {
            $this->fail('invalid_status', 'Só anúncios no ar podem ser pausados.');
        }
        $l->update(['status' => 'paused']);

        return $l;
    }

    /** "Subir anúncio": volta para o topo da busca, grátis a cada 7 dias. */
    public function bump(User $u, GambiraListing $l): GambiraListing
    {
        $this->owns($u, $l);
        $days = (int) config('onibus.gambiras.bump_every_days');
        if ($l->status !== 'active') {
            $this->fail('invalid_status', 'Só anúncios no ar podem subir.');
        }
        if ($l->bumped_at?->gt(now()->subDays($days))) {
            $this->fail('bump_wait', 'Você pode subir este anúncio de novo em '.$l->bumped_at->addDays($days)->format('d/m').'.');
        }
        $l->update(['bumped_at' => now(), 'expires_at' => now()->addDays((int) config('onibus.gambiras.listing_days'))]);

        return $l;
    }

    public function remove(User $u, GambiraListing $l): void
    {
        $this->owns($u, $l);
        $l->update(['status' => 'removed', 'removed_reason' => 'apagado pelo anunciante', 'featured_until' => null]);
    }

    public function expire(): int
    {
        return GambiraListing::where('status', 'active')->whereNotNull('expires_at')->where('expires_at', '<', now())->update(['status' => 'expired', 'featured_until' => null]);
    }

    // Moderação

    public function approve(User $mod, GambiraListing $l): GambiraListing
    {
        $l->update(['status' => 'active', 'review_reasons' => null]);
        $this->audit->log('gambiras.listing_approved', $l, [], $mod->id);

        return $l;
    }

    public function takeDown(User $mod, GambiraListing $l, string $reason): GambiraListing
    {
        $l->update(['status' => 'removed', 'removed_reason' => Str::limit($reason, 255, ''), 'featured_until' => null]);
        $this->audit->log('gambiras.listing_removed', $l, ['reason' => $reason], $mod->id);

        return $l;
    }

    /**
     * Pontos de encontro seguros: terminais de ônibus oficiais (validados) mais perto do anúncio.
     * Lugar movimentado, com câmeras e fácil de chegar de ônibus.
     */
    public function meetingPoints(GambiraListing $l): array
    {
        if ($l->lat === null) {
            return [];
        }

        return Terminal::query()->where('is_demo', false)->where('validation_status', 'validated')->get(['id', 'name', 'lat', 'lng', 'address'])
            ->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'address' => $t->address, 'lat' => (float) $t->lat, 'lng' => (float) $t->lng, 'distance_km' => round(Geo::distanceMeters($l->lat, $l->lng, (float) $t->lat, (float) $t->lng) / 1000, 1)])
            ->sortBy('distance_km')->filter(fn ($t) => $t['distance_km'] <= 15)->take(3)->values()->all();
    }

    private function owns(User $u, GambiraListing $l): void
    {
        if ($l->user_id !== $u->id) {
            $this->fail('not_found', 'Anúncio não encontrado.', 404);
        }
    }

    private function check(GambiraListing $l, GambiraProfile $p): void
    {
        $cat = GambiraCategory::find($l->gambira_category_id);
        if (! $cat || ! $cat->is_active) {
            $this->fail('invalid_category', 'Categoria inválida.');
        }
        if ($cat->services && $l->deal !== 'service') {
            $l->deal = 'service';
        }
        if (! $cat->services && $l->deal === 'service') {
            $this->fail('invalid_deal', 'Serviços vão na categoria "Serviços da quebrada".');
        }
        if (in_array($l->deal, ['sale', 'service'], true) && ! $l->price_cents && $l->deal === 'sale') {
            $this->fail('price_required', 'Informe o preço (ou escolha Gambira/Doação).');
        }
        if (in_array($l->deal, ['trade', 'donation'], true)) {
            $l->price_cents = null;
        }
        if ($l->deal === 'trade' && ! $l->trade_wishes) {
            $this->fail('trade_wishes_required', 'Conte o que você topa receber na gambira.');
        }
        if ($block = ListingRules::block($l->title, $l->description, $cat->slug, $l->deal)) {
            $this->fail($block['code'], $block['message']);
        }
    }

    private function reviewReasons(GambiraListing $l, GambiraProfile $p): array
    {
        if (! $this->moderation->on('gambiras')) {
            return []; // análise prévia desligada no painel: vai direto ao ar
        }

        return ListingRules::reviewReasons($l->title, $l->description, $l->price_cents, (bool) $p->created_at?->gt(now()->subDays((int) config('onibus.gambiras.new_account_days'))));
    }

    private function clean(array $d): array
    {
        $out = [];
        foreach (['gambira_category_id', 'deal', 'price_cents', 'negotiable', 'accepts_trade', 'condition', 'municipality_id', 'administrative_region_id', 'lat', 'lng'] as $k) {
            if (array_key_exists($k, $d)) {
                $out[$k] = $d[$k];
            }
        }
        foreach (['title' => 80, 'description' => 4000, 'trade_wishes' => 300, 'neighborhood' => 80] as $k => $n) {
            if (array_key_exists($k, $d)) {
                $out[$k] = $d[$k] === null ? null : Str::limit(trim(strip_tags((string) $d[$k])), $n, '');
            }
        }
        if (array_key_exists('delivery', $d)) {
            $out['delivery'] = array_values(array_intersect((array) $d['delivery'], array_keys(ListingRules::DELIVERY))) ?: ['meet'];
        }
        if (isset($out['lat'])) {
            $out['lat'] = round((float) $out['lat'], 4);   // não guarda o endereço exato de ninguém
            $out['lng'] = round((float) $out['lng'], 4);
        }

        return $out;
    }
}
