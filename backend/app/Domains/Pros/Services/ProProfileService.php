<?php

namespace App\Domains\Pros\Services;

use App\Domains\Identity\Models\User;
use App\Domains\Pros\Models\ProCategory;
use App\Domains\Pros\Models\ProLicense;
use App\Domains\Pros\Models\ProProfile;
use App\Domains\Pros\Models\ProService;
use App\Domains\Pros\Models\ProVerificationFile;
use App\Domains\Pros\Support\ProCatalog;
use App\Domains\Pros\Support\ProGeo;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Perfil do profissional, serviços com preço, registro em conselho e documento para o selo. */
class ProProfileService
{
    public const RESERVED = ['buscar', 'servicos', 'pedir', 'painel', 'entrar', 'p', 'admin', 'api', 'regras', 'privacidade', 'como-funciona', 'seja-profissional'];

    private function clean(?string $s, int $max): ?string
    {
        $s = trim(preg_replace('/[ \t]+/u', ' ', strip_tags((string) $s)) ?? '');

        return $s === '' ? null : Str::limit($s, $max, '');
    }

    /** Bloqueia serviço proibido, frase de golpe e link (spam) em texto público. */
    public function guardText(?string $text, string $field, bool $allowLinks = false): void
    {
        if (! $text) {
            return;
        }
        if ($w = ProCatalog::blockedTerm($text)) {
            throw new TrackingException('blocked_service', "\"{$field}\" tem um serviço que não é aceito na plataforma ({$w}).", 422);
        }
        if (ProCatalog::scamTerm($text)) {
            throw new TrackingException('scam_text', "Tire de \"{$field}\" o pedido de pagamento adiantado: aqui o combinado é pagar direto, sem taxa antecipada.", 422);
        }
        if (! $allowLinks && ProCatalog::hasLink($text)) {
            throw new TrackingException('link_in_text', "Tire o link de \"{$field}\". Fotos dos trabalhos vão no portfólio.", 422);
        }
    }

    private function slug(string $name, ?int $ignore = null): string
    {
        $base = Str::slug(Str::limit($name, 60, '')) ?: 'profissional';
        if (in_array($base, self::RESERVED, true)) {
            $base .= '-pro';
        }
        $slug = $base;
        for ($i = 2; ProProfile::where('slug', $slug)->when($ignore, fn ($q) => $q->whereKeyNot($ignore))->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    public function mine(User $u): ?ProProfile
    {
        return ProProfile::where('user_id', $u->id)->first();
    }

    public function save(User $u, array $d): ProProfile
    {
        $p = $this->mine($u) ?? new ProProfile(['user_id' => $u->id, 'status' => 'active', 'plan_id' => null]);
        if ($p->status === 'suspended') {
            throw new TrackingException('suspended', 'Perfil suspenso pela moderação.', 403);
        }
        foreach (['name' => 'Nome', 'headline' => 'Chamada', 'bio' => 'Sobre'] as $k => $label) {
            $this->guardText($d[$k] ?? null, $label);
        }
        // Só serviços (folhas da árvore) ativos; o principal precisa estar na lista
        $cats = ProCategory::whereIn('id', $d['categories'])->whereNotNull('parent_id')->where('is_active', true)->pluck('id')->all();
        if (! $cats) {
            throw new TrackingException('categories_required', 'Escolha pelo menos um serviço que você faz.', 422);
        }
        $main = in_array((int) ($d['main_category_id'] ?? 0), $cats, true) ? (int) $d['main_category_id'] : $cats[0];
        $wa = isset($d['whatsapp']) ? ProCatalog::digits($d['whatsapp']) : '';
        if ($wa !== '' && ! preg_match('/^(55)?\d{10,11}$/', $wa)) {
            throw new TrackingException('invalid_phone', 'WhatsApp inválido. Use DDD + número.', 422);
        }
        // Posição GPS de onde sai para atender (opcional): confere com o município do IBGE escolhido
        $gpsGiven = array_key_exists('lat', $d) || array_key_exists('lng', $d);
        $point = $gpsGiven ? ProGeo::checked($d['lat'] ?? null, $d['lng'] ?? null, (int) $d['municipality_id'], (int) config('onibus.pros.gps_max_km_from_city')) : null;
        if (array_key_exists('socials', $d)) {
            $soc = [];
            foreach ((array) $d['socials'] as $platform => $value) {
                if ($value === null || trim((string) $value) === '') {
                    continue;
                }
                $url = ProCatalog::socialUrl((string) $platform, (string) $value);
                if (! $url) {
                    $label = ProCatalog::SOCIALS[$platform][0] ?? $platform;
                    throw new TrackingException('invalid_social', "O link do {$label} não parece ser do {$label}. Use o endereço do perfil ou só o @usuário.", 422);
                }
                $soc[$platform] = $url;
            }
            $p->socials = $soc ?: null;
        }
        $nameChanged = $p->name !== $d['name'];
        $p->fill([
            'kind' => $d['kind'], 'name' => $this->clean($d['name'], 100), 'headline' => $this->clean($d['headline'] ?? null, 140), 'bio' => $this->clean($d['bio'] ?? null, 3000),
            'main_category_id' => $main, 'municipality_id' => $d['municipality_id'], 'administrative_region_id' => $d['administrative_region_id'] ?? null,
            'neighborhood' => $this->clean($d['neighborhood'] ?? null, 80),
            'service_radius_km' => $d['service_radius_km'] ?? 15, 'serves_remote' => (bool) ($d['serves_remote'] ?? false), 'years_experience' => $d['years_experience'] ?? null,
            // WhatsApp preenchido = botão no perfil (leva direto à conversa)
            'whatsapp' => $wa !== '' ? (str_starts_with($wa, '55') && strlen($wa) > 11 ? $wa : '55'.$wa) : null, 'show_whatsapp' => $wa !== '',
            'last_active_at' => now(),
        ]);
        if ($gpsGiven) {
            $p->fill(['lat' => $point[0] ?? null, 'lng' => $point[1] ?? null, 'geo_source' => $point ? 'gps' : null, 'geo_updated_at' => $point ? now() : null]);
        }
        if ($p->isDirty('municipality_id') && ! $gpsGiven) {
            $p->fill(['lat' => null, 'lng' => null, 'geo_source' => null, 'geo_updated_at' => null]);
        }
        if (! $p->exists || $nameChanged) {
            $p->slug = $this->slug($p->name, $p->id);
        }
        if (array_key_exists('status', $d) && in_array($d['status'], ['active', 'paused'], true)) {
            $p->status = $d['status'];
        }
        DB::transaction(function () use ($p, $cats) {
            $p->save();
            $p->categories()->sync($cats);
        });
        if ($p->status !== 'active' && $p->is_available) {
            app(ProAvailabilityService::class)->stop($p, 'paused');
        }

        return $p->fresh(['categories', 'mainCategory', 'municipality', 'region', 'avatar', 'cover', 'licenses', 'plan']);
    }

    /** CPF/CNPJ do selo: valida, impede o mesmo documento em dois perfis e manda para conferência com a foto. */
    public function submitDocument(ProProfile $p, string $type, string $number, UploadedFile $file): void
    {
        $digits = ProCatalog::digits($number);
        $ok = $type === 'cpf' ? ProCatalog::validCpf($digits) : ProCatalog::validCnpj($digits);
        if (! $ok) {
            throw new TrackingException('invalid_document', $type === 'cpf' ? 'CPF inválido.' : 'CNPJ inválido.', 422);
        }
        $hash = ProCatalog::documentHash($digits);
        if (ProProfile::where('document_hash', $hash)->whereKeyNot($p->id)->exists()) {
            throw new TrackingException('document_in_use', 'Este documento já está em outro perfil. Fale com a equipe se for engano.', 422);
        }
        $this->storePrivate($p, 'document', null, $file);
        $p->update(['document_type' => $type, 'document_hash' => $hash, 'document_last' => substr($digits, -4), 'document_status' => 'pending', 'document_note' => null,
            'document_verified_at' => null, 'document_verified_by' => null]);
    }

    public function addLicense(ProProfile $p, array $d, ?UploadedFile $file): ProLicense
    {
        $number = strtoupper(preg_replace('/[^A-Za-z0-9\/.-]/', '', $d['number']) ?? '');
        if ($number === '') {
            throw new TrackingException('invalid_license', 'Número de registro inválido.', 422);
        }
        $taken = ProLicense::where('council', $d['council'])->where('uf', strtoupper($d['uf']))->where('number', $number)->where('pro_profile_id', '!=', $p->id)->exists();
        if ($taken) {
            throw new TrackingException('license_in_use', 'Este registro já está em outro perfil. Fale com a equipe se for engano.', 422);
        }
        $l = ProLicense::updateOrCreate(['pro_profile_id' => $p->id, 'council' => $d['council'], 'uf' => strtoupper($d['uf']), 'number' => $number], ['status' => 'pending', 'note' => null, 'verified_at' => null]);
        if ($file) {
            $this->storePrivate($p, 'license', $l->id, $file);
        }

        return $l;
    }

    /** Arquivo de conferência em disco privado (nunca público); apagado quando a equipe decide. */
    private function storePrivate(ProProfile $p, string $purpose, ?int $licenseId, UploadedFile $file): void
    {
        ProVerificationFile::where('pro_profile_id', $p->id)->where('purpose', $purpose)->where('license_id', $licenseId)->get()->each(fn ($f) => $this->dropFile($f));
        $path = $file->storeAs("pros-private/{$p->id}", Str::uuid().'.'.($file->guessExtension() ?: 'bin'), 'local');
        ProVerificationFile::create(['pro_profile_id' => $p->id, 'purpose' => $purpose, 'license_id' => $licenseId, 'path' => $path, 'mime' => $file->getMimeType() ?: 'application/octet-stream']);
    }

    public function dropFile(ProVerificationFile $f): void
    {
        Storage::disk('local')->delete($f->path);
        $f->delete();
    }

    public function saveService(ProProfile $p, array $d, ?ProService $s = null): ProService
    {
        $this->guardText($d['title'], 'Serviço');
        $this->guardText($d['description'] ?? null, 'Descrição');
        $max = (int) ($p->currentPlan()?->max_services ?? 5);
        if (! $s && ProService::where('pro_profile_id', $p->id)->count() >= $max) {
            throw new TrackingException('too_many_services', "Seu plano permite {$max} serviços com preço.", 422);
        }
        if (! empty($d['pro_category_id']) && ! $p->categories()->whereKey($d['pro_category_id'])->exists()) {
            throw new TrackingException('category_not_yours', 'Escolha um dos serviços do seu perfil.', 422);
        }
        $s ??= new ProService(['pro_profile_id' => $p->id, 'sort' => (int) ProService::where('pro_profile_id', $p->id)->max('sort') + 1]);
        $s->fill([
            'pro_category_id' => $d['pro_category_id'] ?? null, 'title' => $this->clean($d['title'], 100), 'description' => $this->clean($d['description'] ?? null, 600),
            'price_cents' => $d['price_cents'], 'price_type' => $d['price_type'] ?? 'fixed', 'unit' => $d['unit'] ?? 'servico', 'duration_minutes' => $d['duration_minutes'] ?? null,
            'bookable' => (bool) ($d['bookable'] ?? false) && ! empty($d['duration_minutes']), 'is_active' => (bool) ($d['is_active'] ?? true),
        ])->save();

        return $s;
    }

    /** Licença verificada exigida para o serviço regulamentado? */
    public function licensedFor(ProProfile $p, ProCategory $c): bool
    {
        $council = $c->council ?? $c->parent?->council;

        return ! $council || $p->licenses()->where('council', $council)->where('status', 'verified')->exists();
    }
}
