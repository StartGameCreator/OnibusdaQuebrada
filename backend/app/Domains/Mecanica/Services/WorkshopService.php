<?php

namespace App\Domains\Mecanica\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Administration\Services\PrepublishModeration;
use App\Domains\Barbearia\Engine\BbError;
use App\Domains\Barbearia\Engine\Slots;
use App\Domains\Barbearia\Support\GoogleMapsLink;
use App\Domains\Botecos\Services\BtMedia;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Geolocation\Models\Neighborhood;
use App\Domains\Identity\Models\User;
use App\Domains\Learning\Services\CourseVideo;
use App\Domains\Mecanica\Models\Booking;
use App\Domains\Mecanica\Models\Category;
use App\Domains\Mecanica\Models\Member;
use App\Domains\Mecanica\Models\Photo;
use App\Domains\Mecanica\Models\Service;
use App\Domains\Mecanica\Models\Video;
use App\Domains\Mecanica\Models\Workshop;
use App\Domains\Mecanica\Support\MeCatalog;
use App\Domains\Mecanica\Support\MeRegion;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Support\Og\OgCoverImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Cadastro da oficina: dados, especialidades, serviços, fotos, vídeos, equipe, envio para análise e decisão. */
class WorkshopService
{
    public const OG_FOLDER = 'mecanicos/og';

    public function __construct(private readonly BtMedia $media, private readonly AuditLogger $audit, private readonly PrepublishModeration $moderation) {}

    public function create(User $u, array $d): Workshop
    {
        $max = (int) config('onibus.mecanicos.max_workshops_per_owner');
        if (! MeAccess::staff($u, 'workshops') && Workshop::where('owner_user_id', $u->id)->count() >= $max) {
            throw new TrackingException('too_many_workshops', "Cada conta pode ter até {$max} oficinas. Fale com a equipe para liberar mais.", 422);
        }

        return DB::transaction(function () use ($u, $d) {
            $w = Workshop::create(['owner_user_id' => $u->id, 'name' => MeCatalog::clean($d['name'], 120) ?? 'Oficina', 'slug' => $this->freeSlug($d['name'], null, null), 'status' => 'draft', 'hours' => Slots::normalizeWeek([])]);
            Member::create(['workshop_id' => $w->id, 'user_id' => $u->id, 'invited_email' => mb_strtolower((string) $u->email), 'role' => 'owner', 'status' => 'active']);
            $this->audit->log('mecanicos.workshop_created', $w, [], $u->id);

            return $this->update($w, array_diff_key($d, ['name' => 1]), $u->id);
        });
    }

    private function freeSlug(string $name, ?string $city, ?int $except): string
    {
        $base = MeCatalog::slug($name, $city);
        $slug = $base;
        for ($i = 2; Workshop::withTrashed()->where('slug', $slug)->when($except, fn ($q) => $q->where('id', '!=', $except))->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    public function update(Workshop $w, array $d, int $by): Workshop
    {
        $f = [];
        foreach (['name' => 120, 'legal_name' => 160, 'responsible_name' => 120, 'whatsapp_message' => 400, 'about' => 3000, 'address' => 200, 'address_number' => 20, 'complement' => 100, 'neighborhood' => 120] as $k => $max) {
            if (array_key_exists($k, $d)) {
                $f[$k] = MeCatalog::clean($d[$k], $max);
            }
        }
        if (array_key_exists('name', $f) && ! $f['name']) {
            throw new TrackingException('invalid_name', 'Informe o nome da oficina.', 422);
        }
        if (array_key_exists('email', $d)) {
            $f['email'] = $d['email'] ? mb_strtolower(trim($d['email'])) : null;
        }
        foreach (['phone' => 'Telefone', 'whatsapp' => 'WhatsApp'] as $k => $label) {
            if (array_key_exists($k, $d)) {
                $f[$k] = trim((string) $d[$k]) === '' ? null : (MeCatalog::phone($d[$k])
                    ?? throw new TrackingException('invalid_phone', "{$label} inválido. Informe com DDD, por exemplo (61) 99999-9999.", 422));
            }
        }
        if (array_key_exists('document', $d)) {
            $doc = trim((string) $d['document']) === '' ? null : (MeCatalog::document($d['document'])
                ?? throw new TrackingException('invalid_document', 'CPF ou CNPJ inválido. Confira os números.', 422));
            $f['document'] = $doc;
            $f['document_hash'] = $doc ? MeCatalog::hash('document', $doc) : null;
        }
        if (array_key_exists('zip', $d)) {
            $zip = (string) preg_replace('/\D/', '', (string) $d['zip']);
            if ($zip !== '' && strlen($zip) !== 8) {
                throw new TrackingException('invalid_zip', 'O CEP precisa ter 8 números.', 422);
            }
            $f['zip'] = $zip ?: null;
        }
        if (array_key_exists('municipality_id', $d)) {
            $city = $d['municipality_id'] ? Municipality::findOrFail($d['municipality_id']) : null;
            $f['municipality_id'] = $city?->id;
            $f['timezone'] = MeRegion::timezone($city?->uf);
        }
        foreach (['website' => null, 'facebook' => ['facebook.com', 'fb.com'], 'youtube' => ['youtube.com']] as $k => $hosts) {
            if (array_key_exists($k, $d)) {
                $f[$k] = $this->link($k, $d[$k], $hosts);
            }
        }
        if (array_key_exists('instagram', $d)) {
            $v = ltrim(strtok((string) preg_replace('#^(https?://)?(www\.)?instagram\.com/#i', '', trim((string) $d['instagram'])), '/?#') ?: '', '@');
            if ($v !== '' && ! preg_match('/^[A-Za-z0-9._]{1,30}$/', $v)) {
                throw new TrackingException('invalid_instagram', 'Informe o @ do Instagram ou o link do perfil.', 422);
            }
            $f['instagram'] = $v ?: null;
        }
        if (array_key_exists('hours', $d)) {
            try {
                $f['hours'] = Slots::normalizeWeek((array) $d['hours']);
            } catch (BbError $e) {
                throw new TrackingException($e->key, $e->getMessage(), 422);
            }
        }
        if (array_key_exists('lat', $d) || array_key_exists('lng', $d)) {
            $ok = isset($d['lat'], $d['lng']);
            $f['lat'] = $ok ? round((float) $d['lat'], 7) : null;
            $f['lng'] = $ok ? round((float) $d['lng'], 7) : null;
        }
        if (array_key_exists('google_url', $d)) {
            $f['google_url'] = $d['google_url'] ? (GoogleMapsLink::normalize((string) $d['google_url'])
                ?? throw new TrackingException('invalid_google_url', 'Use o link de compartilhar do Google Maps ou do Perfil da Empresa (começa com https://maps.app.goo.gl ou https://www.google.com/maps).', 422)) : null;
        }
        $this->matchNeighborhood($w, $f);
        // O endereço da página acompanha nome e cidade até a primeira aprovação; depois não muda mais (links e Google)
        if (! $w->approved_at && (isset($f['name']) || array_key_exists('municipality_id', $f))) {
            $cityId = array_key_exists('municipality_id', $f) ? $f['municipality_id'] : $w->municipality_id;
            $f['slug'] = $this->freeSlug($f['name'] ?? $w->name, $cityId ? Municipality::whereKey($cityId)->value('slug') : null, $w->id);
        }
        $w->fill($f);
        $this->assertUnique($w);
        DB::transaction(function () use ($w, $d) {
            $w->save();
            if (array_key_exists('category_ids', $d)) {
                $ids = Category::where('active', true)->whereIn('id', (array) $d['category_ids'])->pluck('id')->all();
                $w->categories()->sync($ids);
                $main = (int) ($d['main_category_id'] ?? $w->main_category_id);
                $w->update(['main_category_id' => in_array($main, $ids, true) ? $main : ($ids[0] ?? null)]);
            }
        });
        $this->audit->log('mecanicos.workshop_updated', $w, ['fields' => array_values(array_diff(array_keys($d), ['_token']))], $by);
        self::forgetCache();

        return $w->refresh();
    }

    /** Mesmo CPF/CNPJ no mesmo CEP e número é a mesma oficina. Filiais em outro endereço continuam liberadas. */
    private function assertUnique(Workshop $w): void
    {
        if ($w->document_hash && $w->zip && $w->address_number
            && Workshop::where('document_hash', $w->document_hash)->where('zip', $w->zip)->where('address_number', $w->address_number)->where('id', '!=', $w->id)->exists()) {
            throw new TrackingException('duplicate_workshop', 'Já existe uma oficina com este CPF/CNPJ neste endereço. Se ela é sua, peça acesso ao responsável ou fale com a equipe.', 409);
        }
    }

    /** Outros cadastros que parecem a mesma oficina, para a análise da equipe. */
    public function lookalikes(Workshop $w): array
    {
        return Workshop::where('id', '!=', $w->id)->where('status', '!=', 'draft')->where(fn ($q) => $q
            ->when($w->document_hash, fn ($x, $h) => $x->orWhere('document_hash', $h))
            ->when($w->whatsapp, fn ($x, $n) => $x->orWhere('whatsapp', $n))
            ->when($w->phone, fn ($x, $n) => $x->orWhere('phone', $n))
            ->when($w->zip && $w->address_number, fn ($x) => $x->orWhere(fn ($y) => $y->where('zip', $w->zip)->where('address_number', $w->address_number)))
            ->orWhere(fn ($x) => $x->where('municipality_id', $w->municipality_id)->whereRaw('lower(name) = ?', [mb_strtolower($w->name)])))
            ->limit(5)->get(['id', 'name', 'status', 'slug'])->map(fn ($x) => $x->only('id', 'name', 'status'))->all();
    }

    private function matchNeighborhood(Workshop $w, array &$f): void
    {
        $city = $f['municipality_id'] ?? $w->municipality_id;
        if (! empty($f['neighborhood']) && $city) {
            $key = Str::slug($f['neighborhood']);
            $f['neighborhood'] = Neighborhood::where('municipality_id', $city)->pluck('name')->first(fn ($n) => Str::slug($n) === $key) ?? $f['neighborhood'];
        }
    }

    /** Endereço https sem usuário, porta ou espaço; redes só no próprio domínio. */
    private function link(string $kind, ?string $v, ?array $hosts): ?string
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }
        $v = preg_match('#^https?://#i', $v) ? $v : "https://{$v}";
        $p = parse_url($v);
        $host = (string) preg_replace('/^(www|m|pt-br|web)\./', '', strtolower($p['host'] ?? ''));
        if (! filter_var($v, FILTER_VALIDATE_URL) || ! str_contains($host, '.') || isset($p['user']) || isset($p['port']) || mb_strlen($v) > ($kind === 'website' ? 300 : 200)
            || ($hosts && (! in_array($host, $hosts, true) || strlen($p['path'] ?? '') < 2)) || filter_var($host, FILTER_VALIDATE_IP)) {
            throw new TrackingException("invalid_{$kind}", ['website' => 'Informe o endereço do site, por exemplo https://www.suaoficina.com.br.', 'facebook' => 'Informe o link da página no Facebook.', 'youtube' => 'Informe o link do canal no YouTube.'][$kind], 422);
        }

        return $kind === 'website' ? $v : 'https://'.substr($v, strpos($v, '://') + 3);
    }

    /** O que falta para enviar à análise. Fotos, preços e Google são recomendados, não obrigatórios. */
    public function missing(Workshop $w): array
    {
        $out = [];
        foreach (['responsible_name' => 'Nome do responsável', 'document' => 'CPF ou CNPJ', 'municipality_id' => 'Cidade', 'neighborhood' => 'Bairro', 'address' => 'Endereço', 'zip' => 'CEP', 'about' => 'Descrição'] as $k => $label) {
            $w->{$k} || $out[] = $label;
        }
        ($w->whatsapp || $w->phone) || $out[] = 'WhatsApp ou telefone';
        $w->lat !== null || $out[] = 'Ponto no mapa';
        $w->categories()->exists() || $out[] = 'Especialidades';
        collect($w->hours ?? [])->flatten()->isNotEmpty() || $out[] = 'Horário de funcionamento';

        return $out;
    }

    public function submit(Workshop $w, int $by): Workshop
    {
        if (! in_array($w->status, ['draft', 'rejected'], true)) {
            throw new TrackingException('invalid_status', 'Este cadastro já foi enviado.', 409);
        }
        if ($missing = $this->missing($w)) {
            throw new TrackingException('not_ready', 'Antes de enviar, complete: '.implode(', ', $missing).'.', 422);
        }
        $direct = ! $this->moderation->on('mecanicos_workshops');
        $w->update(['status' => $direct ? 'approved' : 'pending', 'submitted_at' => now(), 'review_note' => null] + ($direct ? ['approved_at' => $w->approved_at ?? now()] : []));
        $this->audit->log($direct ? 'mecanicos.workshop_approved' : 'mecanicos.workshop_submitted', $w, [], $by);
        self::forgetCache();

        return $w;
    }

    /** Decisão da equipe: review (em análise), approve, reject ou suspend; as duas últimas com motivo. */
    public function decide(Workshop $w, string $decision, ?string $note, int $by): Workshop
    {
        $from = ['review' => ['pending'], 'approve' => ['pending', 'reviewing', 'rejected', 'suspended', 'draft'], 'reject' => ['pending', 'reviewing'], 'suspend' => ['approved', 'pending', 'reviewing']][$decision];
        if (! in_array($w->status, $from, true)) {
            throw new TrackingException('invalid_status', 'Essa decisão não vale para a situação atual do cadastro.', 409);
        }
        $note = MeCatalog::clean($note, 400);
        if (in_array($decision, ['reject', 'suspend'], true) && ! $note) {
            throw new TrackingException('reason_required', 'Escreva o motivo: a oficina vê este texto.', 422);
        }
        if ($decision === 'approve' && ($missing = $this->missing($w))) {
            throw new TrackingException('not_ready', 'Cadastro incompleto: '.implode(', ', $missing).'.', 422);
        }
        $w->update(match ($decision) {
            'review' => ['status' => 'reviewing'],
            'approve' => ['status' => 'approved', 'approved_at' => $w->approved_at ?? now(), 'review_note' => null],
            'reject' => ['status' => 'rejected', 'review_note' => $note],
            'suspend' => ['status' => 'suspended', 'review_note' => $note],
        });
        $this->audit->log("mecanicos.workshop_{$decision}", $w, ['note' => $note], $by);
        self::forgetCache();

        return $w;
    }

    public function pause(Workshop $w, bool $on, int $by): Workshop
    {
        if ($w->status !== 'approved') {
            throw new TrackingException('invalid_status', 'Só dá para pausar uma oficina aprovada.', 409);
        }
        $w->update(['paused' => $on]);
        $this->audit->log($on ? 'mecanicos.workshop_paused' : 'mecanicos.workshop_resumed', $w, [], $by);
        self::forgetCache();

        return $w;
    }

    /** Sai do ar e libera o vínculo com o Google. O histórico de agendamentos continua guardado. */
    public function delete(Workshop $w, int $by): void
    {
        if ($w->hasMany(Booking::class)->whereIn('status', ['confirmed', 'in_service'])->where('ends_at', '>', now())->exists()) {
            throw new TrackingException('has_bookings', 'Há agendamentos confirmados. Conclua ou cancele antes de apagar a oficina.', 409);
        }
        DB::transaction(function () use ($w, $by) {
            $w->connections()->delete();
            $w->update(['google_place_id' => null, 'google_state' => 'none', 'booking_enabled' => false]);
            $w->delete();
            $this->audit->log('mecanicos.workshop_deleted', $w, ['name' => $w->name], $by);
        });
        self::forgetCache();
    }

    // ------------------------------------------------------------------ fotos

    public function setLogo(Workshop $w, UploadedFile $file): void
    {
        $path = $this->media->single($file, "mecanicos/{$w->id}", 320, 160);
        BtMedia::delete($w->logo_path);
        $w->update(['logo_path' => $path]);
        self::forgetCache();
    }

    public function addPhoto(Workshop $w, UploadedFile $file, string $kind, ?string $caption): Photo
    {
        if ($w->photos()->count() >= (int) config('onibus.mecanicos.max_photos')) {
            throw new TrackingException('too_many_photos', 'Limite de fotos atingido. Apague uma para enviar outra.', 422);
        }
        $r = $this->media->gallery($file, "mecanicos/{$w->id}/fotos");
        self::forgetCache();

        return Photo::create($r + ['workshop_id' => $w->id, 'kind' => $kind, 'caption' => MeCatalog::clean($caption, 140), 'is_main' => ! $w->photos()->where('is_main', true)->exists(),
            'position' => (int) $w->photos()->max('position') + 1]);
    }

    /** Troca o arquivo e mantém legenda, categoria e ordem. */
    public function replacePhoto(Workshop $w, int $id, UploadedFile $file): void
    {
        $ph = Photo::where('workshop_id', $w->id)->findOrFail($id);
        $r = $this->media->gallery($file, "mecanicos/{$w->id}/fotos");
        $this->erase($ph);
        $ph->update($r);
        self::forgetCache();
    }

    public function updatePhoto(Workshop $w, int $id, array $d): void
    {
        $ph = Photo::where('workshop_id', $w->id)->findOrFail($id);
        if (! empty($d['is_main'])) {
            Photo::where('workshop_id', $w->id)->update(['is_main' => false]);
        }
        $ph->update(array_filter(['kind' => $d['kind'] ?? null, 'is_main' => ! empty($d['is_main']) ? true : null], fn ($v) => $v !== null) + (array_key_exists('caption', $d) ? ['caption' => MeCatalog::clean($d['caption'], 140)] : []));
        self::forgetCache();
    }

    public function deletePhoto(Workshop $w, int $id): void
    {
        $ph = Photo::where('workshop_id', $w->id)->findOrFail($id);
        $this->erase($ph);
        $ph->delete();
        if ($ph->is_main) {
            Photo::where('workshop_id', $w->id)->orderBy('position')->first()?->update(['is_main' => true]);
        }
        self::forgetCache();
    }

    private function erase(Photo $ph): void
    {
        OgCoverImage::forget(BtMedia::diskName(), self::ogSource($ph), self::OG_FOLDER);
        BtMedia::delete($ph->path, $ph->widths);
    }

    /** Arquivo grande da foto, base da prévia de compartilhamento. */
    public static function ogSource(Photo $ph): string
    {
        return "{$ph->path}-".max($ph->widths).'.webp';
    }

    /** Ordem nova de fotos ou vídeos: só aceita itens da própria oficina. */
    public function reorder(Workshop $w, string $what, array $ids): void
    {
        $q = fn () => $what === 'photos' ? Photo::where('workshop_id', $w->id) : ($what === 'videos' ? Video::where('workshop_id', $w->id) : Service::where('workshop_id', $w->id));
        $own = $q()->pluck('id')->all();
        foreach (array_values(array_intersect(array_map('intval', $ids), $own)) as $i => $id) {
            $q()->whereKey($id)->update(['position' => $i + 1]);
        }
        self::forgetCache();
    }

    // ------------------------------------------------------------------ vídeos

    public function saveVideo(Workshop $w, array $d, ?int $id = null): Video
    {
        $f = ['title' => MeCatalog::clean($d['title'], 120) ?? 'Vídeo', 'description' => MeCatalog::clean($d['description'] ?? null, 600), 'kind' => $d['kind']];
        if (! empty($d['url'])) {
            // Só o link: código HTML colado é recusado, e o iframe é sempre montado pelo site
            $v = str_contains((string) $d['url'], '<') ? null : CourseVideo::parse($d['url']);
            if (! $v || ! in_array($v['provider'], ['youtube', 'youtube_short'], true)) {
                throw new TrackingException('invalid_video', 'Cole o link de um vídeo do YouTube, por exemplo https://www.youtube.com/watch?v=...', 422);
            }
            $f += ['youtube_id' => $v['ref'], 'vertical' => $v['provider'] === 'youtube_short'];
            if (Video::where('workshop_id', $w->id)->where('youtube_id', $v['ref'])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists()) {
                throw new TrackingException('duplicate_video', 'Este vídeo já está na página.', 409);
            }
        } elseif (! $id) {
            throw new TrackingException('invalid_video', 'Informe o link do vídeo no YouTube.', 422);
        }
        if (! empty($d['is_main'])) {
            Video::where('workshop_id', $w->id)->update(['is_main' => false]);
        }
        $f['is_main'] = ! empty($d['is_main']);
        if ($id) {
            $m = Video::where('workshop_id', $w->id)->findOrFail($id);
            $m->update($f);

            return $m;
        }
        if ($w->videos()->count() >= (int) config('onibus.mecanicos.max_videos')) {
            throw new TrackingException('too_many_videos', 'Limite de vídeos atingido. Apague um para adicionar outro.', 422);
        }

        return Video::create($f + ['workshop_id' => $w->id, 'position' => (int) $w->videos()->max('position') + 1]);
    }

    // ------------------------------------------------------------------ serviços

    public function saveService(Workshop $w, array $d, ?int $id = null): Service
    {
        $needs = array_filter(array_map('intval', array_intersect_key((array) ($d['needs'] ?? []), MeCatalog::RESOURCE_KINDS)), fn ($n) => $n > 0);
        $f = ['name' => MeCatalog::clean($d['name'], 100), 'description' => MeCatalog::clean($d['description'] ?? null, 600), 'category_id' => $d['category_id'] ?? null, 'price_from_cents' => $d['price_from_cents'] ?? null,
            'needs_assessment' => (bool) ($d['needs_assessment'] ?? true), 'estimated_time' => MeCatalog::clean($d['estimated_time'] ?? null, 60), 'bookable' => (bool) ($d['bookable'] ?? false),
            'duration_min' => (int) ($d['duration_min'] ?? 60), 'needs' => $needs, 'active' => (bool) ($d['active'] ?? true)];
        if (! $f['name']) {
            throw new TrackingException('invalid_name', 'Informe o nome do serviço.', 422);
        }
        self::forgetCache();
        if ($id) {
            $s = Service::where('workshop_id', $w->id)->findOrFail($id);
            $s->update($f);

            return $s;
        }
        if ($w->services()->count() >= (int) config('onibus.mecanicos.max_services')) {
            throw new TrackingException('too_many_services', 'Limite de serviços atingido.', 422);
        }

        return Service::create($f + ['workshop_id' => $w->id, 'position' => (int) $w->services()->max('position') + 1]);
    }

    public function servicePhoto(Workshop $w, int $id, UploadedFile $file): void
    {
        $s = Service::where('workshop_id', $w->id)->findOrFail($id);
        $path = $this->media->single($file, "mecanicos/{$w->id}/servicos", 900, 300);
        BtMedia::delete($s->photo_path);
        $s->update(['photo_path' => $path]);
    }

    public function deleteService(Workshop $w, int $id): void
    {
        $s = Service::where('workshop_id', $w->id)->findOrFail($id);
        BtMedia::delete($s->photo_path);
        $s->delete();
        self::forgetCache();
    }

    // ------------------------------------------------------------------ equipe

    public function invite(Workshop $w, string $email, string $role, int $by): void
    {
        $email = mb_strtolower(trim($email));
        if (Member::where('workshop_id', $w->id)->where('invited_email', $email)->exists()) {
            throw new TrackingException('already_member', 'Esta pessoa já está na equipe ou tem convite aberto.', 409);
        }
        if ($w->members()->count() >= (int) config('onibus.mecanicos.max_team')) {
            throw new TrackingException('too_many_members', 'Limite de pessoas na equipe atingido.', 422);
        }
        $m = Member::create(['workshop_id' => $w->id, 'invited_email' => $email, 'role' => $role, 'status' => 'invited']);
        $this->audit->log('mecanicos.member_invited', $w, ['member_id' => $m->id, 'role' => $role], $by);
    }

    /** O convite só vale para a conta com o mesmo e-mail (confirmado pelo Google no login). */
    public function answerInvite(User $u, int $memberId, bool $accept): void
    {
        $m = Member::where('status', 'invited')->where('invited_email', mb_strtolower((string) $u->email))->find($memberId);
        if (! $m) {
            throw new TrackingException('not_found', 'Convite não encontrado para a sua conta.', 404);
        }
        $accept ? $m->update(['user_id' => $u->id, 'status' => 'active']) : $m->delete();
        $this->audit->log($accept ? 'mecanicos.member_joined' : 'mecanicos.member_declined', $m->workshop, ['member_id' => $memberId], $u->id);
    }

    public function removeMember(Workshop $w, int $id, int $by): void
    {
        $m = Member::where('workshop_id', $w->id)->findOrFail($id);
        if ($m->role === 'owner') {
            throw new TrackingException('owner_required', 'O responsável não pode ser retirado da própria oficina.', 422);
        }
        $m->delete();
        $this->audit->log('mecanicos.member_removed', $w, ['member_id' => $id], $by);
    }

    public static function forgetCache(): void
    {
        Cache::forget('me:home');
        Cache::forget('me:sitemap');
    }
}
