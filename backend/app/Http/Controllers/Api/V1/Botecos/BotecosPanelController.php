<?php

namespace App\Http\Controllers\Api\V1\Botecos;

use App\Domains\Botecos\Models\Edition;
use App\Domains\Botecos\Models\Entry;
use App\Domains\Botecos\Models\Juror;
use App\Domains\Botecos\Models\Place;
use App\Domains\Botecos\Services\BtAccess;
use App\Domains\Botecos\Services\BtMedia;
use App\Domains\Botecos\Services\BtView;
use App\Domains\Botecos\Services\ContestService;
use App\Domains\Botecos\Services\MetricService;
use App\Domains\Botecos\Services\PlaceService;
use App\Domains\Botecos\Support\BtCatalog;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Painel do lojista (ADR-100). Toda rota resolve o estabelecimento por BtAccess::place (dono ou equipe). */
class BotecosPanelController extends Controller
{
    private const PHOTO = ['required', 'file', 'image', 'max:12288'];

    public function __construct(private readonly BtAccess $access, private readonly PlaceService $places, private readonly ContestService $contest, private readonly MetricService $metrics) {}

    private function out(Place $p, int $status = 200): JsonResponse
    {
        $p->refresh()->load([...BtView::CARD_WITH, 'photos', 'menu', 'plan']);

        return response()->json(['data' => BtView::manage($p, $this->places->missing($p))], $status);
    }

    /** GET /botecos/painel — estabelecimentos da conta e se a pessoa também é jurada. */
    public function mine(Request $r): JsonResponse
    {
        $u = $r->user();
        $places = Place::with(BtView::CARD_WITH)->where('owner_user_id', $u->id)->orderBy('name')->get();

        return response()->json(['data' => ['places' => $places->map(fn ($p) => BtView::card($p) + ['status' => $p->status, 'status_label' => BtCatalog::STATUS[$p->status]]),
            'juror' => Juror::whereIn('status', ['active', 'invited'])->where(fn ($q) => $q->where('user_id', $u->id)->orWhere('invited_email', mb_strtolower((string) $u->email)))->exists()]]);
    }

    private function rules(): array
    {
        return ['legal_name' => ['sometimes', 'nullable', 'string', 'max:160'], 'responsible_name' => ['sometimes', 'nullable', 'string', 'max:120'], 'email' => ['sometimes', 'nullable', 'email', 'max:190'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:25'], 'whatsapp' => ['sometimes', 'nullable', 'string', 'max:25'], 'about' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'municipality_id' => ['sometimes', 'nullable', 'integer', 'exists:municipalities,id'], 'administrative_region_id' => ['sometimes', 'nullable', 'integer'], 'neighborhood' => ['sometimes', 'nullable', 'string', 'max:120'],
            'address' => ['sometimes', 'nullable', 'string', 'max:200'], 'zip' => ['sometimes', 'nullable', 'string', 'max:10'], 'lat' => ['sometimes', 'nullable', 'numeric', 'between:-34,6'], 'lng' => ['sometimes', 'nullable', 'numeric', 'between:-75,-28'],
            'google_url' => ['sometimes', 'nullable', 'string', 'max:300'], 'instagram' => ['sometimes', 'nullable', 'string', 'max:120'], 'facebook' => ['sometimes', 'nullable', 'string', 'max:200'], 'hours' => ['sometimes', 'array'],
            'payments' => ['sometimes', 'array'], 'payments.*' => ['string', Rule::in(array_keys(BtCatalog::PAYMENTS))], 'dine_in' => ['sometimes', 'boolean'], 'pickup' => ['sometimes', 'boolean'], 'delivery' => ['sometimes', 'boolean'],
            'delivery_info' => ['sometimes', 'nullable', 'string', 'max:300']];
    }

    public function create(Request $r): JsonResponse
    {
        $d = $r->validate(['name' => ['required', 'string', 'min:2', 'max:120'], 'category_id' => ['required', 'integer']] + $this->rules());

        return $this->out($this->places->create($r->user(), $d), 201);
    }

    public function show(Request $r, int $place): JsonResponse
    {
        return $this->out($this->access->place($r->user(), $place));
    }

    public function update(Request $r, int $place): JsonResponse
    {
        $p = $this->access->place($r->user(), $place);
        $d = $r->validate(['name' => ['sometimes', 'string', 'min:2', 'max:120'], 'category_id' => ['sometimes', 'integer']] + $this->rules());
        if ($p->owner_user_id !== $r->user()->id && array_key_exists('municipality_id', $d)) {
            BtAccess::city($r->user(), 'places', $d['municipality_id']);      // coordenador não leva cadastro para outra cidade
        }

        return $this->out($this->places->update($p, $d, $r->user()->id));
    }

    public function submit(Request $r, int $place): JsonResponse
    {
        return $this->out($this->places->submit($this->access->place($r->user(), $place), $r->user()->id));
    }

    public function pause(Request $r, int $place): JsonResponse
    {
        $p = $this->access->place($r->user(), $place);
        $d = $r->validate(['on' => ['required', 'boolean']]);

        return $this->out($this->places->pause($p, $d['on'], $r->user()->id));
    }

    public function image(Request $r, int $place, string $role): JsonResponse
    {
        $p = $this->access->place($r->user(), $place);
        $r->validate(['photo' => self::PHOTO]);

        return $this->out($this->places->setImage($p, $role, $r->file('photo')));
    }

    public function addPhoto(Request $r, int $place): JsonResponse
    {
        $p = $this->access->place($r->user(), $place);
        $d = $r->validate(['photo' => self::PHOTO, 'kind' => ['required', Rule::in(array_keys(BtCatalog::PHOTO_KINDS))], 'caption' => ['nullable', 'string', 'max:120']]);
        $this->places->addPhoto($p, $r->file('photo'), $d['kind'], $d['caption'] ?? null);

        return $this->out($p, 201);
    }

    public function deletePhoto(Request $r, int $place, int $id): JsonResponse
    {
        $p = $this->access->place($r->user(), $place);
        $this->places->deletePhoto($p, $id);

        return $this->out($p);
    }

    public function saveItem(Request $r, int $place, ?int $id = null): JsonResponse
    {
        $p = $this->access->place($r->user(), $place);
        $d = $r->validate(['name' => ['required', 'string', 'max:100'], 'section' => ['nullable', 'string', 'max:60'], 'description' => ['nullable', 'string', 'max:400'], 'price_cents' => ['nullable', 'integer', 'between:0,10000000'], 'active' => ['nullable', 'boolean']]);
        $m = $this->places->saveItem($p, $d, $id);

        return response()->json(['data' => BtView::item($m)], $id ? 200 : 201);
    }

    public function itemPhoto(Request $r, int $place, int $id): JsonResponse
    {
        $p = $this->access->place($r->user(), $place);
        $r->validate(['photo' => self::PHOTO]);

        return response()->json(['data' => BtView::item($this->places->itemPhoto($p, $id, $r->file('photo')))]);
    }

    public function deleteItem(Request $r, int $place, int $id): JsonResponse
    {
        $this->places->deleteItem($this->access->place($r->user(), $place), $id);

        return response()->json(['ok' => true]);
    }

    /** GET /botecos/painel/{place}/numeros?days= — visitas, WhatsApp, mapa e redes. */
    public function metrics(Request $r, int $place): JsonResponse
    {
        $p = $this->access->place($r->user(), $place);
        $d = $r->validate(['days' => ['nullable', 'integer', 'in:7,30,90']]);

        return response()->json(['data' => $this->metrics->summary($p->id, (int) ($d['days'] ?? 30))]);
    }

    /** GET /botecos/painel/{place}/concurso — edições abertas, inscrições, selos e prêmios (sem notas de ficha nem visitas marcadas). */
    public function contest(Request $r, int $place): JsonResponse
    {
        $p = $this->access->place($r->user(), $place);
        $open = Edition::with('municipalities:id,name,uf', 'categories')->where('status', 'published')->orderBy('entries_until')->get()
            ->filter(fn (Edition $e) => $e->acceptsEntries() && $e->cities()->contains('id', $p->municipality_id));
        $entries = Entry::with('edition.municipalities:id,name,uf', 'edition.categories', 'category', 'awards', 'place.municipality')->where('place_id', $p->id)->orderByDesc('id')->get();

        return response()->json(['data' => ['published' => $p->status === 'published', 'open' => $open->map(fn ($e) => BtView::edition($e) + ['rules' => $e->rules])->values(),
            'entries' => $entries->map(function (Entry $e) {
                $done = $e->edition->status === 'finished';

                return BtView::entry($e) + ['status' => $e->status, 'review_note' => $e->review_note, 'edition' => BtView::edition($e->edition), 'dish_photo' => BtMedia::url($e->dish_photo_path),
                    'position' => $done ? $e->final_position : null, 'score' => $done ? $e->final_score : null,
                    'awards' => $done ? $e->awards->map(fn ($a) => ['code' => $a->code, 'title' => $a->title, 'status' => $a->status])->values() : []];
            })]]);
    }

    public function enter(Request $r, int $place): JsonResponse
    {
        $p = $this->access->place($r->user(), $place);
        $d = $r->validate(['edition_id' => ['required', 'integer'], 'category_id' => ['required', 'integer'], 'dish_name' => ['required', 'string', 'max:100'], 'dish_description' => ['nullable', 'string', 'max:600'],
            'dish_price_cents' => ['nullable', 'integer', 'between:0,10000000'], 'accept_rules' => ['accepted']]);
        $e = Edition::where('status', '!=', 'draft')->findOrFail($d['edition_id']);
        $entry = $this->contest->enter($p, $e, $d, $r->user()->id);

        return response()->json(['data' => ['id' => $entry->id, 'status' => $entry->status]], 201);
    }

    private function entry(Place $p, int $id): Entry
    {
        return Entry::with('edition', 'place')->where('place_id', $p->id)->findOrFail($id);
    }

    public function dishPhoto(Request $r, int $place, int $id): JsonResponse
    {
        $entry = $this->entry($this->access->place($r->user(), $place), $id);
        $r->validate(['photo' => self::PHOTO]);

        return response()->json(['data' => ['photo' => BtMedia::url($this->contest->dishPhoto($entry, $r->file('photo'))->dish_photo_path)]]);
    }

    public function withdraw(Request $r, int $place, int $id): JsonResponse
    {
        $entry = $this->contest->withdraw($this->entry($this->access->place($r->user(), $place), $id), $r->user()->id);

        return response()->json(['data' => ['status' => $entry->status]]);
    }
}
