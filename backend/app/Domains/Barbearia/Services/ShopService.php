<?php

namespace App\Domains\Barbearia\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Barbearia\Engine\BbError;
use App\Domains\Barbearia\Engine\Slots;
use App\Domains\Barbearia\Models\Block;
use App\Domains\Barbearia\Models\Member;
use App\Domains\Barbearia\Models\Service;
use App\Domains\Barbearia\Models\Shop;
use App\Domains\Barbearia\Models\ShopPhoto;
use App\Domains\Barbearia\Models\ShopProduct;
use App\Domains\Barbearia\Support\BbCatalog;
use App\Domains\Barbearia\Support\GoogleMapsLink;
use App\Domains\Identity\Models\User;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Cadastro da barbearia: vitrine, horários, regras de agendamento, equipe, serviços, produtos do balcão e bloqueios. */
class ShopService
{
    public function __construct(private readonly BbMedia $media, private readonly AuditLogger $audit) {}

    public function create(User $u, array $d): Shop
    {
        if (Member::where('user_id', $u->id)->where('role', 'owner')->where('status', 'active')->count() >= (int) config('onibus.barbearia.max_shops_per_owner', 3)) {
            throw new TrackingException('too_many_shops', 'Você já tem o número máximo de barbearias nesta conta.', 422);
        }

        return DB::transaction(function () use ($u, $d) {
            $base = BbCatalog::slug($d['name']);
            $slug = $base;
            for ($i = 2; Shop::where('slug', $slug)->exists(); $i++) {
                $slug = mb_substr($base, 0, 55).'-'.$i;
            }
            $week = Slots::normalizeWeek(['tue' => [['09:00', '19:00']], 'wed' => [['09:00', '19:00']], 'thu' => [['09:00', '19:00']],
                'fri' => [['09:00', '20:00']], 'sat' => [['08:00', '18:00']]]);
            $shop = Shop::create(['owner_user_id' => $u->id, 'slug' => $slug, 'name' => BbCatalog::clean($d['name'], 120), 'status' => 'draft',
                'municipality_id' => $d['municipality_id'] ?? null, 'hours' => $week, 'booking' => Shop::BOOKING_DEFAULTS]);
            Member::create(['shop_id' => $shop->id, 'user_id' => $u->id, 'role' => 'owner', 'status' => 'active',
                'display_name' => mb_substr(BbCatalog::clean($d['owner_display_name'] ?? $u->name, 80) ?? 'Barbeiro', 0, 80), 'takes_bookings' => (bool) ($d['owner_is_barber'] ?? true),
                'schedule' => $week, 'service_bp' => 0, 'product_bp' => 0]);
            $this->audit->log('barbearia.shop_created', $shop, [], $u->id);

            return $shop;
        });
    }

    public function update(Shop $shop, array $d, int $by): Shop
    {
        $f = [];
        foreach (['name' => 120, 'about' => 1500, 'neighborhood' => 120, 'address' => 200] as $k => $max) {
            if (array_key_exists($k, $d)) {
                $f[$k] = BbCatalog::clean($d[$k], $max);
            }
        }
        foreach (['municipality_id', 'lat', 'lng', 'queue_enabled'] as $k) {
            if (array_key_exists($k, $d)) {
                $f[$k] = $d[$k];
            }
        }
        if (array_key_exists('whatsapp', $d)) {
            $f['whatsapp'] = $d['whatsapp'] ? preg_replace('/\D/', '', $d['whatsapp']) : null;
        }
        if (array_key_exists('instagram', $d)) {
            $f['instagram'] = $d['instagram'] ? ltrim(trim($d['instagram']), '@') : null;
        }
        if (array_key_exists('google_maps_url', $d)) {
            $link = $d['google_maps_url'] ? GoogleMapsLink::normalize((string) $d['google_maps_url']) : null;
            if ($d['google_maps_url'] && ! $link) {
                throw new TrackingException('bb_maps_link', 'Use o link de compartilhar do Google Maps ou do seu perfil no Google Meu Negócio (começa com https://maps.app.goo.gl ou https://www.google.com/maps).', 422);
            }
            $f['google_maps_url'] = $link;
            // Link novo: a localização dele passa a valer (o dono não precisa digitar latitude e longitude).
            if ($link && $link !== $shop->google_maps_url && ($c = GoogleMapsLink::locate($link))) {
                [$f['lat'], $f['lng']] = $c;
            }
        }
        if (array_key_exists('hours', $d)) {
            $f['hours'] = $this->week($d['hours']);
        }
        if (array_key_exists('booking', $d)) {
            $b = array_merge($shop->bookingRules(), array_intersect_key((array) $d['booking'], Shop::BOOKING_DEFAULTS));
            $b['step_min'] = in_array((int) $b['step_min'], [10, 15, 20, 30], true) ? (int) $b['step_min'] : 15;
            $b['min_advance_min'] = max(0, min(2880, (int) $b['min_advance_min']));
            $b['max_days'] = max(1, min(90, (int) $b['max_days']));
            $b['deposit_mode'] = in_array($b['deposit_mode'], ['none', 'percent', 'full'], true) ? $b['deposit_mode'] : 'none';
            $b['deposit_bp'] = max(0, min(10000, (int) $b['deposit_bp']));
            $b['cancel_window_hours'] = max(0, min(72, (int) $b['cancel_window_hours']));
            $b['pay_timeout_min'] = max(10, min(120, (int) $b['pay_timeout_min']));
            $f['booking'] = $b;
        }
        if (isset($f['queue_enabled']) && ! $f['queue_enabled']) {
            $f['queue_open'] = false;
        }
        $shop->update($f);
        $this->audit->log('barbearia.shop_updated', $shop, ['fields' => array_keys($f)], $by);

        return $shop->refresh();
    }

    private function week(array $w): array
    {
        try {
            return Slots::normalizeWeek($w);
        } catch (BbError $e) {
            throw new TrackingException($e->key, $e->getMessage(), 422);
        }
    }

    /** O que falta para publicar (nada de vitrine vazia no marketplace). */
    public function readiness(Shop $shop): array
    {
        $missing = [];
        $shop->municipality_id || $missing[] = 'Cidade';
        $shop->address || $missing[] = 'Endereço';
        Service::where('shop_id', $shop->id)->where('active', true)->exists() || $missing[] = 'Pelo menos um serviço com preço';
        $hasBarber = Member::where('shop_id', $shop->id)->where('status', 'active')->where('takes_bookings', true)->get()
            ->contains(fn (Member $m) => collect($m->schedule ?? [])->flatten()->isNotEmpty());
        $hasBarber || $missing[] = 'Pelo menos um barbeiro com horários';
        collect($shop->hours ?? [])->flatten()->isNotEmpty() || $missing[] = 'Horário de funcionamento';

        return $missing;
    }

    public function publish(Shop $shop, bool $on, int $by): Shop
    {
        if ($shop->status === 'suspended') {
            throw new TrackingException('shop_suspended', 'Barbearia suspensa pela plataforma.', 403);
        }
        if ($on && ($missing = $this->readiness($shop))) {
            throw new TrackingException('not_ready', 'Antes de publicar, complete: '.implode(', ', $missing).'.', 422);
        }
        $shop->update(['status' => $on ? 'published' : 'draft', 'published_at' => $on ? ($shop->published_at ?? now()) : $shop->published_at]);
        $this->audit->log($on ? 'barbearia.shop_published' : 'barbearia.shop_unpublished', $shop, [], $by);

        return $shop;
    }

    public function setImage(Shop $shop, string $role, UploadedFile $file): Shop
    {
        $field = $role === 'logo' ? 'logo_path' : 'cover_path';
        $path = $this->media->storeSingle($file, "barbearias/{$shop->id}", $role === 'logo' ? 320 : 1600, $role === 'logo' ? 160 : 600);
        BbMedia::delete($shop->{$field});
        $shop->update([$field => $path]);

        return $shop;
    }

    public function addPhoto(Shop $shop, UploadedFile $file): ShopPhoto
    {
        if (ShopPhoto::where('shop_id', $shop->id)->count() >= (int) config('onibus.barbearia.max_photos', 12)) {
            throw new TrackingException('too_many_photos', 'Limite de fotos da vitrine atingido. Apague uma para enviar outra.', 422);
        }
        $r = $this->media->store($file, "barbearias/{$shop->id}/fotos", [480, 1080]);

        return ShopPhoto::create(['shop_id' => $shop->id, 'path' => $r['path'], 'widths' => $r['widths'], 'placeholder' => $r['placeholder'],
            'position' => (int) ShopPhoto::where('shop_id', $shop->id)->max('position') + 1]);
    }

    public function deletePhoto(Shop $shop, int $photoId): void
    {
        $p = ShopPhoto::where('shop_id', $shop->id)->findOrFail($photoId);
        BbMedia::delete($p->path, $p->widths);
        $p->delete();
    }

    // ------------------------------------------------------------------ equipe

    public function invite(Shop $shop, array $d, int $by): Member
    {
        $email = strtolower(trim($d['email']));
        if (Member::where('shop_id', $shop->id)->where('status', '!=', 'removed')->where(fn ($q) => $q->where('invited_email', $email)
            ->orWhereIn('user_id', User::whereRaw('lower(email) = ?', [$email])->pluck('id')))->exists()) {
            throw new TrackingException('already_member', 'Essa pessoa já faz parte da equipe (ou já foi convidada).', 409);
        }
        if (Member::where('shop_id', $shop->id)->where('status', '!=', 'removed')->count() >= (int) config('onibus.barbearia.max_team', 30)) {
            throw new TrackingException('team_limit', 'Limite de pessoas na equipe atingido.', 422);
        }
        $role = in_array($d['role'], ['manager', 'barber', 'reception'], true) ? $d['role'] : 'barber';
        $m = Member::create(['shop_id' => $shop->id, 'invited_email' => $email, 'role' => $role, 'status' => 'invited',
            'display_name' => BbCatalog::clean($d['display_name'], 80) ?? 'Barbeiro', 'takes_bookings' => $role === 'barber' || (bool) ($d['takes_bookings'] ?? false),
            'schedule' => $shop->hours, 'service_bp' => (int) ($d['service_bp'] ?? 0), 'product_bp' => (int) ($d['product_bp'] ?? 0),
            'position' => (int) Member::where('shop_id', $shop->id)->max('position') + 1]);
        $this->audit->log('barbearia.member_invited', $shop, ['member_id' => $m->id, 'role' => $role], $by);

        return $m;
    }

    public function acceptInvite(User $u, int $memberId): Member
    {
        $m = Member::where('id', $memberId)->whereNull('user_id')->where('status', 'invited')->firstOrFail();
        if (strtolower((string) $u->email) !== $m->invited_email) {
            throw new TrackingException('wrong_account', 'Este convite foi enviado para outro e-mail. Entre com a conta Google certa.', 403);
        }
        $m->update(['user_id' => $u->id, 'status' => 'active']);
        $this->audit->log('barbearia.member_joined', $m->shop, ['member_id' => $m->id], $u->id);

        return $m;
    }

    public function updateMember(Shop $shop, int $memberId, array $d, Member $actor): Member
    {
        $m = Member::where('shop_id', $shop->id)->findOrFail($memberId);
        if ($m->role === 'owner' && $actor->role !== 'owner' && array_intersect(array_keys($d), ['role', 'status', 'service_bp', 'product_bp'])) {
            throw new TrackingException('forbidden', 'Só o dono altera os próprios dados de dono.', 403);
        }
        $f = [];
        foreach (['display_name' => 80, 'bio' => 400] as $k => $max) {
            if (array_key_exists($k, $d)) {
                $f[$k] = BbCatalog::clean($d[$k], $max);
            }
        }
        if (array_key_exists('role', $d) && $m->role !== 'owner') {
            $f['role'] = in_array($d['role'], ['manager', 'barber', 'reception'], true) ? $d['role'] : $m->role;
        }
        foreach (['service_bp', 'product_bp'] as $k) {
            if (array_key_exists($k, $d)) {
                $f[$k] = max(0, min(10000, (int) $d[$k]));
            }
        }
        if (array_key_exists('takes_bookings', $d)) {
            $f['takes_bookings'] = (bool) $d['takes_bookings'];
        }
        if (array_key_exists('schedule', $d)) {
            $f['schedule'] = $this->week((array) $d['schedule']);
        }
        if (($d['remove'] ?? false) === true) {
            if ($m->role === 'owner') {
                throw new TrackingException('cannot_remove_owner', 'O dono não pode ser removido.', 422);
            }
            $f = ['status' => 'removed', 'takes_bookings' => false];
        }
        $m->update($f);
        $this->audit->log('barbearia.member_updated', $shop, ['member_id' => $m->id, 'fields' => array_keys($f)], $actor->user_id);

        return $m->refresh();
    }

    public function memberPhoto(Shop $shop, int $memberId, UploadedFile $file): Member
    {
        $m = Member::where('shop_id', $shop->id)->findOrFail($memberId);
        $path = $this->media->storeSingle($file, "barbearias/{$shop->id}/equipe", 480, 200);
        BbMedia::delete($m->photo_path);
        $m->update(['photo_path' => $path]);

        return $m;
    }

    // ------------------------------------------------------------------ serviços e produtos

    public function saveService(Shop $shop, array $d, ?int $id = null): Service
    {
        $f = ['name' => BbCatalog::clean($d['name'], 80), 'description' => BbCatalog::clean($d['description'] ?? null, 300),
            'category' => array_key_exists($d['category'] ?? '', BbCatalog::SERVICE_CATEGORIES) ? $d['category'] : 'outro',
            'duration_min' => max(5, min(600, (int) $d['duration_min'])), 'price_cents' => max(0, (int) $d['price_cents']),
            'price_from' => (bool) ($d['price_from'] ?? false), 'commission_bp' => isset($d['commission_bp']) ? max(0, min(10000, (int) $d['commission_bp'])) : null,
            'active' => (bool) ($d['active'] ?? true)];
        if ($id) {
            $s = Service::where('shop_id', $shop->id)->findOrFail($id);
            $s->update($f);

            return $s;
        }
        if (Service::where('shop_id', $shop->id)->count() >= 60) {
            throw new TrackingException('too_many_services', 'Limite de 60 serviços.', 422);
        }

        return Service::create($f + ['shop_id' => $shop->id, 'position' => (int) Service::where('shop_id', $shop->id)->max('position') + 1]);
    }

    public function saveProduct(Shop $shop, array $d, ?int $id = null): ShopProduct
    {
        $f = ['name' => BbCatalog::clean($d['name'], 80), 'price_cents' => max(0, (int) $d['price_cents']),
            'stock' => isset($d['stock']) && $d['stock'] !== '' ? (int) $d['stock'] : null, 'active' => (bool) ($d['active'] ?? true)];
        if ($id) {
            $p = ShopProduct::where('shop_id', $shop->id)->findOrFail($id);
            $p->update($f);

            return $p;
        }

        return ShopProduct::create($f + ['shop_id' => $shop->id]);
    }

    // ------------------------------------------------------------------ bloqueios (folga, almoço, feriado)

    public function block(Shop $shop, array $d, Member $actor): Block
    {
        $memberId = $d['member_id'] ?? null;
        if ($memberId) {
            Member::where('shop_id', $shop->id)->findOrFail($memberId);
        }
        if (! ShopAccess::can($actor, 'agenda.all') && (int) $memberId !== $actor->id) {
            throw new TrackingException('forbidden', 'Você só pode bloquear a sua própria agenda.', 403);
        }
        $tz = (string) config('onibus.barbearia.timezone', 'America/Sao_Paulo');
        $s = Carbon::parse($d['starts_at'], $tz);
        $e = Carbon::parse($d['ends_at'], $tz);
        if ($e->lte($s) || $s->diffInDays($e) > 60) {
            throw new TrackingException('invalid_block', 'Período inválido (máximo 60 dias).', 422);
        }

        return Block::create(['shop_id' => $shop->id, 'member_id' => $memberId, 'starts_at' => $s->utc(), 'ends_at' => $e->utc(),
            'reason' => BbCatalog::clean($d['reason'] ?? null, 120)]);
    }
}
