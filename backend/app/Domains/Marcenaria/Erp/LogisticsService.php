<?php

namespace App\Domains\Marcenaria\Erp;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Marcenaria\Engine\AfterSales;
use App\Domains\Marcenaria\Engine\EngineError;
use App\Domains\Marcenaria\Engine\Proposal;
use App\Domains\Marcenaria\Engine\RoutePlan;
use App\Domains\Marcenaria\Models\Crew;
use App\Domains\Marcenaria\Models\Delivery;
use App\Domains\Marcenaria\Models\DeliveryOccurrence;
use App\Domains\Marcenaria\Models\DeliveryVolume;
use App\Domains\Marcenaria\Models\LogisticsPhoto;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\ProductionOrder;
use App\Domains\Marcenaria\Models\ProductionPiece;
use App\Domains\Marcenaria\Models\Project;
use App\Domains\Marcenaria\Models\DeliveryVehicle;
use App\Domains\Marcenaria\Models\Visit;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Services\CommerceService;
use App\Domains\Marcenaria\Services\ProductionService;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Domains\Media\Services\WebpConverter;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Entregas e montagens (ADR-080, seção 29): veículos, equipes, agenda, roteiro do dia (`Engine/RoutePlan`), volumes com
 * etiqueta, checklist de carregamento e de ferramentas, saída/chegada, comprovante (quem recebeu, documento mascarado, fotos,
 * assinatura desenhada), ocorrências com pedido de peças, termo de conclusão com código (`Engine/AfterSales::term`) e aceite.
 * O pedido acompanha (a caminho → em montagem → concluído) pelas transições já existentes; se o fluxo não permitir, avisa.
 * Montador e motorista só veem e mexem nos trabalhos das suas equipes (gestor vê tudo).
 */
class LogisticsService
{
    public function __construct(private readonly AuditLogger $audit) {}

    // ------------------------------------------------------------------ cadastros

    public function vehicles(int $ws): array
    {
        return DeliveryVehicle::where('workshop_id', $ws)->orderBy('name')->get()->map(fn ($v) => $v->only(['id', 'name', 'plate', 'capacity_kg', 'capacity_m3', 'status', 'notes']))->all();
    }

    public function saveVehicle(WorkshopMember $m, ?int $id, array $d): DeliveryVehicle
    {
        $v = $id ? DeliveryVehicle::where('workshop_id', $m->workshop_id)->findOrFail($id) : new DeliveryVehicle(['workshop_id' => $m->workshop_id]);
        if (DeliveryVehicle::where('workshop_id', $m->workshop_id)->where('name', $d['name'] ?? $v->name)->when($v->id, fn ($q) => $q->where('id', '!=', $v->id))->exists()) {
            throw new TrackingException('duplicate_name', 'Já existe um veículo com esse nome.', 422);
        }
        if (isset($d['plate'])) {
            $d['plate'] = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $d['plate']));
        }
        $v->fill(array_intersect_key($d, array_flip(['name', 'plate', 'capacity_kg', 'capacity_m3', 'status', 'notes'])))->save();
        $this->audit->log('marcenaria.vehicle_saved', $v, array_keys($d), $m->user_id);

        return $v;
    }

    private function members(int $ws): array
    {
        return WorkshopMember::where('workshop_id', $ws)->where('status', 'active')->with('user:id,name')->get()->mapWithKeys(fn ($x) => [$x->user_id => $x->user?->name])->all();
    }

    public function crews(int $ws): array
    {
        $names = $this->members($ws);

        return Crew::where('workshop_id', $ws)->orderBy('name')->get()->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'kind' => $c->kind, 'leader_user_id' => $c->leader_user_id,
            'leader' => $names[$c->leader_user_id] ?? null, 'member_ids' => $c->member_ids ?? [], 'members' => array_values(array_filter(array_map(fn ($u) => $names[$u] ?? null, $c->member_ids ?? []))),
            'external_members' => $c->external_members, 'active' => $c->active])->all();
    }

    public function saveCrew(WorkshopMember $m, ?int $id, array $d): Crew
    {
        $ids = array_values(array_unique(array_map('intval', array_merge($d['member_ids'] ?? [], array_filter([$d['leader_user_id'] ?? null])))));
        $valid = WorkshopMember::where('workshop_id', $m->workshop_id)->where('status', 'active')->whereIn('user_id', $ids)->pluck('user_id')->all();
        if (count($valid) !== count($ids)) {
            throw new TrackingException('not_member', 'Alguém da equipe não faz parte da marcenaria.', 422);
        }
        $c = $id ? Crew::where('workshop_id', $m->workshop_id)->findOrFail($id) : new Crew(['workshop_id' => $m->workshop_id]);
        $c->fill(array_intersect_key($d, array_flip(['name', 'kind', 'leader_user_id', 'external_members', 'active'])) + ['member_ids' => array_values(array_map('intval', $d['member_ids'] ?? $c->member_ids ?? []))])->save();
        $this->audit->log('marcenaria.crew_saved', $c, array_keys($d), $m->user_id);

        return $c;
    }

    // ------------------------------------------------------------------ agenda

    private function check(int $ws, array $d): void
    {
        foreach (['vehicle_id' => DeliveryVehicle::class, 'crew_id' => Crew::class] as $k => $cls) {
            if (! empty($d[$k]) && ! $cls::where('workshop_id', $ws)->whereKey($d[$k])->exists()) {
                throw new TrackingException('bad_ref', 'Veículo ou equipe não é desta marcenaria.', 422);
            }
        }
        if (! empty($d['driver_user_id']) && ! WorkshopMember::where('workshop_id', $ws)->where('user_id', $d['driver_user_id'])->where('status', 'active')->exists()) {
            throw new TrackingException('not_member', 'O motorista precisa ser da equipe.', 422);
        }
    }

    public function schedule(WorkshopMember $m, array $d): Delivery
    {
        $this->check($m->workshop_id, $d);
        $o = ! empty($d['order_id']) ? Order::where('workshop_id', $m->workshop_id)->with('customer:id,name')->findOrFail($d['order_id']) : null;
        if (! $o && empty($d['ticket_id'])) {
            throw new TrackingException('no_target', 'Escolha o pedido (ou o chamado de assistência).', 422);
        }
        if (empty($d['scheduled_start']) && $o && ($v = Visit::where('order_id', $o->id)->where('kind', 'assembly')->whereIn('status', ['requested', 'confirmed'])->orderBy('starts_at')->first())) {
            [$d['scheduled_start'], $d['scheduled_end']] = [$v->starts_at, $v->ends_at]; // aproveita a montagem pedida pelo cliente
        }

        return DB::transaction(function () use ($m, $d, $o) {
            $x = Delivery::create(['workshop_id' => $m->workshop_id, 'order_id' => $o?->id, 'ticket_id' => $d['ticket_id'] ?? null, 'kind' => $d['kind'], 'status' => 'scheduled',
                'scheduled_start' => $d['scheduled_start'] ?? null, 'scheduled_end' => $d['scheduled_end'] ?? null,
                'route_date' => ! empty($d['scheduled_start']) ? substr((string) $d['scheduled_start'], 0, 10) : null, 'vehicle_id' => $d['vehicle_id'] ?? null, 'crew_id' => $d['crew_id'] ?? null,
                'driver_user_id' => $d['driver_user_id'] ?? null, 'address' => $d['address'] ?? $o?->delivery_address, 'lat' => $d['lat'] ?? null, 'lng' => $d['lng'] ?? null,
                'contact_name' => $d['contact_name'] ?? $o?->customer?->name, 'contact_phone' => $d['contact_phone'] ?? null, 'instructions' => $d['instructions'] ?? null,
                'loading_checklist' => array_map(fn ($l) => ['label' => $l, 'done' => false], in_array($d['kind'], ['installation', 'assistance'], true) ? [] : McCatalog::LOADING_CHECKLIST),
                'tools_checklist' => array_map(fn ($l) => ['label' => $l, 'done' => false], $d['kind'] === 'delivery' ? [] : McCatalog::TOOLS_CHECKLIST), 'created_by' => $m->user_id]);
            foreach (array_values($d['volumes'] ?? []) as $i => $v) {
                $this->addVolume($x, $v['description'], $v['piece_uids'] ?? [], $i + 1);
            }
            $this->audit->log('marcenaria.delivery_scheduled', $x, ['order' => $o?->code, 'kind' => $x->kind], $m->user_id);
            DB::afterCommit(fn () => app(AutomationService::class)->onDeliveryScheduled($x->fresh()));

            return $x;
        });
    }

    private function addVolume(Delivery $x, string $desc, array $uids, int $n): DeliveryVolume
    {
        if ($uids) {
            $po = ProductionOrder::where('order_id', $x->order_id)->pluck('id');
            $valid = ProductionPiece::whereIn('production_order_id', $po)->whereIn('uid', $uids)->pluck('uid')->all();
            if (count($valid) !== count(array_unique($uids))) {
                throw new TrackingException('bad_piece', 'Há peça que não é deste pedido.', 422);
            }
        }

        return DeliveryVolume::create(['delivery_id' => $x->id, 'code' => 'VOL-'.$x->id.'-'.$n, 'description' => mb_substr($desc, 0, 160), 'piece_uids' => array_values(array_unique($uids))]);
    }

    public function volume(WorkshopMember $m, int $id, array $d): DeliveryVolume
    {
        $x = $this->find($m->workshop_id, $id);

        return $this->addVolume($x, $d['description'], $d['piece_uids'] ?? [], (int) DeliveryVolume::where('delivery_id', $x->id)->count() + 1);
    }

    private function find(int $ws, int $id, bool $lock = false): Delivery
    {
        return Delivery::where('workshop_id', $ws)->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($id);
    }

    public function update(WorkshopMember $m, int $id, array $d): Delivery
    {
        $x = $this->find($m->workshop_id, $id);
        if (in_array($x->status, ['completed', 'cancelled'], true)) {
            throw new TrackingException('delivery_closed', 'Agendamento encerrado.', 409);
        }
        $this->check($m->workshop_id, $d);
        if (array_key_exists('scheduled_start', $d)) {
            $d['route_date'] = $d['scheduled_start'] ? substr((string) $d['scheduled_start'], 0, 10) : null;
        }
        $x->update(array_intersect_key($d, array_flip(['scheduled_start', 'scheduled_end', 'route_date', 'vehicle_id', 'crew_id', 'driver_user_id', 'address', 'lat', 'lng', 'contact_name', 'contact_phone', 'instructions'])));
        if (array_key_exists('scheduled_start', $d)) {
            app(AutomationService::class)->onDeliveryScheduled($x->fresh()); // remarcou: novo aviso (marco = nova data)
        }
        $this->audit->log('marcenaria.delivery_updated', $x, array_keys($d), $m->user_id);

        return $x;
    }

    /** Montador/motorista só no que é seu; gestor em tudo. */
    public function assertCrew(WorkshopMember $m, Delivery $x): void
    {
        if ($m->can('logistics.manage')) {
            return;
        }
        $crew = $x->crew_id ? Crew::find($x->crew_id) : null;
        $mine = $x->driver_user_id === $m->user_id || ($crew && ($crew->leader_user_id === $m->user_id || in_array($m->user_id, $crew->member_ids ?? [], true)));
        if (! $mine) {
            throw new TrackingException('not_your_job', 'Este trabalho é de outra equipe.', 403);
        }
    }

    public function list(WorkshopMember $m, array $f): array
    {
        $names = $this->members($m->workshop_id);
        $q = Delivery::where('workshop_id', $m->workshop_id)->when($f['from'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('scheduled_start', '>=', $v)->orWhereNull('scheduled_start')))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('scheduled_start', '<=', $v.' 23:59:59')->orWhereNull('scheduled_start')))
            ->when($f['status'] ?? null, fn ($q, $v) => $q->whereIn('status', explode(',', $v)));
        if (! $m->can('logistics.manage')) {
            $crews = Crew::where('workshop_id', $m->workshop_id)->get()->filter(fn ($c) => $c->leader_user_id === $m->user_id || in_array($m->user_id, $c->member_ids ?? [], true))->pluck('id');
            $q->where(fn ($w) => $w->where('driver_user_id', $m->user_id)->orWhereIn('crew_id', $crews));
        }
        $list = $q->orderByRaw('route_date is null')->orderBy('route_date')->orderByRaw('route_position is null')->orderBy('route_position')->orderBy('scheduled_start')->limit(500)->get();
        $orders = Order::whereIn('id', $list->pluck('order_id')->filter())->with('customer:id,name', 'project:id,title')->get()->keyBy('id');
        $crews = Crew::whereIn('id', $list->pluck('crew_id')->filter())->pluck('name', 'id');
        $vehicles = DeliveryVehicle::whereIn('id', $list->pluck('vehicle_id')->filter())->pluck('name', 'id');
        $occ = DeliveryOccurrence::whereIn('delivery_id', $list->pluck('id'))->where('status', 'open')->selectRaw('delivery_id, count(*) as n')->groupBy('delivery_id')->pluck('n', 'delivery_id');

        return $list->map(fn ($x) => $this->row($x, $orders[$x->order_id] ?? null, $crews, $vehicles, $names) + ['open_occurrences' => (int) ($occ[$x->id] ?? 0)])->values()->all();
    }

    private function row(Delivery $x, ?Order $o, $crews, $vehicles, array $names): array
    {
        return ['id' => $x->id, 'code' => $x->code, 'kind' => $x->kind, 'kind_label' => McCatalog::DELIVERY_KINDS[$x->kind] ?? $x->kind, 'status' => $x->status,
            'status_label' => McCatalog::DELIVERY_STATUSES[$x->status] ?? $x->status, 'scheduled_start' => $x->scheduled_start?->toIso8601String(), 'scheduled_end' => $x->scheduled_end?->toIso8601String(),
            'route_date' => $x->route_date?->toDateString(), 'route_position' => $x->route_position, 'vehicle_id' => $x->vehicle_id, 'vehicle' => $vehicles[$x->vehicle_id] ?? null,
            'crew_id' => $x->crew_id, 'crew' => $crews[$x->crew_id] ?? null, 'driver_user_id' => $x->driver_user_id, 'driver' => $names[$x->driver_user_id] ?? null,
            'address' => $x->address, 'lat' => $x->lat, 'lng' => $x->lng, 'contact_name' => $x->contact_name, 'contact_phone' => $x->contact_phone, 'ticket_id' => $x->ticket_id,
            'order' => $o ? ['id' => $o->id, 'code' => $o->code, 'status' => $o->status, 'customer' => $o->customer?->name, 'project' => $o->project?->title, 'project_id' => $o->project_id] : null,
            'completed_at' => $x->completed_at?->toIso8601String(), 'received_by_name' => $x->received_by_name, 'customer_rating' => $x->customer_rating];
    }

    /** Ordem de visita do dia a partir da marcenaria (precisa da localização dela e das paradas). */
    public function route(WorkshopMember $m, string $date, bool $apply, ?int $vehicleId): array
    {
        $w = Workshop::findOrFail($m->workshop_id);
        if ($w->lat === null || $w->lng === null) {
            throw new TrackingException('no_depot', 'Informe a localização da marcenaria na vitrine para montar o roteiro.', 422);
        }
        $list = Delivery::where('workshop_id', $m->workshop_id)->whereNotIn('status', ['completed', 'cancelled', 'failed'])
            ->where(fn ($q) => $q->where('route_date', $date)->orWhereDate('scheduled_start', $date))->when($vehicleId, fn ($q) => $q->where('vehicle_id', $vehicleId))->get()->keyBy('id');
        $r = RoutePlan::plan(['lat' => (float) $w->lat, 'lng' => (float) $w->lng], $list->map(fn ($x) => ['id' => $x->id, 'lat' => $x->lat, 'lng' => $x->lng])->values()->all());
        if ($apply) {
            foreach ($r['order'] as $i => $id) {
                $list[$id]->update(['route_position' => $i + 1, 'route_date' => $date]);
            }
            $this->audit->log('marcenaria.route_planned', null, ['date' => $date, 'stops' => count($r['order'])], $m->user_id);
        }

        return $r + ['stops' => array_map(fn ($id) => ['id' => $id, 'code' => $list[$id]->code, 'contact' => $list[$id]->contact_name], $r['order']), 'applied' => $apply];
    }

    // ------------------------------------------------------------------ execução (app do montador)

    private function moveOrder(?Order $o, array $path, int $userId): ?string
    {
        if (! $o) {
            return null;
        }
        $user = \App\Domains\Identity\Models\User::find($userId);
        $seq = ['ready', 'in_transit', 'assembling', 'completed'];
        foreach ($path as $to) {
            $o->refresh();
            $at = array_search($o->status, $seq, true);
            if ($at !== false && $at >= array_search($to, $seq, true)) {
                continue; // já passou desta etapa
            }
            try {
                app(CommerceService::class)->moveOrder($o, $to, $user);
            } catch (Throwable $e) {
                return 'O pedido está em "'.$o->status.'" e não pôde ir para "'.$to.'": atualize em Vendas.';
            }
        }

        return null;
    }

    public function act(WorkshopMember $m, int $id, string $action, array $d): array
    {
        $warn = null;
        $x = DB::transaction(function () use ($m, $id, $action, $d, &$warn) {
            $x = $this->find($m->workshop_id, $id, true);
            $this->assertCrew($m, $x);
            $from = $x->status;
            $allowed = ['load' => ['scheduled'], 'depart' => ['scheduled', 'loading'], 'arrive' => ['in_transit', 'scheduled', 'loading'], 'complete' => ['on_site'], 'fail' => ['scheduled', 'loading', 'in_transit', 'on_site'],
                'cancel' => ['scheduled', 'loading']][$action];
            if (! in_array($from, $allowed, true)) {
                throw new TrackingException('bad_transition', 'Este trabalho está "'.(McCatalog::DELIVERY_STATUSES[$from] ?? $from).'".', 409);
            }
            $o = $x->order_id ? Order::with('customer:id,name')->find($x->order_id) : null;
            switch ($action) {
                case 'load':
                    $x->update(['status' => 'loading']);
                    break;
                case 'depart':
                    if (collect($x->loading_checklist ?? [])->contains(fn ($i) => empty($i['done']))) {
                        throw new TrackingException('checklist_open', 'Conclua o checklist de carregamento antes de sair.', 422);
                    }
                    if (DeliveryVolume::where('delivery_id', $x->id)->whereNull('loaded_at')->exists()) {
                        throw new TrackingException('volumes_missing', 'Há volumes que não foram carregados.', 422);
                    }
                    $x->update(['status' => 'in_transit', 'departed_at' => now()]);
                    if ($x->kind !== 'assistance') {
                        $warn = $this->moveOrder($o, ['in_transit'], $m->user_id);
                    }
                    break;
                case 'arrive':
                    $x->update(['status' => 'on_site', 'arrived_at' => now()]);
                    if (in_array($x->kind, ['installation', 'both'], true)) {
                        $warn = $this->moveOrder($o, ['in_transit', 'assembling'], $m->user_id);
                    }
                    break;
                case 'complete':
                    $doc = isset($d['received_by_document']) ? Proposal::maskDocument($d['received_by_document']) : null;
                    $vols = DeliveryVolume::where('delivery_id', $x->id)->count();
                    DeliveryVolume::where('delivery_id', $x->id)->whereNull('delivered_at')->update(['delivered_at' => now()]);
                    $pending = DeliveryOccurrence::where('delivery_id', $x->id)->where('status', 'open')->pluck('description')->map(fn ($s) => mb_substr($s, 0, 80))->all();
                    $term = AfterSales::term((string) Workshop::whereKey($x->workshop_id)->value('trade_name'), $o?->code ?? $x->code, McCatalog::DELIVERY_KINDS[$x->kind], $d['received_by_name'], $doc,
                        now()->format('d/m/Y H:i'), $vols, $pending);
                    $x->update(['status' => 'completed', 'completed_at' => now(), 'received_by_name' => mb_substr($d['received_by_name'], 0, 120), 'received_by_document' => $doc,
                        'completion_term' => $term['text'], 'completion_hash' => $term['hash'], 'customer_rating' => $d['rating'] ?? null, 'customer_comment' => $d['comment'] ?? null,
                        'labor_minutes' => $x->arrived_at ? (int) round($x->arrived_at->diffInMinutes(now())) : null]);
                    if (in_array($x->kind, ['installation', 'both'], true) && ! $pending) {
                        $warn = $this->moveOrder($o, ['in_transit', 'assembling', 'completed'], $m->user_id);
                    } elseif ($x->kind === 'delivery') {
                        $warn = $this->moveOrder($o, ['in_transit'], $m->user_id);
                    }
                    break;
                case 'fail':
                case 'cancel':
                    if (trim((string) ($d['reason'] ?? '')) === '') {
                        throw new TrackingException('reason_required', 'Diga o motivo.', 422);
                    }
                    $x->update(['status' => $action === 'fail' ? 'failed' : 'cancelled', 'failure_reason' => mb_substr($d['reason'], 0, 300)]);
                    break;
            }
            $this->audit->log('marcenaria.delivery_'.$action, $x, ['from' => $from, 'warning' => $warn], $m->user_id);

            return $x;
        });

        return ['status' => $x->status, 'warning' => $warn, 'completion_hash' => $x->completion_hash];
    }

    public function checklist(WorkshopMember $m, int $id, string $which, int $index, bool $done): void
    {
        $x = $this->find($m->workshop_id, $id);
        $this->assertCrew($m, $x);
        $col = $which === 'tools' ? 'tools_checklist' : 'loading_checklist';
        $c = $x->{$col} ?? [];
        if (! isset($c[$index])) {
            throw new TrackingException('bad_item', 'Item não encontrado.', 422);
        }
        $c[$index] = ['label' => $c[$index]['label'], 'done' => $done];
        $x->update([$col => $c]);
    }

    /** Leitura da etiqueta do volume: carregado (antes de sair) ou entregue (no local). */
    public function scanVolume(WorkshopMember $m, int $id, string $code): array
    {
        $x = $this->find($m->workshop_id, $id);
        $this->assertCrew($m, $x);
        $v = DeliveryVolume::where('delivery_id', $x->id)->where('code', strtoupper(trim($code)))->first() ?? throw new TrackingException('volume_not_found', 'Volume não é desta entrega.', 404);
        $field = in_array($x->status, ['scheduled', 'loading'], true) ? 'loaded_at' : 'delivered_at';
        if (! $v->{$field}) {
            $v->update([$field => now()]);
        }

        return ['code' => $v->code, 'loaded' => (bool) $v->loaded_at, 'delivered' => (bool) $v->delivered_at,
            'remaining' => DeliveryVolume::where('delivery_id', $x->id)->whereNull($field)->count()];
    }

    public function occurrence(WorkshopMember $m, int $id, array $d): DeliveryOccurrence
    {
        $x = $this->find($m->workshop_id, $id);
        $this->assertCrew($m, $x);
        $o = DeliveryOccurrence::create(['workshop_id' => $m->workshop_id, 'delivery_id' => $x->id, 'kind' => $d['kind'], 'description' => mb_substr($d['description'], 0, 1000),
            'parts_needed' => array_values(array_map(fn ($p) => ['name' => mb_substr((string) $p['name'], 0, 120), 'quantity' => max(1, (int) ($p['quantity'] ?? 1)), 'ref' => $p['ref'] ?? null], $d['parts_needed'] ?? [])),
            'user_id' => $m->user_id]);
        if (! empty($d['parts_needed']) && $x->order_id) { // pedido de peças vira chamado de assistência para a fábrica tratar
            $t = app(ServiceDeskService::class)->open($m, ['order_id' => $x->order_id, 'channel' => 'panel', 'category' => $d['kind'] === 'damage' ? 'surface' : 'missing',
                'description' => 'Ocorrência '.$x->code.': '.$o->description, 'parts' => $o->parts_needed]);
            $o->update(['ticket_id' => $t->id]);
        }
        $this->audit->log('marcenaria.delivery_occurrence', $o, ['kind' => $o->kind], $m->user_id);

        return $o;
    }

    public function resolveOccurrence(WorkshopMember $m, int $occId, string $resolution): void
    {
        $o = DeliveryOccurrence::where('workshop_id', $m->workshop_id)->findOrFail($occId);
        $this->assertCrew($m, Delivery::findOrFail($o->delivery_id));
        $o->update(['status' => 'resolved', 'resolution' => mb_substr($resolution, 0, 500)]);
        $this->audit->log('marcenaria.occurrence_resolved', $o, [], $m->user_id);
    }

    public function photo(WorkshopMember $m, array $target, string $kind, UploadedFile $file, bool $byCustomer = false): LogisticsPhoto
    {
        try {
            $r = app(WebpConverter::class)->convert($file->getRealPath(), [1600], 80, $kind === 'signature' ? 50 : 200);
        } catch (Throwable $e) {
            throw new TrackingException('bad_photo', $e->getMessage(), 422);
        }
        $data = end($r['files']);
        $path = "marcenaria-logistica/{$m->workshop_id}/".Str::uuid().'.webp';
        Storage::disk('local')->put($path, $data);

        return LogisticsPhoto::create(['workshop_id' => $m->workshop_id, 'delivery_id' => $target['delivery_id'] ?? null, 'occurrence_id' => $target['occurrence_id'] ?? null,
            'ticket_id' => $target['ticket_id'] ?? null, 'kind' => $kind, 'path' => $path, 'bytes' => strlen($data), 'user_id' => $m->user_id, 'by_customer' => $byCustomer, 'created_at' => now()]);
    }

    public function deliveryPhoto(WorkshopMember $m, int $id, string $kind, UploadedFile $file): LogisticsPhoto
    {
        $x = $this->find($m->workshop_id, $id);
        $this->assertCrew($m, $x);

        return $this->photo($m, ['delivery_id' => $x->id], $kind, $file);
    }

    /** Tudo que o montador precisa no celular: endereço, horário, projeto 3D, manual, peças, ferragens, ferramentas e instruções. */
    public function job(WorkshopMember $m, int $id): array
    {
        $x = $this->find($m->workshop_id, $id);
        $this->assertCrew($m, $x);
        $o = $x->order_id ? Order::with('customer:id,name')->find($x->order_id) : null;
        $p = $o?->project_id ? Project::find($o->project_id) : null;
        $prod = app(ProductionService::class);
        $manual = $hardware = [];
        if ($p?->current_version_id) {
            try {
                $manual = $prod->assembly($p);
                $hardware = array_values(array_filter($prod->bom($p)['lines'], fn ($l) => $l['type'] === 'hardware'));
            } catch (Throwable) {
                $manual = [];
            }
        }
        $po = ProductionOrder::where('order_id', $o?->id ?? 0)->pluck('id');
        $names = $this->members($m->workshop_id);

        return $this->row($x, $o, Crew::where('id', $x->crew_id)->pluck('name', 'id'), DeliveryVehicle::where('id', $x->vehicle_id)->pluck('name', 'id'), $names) + [
            'instructions' => $x->instructions, 'loading_checklist' => $x->loading_checklist ?? [], 'tools_checklist' => $x->tools_checklist ?? [],
            'project' => $p ? ['id' => $p->id, 'title' => $p->title, 'viewer' => "/painel/{$m->workshop_id}/projetos/{$p->id}", 'validation' => $p->validation_checklist] : null,
            'manual' => $manual, 'hardware' => array_map(fn ($h) => ['name' => $h['name'], 'quantity' => $h['quantity']], $hardware),
            'pieces' => ProductionPiece::whereIn('production_order_id', $po)->where('status', '!=', 'scrapped')->orderBy('id')->get(['uid', 'name', 'length_mm', 'width_mm', 'thickness_mm', 'last_step'])->toArray(),
            'volumes' => DeliveryVolume::where('delivery_id', $x->id)->orderBy('id')->get()->map(fn ($v) => ['code' => $v->code, 'description' => $v->description, 'pieces' => count($v->piece_uids ?? []),
                'loaded' => (bool) $v->loaded_at, 'delivered' => (bool) $v->delivered_at, 'damaged' => $v->damaged])->all(),
            'occurrences' => DeliveryOccurrence::where('delivery_id', $x->id)->orderByDesc('id')->get()->map(fn ($o) => ['id' => $o->id, 'kind' => $o->kind, 'kind_label' => McCatalog::OCCURRENCE_KINDS[$o->kind] ?? $o->kind,
                'description' => $o->description, 'parts_needed' => $o->parts_needed ?? [], 'status' => $o->status, 'ticket_id' => $o->ticket_id])->all(),
            'photos' => LogisticsPhoto::where('delivery_id', $x->id)->orderBy('id')->get(['id', 'kind'])->toArray(),
            'completion_term' => $x->completion_term, 'completion_hash' => $x->completion_hash, 'customer_comment' => $x->customer_comment, 'failure_reason' => $x->failure_reason,
            'can_manage' => $m->can('logistics.manage')];
    }

    public function photoFile(WorkshopMember $m, int $id): LogisticsPhoto
    {
        $p = LogisticsPhoto::where('workshop_id', $m->workshop_id)->findOrFail($id);
        if ($p->delivery_id && ! $m->can('service.manage')) {
            $this->assertCrew($m, Delivery::findOrFail($p->delivery_id));
        }

        return $p;
    }
}
