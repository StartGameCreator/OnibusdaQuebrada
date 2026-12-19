<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Messenger\Events\MessengerEvent;
use App\Domains\Rides\Models\Ride;
use App\Domains\Rides\Models\RideDriver;
use App\Domains\Rides\Models\RideDriverDoc;
use App\Domains\Rides\Models\RidePromo;
use App\Domains\Rides\Models\RideVehicle;
use App\Domains\Rides\Services\DriverService;
use App\Domains\Rides\Support\RideCatalog;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Motorista da Quebrada — equipe: aprovação de motoristas e veículos, documentos, radar, corridas e promoções. */
class MotoristaAdminController extends Controller
{
    public function __construct(private readonly DriverService $drivers, private readonly AuditLogger $audit) {}

    private function guard(Request $r, bool $commercial = false): void
    {
        $roles = [RoleSlug::SuperAdmin, RoleSlug::Moderator, RoleSlug::RegionalAdmin];
        if ($commercial) {
            $roles[] = RoleSlug::CommercialManager;
        }
        abort_unless($r->user()->hasRole(...$roles), 403);
    }

    /** GET /admin/motorista — números e fila. */
    public function overview(Request $r): JsonResponse
    {
        $this->guard($r);
        $fresh = now()->subSeconds((int) config('onibus.rides.driver_stale_seconds'));

        return response()->json(['data' => [
            'counts' => [
                'pending' => RideDriver::where('status', 'pending')->count(), 'approved' => RideDriver::where('status', 'approved')->count(),
                'online' => RideDriver::where('is_online', true)->where('live_at', '>=', $fresh)->count(),
                'busy' => RideDriver::where('is_online', true)->whereNotNull('current_ride_id')->count(),
                'vehicles_pending' => RideVehicle::where('status', 'pending')->where('active', true)->count(),
                'docs_pending' => RideDriverDoc::where('status', 'pending')->count(),
                'rides_today' => Ride::where('created_at', '>=', today())->count(), 'completed_today' => Ride::where('completed_at', '>=', today())->count(),
                'active_rides' => Ride::whereIn('status', Ride::ACTIVE)->count(),
            ],
            'google' => (bool) config('services.google_maps.server_key'),
        ]]);
    }

    /** GET /admin/motorista/motoristas?status=&q= */
    public function index(Request $r): JsonResponse
    {
        $this->guard($r);
        $q = RideDriver::with(['municipality:id,name,uf', 'user:id,name,email,avatar_url'])->latest('updated_at');
        if ($s = $r->query('status')) {
            $q->where('status', $s);
        }
        if ($term = trim((string) $r->query('q'))) {
            $q->where(fn ($w) => $w->whereLikeText('display_name', "%{$term}%")->orWhereHas('vehicles', fn ($v) => $v->where('plate', strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $term) ?? ''))));
        }
        $p = $q->paginate(30);

        return response()->json(['data' => collect($p->items())->map(fn (RideDriver $d) => [
            'id' => $d->id, 'display_name' => $d->display_name, 'status' => $d->status, 'is_online' => $d->is_online, 'email' => $d->user?->email, 'avatar' => $d->user?->avatar_url,
            'city' => $d->municipality ? $d->municipality->name.'/'.$d->municipality->uf : null, 'rating' => $d->rating_avg, 'rides_done' => $d->rides_done, 'updated_at' => $d->updated_at?->toIso8601String(),
        ]), 'meta' => ['page' => $p->currentPage(), 'last' => $p->lastPage(), 'total' => $p->total()]]);
    }

    /** GET /admin/motorista/motoristas/{id} */
    public function show(Request $r, int $id): JsonResponse
    {
        $this->guard($r);
        $d = RideDriver::with('user:id,name,email')->findOrFail($id);
        $this->audit->log('rides.driver_viewed', $d, [], $r->user()->id);

        return response()->json(['data' => $this->drivers->view($d) + ['email' => $d->user?->email, 'google_name' => $d->user?->name]]);
    }

    /** GET /admin/motorista/documentos/{id} — arquivo privado, auditado. */
    public function docFile(Request $r, int $id): StreamedResponse
    {
        $this->guard($r);
        $doc = RideDriverDoc::findOrFail($id);
        abort_if($doc->path === '' || ! Storage::disk('local')->exists($doc->path), 404, 'Arquivo já apagado após a conferência.');
        $this->audit->log('rides.doc_viewed', null, ['doc_id' => $doc->id, 'driver_id' => $doc->ride_driver_id, 'kind' => $doc->kind], $r->user()->id);

        return Storage::disk('local')->response($doc->path, 'documento', ['Content-Type' => $doc->mime, 'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff', 'Content-Disposition' => 'inline']);
    }

    /** POST /admin/motorista/documentos/{id} {approve, note} */
    public function docDecide(Request $r, int $id): JsonResponse
    {
        $this->guard($r);
        $d = $r->validate(['approve' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:300', 'required_if:approve,false']], ['note.required_if' => 'Diga ao motorista o motivo.']);
        $doc = RideDriverDoc::findOrFail($id);
        $doc->update(['status' => $d['approve'] ? 'approved' : 'rejected', 'review_note' => $d['note'] ?? null]);
        $this->audit->log('rides.doc_decided', null, ['doc_id' => $doc->id, 'driver_id' => $doc->ride_driver_id, 'approve' => $d['approve']], $r->user()->id);

        return response()->json(['data' => ['ok' => true]]);
    }

    /** POST /admin/motorista/veiculos/{id} {approve, note} */
    public function vehicleDecide(Request $r, int $id): JsonResponse
    {
        $this->guard($r);
        $d = $r->validate(['approve' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:300', 'required_if:approve,false']], ['note.required_if' => 'Diga ao motorista o motivo.']);
        $v = RideVehicle::findOrFail($id);
        $v->update(['status' => $d['approve'] ? 'approved' : 'rejected', 'review_note' => $d['note'] ?? null]);
        $this->audit->log('rides.vehicle_decided', $v, ['approve' => $d['approve']], $r->user()->id);

        return response()->json(['data' => ['ok' => true]]);
    }

    /** POST /admin/motorista/motoristas/{id}/decidir {status: approved|rejected|suspended, note} */
    public function decide(Request $r, int $id): JsonResponse
    {
        $this->guard($r);
        $d = $r->validate(['status' => ['required', Rule::in(['approved', 'rejected', 'suspended'])], 'note' => ['nullable', 'string', 'max:300', 'required_unless:status,approved']],
            ['note.required_unless' => 'Diga ao motorista o motivo.']);
        $driver = RideDriver::findOrFail($id);
        if ($d['status'] === 'approved') {
            $docs = $driver->docs()->get();
            $missing = collect(['cnh', 'criminal', 'selfie'])->reject(fn ($k) => $docs->where('kind', $k)->where('status', 'approved')->isNotEmpty());
            if ($missing->isNotEmpty() || ! $driver->vehicles()->where('status', 'approved')->exists()) {
                return response()->json(['message' => 'Aprove os documentos (CNH, antecedentes, selfie) e pelo menos um veículo antes.'], 422);
            }
        }
        $driver->update(['status' => $d['status'], 'review_note' => $d['note'] ?? null, 'reviewed_by' => $r->user()->id,
            'approved_at' => $d['status'] === 'approved' ? ($driver->approved_at ?? now()) : $driver->approved_at]);
        if ($d['status'] !== 'approved' && $driver->is_online && ! $driver->current_ride_id) {
            $this->drivers->goOffline($driver);
        }
        // Documentos conferidos são apagados quando o cadastro é aprovado (guardamos só o resultado)
        if ($d['status'] === 'approved') {
            $driver->docs()->whereIn('kind', ['criminal', 'selfie'])->where('status', 'approved')->get()->each(function ($doc) {
                Storage::disk('local')->delete($doc->path);
                $doc->update(['path' => '']);
            });
        }
        $this->audit->log('rides.driver_decided', $driver, ['status' => $d['status']], $r->user()->id);
        event(new MessengerEvent('ride.driver_status', ['status' => $d['status'], 'note' => $d['note'] ?? null], [$driver->user_id]));

        return response()->json(['data' => $this->drivers->view($driver->fresh())]);
    }

    /** GET /admin/motorista/radar — posição exata dos disponíveis (só equipe). */
    public function radar(Request $r): JsonResponse
    {
        $this->guard($r);
        $fresh = now()->subSeconds((int) config('onibus.rides.driver_stale_seconds'));
        $list = RideDriver::with(['onlineVehicle', 'municipality:id,name,uf'])->where('is_online', true)->where('live_at', '>=', $fresh)->limit(2000)->get();
        $this->audit->log('rides.admin_radar', null, ['count' => $list->count()], $r->user()->id);

        return response()->json(['data' => $list->map(fn (RideDriver $d) => [
            'id' => $d->id, 'name' => $d->display_name, 'lat' => $d->live_lat, 'lng' => $d->live_lng, 'heading' => $d->live_heading, 'busy' => (bool) $d->current_ride_id,
            'vehicle' => $d->onlineVehicle ? $d->onlineVehicle->only(['kind', 'plate', 'model', 'color', 'categories']) : null,
            'city' => $d->municipality ? $d->municipality->name.'/'.$d->municipality->uf : null, 'since' => $d->online_since?->toIso8601String(),
        ])->values()]);
    }

    /** GET /admin/motorista/corridas?status= */
    public function rides(Request $r): JsonResponse
    {
        $this->guard($r);
        $q = Ride::with(['driver.user', 'vehicle', 'passenger'])->latest('id');
        if ($s = $r->query('status')) {
            $s === 'active' ? $q->whereIn('status', Ride::ACTIVE) : $q->where('status', $s);
        }
        if ($code = trim((string) $r->query('code'))) {
            $q->where('code', strtoupper($code));
        }
        $p = $q->paginate(30);

        return response()->json(['data' => collect($p->items())->map(fn (Ride $x) => $x->view('driver') + ['driver_name' => $x->driver?->display_name]), 'meta' => ['page' => $p->currentPage(), 'last' => $p->lastPage()]]);
    }

    private function promoRules(): array
    {
        return [
            'kind' => ['required', Rule::in(['store_coupon', 'ride_discount'])], 'title' => ['required', 'string', 'max:120'], 'description' => ['nullable', 'string', 'max:600'],
            'merchant_name' => ['required', 'string', 'max:120'], 'merchant_url' => ['nullable', 'url:https', 'max:300'], 'merchant_address' => ['nullable', 'string', 'max:200'],
            'merchant_lat' => ['nullable', 'numeric', 'between:-34.5,5.6'], 'merchant_lng' => ['nullable', 'numeric', 'between:-74.5,-28'], 'radius_m' => ['nullable', 'integer', 'between:50,20000'],
            'coupon_code' => ['nullable', 'string', 'max:30', 'alpha_dash'], 'benefit' => ['nullable', 'string', 'max:160', 'required_if:kind,store_coupon'],
            'discount_percent' => ['nullable', 'integer', 'between:1,90'], 'discount_cents' => ['nullable', 'integer', 'min:1'], 'max_discount_cents' => ['nullable', 'integer', 'min:1'],
            'categories' => ['nullable', 'array'], 'categories.*' => [Rule::in(array_keys(RideCatalog::CATEGORIES))],
            'municipality_id' => ['nullable', 'integer', 'exists:municipalities,id'], 'uf' => ['nullable', 'string', 'size:2'],
            'starts_at' => ['nullable', 'date'], 'ends_at' => ['nullable', 'date', 'after:starts_at'], 'max_uses' => ['nullable', 'integer', 'min:1'],
            'per_user_limit' => ['nullable', 'integer', 'between:1,50'], 'active' => ['nullable', 'boolean'],
        ];
    }

    /** GET /admin/motorista/promocoes */
    public function promos(Request $r): JsonResponse
    {
        $this->guard($r, true);

        return response()->json(['data' => RidePromo::latest('id')->limit(200)->get()->map(fn ($p) => $p->card() + [
            'active' => $p->active, 'uses' => $p->uses, 'max_uses' => $p->max_uses, 'per_user_limit' => $p->per_user_limit, 'coupon_code' => $p->coupon_code,
            'municipality_id' => $p->municipality_id, 'uf' => $p->uf, 'starts_at' => $p->starts_at?->toIso8601String(),
            'drivers' => DB::table('ride_promo_drivers')->where('ride_promo_id', $p->id)->count(),
        ])]);
    }

    private function promoData(array $d): array
    {
        if ($d['kind'] === 'ride_discount' && empty($d['discount_percent']) && empty($d['discount_cents'])) {
            abort(response()->json(['message' => 'Informe o desconto (porcentagem ou valor).'], 422));
        }
        if (! empty($d['merchant_url']) && ! preg_match('#^https://#i', $d['merchant_url'])) {
            abort(response()->json(['message' => 'O link da loja precisa começar com https://'], 422));
        }

        return $d + ['uf' => isset($d['uf']) ? strtoupper($d['uf']) : null, 'per_user_limit' => $d['per_user_limit'] ?? 1, 'active' => $d['active'] ?? true];
    }

    /** POST /admin/motorista/promocoes */
    public function promoStore(Request $r): JsonResponse
    {
        $this->guard($r, true);
        $p = RidePromo::create($this->promoData($r->validate($this->promoRules())) + ['created_by' => $r->user()->id]);
        $this->audit->log('rides.promo_created', $p, [], $r->user()->id);

        return response()->json(['data' => $p->card()], 201);
    }

    /** PUT /admin/motorista/promocoes/{id} */
    public function promoUpdate(Request $r, int $id): JsonResponse
    {
        $this->guard($r, true);
        $p = RidePromo::findOrFail($id);
        $p->update($this->promoData($r->validate($this->promoRules())));
        $this->audit->log('rides.promo_updated', $p, [], $r->user()->id);

        return response()->json(['data' => $p->card()]);
    }

    /** DELETE /admin/motorista/promocoes/{id} — desliga (mantém histórico dos cupons). */
    public function promoDelete(Request $r, int $id): JsonResponse
    {
        $this->guard($r, true);
        $p = RidePromo::findOrFail($id);
        $p->update(['active' => false]);
        $this->audit->log('rides.promo_disabled', $p, [], $r->user()->id);

        return response()->json(['data' => ['ok' => true]]);
    }
}
