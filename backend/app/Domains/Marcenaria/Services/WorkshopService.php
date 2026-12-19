<?php

namespace App\Domains\Marcenaria\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Erp\ErpSetup;
use App\Domains\Marcenaria\Models\Offering;
use App\Domains\Marcenaria\Models\Plan;
use App\Domains\Marcenaria\Models\Specialty;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Cadastro da marcenaria/profissional, vitrine, especialidades, serviços e equipe (fase 1). */
class WorkshopService
{
    public function __construct(private readonly AuditLogger $audit, private readonly PlatformSettings $settings) {}

    private function uniqueSlug(string $name, ?int $ignore = null): string
    {
        $base = Str::slug(Str::limit($name, 60, '')) ?: 'marcenaria';
        if (in_array($base, McCatalog::RESERVED_SLUGS, true)) {
            $base .= '-marcenaria';
        }
        $slug = $base;
        $i = 2;
        while (Workshop::withTrashed()->where('slug', $slug)->when($ignore, fn ($q) => $q->whereKeyNot($ignore))->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    public function create(User $u, array $d): Workshop
    {
        if (WorkshopMember::where('user_id', $u->id)->where('role', 'owner')->count() >= 3) {
            throw new TrackingException('too_many_workshops', 'Cada conta pode ser dona de até 3 vitrines.', 422);
        }
        $city = Municipality::findOrFail($d['municipality_id']);

        return DB::transaction(function () use ($u, $d, $city) {
            $w = Workshop::create([
                'owner_user_id' => $u->id, 'kind' => $d['kind'], 'trade_name' => trim($d['trade_name']), 'slug' => $this->uniqueSlug($d['trade_name']),
                'municipality_id' => $city->id, 'lat' => $city->center_lat ? round((float) $city->center_lat, 3) : null, 'lng' => $city->center_lng ? round((float) $city->center_lng, 3) : null,
                'status' => 'draft', 'plan_slug' => Plan::where('price_cents', 0)->where('active', true)->orderBy('position')->value('slug') ?? 'gratis',
            ]);
            WorkshopMember::create(['workshop_id' => $w->id, 'user_id' => $u->id, 'role' => 'owner', 'status' => 'active']);
            ErpSetup::defaults($w->id); // Matriz + Depósito principal (ADR-073)
            $this->audit->log('marcenaria.workshop_created', $w, ['kind' => $w->kind], $u->id);

            return $w;
        });
    }

    public function update(Workshop $w, array $d, int $userId): Workshop
    {
        $data = collect($d)->only(['trade_name', 'legal_name', 'tagline', 'about', 'public_email', 'website', 'instagram', 'neighborhood', 'service_radius_km', 'service_municipalities',
            'avg_production_days', 'price_from_cents', 'warranty_policy', 'payment_terms', 'accepting_orders', 'next_available_on', 'kind'])->all();
        foreach (['about', 'warranty_policy', 'payment_terms', 'tagline'] as $k) {
            if (isset($data[$k])) {
                $data[$k] = trim(strip_tags((string) $data[$k]));
            }
        }
        if (isset($data['instagram'])) {
            $data['instagram'] = ltrim(preg_replace('#^https?://(www\.)?instagram\.com/#i', '', trim($data['instagram'])) ?? '', '@/') ?: null;
            if ($data['instagram'] && ! preg_match('/^[A-Za-z0-9._]{1,30}$/', $data['instagram'])) {
                throw new TrackingException('invalid_instagram', 'Instagram inválido: use só o @usuario.', 422);
            }
        }
        if (! empty($data['website']) && ! preg_match('#^https://#i', $data['website'])) {
            throw new TrackingException('invalid_website', 'O site precisa começar com https://', 422);
        }
        if (array_key_exists('document', $d)) {
            $this->setDocument($data, $d['document'] ?? null, $d['document_type'] ?? null);
        }
        foreach (['phone', 'whatsapp'] as $k) {
            if (array_key_exists($k, $d)) {
                $digits = preg_replace('/\D/', '', (string) $d[$k]) ?? '';
                if ($digits !== '' && (strlen($digits) < 10 || strlen($digits) > 13)) {
                    throw new TrackingException('invalid_phone', 'Informe o telefone com DDD.', 422);
                }
                $data[$k] = $digits ?: null;
            }
        }
        if (array_key_exists('address', $d)) {
            $data['address'] = $d['address'] ? mb_substr(trim(strip_tags($d['address'])), 0, 300) : null;
        }
        if (! empty($d['municipality_id']) && (int) $d['municipality_id'] !== $w->municipality_id) {
            $city = Municipality::findOrFail($d['municipality_id']);
            $data['municipality_id'] = $city->id;
            $data['lat'] = $city->center_lat ? round((float) $city->center_lat, 3) : null;
            $data['lng'] = $city->center_lng ? round((float) $city->center_lng, 3) : null;
        }
        // Ponto aproximado informado pelo GPS: guardado com ~1 km de precisão (a vitrine não expõe endereço)
        if (isset($d['lat'], $d['lng'])) {
            $data['lat'] = round((float) $d['lat'], 2);
            $data['lng'] = round((float) $d['lng'], 2);
        }
        if (isset($data['trade_name']) && trim($data['trade_name']) !== $w->trade_name && $w->status === 'draft') {
            $data['slug'] = $this->uniqueSlug($data['trade_name'], $w->id);
        }
        if (isset($d['service_municipalities'])) {
            $data['service_municipalities'] = Municipality::whereIn('id', array_slice(array_map('intval', (array) $d['service_municipalities']), 0, 60))->pluck('id')->all();
        }
        $w->update($data);
        if (isset($d['specialties'])) {
            $w->specialties()->sync(Specialty::whereIn('slug', (array) $d['specialties'])->limit(12)->pluck('id'));
        }
        $this->audit->log('marcenaria.workshop_updated', $w, ['fields' => array_keys($data)], $userId);

        return $w->refresh();
    }

    private function setDocument(array &$data, ?string $doc, ?string $type): void
    {
        $digits = preg_replace('/\D/', '', (string) $doc) ?? '';
        if ($digits === '') {
            $data += ['document' => null, 'document_type' => null, 'document_masked' => null];

            return;
        }
        $type = $type ?: (strlen($digits) === 14 ? 'cnpj' : 'cpf');
        $ok = $type === 'cnpj' ? McCatalog::validCnpj($digits) : McCatalog::validCpf($digits);
        if (! $ok) {
            throw new TrackingException('invalid_document', $type === 'cnpj' ? 'CNPJ inválido.' : 'CPF inválido.', 422);
        }
        $data['document'] = $digits;
        $data['document_type'] = $type;
        $data['document_masked'] = McCatalog::maskDocument($type, $digits);
    }

    /** O que falta para publicar a vitrine. */
    public function checklist(Workshop $w): array
    {
        return [
            'trade_name' => (bool) $w->trade_name,
            'about' => mb_strlen((string) $w->about) >= 40,
            'city' => (bool) $w->municipality_id,
            'specialties' => $w->specialties()->exists(),
            'logo' => (bool) $w->logo_media_id,
            'portfolio' => $w->portfolios()->where('status', 'published')->exists(),
            'contact' => (bool) $w->whatsapp || (bool) $w->phone,
        ];
    }

    public function submit(Workshop $w, int $userId): Workshop
    {
        $missing = array_keys(array_filter($this->checklist($w), fn ($ok) => ! $ok));
        if ($missing) {
            throw new TrackingException('incomplete', 'Para publicar falta: '.implode(', ', $missing).'.', 422);
        }
        if (! in_array($w->status, ['draft', 'pending'], true)) {
            throw new TrackingException('already_public', 'Sua vitrine já está publicada.', 422);
        }
        $review = $this->settings->bool('workshop_review_required', true);
        $w->update(['status' => $review ? 'pending' : 'active', 'review_note' => null]);
        $this->audit->log('marcenaria.workshop_submitted', $w, ['review' => $review], $userId);

        return $w;
    }

    public function saveOffering(Workshop $w, array $d, ?Offering $o = null): Offering
    {
        $data = ['name' => trim($d['name']), 'description' => isset($d['description']) ? trim(strip_tags($d['description'])) : null,
            'price_from_cents' => $d['price_from_cents'] ?? null, 'unit' => $d['unit'] ?? null, 'active' => (bool) ($d['active'] ?? true), 'position' => (int) ($d['position'] ?? 0)];
        if ($o) {
            $o->update($data);

            return $o;
        }
        if ($w->offerings()->count() >= 40) {
            throw new TrackingException('too_many', 'Limite de 40 serviços.', 422);
        }

        return $w->offerings()->create($data);
    }

    // ------------------------------------------------------------------ equipe

    /** Convida por e-mail: o convite vale 7 dias; o convidado aceita logado com a conta Google desse e-mail. */
    public function invite(Workshop $w, string $email, string $role, int $byUserId): array
    {
        if ($role === 'owner' || ! isset(McCatalog::MEMBER_ROLES[$role])) {
            throw new TrackingException('invalid_role', 'Papel inválido.', 422);
        }
        $email = mb_strtolower(trim($email));
        $existing = User::whereRaw('LOWER(email) = ?', [$email])->first();
        if ($existing && WorkshopMember::where('workshop_id', $w->id)->where('user_id', $existing->id)->where('status', 'active')->exists()) {
            throw new TrackingException('already_member', 'Essa pessoa já faz parte da equipe.', 422);
        }
        if (WorkshopMember::where('workshop_id', $w->id)->count() >= 50) {
            throw new TrackingException('too_many', 'Limite de 50 pessoas na equipe.', 422);
        }
        $token = Str::random(40);
        $m = WorkshopMember::create(['workshop_id' => $w->id, 'user_id' => null, 'role' => $role, 'status' => 'invited', 'invited_email' => $email,
            'invite_token_hash' => hash('sha256', $token), 'invite_expires_at' => now()->addDays(7)]);
        $this->audit->log('marcenaria.member_invited', $w, ['member_id' => $m->id, 'role' => $role], $byUserId);

        return ['member' => $m, 'token' => $token, 'url' => rtrim((string) config('onibus.marceneiro_frontend_url'), '/').'/convite/'.$token];
    }

    public function acceptInvite(User $u, string $token): WorkshopMember
    {
        $m = WorkshopMember::where('invite_token_hash', hash('sha256', $token))->where('status', 'invited')->first();
        if (! $m || ($m->invite_expires_at && $m->invite_expires_at->isPast())) {
            throw new TrackingException('invalid_invite', 'Convite inválido ou vencido. Peça um novo.', 404);
        }
        if ($m->invited_email && mb_strtolower((string) $u->email) !== $m->invited_email) {
            throw new TrackingException('invite_email', 'Este convite foi enviado para outro e-mail. Entre com a conta Google certa.', 403);
        }

        return DB::transaction(function () use ($u, $m) {
            WorkshopMember::where('workshop_id', $m->workshop_id)->where('user_id', $u->id)->where('id', '!=', $m->id)->delete();
            $m->update(['user_id' => $u->id, 'status' => 'active', 'invite_token_hash' => null, 'invite_expires_at' => null]);
            $this->audit->log('marcenaria.member_joined', $m->workshop, ['member_id' => $m->id], $u->id);

            return $m;
        });
    }

    public function changeRole(WorkshopMember $actor, WorkshopMember $target, string $role): void
    {
        if ($target->role === 'owner' || $role === 'owner' || ! isset(McCatalog::MEMBER_ROLES[$role])) {
            throw new TrackingException('invalid_role', 'Não é possível mudar o dono por aqui.', 422);
        }
        if ($actor->role !== 'owner' && $role === 'manager') {
            throw new TrackingException('forbidden', 'Só o dono promove alguém a gerente.', 403);
        }
        $target->update(['role' => $role]);
        $this->audit->log('marcenaria.member_role', $target->workshop, ['member_id' => $target->id, 'role' => $role], $actor->user_id);
    }

    public function remove(WorkshopMember $actor, WorkshopMember $target): void
    {
        if ($target->role === 'owner') {
            throw new TrackingException('owner', 'O dono não pode ser removido.', 422);
        }
        if ($actor->role !== 'owner' && $target->role === 'manager') {
            throw new TrackingException('forbidden', 'Só o dono remove um gerente.', 403);
        }
        $target->delete();
        $this->audit->log('marcenaria.member_removed', $target->workshop, ['member_id' => $target->id], $actor->user_id);
    }

    /** Dados completos para o painel (inclui contato e documento descriptografados para a própria equipe). */
    public function panelView(Workshop $w): array
    {
        $w->loadMissing(['municipality', 'specialties', 'logo', 'cover', 'offerings']);

        return $w->card() + [
            'status' => $w->status, 'review_note' => $w->review_note, 'legal_name' => $w->legal_name, 'document_type' => $w->document_type, 'document_masked' => $w->document_masked,
            'about' => $w->about, 'phone' => $w->phone, 'whatsapp' => $w->whatsapp, 'public_email' => $w->public_email, 'website' => $w->website, 'instagram' => $w->instagram,
            'address' => $w->address, 'service_radius_km' => $w->service_radius_km, 'service_municipalities' => $w->service_municipalities ?? [],
            'warranty_policy' => $w->warranty_policy, 'payment_terms' => $w->payment_terms, 'plan_slug' => $w->plan_slug, 'views' => $w->views,
            'specialty_slugs' => $w->specialties->pluck('slug'), 'offerings' => $w->offerings->sortBy('position')->values(),
            'checklist' => $this->checklist($w), 'lat' => $w->lat, 'lng' => $w->lng,
        ];
    }
}
