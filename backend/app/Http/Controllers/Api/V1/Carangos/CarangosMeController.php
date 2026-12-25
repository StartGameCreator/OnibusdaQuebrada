<?php

namespace App\Http\Controllers\Api\V1\Carangos;

use App\Domains\Carangos\Models\CarLead;
use App\Domains\Carangos\Models\CarListing;
use App\Domains\Carangos\Models\CarPhoto;
use App\Domains\Carangos\Services\CarListingService;
use App\Domains\Carangos\Services\CarPhotoService;
use App\Domains\Carangos\Services\CarSearchService;
use App\Domains\Carangos\Support\CarCatalog;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Painel do anunciante (particular ou revenda), contatos recebidos e favoritos. Exige login. */
class CarangosMeController extends Controller
{
    public function __construct(private readonly CarListingService $listings, private readonly CarPhotoService $photos) {}

    // Cadastro do anunciante

    public function advertiser(Request $r): JsonResponse
    {
        $a = $this->listings->advertiser($r->user());
        $ids = CarListing::where('user_id', $r->user()->id)->pluck('id');

        return response()->json([
            'data' => $a ? [...$a->publicCard(), 'phone' => $a->phone, 'cnpj' => $a->cnpj, 'cpf_masked' => CarCatalog::maskCpf($a->cpf), 'municipality_id' => $a->municipality_id, 'suspended' => (bool) $a->suspended_at, 'pending_verification' => $a->kind === 'dealer' && ! $a->cnpj_verified_at] : null,
            'meta' => ['unread_leads' => $ids->isEmpty() ? 0 : CarLead::whereIn('car_listing_id', $ids)->where('channel', 'form')->whereNull('read_at')->count()],
        ]);
    }

    public function saveAdvertiser(Request $r): JsonResponse
    {
        $d = $r->validate([
            'kind' => ['required', Rule::in(array_keys(CarCatalog::ADVERTISER_KINDS))],
            'display_name' => ['required', 'string', 'min:2', 'max:80'],
            'cnpj' => ['nullable', 'required_if:kind,dealer', 'string', 'max:18'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9()+\-\s]{10,20}$/'],
            'whatsapp' => ['nullable', 'boolean'],
            'address' => ['nullable', 'string', 'max:160'],
            'hours' => ['nullable', 'string', 'max:120'],
            'maps_url' => ['nullable', 'string', 'max:300'],
            'cpf' => ['nullable', 'string', 'max:14'],
            'municipality_id' => ['nullable', 'integer', 'exists:municipalities,id'],
            'adult' => ['nullable', 'boolean'],
            'accept_terms' => ['nullable', 'boolean'],
        ]);
        $a = $this->listings->saveAdvertiser($r->user(), $d);

        return response()->json(['data' => [...$a->publicCard(), 'phone' => $a->phone, 'cnpj' => $a->cnpj, 'cpf_masked' => CarCatalog::maskCpf($a->cpf), 'pending_verification' => $a->kind === 'dealer' && ! $a->cnpj_verified_at]]);
    }

    // Anúncios

    private function rules(bool $create): array
    {
        $req = $create ? 'required' : 'sometimes';
        $y = (int) now()->format('Y') + 1;

        return [
            'type' => [$req, Rule::in(array_keys(CarCatalog::TYPES))],
            'condition' => ['sometimes', Rule::in(array_keys(CarCatalog::CONDITIONS))],
            'car_brand_id' => [$req, 'integer', 'exists:car_brands,id'],
            'model' => [$req, 'string', 'min:1', 'max:60'],
            'version' => ['nullable', 'string', 'max:80'],
            'year_manufacture' => [$req, 'integer', 'min:1920', "max:{$y}"],
            'year_model' => [$req, 'integer', 'min:1920', 'max:'.($y + 1)],
            'km' => [$req, 'integer', 'min:0', 'max:3000000'],
            'fuel' => [$req, Rule::in(array_keys(CarCatalog::FUELS))],
            'transmission' => ['nullable', Rule::in(array_keys(CarCatalog::TRANSMISSIONS))],
            'body' => ['nullable', 'string', 'max:12'],
            'color' => ['nullable', Rule::in(array_keys(CarCatalog::COLORS))],
            'doors' => ['nullable', 'integer', 'min:0', 'max:6'],
            'engine_cc' => ['nullable', 'integer', 'min:49', 'max:20000'],
            'plate' => ['nullable', 'string', 'max:8'],
            'description' => [$req, 'string', 'min:20', 'max:5000'],
            'price_cents' => [$req, 'integer', 'min:100000', 'max:5000000000'],
            'negotiable' => ['nullable', 'boolean'], 'accepts_trade' => ['nullable', 'boolean'], 'accepts_financing' => ['nullable', 'boolean'],
            'features' => ['nullable', 'array'], 'features.*' => ['string'],
            'history' => ['nullable', 'array'], 'history.*' => ['string'],
            'fipe_code' => ['nullable', 'string', 'max:10'],
            'fipe_year' => ['nullable', 'string', 'max:8'],
            'municipality_id' => [$req, 'integer', 'exists:municipalities,id'],
            'administrative_region_id' => ['nullable', 'integer', 'exists:administrative_regions,id'],
            'neighborhood' => ['nullable', 'string', 'max:80'],
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
            'show_exact_location' => ['nullable', 'boolean'],
        ];
    }

    private function mine(Request $r, int $id): CarListing
    {
        $l = CarListing::with(CarSearchService::WITH)->find($id);
        abort_unless($l && $l->user_id === $r->user()->id, 404, 'Anúncio não encontrado.');

        return $l;
    }

    private function full(CarListing $l): array
    {
        return [
            ...$l->card(),
            ...$l->only(['status', 'car_brand_id', 'description', 'body', 'color', 'doors', 'engine_cc', 'plate_final', 'features', 'history', 'fipe_code', 'fipe_year',
                'municipality_id', 'administrative_region_id', 'lat', 'lng', 'show_exact_location', 'review_reasons', 'rejection_reason', 'views', 'leads_count']),
            'plate' => $l->plate,                                    // só o dono vê a placa completa
            'photos' => $l->photos->map->toApiArray()->values(),
            'expires_at' => $l->expires_at?->toIso8601String(),
            'featured_until' => $l->featured_until?->toIso8601String(),
            'unread_leads' => CarLead::where('car_listing_id', $l->id)->where('channel', 'form')->whereNull('read_at')->count(),
        ];
    }

    public function index(Request $r): JsonResponse
    {
        $rows = CarListing::where('user_id', $r->user()->id)->with(CarSearchService::WITH)->latest('updated_at')->get();

        return response()->json(['data' => $rows->map(fn ($l) => $this->full($l))->values()]);
    }

    public function show(Request $r, int $id): JsonResponse
    {
        return response()->json(['data' => $this->full($this->mine($r, $id))]);
    }

    public function store(Request $r): JsonResponse
    {
        $l = $this->listings->create($r->user(), $r->validate($this->rules(true)));

        return response()->json(['data' => $this->full($l->load(CarSearchService::WITH))], 201);
    }

    public function update(Request $r, int $id): JsonResponse
    {
        $l = $this->listings->update($r->user(), $this->mine($r, $id), $r->validate($this->rules(false)));

        return response()->json(['data' => $this->full($l->load(CarSearchService::WITH))]);
    }

    public function action(Request $r, int $id, string $action): JsonResponse
    {
        $l = $this->mine($r, $id);
        $l = match ($action) {
            'publish' => $this->listings->publish($r->user(), $l),
            'pause' => $this->listings->pause($r->user(), $l),
            'renew' => $this->listings->renew($r->user(), $l),
            'sold' => $this->listings->sold($r->user(), $l),
            default => abort(404),
        };

        return response()->json(['data' => $this->full($l->load(CarSearchService::WITH))]);
    }

    public function destroy(Request $r, int $id): Response
    {
        $l = $this->mine($r, $id);
        abort_unless(in_array($l->status, ['draft', 'rejected', 'expired', 'paused'], true), 422, 'Pause ou marque como vendido antes de apagar.');
        foreach ($l->photos as $ph) {
            $this->photos->delete($ph);
        }
        $l->delete();

        return response()->noContent();
    }

    // Fotos

    public function uploadPhoto(Request $r, int $id): JsonResponse
    {
        $l = $this->mine($r, $id);
        abort_if($l->status === 'sold', 422, 'Este anúncio foi encerrado.');
        $r->validate(['photo' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:'.(1024 * (int) config('onibus.realestate.max_upload_mb'))]]);

        return response()->json(['data' => $this->photos->upload($l, $r->file('photo'))->toApiArray()], 201);
    }

    public function reorderPhotos(Request $r, int $id): Response
    {
        $d = $r->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']]);
        $this->photos->reorder($this->mine($r, $id), $d['ids']);

        return response()->noContent();
    }

    public function deletePhoto(Request $r, int $id, int $photoId): Response
    {
        $l = $this->mine($r, $id);
        $this->photos->delete(CarPhoto::where('car_listing_id', $l->id)->findOrFail($photoId));

        return response()->noContent();
    }

    // Contatos recebidos

    public function leads(Request $r): JsonResponse
    {
        $ids = CarListing::where('user_id', $r->user()->id)->pluck('title', 'id');
        $rows = CarLead::whereIn('car_listing_id', $ids->keys())->where('channel', 'form')->latest('created_at')->limit(300)->get();

        return response()->json(['data' => $rows->map(fn ($l) => [
            'id' => $l->id, 'listing_id' => $l->car_listing_id, 'listing_title' => $ids[$l->car_listing_id] ?? '', 'name' => $l->name, 'email' => $l->email,
            'phone' => $l->phone, 'message' => $l->message, 'offer_cents' => $l->offer_cents, 'trade_vehicle' => $l->trade_vehicle, 'wants_financing' => $l->wants_financing,
            'read' => (bool) $l->read_at, 'created_at' => $l->created_at?->toIso8601String(),
        ]), 'meta' => ['whatsapp_clicks_30d' => CarLead::whereIn('car_listing_id', $ids->keys())->where('channel', 'whatsapp')->where('created_at', '>=', now()->subDays(30))->count()]]);
    }

    public function readLead(Request $r, int $lead): Response
    {
        $l = CarLead::findOrFail($lead);
        abort_unless(CarListing::whereKey($l->car_listing_id)->where('user_id', $r->user()->id)->exists(), 404);
        $l->update(['read_at' => now()]);

        return response()->noContent();
    }

    // Favoritos

    public function favorites(Request $r): JsonResponse
    {
        $ids = DB::table('car_favorites')->where('user_id', $r->user()->id)->orderByDesc('created_at')->pluck('car_listing_id');
        $rows = CarListing::whereIn('id', $ids)->with(CarSearchService::WITH)->get()->keyBy('id');

        return response()->json(['data' => $ids->map(fn ($id) => isset($rows[$id]) ? [...$rows[$id]->card(), 'available' => $rows[$id]->status === 'published'] : null)->filter()->values()]);
    }

    public function toggleFavorite(Request $r, int $id): JsonResponse
    {
        abort_unless(CarListing::whereKey($id)->exists(), 404);
        $q = DB::table('car_favorites')->where('user_id', $r->user()->id)->where('car_listing_id', $id);
        $on = ! $q->exists();
        $on ? DB::table('car_favorites')->insert(['user_id' => $r->user()->id, 'car_listing_id' => $id, 'created_at' => now()]) : $q->delete();

        return response()->json(['data' => ['favorite' => $on]]);
    }
}
