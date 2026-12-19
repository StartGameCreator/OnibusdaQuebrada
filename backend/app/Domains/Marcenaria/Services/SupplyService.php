<?php

namespace App\Domains\Marcenaria\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Marcenaria\Engine\RfqComparator;
use App\Domains\Marcenaria\Models\FinancialTransaction;
use App\Domains\Marcenaria\Models\HardwareItem;
use App\Domains\Marcenaria\Models\Material;
use App\Domains\Marcenaria\Models\Project;
use App\Domains\Marcenaria\Models\Rfq;
use App\Domains\Marcenaria\Models\RfqResponse;
use App\Domains\Marcenaria\Models\Supplier;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Domains\Identity\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Fornecedores e cotações (ADR-068, seção 20). A marcenaria monta a cotação a partir da lista de materiais
 * (sem os preços dela e sem dados do cliente), fornecedores da área/região ou convidados respondem item a item,
 * o sistema compara (RfqComparator) e a escolha vira conta a pagar; o recebimento dá entrada no estoque.
 */
class SupplyService
{
    public function __construct(private readonly AuditLogger $audit, private readonly McNotifier $notify, private readonly WorkshopAccess $access,
        private readonly ProductionService $prod, private readonly OperationsService $ops) {}

    // ------------------------------------------------------------------ cadastro do fornecedor

    public function mine(User $u): ?Supplier
    {
        return Supplier::where('owner_user_id', $u->id)->first();
    }

    public function save(User $u, array $d): Supplier
    {
        $s = $this->mine($u);
        $data = array_intersect_key($d, array_flip(['name', 'about', 'contact_phone', 'contact_email', 'website', 'municipality_id']));
        $kinds = array_values(array_intersect(array_keys(McCatalog::SUPPLIER_KINDS), (array) ($d['kinds'] ?? [])));
        if (! $kinds) {
            throw new TrackingException('kinds_required', 'Escolha pelo menos uma área de atuação.', 422);
        }
        $data['kind'] = $kinds[0];
        $data['kinds'] = $kinds;
        $data['coverage'] = ['ufs' => array_values(array_unique(array_filter(array_map(fn ($x) => strtoupper(substr((string) $x, 0, 2)), (array) ($d['coverage'] ?? [])))))];
        if (array_key_exists('document', $d)) {
            $digits = preg_replace('/\D/', '', (string) $d['document']) ?? '';
            if ($digits !== '') {
                $type = strlen($digits) === 14 ? 'cnpj' : 'cpf';
                if (! ($type === 'cnpj' ? McCatalog::validCnpj($digits) : McCatalog::validCpf($digits))) {
                    throw new TrackingException('invalid_document', $type === 'cnpj' ? 'CNPJ inválido.' : 'CPF inválido.', 422);
                }
                $data['document'] = $digits;
                $data['document_masked'] = McCatalog::maskDocument($type, $digits);
            }
        }
        if (! $s) {
            $s = Supplier::create($data + ['owner_user_id' => $u->id, 'slug' => Str::slug(mb_substr($data['name'], 0, 60)).'-'.Str::lower(Str::random(5)), 'status' => 'pending']);
            $this->audit->log('marcenaria.supplier_registered', $s, [], $u->id);
        } else {
            // mudar o documento volta para análise
            $s->update($data + (isset($data['document']) && $s->status === 'active' ? ['status' => 'pending'] : []));
        }

        return $s->refresh();
    }

    // ------------------------------------------------------------------ marcenaria: diretório e cotações

    public function directory(?string $kind, ?string $uf): array
    {
        return Supplier::where('status', 'active')->with('municipality')->orderByDesc('rating_avg')->orderBy('name')->limit(200)->get()
            ->filter(fn ($s) => (! $kind || in_array($kind, $s->allKinds(), true)) && (! $uf || $s->covers($uf)))
            ->map->toApiArray()->values()->all();
    }

    public function create(Workshop $w, User $by, array $d): Rfq
    {
        $versionId = null;
        if (! empty($d['project_id'])) {
            $p = Project::where('workshop_id', $w->id)->findOrFail($d['project_id']);
            $bom = $this->prod->bom($p);
            $items = RfqComparator::itemsFromBom($bom['lines'] ?? []);
            $versionId = $p->current_version_id;
            if (! empty($d['only'])) {
                $items = array_values(array_filter($items, fn ($i) => in_array($i['type'], (array) $d['only'], true)));
            }
        } else {
            $items = [];
            foreach ((array) ($d['items'] ?? []) as $i => $it) {
                $items[] = ['key' => 'item:'.($i + 1), 'type' => 'other', 'ref_id' => null, 'engine_key' => null, 'name' => mb_substr(trim(strip_tags((string) $it['name'])), 0, 160),
                    'quantity' => round((float) $it['quantity'], 3), 'unit' => mb_substr((string) ($it['unit'] ?? 'un'), 0, 10)];
            }
        }
        if (! $items) {
            throw new TrackingException('no_items', 'A cotação precisa de pelo menos um item. Gere o plano de corte para contar as chapas.', 422);
        }
        $supplierIds = null;
        if (! empty($d['supplier_ids'])) {
            $supplierIds = Supplier::where('status', 'active')->whereIn('id', (array) $d['supplier_ids'])->pluck('id')->map(fn ($x) => (int) $x)->all();
            if (! $supplierIds) {
                throw new TrackingException('no_suppliers', 'Nenhum dos fornecedores escolhidos está ativo.', 422);
            }
        }
        $kinds = array_values(array_intersect(array_keys(McCatalog::SUPPLIER_KINDS), (array) ($d['kinds'] ?? [])));
        if (! $supplierIds && ! $kinds) {
            throw new TrackingException('kinds_required', 'Escolha as áreas dos fornecedores ou convide fornecedores.', 422);
        }
        $rfq = Rfq::create(['code' => 'COT-'.strtoupper(Str::random(8)), 'title' => mb_substr($d['title'], 0, 120), 'workshop_id' => $w->id, 'project_version_id' => $versionId,
            'items' => $items, 'kinds' => $kinds, 'supplier_ids' => $supplierIds, 'uf' => $w->municipality?->uf, 'notes' => $d['notes'] ?? null, 'created_by_user_id' => $by->id,
            'status' => 'open', 'closes_at' => $d['closes_at']]);
        $this->audit->log('marcenaria.rfq_created', $rfq, ['items' => count($items)], $by->id);
        $owners = Supplier::where('status', 'active')->get()->filter(fn ($s) => $rfq->visibleTo($s))->pluck('owner_user_id')->all();
        $this->notify->send('mc.rfq', ['rfq_id' => $rfq->id, 'title' => $rfq->title], $owners);

        return $rfq;
    }

    public function view(Rfq $rfq, bool $forWorkshop, ?Supplier $viewer = null): array
    {
        $rfq->loadMissing('workshop.municipality');
        $base = ['id' => $rfq->id, 'code' => $rfq->code, 'title' => $rfq->title, 'status' => $rfq->status, 'open' => $rfq->isOpen(), 'items' => $rfq->items, 'notes' => $rfq->notes,
            'closes_at' => $rfq->closes_at?->toIso8601String(), 'created_at' => $rfq->created_at?->toIso8601String(), 'kinds' => $rfq->kinds ?? [], 'uf' => $rfq->uf,
            'workshop' => ['trade_name' => $rfq->workshop?->trade_name, 'city' => $rfq->workshop?->municipality ? $rfq->workshop->municipality->name.'/'.$rfq->workshop->municipality->uf : null]];
        $responses = $rfq->responses()->with('supplier.municipality')->whereIn('status', ['submitted', 'accepted', 'declined'])->get();
        if (! $forWorkshop) {
            $mine = $viewer ? $responses->firstWhere('supplier_id', $viewer->id) : null;

            return $base + ['my_response' => $mine ? $this->responseArray($mine) : null, 'responses_count' => $responses->count()];
        }
        $cmp = (new RfqComparator)->compare($rfq->items, $responses->map(fn ($r) => ['id' => $r->id, 'supplier' => $r->supplier?->name ?? '—', 'delivery_days' => $r->delivery_days,
            'items' => $r->items ?? []])->all());

        return $base + ['winner_response_id' => $rfq->winner_response_id, 'received_at' => $rfq->received_at?->toIso8601String(), 'invited' => $rfq->supplier_ids,
            'responses' => $responses->map(fn ($r) => $this->responseArray($r) + ['supplier' => $r->supplier?->toApiArray(true)])->values(), 'comparison' => $cmp];
    }

    private function responseArray(RfqResponse $r): array
    {
        return ['id' => $r->id, 'status' => $r->status, 'items' => $r->items, 'total_cents' => (int) $r->total_cents, 'delivery_days' => $r->delivery_days,
            'valid_until' => $r->valid_until?->toDateString(), 'notes' => $r->notes, 'updated_at' => $r->updated_at?->toIso8601String()];
    }

    /** Escolhe a resposta vencedora: fecha a cotação e lança a conta a pagar com o total recalculado. */
    public function accept(Rfq $rfq, int $responseId, string $dueOn, User $by): Rfq
    {
        if ($rfq->status !== 'open') {
            throw new TrackingException('rfq_closed', 'Esta cotação já foi encerrada.', 422);
        }
        $resp = $rfq->responses()->where('status', 'submitted')->findOrFail($responseId);
        if ($resp->valid_until && $resp->valid_until->lt(today())) {
            throw new TrackingException('response_expired', 'A proposta deste fornecedor venceu. Peça para ele atualizar.', 422);
        }
        $cmp = (new RfqComparator)->compare($rfq->items, [['id' => $resp->id, 'supplier' => '', 'delivery_days' => $resp->delivery_days, 'items' => $resp->items ?? []]]);
        $total = $cmp['responses'][0]['total_cents'];
        if ($total <= 0) {
            throw new TrackingException('nothing_covered', 'Este fornecedor não cotou nenhum item disponível.', 422);
        }

        return DB::transaction(function () use ($rfq, $resp, $total, $dueOn, $by) {
            $types = array_unique(array_column($rfq->items, 'type'));
            $tx = FinancialTransaction::create(['workshop_id' => $rfq->workshop_id, 'kind' => 'payable', 'category' => $types === ['hardware'] ? 'ferragens' : 'materiais',
                'description' => "Compra {$rfq->code} — {$rfq->title}", 'amount_cents' => $total, 'due_on' => $dueOn, 'status' => 'open',
                'counterparty' => $resp->supplier?->name, 'created_by_user_id' => $by->id]);
            $resp->update(['status' => 'accepted']);
            $rfq->responses()->where('id', '!=', $resp->id)->where('status', 'submitted')->update(['status' => 'declined']);
            $rfq->update(['status' => 'closed', 'winner_response_id' => $resp->id, 'payable_id' => $tx->id]);
            $this->audit->log('marcenaria.rfq_accepted', $rfq, ['response' => $resp->id, 'total' => $total], $by->id);
            $this->notify->send('mc.rfq_result', ['rfq_id' => $rfq->id, 'won' => true], [$resp->supplier?->owner_user_id]);
            $losers = RfqResponse::where('rfq_id', $rfq->id)->where('status', 'declined')->with('supplier')->get()->pluck('supplier.owner_user_id')->all();
            $this->notify->send('mc.rfq_result', ['rfq_id' => $rfq->id, 'won' => false], $losers);

            return $rfq->refresh();
        });
    }

    /** Mercadoria chegou: entrada no estoque dos itens que o vencedor cotou e que existem no catálogo da marcenaria. */
    public function receive(Rfq $rfq, User $by): array
    {
        if ($rfq->status !== 'closed' || ! $rfq->winner_response_id) {
            throw new TrackingException('no_winner', 'Escolha o fornecedor antes de receber.', 422);
        }
        if ($rfq->received_at) {
            throw new TrackingException('already_received', 'Esta compra já foi recebida.', 422);
        }
        $resp = RfqResponse::findOrFail($rfq->winner_response_id);
        $done = [];
        $skipped = [];
        DB::transaction(function () use ($rfq, $resp, $by, &$done, &$skipped) {
            foreach ($rfq->items as $it) {
                $x = $resp->items[$it['key']] ?? null;
                if (! $x || ! ($x['available'] ?? false)) {
                    continue;
                }
                [$type, $id] = match ($it['type']) {
                    'sheet' => ['material', Material::where('id', $it['ref_id'])->where(fn ($q) => $q->whereNull('workshop_id')->orWhere('workshop_id', $rfq->workshop_id))->value('id')],
                    'hardware' => ['hardware', HardwareItem::where('workshop_id', $rfq->workshop_id)->where('engine_key', $it['engine_key'])->value('id')
                        ?? HardwareItem::whereNull('workshop_id')->where('engine_key', $it['engine_key'])->value('id')],
                    default => [null, null],
                };
                if ($type && $id) {
                    $this->ops->move((int) $rfq->workshop_id, $type, (int) $id, 'in', (float) $it['quantity'], "Compra {$rfq->code}", $by->id, 'rfq', $rfq->id);
                    $done[] = $it['name'];
                } else {
                    $skipped[] = $it['name'];
                }
            }
            $rfq->update(['received_at' => now()]);
        });
        $this->audit->log('marcenaria.rfq_received', $rfq, ['in' => count($done)], $by->id);

        return ['stocked' => $done, 'not_stocked' => $skipped];
    }

    public function cancel(Rfq $rfq, User $by): Rfq
    {
        if ($rfq->status !== 'open') {
            throw new TrackingException('rfq_closed', 'Esta cotação já foi encerrada.', 422);
        }
        $rfq->update(['status' => 'cancelled']);
        $rfq->responses()->where('status', 'submitted')->update(['status' => 'declined']);
        $this->audit->log('marcenaria.rfq_cancelled', $rfq, [], $by->id);

        return $rfq;
    }

    // ------------------------------------------------------------------ fornecedor: cotações abertas e resposta

    public function openFor(Supplier $s): array
    {
        if ($s->status !== 'active') {
            return [];
        }

        return Rfq::where('status', 'open')->where(fn ($q) => $q->whereNull('closes_at')->orWhere('closes_at', '>', now()))->with('workshop.municipality')->orderByDesc('id')->limit(300)->get()
            ->filter(fn ($r) => $r->visibleTo($s))->map(fn ($r) => $this->view($r, false, $s))->values()->all();
    }

    public function supplierRfq(Supplier $s, int $id): Rfq
    {
        $rfq = Rfq::findOrFail($id);
        $answered = $rfq->responses()->where('supplier_id', $s->id)->exists();
        if (! $rfq->visibleTo($s) && ! $answered) {
            throw new TrackingException('not_found', 'Cotação não encontrada.', 404);
        }

        return $rfq;
    }

    public function respond(Supplier $s, Rfq $rfq, User $u, array $d): RfqResponse
    {
        if ($s->status !== 'active') {
            throw new TrackingException('supplier_pending', 'Seu cadastro de fornecedor ainda não foi aprovado.', 403);
        }
        if (! $rfq->isOpen() || ! $rfq->visibleTo($s)) {
            throw new TrackingException('rfq_closed', 'Esta cotação não está aberta para você.', 422);
        }
        $keys = array_column($rfq->items, 'key');
        $items = [];
        foreach ($keys as $k) {
            $x = $d['items'][$k] ?? null;
            $price = isset($x['unit_price_cents']) && $x['unit_price_cents'] !== null && $x['unit_price_cents'] !== '' ? max(0, (int) $x['unit_price_cents']) : null;
            $items[$k] = ['unit_price_cents' => $price, 'available' => (bool) ($x['available'] ?? false) && $price !== null, 'note' => isset($x['note']) ? mb_substr((string) $x['note'], 0, 120) : null];
        }
        if (! array_filter($items, fn ($i) => $i['available'])) {
            throw new TrackingException('nothing_quoted', 'Informe o preço de pelo menos um item disponível.', 422);
        }
        $total = (new RfqComparator)->compare($rfq->items, [['id' => 0, 'supplier' => '', 'delivery_days' => null, 'items' => $items]])['responses'][0]['total_cents'];
        $existing = RfqResponse::where('rfq_id', $rfq->id)->where('supplier_id', $s->id)->first();
        if ($existing && $existing->status !== 'submitted' && $existing->status !== 'withdrawn') {
            throw new TrackingException('locked', 'Sua proposta já foi analisada.', 422);
        }
        $r = RfqResponse::updateOrCreate(['rfq_id' => $rfq->id, 'supplier_id' => $s->id], ['items' => $items, 'total_cents' => $total, 'delivery_days' => $d['delivery_days'] ?? null,
            'valid_until' => $d['valid_until'] ?? null, 'status' => 'submitted', 'notes' => $d['notes'] ?? null, 'user_id' => $u->id]);
        $this->audit->log('marcenaria.rfq_responded', $r, ['rfq' => $rfq->id], $u->id);
        $this->notify->send('mc.rfq_response', ['rfq_id' => $rfq->id, 'supplier' => $s->name], $this->access->notifyIds((int) $rfq->workshop_id, 'catalog.manage'));

        return $r;
    }

    public function withdraw(Supplier $s, Rfq $rfq, User $u): void
    {
        $r = RfqResponse::where('rfq_id', $rfq->id)->where('supplier_id', $s->id)->where('status', 'submitted')->firstOrFail();
        if ($rfq->status !== 'open') {
            throw new TrackingException('rfq_closed', 'Esta cotação já foi encerrada.', 422);
        }
        $r->update(['status' => 'withdrawn']);
        $this->audit->log('marcenaria.rfq_withdrawn', $r, [], $u->id);
    }

    /** Histórico do fornecedor: respostas e resultado. */
    public function history(Supplier $s): array
    {
        return RfqResponse::where('supplier_id', $s->id)->with('rfq.workshop')->orderByDesc('id')->limit(100)->get()->map(fn ($r) => ['id' => $r->id, 'status' => $r->status,
            'total_cents' => (int) $r->total_cents, 'rfq' => ['id' => $r->rfq_id, 'code' => $r->rfq?->code, 'title' => $r->rfq?->title, 'workshop' => $r->rfq?->workshop?->trade_name,
                'status' => $r->rfq?->status], 'updated_at' => $r->updated_at?->toIso8601String()])->all();
    }
}
