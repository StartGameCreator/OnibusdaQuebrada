<?php

namespace App\Domains\Carangos\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Administration\Services\PrepublishModeration;
use App\Domains\Barbearia\Support\GoogleMapsLink;
use App\Domains\Carangos\Models\CarAdvertiser;
use App\Domains\Carangos\Models\CarBrand;
use App\Domains\Carangos\Models\CarListing;
use App\Domains\Carangos\Support\CarCatalog;
use App\Domains\Geolocation\Support\Geo;
use App\Domains\Identity\Models\User;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Domains\Transit\Models\Terminal;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Anúncios do Carangos. Vai direto ao ar, exceto com sinais de risco: primeiro anúncio do
 * anunciante, frases de golpe, telefone/link no texto, preço muito abaixo dos anúncios
 * parecidos do próprio portal, placa repetida em outro anunciante. Veículo irregular é
 * recusado. Leilão/sinistro mencionado no texto precisa ser marcado no histórico.
 */
class CarListingService
{
    public function __construct(private readonly AuditLogger $audit, private readonly FipeClient $fipe, private readonly PrepublishModeration $moderation) {}

    private function fail(string $code, string $msg, int $status = 422): never
    {
        throw new TrackingException($code, $msg, $status);
    }

    // Anunciante

    public function advertiser(User $u): ?CarAdvertiser
    {
        return CarAdvertiser::find($u->id);
    }

    public function requireAdvertiser(User $u): CarAdvertiser
    {
        $a = $this->advertiser($u);
        if (! $a) {
            $this->fail('advertiser_required', 'Complete seu cadastro de anunciante (maior de 18 anos) para anunciar.', 409);
        }
        if ($a->suspended_at) {
            $this->fail('suspended', 'Sua conta de anunciante no Carangos foi suspensa pela moderação.', 403);
        }

        return $a;
    }

    public function saveAdvertiser(User $u, array $d): CarAdvertiser
    {
        $a = $this->advertiser($u);
        if (! $a && (empty($d['adult']) || empty($d['accept_terms']))) {
            $this->fail('adult_required', 'Anunciar no Carangos é só para maiores de 18 anos e exige aceitar as regras.', 403);
        }
        $cnpj = isset($d['cnpj']) ? preg_replace('/\D+/', '', (string) $d['cnpj']) : null;
        if ($d['kind'] === 'dealer' && ! CarCatalog::validCnpj($cnpj)) {
            $this->fail('invalid_cnpj', 'Revenda precisa de um CNPJ válido.');
        }
        // Particular: CPF válido (criptografado, nunca público). Revenda já informa o CNPJ.
        $cpf = isset($d['cpf']) && $d['cpf'] !== '' ? preg_replace('/\D+/', '', (string) $d['cpf']) : null;
        $cpfAttrs = [];
        if ($d['kind'] === 'private') {
            if ($cpf !== null) {
                if (! CarCatalog::validCpf($cpf)) {
                    $this->fail('invalid_cpf', 'CPF inválido. Confira os números.');
                }
                $hash = hash_hmac('sha256', 'cpf:'.$cpf, (string) config('app.key'));
                if (CarAdvertiser::where('cpf_hash', $hash)->where('user_id', '!=', $u->id)->exists()) {
                    $this->fail('cpf_in_use', 'Este CPF já está ligado a outra conta de anunciante.');
                }
                $cpfAttrs = ['cpf' => $cpf, 'cpf_hash' => $hash];
            } elseif (! $a?->cpf_hash) {
                $this->fail('cpf_required', 'Informe o seu CPF. Ele não aparece no anúncio e ajuda a evitar golpes.');
            }
        }
        $name = Str::limit(trim(strip_tags($d['display_name'])), 80, '');
        $attrs = [
            'kind' => $d['kind'], 'display_name' => $name, 'slug' => Str::limit(Str::slug($name), 80, '') ?: 'revenda',
            'cnpj' => $d['kind'] === 'dealer' ? $cnpj : null,
            'phone' => isset($d['phone']) && $d['phone'] !== '' ? preg_replace('/\D+/', '', (string) $d['phone']) : null,
            'whatsapp' => (bool) ($d['whatsapp'] ?? true),
            'address' => isset($d['address']) ? Str::limit(strip_tags((string) $d['address']), 160, '') : null,
            'hours' => isset($d['hours']) ? Str::limit(strip_tags((string) $d['hours']), 120, '') : null,
            'municipality_id' => $d['municipality_id'] ?? null,
            ...$cpfAttrs,
        ];
        // Revenda: link do Google Meu Negócio (só hosts do Google) e o ponto da loja lido dele
        if (array_key_exists('maps_url', $d)) {
            $url = trim((string) $d['maps_url']);
            $attrs['maps_url'] = null;
            $attrs['store_lat'] = $attrs['store_lng'] = null;
            if ($d['kind'] === 'dealer' && $url !== '') {
                $attrs['maps_url'] = GoogleMapsLink::normalize($url)
                    ?? $this->fail('maps_link', 'Use o link de compartilhar do Google Maps ou do seu perfil no Google Meu Negócio (começa com https://maps.app.goo.gl ou https://www.google.com/maps).');
                if ($url === $a?->maps_url && $a->store_lat !== null) {
                    [$attrs['store_lat'], $attrs['store_lng']] = [$a->store_lat, $a->store_lng];
                } elseif ($c = GoogleMapsLink::locate($attrs['maps_url'])) {
                    [$attrs['store_lat'], $attrs['store_lng']] = $c;
                }
            }
        }
        if (! $a) {
            return CarAdvertiser::create([...$attrs, 'user_id' => $u->id, 'adult_confirmed_at' => now(), 'terms_accepted_at' => now()]);
        }
        // Trocar CNPJ, nome da revenda ou virar revenda exige nova conferência
        if ($a->cnpj !== $attrs['cnpj'] || $a->kind !== $attrs['kind'] || ($a->kind === 'dealer' && $a->display_name !== $name)) {
            $attrs['cnpj_verified_at'] = null;
        }
        $a->update($attrs);

        return $a;
    }

    // Anúncios

    public function create(User $u, array $d): CarListing
    {
        $a = $this->requireAdvertiser($u);
        $key = "carango-new:{$u->id}";
        if (RateLimiter::tooManyAttempts($key, (int) config('onibus.carangos.listings_per_day'))) {
            $this->fail('too_many', 'Você já criou muitos anúncios hoje. Tente amanhã.', 429);
        }
        $limit = (int) config($a->verifiedDealer() ? 'onibus.carangos.active_dealer' : 'onibus.carangos.active_private');
        if (CarListing::where('user_id', $u->id)->whereIn('status', ['draft', 'review', 'published', 'paused'])->count() >= $limit) {
            $this->fail('too_many_active', $a->verifiedDealer()
                ? 'Limite de veículos ativos da revenda atingido.'
                : "Particular pode ter até {$limit} veículos anunciados. Se você é revenda, cadastre o CNPJ.");
        }
        $l = new CarListing(['user_id' => $u->id, 'slug' => 'veiculo', 'status' => 'draft']);
        $l->fill($this->clean($d));
        $this->check($l, $a);
        $l->slug = $l->makeSlug();
        $l->save();
        RateLimiter::hit($key, 86400);   // só conta anúncio criado de verdade
        $this->fipe->refresh($l);

        return $l;
    }

    public function update(User $u, CarListing $l, array $d): CarListing
    {
        $this->owns($u, $l);
        $a = $this->requireAdvertiser($u);
        if (in_array($l->status, ['sold'], true)) {
            $this->fail('closed', 'Este anúncio foi encerrado como vendido.');
        }
        $before = $l->only(['price_cents', 'car_brand_id', 'model', 'year_model', 'km', 'plate_hash', 'description']);
        $l->fill($this->clean($d));
        $this->check($l, $a);
        $l->slug = $l->makeSlug();
        // Mudança relevante num anúncio no ar volta a ser avaliada pelos sinais de risco
        if ($l->status === 'published' && $before !== $l->only(array_keys($before)) && ($reasons = $this->reviewReasons($l, $a, false))) {
            $l->status = 'review';
            $l->review_reasons = $reasons;
        }
        // Outra versão, ano ou combustível: o valor FIPE guardado não serve mais
        if ($fipe = $l->isDirty(['fipe_code', 'fipe_year', 'type', 'condition', 'year_model', 'fuel'])) {
            $l->fill(['fipe_price_cents' => null, 'fipe_month' => null, 'fipe_reference' => null]);
        }
        $l->save();
        if ($fipe) {
            $this->fipe->refresh($l);
        }

        return $l;
    }

    public function publish(User $u, CarListing $l): CarListing
    {
        $this->owns($u, $l);
        $a = $this->requireAdvertiser($u);
        if (! in_array($l->status, ['draft', 'paused', 'expired', 'rejected'], true)) {
            $this->fail('invalid_status', 'Este anúncio não pode ser publicado agora.');
        }
        $min = (int) config('onibus.carangos.min_photos');
        if ($l->photos()->where('status', 'ready')->count() < $min) {
            $this->fail('photos_required', "Coloque pelo menos {$min} fotos do veículo (frente, traseira e painel com a quilometragem).");
        }
        $first = ! CarListing::where('user_id', $u->id)->whereNotNull('published_at')->exists();
        $reasons = $this->reviewReasons($l, $a, $first);
        $l->update([
            'status' => $reasons ? 'review' : 'published', 'review_reasons' => $reasons ?: null, 'rejection_reason' => null,
            'published_at' => $reasons ? $l->published_at : ($l->published_at ?? now()),
            'expires_at' => now()->addDays((int) config('onibus.carangos.listing_days')),
        ]);

        return $l;
    }

    public function pause(User $u, CarListing $l): CarListing
    {
        $this->owns($u, $l);
        if (! in_array($l->status, ['published', 'review'], true)) {
            $this->fail('invalid_status', 'Só anúncios no ar ou em análise podem ser pausados.');
        }
        $l->update(['status' => 'paused']);

        return $l;
    }

    public function renew(User $u, CarListing $l): CarListing
    {
        $this->owns($u, $l);
        if ($l->status !== 'published') {
            $this->fail('invalid_status', 'Só anúncios no ar podem ser renovados.');
        }
        if ($l->expires_at && $l->expires_at->gt(now()->addDays(7))) {
            $this->fail('renew_wait', 'Você pode renovar a partir de '.$l->expires_at->subDays(7)->format('d/m').'.');
        }
        $l->update(['expires_at' => now()->addDays((int) config('onibus.carangos.listing_days'))]);

        return $l;
    }

    public function sold(User $u, CarListing $l): CarListing
    {
        $this->owns($u, $l);
        $l->update(['status' => 'sold', 'featured_until' => null]);

        return $l;
    }

    public function expire(): int
    {
        return CarListing::where('status', 'published')->whereNotNull('expires_at')->where('expires_at', '<', now())->update(['status' => 'expired', 'featured_until' => null]);
    }

    // Moderação

    public function approve(User $mod, CarListing $l): CarListing
    {
        $l->update(['status' => 'published', 'review_reasons' => null, 'rejection_reason' => null, 'published_at' => $l->published_at ?? now(),
            'expires_at' => $l->expires_at ?? now()->addDays((int) config('onibus.carangos.listing_days'))]);
        $this->audit->log('carangos.listing_approved', $l, [], $mod->id);

        return $l;
    }

    public function reject(User $mod, CarListing $l, string $reason): CarListing
    {
        $l->update(['status' => 'rejected', 'rejection_reason' => Str::limit($reason, 255, ''), 'featured_until' => null]);
        $this->audit->log('carangos.listing_rejected', $l, ['reason' => $reason], $mod->id);

        return $l;
    }

    /** Destaque: prazo definido pelo comercial no painel (o valor cobrado fica no banco, não aqui). */
    public function feature(User $mod, CarListing $l, ?int $days): CarListing
    {
        $l->update(['featured_until' => $days ? now()->addDays($days) : null]);
        $this->audit->log('carangos.listing_featured', $l, ['days' => $days], $mod->id);

        return $l;
    }

    /** Pontos de encontro seguros para ver o veículo: terminais oficiais validados mais perto. */
    public function meetingPoints(CarListing $l): array
    {
        if ($l->lat === null || $l->advertiser?->verifiedDealer()) {
            return [];   // revenda recebe na loja
        }

        return Terminal::query()->where('is_demo', false)->where('validation_status', 'validated')->get(['id', 'name', 'lat', 'lng', 'address'])
            ->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'address' => $t->address, 'lat' => (float) $t->lat, 'lng' => (float) $t->lng, 'distance_km' => round(Geo::distanceMeters($l->lat, $l->lng, (float) $t->lat, (float) $t->lng) / 1000, 1)])
            ->sortBy('distance_km')->filter(fn ($t) => $t['distance_km'] <= 15)->take(3)->values()->all();
    }

    /**
     * Mediana do preço dos anúncios parecidos NO PRÓPRIO PORTAL (mesma marca, modelo e ano-modelo ±1).
     * Não é tabela oficial: serve só para achar preço suspeito. Null se houver poucos anúncios.
     */
    public function medianFor(CarListing $l): ?int
    {
        $prices = CarListing::whereIn('status', ['published', 'sold'])->where('id', '!=', $l->id ?? 0)->where('car_brand_id', $l->car_brand_id)
            ->where('model', $l->model)->whereBetween('year_model', [$l->year_model - 1, $l->year_model + 1])->where('condition', $l->condition)
            ->orderBy('price_cents')->limit(200)->pluck('price_cents')->all();
        $n = count($prices);
        if ($n < (int) config('onibus.carangos.median_min_samples')) {
            return null;
        }

        return (int) ($n % 2 ? $prices[intdiv($n, 2)] : ($prices[$n / 2 - 1] + $prices[$n / 2]) / 2);
    }

    private function reviewReasons(CarListing $l, CarAdvertiser $a, bool $first): array
    {
        if (! $this->moderation->on('carangos')) {
            return []; // análise prévia desligada no painel: vai direto ao ar
        }
        $median = $this->medianFor($l);
        $ratio = $median ? $l->price_cents / $median : null;
        $new = (bool) $a->created_at?->gt(now()->subDays((int) config('onibus.carangos.new_account_days')));
        $r = CarCatalog::reviewReasons($l->title, $l->description, $first, $new, $ratio);
        if ($l->plate_hash && CarListing::where('plate_hash', $l->plate_hash)->where('user_id', '!=', $l->user_id)->whereIn('status', ['review', 'published', 'paused'])->exists()) {
            $r[] = 'mesma placa anunciada por outra pessoa';
        }

        return $r;
    }

    private function owns(User $u, CarListing $l): void
    {
        if ($l->user_id !== $u->id) {
            $this->fail('not_found', 'Anúncio não encontrado.', 404);
        }
    }

    private function check(CarListing $l, CarAdvertiser $a): void
    {
        $brand = CarBrand::find($l->car_brand_id);
        if (! $brand || ! $brand->is_active || ! in_array($l->type, $brand->types ?? [], true)) {
            $this->fail('invalid_brand', 'Escolha uma marca que faça esse tipo de veículo.');
        }
        $year = (int) now()->format('Y');
        if ($l->year_manufacture > $year + 1 || $l->year_model < $l->year_manufacture || $l->year_model > $l->year_manufacture + 1) {
            $this->fail('invalid_year', 'Confira o ano: o ano-modelo é igual ao de fabricação ou um a mais.');
        }
        if ($l->condition === 'new') {
            if (! $a->verifiedDealer()) {
                $this->fail('new_dealer_only', '0 km só pode ser anunciado por revenda com CNPJ conferido.');
            }
            if ($l->km > 100) {
                $this->fail('invalid_km', '0 km não pode ter quilometragem.');
            }
        }
        if ($l->body && ! array_key_exists($l->body, CarCatalog::BODIES[$l->type] ?? [])) {
            $l->body = null;
        }
        $l->features = array_values(array_intersect($l->features ?? [], array_keys(CarCatalog::FEATURES)));
        $l->history = array_values(array_intersect($l->history ?? [], array_keys(CarCatalog::HISTORY)));
        $l->title = CarCatalog::title($brand->name, $l->model, $l->version, (int) $l->year_model);
        if ($block = CarCatalog::block($l->title, $l->description, $l->history)) {
            $this->fail($block['code'], $block['message']);
        }
    }

    private function clean(array $d): array
    {
        $out = [];
        foreach (['type', 'condition', 'car_brand_id', 'year_manufacture', 'year_model', 'km', 'fuel', 'transmission', 'body', 'color', 'doors', 'engine_cc',
            'price_cents', 'negotiable', 'accepts_trade', 'accepts_financing', 'features', 'history', 'municipality_id', 'administrative_region_id', 'lat', 'lng'] as $k) {
            if (array_key_exists($k, $d)) {
                $out[$k] = $d[$k];
            }
        }
        foreach (['model' => 60, 'version' => 80, 'description' => 5000, 'neighborhood' => 80] as $k => $n) {
            if (array_key_exists($k, $d)) {
                $out[$k] = $d[$k] === null ? null : Str::limit(trim(strip_tags((string) $d[$k])), $n, '');
            }
        }
        if (array_key_exists('fipe_code', $d)) {
            $out['fipe_code'] = preg_match('/^\d{6}-\d$/', (string) $d['fipe_code']) ? $d['fipe_code'] : null;
            // Ano + combustível da FIPE ("2020-5"): só vale junto do código
            $out['fipe_year'] = $out['fipe_code'] && preg_match('/^\d{4,5}-\d$/', (string) ($d['fipe_year'] ?? '')) ? $d['fipe_year'] : null;
        }
        if (array_key_exists('plate', $d)) {
            $p = CarCatalog::normalizePlate($d['plate']);
            if ($d['plate'] && ! $p) {
                $this->fail('invalid_plate', 'Placa inválida. Use o formato ABC1234 ou ABC1D23.');
            }
            $out['plate'] = $p;
            $out['plate_hash'] = $p ? hash_hmac('sha256', $p, (string) config('app.key')) : null;
            $out['plate_final'] = $p ? (int) substr($p, -1) : null;
        }
        if (isset($out['lat'])) {
            $out['lat'] = round((float) $out['lat'], 4);
            $out['lng'] = round((float) $out['lng'], 4);
        }
        if (array_key_exists('show_exact_location', $d)) {
            $out['show_exact_location'] = (bool) $d['show_exact_location'];
        }
        if (array_key_exists('lat', $d) && $d['lat'] === null) {
            $out['show_exact_location'] = false;   // sem ponto marcado, não há local exato
        }

        return $out;
    }
}
