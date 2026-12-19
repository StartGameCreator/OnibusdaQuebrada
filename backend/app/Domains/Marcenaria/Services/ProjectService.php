<?php

namespace App\Domains\Marcenaria\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Engine\NarrativeInterpreter;
use App\Domains\Marcenaria\Engine\ParametricEngine;
use App\Domains\Marcenaria\Models\FurnitureTemplate;
use App\Domains\Marcenaria\Models\HardwareItem;
use App\Domains\Marcenaria\Models\ParametricRule;
use App\Domains\Marcenaria\Models\Project;
use App\Domains\Marcenaria\Models\ProjectAssembly;
use App\Domains\Marcenaria\Models\ProjectComponent;
use App\Domains\Marcenaria\Models\ProjectHardware;
use App\Domains\Marcenaria\Models\ProjectModule;
use App\Domains\Marcenaria\Models\ProjectRequirement;
use App\Domains\Marcenaria\Models\ProjectVersion;
use App\Domains\Marcenaria\Models\QuoteRequest;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Projetos (ADR-064): versões imutáveis, requisitos com origem/confiança/validação, geração pelo motor paramétrico
 * e máquina de estados com travas (nada sai de "preliminar" sem validação técnica; produção só validado e pago).
 */
class ProjectService
{
    /** Transições permitidas nesta fase (as de orçamento/pagamento/produção entram nas fases 4–5). */
    private const TRANSITIONS = [
        'draft' => ['awaiting_info', 'preliminary', 'cancelled'],
        'awaiting_info' => ['preliminary', 'cancelled'],
        'preliminary' => ['awaiting_info', 'awaiting_validation', 'cancelled'],
        'awaiting_validation' => ['preliminary', 'cancelled'],
    ];

    /** Chaves de requisito que viram medidas e precisam de confirmação explícita. */
    public const DIMENSION_KEYS = ['width', 'height', 'depth', 'wall_width', 'ceiling_height'];

    public function __construct(private readonly AuditLogger $audit, private readonly ParametricEngine $engine) {}

    public function create(Workshop $w, User $by, array $d): Project
    {
        $customer = $by->id;
        $narrative = $d['narrative'] ?? null;
        $category = $d['category'] ?? null;
        if (! empty($d['quote_request_id'])) {
            $qr = QuoteRequest::where('workshop_id', $w->id)->findOrFail($d['quote_request_id']);
            $customer = $qr->customer_user_id;
            $narrative ??= $qr->description;
            $category ??= $qr->category;
        }

        return DB::transaction(function () use ($w, $by, $d, $customer, $narrative, $category) {
            $p = Project::create(['code' => 'MC-'.strtoupper(Str::random(8)), 'customer_user_id' => $customer, 'workshop_id' => $w->id, 'title' => $d['title'],
                'category' => $category, 'status' => 'draft', 'narrative' => $narrative, 'is_preliminary' => true]);
            $v = ProjectVersion::create(['project_id' => $p->id, 'number' => 1, 'created_by_user_id' => $by->id, 'source' => 'editor',
                'snapshot' => ['modules' => [], 'rules' => [], 'result' => null], 'engine_version' => ParametricEngine::VERSION]);
            $p->update(['current_version_id' => $v->id]);
            if (! empty($d['quote_request_id'])) {
                QuoteRequest::whereKey($d['quote_request_id'])->update(['project_id' => $p->id]);
            }
            $this->audit->log('marcenaria.project_created', $p, ['workshop_id' => $w->id], $by->id);

            return $p;
        });
    }

    /** Regras construtivas da marcenaria (mc_parametric_rules com chave de Rules::DEFAULTS). */
    public function workshopRules(int $workshopId): array
    {
        return ParametricRule::where('workshop_id', $workshopId)->whereNull('template_id')->get()
            ->mapWithKeys(fn ($r) => [$r->key => $r->params['value'] ?? null])->filter(fn ($v) => $v !== null)->all();
    }

    /**
     * Interpreta a narrativa por regras e, se pedido, pela IA (MarcenariaAi). Os requisitos entram numa versão nova,
     * todos "pendentes". Se o projeto ainda não tem módulos, os módulos sugeridos (só com medidas extraídas) entram no rascunho.
     */
    public function interpret(Project $p, User $by, ?array $ai = null): array
    {
        if (! trim((string) $p->narrative)) {
            throw new TrackingException('no_narrative', 'Escreva ou cole a descrição do cliente antes de interpretar.', 422);
        }
        $rules = (new NarrativeInterpreter)->interpret($p->narrative);
        $reqs = $rules['requirements'];
        $questions = $rules['questions'];
        $discarded = [];
        if ($ai) {
            foreach ($ai['requirements'] as $r) {
                $dup = false;
                foreach ($reqs as $x) {
                    if ($x['key'] === $r['key'] && $x['value'] === $r['value']) {
                        $dup = true;
                    }
                }
                if (! $dup) {
                    $reqs[] = $r;
                }
            }
            $questions = array_values(array_unique([...$questions, ...$ai['questions']]));
            $discarded = $ai['discarded'];
        }

        $cur = $p->currentVersion;
        $snap = $cur->snapshot;
        if (empty($snap['modules']) && $rules['suggested_modules']) {
            $snap['modules'] = array_map(fn ($m) => ['template' => $m['template'], 'label' => null, 'params' => $m['params']], $rules['suggested_modules']);
            $snap['result'] = null;
        }
        $v = $this->newVersion($p, $by, 'ai', $snap, 'Interpretação da descrição', copyRequirements: false);
        foreach ($reqs as $r) {
            ProjectRequirement::create(['project_version_id' => $v->id, 'key' => mb_substr($r['key'], 0, 60), 'value' => $r['value'], 'unit' => $r['unit'],
                'origin' => $r['origin'], 'confidence' => $r['confidence'], 'validation' => 'pending',
                'notes' => mb_substr(trim(($r['evidence'] ? 'Trecho: “'.$r['evidence'].'”. ' : '').($r['notes'] ?? '')), 0, 300) ?: null]);
        }
        // Requisitos já confirmados/rejeitados na versão anterior continuam valendo
        foreach ($cur->requirements()->where('validation', '!=', 'pending')->get() as $old) {
            $exists = ProjectRequirement::where('project_version_id', $v->id)->where('key', $old->key)->get()->contains(fn ($x) => $x->value == $old->value);
            if (! $exists) {
                ProjectRequirement::create($old->only(['key', 'value', 'unit', 'origin', 'confidence', 'validation', 'notes']) + ['project_version_id' => $v->id]);
            } else {
                ProjectRequirement::where('project_version_id', $v->id)->where('key', $old->key)->get()->filter(fn ($x) => $x->value == $old->value)
                    ->each(fn ($x) => $x->update(['validation' => $old->validation]));
            }
        }
        if ($p->status === 'draft') {
            $p->update(['status' => 'awaiting_info']);
        }

        return ['questions' => $questions, 'discarded' => $discarded, 'engine' => $ai ? 'rules+ai' : 'rules'];
    }

    public function setRequirement(Project $p, User $by, ProjectRequirement $r, array $d): ProjectRequirement
    {
        if ($r->project_version_id !== $p->current_version_id) {
            throw new TrackingException('old_version', 'Este requisito é de uma versão antiga do projeto.', 422);
        }
        $upd = ['validation' => $d['validation']];
        if (array_key_exists('value', $d) && $d['value'] !== null && $d['value'] != $r->value) {
            $upd += ['value' => $d['value'], 'origin' => 'engineer', 'confidence' => 1, 'validation' => 'confirmed'];
        }
        $r->update($upd);
        $this->invalidate($p, $by, 'requisito alterado');
        $this->audit->log('marcenaria.requirement_'.$r->validation, $p, ['key' => $r->key], $by->id);

        return $r;
    }

    public function addRequirement(Project $p, User $by, array $d): ProjectRequirement
    {
        $r = ProjectRequirement::create(['project_version_id' => $p->current_version_id, 'key' => $d['key'], 'value' => $d['value'], 'unit' => $d['unit'] ?? null,
            'origin' => 'engineer', 'confidence' => 1, 'validation' => 'confirmed', 'notes' => $d['notes'] ?? null]);
        $this->invalidate($p, $by, 'requisito incluído');

        return $r;
    }

    /** Roda o motor com os módulos e grava uma versão nova. Peças/ferragens/ligações só são gravadas se não houver erro. */
    public function generate(Project $p, User $by, array $modules, array $rules = []): array
    {
        $rules = array_merge($this->workshopRules((int) $p->workshop_id), $rules);
        $res = $this->engine->build($modules, $rules);
        $snap = ['modules' => $modules, 'rules' => $rules, 'result' => $res];
        $v = $this->newVersion($p, $by, 'editor', $snap, $res['ok'] ? 'Geração pelo motor' : 'Geração com erros', copyRequirements: true, hash: $res['hash']);
        if ($res['ok']) {
            $this->persist($v, $res);
        }
        $status = $p->status;
        if ($res['ok'] && in_array($status, ['draft', 'awaiting_info'], true)) {
            $status = 'preliminary';
        } elseif (! $res['ok'] && collect($res['errors'])->contains('code', 'missing_dimension') && in_array($status, ['draft', 'preliminary'], true)) {
            $status = 'awaiting_info';
        }
        $p->update(['status' => $status, 'is_preliminary' => true, 'technical_validated_at' => null, 'validated_by_user_id' => null]);

        return ['version' => $v->summary(), 'result' => $res];
    }

    private function persist(ProjectVersion $v, array $res): void
    {
        $templates = FurnitureTemplate::whereNull('workshop_id')->pluck('id', 'engine_key');
        $wid = $v->project->workshop_id;
        $hw = HardwareItem::where(fn ($q) => $q->whereNull('workshop_id')->orWhere('workshop_id', $wid))->where('active', true)->get()
            ->sortBy(fn ($h) => $h->workshop_id ? 0 : 1)->groupBy(fn ($h) => $h->engine_key ?: self::hwKey($h->sku))->map->first();
        $mods = [];
        foreach ($res['modules'] as $m) {
            $mods[$m['index']] = ProjectModule::create(['project_version_id' => $v->id, 'template_id' => $templates[$m['template']] ?? null, 'label' => $m['label'],
                'x_mm' => $m['x'], 'y_mm' => 0, 'z_mm' => 0, 'width_mm' => $m['width'], 'height_mm' => $m['height'], 'depth_mm' => $m['depth'], 'params' => $m['params']])->id;
        }
        $comp = [];
        foreach ($res['components'] as $c) {
            $comp[$c['code']] = ProjectComponent::create(['project_version_id' => $v->id, 'module_id' => $mods[$c['module']] ?? null, 'code' => $c['code'], 'name' => $c['name'],
                'role' => $c['role'], 'length_mm' => $c['length_mm'], 'width_mm' => $c['width_mm'], 'thickness_mm' => $c['thickness_mm'], 'grain' => $c['grain'],
                'edge_banding' => $c['edge_banding'], 'quantity' => $c['quantity'], 'placement' => ['usage' => $c['usage'], 'boxes' => $c['placements']]])->id;
        }
        foreach ($res['hardware'] as $h) {
            $item = $hw[$h['key']] ?? null;
            if (! $item) {
                continue; // catálogo genérico não semeado: a lista continua no snapshot da versão
            }
            ProjectHardware::create(['project_version_id' => $v->id, 'hardware_id' => $item->id, 'quantity' => $h['quantity'],
                'rule_ref' => mb_substr(str_contains($h['name'], ' — ') ? explode(' — ', $h['name'], 2)[1] : $h['rules'][0], 0, 80),
                'unit_price_cents' => $item->unit_price_cents, 'total_cents' => $item->unit_price_cents !== null ? $item->unit_price_cents * $h['quantity'] : null]);
        }
        foreach ($res['joints'] as $j) {
            if (! isset($comp[$j['a']], $comp[$j['b']])) {
                continue;
            }
            ProjectAssembly::create(['project_version_id' => $v->id, 'component_a_id' => $comp[$j['a']], 'component_b_id' => $comp[$j['b']], 'joint' => $j['joint'],
                'hardware_id' => $j['hardware'] ? ($hw[$j['hardware']]->id ?? null) : null, 'quantity' => min($j['quantity'], 65535)]);
        }
    }

    public static function hwKey(string $sku): string
    {
        return strtolower(preg_replace('/^GEN-/i', '', $sku));
    }

    private function newVersion(Project $p, User $by, string $source, array $snapshot, string $notes, bool $copyRequirements, ?string $hash = null): ProjectVersion
    {
        return DB::transaction(function () use ($p, $by, $source, $snapshot, $notes, $copyRequirements, $hash) {
            $prev = $p->current_version_id;
            // PostgreSQL não aceita FOR UPDATE junto com agregação (max): trava a linha do projeto e só depois lê o maior número
            $p->newQuery()->whereKey($p->getKey())->lockForUpdate()->first();
            $n = (int) ProjectVersion::where('project_id', $p->id)->max('number') + 1;
            $v = ProjectVersion::create(['project_id' => $p->id, 'number' => $n, 'created_by_user_id' => $by->id, 'source' => $source, 'snapshot' => $snapshot,
                'engine_version' => ParametricEngine::VERSION, 'geometry_hash' => $hash, 'notes' => $notes]);
            if ($copyRequirements && $prev) {
                foreach (ProjectRequirement::where('project_version_id', $prev)->get() as $r) {
                    ProjectRequirement::create($r->only(['key', 'value', 'unit', 'origin', 'confidence', 'validation', 'notes']) + ['project_version_id' => $v->id]);
                }
            }
            $p->update(['current_version_id' => $v->id]);
            $p->setRelation('currentVersion', $v);

            return $v;
        });
    }

    /** Qualquer mudança derruba a validação técnica. */
    private function invalidate(Project $p, User $by, string $why): void
    {
        if ($p->technical_validated_at) {
            $p->update(['technical_validated_at' => null, 'validated_by_user_id' => null, 'is_preliminary' => true]);
            $this->audit->log('marcenaria.validation_revoked', $p, ['reason' => $why], $by->id);
        }
    }

    public function transition(Project $p, User $by, string $to): Project
    {
        $allowed = self::TRANSITIONS[$p->status] ?? [];
        if (! in_array($to, $allowed, true)) {
            throw new TrackingException('invalid_transition', 'Não é possível ir de "'.(McCatalog::PROJECT_STATUS[$p->status] ?? $p->status).'" para "'.(McCatalog::PROJECT_STATUS[$to] ?? $to).'" nesta fase.', 422);
        }
        if ($to === 'awaiting_validation' && ! (($p->currentVersion->snapshot['result']['ok'] ?? false))) {
            throw new TrackingException('not_generated', 'Gere o projeto sem erros antes de pedir a validação técnica.', 422);
        }
        $p->update(['status' => $to] + ($to === 'preliminary' ? ['is_preliminary' => true, 'technical_validated_at' => null, 'validated_by_user_id' => null] : []));
        $this->audit->log('marcenaria.project_status', $p, ['to' => $to], $by->id);

        return $p;
    }

    /** Validação técnica: versão gerada sem erro, nenhum requisito pendente, checklist inteiro marcado. */
    public function validate(Project $p, User $by, array $checklist): Project
    {
        if (! in_array($p->status, ['preliminary', 'awaiting_validation'], true)) {
            throw new TrackingException('invalid_status', 'Só projetos preliminares ou aguardando validação podem ser validados.', 422);
        }
        $v = $p->currentVersion;
        if (! ($v->snapshot['result']['ok'] ?? false)) {
            throw new TrackingException('not_generated', 'A versão atual não foi gerada sem erros.', 422);
        }
        $pending = $v->requirements()->where('validation', 'pending')->count();
        if ($pending > 0) {
            throw new TrackingException('pending_requirements', "Há {$pending} requisito(s) ainda pendente(s): confirme ou rejeite cada um.", 422);
        }
        $missing = array_diff(array_keys(McCatalog::VALIDATION_CHECKLIST), array_keys(array_filter($checklist)));
        if ($missing) {
            throw new TrackingException('checklist_incomplete', 'Marque todos os itens da conferência técnica: '.implode(', ', array_map(fn ($k) => McCatalog::VALIDATION_CHECKLIST[$k], $missing)).'.', 422);
        }
        $p->update(['status' => 'awaiting_validation', 'is_preliminary' => false, 'technical_validated_at' => now(), 'validated_by_user_id' => $by->id,
            'validation_checklist' => array_fill_keys(array_keys(McCatalog::VALIDATION_CHECKLIST), true) + ['version' => $v->number, 'hash' => $v->geometry_hash]]);
        $this->audit->log('marcenaria.project_validated', $p, ['version' => $v->number, 'hash' => $v->geometry_hash], $by->id);

        return $p;
    }

    public function view(Project $p, bool $internal): array
    {
        $p->loadMissing(['workshop', 'customer', 'currentVersion']);
        $v = $p->currentVersion;

        return $p->card() + [
            'narrative' => $internal ? $p->narrative : null,
            'validation_checklist' => $p->validation_checklist,
            'version' => $v?->summary(),
            'modules' => $v?->snapshot['modules'] ?? [],
            'rules' => $v?->snapshot['rules'] ?? [],
            'result' => $v?->snapshot['result'],
            'requirements' => $internal && $v ? $v->requirements()->orderBy('id')->get()->map->toApiArray() : [],
            'versions' => $internal ? $p->versions()->limit(30)->get()->map->summary() : [],
            'transitions' => $internal ? (self::TRANSITIONS[$p->status] ?? []) : [],
        ];
    }
}
