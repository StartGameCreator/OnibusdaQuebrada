<?php

namespace App\Domains\Marcenaria\Erp;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Marcenaria\Models\CuttingPlan;
use App\Domains\Marcenaria\Models\CuttingSheet;
use App\Domains\Marcenaria\Models\Material;
use App\Domains\Marcenaria\Models\Nonconformity;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\PieceEvent;
use App\Domains\Marcenaria\Models\ProductionOperation;
use App\Domains\Marcenaria\Models\ProductionOrder;
use App\Domains\Marcenaria\Models\ProductionPiece;
use App\Domains\Marcenaria\Models\Project;
use App\Domains\Marcenaria\Models\ProjectComponent;
use App\Domains\Marcenaria\Models\QualityInspection;
use App\Domains\Marcenaria\Models\Sheet;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Rastreabilidade (ADR-077, seção 24): cada peça do plano de corte final vira uma peça com código único (PC-0000001) e QR
 * `mc:pc:{código}`. A leitura registra o passo (uma vez por passo); o histórico vai da chapa de origem (lote, recebimento)
 * até a ordem, o pedido e o cliente.
 */
class TraceService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** Cria as peças que faltam (idempotente). Só do plano de corte final do projeto. */
    public function generate(ProductionOrder $po): int
    {
        $p = $po->project_id ? Project::find($po->project_id) : null;
        $plan = $p ? CuttingPlan::where('project_version_id', $p->current_version_id)->where('status', 'final')->orderByDesc('id')->first() : null;
        if (! $plan) {
            return 0;
        }
        $comps = ProjectComponent::where('project_version_id', $plan->project_version_id)->get()->keyBy('code');
        $physical = Sheet::whereIn('cutting_sheet_id', $plan->sheets()->pluck('id'))->pluck('id', 'cutting_sheet_id');
        $have = ProductionPiece::where('production_order_id', $po->id)->pluck('cutting_piece_id')->flip();
        $n = 0;
        foreach (CuttingSheet::where('cutting_plan_id', $plan->id)->with('pieces')->orderBy('index')->get() as $s) {
            foreach ($s->pieces as $pc) {
                if (isset($have[$pc->id])) {
                    continue;
                }
                $code = explode('-', $pc->code, 2)[0];
                $c = $comps[$code] ?? null;
                ProductionPiece::create(['workshop_id' => $po->workshop_id, 'production_order_id' => $po->id, 'cutting_piece_id' => $pc->id, 'component_code' => $pc->code,
                    'name' => $c?->name ?? $pc->code, 'length_mm' => $c?->length_mm ?? $pc->length_mm, 'width_mm' => $c?->width_mm ?? $pc->width_mm, 'thickness_mm' => $c?->thickness_mm,
                    'material_id' => $s->material_id, 'sheet_id' => $physical[$s->id] ?? null, 'plan_sheet_index' => $s->index]);
                $n++;
            }
        }

        return $n;
    }

    /** Ao finalizar o plano de corte: gera as peças das ordens do projeto que já existem. */
    public function generateForProject(int $projectId): void
    {
        foreach (ProductionOrder::where('project_id', $projectId)->get() as $po) {
            $this->generate($po);
        }
    }

    private const ORDER = ['start', 'cut', 'edge', 'drill', 'inspect', 'pack', 'ship', 'assemble'];

    private function record(ProductionPiece $pc, string $step, ?int $opId, ?int $userId, ?string $note): bool
    {
        if (PieceEvent::where('piece_id', $pc->id)->where('step', $step)->exists()) {
            return false; // passo já registrado: leitura repetida não duplica
        }
        try {
            PieceEvent::create(['piece_id' => $pc->id, 'step' => $step, 'operation_id' => $opId, 'user_id' => $userId, 'note' => $note, 'at' => now()]);
        } catch (UniqueConstraintViolationException) {
            return false; // corrida entre duas leituras
        }
        if (array_search($step, self::ORDER, true) > ($pc->last_step ? array_search($pc->last_step, self::ORDER, true) : -1)) {
            $pc->update(['last_step' => $step]);
        }

        return true;
    }

    /** Etapa concluída: registra o passo em todas as peças da ordem que ainda não o têm (marcado como registro pela etapa). */
    public function stepAll(ProductionOrder $po, string $step, int $opId, int $userId): int
    {
        $n = 0;
        $done = PieceEvent::whereIn('piece_id', ProductionPiece::where('production_order_id', $po->id)->select('id'))->where('step', $step)->pluck('piece_id')->flip();
        foreach (ProductionPiece::where('production_order_id', $po->id)->where('status', '!=', 'scrapped')->get() as $pc) {
            if (! isset($done[$pc->id]) && $this->record($pc, $step, $opId, $userId, 'registrado ao concluir a etapa')) {
                $n++;
            }
        }

        return $n;
    }

    public static function parse(string $code): string
    {
        $c = strtoupper(trim($code));

        return str_starts_with($c, 'MC:PC:') ? substr($c, 6) : $c;
    }

    /** Leitura do QR no chão de fábrica: peça (PC-…) ou ordem (OP-…). Com $step, registra o passo da peça. */
    public function scan(WorkshopMember $m, string $code, ?string $step, ?string $note): array
    {
        $c = self::parse($code);
        $pc = ProductionPiece::where('workshop_id', $m->workshop_id)->where('uid', $c)->first();
        if (! $pc) {
            $po = ProductionOrder::where('workshop_id', $m->workshop_id)->where('code', $c)->first() ?? throw new TrackingException('code_not_found', 'Código não encontrado nesta marcenaria.', 404);

            return ['kind' => 'order', 'order' => ['id' => $po->id, 'code' => $po->code, 'released' => (bool) $po->released_at]];
        }
        $po = ProductionOrder::findOrFail($pc->production_order_id);
        $recorded = null;
        if ($step) {
            if (! $po->released_at) {
                throw new TrackingException('not_released', 'A ordem desta peça ainda não foi liberada para fabricação.', 422);
            }
            if ($pc->status === 'scrapped') {
                throw new TrackingException('piece_scrapped', 'Esta peça foi descartada. Use a peça refeita.', 422);
            }
            $op = ProductionOperation::where('production_order_id', $po->id)->where('piece_step', $step)->whereIn('status', ['in_progress', 'paused'])->value('id');
            $recorded = $this->record($pc, $step, $op, $m->user_id, $note ? mb_substr($note, 0, 300) : null);
            if ($recorded) {
                $this->audit->log('marcenaria.piece_scanned', $pc, ['step' => $step], $m->user_id);
            }
        }

        return ['kind' => 'piece', 'recorded' => $recorded, 'piece' => $this->pieceArray($pc->refresh()), 'order' => ['id' => $po->id, 'code' => $po->code, 'released' => (bool) $po->released_at]];
    }

    public function pieceArray(ProductionPiece $pc): array
    {
        return ['id' => $pc->id, 'uid' => $pc->uid, 'qr' => 'mc:pc:'.$pc->uid, 'component_code' => $pc->component_code, 'name' => $pc->name, 'length_mm' => $pc->length_mm,
            'width_mm' => $pc->width_mm, 'thickness_mm' => $pc->thickness_mm, 'material_id' => $pc->material_id, 'plan_sheet_index' => $pc->plan_sheet_index,
            'last_step' => $pc->last_step, 'last_step_label' => $pc->last_step ? McCatalog::PIECE_STEPS[$pc->last_step] : null, 'status' => $pc->status];
    }

    public function pieces(WorkshopMember $m, int $poId): array
    {
        $po = ProductionOrder::where('workshop_id', $m->workshop_id)->findOrFail($poId);
        $mats = Material::whereIn('id', ProductionPiece::where('production_order_id', $po->id)->select('material_id'))->pluck('name', 'id');
        $o = $po->order_id ? Order::with('customer:id,name')->find($po->order_id) : null;

        return ['order' => ['id' => $po->id, 'code' => $po->code, 'customer' => $o?->customer?->name], 'pieces' => ProductionPiece::where('production_order_id', $po->id)->orderBy('id')->get()
            ->map(fn ($pc) => $this->pieceArray($pc) + ['material' => $mats[$pc->material_id] ?? null])->all()];
    }

    /** Histórico completo: chapa de origem → passos → inspeções e não conformidades → ordem, pedido e cliente. */
    public function history(WorkshopMember $m, string $code): array
    {
        $pc = ProductionPiece::where('workshop_id', $m->workshop_id)->where('uid', self::parse($code))->firstOrFail();
        $po = ProductionOrder::findOrFail($pc->production_order_id);
        $o = $po->order_id ? Order::with('customer:id,name')->find($po->order_id) : null;
        $sheet = $pc->sheet_id ? Sheet::find($pc->sheet_id) : null;
        $users = WorkshopMember::where('workshop_id', $m->workshop_id)->with('user:id,name')->get()->mapWithKeys(fn ($x) => [$x->user_id => $x->user?->name]);

        return ['piece' => $this->pieceArray($pc) + ['material' => Material::whereKey($pc->material_id)->value('name')],
            'sheet' => $sheet ? ['code' => $sheet->code, 'lot' => $sheet->lot, 'manufacturer' => $sheet->manufacturer, 'receipt_id' => $sheet->receipt_id] : null,
            'events' => PieceEvent::where('piece_id', $pc->id)->orderBy('at')->get()->map(fn ($e) => ['step' => $e->step, 'label' => McCatalog::PIECE_STEPS[$e->step] ?? $e->step,
                'user' => $users[$e->user_id] ?? null, 'note' => $e->note, 'at' => $e->at?->toIso8601String()])->all(),
            'inspections' => QualityInspection::where('piece_id', $pc->id)->orderBy('id')->get()->map(fn ($i) => ['kind' => $i->kind, 'passed' => $i->passed, 'at' => $i->created_at?->toIso8601String()])->all(),
            'nonconformities' => Nonconformity::where('piece_id', $pc->id)->orderBy('id')->get()->map(fn ($n) => ['code' => $n->code, 'cause' => McCatalog::NC_CAUSES[$n->cause] ?? $n->cause, 'status' => $n->status])->all(),
            'order' => ['id' => $po->id, 'code' => $po->code, 'stage' => $po->stage, 'finished_at' => $po->finished_at?->toIso8601String()],
            'sale' => $o ? ['code' => $o->code, 'status' => $o->status, 'customer' => $o->customer?->name] : null];
    }
}
