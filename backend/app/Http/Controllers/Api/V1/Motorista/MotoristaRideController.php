<?php

namespace App\Http\Controllers\Api\V1\Motorista;

use App\Domains\Rides\Models\Ride;
use App\Domains\Rides\Services\DriverService;
use App\Domains\Rides\Services\PromoService;
use App\Domains\Rides\Services\RideService;
use App\Domains\Rides\Support\RideCatalog;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Motorista da Quebrada — lado do passageiro (logado). */
class MotoristaRideController extends Controller
{
    public function __construct(private readonly RideService $rides) {}

    private function trip(Request $r, bool $full): array
    {
        $rules = [
            'category' => ['required', Rule::in(array_keys(RideCatalog::CATEGORIES))],
            'origin_lat' => ['required', 'numeric', 'between:-34.5,5.6'], 'origin_lng' => ['required', 'numeric', 'between:-74.5,-28'],
            'dest_lat' => ['required', 'numeric', 'between:-34.5,5.6'], 'dest_lng' => ['required', 'numeric', 'between:-74.5,-28'],
            'helpers' => ['nullable', 'integer', 'between:0,3'],
        ];
        if ($full) {
            $rules += [
                'driver_id' => ['required', 'integer'], 'payment_method' => ['required', Rule::in(array_keys(RideCatalog::PAYMENTS))], 'expected_cents' => ['nullable', 'integer', 'min:0'],
                'origin_address' => ['required', 'string', 'max:200'], 'dest_address' => ['required', 'string', 'max:200'], 'notes' => ['nullable', 'string', 'max:300'],
                'delivery' => ['nullable', 'array'], 'delivery.what' => ['nullable', 'string', 'max:200'], 'delivery.receiver_name' => ['nullable', 'string', 'max:80'],
                'delivery.receiver_phone' => ['nullable', 'string', 'max:20'], 'delivery.size' => ['nullable', 'string', 'max:10'],
            ];
        }
        $d = $r->validate($rules);
        foreach (['origin_lat', 'origin_lng', 'dest_lat', 'dest_lng'] as $k) {
            $d[$k] = (float) $d[$k];
        }

        return $d;
    }

    /** POST /motorista/cotacao */
    public function quote(Request $r): JsonResponse
    {
        return response()->json(['data' => $this->rides->quote($r->user(), $this->trip($r, false))]);
    }

    /** POST /motorista/corridas */
    public function store(Request $r): JsonResponse
    {
        $ride = $this->rides->request($r->user(), $this->trip($r, true));

        return response()->json(['data' => $ride->view('passenger')], 201);
    }

    /** GET /motorista/corridas/atual */
    public function current(Request $r): JsonResponse
    {
        $ride = $this->rides->activeFor($r->user());
        $ride?->load(['driver.user', 'vehicle', 'promo']);

        return response()->json(['data' => $ride?->view('passenger')]);
    }

    private function mine(Request $r, int $id): Ride
    {
        $ride = Ride::whereKey($id)->where('passenger_id', $r->user()->id)->with(['driver.user', 'vehicle', 'promo'])->firstOrFail();

        return $this->rides->expireIfDue($ride);
    }

    /** GET /motorista/corridas/{id} */
    public function show(Request $r, int $id): JsonResponse
    {
        $ride = $this->mine($r, $id);

        return response()->json(['data' => $ride->view('passenger') + ['messages' => $this->rides->messages($ride)]]);
    }

    /** GET /motorista/corridas — histórico */
    public function index(Request $r): JsonResponse
    {
        $p = Ride::where('passenger_id', $r->user()->id)->with(['driver.user', 'vehicle'])->latest('id')->paginate(20);

        return response()->json(['data' => collect($p->items())->map(fn ($x) => $x->view('passenger')), 'meta' => ['page' => $p->currentPage(), 'last' => $p->lastPage()]]);
    }

    /** POST /motorista/corridas/{id}/cancelar */
    public function cancel(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['reason' => ['nullable', 'string', 'max:200']]);

        return response()->json(['data' => $this->rides->cancel($r->user(), $this->mine($r, $id), 'passenger', $d['reason'] ?? null)->view('passenger')]);
    }

    /** POST /motorista/corridas/{id}/mensagens */
    public function message(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['body' => ['required', 'string', 'max:500']]);
        $m = $this->rides->message($r->user(), $this->mine($r, $id), $d['body']);

        return response()->json(['data' => $this->rides->msgView($m, 'passenger')], 201);
    }

    /** POST /motorista/corridas/{id}/avaliar */
    public function rate(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['stars' => ['required', 'integer', 'between:1,5'], 'tags' => ['nullable', 'array', 'max:6'], 'tags.*' => ['string', 'max:40'], 'comment' => ['nullable', 'string', 'max:400']]);
        $this->rides->rate($this->mine($r, $id), 'passenger', $d['stars'], $d['tags'] ?? [], $d['comment'] ?? null);

        return response()->json(['data' => ['ok' => true]]);
    }

    /** GET /motorista/cupons */
    public function coupons(Request $r, PromoService $promos): JsonResponse
    {
        return response()->json(['data' => $promos->myCoupons($r->user())]);
    }

    /** POST /motorista/cupons/{id}/usado */
    public function couponUsed(Request $r, int $id, PromoService $promos): JsonResponse
    {
        $promos->markCouponUsed($r->user(), $id);

        return response()->json(['data' => ['ok' => true]]);
    }

    /** GET /motorista/eu — passageiro e, se houver, cadastro de motorista. */
    public function me(Request $r, DriverService $drivers): JsonResponse
    {
        $d = $drivers->forUser($r->user());

        return response()->json(['data' => ['driver' => $d ? ['id' => $d->id, 'status' => $d->status, 'is_online' => $d->is_online] : null]]);
    }
}
