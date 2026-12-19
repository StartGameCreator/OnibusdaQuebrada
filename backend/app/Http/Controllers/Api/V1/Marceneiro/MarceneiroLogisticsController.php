<?php

namespace App\Http\Controllers\Api\V1\Marceneiro;

use App\Domains\Marcenaria\Erp\LogisticsService;
use App\Domains\Marcenaria\Erp\ServiceDeskService;
use App\Domains\Marcenaria\Models\LogisticsPhoto;
use App\Domains\Marcenaria\Models\ServiceTicket;
use App\Domains\Marcenaria\Models\WorkCenter;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Services\WorkshopAccess;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Domains\Marcenaria\Support\PrivateFiles;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Entregas, montagens e assistência (ADR-080). Gestão: logistics.manage / service.manage; equipe de campo: logistics.execute
 * (só os próprios trabalhos). Cliente: chamados dos seus pedidos.
 */
class MarceneiroLogisticsController extends Controller
{
    public function __construct(private readonly WorkshopAccess $access, private readonly LogisticsService $log, private readonly ServiceDeskService $desk) {}

    private function member(Request $r, int $w, string $perm, string $module = 'logistics'): WorkshopMember
    {
        $m = $this->access->member($r->user(), $w, $perm);
        $this->access->requireModule($m->workshop, $module);

        return $m;
    }

    /** Gestão ou execução (montador/motorista). */
    private function field(Request $r, int $w): WorkshopMember
    {
        $m = $this->access->member($r->user(), $w);
        if (! $m->can('logistics.manage') && ! $m->can('logistics.execute')) {
            throw new TrackingException('forbidden', 'Sem permissão para entregas e montagens.', 403);
        }
        $this->access->requireModule($m->workshop, 'logistics');

        return $m;
    }

    private const PARTS = ['parts' => ['nullable', 'array', 'max:50'], 'parts.*.name' => ['required', 'string', 'max:120'], 'parts.*.quantity' => ['nullable', 'integer', 'min:1', 'max:9999'],
        'parts.*.ref' => ['nullable', 'string', 'max:40'], 'parts.*.unit_cents' => ['nullable', 'integer', 'min:0', 'max:100000000']];

    public function meta(Request $r, int $workshop): JsonResponse
    {
        $m = $this->field($r, $workshop);

        return response()->json(['data' => ['kinds' => McCatalog::DELIVERY_KINDS, 'statuses' => McCatalog::DELIVERY_STATUSES, 'occurrence_kinds' => McCatalog::OCCURRENCE_KINDS,
            'service_categories' => McCatalog::SERVICE_CATEGORIES, 'ticket_statuses' => McCatalog::TICKET_STATUSES, 'can_manage' => $m->can('logistics.manage'),
            'vehicles' => $this->log->vehicles($m->workshop_id), 'crews' => $this->log->crews($m->workshop_id),
            'people' => WorkshopMember::where('workshop_id', $m->workshop_id)->where('status', 'active')->with('user:id,name')->get()->map(fn ($x) => ['user_id' => $x->user_id, 'name' => $x->user?->name, 'role' => $x->role])->values(),
            'work_centers' => $m->can('service.manage') ? WorkCenter::where('workshop_id', $m->workshop_id)->orderBy('name')->get()->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'has_rate' => $c->hourly_cost_cents !== null])->values() : []]]);
    }

    public function saveVehicle(Request $r, int $workshop, ?int $id = null): JsonResponse
    {
        $m = $this->member($r, $workshop, 'logistics.manage');
        $d = $r->validate(['name' => [$id ? 'sometimes' : 'required', 'string', 'max:60'], 'plate' => ['nullable', 'string', 'max:10'], 'capacity_kg' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'capacity_m3' => ['nullable', 'numeric', 'min:0', 'max:1000'], 'status' => ['nullable', 'in:active,maintenance,inactive'], 'notes' => ['nullable', 'string', 'max:300']]);

        return response()->json(['data' => ['id' => $this->log->saveVehicle($m, $id, $d)->id]], $id ? 200 : 201);
    }

    public function saveCrew(Request $r, int $workshop, ?int $id = null): JsonResponse
    {
        $m = $this->member($r, $workshop, 'logistics.manage');
        $d = $r->validate(['name' => [$id ? 'sometimes' : 'required', 'string', 'max:60'], 'kind' => ['nullable', 'in:delivery,assembly,both'], 'leader_user_id' => ['nullable', 'integer'],
            'member_ids' => ['nullable', 'array', 'max:20'], 'member_ids.*' => ['integer'], 'external_members' => ['nullable', 'string', 'max:300'], 'active' => ['nullable', 'boolean']]);

        return response()->json(['data' => ['id' => $this->log->saveCrew($m, $id, $d)->id]], $id ? 200 : 201);
    }

    public function list(Request $r, int $workshop): JsonResponse
    {
        $m = $this->field($r, $workshop);

        return response()->json(['data' => $this->log->list($m, $r->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'status' => ['nullable', 'string', 'max:120']]))]);
    }

    private function scheduleRules(bool $create): array
    {
        return ['scheduled_start' => ['nullable', 'date'], 'scheduled_end' => ['nullable', 'date', 'after_or_equal:scheduled_start'], 'vehicle_id' => ['nullable', 'integer'], 'crew_id' => ['nullable', 'integer'],
            'driver_user_id' => ['nullable', 'integer'], 'address' => ['nullable', 'string', 'max:300'], 'lat' => ['nullable', 'numeric', 'between:-90,90'], 'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'contact_name' => ['nullable', 'string', 'max:120'], 'contact_phone' => ['nullable', 'string', 'max:30'], 'instructions' => ['nullable', 'string', 'max:2000']]
            + ($create ? ['order_id' => ['required', 'integer'], 'kind' => ['required', 'in:delivery,installation,both'], 'volumes' => ['nullable', 'array', 'max:60'],
                'volumes.*.description' => ['required', 'string', 'max:160'], 'volumes.*.piece_uids' => ['nullable', 'array', 'max:500'], 'volumes.*.piece_uids.*' => ['string', 'max:20']] : []);
    }

    public function schedule(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'logistics.manage');

        return response()->json(['data' => ['id' => $this->log->schedule($m, $r->validate($this->scheduleRules(true)))->id]], 201);
    }

    public function update(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'logistics.manage');
        $this->log->update($m, $id, $r->validate($this->scheduleRules(false)));

        return response()->json(['data' => ['ok' => true]]);
    }

    public function volume(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'logistics.manage');
        $v = $this->log->volume($m, $id, $r->validate(['description' => ['required', 'string', 'max:160'], 'piece_uids' => ['nullable', 'array', 'max:500'], 'piece_uids.*' => ['string', 'max:20']]));

        return response()->json(['data' => ['code' => $v->code]], 201);
    }

    public function route(Request $r, int $workshop): JsonResponse
    {
        $d = $r->validate(['date' => ['required', 'date_format:Y-m-d'], 'apply' => ['nullable', 'boolean'], 'vehicle_id' => ['nullable', 'integer']]);
        $m = $this->member($r, $workshop, ! empty($d['apply']) ? 'logistics.manage' : 'logistics.view');

        return response()->json(['data' => $this->log->route($m, $d['date'], (bool) ($d['apply'] ?? false), $d['vehicle_id'] ?? null)]);
    }

    public function job(Request $r, int $workshop, int $id): JsonResponse
    {
        return response()->json(['data' => $this->log->job($this->field($r, $workshop), $id)]);
    }

    public function act(Request $r, int $workshop, int $id, string $action): JsonResponse
    {
        $m = $this->field($r, $workshop);
        if ($action === 'cancel' && ! $m->can('logistics.manage')) {
            throw new TrackingException('forbidden', 'Só a gestão cancela agendamentos.', 403);
        }
        $d = $r->validate($action === 'complete' ? ['received_by_name' => ['required', 'string', 'min:3', 'max:120'], 'received_by_document' => ['nullable', 'string', 'max:20'],
            'rating' => ['nullable', 'integer', 'between:1,5'], 'comment' => ['nullable', 'string', 'max:500']] : ['reason' => ['nullable', 'string', 'max:300']]);
        if (! empty($d['received_by_document']) && ! in_array(strlen(preg_replace('/\D/', '', $d['received_by_document'])), [11, 14], true)) {
            throw new TrackingException('bad_document', 'CPF ou CNPJ inválido.', 422);
        }

        return response()->json(['data' => $this->log->act($m, $id, $action, $d)]);
    }

    public function checklist(Request $r, int $workshop, int $id): JsonResponse
    {
        $d = $r->validate(['which' => ['required', 'in:loading,tools'], 'index' => ['required', 'integer', 'min:0', 'max:100'], 'done' => ['required', 'boolean']]);
        $this->log->checklist($this->field($r, $workshop), $id, $d['which'], $d['index'], $d['done']);

        return response()->json(['data' => ['ok' => true]]);
    }

    public function scanVolume(Request $r, int $workshop, int $id): JsonResponse
    {
        $d = $r->validate(['code' => ['required', 'string', 'max:30']]);

        return response()->json(['data' => $this->log->scanVolume($this->field($r, $workshop), $id, $d['code'])]);
    }

    public function occurrence(Request $r, int $workshop, int $id): JsonResponse
    {
        $d = $r->validate(['kind' => ['required', 'in:'.implode(',', array_keys(McCatalog::OCCURRENCE_KINDS))], 'description' => ['required', 'string', 'min:3', 'max:1000'],
            'parts_needed' => ['nullable', 'array', 'max:30'], 'parts_needed.*.name' => ['required', 'string', 'max:120'], 'parts_needed.*.quantity' => ['nullable', 'integer', 'min:1', 'max:999'],
            'parts_needed.*.ref' => ['nullable', 'string', 'max:40']]);
        $o = $this->log->occurrence($this->field($r, $workshop), $id, $d);

        return response()->json(['data' => ['id' => $o->id, 'ticket_id' => $o->ticket_id]], 201);
    }

    public function resolveOccurrence(Request $r, int $workshop, int $occ): JsonResponse
    {
        $d = $r->validate(['resolution' => ['required', 'string', 'min:3', 'max:500']]);
        $this->log->resolveOccurrence($this->field($r, $workshop), $occ, $d['resolution']);

        return response()->json(['data' => ['ok' => true]]);
    }

    public function photo(Request $r, int $workshop, int $id): JsonResponse
    {
        $d = $r->validate(['kind' => ['required', 'in:delivery,signature,damage,site,installed'], 'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:12288']]);
        $p = $this->log->deliveryPhoto($this->field($r, $workshop), $id, $d['kind'], $r->file('file'));

        return response()->json(['data' => ['id' => $p->id]], 201);
    }

    public function photoFile(Request $r, int $workshop, int $photo)
    {
        $m = $this->access->member($r->user(), $workshop);
        if (! $m->can('logistics.view') && ! $m->can('logistics.execute') && ! $m->can('service.view')) {
            throw new TrackingException('forbidden', 'Sem permissão.', 403);
        }
        $p = $this->log->photoFile($m, $photo);

        return PrivateFiles::respond('local', $p->path, "foto-{$p->id}.webp", 'image/webp', true);
    }

    // ------------------------------------------------------------------ assistência (painel)

    public function tickets(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'service.view', 'warranty');

        return response()->json(['data' => $this->desk->list($m->workshop_id, $r->validate(['status' => ['nullable', 'string', 'max:120'], 'order_id' => ['nullable', 'integer']]))]);
    }

    public function openTicket(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'service.manage', 'warranty');
        $d = $r->validate(['order_id' => ['nullable', 'integer'], 'customer_id' => ['nullable', 'integer'], 'category' => ['required', 'in:'.implode(',', array_keys(McCatalog::SERVICE_CATEGORIES))],
            'priority' => ['nullable', 'in:low,normal,high,urgent'], 'description' => ['required', 'string', 'min:5', 'max:2000'], 'channel' => ['nullable', 'in:panel,phone,whatsapp,email,visit']] + self::PARTS);

        return response()->json(['data' => ['id' => $this->desk->open($m, $d)->id]], 201);
    }

    public function ticket(Request $r, int $workshop, int $id): JsonResponse
    {
        return response()->json(['data' => $this->desk->show($this->member($r, $workshop, 'service.view', 'warranty'), $id)]);
    }

    public function specs(Request $r, int $workshop, int $id): JsonResponse
    {
        return response()->json(['data' => $this->desk->specs($this->member($r, $workshop, 'service.view', 'warranty'), $id)]);
    }

    public function updateTicket(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'service.manage', 'warranty');
        $d = $r->validate(['status' => ['sometimes', 'in:'.implode(',', array_keys(McCatalog::TICKET_STATUSES))], 'priority' => ['sometimes', 'in:low,normal,high,urgent'],
            'category' => ['sometimes', 'in:'.implode(',', array_keys(McCatalog::SERVICE_CATEGORIES))], 'assigned_user_id' => ['sometimes', 'nullable', 'integer'],
            'under_warranty' => ['sometimes', 'nullable', 'boolean'], 'resolution' => ['nullable', 'string', 'max:2000'], 'note' => ['nullable', 'string', 'max:2000']] + self::PARTS);
        $this->desk->update($m, $id, $d);

        return response()->json(['data' => ['ok' => true]]);
    }

    public function ticketCosts(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'service.manage', 'warranty');
        $d = $r->validate(['labor_minutes' => ['nullable', 'integer', 'min:0', 'max:100000'], 'work_center_id' => ['nullable', 'integer'], 'travel_cost_cents' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'extra_cost_cents' => ['nullable', 'integer', 'min:0', 'max:100000000']]);
        $t = $this->desk->costs($m, $id, $d);

        return response()->json(['data' => ['total_cost_cents' => $t->total_cost_cents, 'cost_complete' => $t->cost_complete]]);
    }

    public function charge(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'service.manage', 'warranty');
        $this->access->requireModule($m->workshop, 'finance');
        if (! $m->can('finance.manage')) {
            throw new TrackingException('forbidden', 'Cobrar exige permissão do financeiro.', 403);
        }
        $d = $r->validate(['amount_cents' => ['required', 'integer', 'min:1', 'max:100000000'], 'due_on' => ['required', 'date']]);
        $t = $this->desk->charge($m, $id, $d);

        return response()->json(['data' => ['receivable_id' => $t->receivable_id]]);
    }

    public function spareParts(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'service.manage', 'warranty');
        $d = $r->validate(['piece_uids' => ['nullable', 'array', 'max:200'], 'piece_uids.*' => ['string', 'max:20'], 'notes' => ['nullable', 'string', 'max:300']]);
        $po = $this->desk->sparePartsOrder($m, $id, $d['piece_uids'] ?? [], $d['notes'] ?? null);

        return response()->json(['data' => ['id' => $po->id, 'code' => $po->code]], 201);
    }

    public function ticketVisit(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'service.manage', 'warranty');
        $this->access->member($r->user(), $workshop, 'logistics.manage');
        $rules = $this->scheduleRules(false);
        $x = $this->desk->scheduleVisit($m, $id, $r->validate($rules));

        return response()->json(['data' => ['id' => $x->id, 'code' => $x->code]], 201);
    }

    public function ticketPhoto(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'service.manage', 'warranty');
        $r->validate(['file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:12288']]);

        return response()->json(['data' => ['id' => $this->desk->photo($m, $id, $r->file('file'))->id]], 201);
    }

    // ------------------------------------------------------------------ cliente

    public function myTickets(Request $r, int $orderId): JsonResponse
    {
        return response()->json(['data' => $this->desk->customerTickets($r->user()->id, $orderId)]);
    }

    public function myOpen(Request $r, int $orderId): JsonResponse
    {
        $d = $r->validate(['category' => ['required', 'in:'.implode(',', array_keys(McCatalog::SERVICE_CATEGORIES))], 'description' => ['required', 'string', 'min:10', 'max:2000']]);
        $t = $this->desk->openByCustomer($r->user()->id, $orderId, $d);

        return response()->json(['data' => ['id' => $t->id, 'code' => $t->code]], 201);
    }

    public function myAct(Request $r, int $ticketId): JsonResponse
    {
        $d = $r->validate(['rating' => ['nullable', 'integer', 'between:1,5'], 'comment' => ['nullable', 'string', 'max:500'], 'note' => ['nullable', 'string', 'max:2000']]);
        $this->desk->customerAct($r->user()->id, $ticketId, $d);

        return response()->json(['data' => ['ok' => true]]);
    }

    public function myPhoto(Request $r, int $ticketId): JsonResponse
    {
        $r->validate(['file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:12288']]);

        return response()->json(['data' => ['id' => $this->desk->customerPhoto($r->user()->id, $ticketId, $r->file('file'))->id]], 201);
    }

    public function myPhotoFile(Request $r, int $ticketId, int $photo)
    {
        $t = ServiceTicket::where('customer_user_id', $r->user()->id)->findOrFail($ticketId);
        $p = LogisticsPhoto::where('ticket_id', $t->id)->findOrFail($photo);

        return PrivateFiles::respond('local', $p->path, "foto-{$p->id}.webp", 'image/webp', true);
    }
}
