<?php

namespace App\Domains\Culture\Services;

use App\Domains\Culture\Models\CultureLink;
use App\Domains\Culture\Models\CultureMember;
use App\Domains\Culture\Models\CultureProfile;
use App\Domains\Culture\Support\CultureCatalog;
use App\Domains\Identity\Models\User;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Participante da rede (16+), perfil de artista, links/plataformas e cachê "a partir de". */
class CultureProfileService
{
    private function fail(string $code, string $msg, int $status = 422): never
    {
        throw new TrackingException($code, $msg, $status);
    }

    public function member(User $u): ?CultureMember
    {
        return CultureMember::find($u->id);
    }

    public function requireMember(User $u): CultureMember
    {
        $m = $this->member($u);
        if (! $m) {
            $this->fail('member_required', 'Entre na rede da Cultura da Quebrada (16 anos ou mais) para continuar.', 409);
        }
        if ($m->banned_at) {
            $this->fail('banned', 'Sua participação na Cultura da Quebrada foi suspensa pela moderação.', 403);
        }

        return $m;
    }

    public function requireAdult(User $u, string $what): CultureMember
    {
        $m = $this->requireMember($u);
        if (! $m->adult()) {
            $this->fail('adult_required', "{$what} é só para maiores de 18 anos.", 403);
        }

        return $m;
    }

    public function saveMember(User $u, array $d): CultureMember
    {
        $m = $this->member($u);
        if (! $m) {
            if (empty($d['accept_terms']) || ! in_array($d['age_band'] ?? null, ['16-17', '18+'], true)) {
                $this->fail('terms_required', 'Informe sua faixa de idade (16 anos ou mais) e aceite as regras da rede.', 403);
            }

            return CultureMember::create(['user_id' => $u->id, 'display_name' => Str::limit(strip_tags($d['display_name']), 60, ''), 'age_band' => $d['age_band'],
                'municipality_id' => $d['municipality_id'] ?? null, 'terms_accepted_at' => now()]);
        }
        // A faixa de idade só sobe (16-17 -> 18+), nunca desce
        $band = ($d['age_band'] ?? null) === '18+' ? '18+' : $m->age_band;
        $m->update(['display_name' => Str::limit(strip_tags($d['display_name']), 60, ''), 'municipality_id' => $d['municipality_id'] ?? null, 'age_band' => $band]);

        return $m;
    }

    public function saveProfile(User $u, array $d): CultureProfile
    {
        $member = $this->requireMember($u);
        $p = CultureProfile::where('user_id', $u->id)->first() ?? new CultureProfile(['user_id' => $u->id]);
        if ($p->status === 'suspended') {
            $this->fail('suspended', 'Este perfil foi suspenso pela moderação.', 403);
        }
        $p->fill([
            'kind' => $d['kind'],
            'name' => Str::limit(trim(strip_tags($d['name'])), 80, ''),
            'headline' => isset($d['headline']) ? Str::limit(trim(strip_tags($d['headline'])), 140, '') : null,
            'bio' => isset($d['bio']) ? Str::limit(trim(strip_tags($d['bio'])), 3000, '') : null,
            'tags' => array_values(array_slice(array_intersect($d['tags'] ?? [], array_keys(CultureCatalog::TAGS)), 0, 8)),
            'occupations' => array_values(array_slice(array_diff(array_intersect($d['occupations'] ?? [], array_keys(CultureCatalog::KINDS)), [$d['kind']]), 0, 4)),
            'members' => collect($d['members'] ?? [])->take(20)->map(fn ($x) => ['name' => Str::limit(strip_tags((string) ($x['name'] ?? '')), 60, ''), 'role' => Str::limit(strip_tags((string) ($x['role'] ?? '')), 60, '')])
                ->filter(fn ($x) => $x['name'] !== '')->values()->all(),
            'since_year' => $d['since_year'] ?? null,
            'municipality_id' => $d['municipality_id'] ?? null,
            'administrative_region_id' => $d['administrative_region_id'] ?? null,
        ]);
        // Segmento cultural (padrão PNAB/MinC): o primeiro é o principal; sem escolha, vem da atuação
        $segs = array_values(array_unique(array_intersect($d['segments'] ?? [], array_keys(CultureCatalog::SEGMENTS))));
        if (! $segs) {
            $segs = [CultureCatalog::KIND_SEGMENT[$p->kind] ?? 'outros'];
        }
        $p->segments = array_slice($segs, 0, 4);
        $p->segment = $p->segments[0];
        // Cachê: só maior de 18 que faz show. Valor é do artista, nunca do sistema.
        $performer = (bool) array_intersect([$p->kind, ...($p->occupations ?? [])], CultureCatalog::PERFORMERS);
        if (! empty($d['available_for_hire']) && (! $member->adult() || ! $performer)) {
            $this->fail('hire_not_allowed', $performer ? 'Receber pedidos de show e mostrar cachê é só para maiores de 18 anos.' : 'Cachê e pedidos de show são para quem se apresenta (banda, músico, DJ, dança…).');
        }
        $from = $d['fee_from_cents'] ?? null;
        $to = $d['fee_to_cents'] ?? null;
        if ($to !== null && $from !== null && $to < $from) {
            $this->fail('invalid_fee', 'O cachê máximo precisa ser maior que o "a partir de".');
        }
        // Ponto no mapa da cultura: só com consentimento, arredondado (~1 km). Sem consentimento, apaga.
        if (array_key_exists('geo_consent', $d)) {
            $ok = ! empty($d['geo_consent']) && isset($d['lat'], $d['lng']);
            $p->lat = $ok ? round((float) $d['lat'], 2) : null;
            $p->lng = $ok ? round((float) $d['lng'], 2) : null;
            $p->geo_source = $ok ? ($d['geo_source'] ?? 'pin') : null;
            $p->geo_consent_at = $ok ? ($p->geo_consent_at ?? now()) : null;
        }
        $p->available_for_hire = (bool) ($d['available_for_hire'] ?? false);
        $p->fee_from_cents = $p->available_for_hire ? $from : null;
        $p->fee_to_cents = $p->available_for_hire ? $to : null;
        $p->fee_notes = $p->available_for_hire && isset($d['fee_notes']) ? Str::limit(strip_tags($d['fee_notes']), 200, '') : null;
        if (! $p->exists) {
            $p->slug = $this->uniqueSlug($d['slug'] ?? $p->name);
        } elseif (! empty($d['slug']) && CultureCatalog::slug($d['slug']) !== $p->slug) {
            $p->slug = $this->uniqueSlug($d['slug'], $p->id);
        }
        $p->save();

        return $p;
    }

    private function uniqueSlug(string $base, ?int $ignore = null): string
    {
        $s = CultureCatalog::slug($base);
        $reserved = ['admin', 'api', 'facets', 'entrar', 'painel', 'grupos', 'agenda', 'artistas', 'feed', 'incentivo', 'projetos', 'daquebrada', 'cultura'];
        $try = in_array($s, $reserved, true) ? "{$s}-arte" : $s;
        $i = 2;
        while (CultureProfile::where('slug', $try)->when($ignore, fn ($q) => $q->where('id', '!=', $ignore))->exists()) {
            $try = "{$s}-{$i}";
            $i++;
        }

        return $try;
    }

    /** Substitui a lista de links (quantos o artista quiser, até o limite técnico). */
    public function saveLinks(CultureProfile $p, array $links): array
    {
        $max = (int) config('onibus.cultura.max_links');
        if (count($links) > $max) {
            $this->fail('too_many_links', "Até {$max} links.");
        }
        $clean = [];
        foreach (array_values($links) as $i => $l) {
            $url = CultureCatalog::normalizeUrl((string) ($l['platform'] ?? ''), (string) ($l['url'] ?? ''));
            if (! $url) {
                $label = CultureCatalog::PLATFORMS[$l['platform'] ?? '']['0'] ?? 'essa plataforma';
                $this->fail('invalid_link', "O link ".($i + 1)." não parece ser do {$label}. Cole o endereço completo do seu perfil ou obra.");
            }
            $clean[] = ['culture_profile_id' => $p->id, 'platform' => $l['platform'], 'url' => $url, 'position' => $i, 'featured' => (bool) ($l['featured'] ?? false)];
        }
        DB::transaction(function () use ($p, $clean) {
            CultureLink::where('culture_profile_id', $p->id)->delete();
            foreach ($clean as $row) {
                CultureLink::create($row);
            }
        });

        return $p->links()->get()->map->toApiArray()->all();
    }
}
