<?php

namespace App\Domains\Botecos\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Administration\Services\PrepublishModeration;
use App\Domains\Barbearia\Support\GoogleMapsLink;
use App\Domains\Botecos\Engine\BtError;
use App\Domains\Botecos\Engine\Hours;
use App\Domains\Botecos\Models\Category;
use App\Domains\Botecos\Models\City;
use App\Domains\Botecos\Models\Entry;
use App\Domains\Botecos\Models\MenuItem;
use App\Domains\Botecos\Models\Place;
use App\Domains\Botecos\Models\PlacePhoto;
use App\Domains\Botecos\Support\BtCatalog;
use App\Domains\Botecos\Support\BtRegion;
use App\Domains\Geolocation\Models\AdministrativeRegion;
use App\Domains\Geolocation\Models\Neighborhood;
use App\Domains\Identity\Models\User;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Support\Og\OgCoverImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Cadastro do estabelecimento: dados, horários, fotos, cardápio, envio para análise e decisão da equipe. */
class PlaceService
{
    public const OG_FOLDER = 'botecos/og';

    public function __construct(private readonly BtMedia $media, private readonly AuditLogger $audit, private readonly PrepublishModeration $moderation) {}

    public function create(User $u, array $d): Place
    {
        $max = (int) config('onibus.botecos.max_places_per_owner', 5);
        if ((! BtAccess::staff($u, 'places') || BtAccess::scope($u, 'places') !== null) && Place::where('owner_user_id', $u->id)->count() >= $max) {
            throw new TrackingException('too_many_places', "Cada conta pode ter até {$max} estabelecimentos.", 422);
        }

        return DB::transaction(function () use ($u, $d) {
            $base = BtCatalog::slug($d['name']);
            $slug = $base;
            for ($i = 2; Place::where('slug', $slug)->exists(); $i++) {
                $slug = "{$base}-{$i}";
            }
            $p = Place::create(['owner_user_id' => $u->id, 'slug' => $slug, 'name' => BtCatalog::clean($d['name'], 120), 'category_id' => $this->category((int) $d['category_id']),
                'status' => 'draft', 'hours' => Hours::normalizeWeek([]), 'payments' => []]);
            $this->audit->log('botecos.place_created', $p, [], $u->id);

            return $this->update($p, array_diff_key($d, ['name' => 1, 'category_id' => 1]), $u->id);
        });
    }

    private function category(int $id): int
    {
        if (! Category::where('id', $id)->where('active', true)->exists()) {
            throw new TrackingException('invalid_category', 'Escolha uma categoria da lista.', 422);
        }

        return $id;
    }

    public function update(Place $p, array $d, int $by): Place
    {
        $f = [];
        foreach (['name' => 120, 'legal_name' => 160, 'responsible_name' => 120, 'about' => 2000, 'neighborhood' => 120, 'address' => 200, 'delivery_info' => 300] as $k => $max) {
            if (array_key_exists($k, $d)) {
                $f[$k] = BtCatalog::clean($d[$k], $max);
            }
        }
        if (array_key_exists('name', $f) && ! $f['name']) {
            throw new TrackingException('invalid_name', 'Informe o nome do estabelecimento.', 422);
        }
        foreach (['municipality_id', 'administrative_region_id', 'dine_in', 'pickup', 'delivery'] as $k) {
            if (array_key_exists($k, $d)) {
                $f[$k] = $d[$k];
            }
        }
        // Cadastro novo só nas cidades atendidas; quem já está em outra cidade continua editando o resto
        if (! empty($f['municipality_id']) && (int) $f['municipality_id'] !== $p->municipality_id && ! in_array((int) $f['municipality_id'], BtRegion::ids(), true)) {
            throw new TrackingException('city_not_available', 'Por enquanto o Botecos atende '.BtRegion::active()->pluck('municipality.name')->join(', ', ' e ').'.', 422);
        }
        if (array_key_exists('municipality_id', $f) && (int) $f['municipality_id'] !== (int) $p->municipality_id
            && Entry::where('place_id', $p->id)->whereIn('status', ['pending', 'approved'])->whereHas('edition', fn ($q) => $q->where('status', '!=', 'finished'))->exists()) {
            throw new TrackingException('in_contest', 'O estabelecimento está no concurso: a cidade só pode mudar depois do resultado.', 409);
        }
        if (array_key_exists('category_id', $d) && (int) $d['category_id'] !== $p->category_id) {
            $f['category_id'] = $this->category((int) $d['category_id']);
        }
        if (array_key_exists('email', $d)) {
            $f['email'] = $d['email'] ? mb_strtolower(trim($d['email'])) : null;
        }
        if (array_key_exists('phone', $d)) {
            $f['phone'] = $this->phone($d['phone'], 'Telefone');
        }
        if (array_key_exists('whatsapp', $d)) {
            $f['whatsapp'] = $this->phone($d['whatsapp'], 'WhatsApp');
        }
        if (array_key_exists('zip', $d)) {
            $zip = preg_replace('/\D/', '', (string) $d['zip']);
            if ($zip !== '' && strlen($zip) !== 8) {
                throw new TrackingException('invalid_zip', 'O CEP precisa ter 8 números.', 422);
            }
            $f['zip'] = $zip ?: null;
        }
        if (array_key_exists('instagram', $d)) {
            $f['instagram'] = $this->instagram($d['instagram']);
        }
        if (array_key_exists('facebook', $d)) {
            $f['facebook'] = $this->facebook($d['facebook']);
        }
        if (array_key_exists('payments', $d)) {
            $f['payments'] = array_values(array_intersect(array_keys(BtCatalog::PAYMENTS), (array) $d['payments']));
        }
        if (array_key_exists('hours', $d)) {
            try {
                $f['hours'] = Hours::normalizeWeek((array) $d['hours']);
            } catch (BtError $e) {
                throw new TrackingException($e->key, $e->getMessage(), 422);
            }
        }
        if (array_key_exists('lat', $d) || array_key_exists('lng', $d)) {
            $ok = isset($d['lat'], $d['lng']);
            $f['lat'] = $ok ? round((float) $d['lat'], 7) : null;
            $f['lng'] = $ok ? round((float) $d['lng'], 7) : null;
        }
        if (array_key_exists('google_url', $d)) {
            $link = $d['google_url'] ? GoogleMapsLink::normalize((string) $d['google_url']) : null;
            if ($d['google_url'] && ! $link) {
                throw new TrackingException('invalid_google_url', 'Use o link de compartilhar do Google Maps ou do Perfil da Empresa (começa com https://maps.app.goo.gl ou https://www.google.com/maps).', 422);
            }
            $f['google_url'] = $link;
            // Link público novo já traz o ponto no mapa. Não dá nenhum acesso à conta Google do lojista.
            if ($link && $link !== $p->google_url && ($c = GoogleMapsLink::locate($link))) {
                [$f['lat'], $f['lng']] = $c;
            }
        }
        $this->normalizeArea($p, $f);
        $p->update($f);
        $this->audit->log('botecos.place_updated', $p, ['fields' => array_keys($f)], $by);
        self::forgetCache();

        return $p->refresh();
    }

    /** Região precisa ser do município; bairro cadastrado pela equipe entra com a grafia oficial, o vínculo com a lista e a região dele. */
    private function normalizeArea(Place $p, array &$f): void
    {
        $city = array_key_exists('municipality_id', $f) ? $f['municipality_id'] : $p->municipality_id;
        $region = array_key_exists('administrative_region_id', $f) ? $f['administrative_region_id'] : $p->administrative_region_id;
        if ($region && ! AdministrativeRegion::where('id', $region)->where('municipality_id', $city)->exists()) {
            $f['administrative_region_id'] = $region = null;
        }
        if (array_key_exists('neighborhood', $f) || array_key_exists('municipality_id', $f)) {
            $f['neighborhood_id'] = null;
        }
        if (($name = $f['neighborhood'] ?? (array_key_exists('neighborhood', $f) ? null : $p->neighborhood)) && $city) {
            $key = Str::slug($name);
            $n = Neighborhood::where('municipality_id', $city)->when($region, fn ($q) => $q->where(fn ($w) => $w->whereNull('administrative_region_id')->orWhere('administrative_region_id', $region)))
                ->get()->first(fn ($x) => Str::slug($x->name) === $key);
            if ($n) {
                $f['neighborhood'] = $n->name;
                $f['neighborhood_id'] = $n->id;
                $region || $f['administrative_region_id'] = $n->administrative_region_id;
            }
        }
    }

    /** Todo estabelecimento publicado fica ligado a um bairro da lista: o que a equipe conferiu e ainda não estava lá entra agora. */
    private function linkNeighborhood(Place $p): void
    {
        if ($p->neighborhood_id || ! $p->municipality_id || ! $p->neighborhood) {
            return;
        }
        $n = Neighborhood::where('municipality_id', $p->municipality_id)->get()->first(fn ($x) => Str::slug($x->name) === Str::slug($p->neighborhood))
            ?? Neighborhood::create(['municipality_id' => $p->municipality_id, 'administrative_region_id' => $p->administrative_region_id, 'name' => $p->neighborhood]);
        $p->update(['neighborhood_id' => $n->id, 'neighborhood' => $n->name]);
    }

    /** Número brasileiro com DDD, só dígitos, sem o 55. */
    private function phone(?string $v, string $label): ?string
    {
        $n = preg_replace('/\D/', '', (string) $v);
        if ($n === '') {
            return null;
        }
        if (strlen($n) > 11 && str_starts_with($n, '55')) {
            $n = substr($n, 2);
        }
        if (! preg_match('/^[1-9]{2}(9\d{8}|[2-5]\d{7})$/', $n)) {
            throw new TrackingException('invalid_phone', "{$label} inválido. Informe com DDD, por exemplo (61) 99999-9999.", 422);
        }

        return $n;
    }

    /** Aceita @perfil ou o endereço do perfil. */
    private function instagram(?string $v): ?string
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }
        $v = preg_replace('#^(https?://)?(www\.)?instagram\.com/#i', '', $v);
        $v = ltrim(strtok($v, '/?#') ?: '', '@');
        if (! preg_match('/^[A-Za-z0-9._]{1,30}$/', $v)) {
            throw new TrackingException('invalid_instagram', 'Informe o @ do Instagram ou o link do perfil.', 422);
        }

        return $v;
    }

    private function facebook(?string $v): ?string
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }
        $v = preg_match('#^https?://#i', $v) ? $v : 'https://'.(str_contains($v, 'facebook.com') || str_contains($v, 'fb.com') ? $v : "www.facebook.com/{$v}");
        $u = parse_url($v);
        $host = strtolower($u['host'] ?? '');
        if (! in_array($host, ['facebook.com', 'www.facebook.com', 'm.facebook.com', 'pt-br.facebook.com', 'fb.com', 'www.fb.com'], true) || strlen($u['path'] ?? '') < 2 || isset($u['user']) || mb_strlen($v) > 200) {
            throw new TrackingException('invalid_facebook', 'Informe o link da página no Facebook (facebook.com/suapagina).', 422);
        }

        return 'https://'.substr($v, strpos($v, '://') + 3);
    }

    /** O que falta para enviar à análise. Foto é recomendada, não obrigatória: o cadastro básico precisa ser fácil. */
    public function missing(Place $p): array
    {
        $out = [];
        $p->municipality_id || $out[] = 'Cidade';
        $p->neighborhood || $out[] = 'Bairro';
        $p->address || $out[] = 'Endereço';
        ($p->whatsapp || $p->phone) || $out[] = 'WhatsApp ou telefone';
        $p->responsible_name || $out[] = 'Nome do responsável';
        collect($p->hours ?? [])->flatten()->isNotEmpty() || $out[] = 'Horário de funcionamento';

        return $out;
    }

    /** Dono envia para análise (ou publica direto, se a equipe desligou a análise prévia do setor). */
    public function submit(Place $p, int $by): Place
    {
        if (! in_array($p->status, ['draft', 'rejected'], true)) {
            throw new TrackingException('invalid_status', 'Este cadastro já foi enviado.', 409);
        }
        if ($missing = $this->missing($p)) {
            throw new TrackingException('not_ready', 'Antes de enviar, complete: '.implode(', ', $missing).'.', 422);
        }
        $direct = ! $this->moderation->on('botecos_places');
        $p->update($direct ? ['status' => 'published', 'submitted_at' => now(), 'published_at' => $p->published_at ?? now(), 'review_note' => null] : ['status' => 'pending', 'submitted_at' => now()]);
        $direct && $this->linkNeighborhood($p);
        $this->audit->log($direct ? 'botecos.place_published' : 'botecos.place_submitted', $p, [], $by);
        self::forgetCache();

        return $p;
    }

    /** Dono tira do ar por um tempo e volta sem nova análise. */
    public function pause(Place $p, bool $on, int $by): Place
    {
        if (! in_array($p->status, ['published', 'paused'], true)) {
            throw new TrackingException('invalid_status', 'Só dá para pausar um estabelecimento publicado.', 409);
        }
        $p->update(['status' => $on ? 'paused' : 'published']);
        $this->audit->log($on ? 'botecos.place_paused' : 'botecos.place_resumed', $p, [], $by);
        self::forgetCache();

        return $p;
    }

    /** Decisão da equipe: approve, reject (com motivo) ou suspend (com motivo). */
    public function decide(Place $p, string $decision, ?string $note, int $by): Place
    {
        $from = ['approve' => ['pending', 'rejected', 'suspended', 'draft'], 'reject' => ['pending'], 'suspend' => ['published', 'paused', 'pending']][$decision];
        if (! in_array($p->status, $from, true)) {
            throw new TrackingException('invalid_status', 'Essa decisão não vale para a situação atual do cadastro.', 409);
        }
        if ($decision !== 'approve' && ! $note) {
            throw new TrackingException('reason_required', 'Escreva o motivo: o lojista vê este texto.', 422);
        }
        if ($decision === 'approve' && ($missing = $this->missing($p))) {
            throw new TrackingException('not_ready', 'Cadastro incompleto: '.implode(', ', $missing).'.', 422);
        }
        $p->update(match ($decision) {
            'approve' => ['status' => 'published', 'published_at' => $p->published_at ?? now(), 'review_note' => null],
            'reject' => ['status' => 'rejected', 'review_note' => BtCatalog::clean($note, 400)],
            'suspend' => ['status' => 'suspended', 'review_note' => BtCatalog::clean($note, 400)],
        });
        $decision === 'approve' && $this->linkNeighborhood($p);
        $this->audit->log("botecos.place_{$decision}", $p, ['note' => $note], $by);
        self::forgetCache();

        return $p;
    }

    // ------------------------------------------------------------------ fotos

    public function setImage(Place $p, string $role, UploadedFile $file): Place
    {
        $field = $role === 'logo' ? 'logo_path' : 'cover_path';
        $path = $role === 'logo' ? $this->media->single($file, "botecos/{$p->id}", 320, 160) : $this->media->single($file, "botecos/{$p->id}", 1600, 500);
        $old = $p->{$field};
        $p->update([$field => $path]);
        if ($old && $role !== 'logo') {
            OgCoverImage::forget(BtMedia::diskName(), $old, self::OG_FOLDER);
        }
        BtMedia::delete($old);
        self::forgetCache();

        return $p;
    }

    public function addPhoto(Place $p, UploadedFile $file, string $kind, ?string $caption): PlacePhoto
    {
        if ($p->photos()->count() >= (int) config('onibus.botecos.max_photos', 24)) {
            throw new TrackingException('too_many_photos', 'Limite de fotos atingido. Apague uma para enviar outra.', 422);
        }
        $r = $this->media->gallery($file, "botecos/{$p->id}/fotos");

        return PlacePhoto::create($r + ['place_id' => $p->id, 'kind' => $kind, 'caption' => BtCatalog::clean($caption, 120), 'position' => (int) $p->photos()->max('position') + 1]);
    }

    public function deletePhoto(Place $p, int $id): void
    {
        $ph = PlacePhoto::where('place_id', $p->id)->findOrFail($id);
        BtMedia::delete($ph->path, $ph->widths);
        $ph->delete();
    }

    // ------------------------------------------------------------------ cardápio

    public function saveItem(Place $p, array $d, ?int $id = null): MenuItem
    {
        $f = ['section' => BtCatalog::clean($d['section'] ?? null, 60) ?? 'Cardápio', 'name' => BtCatalog::clean($d['name'], 100), 'description' => BtCatalog::clean($d['description'] ?? null, 400),
            'price_cents' => $d['price_cents'] ?? null, 'active' => (bool) ($d['active'] ?? true)];
        if (! $f['name']) {
            throw new TrackingException('invalid_name', 'Informe o nome do item.', 422);
        }
        self::forgetCache();
        if ($id) {
            $m = MenuItem::where('place_id', $p->id)->findOrFail($id);
            $m->update($f);

            return $m;
        }
        if ($p->menu()->count() >= (int) config('onibus.botecos.max_menu_items', 200)) {
            throw new TrackingException('too_many_items', 'Limite de itens do cardápio atingido.', 422);
        }

        return MenuItem::create($f + ['place_id' => $p->id, 'position' => (int) $p->menu()->max('position') + 1]);
    }

    public function itemPhoto(Place $p, int $id, UploadedFile $file): MenuItem
    {
        $m = MenuItem::where('place_id', $p->id)->findOrFail($id);
        $path = $this->media->single($file, "botecos/{$p->id}/cardapio", 900, 300);
        BtMedia::delete($m->photo_path);
        $m->update(['photo_path' => $path]);
        self::forgetCache();

        return $m;
    }

    public function deleteItem(Place $p, int $id): void
    {
        $m = MenuItem::where('place_id', $p->id)->findOrFail($id);
        BtMedia::delete($m->photo_path);
        $m->delete();
        self::forgetCache();
    }

    public static function forgetCache(): void
    {
        Cache::forget('bt:home');
        Cache::forget('bt:sitemap');
        foreach (City::pluck('id') as $id) {
            Cache::forget("bt:city:{$id}");
        }
    }
}
