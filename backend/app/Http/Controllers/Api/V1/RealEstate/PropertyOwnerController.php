<?php

namespace App\Http\Controllers\Api\V1\RealEstate;

use App\Domains\RealEstate\Models\Property;
use App\Domains\RealEstate\Models\PropertyLead;
use App\Domains\RealEstate\Models\PropertyPhoto;
use App\Domains\RealEstate\Services\ListingService;
use App\Domains\RealEstate\Services\PhotoService;
use App\Domains\RealEstate\Support\Catalog;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Painel do anunciante e favoritos (exige login). */
class PropertyOwnerController extends Controller
{
    public function __construct(private readonly ListingService $listings, private readonly PhotoService $photos) {}

    // Cadastro do anunciante

    public function advertiser(Request $r): JsonResponse
    {
        $a = $this->listings->advertiser($r->user());

        return response()->json(['data' => $a ? [...$a->publicCard(), 'phone' => $a->phone, 'suspended' => (bool) $a->suspended_at] : null]);
    }

    public function saveAdvertiser(Request $r): JsonResponse
    {
        $d = $r->validate([
            'kind' => ['required', Rule::in(array_keys(Catalog::ADVERTISER_KINDS))],
            'display_name' => ['required', 'string', 'min:2', 'max:80'],
            'creci' => ['nullable', 'string', 'max:20', 'regex:/^[0-9A-Za-z\-\/ ]+$/'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9()+\-\s]{10,20}$/'],
            'whatsapp' => ['nullable', 'boolean'],
        ]);
        $a = $this->listings->saveAdvertiser($r->user(), $d);

        return response()->json(['data' => [...$a->publicCard(), 'phone' => $a->phone]]);
    }

    // Anúncios

    private function rules(bool $create): array
    {
        $req = $create ? 'required' : 'sometimes';

        return [
            'purpose' => [$req, Rule::in(array_keys(Catalog::PURPOSES))],
            'type' => [$req, Rule::in(array_keys(Catalog::TYPES))],
            'title' => [$req, 'string', 'min:10', 'max:120'],
            'description' => [$req, 'string', 'max:6000'],
            'price_cents' => [$req, 'integer', 'min:1000', 'max:100000000000'],
            'condo_fee_cents' => ['nullable', 'integer', 'min:0'],
            'iptu_cents' => ['nullable', 'integer', 'min:0'],
            'area_m2' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'land_area_m2' => ['nullable', 'integer', 'min:1', 'max:100000000'],
            'bedrooms' => ['nullable', 'integer', 'min:0', 'max:30'],
            'suites' => ['nullable', 'integer', 'min:0', 'max:30'],
            'bathrooms' => ['nullable', 'integer', 'min:0', 'max:30'],
            'parking' => ['nullable', 'integer', 'min:0', 'max:50'],
            'furnished' => ['nullable', 'boolean'], 'pets' => ['nullable', 'boolean'], 'accepts_financing' => ['nullable', 'boolean'],
            'amenities' => ['nullable', 'array'], 'amenities.*' => ['string'],
            'municipality_id' => [$req, 'integer', 'exists:municipalities,id'],
            'administrative_region_id' => ['nullable', 'integer', 'exists:administrative_regions,id'],
            'neighborhood' => ['nullable', 'string', 'max:80'],
            'street' => ['nullable', 'string', 'max:120'], 'number' => ['nullable', 'string', 'max:12'], 'complement' => ['nullable', 'string', 'max:60'],
            'postal_code' => ['nullable', 'string', 'max:9'],
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
            'show_exact_location' => ['nullable', 'boolean'],
        ];
    }

    private function mine(Request $r, int $id): Property
    {
        $p = Property::with(['photos', 'municipality:id,name,uf', 'region:id,name'])->find($id);
        abort_unless($p && $p->user_id === $r->user()->id, 404, 'Anúncio não encontrado.');

        return $p;
    }

    private function full(Property $p): array
    {
        return [
            ...$p->card(),
            ...$p->only(['description', 'iptu_cents', 'land_area_m2', 'furnished', 'pets', 'accepts_financing', 'amenities', 'municipality_id', 'administrative_region_id',
                'street', 'number', 'complement', 'postal_code', 'lat', 'lng', 'show_exact_location', 'status', 'rejection_reason', 'closed_reason', 'views', 'leads_count', 'cover_photo_id']),
            'photos' => $p->photos->map->toApiArray()->values(),
            'expires_at' => $p->expires_at?->toIso8601String(),
            'featured_until' => $p->featured_until?->toIso8601String(),
            'unread_leads' => PropertyLead::where('property_id', $p->id)->whereNull('read_at')->where('channel', 'form')->count(),
        ];
    }

    public function index(Request $r): JsonResponse
    {
        $rows = Property::where('user_id', $r->user()->id)->with(['photos', 'municipality:id,name,uf', 'region:id,name'])->latest('updated_at')->get();

        return response()->json(['data' => $rows->map(fn ($p) => $this->full($p))->values()]);
    }

    public function show(Request $r, int $id): JsonResponse
    {
        return response()->json(['data' => $this->full($this->mine($r, $id))]);
    }

    public function store(Request $r): JsonResponse
    {
        $p = $this->listings->create($r->user(), $r->validate($this->rules(true)));

        return response()->json(['data' => $this->full($p->load(['photos', 'municipality', 'region']))], 201);
    }

    public function update(Request $r, int $id): JsonResponse
    {
        $p = $this->listings->update($r->user(), $this->mine($r, $id), $r->validate($this->rules(false)));

        return response()->json(['data' => $this->full($p->load(['photos', 'municipality', 'region']))]);
    }

    public function action(Request $r, int $id, string $action): JsonResponse
    {
        $p = $this->mine($r, $id);
        $p = match ($action) {
            'submit' => $this->listings->submit($r->user(), $p),
            'pause' => $this->listings->pause($r->user(), $p),
            'renew' => $this->listings->renew($r->user(), $p),
            'close' => $this->listings->close($r->user(), $p, $r->validate(['reason' => ['required', Rule::in(['sold', 'rented', 'other'])]])['reason']),
            default => abort(404),
        };

        return response()->json(['data' => $this->full($p->load(['photos', 'municipality', 'region']))]);
    }

    public function destroy(Request $r, int $id): Response
    {
        $p = $this->mine($r, $id);
        abort_unless(in_array($p->status, ['draft', 'rejected'], true), 422, 'Só rascunhos e anúncios recusados podem ser apagados. Encerre o anúncio.');
        foreach ($p->photos as $ph) {
            $this->photos->delete($ph);
        }
        $p->delete();

        return response()->noContent();
    }

    // Fotos

    public function uploadPhoto(Request $r, int $id): JsonResponse
    {
        $p = $this->mine($r, $id);
        $r->validate(['photo' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp,image/gif', 'max:'.(1024 * (int) config('onibus.realestate.max_upload_mb'))]]);
        $photo = $this->photos->upload($p, $r->file('photo'));
        if ($p->status === 'published') {
            $p->update(['status' => 'pending', 'submitted_at' => now()]);   // foto nova passa pela moderação
        }

        return response()->json(['data' => $photo->refresh()->toApiArray()], 201);
    }

    public function photo(Request $r, int $id, int $photoId): JsonResponse
    {
        $p = $this->mine($r, $id);
        $photo = PropertyPhoto::where('property_id', $p->id)->findOrFail($photoId);

        return response()->json(['data' => $photo->toApiArray()]);
    }

    public function updatePhoto(Request $r, int $id, int $photoId): JsonResponse
    {
        $p = $this->mine($r, $id);
        $photo = PropertyPhoto::where('property_id', $p->id)->findOrFail($photoId);
        $d = $r->validate(['caption' => ['nullable', 'string', 'max:120'], 'cover' => ['nullable', 'boolean']]);
        if (array_key_exists('caption', $d)) {
            $photo->update(['caption' => $d['caption'] ? strip_tags($d['caption']) : null]);
        }
        if (! empty($d['cover']) && $photo->status === 'ready') {
            $p->update(['cover_photo_id' => $photo->id]);
        }

        return response()->json(['data' => $photo->toApiArray()]);
    }

    public function deletePhoto(Request $r, int $id, int $photoId): Response
    {
        $p = $this->mine($r, $id);
        $this->photos->delete(PropertyPhoto::where('property_id', $p->id)->findOrFail($photoId));

        return response()->noContent();
    }

    public function reorderPhotos(Request $r, int $id): Response
    {
        $d = $r->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']]);
        $this->photos->reorder($this->mine($r, $id), $d['ids']);

        return response()->noContent();
    }

    // Contatos recebidos

    public function leads(Request $r): JsonResponse
    {
        $ids = Property::where('user_id', $r->user()->id)->pluck('title', 'id');
        $rows = PropertyLead::whereIn('property_id', $ids->keys())->where('channel', 'form')->latest('created_at')->limit(200)->get();

        return response()->json(['data' => $rows->map(fn ($l) => [
            'id' => $l->id, 'property_id' => $l->property_id, 'property_title' => $ids[$l->property_id] ?? '', 'name' => $l->name, 'email' => $l->email,
            'phone' => $l->phone, 'message' => $l->message, 'read' => (bool) $l->read_at, 'created_at' => $l->created_at?->toIso8601String(),
        ]), 'meta' => ['whatsapp_clicks_30d' => PropertyLead::whereIn('property_id', $ids->keys())->where('channel', 'whatsapp')->where('created_at', '>=', now()->subDays(30))->count()]]);
    }

    public function readLead(Request $r, int $lead): Response
    {
        $l = PropertyLead::findOrFail($lead);
        abort_unless(Property::whereKey($l->property_id)->where('user_id', $r->user()->id)->exists(), 404);
        $l->update(['read_at' => now()]);

        return response()->noContent();
    }

    // Favoritos

    public function favorites(Request $r): JsonResponse
    {
        $ids = DB::table('property_favorites')->where('user_id', $r->user()->id)->orderByDesc('created_at')->pluck('property_id');
        $rows = Property::whereIn('id', $ids)->with(['photos', 'municipality:id,name,uf', 'region:id,name'])->get()->keyBy('id');

        return response()->json(['data' => $ids->map(fn ($id) => isset($rows[$id]) ? [...$rows[$id]->card(), 'available' => $rows[$id]->status === 'published'] : null)->filter()->values()]);
    }

    public function toggleFavorite(Request $r, int $id): JsonResponse
    {
        abort_unless(Property::whereKey($id)->exists(), 404);
        $q = DB::table('property_favorites')->where('user_id', $r->user()->id)->where('property_id', $id);
        $on = ! $q->exists();
        $on ? DB::table('property_favorites')->insert(['user_id' => $r->user()->id, 'property_id' => $id, 'created_at' => now()]) : $q->delete();

        return response()->json(['data' => ['favorite' => $on]]);
    }
}
