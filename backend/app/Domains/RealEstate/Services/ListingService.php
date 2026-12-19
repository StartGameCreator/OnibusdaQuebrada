<?php

namespace App\Domains\RealEstate\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Identity\Models\User;
use App\Domains\RealEstate\Models\Property;
use App\Domains\RealEstate\Models\PropertyAdvertiser;
use App\Domains\RealEstate\Support\Catalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Str;

/**
 * Ciclo do anúncio: rascunho → enviado (moderação) → publicado → pausado/encerrado/expirado.
 * Mudar só preço, condomínio ou IPTU de um anúncio publicado não volta para a moderação;
 * qualquer outra mudança volta. Anúncio expira em listing_days e pode ser renovado.
 */
class ListingService
{
    private const PRICE_ONLY = ['price_cents', 'condo_fee_cents', 'iptu_cents'];

    public function __construct(private readonly AuditLogger $audit) {}

    private function fail(string $code, string $msg, int $status = 422): never
    {
        throw new TrackingException($code, $msg, $status);
    }

    public function advertiser(User $u): ?PropertyAdvertiser
    {
        return PropertyAdvertiser::find($u->id);
    }

    public function saveAdvertiser(User $u, array $d): PropertyAdvertiser
    {
        $a = PropertyAdvertiser::firstOrNew(['user_id' => $u->id]);
        if ($a->exists && $a->creci !== ($d['creci'] ?? null)) {
            $a->creci_verified_at = null;      // CRECI mudou: precisa conferir de novo
        }
        $a->fill([
            'kind' => $d['kind'],
            'display_name' => Str::limit(strip_tags($d['display_name']), 80, ''),
            'creci' => in_array($d['kind'], ['broker', 'agency'], true) ? strtoupper(trim((string) ($d['creci'] ?? ''))) ?: null : null,
            'phone' => isset($d['phone']) ? preg_replace('/\D+/', '', (string) $d['phone']) ?: null : $a->phone,
            'whatsapp' => (bool) ($d['whatsapp'] ?? true),
        ]);
        if (in_array($a->kind, ['broker', 'agency'], true) && ! $a->creci) {
            $this->fail('creci_required', 'Corretores e imobiliárias precisam informar o CRECI.');
        }
        $a->save();

        return $a;
    }

    private function requireAdvertiser(User $u): PropertyAdvertiser
    {
        $a = $this->advertiser($u);
        if (! $a) {
            $this->fail('advertiser_required', 'Complete seu cadastro de anunciante primeiro.', 409);
        }
        if ($a->suspended_at) {
            $this->fail('advertiser_suspended', 'Sua conta de anunciante está suspensa. Fale com a Daquebrada.', 403);
        }

        return $a;
    }

    public function create(User $u, array $d): Property
    {
        $this->requireAdvertiser($u);
        $max = (int) config('onibus.realestate.listings_per_user');
        if (Property::where('user_id', $u->id)->whereNotIn('status', ['closed', 'expired', 'rejected'])->count() >= $max) {
            $this->fail('too_many_listings', "Limite de {$max} anúncios ativos por conta.");
        }
        $p = new Property(['user_id' => $u->id, 'status' => 'draft', 'slug' => 'imovel']);
        $p->fill($this->clean($d));
        $p->save();
        $p->update(['slug' => $p->makeSlug()]);

        return $p;
    }

    public function update(User $u, Property $p, array $d): Property
    {
        $this->owns($u, $p);
        $this->requireAdvertiser($u);
        if (in_array($p->status, ['closed'], true)) {
            $this->fail('closed', 'Anúncio encerrado não pode ser editado.');
        }
        $p->fill($this->clean($d));
        $dirty = array_keys($p->getDirty());
        if ($p->status === 'published' && array_diff($dirty, self::PRICE_ONLY) !== []) {
            $p->status = 'pending';            // mudança de conteúdo volta para a moderação
            $p->submitted_at = now();
        }
        $p->slug = $p->makeSlug();
        $p->save();

        return $p;
    }

    public function submit(User $u, Property $p): Property
    {
        $this->owns($u, $p);
        $this->requireAdvertiser($u);
        if (! in_array($p->status, ['draft', 'rejected', 'paused'], true)) {
            $this->fail('invalid_status', 'Este anúncio não pode ser enviado agora.');
        }
        if ($p->photos()->where('status', 'ready')->count() < 1) {
            $this->fail('photos_required', 'Envie pelo menos uma foto (recomendamos 8 ou mais).');
        }
        if (mb_strlen(trim($p->description)) < 30) {
            $this->fail('description_short', 'Descreva o imóvel com pelo menos 30 caracteres.');
        }
        // Pausado que já tinha sido aprovado volta direto ao ar
        $wasApproved = $p->status === 'paused' && $p->published_at;
        $p->update($wasApproved
            ? ['status' => 'published', 'expires_at' => $p->expires_at?->isFuture() ? $p->expires_at : now()->addDays((int) config('onibus.realestate.listing_days'))]
            : ['status' => 'pending', 'submitted_at' => now(), 'rejection_reason' => null]);

        return $p;
    }

    public function pause(User $u, Property $p): Property
    {
        $this->owns($u, $p);
        if ($p->status !== 'published') {
            $this->fail('invalid_status', 'Só anúncios no ar podem ser pausados.');
        }
        $p->update(['status' => 'paused']);

        return $p;
    }

    public function close(User $u, Property $p, string $reason): Property
    {
        $this->owns($u, $p);
        $p->update(['status' => 'closed', 'closed_reason' => $reason, 'featured_until' => null]);

        return $p;
    }

    public function renew(User $u, Property $p): Property
    {
        $this->owns($u, $p);
        if ($p->status !== 'expired' && ! ($p->status === 'published' && $p->expires_at?->lt(now()->addDays(7)))) {
            $this->fail('invalid_status', 'Só é possível renovar anúncios expirados ou que vencem em até 7 dias.');
        }
        $p->update(['status' => 'published', 'expires_at' => now()->addDays((int) config('onibus.realestate.listing_days'))]);

        return $p;
    }

    // Moderação

    public function approve(User $mod, Property $p): Property
    {
        if ($p->status !== 'pending') {
            $this->fail('invalid_status', 'Este anúncio não está aguardando análise.');
        }
        $p->update(['status' => 'published', 'published_at' => $p->published_at ?? now(), 'expires_at' => now()->addDays((int) config('onibus.realestate.listing_days')), 'rejection_reason' => null]);
        $this->audit->log('realestate.listing_approved', $p, [], $mod->id);

        return $p;
    }

    public function reject(User $mod, Property $p, string $reason): Property
    {
        $p->update(['status' => 'rejected', 'rejection_reason' => Str::limit($reason, 255, '')]);
        $this->audit->log('realestate.listing_rejected', $p, ['reason' => $reason], $mod->id);

        return $p;
    }

    public function feature(User $mod, Property $p, ?int $days): Property
    {
        $p->update(['featured_until' => $days ? now()->addDays($days) : null]);
        $this->audit->log('realestate.listing_featured', $p, ['days' => $days], $mod->id);

        return $p;
    }

    public function expire(): int
    {
        return Property::where('status', 'published')->whereNotNull('expires_at')->where('expires_at', '<', now())->update(['status' => 'expired', 'featured_until' => null]);
    }

    private function owns(User $u, Property $p): void
    {
        if ($p->user_id !== $u->id) {
            $this->fail('not_found', 'Anúncio não encontrado.', 404);
        }
    }

    private function clean(array $d): array
    {
        $text = fn ($v, $n) => $v === null ? null : Str::limit(trim(strip_tags((string) $v)), $n, '');
        $out = [];
        foreach (['purpose', 'type', 'municipality_id', 'administrative_region_id', 'price_cents', 'condo_fee_cents', 'iptu_cents', 'area_m2', 'land_area_m2',
            'bedrooms', 'suites', 'bathrooms', 'parking', 'furnished', 'pets', 'accepts_financing', 'lat', 'lng', 'show_exact_location'] as $k) {
            if (array_key_exists($k, $d)) {
                $out[$k] = $d[$k];
            }
        }
        foreach (['title' => 120, 'description' => 6000, 'neighborhood' => 80, 'street' => 120, 'number' => 12, 'complement' => 60] as $k => $n) {
            if (array_key_exists($k, $d)) {
                $out[$k] = $text($d[$k], $n);
            }
        }
        if (array_key_exists('postal_code', $d)) {
            $cep = preg_replace('/\D+/', '', (string) $d['postal_code']);
            $out['postal_code'] = strlen($cep) === 8 ? substr($cep, 0, 5).'-'.substr($cep, 5) : null;
        }
        if (array_key_exists('amenities', $d)) {
            $out['amenities'] = array_values(array_intersect((array) $d['amenities'], array_keys(Catalog::AMENITIES)));
        }
        if (isset($out['suites'], $out['bedrooms']) && $out['suites'] > $out['bedrooms']) {
            $this->fail('invalid', 'O número de suítes não pode ser maior que o de quartos.');
        }

        return $out;
    }
}
