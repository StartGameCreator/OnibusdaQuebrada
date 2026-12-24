<?php

namespace App\Http\Controllers\Api\V1\Motorista;

use App\Domains\Rides\Models\Ride;
use App\Domains\Rides\Models\RideDriver;
use App\Domains\Rides\Models\RidePromo;
use App\Domains\Rides\Services\DriverService;
use App\Domains\Rides\Services\MercadoPagoConnectService;
use App\Domains\Rides\Services\PromoService;
use App\Domains\Rides\Services\RideService;
use App\Domains\Rides\Support\RideCatalog;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Motorista da Quebrada — painel do motorista. */
class MotoristaDriverController extends Controller
{
    public function __construct(private readonly DriverService $drivers, private readonly RideService $rides) {}

    private function driver(Request $r): RideDriver
    {
        return $this->drivers->mustBe($r->user());
    }

    /** GET /motorista/painel */
    public function show(Request $r): JsonResponse
    {
        $d = $this->drivers->forUser($r->user());

        return response()->json(['data' => $d ? $this->drivers->view($d) : null]);
    }

    /** PUT /motorista/painel */
    public function save(Request $r): JsonResponse
    {
        $d = $r->validate(['display_name' => ['required', 'string', 'min:3', 'max:80'], 'phone' => ['required', 'string', 'max:20'], 'municipality_id' => ['required', 'integer', 'exists:municipalities,id']]);

        return response()->json(['data' => $this->drivers->view($this->drivers->saveProfile($r->user(), $d))]);
    }

    /** PUT /motorista/painel/pagamentos */
    public function payments(Request $r): JsonResponse
    {
        $d = $r->validate(['accepts_cash' => ['required', 'boolean'], 'accepts_pix' => ['required', 'boolean'], 'accepts_card' => ['required', 'boolean'],
            'pix_key' => ['nullable', 'string', 'max:120'], 'pix_key_type' => ['nullable', Rule::in(['cpf', 'cnpj', 'email', 'phone', 'random'])], 'pix_name' => ['nullable', 'string', 'max:80']]);

        return response()->json(['data' => $this->drivers->view($this->drivers->savePayments($this->driver($r), $d))]);
    }

    private function vehicleRules(): array
    {
        return ['kind' => ['required', Rule::in(array_keys(RideCatalog::VEHICLE_KINDS))], 'plate' => ['required', 'string', 'max:10'], 'make' => ['required', 'string', 'max:40'],
            'model' => ['required', 'string', 'max:60'], 'color' => ['required', 'string', 'max:30'], 'year' => ['required', 'integer', 'between:1980,'.(now()->year + 1)],
            'seats' => ['required', 'integer', 'between:1,16'], 'cargo_note' => ['nullable', 'string', 'max:120'],
            'categories' => ['required', 'array', 'min:1'], 'categories.*' => [Rule::in(array_keys(RideCatalog::CATEGORIES))]];
    }

    /** POST /motorista/painel/veiculos */
    public function vehicleStore(Request $r): JsonResponse
    {
        $this->drivers->saveVehicle($this->driver($r), $r->validate($this->vehicleRules()));

        return response()->json(['data' => $this->drivers->view($this->driver($r)->fresh())], 201);
    }

    /** PUT /motorista/painel/veiculos/{id} */
    public function vehicleUpdate(Request $r, int $id): JsonResponse
    {
        $d = $this->driver($r);
        $this->drivers->saveVehicle($d, $r->validate($this->vehicleRules()), $d->vehicles()->findOrFail($id));

        return response()->json(['data' => $this->drivers->view($d->fresh())]);
    }

    /** DELETE /motorista/painel/veiculos/{id} */
    public function vehicleDelete(Request $r, int $id): JsonResponse
    {
        $d = $this->driver($r);
        $this->drivers->removeVehicle($d, $d->vehicles()->findOrFail($id));

        return response()->json(['data' => $this->drivers->view($d->fresh())]);
    }

    /** POST /motorista/painel/documentos (multipart: kind, file, vehicle_id?, valid_until?) */
    public function doc(Request $r): JsonResponse
    {
        $d = $r->validate(['kind' => ['required', Rule::in(array_keys(RideCatalog::DOCS))], 'file' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp,application/pdf', 'max:8192'],
            'vehicle_id' => ['nullable', 'integer'], 'valid_until' => ['nullable', 'date', 'after:today']]);
        $driver = $this->driver($r);
        $this->drivers->uploadDoc($driver, $d['kind'], $r->file('file'), $d['vehicle_id'] ?? null, $d['valid_until'] ?? null);

        return response()->json(['data' => $this->drivers->view($driver->fresh())], 201);
    }

    /** PUT /motorista/painel/tarifas/{category} */
    public function tariff(Request $r, string $category): JsonResponse
    {
        $d = $r->validate(['base_cents' => ['required', 'integer', 'min:0'], 'per_km_cents' => ['required', 'integer', 'min:0'], 'per_min_cents' => ['nullable', 'integer', 'min:0'],
            'min_cents' => ['required', 'integer', 'min:0'], 'helper_cents' => ['nullable', 'integer', 'min:0'], 'active' => ['nullable', 'boolean']]);
        $driver = $this->driver($r);
        $this->drivers->saveTariff($driver, $category, $d);

        return response()->json(['data' => $this->drivers->view($driver->fresh())]);
    }

    /** PATCH /motorista/painel/tarifas/{category}/km — botão deslizante: muda só o valor do km. */
    public function tariffKm(Request $r, string $category): JsonResponse
    {
        $d = $r->validate(['per_km_cents' => ['required', 'integer', 'min:1']]);
        $driver = $this->driver($r);
        $this->drivers->saveKmPrice($driver, $category, (int) $d['per_km_cents']);

        return response()->json(['data' => $this->drivers->view($driver->fresh())]);
    }

    /** GET /motorista/painel/demanda/{category} — pedidos e motoristas perto de quem está disponível (só contagens). */
    public function demand(Request $r, string $category): JsonResponse
    {
        return response()->json(['data' => $this->rides->demand($this->driver($r), $category)]);
    }

    /** POST /motorista/painel/tarifas/simular — quanto sai uma corrida de X km e Y min pela minha tabela. */
    public function simulate(Request $r): JsonResponse
    {
        $d = $r->validate(['base_cents' => ['required', 'integer', 'min:0'], 'per_km_cents' => ['required', 'integer', 'min:0'], 'per_min_cents' => ['nullable', 'integer', 'min:0'],
            'min_cents' => ['required', 'integer', 'min:0'], 'helper_cents' => ['nullable', 'integer', 'min:0']]);
        $samples = collect([[2, 8], [5, 15], [10, 25], [20, 40]])->map(fn ($s) => ['km' => $s[0], 'min' => $s[1], 'cents' => RideCatalog::price($d, $s[0] * 1000, $s[1] * 60)]);

        return response()->json(['data' => $samples]);
    }

    /** POST /motorista/painel/enviar — manda o cadastro para a equipe. */
    public function submit(Request $r): JsonResponse
    {
        return response()->json(['data' => $this->drivers->view($this->drivers->submit($this->driver($r)))]);
    }

    /** POST /motorista/painel/online {vehicle_id, lat, lng} */
    public function online(Request $r): JsonResponse
    {
        $d = $r->validate(['vehicle_id' => ['required', 'integer'], 'lat' => ['required', 'numeric'], 'lng' => ['required', 'numeric']]);

        return response()->json(['data' => $this->drivers->view($this->drivers->goOnline($this->driver($r), (int) $d['vehicle_id'], (float) $d['lat'], (float) $d['lng']))]);
    }

    /** POST /motorista/painel/offline */
    public function offline(Request $r): JsonResponse
    {
        return response()->json(['data' => $this->drivers->view($this->drivers->goOffline($this->driver($r)))]);
    }

    /** POST /motorista/painel/posicao {lat, lng, heading?, accuracy?} — só com o app aberto. */
    public function ping(Request $r): JsonResponse
    {
        $d = $r->validate(['lat' => ['required', 'numeric'], 'lng' => ['required', 'numeric'], 'heading' => ['nullable', 'integer', 'between:0,359'], 'accuracy' => ['nullable', 'integer', 'min:0']]);
        $driver = $this->driver($r);
        $this->drivers->ping($driver, (float) $d['lat'], (float) $d['lng'], $d['heading'] ?? null, isset($d['accuracy']) ? min(32767, (int) $d['accuracy']) : null);
        $ride = $driver->current_ride_id ? Ride::with(['passenger', 'vehicle', 'driver.user', 'promo'])->find($driver->current_ride_id) : null;
        if ($ride) {
            $this->rides->expireIfDue($ride);
        }

        return response()->json(['data' => ['ride' => $ride && $ride->active() ? $ride->view('driver') : null]]);
    }

    private function ride(Request $r, int $id): Ride
    {
        return Ride::whereKey($id)->where('ride_driver_id', $this->driver($r)->id)->with(['passenger', 'vehicle', 'driver.user', 'promo'])->firstOrFail();
    }

    /** GET /motorista/painel/corridas/{id} */
    public function rideShow(Request $r, int $id): JsonResponse
    {
        $ride = $this->rides->expireIfDue($this->ride($r, $id));

        return response()->json(['data' => $ride->view('driver') + ['messages' => in_array($ride->status, ['accepted', 'arrived', 'in_progress', 'completed'], true) ? $this->rides->messages($ride) : []]]);
    }

    /** POST /motorista/painel/corridas/{id}/{acao} — aceitar | recusar | cheguei | iniciar | concluir | cancelar */
    public function rideAction(Request $r, int $id, string $action): JsonResponse
    {
        $d = $this->driver($r);
        $ride = match ($action) {
            'aceitar' => $this->rides->accept($d, $id),
            'recusar' => (function () use ($d, $id) {
                $this->rides->decline($d, $id);

                return null;
            })(),
            'cheguei' => $this->rides->arrived($d->fresh(), $id),
            'iniciar' => $this->rides->start($d, $id, (string) $r->validate(['pin' => ['required', 'string', 'max:6']])['pin']),
            'concluir' => $this->rides->complete($d, $id, $r->filled('final_cents') ? (int) $r->validate(['final_cents' => ['integer', 'min:0']])['final_cents'] : null),
            'cancelar' => $this->rides->cancel($r->user(), $this->ride($r, $id), 'driver', $r->validate(['reason' => ['nullable', 'string', 'max:200']])['reason'] ?? null),
            default => abort(404),
        };

        return response()->json(['data' => $ride ? $ride->fresh(['passenger', 'vehicle', 'driver.user', 'promo'])->view('driver') : null]);
    }

    /** POST /motorista/painel/corridas/{id}/mensagens */
    public function message(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['body' => ['required', 'string', 'max:500']]);
        $m = $this->rides->message($r->user(), $this->ride($r, $id), $d['body']);

        return response()->json(['data' => $this->rides->msgView($m, 'driver')], 201);
    }

    /** POST /motorista/painel/corridas/{id}/avaliar */
    public function rate(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['stars' => ['required', 'integer', 'between:1,5'], 'tags' => ['nullable', 'array', 'max:6'], 'tags.*' => ['string', 'max:40'], 'comment' => ['nullable', 'string', 'max:400']]);
        $this->rides->rate($this->ride($r, $id), 'driver', $d['stars'], $d['tags'] ?? [], $d['comment'] ?? null);

        return response()->json(['data' => ['ok' => true]]);
    }

    /** GET /motorista/painel/corridas — histórico */
    public function rides(Request $r): JsonResponse
    {
        $p = Ride::where('ride_driver_id', $this->driver($r)->id)->with(['passenger', 'vehicle', 'driver.user'])->latest('id')->paginate(20);

        return response()->json(['data' => collect($p->items())->map(fn ($x) => $x->view('driver')), 'meta' => ['page' => $p->currentPage(), 'last' => $p->lastPage()]]);
    }

    /** GET /motorista/painel/ganhos?days= */
    public function earnings(Request $r): JsonResponse
    {
        $days = (int) ($r->validate(['days' => ['nullable', 'integer', 'between:1,90']])['days'] ?? 7);

        return response()->json(['data' => $this->drivers->earnings($this->driver($r), $days)]);
    }

    /** GET /motorista/painel/promocoes — promoções de lojistas; o motorista adere às de desconto. */
    public function promos(Request $r): JsonResponse
    {
        $d = $this->driver($r);
        $joined = DB::table('ride_promo_drivers')->where('ride_driver_id', $d->id)->pluck('ride_promo_id')->all();
        $list = RidePromo::live()->orderByDesc('id')->limit(60)->get()
            ->filter(fn ($p) => (! $p->municipality_id || $p->municipality_id === $d->municipality_id) && (! $p->uf || $p->uf === $d->municipality?->uf))
            ->map(fn ($p) => $p->card() + ['joined' => in_array($p->id, $joined, true)])->values();

        return response()->json(['data' => $list]);
    }

    /** POST /motorista/painel/promocoes/{id} {join} */
    public function promoJoin(Request $r, int $id, PromoService $promos): JsonResponse
    {
        $d = $r->validate(['join' => ['required', 'boolean']]);
        $promos->join($this->driver($r), RidePromo::live()->findOrFail($id), (bool) $d['join']);

        return response()->json(['data' => ['ok' => true]]);
    }

    /** GET /motorista/painel/mercadopago */
    public function mp(Request $r, MercadoPagoConnectService $mp): JsonResponse
    {
        return response()->json(['data' => $mp->status($this->driver($r))]);
    }

    /** POST /motorista/painel/mercadopago/conectar — devolve a URL de autorização. */
    public function mpConnect(Request $r, MercadoPagoConnectService $mp): JsonResponse
    {
        return response()->json(['data' => ['url' => $mp->authorizeUrl($this->driver($r))]]);
    }

    /** DELETE /motorista/painel/mercadopago */
    public function mpDisconnect(Request $r, MercadoPagoConnectService $mp): JsonResponse
    {
        $mp->disconnect($this->driver($r));

        return response()->json(['data' => $mp->status($this->driver($r)->fresh())]);
    }
}
