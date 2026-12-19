<?php

namespace App\Domains\Marcenaria\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Engine\AssemblyPlanner;
use App\Domains\Marcenaria\Engine\Bom;
use App\Domains\Marcenaria\Engine\CuttingOptimizer;
use App\Domains\Marcenaria\Engine\Hardware;
use App\Domains\Marcenaria\Erp\StockService;
use App\Domains\Marcenaria\Erp\TraceService;
use App\Domains\Marcenaria\Models\AssemblyStep;
use App\Domains\Marcenaria\Models\CuttingPiece;
use App\Domains\Marcenaria\Models\CuttingPlan;
use App\Domains\Marcenaria\Models\CuttingSheet;
use App\Domains\Marcenaria\Models\HardwareItem;
use App\Domains\Marcenaria\Models\Material;
use App\Domains\Marcenaria\Models\MaterialPrice;
use App\Domains\Marcenaria\Models\Offcut;
use App\Domains\Marcenaria\Models\Project;
use App\Domains\Marcenaria\Models\ProjectComponent;
use App\Domains\Marcenaria\Models\TechnicalDocument;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\DB;

/**
 * Fase 3 (ADR-065): materiais do projeto, plano de corte, sobras, lista de materiais, manual e etiquetas.
 * Liberação para produção só com projeto validado tecnicamente e plano da MESMA versão validada.
 */
class ProductionService
{
    public const DOC_KINDS = ['assembly_manual', 'cutting_plan', 'labels', 'bom'];

    public function __construct(private readonly AuditLogger $audit, private readonly OperationsService $ops) {}

    private function result(Project $p): array
    {
        $r = $p->currentVersion?->snapshot['result'] ?? null;
        if (! ($r['ok'] ?? false)) {
            throw new TrackingException('not_generated', 'Gere o projeto sem erros primeiro.', 422);
        }

        return $r;
    }

    /** Usos de chapa do projeto (ex.: carcass_18) e espessuras de fita. */
    public function needs(array $r): array
    {
        return ['sheets' => array_keys($r['totals']['area_m2']), 'edges' => array_keys($r['totals']['edge_m'])];
    }

    /** Materiais visíveis para a marcenaria (centrais + próprios) com o preço dela. */
    public function catalog(int $workshopId, ?string $category = null): array
    {
        $prices = MaterialPrice::where('workshop_id', $workshopId)->get()->keyBy('material_id');

        return Material::where(fn ($q) => $q->whereNull('workshop_id')->orWhere('workshop_id', $workshopId))->where('active', true)
            ->when($category, fn ($q, $c) => $q->where('category', $c))->orderBy('category')->orderBy('thickness_mm')->orderBy('name')->get()
            ->map(fn ($m) => $m->toApiArray($prices[$m->id] ?? null))->all();
    }

    public function materialsView(Project $p): array
    {
        $r = $p->currentVersion?->snapshot['result'] ?? null;

        return ['needs' => $r && $r['ok'] ? $this->needs($r) : ['sheets' => [], 'edges' => []], 'choices' => $p->material_choices ?? [],
            'materials' => $this->catalog((int) $p->workshop_id)];
    }

    public function setMaterials(Project $p, User $by, array $choices): Project
    {
        $r = $this->result($p);
        $need = $this->needs($r);
        $clean = ['edge' => []];
        $visible = fn (int $id) => Material::where('id', $id)->where('active', true)->where(fn ($q) => $q->whereNull('workshop_id')->orWhere('workshop_id', $p->workshop_id))->first();
        foreach ($need['sheets'] as $usage) {
            if (empty($choices[$usage])) {
                continue;
            }
            $m = $visible((int) $choices[$usage]) ?? throw new TrackingException('material_invalid', 'Material não encontrado no seu catálogo.', 422);
            $th = (int) substr($usage, strrpos($usage, '_') + 1);
            if ($m->category === 'fita' || ! $m->sheet_length_mm || ! $m->sheet_width_mm) {
                throw new TrackingException('material_not_sheet', "\"{$m->name}\" não é chapa (falta o formato).", 422);
            }
            if ((int) $m->thickness_mm !== $th) {
                throw new TrackingException('thickness_mismatch', "\"{$m->name}\" tem {$m->thickness_mm} mm, mas estas peças foram calculadas com {$th} mm. Ajuste as regras construtivas e gere de novo, ou escolha outra chapa.", 422);
            }
            $clean[$usage] = $m->id;
        }
        foreach ($need['edges'] as $th) {
            $id = $choices['edge'][$th] ?? null;
            if (! $id) {
                continue;
            }
            $m = $visible((int) $id) ?? throw new TrackingException('material_invalid', 'Fita não encontrada no seu catálogo.', 422);
            if ($m->category !== 'fita') {
                throw new TrackingException('material_not_edge', "\"{$m->name}\" não é fita de borda.", 422);
            }
            $clean['edge'][$th] = $m->id;
        }
        $p->update(['material_choices' => $clean]);
        $this->audit->log('marcenaria.materials_chosen', $p, array_keys($clean), $by->id);

        return $p;
    }

    /** Gera o plano de corte da versão atual (um grupo por material). Substitui rascunhos anteriores da mesma versão. */
    public function plan(Project $p, User $by, array $opt): CuttingPlan
    {
        $r = $this->result($p);
        $v = $p->currentVersion;
        $choices = $p->material_choices ?? [];
        $groups = [];
        foreach ($r['components'] as $c) {
            $groups[$c['usage'].'_'.$c['thickness_mm']][] = ['code' => $c['code'], 'name' => $c['name'], 'length' => $c['length_mm'], 'width' => $c['width_mm'], 'quantity' => $c['quantity'], 'grain' => $c['grain']];
        }
        $missing = array_diff(array_keys($groups), array_keys(array_filter($choices, fn ($x, $k) => $k !== 'edge' && $x, ARRAY_FILTER_USE_BOTH)));
        if ($missing) {
            throw new TrackingException('materials_missing', 'Escolha a chapa para: '.implode(', ', $missing).'.', 422);
        }
        $opt = ['algorithm' => in_array($opt['algorithm'] ?? '', ['maxrects', 'guillotine'], true) ? $opt['algorithm'] : 'maxrects',
            'kerf' => (int) ($opt['kerf'] ?? 4), 'trim' => (int) ($opt['trim'] ?? 10), 'use_offcuts' => (bool) ($opt['use_offcuts'] ?? true)];
        $optimizer = new CuttingOptimizer;
        $runs = [];
        foreach ($groups as $usage => $pieces) {
            $m = Material::findOrFail($choices[$usage]);
            $offcuts = $opt['use_offcuts'] ? Offcut::where('workshop_id', $p->workshop_id)->where('material_id', $m->id)->where('status', 'available')
                ->orderBy('id')->get()->map(fn ($o) => ['id' => $o->id, 'length' => $o->length_mm, 'width' => $o->width_mm])->all() : [];
            $runs[$usage] = ['material' => $m, 'plan' => $optimizer->optimize($pieces, ['length' => $m->sheet_length_mm, 'width' => $m->sheet_width_mm, 'grain' => $m->grain !== 'none'], $opt, $offcuts)];
        }
        $errors = array_merge(...array_values(array_map(fn ($x) => $x['plan']['errors'], $runs)) ?: [[]]);

        return DB::transaction(function () use ($p, $v, $by, $runs, $opt, $errors) {
            CuttingPlan::where('project_version_id', $v->id)->where('status', 'draft')->get()->each->delete();
            $comp = ProjectComponent::where('project_version_id', $v->id)->pluck('id', 'code');
            $tot = ['sheets' => 0, 'used' => 0, 'waste' => 0, 'gross' => 0];
            $summary = ['groups' => [], 'errors' => $errors, 'options' => $opt];
            $plan = CuttingPlan::create(['workshop_id' => $p->workshop_id, 'project_version_id' => $v->id, 'algorithm' => $opt['algorithm'], 'kerf_mm' => $opt['kerf'], 'trim_mm' => $opt['trim'],
                'settings' => $opt, 'status' => 'draft']);
            $idx = 0;
            foreach ($runs as $usage => ['material' => $m, 'plan' => $res]) {
                $summary['groups'][] = ['usage' => $usage, 'material_id' => $m->id, 'material' => $m->name, 'sheets' => $res['totals']['sheets'], 'offcuts_used' => $res['totals']['offcuts_used'],
                    'utilization' => $res['totals']['utilization'], 'heuristic' => $res['heuristic'] ?? null, 'sheet' => $res['sheet']];
                $tot['sheets'] += $res['totals']['sheets'];
                $tot['used'] += $res['totals']['used_area_mm2'];
                $tot['waste'] += $res['totals']['waste_area_mm2'];
                $tot['gross'] += $res['totals']['sheet_area_mm2'] + $res['totals']['offcut_area_mm2'];
                foreach ($res['sheets'] as $s) {
                    $sheet = CuttingSheet::create(['cutting_plan_id' => $plan->id, 'material_id' => $m->id, 'offcut_id' => $s['offcut_id'], 'index' => ++$idx, 'length_mm' => $s['length'],
                        'width_mm' => $s['width'], 'used_area_mm2' => $s['used_area_mm2'], 'waste_area_mm2' => $s['waste_area_mm2'], 'cut_sequence' => $s['cuts'], 'leftovers' => $s['leftovers']]);
                    foreach ($s['placements'] as $pc) {
                        CuttingPiece::create(['cutting_sheet_id' => $sheet->id, 'component_id' => $comp[$pc['code']] ?? null, 'code' => mb_substr($pc['code'].'-'.$pc['i'], 0, 16),
                            'x_mm' => $pc['x'], 'y_mm' => $pc['y'], 'length_mm' => $pc['length'], 'width_mm' => $pc['width'], 'rotated' => $pc['rotated']]);
                    }
                }
            }
            $plan->update(['sheets_count' => $tot['sheets'], 'used_area_mm2' => $tot['used'], 'waste_area_mm2' => $tot['waste'],
                'utilization' => $tot['gross'] ? round($tot['used'] / $tot['gross'] * 100, 2) : 0, 'summary' => $summary]);
            $this->audit->log('marcenaria.cutting_plan', $p, ['plan' => $plan->id, 'sheets' => $tot['sheets']], $by->id);

            return $plan;
        });
    }

    public function latestPlan(Project $p): ?CuttingPlan
    {
        return CuttingPlan::where('project_version_id', $p->current_version_id)->orderByRaw("CASE WHEN status = 'final' THEN 0 ELSE 1 END")->orderByDesc('id')->first();
    }

    public function planView(?CuttingPlan $plan): ?array
    {
        if (! $plan) {
            return null;
        }
        $plan->loadMissing('sheets.pieces', 'sheets.material');

        return ['id' => $plan->id, 'status' => $plan->status, 'algorithm' => $plan->algorithm, 'kerf_mm' => $plan->kerf_mm, 'trim_mm' => $plan->trim_mm,
            'sheets_count' => $plan->sheets_count, 'utilization' => $plan->utilization, 'summary' => $plan->summary, 'finalized_at' => $plan->finalized_at?->toIso8601String(),
            'sheets' => $plan->sheets->map(fn ($s) => ['index' => $s->index, 'material' => $s->material?->name, 'material_id' => $s->material_id, 'offcut_id' => $s->offcut_id,
                'length_mm' => $s->length_mm, 'width_mm' => $s->width_mm, 'used_area_mm2' => $s->used_area_mm2, 'waste_area_mm2' => $s->waste_area_mm2,
                'cuts' => $s->cut_sequence ?? [], 'leftovers' => $s->leftovers ?? [],
                'pieces' => $s->pieces->map(fn ($x) => ['code' => $x->code, 'x' => $x->x_mm, 'y' => $x->y_mm, 'length' => $x->length_mm, 'width' => $x->width_mm, 'rotated' => $x->rotated,
                    'printed' => (bool) $x->label_printed_at])->values()])->values()];
    }

    /** Trava de produção: projeto validado, plano da versão validada (mesmo hash). */
    private function assertReleasable(Project $p): void
    {
        if (! $p->technical_validated_at || $p->is_preliminary) {
            throw new TrackingException('not_validated', 'Projeto preliminar: faça a validação técnica antes de liberar para produção.', 422);
        }
        $v = $p->currentVersion;
        if ((int) ($p->validation_checklist['version'] ?? 0) !== (int) $v->number || ($p->validation_checklist['hash'] ?? null) !== $v->geometry_hash) {
            throw new TrackingException('validation_outdated', 'A validação técnica é de outra versão do projeto. Valide a versão atual.', 422);
        }
    }

    /** Finaliza o plano: confere a validação, baixa os retalhos usados e cadastra as sobras novas. */
    public function finalize(Project $p, User $by, CuttingPlan $plan): CuttingPlan
    {
        $this->assertReleasable($p);
        if ($plan->project_version_id !== $p->current_version_id || $plan->status !== 'draft') {
            throw new TrackingException('plan_invalid', 'Só o rascunho do plano da versão atual pode ser finalizado.', 422);
        }
        if (! empty($plan->summary['errors'])) {
            throw new TrackingException('plan_errors', 'O plano tem peças que não couberam. Corrija antes de finalizar.', 422);
        }

        return DB::transaction(function () use ($p, $by, $plan) {
            $created = []; // sobras criadas por chapa do plano (para ratear o custo — ADR-076)
            foreach ($plan->sheets()->get() as $s) {
                if ($s->offcut_id) {
                    $ok = Offcut::whereKey($s->offcut_id)->where('status', 'available')->lockForUpdate()->update(['status' => 'used']);
                    if (! $ok) {
                        throw new TrackingException('offcut_taken', "O retalho #{$s->offcut_id} já foi usado em outro plano. Gere o plano de novo.", 409);
                    }
                }
                $m = Material::find($s->material_id);
                foreach ($s->leftovers ?? [] as $l) {
                    $created[$s->id][] = Offcut::create(['workshop_id' => $p->workshop_id, 'material_id' => $s->material_id, 'length_mm' => max($l['length'], $l['width']), 'width_mm' => min($l['length'], $l['width']),
                        'thickness_mm' => (int) ($m?->thickness_mm ?? 0), 'source_plan_id' => $plan->id, 'status' => 'available']);
                }
            }
            CuttingPlan::where('project_version_id', $plan->project_version_id)->where('status', 'final')->where('id', '!=', $plan->id)->update(['status' => 'draft']);
            $plan->update(['status' => 'final', 'finalized_at' => now(), 'finalized_by_user_id' => $by->id]);
            $this->ops->consumePlan($plan, $by->id);
            // chapas físicas (ADR-076): liga as chapas do plano às chapas cadastradas e rateia o custo com as sobras
            $warn = app(StockService::class)->attachPlan($plan, $p, $created, $by->id);
            // rastreio (ADR-077): peças com código único para as ordens de produção que já existem
            app(TraceService::class)->generateForProject($p->id);
            $this->audit->log('marcenaria.cutting_plan_final', $p, ['plan' => $plan->id, 'sheet_warnings' => $warn], $by->id);

            return $plan;
        });
    }

    public function bom(Project $p): array
    {
        $r = $this->result($p);
        $plan = $this->latestPlan($p);
        $prices = MaterialPrice::where('workshop_id', $p->workshop_id)->get()->keyBy('material_id');
        $sheets = [];
        if ($plan) {
            $bySheet = [];
            foreach ($plan->sheets()->get() as $s) {
                if ($s->offcut_id) {
                    continue; // retalho já pago
                }
                $bySheet[$s->material_id]['n'] = ($bySheet[$s->material_id]['n'] ?? 0) + 1;
                $bySheet[$s->material_id]['area'] = ($bySheet[$s->material_id]['area'] ?? 0) + $s->length_mm * $s->width_mm;
            }
            foreach ($bySheet as $mid => $x) {
                $m = Material::find($mid);
                $pr = $prices[$mid] ?? null;
                $sheets[] = ['material' => ['id' => $mid, 'name' => $m?->name ?? "Material #{$mid}", 'price_sheet_cents' => $pr?->price_sheet_cents, 'price_m2_cents' => $pr?->price_m2_cents],
                    'sheets' => $x['n'], 'sheet_area_mm2' => $x['area']];
            }
        }
        $edges = [];
        foreach (($p->material_choices['edge'] ?? []) as $th => $mid) {
            $m = Material::find($mid);
            $edges[$th] = ['name' => $m?->name ?? 'Fita', 'price_m_cents' => ($prices[$mid] ?? null)?->price_m_cents];
        }
        $hw = HardwareItem::where(fn ($q) => $q->whereNull('workshop_id')->orWhere('workshop_id', $p->workshop_id))->where('active', true)->get()
            ->sortBy(fn ($h) => $h->workshop_id ? 0 : 1)->groupBy(fn ($h) => $h->engine_key ?: ProjectService::hwKey($h->sku))->map->first();
        $hwPrices = [];
        foreach ($r['hardware'] as $h) {
            $item = $hw[$h['key']] ?? null;
            $detail = str_contains($h['name'], ' — ') ? ' — '.explode(' — ', $h['name'], 2)[1] : '';
            $hwPrices[$h['key']] = ['name' => ($item && $item->workshop_id ? $item->name : Hardware::name($h['key'])).$detail, 'price_cents' => $item?->unit_price_cents];
        }
        $out = (new Bom)->build($r, $sheets, $edges, $hwPrices);

        return $out + ['plan' => $plan ? ['id' => $plan->id, 'status' => $plan->status] : null,
            'note' => $plan ? 'Chapas pelo plano de corte '.($plan->status === 'final' ? 'final' : 'em rascunho').'.' : 'Gere o plano de corte para contar as chapas.'];
    }

    public function assembly(Project $p): array
    {
        return (new AssemblyPlanner)->plan($this->result($p));
    }

    /** Etiquetas por peça cortada (do plano mais recente). Sem plano final + validação, saem marcadas como PRELIMINAR. */
    public function labels(Project $p): array
    {
        $r = $this->result($p);
        $plan = $this->latestPlan($p) ?? throw new TrackingException('no_plan', 'Gere o plano de corte antes das etiquetas.', 422);
        $byCode = collect($r['components'])->keyBy('code');
        $mods = collect($r['modules'])->keyBy('index');
        $base = rtrim((string) config('onibus.marceneiro_frontend_url'), '/');
        $released = $plan->status === 'final' && $p->technical_validated_at && ! $p->is_preliminary;
        $out = [];
        foreach ($plan->sheets()->with('pieces', 'material')->get() as $s) {
            foreach ($s->pieces as $pc) {
                [$code, $i] = array_pad(explode('-', $pc->code, 2), 2, '1');
                $c = $byCode[$code] ?? null;
                $out[] = ['piece' => $pc->code, 'code' => $code, 'i' => (int) $i, 'of' => $c['quantity'] ?? 1, 'name' => $c['name'] ?? $code,
                    'module' => $c ? ($mods[$c['module']]['label'] ?? $c['module']) : null, 'length_mm' => $c['length_mm'] ?? $pc->length_mm, 'width_mm' => $c['width_mm'] ?? $pc->width_mm,
                    'thickness_mm' => $c['thickness_mm'] ?? null, 'edges' => $c['edge_banding'] ?? [], 'grain' => $c['grain'] ?? 'none', 'material' => $s->material?->name, 'sheet' => $s->index,
                    'qr' => "{$base}/painel/{$p->workshop_id}/projetos/{$p->id}?peca={$code}", 'printed' => (bool) $pc->label_printed_at];
            }
        }

        return ['project' => ['code' => $p->code, 'title' => $p->title, 'version' => $p->currentVersion->number], 'released' => $released, 'plan_id' => $plan->id, 'labels' => $out];
    }

    public function markPrinted(Project $p, CuttingPlan $plan): int
    {
        if ($plan->project_version_id !== $p->current_version_id || $plan->status !== 'final') {
            throw new TrackingException('plan_invalid', 'Só etiquetas de plano final contam como impressas.', 422);
        }

        return CuttingPiece::whereIn('cutting_sheet_id', $plan->sheets()->pluck('id'))->whereNull('label_printed_at')->update(['label_printed_at' => now()]);
    }

    /** Libera (aprova) um documento técnico: guarda versão e checksum do conteúdo. O PDF é gerado pela página de impressão. */
    public function release(Project $p, User $by, string $kind): TechnicalDocument
    {
        $this->assertReleasable($p);
        $content = match ($kind) {
            'assembly_manual' => $this->assembly($p),
            'bom' => $this->bom($p),
            'cutting_plan', 'labels' => (function () use ($p, $kind) {
                $plan = $this->latestPlan($p);
                if (! $plan || $plan->status !== 'final') {
                    throw new TrackingException('plan_not_final', 'Finalize o plano de corte antes.', 422);
                }

                return $kind === 'labels' ? $this->labels($p) : $this->planView($plan);
            })(),
            default => throw new TrackingException('kind_invalid', 'Tipo de documento inválido.', 422),
        };

        return DB::transaction(function () use ($p, $by, $kind, $content) {
            $v = $p->currentVersion;
            if ($kind === 'assembly_manual') {
                AssemblyStep::where('project_version_id', $v->id)->delete();
                $ids = ProjectComponent::where('project_version_id', $v->id)->pluck('id', 'code');
                foreach ($content['steps'] as $s) {
                    AssemblyStep::create(['project_version_id' => $v->id, 'number' => $s['number'], 'title' => $s['title'], 'description' => $s['description'],
                        'component_ids' => array_values(array_filter(array_map(fn ($c) => $ids[$c] ?? null, $s['component_codes']))), 'hardware' => $s['hardware'], 'tools' => $s['tools'],
                        'depends_on' => $s['depends_on']]);
                }
            }
            $n = (int) TechnicalDocument::where('project_id', $p->id)->where('kind', $kind)->max('version') + 1;
            $doc = TechnicalDocument::create(['project_id' => $p->id, 'project_version_id' => $v->id, 'kind' => $kind, 'version' => $n, 'status' => 'released',
                'checksum' => hash('sha256', json_encode($content, JSON_UNESCAPED_UNICODE)), 'approved_by_user_id' => $by->id, 'approved_at' => now()]);
            $this->audit->log('marcenaria.document_released', $p, ['kind' => $kind, 'version' => $n], $by->id);

            return $doc;
        });
    }
}
