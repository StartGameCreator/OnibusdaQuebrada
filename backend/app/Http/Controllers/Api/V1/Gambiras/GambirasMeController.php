<?php

namespace App\Http\Controllers\Api\V1\Gambiras;

use App\Domains\Communication\Models\UserBlock;
use App\Domains\Gambiras\Models\GambiraListing;
use App\Domains\Gambiras\Models\GambiraMessage;
use App\Domains\Gambiras\Models\GambiraPhoto;
use App\Domains\Gambiras\Services\GambiraChatService;
use App\Domains\Gambiras\Services\GambiraListingService;
use App\Domains\Gambiras\Services\GambiraPhotoService;
use App\Domains\Gambiras\Support\ListingRules;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Gambiras da Quebrada — perfil, meus anúncios, chat e favoritos (exige login). */
class GambirasMeController extends Controller
{
    public function __construct(private readonly GambiraListingService $listings, private readonly GambiraPhotoService $photos, private readonly GambiraChatService $chat) {}

    public function profile(Request $r): JsonResponse
    {
        $p = $this->listings->profile($r->user());

        return response()->json(['data' => $p ? [...$p->card(), 'municipality_id' => $p->municipality_id, 'banned' => (bool) $p->banned_at] : null, 'meta' => ['unread_chats' => $p ? $this->chat->unreadTotal($r->user()) : 0]]);
    }

    public function saveProfile(Request $r): JsonResponse
    {
        $d = $r->validate(['display_name' => ['required', 'string', 'min:2', 'max:60'], 'municipality_id' => ['nullable', 'integer', 'exists:municipalities,id'], 'adult' => ['nullable', 'boolean'], 'accept_terms' => ['nullable', 'boolean']]);
        $p = $this->listings->saveProfile($r->user(), $d);

        return response()->json(['data' => $p->refresh()->card()]);
    }

    private function rules(bool $create): array
    {
        $req = $create ? 'required' : 'sometimes';

        return [
            'gambira_category_id' => [$req, 'integer', 'exists:gambira_categories,id'],
            'deal' => [$req, Rule::in(array_keys(ListingRules::DEALS))],
            'title' => [$req, 'string', 'min:5', 'max:80'],
            'description' => [$req, 'string', 'min:10', 'max:4000'],
            'price_cents' => ['nullable', 'integer', 'min:100', 'max:10000000000'],
            'negotiable' => ['nullable', 'boolean'], 'accepts_trade' => ['nullable', 'boolean'],
            'trade_wishes' => ['nullable', 'string', 'max:300'],
            'condition' => ['nullable', Rule::in(array_keys(ListingRules::CONDITIONS))],
            'delivery' => ['nullable', 'array'], 'delivery.*' => [Rule::in(array_keys(ListingRules::DELIVERY))],
            'municipality_id' => [$req, 'integer', 'exists:municipalities,id'],
            'administrative_region_id' => ['nullable', 'integer', 'exists:administrative_regions,id'],
            'neighborhood' => ['nullable', 'string', 'max:80'],
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'], 'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
        ];
    }

    private function mine(Request $r, int $id): GambiraListing
    {
        $l = GambiraListing::with(['photos', 'category', 'municipality:id,name,uf', 'region:id,name'])->find($id);
        abort_unless($l && $l->user_id === $r->user()->id, 404, 'Anúncio não encontrado.');

        return $l;
    }

    private function full(GambiraListing $l): array
    {
        return [...$l->card(), ...$l->only(['status', 'description', 'trade_wishes', 'gambira_category_id', 'municipality_id', 'administrative_region_id', 'lat', 'lng', 'review_reasons', 'removed_reason', 'views', 'chats_count']),
            'photos' => $l->photos->map->toApiArray()->values(), 'expires_at' => $l->expires_at?->toIso8601String(), 'bumped_at' => $l->bumped_at?->toIso8601String(),
            'can_bump_at' => $l->bumped_at?->addDays((int) config('onibus.gambiras.bump_every_days'))->toIso8601String()];
    }

    public function listings(Request $r): JsonResponse
    {
        $rows = GambiraListing::where('user_id', $r->user()->id)->where('status', '!=', 'removed')->with(['photos', 'category', 'municipality:id,name,uf', 'region:id,name'])->latest('updated_at')->get();

        return response()->json(['data' => $rows->map(fn ($l) => $this->full($l))->values()]);
    }

    public function listing(Request $r, int $id): JsonResponse
    {
        return response()->json(['data' => $this->full($this->mine($r, $id))]);
    }

    public function store(Request $r): JsonResponse
    {
        $l = $this->listings->create($r->user(), $r->validate($this->rules(true)));

        return response()->json(['data' => $this->full($l->load(['photos', 'category', 'municipality', 'region']))], 201);
    }

    public function update(Request $r, int $id): JsonResponse
    {
        $l = $this->listings->update($r->user(), $this->mine($r, $id), $r->validate($this->rules(false)));

        return response()->json(['data' => $this->full($l->load(['photos', 'category', 'municipality', 'region']))]);
    }

    public function action(Request $r, int $id, string $action): JsonResponse|Response
    {
        $l = $this->mine($r, $id);
        if ($action === 'remove') {
            $this->listings->remove($r->user(), $l);

            return response()->noContent();
        }
        $l = match ($action) {
            'publish' => $this->listings->publish($r->user(), $l),
            'pause' => $this->listings->pause($r->user(), $l),
            'bump' => $this->listings->bump($r->user(), $l),
            'sold' => tap($l)->update(['status' => 'sold', 'featured_until' => null]),
        };

        return response()->json(['data' => $this->full($l->load(['photos', 'category', 'municipality', 'region']))]);
    }

    public function uploadPhoto(Request $r, int $id): JsonResponse
    {
        $l = $this->mine($r, $id);
        $r->validate(['photo' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp,image/gif', 'max:15360']]);

        return response()->json(['data' => $this->photos->upload($l, $r->file('photo'))->refresh()->toApiArray()], 201);
    }

    public function deletePhoto(Request $r, int $id, int $photoId): Response
    {
        $l = $this->mine($r, $id);
        $this->photos->delete(GambiraPhoto::where('gambira_listing_id', $l->id)->findOrFail($photoId));

        return response()->noContent();
    }

    public function reorderPhotos(Request $r, int $id): Response
    {
        $this->photos->reorder($this->mine($r, $id), $r->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']])['ids']);

        return response()->noContent();
    }

    // Chat

    public function chats(Request $r): JsonResponse
    {
        return response()->json(['data' => $this->chat->chats($r->user(), $r->boolean('archived'))]);
    }

    public function startChat(Request $r, int $id): JsonResponse
    {
        $c = $this->chat->start($r->user(), GambiraListing::findOrFail($id));

        return response()->json(['data' => ['id' => $c->id]], 201);
    }

    public function messages(Request $r, int $chat): JsonResponse
    {
        $c = $this->chat->chat($r->user(), $chat);
        $data = $this->chat->messages($r->user(), $c, $r->integer('before') ?: null);
        $this->chat->read($r->user(), $c);

        return response()->json(['data' => $data]);
    }

    public function send(Request $r, int $chat): JsonResponse
    {
        $d = $r->validate([
            'kind' => ['required', Rule::in(['text', 'offer', 'trade'])],
            'body' => ['nullable', 'string', 'max:1500', 'required_if:kind,text'],
            'offer_cents' => ['nullable', 'integer', 'min:100', 'required_if:kind,offer'],
            'trade_listing_id' => ['nullable', 'integer', 'required_if:kind,trade'],
        ]);
        $m = $this->chat->send($r->user(), $this->chat->chat($r->user(), $chat), $d['kind'], $d);

        return response()->json(['data' => $m->toApiArray()], 201);
    }

    public function answer(Request $r, int $chat, int $message): JsonResponse
    {
        $d = $r->validate(['accept' => ['required', 'boolean']]);
        $c = $this->chat->chat($r->user(), $chat);
        $m = $this->chat->answer($r->user(), $c, GambiraMessage::findOrFail($message), (bool) $d['accept']);

        return response()->json(['data' => $m->toApiArray()]);
    }

    public function closeDeal(Request $r, int $chat): Response
    {
        $this->chat->closeDeal($r->user(), $this->chat->chat($r->user(), $chat));

        return response()->noContent();
    }

    public function review(Request $r, int $chat): Response
    {
        $d = $r->validate(['stars' => ['required', 'integer', 'min:1', 'max:5'], 'comment' => ['nullable', 'string', 'max:300']]);
        $this->chat->review($r->user(), $this->chat->chat($r->user(), $chat), (int) $d['stars'], $d['comment'] ?? null);

        return response()->noContent();
    }

    public function archive(Request $r, int $chat): Response
    {
        $this->chat->archive($r->user(), $this->chat->chat($r->user(), $chat), $r->boolean('archived', true));

        return response()->noContent();
    }

    public function reportChat(Request $r, int $chat): Response
    {
        $d = $r->validate(['reason' => ['required', Rule::in(array_keys(ListingRules::REPORT_REASONS))], 'details' => ['nullable', 'string', 'max:500'], 'block' => ['nullable', 'boolean']]);
        $this->chat->report($r->user(), $this->chat->chat($r->user(), $chat), $d['reason'], $d['details'] ?? null, (bool) ($d['block'] ?? false));

        return response()->noContent();
    }

    public function unblock(Request $r, int $userId): Response
    {
        UserBlock::where('blocker_id', $r->user()->id)->where('blocked_id', $userId)->delete();

        return response()->noContent();
    }

    // Favoritos

    public function favorites(Request $r): JsonResponse
    {
        $ids = DB::table('gambira_favorites')->where('user_id', $r->user()->id)->orderByDesc('created_at')->pluck('gambira_listing_id');
        $rows = GambiraListing::whereIn('id', $ids)->with(['photos', 'category', 'municipality:id,name,uf', 'region:id,name'])->get()->keyBy('id');

        return response()->json(['data' => $ids->map(fn ($id) => isset($rows[$id]) ? [...$rows[$id]->card(), 'available' => $rows[$id]->status === 'active'] : null)->filter()->values()]);
    }

    public function toggleFavorite(Request $r, int $id): JsonResponse
    {
        abort_unless(GambiraListing::whereKey($id)->exists(), 404);
        $q = DB::table('gambira_favorites')->where('user_id', $r->user()->id)->where('gambira_listing_id', $id);
        $on = ! $q->exists();
        $on ? DB::table('gambira_favorites')->insert(['user_id' => $r->user()->id, 'gambira_listing_id' => $id, 'created_at' => now()]) : $q->delete();

        return response()->json(['data' => ['favorite' => $on]]);
    }

    /** Meus anúncios ativos, para oferecer numa gambira. */
    public function tradeable(Request $r): JsonResponse
    {
        return response()->json(['data' => GambiraListing::visible()->where('user_id', $r->user()->id)->with(['photos', 'category', 'municipality:id,name,uf', 'region:id,name'])->latest('bumped_at')->get()->map->card()->values()]);
    }
}
