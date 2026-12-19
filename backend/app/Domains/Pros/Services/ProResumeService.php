<?php

namespace App\Domains\Pros\Services;

use App\Domains\Pros\Models\ProCredential;
use App\Domains\Pros\Models\ProExperience;
use App\Domains\Pros\Models\ProOrder;
use App\Domains\Pros\Models\ProProfile;
use App\Domains\Pros\Support\ProCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Currículo do profissional e linha do tempo (ADR-052).
 * Linha do tempo = vida profissional declarada (experiências, certificados) + o que a plataforma comprova
 * (entrada, selo de documento, registro no conselho conferido, cada serviço concluído e confirmado pelo
 * cliente, marcos de 1/10/25/50/100… serviços). Do serviço feito aparecem só o serviço, a cidade, a data e a
 * avaliação visível — nunca o nome do cliente, o endereço ou o valor.
 */
class ProResumeService
{
    public const MAX_CREDENTIALS = 60;

    public const MAX_EXPERIENCES = 40;

    public const MILESTONES = [1, 10, 25, 50, 100, 250, 500, 1000];

    public function __construct(private readonly ProProfileService $profiles, private readonly ProMediaService $media) {}

    private function clean(?string $s, int $max): ?string
    {
        $s = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $s)) ?? '');

        return $s === '' ? null : mb_substr($s, 0, $max);
    }

    private function period(?int $year, ?int $month, string $what): void
    {
        $max = (int) now()->year + 1;
        if ($year !== null && ($year < 1950 || $year > $max)) {
            throw new TrackingException('invalid_period', "Ano inválido em {$what}.", 422);
        }
        if ($month !== null && ($month < 1 || $month > 12)) {
            throw new TrackingException('invalid_period', "Mês inválido em {$what}.", 422);
        }
    }

    public function saveCredential(ProProfile $p, array $d, ?UploadedFile $photo, ?ProCredential $c = null): ProCredential
    {
        if (! $c && $p->credentials()->count() >= self::MAX_CREDENTIALS) {
            throw new TrackingException('too_many', 'Limite de '.self::MAX_CREDENTIALS.' certificados. Apague os antigos ou repetidos.', 422);
        }
        $this->period($d['year'] ?? null, $d['month'] ?? null, 'certificado');
        foreach (['title' => 'Nome do certificado', 'issuer' => 'Instituição', 'description' => 'Descrição', 'credential_code' => 'Código'] as $k => $label) {
            $this->profiles->guardText($d[$k] ?? null, $label);
        }
        $data = [
            'type' => $d['type'], 'title' => $this->clean($d['title'], 160), 'issuer' => $this->clean($d['issuer'] ?? null, 160),
            'year' => (int) $d['year'], 'month' => $d['month'] ?? null, 'hours' => $d['hours'] ?? null, 'valid_until' => $d['valid_until'] ?? null,
            'credential_code' => $this->clean($d['credential_code'] ?? null, 80), 'description' => $this->clean($d['description'] ?? null, 600),
        ];

        return DB::transaction(function () use ($p, $c, $data, $photo, $d) {
            if ($c) {
                // Mudou o que o certificado diz: perde o "conferido" até a moderação ver de novo
                $changed = collect(['type', 'title', 'issuer', 'year', 'credential_code'])->contains(fn ($k) => (string) $c->{$k} !== (string) $data[$k]);
                $c->fill($data + ($changed || $photo ? ['verified_at' => null, 'verified_by' => null] : []))->save();
            } else {
                $c = $p->credentials()->create($data + ['sort' => (int) $p->credentials()->max('sort') + 1]);
            }
            if ($photo || ! empty($d['remove_photo'])) {
                $old = $c->media;
                $c->update(['media_id' => null]);
                if ($old) {
                    $this->media->delete($old);
                }
            }
            if ($photo) {
                $m = $this->media->upload('profile', $p->id, 'certificate', $photo, mb_substr($data['title'], 0, 160));
                $c->update(['media_id' => $m->id]);
            }

            return $c->refresh()->load('media');
        });
    }

    public function deleteCredential(ProCredential $c): void
    {
        DB::transaction(function () use ($c) {
            $m = $c->media;
            $c->delete();
            if ($m) {
                $this->media->delete($m);
            }
        });
    }

    public function saveExperience(ProProfile $p, array $d, ?ProExperience $e = null): ProExperience
    {
        if (! $e && $p->experiences()->count() >= self::MAX_EXPERIENCES) {
            throw new TrackingException('too_many', 'Limite de '.self::MAX_EXPERIENCES.' experiências.', 422);
        }
        $current = ! empty($d['current']);
        $this->period($d['start_year'], $d['start_month'] ?? null, 'início');
        if (! $current) {
            $this->period($d['end_year'] ?? null, $d['end_month'] ?? null, 'fim');
            if (! empty($d['end_year']) && ($d['end_year'] * 100 + ($d['end_month'] ?? 12)) < ($d['start_year'] * 100 + ($d['start_month'] ?? 1))) {
                throw new TrackingException('invalid_period', 'O fim não pode ser antes do início.', 422);
            }
        }
        foreach (['title' => 'Cargo / função', 'organization' => 'Empresa / lugar', 'description' => 'O que você fazia'] as $k => $label) {
            $this->profiles->guardText($d[$k] ?? null, $label);
        }
        $data = [
            'kind' => $d['kind'], 'title' => $this->clean($d['title'], 120), 'organization' => $this->clean($d['organization'] ?? null, 160),
            'municipality_id' => $d['municipality_id'] ?? null, 'start_year' => (int) $d['start_year'], 'start_month' => $d['start_month'] ?? null,
            'end_year' => $current ? null : ($d['end_year'] ?? null), 'end_month' => $current ? null : ($d['end_month'] ?? null), 'current' => $current,
            'description' => $this->clean($d['description'] ?? null, 1000),
        ];
        if ($e) {
            $e->update($data);

            return $e->refresh();
        }

        return $p->experiences()->create($data);
    }

    /** Currículo (para o perfil público e o painel). */
    public function forProfile(ProProfile $p, bool $owner = false): array
    {
        $creds = $p->credentials()->with('media')->orderByDesc('year')->orderByDesc('month')->orderBy('sort')->get();
        $exps = $p->experiences()->with('municipality')->orderByDesc('current')->orderByDescNullsLast('start_year')->orderByDescNullsLast('start_month')->get();

        return [
            'credentials' => $creds->map(fn ($c) => $c->card($owner))->values(),
            'experiences' => $exps->map->card()->values(),
            'counts' => $this->counts($p),
        ];
    }

    public function counts(ProProfile $p): array
    {
        $years = ProExperience::where('pro_profile_id', $p->id)->where('kind', '!=', 'education')->min('start_year');

        return [
            'credentials' => ProCredential::where('pro_profile_id', $p->id)->count(),
            'credentials_verified' => ProCredential::where('pro_profile_id', $p->id)->whereNotNull('verified_at')->count(),
            'experiences' => ProExperience::where('pro_profile_id', $p->id)->count(),
            'platform_jobs' => (int) $p->jobs_done,
            'career_since' => $years ? (int) $years : null,
        ];
    }

    /** Nome público de um serviço feito: preço fixo → título do serviço; pedido → serviço do catálogo. */
    private function jobLabel(ProOrder $o): string
    {
        return $o->service?->title ?? $o->request?->category?->name ?? $o->profile?->mainCategory?->name ?? 'Serviço contratado pela plataforma';
    }

    /**
     * Linha do tempo, do mais recente para o mais antigo. $owner = o próprio profissional (vê também os
     * serviços que tirou do público, marcados como ocultos).
     */
    public function timeline(ProProfile $p, int $page = 1, int $per = 25, bool $owner = false, string $filter = 'all'): array
    {
        $items = collect();
        $want = fn (string $g) => $filter === 'all' || $filter === $g;

        if ($want('platform')) {
            $orders = ProOrder::with(['service', 'request.category', 'municipality', 'review'])
                ->where('pro_profile_id', $p->id)->where('status', 'done')
                ->orderBy(DB::raw('COALESCE(client_done_at, updated_at)'))->limit(2000)->get();
            $n = 0;
            foreach ($orders as $o) {
                $n++;
                $at = $o->client_done_at ?? $o->updated_at;
                if (in_array($n, self::MILESTONES, true)) {
                    $items->push(['type' => 'milestone', 'group' => 'platform', 'at' => $at->toIso8601String(), 'sort' => $at->format('YmdHis').'9',
                        'title' => $n === 1 ? 'Primeiro serviço feito pela plataforma' : "{$n} serviços feitos pela plataforma", 'subtitle' => null]);
                }
                if (! $o->in_history && ! $owner) {
                    continue;
                }
                $rev = $o->review && $o->review->status === 'visible' ? $o->review : null;
                $items->push([
                    'type' => 'job', 'group' => 'platform', 'id' => $o->id, 'at' => $at->toIso8601String(), 'sort' => $at->format('YmdHis').'5',
                    'title' => $this->jobLabel($o), 'subtitle' => $o->municipality ? "{$o->municipality->name} - {$o->municipality->uf}" : null,
                    'confirmed' => true, 'source' => $o->source, 'hidden' => ! $o->in_history,
                    'rating' => $rev?->rating, 'comment' => $rev?->comment ? mb_substr($rev->comment, 0, 280) : null, 'would_hire_again' => $rev?->would_hire_again,
                ]);
            }
        }
        if ($want('platform')) {
            $items->push(['type' => 'joined', 'group' => 'platform', 'at' => $p->created_at->toIso8601String(), 'sort' => $p->created_at->format('YmdHis').'0',
                'title' => 'Entrou no Profissionais da Quebrada', 'subtitle' => null]);
            if ($p->document_status === 'verified' && $p->document_verified_at) {
                $items->push(['type' => 'verified', 'group' => 'platform', 'at' => $p->document_verified_at->toIso8601String(), 'sort' => $p->document_verified_at->format('YmdHis').'1',
                    'title' => 'Documento conferido pela equipe', 'subtitle' => 'Selo de verificado']);
            }
            foreach ($p->licenses()->where('status', 'verified')->whereNotNull('verified_at')->get() as $l) {
                $items->push(['type' => 'license', 'group' => 'platform', 'at' => $l->verified_at->toIso8601String(), 'sort' => $l->verified_at->format('YmdHis').'1',
                    'title' => 'Registro profissional conferido: '.(ProCatalog::COUNCILS[$l->council] ?? $l->council), 'subtitle' => $l->uf]);
            }
        }
        if ($want('career')) {
            foreach ($p->experiences()->with('municipality')->get() as $e) {
                $items->push(['type' => 'experience', 'group' => 'career', 'id' => $e->id, 'sort' => sprintf('%04d%02d010000004', $e->start_year, $e->start_month ?? 1),
                    'at' => sprintf('%04d-%02d', $e->start_year, $e->start_month ?? 1), ...$e->card()]);
            }
        }
        if ($want('credentials')) {
            foreach ($p->credentials()->with('media')->get() as $c) {
                $items->push(['type' => 'credential', 'group' => 'credentials', 'id' => $c->id, 'sort' => sprintf('%04d%02d010000003', $c->year, $c->month ?? 1),
                    'at' => sprintf('%04d-%02d', $c->year, $c->month ?? 1), ...$c->card($owner)]);
            }
        }

        $sorted = $items->sortByDesc('sort')->values();
        $total = $sorted->count();

        return [
            'data' => $sorted->forPage($page, $per)->map(fn ($x) => collect($x)->except('sort')->all())->values(),
            'meta' => ['total' => $total, 'page' => $page, 'last_page' => max(1, (int) ceil($total / $per)), 'counts' => $this->counts($p)],
        ];
    }
}
