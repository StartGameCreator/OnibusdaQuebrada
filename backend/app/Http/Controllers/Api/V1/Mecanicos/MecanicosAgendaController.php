<?php

namespace App\Http\Controllers\Api\V1\Mecanicos;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Mecanica\Engine\BookingRules;
use App\Domains\Mecanica\Engine\MeError;
use App\Domains\Mecanica\Models\Block;
use App\Domains\Mecanica\Models\Booking;
use App\Domains\Mecanica\Models\Resource;
use App\Domains\Mecanica\Models\Service;
use App\Domains\Mecanica\Models\Workshop;
use App\Domains\Mecanica\Services\BookingService;
use App\Domains\Mecanica\Services\GoogleAgenda;
use App\Domains\Mecanica\Services\MeAccess;
use App\Domains\Mecanica\Services\MeView;
use App\Domains\Mecanica\Support\MeCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Agenda da oficina (ADR-102): regras, recursos, bloqueios e agendamentos. Toda rota passa por MeAccess::workshop. */
class MecanicosAgendaController extends Controller
{
    public function __construct(private readonly MeAccess $access, private readonly BookingService $bookings, private readonly GoogleAgenda $agenda, private readonly AuditLogger $audit) {}

    // ------------------------------------------------------------------ regras, recursos e bloqueios

    /** PUT /mecanicos/painel/{id}/agenda/regras */
    public function rules(Request $r, int $workshop): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'agenda');
        $d = $r->validate(['enabled' => ['required', 'boolean'], 'rules' => ['required', 'array']]);
        try {
            $rules = BookingRules::normalize($d['rules']);
        } catch (MeError $e) {
            throw new TrackingException($e->key, $e->getMessage(), 422);
        }
        if ($d['enabled'] && ! Service::where('workshop_id', $w->id)->where('active', true)->where('bookable', true)->exists()) {
            throw new TrackingException('no_bookable_service', 'Antes de ligar a agenda, marque pelo menos um serviço como agendável.', 422);
        }
        $w->update(['booking_enabled' => $d['enabled'], 'booking' => $rules]);
        $this->audit->log('mecanicos.agenda_rules', $w, ['enabled' => $d['enabled']], $r->user()->id);

        return response()->json(['data' => ['booking_enabled' => $w->booking_enabled, 'rules' => $rules]]);
    }

    private function resourceList(Workshop $w): JsonResponse
    {
        return response()->json(['data' => $w->resources()->get(['id', 'kind', 'name', 'active'])]);
    }

    public function saveResource(Request $r, int $workshop, ?int $id = null): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'agenda');
        $d = $r->validate(['kind' => ['required', Rule::in(array_keys(MeCatalog::RESOURCE_KINDS))], 'name' => ['required', 'string', 'min:1', 'max:60'], 'active' => ['nullable', 'boolean']]);
        abort_if(! $id && $w->resources()->count() >= 60, 422, 'Limite de recursos atingido.');
        $f = ['kind' => $d['kind'], 'name' => MeCatalog::clean($d['name'], 60) ?? 'Recurso', 'active' => (bool) ($d['active'] ?? true)];
        $id ? Resource::where('workshop_id', $w->id)->findOrFail($id)->update($f) : Resource::create($f + ['workshop_id' => $w->id]);

        return $this->resourceList($w)->setStatusCode($id ? 200 : 201);
    }

    public function deleteResource(Request $r, int $workshop, int $id): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'agenda');
        $x = Resource::where('workshop_id', $w->id)->findOrFail($id);
        $busy = Booking::where('workshop_id', $w->id)->whereIn('status', Booking::HOLDS)->where('ends_at', '>', now())->whereHas('resources', fn ($q) => $q->where('me_resources.id', $id))->exists();
        abort_if($busy, 409, 'Este recurso está em agendamentos abertos. Desative em vez de apagar.');
        $x->delete();

        return $this->resourceList($w);
    }

    /** GET /mecanicos/painel/{id}/agenda/bloqueios — de hoje em diante. */
    public function blocks(Request $r, int $workshop): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'bookings');

        return response()->json(['data' => Block::with('resource:id,name')->where('workshop_id', $w->id)->where('ends_at', '>', now()->subDay())->orderBy('starts_at')->limit(300)->get()
            ->map(fn (Block $b) => $b->only('id', 'kind', 'reason', 'resource_id') + ['kind_label' => MeCatalog::BLOCK_KINDS[$b->kind], 'resource' => $b->resource?->name, 'starts' => $b->starts_at->copy()->tz($w->timezone)->format('Y-m-d H:i'), 'ends' => $b->ends_at->copy()->tz($w->timezone)->format('Y-m-d H:i')])]);
    }

    /** Bloqueio não derruba quem já marcou: avisa quantos agendamentos ficaram dentro dele. */
    public function addBlock(Request $r, int $workshop): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'agenda');
        $d = $r->validate(['kind' => ['required', Rule::in(array_keys(MeCatalog::BLOCK_KINDS))], 'reason' => ['nullable', 'string', 'max:120'], 'resource_id' => ['nullable', 'integer', Rule::exists('me_resources', 'id')->where('workshop_id', $w->id)],
            'starts' => ['required', 'date_format:Y-m-d\TH:i'], 'ends' => ['required', 'date_format:Y-m-d\TH:i', 'after:starts']]);
        [$s, $e] = array_map(fn ($x) => Carbon::createFromFormat('!Y-m-d\TH:i', $x, $w->timezone)->utc(), [$d['starts'], $d['ends']]);
        abort_if($s->diffInDays($e) > 120, 422, 'O bloqueio pode ter até 120 dias.');
        Block::create(['workshop_id' => $w->id, 'resource_id' => $d['resource_id'] ?? null, 'kind' => $d['kind'], 'reason' => MeCatalog::clean($d['reason'] ?? null, 120), 'starts_at' => $s, 'ends_at' => $e]);
        $inside = Booking::where('workshop_id', $w->id)->whereIn('status', Booking::HOLDS)->where('starts_at', '<', $e)->where('ends_at', '>', $s)
            ->when($d['resource_id'] ?? null, fn ($q, $id) => $q->whereHas('resources', fn ($x) => $x->where('me_resources.id', $id)))->count();

        return response()->json(['data' => $this->blocks($r, $workshop)->getData(true)['data'], 'meta' => ['bookings_inside' => $inside]], 201);
    }

    public function deleteBlock(Request $r, int $workshop, int $id): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'agenda');
        Block::where('workshop_id', $w->id)->findOrFail($id)->delete();

        return $this->blocks($r, $workshop);
    }

    // ------------------------------------------------------------------ agendamentos

    /** GET /mecanicos/painel/{id}/agendamentos?from=&to= (agenda) ou ?status= (listas). */
    public function index(Request $r, int $workshop): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'bookings');
        $d = $r->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'required_with:from', 'date_format:Y-m-d', 'after_or_equal:from'], 'status' => ['nullable', Rule::in(['upcoming', ...array_keys(MeCatalog::BOOKING_STATUS)])], 'page' => ['nullable', 'integer', 'min:1']]);
        $q = Booking::with('resources:id,name')->where('workshop_id', $w->id);
        $counts = Booking::where('workshop_id', $w->id)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $meta = ['counts' => $counts, 'conflicts' => Booking::where('workshop_id', $w->id)->where('sync_status', 'conflict')->whereIn('status', Booking::HOLDS)->count(), 'timezone' => $w->timezone];
        if (! empty($d['from'])) {
            [$a, $b] = [Carbon::parse($d['from'], $w->timezone), Carbon::parse($d['to'], $w->timezone)->addDay()];
            abort_if($a->diffInDays($b) > 45, 422, 'Escolha um período de até 45 dias.');
            $rows = $q->where('starts_at', '<', $b->copy()->utc())->where('ends_at', '>', $a->copy()->utc())->when($d['status'] ?? null, fn ($x, $s) => $x->where('status', $s))->orderBy('starts_at')->get();

            return response()->json(['data' => $rows->map(fn ($x) => MeView::workshopBooking($x, $w)), 'meta' => $meta]);
        }
        $s = $d['status'] ?? 'upcoming';
        $s === 'upcoming' ? $q->whereIn('status', Booking::HOLDS)->where('ends_at', '>', now())->orderBy('starts_at')
            : $q->where('status', $s)->orderBy('starts_at', in_array($s, Booking::HOLDS, true) ? 'asc' : 'desc');
        $p = $q->orderBy('id')->paginate(30);

        return response()->json(['data' => collect($p->items())->map(fn ($x) => MeView::workshopBooking($x, $w)), 'meta' => $meta + ['total' => $p->total(), 'page' => $p->currentPage(), 'last' => $p->lastPage()]]);
    }

    private function one(Workshop $w, int $id, int $status = 200): JsonResponse
    {
        return response()->json(['data' => MeView::workshopBooking(Booking::with('resources:id,name', 'events.user:id,name')->where('workshop_id', $w->id)->findOrFail($id), $w, true)], $status);
    }

    public function show(Request $r, int $workshop, int $id): JsonResponse
    {
        return $this->one($this->access->workshop($r->user(), $workshop, 'bookings'), $id);
    }

    /** GET /mecanicos/painel/{id}/agendamentos/horarios?service_id=&from=&days=&except= */
    public function availability(Request $r, int $workshop): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'bookings');
        $d = $r->validate(['service_id' => ['required', 'integer'], 'from' => ['required', 'date_format:Y-m-d'], 'days' => ['nullable', 'integer', 'between:1,31'], 'except' => ['nullable', 'integer']]);
        $synced = $this->agenda->fresh($w->id, 120);     // antes da conta dos horários

        return response()->json(['data' => $this->bookings->availability($w, $this->bookings->service($w, (int) $d['service_id'], true), $d['from'], (int) ($d['days'] ?? 14), true, isset($d['except']) ? (int) $d['except'] : null),
            'meta' => ['timezone' => $w->timezone, 'calendar_ok' => $synced]]);
    }

    /** POST /mecanicos/painel/{id}/agendamentos — cliente que ligou ou passou na oficina. */
    public function store(Request $r, int $workshop): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'bookings');
        $b = $this->bookings->create($w, $r->validate(MecanicosBookingController::rules()), $r->user(), true);

        return $this->one($w, $b->id, 201);
    }

    /** POST /mecanicos/painel/{id}/agendamentos/{ag}/{confirm|refuse|start|complete|cancel|no_show} */
    public function act(Request $r, int $workshop, int $id, string $action): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'bookings');
        $this->bookings->act($w, $id, $action, $r->validate(['reason' => ['nullable', 'string', 'max:300']])['reason'] ?? null, $r->user());

        return $this->one($w, $id);
    }

    public function reschedule(Request $r, int $workshop, int $id): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'bookings');
        $d = $r->validate(['date' => ['required', 'date_format:Y-m-d'], 'time' => ['required', 'date_format:H:i']]);
        $this->bookings->reschedule($w, Booking::where('workshop_id', $w->id)->findOrFail($id), $d['date'], $d['time'], 'workshop', $r->user());

        return $this->one($w, $id);
    }

    /** POST /mecanicos/painel/{id}/agendamentos/{ag}/google — mudança feita direto no Google: aceitar o horário de lá ou manter o do site. */
    public function resolveConflict(Request $r, int $workshop, int $id): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'bookings');
        if ($r->validate(['keep' => ['required', 'in:site,google']])['keep'] === 'google') {
            $this->bookings->acceptExternal($w, $id, $r->user());
        } else {
            $this->agenda->restore(Booking::where('workshop_id', $w->id)->where('sync_status', 'conflict')->findOrFail($id));
        }

        return $this->one($w, $id);
    }

    /** POST /mecanicos/painel/{id}/agenda/sincronizar — lê e envia agora. */
    public function sync(Request $r, int $workshop): JsonResponse
    {
        $w = $this->access->workshop($r->user(), $workshop, 'bookings');
        $ok = $this->agenda->pull($w->id);
        $sent = $this->agenda->pushPending($w->id);

        return response()->json(['data' => ['ok' => $ok, 'sent' => $sent, 'pending' => Booking::where('workshop_id', $w->id)->whereIn('sync_status', ['pending', 'error'])->count()]]);
    }
}
