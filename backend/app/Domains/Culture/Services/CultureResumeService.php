<?php

namespace App\Domains\Culture\Services;

use App\Domains\Culture\Models\CultureActivity;
use App\Domains\Culture\Models\CultureCredential;
use App\Domains\Culture\Models\CultureMedia;
use App\Domains\Culture\Models\CultureProfile;
use App\Domains\Culture\Support\CultureCatalog;
use App\Domains\Culture\Support\ResumeCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Currículo do agente: formação, certificados, prêmios, editais e trajetória.
 * Tudo é declarado pelo próprio agente; o selo "conferido" só a equipe dá, depois de ver o documento.
 * Links só de sites oficiais (gov.br, edu.br, leg.br, jus.br, mp.br) ou das plataformas da lista fechada.
 */
class CultureResumeService
{
    public const OFFICIAL_SUFFIXES = ['gov.br', 'edu.br', 'leg.br', 'jus.br', 'mp.br', 'def.br', 'ebc.com.br'];

    public function __construct(private readonly CultureMediaService $media) {}

    /** Domínios aceitos: os oficiais + os que a equipe incluir (ex.: universidades com domínio próprio, como unb.br). @return list<string> */
    public function allowedSuffixes(): array
    {
        $extra = config('onibus.cultura.resume_extra_hosts', '');
        $extra = is_string($extra) ? explode(',', $extra) : (array) $extra;

        return array_values(array_unique(array_filter(array_map(fn ($x) => strtolower(trim((string) $x, " .\t")), [...self::OFFICIAL_SUFFIXES, ...$extra]))));
    }

    private function clean(?string $s, int $max): ?string
    {
        $s = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $s)) ?? '');

        return $s === '' ? null : Str::limit($s, $max, '');
    }

    private function text(?string $s, int $max, string $field): ?string
    {
        $s = $this->clean($s, $max);
        if ($s && ! CultureCatalog::textLinksOk($s)) {
            throw new TrackingException('link_in_text', "Tire o link do campo \"{$field}\": use o campo de link (só sites oficiais ou plataformas aceitas).", 422);
        }

        return $s;
    }

    /** Link de validação/registro: https de site oficial ou de plataforma da lista fechada. */
    public function url(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }
        if (! preg_match('~^https?://~i', $url)) {
            $url = 'https://'.$url;
        }
        $p = parse_url($url);
        $host = strtolower((string) ($p['host'] ?? ''));
        if (! $p || $host === '' || isset($p['user']) || isset($p['pass']) || filter_var($host, FILTER_VALIDATE_IP)) {
            throw new TrackingException('invalid_url', 'Link inválido.', 422);
        }
        $official = collect($this->allowedSuffixes())->contains(fn ($s) => $host === $s || str_ends_with($host, '.'.$s));
        if ($official) {
            return 'https://'.$host.($p['path'] ?? '').(isset($p['query']) ? '?'.$p['query'] : '');
        }
        if (CultureCatalog::detect($url)) {
            return preg_replace('~^http://~i', 'https://', $url);
        }
        throw new TrackingException('url_not_allowed', 'Aceitamos link de sites oficiais (gov.br, edu.br, leg.br, jus.br, mp.br) ou das plataformas da lista (YouTube, Spotify, Instagram…). Para outros, use o código de validação ou a foto do certificado.', 422);
    }

    private function period(?int $year, ?int $month, string $what): void
    {
        if ($year !== null && ($year < 1900 || $year > (int) now()->year + 1)) {
            throw new TrackingException('invalid_year', "Ano inválido em {$what}.", 422);
        }
        if ($month !== null && ($month < 1 || $month > 12)) {
            throw new TrackingException('invalid_month', "Mês inválido em {$what}.", 422);
        }
    }

    public function saveCredential(CultureProfile $p, array $d, ?CultureCredential $c = null): CultureCredential
    {
        if (! $c && CultureCredential::where('culture_profile_id', $p->id)->count() >= ResumeCatalog::MAX_CREDENTIALS) {
            throw new TrackingException('too_many', 'Limite de '.ResumeCatalog::MAX_CREDENTIALS.' itens de formação e prêmios.', 422);
        }
        $this->period($d['year'] ?? null, $d['month'] ?? null, 'formação/prêmio');
        $c ??= new CultureCredential(['culture_profile_id' => $p->id, 'sort' => (int) CultureCredential::where('culture_profile_id', $p->id)->max('sort') + 1]);
        $before = $c->exists ? $c->only(['type', 'title', 'issuer', 'year', 'level', 'credential_code', 'url']) : null;
        $c->fill([
            'type' => $d['type'], 'title' => $this->text($d['title'], 160, 'título'), 'issuer' => $this->text($d['issuer'] ?? null, 160, 'instituição'),
            'year' => $d['year'] ?? null, 'month' => $d['month'] ?? null, 'level' => $this->clean($d['level'] ?? null, 30),
            'credential_code' => $this->clean($d['credential_code'] ?? null, 80), 'url' => $this->url($d['url'] ?? null),
            'description' => $this->text($d['description'] ?? null, 600, 'descrição'),
        ]);
        // Mudou o que foi conferido? O selo cai e a equipe confere de novo.
        if ($before && $c->verified_at && $before != $c->only(array_keys($before))) {
            $c->verified_at = null;
            $c->verified_by = null;
        }
        $c->save();

        return $c->load('media');
    }

    public function deleteCredential(CultureCredential $c): void
    {
        if ($c->media_id && ($m = CultureMedia::find($c->media_id))) {
            $this->media->delete($m);
        }
        $c->delete();
    }

    public function saveActivity(CultureProfile $p, array $d, ?CultureActivity $a = null): CultureActivity
    {
        if (! $a && CultureActivity::where('culture_profile_id', $p->id)->count() >= ResumeCatalog::MAX_ACTIVITIES) {
            throw new TrackingException('too_many', 'Limite de '.ResumeCatalog::MAX_ACTIVITIES.' atividades.', 422);
        }
        $this->period($d['start_year'], $d['start_month'] ?? null, 'início');
        $current = ! empty($d['current']);
        if (! $current) {
            $this->period($d['end_year'] ?? null, $d['end_month'] ?? null, 'fim');
            $start = $d['start_year'] * 100 + ($d['start_month'] ?? 1);
            if (! empty($d['end_year']) && $d['end_year'] * 100 + ($d['end_month'] ?? 12) < $start) {
                throw new TrackingException('invalid_period', 'O fim não pode ser antes do início.', 422);
            }
        }
        $a ??= new CultureActivity(['culture_profile_id' => $p->id, 'sort' => 0]);
        $a->fill([
            'kind' => $d['kind'], 'title' => $this->text($d['title'], 160, 'título'), 'organization' => $this->text($d['organization'] ?? null, 160, 'onde / com quem'),
            'role' => $this->text($d['role'] ?? null, 120, 'função'), 'place' => $this->text($d['place'] ?? null, 120, 'local'), 'municipality_id' => $d['municipality_id'] ?? null,
            'start_year' => $d['start_year'], 'start_month' => $d['start_month'] ?? null,
            'end_year' => $current ? null : ($d['end_year'] ?? null), 'end_month' => $current ? null : ($d['end_month'] ?? null), 'current' => $current,
            'description' => $this->text($d['description'] ?? null, 1000, 'descrição'), 'url' => $this->url($d['url'] ?? null),
        ])->save();

        return $a->load('municipality');
    }

    /** Reordena os itens de uma seção do próprio perfil. */
    public function reorderCredentials(CultureProfile $p, array $ids): void
    {
        DB::transaction(function () use ($p, $ids) {
            foreach (array_values($ids) as $i => $id) {
                CultureCredential::where('culture_profile_id', $p->id)->whereKey($id)->update(['sort' => $i]);
            }
        });
    }

    /** Dados do currículo para o perfil público. */
    public function forProfile(CultureProfile $p): array
    {
        $creds = CultureCredential::where('culture_profile_id', $p->id)->with('media')->orderBy('sort')->orderByDesc('year')->get();
        $acts = CultureActivity::where('culture_profile_id', $p->id)->with('municipality:id,name,uf')
            ->orderByDesc('current')->orderByDescNullsLast('start_year')->orderByDescNullsLast('start_month')->orderBy('sort')->get();
        $sections = [];
        foreach (ResumeCatalog::SECTIONS as $key => $s) {
            $sections[] = ['key' => $key, 'label' => $s['label'], 'items' => $creds->whereIn('type', $s['types'])->map->toApiArray()->values()];
        }

        return ['credentials' => $sections, 'activities' => $acts->map->toApiArray()->values(), 'resume_counts' => $this->counts($p->id)];
    }

    /** Contagens para o topo do perfil e para a prévia de compartilhamento. */
    public function counts(int $profileId): array
    {
        $by = CultureCredential::where('culture_profile_id', $profileId)->select('type', DB::raw('count(*) as n'))->groupBy('type')->pluck('n', 'type');

        return [
            'awards' => (int) ($by['award'] ?? 0) + (int) ($by['recognition'] ?? 0),
            'diplomas' => (int) ($by['diploma'] ?? 0),
            'certificates' => (int) ($by['certificate'] ?? 0) + (int) ($by['course'] ?? 0),
            'grants' => (int) ($by['grant'] ?? 0),
            'activities' => CultureActivity::where('culture_profile_id', $profileId)->count(),
            'verified' => CultureCredential::where('culture_profile_id', $profileId)->whereNotNull('verified_at')->count(),
        ];
    }
}
