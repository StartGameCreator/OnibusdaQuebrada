<?php

namespace App\Http\Controllers\Api\V1\Barbeiros;

use App\Domains\Barbearia\Models\Appointment;
use App\Domains\Barbearia\Models\Integration;
use App\Domains\Barbearia\Models\Review;
use App\Domains\Barbearia\Models\Shop;
use App\Domains\Barbearia\Models\StoreCategory;
use App\Domains\Barbearia\Models\StoreProduct;
use App\Domains\Barbearia\Payments\BbMercadoPago;
use App\Domains\Barbearia\Services\BbMedia;
use App\Domains\Barbearia\Services\BookingService;
use App\Domains\Barbearia\Services\CrmService;
use App\Domains\Barbearia\Services\QueueService;
use App\Domains\Barbearia\Services\ShopView;
use App\Domains\Barbearia\Services\SocialService;
use App\Domains\Barbearia\Support\BbCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Barbeiros da Quebrada (ADR-088): vitrine pública, agendamento do cliente, fila, feed, avisos e loja. */
class BarbeirosController extends Controller
{
    public function __construct(private readonly BookingService $booking, private readonly QueueService $queue, private readonly SocialService $social,
        private readonly CrmService $crm, private readonly BbMercadoPago $mp) {}

    private function shop(string $slug, bool $published = true): Shop
    {
        $s = Shop::with('municipality:id,name,uf', 'photos')->where('slug', $slug)->first();
        if (! $s || ($published && $s->status !== 'published')) {
            throw new TrackingException('not_found', 'Barbearia não encontrada.', 404);
        }

        return $s;
    }

    private function tz(): string
    {
        return (string) config('onibus.barbearia.timezone', 'America/Sao_Paulo');
    }

    // ------------------------------------------------------------------ público

    /** GET /barbeiros/inicio — destaques reais (sem números inventados). */
    public function home(Request $r): JsonResponse
    {
        $data = Cache::remember('bb:home', 120, function () {
            $shops = Shop::with('municipality:id,name,uf', 'services')->where('status', 'published')->orderByDesc('rating_count')->orderByDesc('published_at')->limit(8)->get();

            return [
                'shops' => $shops->map(fn ($s) => ShopView::card($s))->values(),
                'shops_total' => Shop::where('status', 'published')->count(),
                'products' => StoreProduct::where('in_stock', true)->orderByDesc('featured')->orderByDesc('remote_updated_at')->limit(8)->get()->map(fn ($p) => ShopView::product($p))->values(),
            ];
        });
        $data['feed'] = $this->social->feed($r->user('sanctum'), [])['data']->take(9)->values();

        return response()->json(['data' => $data]);
    }

    /** GET /barbeiros/barbearias — busca por nome, cidade, perto de mim, categoria de serviço, aberto agora. */
    public function search(Request $r): JsonResponse
    {
        $f = $r->validate(['q' => ['nullable', 'string', 'max:80'], 'municipality_id' => ['nullable', 'integer'], 'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'], 'category' => ['nullable', 'string', 'max:12'], 'open_now' => ['nullable', 'boolean'],
            'queue' => ['nullable', 'boolean'], 'sort' => ['nullable', 'in:near,rating,new']]);
        $q = Shop::with('municipality:id,name,uf', 'services')->where('status', 'published');
        if (! empty($f['q'])) {
            $t = '%'.mb_strtolower($f['q']).'%';
            $q->where(fn ($w) => $w->whereRaw('lower(name) like ?', [$t])->orWhereRaw('lower(neighborhood) like ?', [$t]));
        }
        if (! empty($f['municipality_id'])) {
            $q->where('municipality_id', $f['municipality_id']);
        }
        if (! empty($f['category']) && array_key_exists($f['category'], BbCatalog::SERVICE_CATEGORIES)) {
            $q->whereHas('services', fn ($s) => $s->where('active', true)->where('category', $f['category']));
        }
        if (! empty($f['queue'])) {
            $q->where('queue_enabled', true)->where('queue_open', true);
        }
        $near = isset($f['lat'], $f['lng']) ? [(float) $f['lat'], (float) $f['lng']] : null;
        $rows = $q->limit(400)->get()->map(fn (Shop $s) => [$s, $near && $s->lat !== null ? BbCatalog::km($near[0], $near[1], $s->lat, $s->lng) : null]);
        if (! empty($f['open_now'])) {
            $rows = $rows->filter(fn ($x) => ShopView::openNow($x[0], $this->tz()));
        }
        $sort = $f['sort'] ?? ($near ? 'near' : 'rating');
        $rows = match ($sort) {
            'near' => $rows->sortBy(fn ($x) => $x[1] ?? 99999),
            'new' => $rows->sortByDesc(fn ($x) => $x[0]->published_at?->timestamp ?? 0),
            default => $rows->sortByDesc(fn ($x) => [(float) ($x[0]->rating_avg ?? 0), $x[0]->rating_count]),
        };

        return response()->json(['data' => $rows->take(60)->map(fn ($x) => ShopView::card($x[0], $x[1]))->values(), 'meta' => ['total' => $rows->count()]]);
    }

    public function show(Request $r, string $slug): JsonResponse
    {
        $s = $this->shop($slug);
        $u = $r->user('sanctum');
        $follow = $u ? DB::table('bb_follows')->where('shop_id', $s->id)->where('user_id', $u->id)->first() : null;

        return response()->json(['data' => ShopView::full($s, $this->mp->available($s)) + [
            'categories' => BbCatalog::SERVICE_CATEGORIES,
            'me' => $u ? ['following' => (bool) $follow, 'offers' => (bool) ($follow->offers ?? false)] : null,
            'feed' => $this->social->feed($u, ['shop_id' => $s->id])['data']->take(9)->values(),
        ]]);
    }

    public function availability(Request $r, string $slug): JsonResponse
    {
        $d = $r->validate(['service_ids' => ['required', 'array', 'min:1', 'max:4'], 'service_ids.*' => ['integer'], 'member_id' => ['nullable', 'integer'],
            'date' => ['required', 'date_format:Y-m-d']]);

        return response()->json(['data' => $this->booking->availability($this->shop($slug), $d['service_ids'], $d['member_id'] ?? null, $d['date'])]);
    }

    public function reviews(Request $r, string $slug): JsonResponse
    {
        $s = $this->shop($slug);
        $p = Review::with('user:id,name,avatar_url')->where('shop_id', $s->id)->where('hidden', false)->orderByDesc('id')->paginate(20);

        return response()->json(['data' => collect($p->items())->map(fn ($x) => ShopView::review($x)), 'meta' => ['page' => $p->currentPage(), 'last' => $p->lastPage()]]);
    }

    public function queueStatus(string $token): JsonResponse
    {
        return response()->json(['data' => $this->queue->publicStatus($token)]);
    }

    public function queueLeave(string $token): JsonResponse
    {
        $this->queue->leave($token);

        return response()->json(['ok' => true]);
    }

    public function feed(Request $r): JsonResponse
    {
        $f = $r->validate(['tab' => ['nullable', 'in:recentes,seguindo'], 'shop_id' => ['nullable', 'integer'], 'tag' => ['nullable', 'string', 'max:20'],
            'user_id' => ['nullable', 'integer'], 'before' => ['nullable', 'integer']]);
        $out = $this->social->feed($r->user('sanctum'), $f);

        return response()->json(['data' => $out['data'], 'meta' => ['next' => $out['next'], 'tags' => BbCatalog::STYLE_TAGS]]);
    }

    public function comments(int $id): JsonResponse
    {
        return response()->json(['data' => $this->social->comments($id)]);
    }

    /** GET /barbeiros/loja — produtos copiados da Nuvemshop; a compra é feita lá. */
    public function store(Request $r): JsonResponse
    {
        $f = $r->validate(['category' => ['nullable', 'integer'], 'q' => ['nullable', 'string', 'max:80'], 'page' => ['nullable', 'integer', 'min:1']]);
        $q = StoreProduct::query()->orderByDesc('in_stock')->orderByDesc('featured')->orderBy('name');
        if (! empty($f['category'])) {
            $q->whereJsonContains('category_ids', (int) $f['category']);
        }
        if (! empty($f['q'])) {
            $t = '%'.mb_strtolower($f['q']).'%';
            $q->where(fn ($w) => $w->whereRaw('lower(name) like ?', [$t])->orWhereRaw('lower(coalesce(brand, \'\')) like ?', [$t]));
        }
        $p = $q->paginate(24);
        $integration = Integration::where('provider', 'nuvemshop')->first();

        return response()->json(['data' => collect($p->items())->map(fn ($x) => ShopView::product($x)),
            'meta' => ['page' => $p->currentPage(), 'last' => $p->lastPage(), 'total' => $p->total(), 'connected' => (bool) $integration?->connected_at,
                'updated_at' => $integration?->last_sync_at?->toIso8601String(),
                'categories' => StoreCategory::orderBy('name')->get(['remote_id', 'name', 'parent_remote_id'])->map(fn ($c) => ['id' => $c->remote_id, 'name' => $c->name, 'parent' => $c->parent_remote_id])]]);
    }

    public function product(int $id): JsonResponse
    {
        $p = StoreProduct::findOrFail($id);
        $related = StoreProduct::where('id', '!=', $p->id)->where('in_stock', true)
            ->when($p->category_ids, fn ($q) => $q->whereJsonContains('category_ids', (int) ($p->category_ids[0] ?? 0)))->limit(4)->get();

        return response()->json(['data' => ShopView::product($p) + ['related' => $related->map(fn ($x) => ShopView::product($x))->values()]]);
    }

    // ------------------------------------------------------------------ cliente (logado)

    public function book(Request $r, string $slug): JsonResponse
    {
        $d = $r->validate(['service_ids' => ['required', 'array', 'min:1', 'max:4'], 'service_ids.*' => ['integer'], 'member_id' => ['nullable', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'], 'time' => ['required', 'date_format:H:i'], 'coupon' => ['nullable', 'string', 'max:20'],
            'notes' => ['nullable', 'string', 'max:300'], 'offers' => ['nullable', 'boolean']]);
        $ap = $this->booking->book($r->user(), $this->shop($slug), $d);

        return response()->json(['data' => BookingService::view($ap, $this->tz()) + ['shop' => ['name' => $ap->shop->name, 'slug' => $ap->shop->slug],
            'barber' => $ap->member->display_name]], 201);
    }

    public function myAppointments(Request $r): JsonResponse
    {
        $tz = $this->tz();
        $list = Appointment::with('items', 'shop', 'member:id,display_name')->where('customer_user_id', $r->user()->id)
            ->orderByDesc('starts_at')->limit(60)->get();
        $reviewed = Review::whereIn('appointment_id', $list->pluck('id'))->pluck('appointment_id')->flip();
        $window = fn (Appointment $a) => (int) ($a->shop?->bookingRules()['cancel_window_hours'] ?? 2);

        return response()->json(['data' => $list->map(fn (Appointment $a) => BookingService::view($a, $tz) + [
            'shop' => ['name' => $a->shop?->name, 'slug' => $a->shop?->slug, 'logo' => BbMedia::single($a->shop?->logo_path), 'address' => $a->shop?->address],
            'barber' => $a->member?->display_name, 'reviewed' => isset($reviewed[$a->id]),
            'can_cancel' => in_array($a->status, ['pending_payment', 'confirmed'], true) && ($a->status === 'pending_payment'
                || now()->timestamp <= $a->starts_at->timestamp - $window($a) * 3600),
            'can_review' => $a->status === 'done' && ! isset($reviewed[$a->id]) && $a->starts_at->gt(now()->subDays(30))])->values()]);
    }

    private function mine(Request $r, int $id): Appointment
    {
        $a = Appointment::with('shop', 'member', 'items')->find($id);
        if (! $a || $a->customer_user_id !== $r->user()->id) {
            throw new TrackingException('not_found', 'Horário não encontrado.', 404);
        }

        return $a;
    }

    public function cancel(Request $r, int $id): JsonResponse
    {
        $a = $this->booking->cancelByCustomer($r->user(), $this->mine($r, $id));

        return response()->json(['data' => BookingService::view($a, $this->tz())]);
    }

    public function pay(Request $r, int $id): JsonResponse
    {
        return response()->json(['data' => $this->booking->checkout($r->user(), $this->mine($r, $id))]);
    }

    public function review(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['rating' => ['required', 'integer', 'between:1,5'], 'comment' => ['nullable', 'string', 'max:800']]);
        $rv = $this->social->review($r->user(), $this->mine($r, $id), $d['rating'], $d['comment'] ?? null);

        return response()->json(['data' => ShopView::review($rv->load('user'))], 201);
    }

    public function joinQueue(Request $r, string $slug): JsonResponse
    {
        $d = $r->validate(['service_id' => ['nullable', 'integer'], 'member_id' => ['nullable', 'integer'], 'name' => ['nullable', 'string', 'max:60']]);
        $e = $this->queue->join($this->shop($slug), $r->user(), $d);

        return response()->json(['data' => ['token' => $e->token, 'number' => $e->number]], 201);
    }

    public function follow(Request $r, string $slug): JsonResponse
    {
        $d = $r->validate(['offers' => ['required', 'boolean']]);
        $this->crm->follow($r->user(), $this->shop($slug), $d['offers']);

        return response()->json(['ok' => true]);
    }

    public function unfollow(Request $r, string $slug): JsonResponse
    {
        $this->crm->unfollow($r->user(), $this->shop($slug, false));

        return response()->json(['ok' => true]);
    }

    public function notices(Request $r): JsonResponse
    {
        return response()->json($this->crm->notices($r->user()) + ['shops' => $this->crm->myShops($r->user())]);
    }

    public function readNotices(Request $r): JsonResponse
    {
        $this->crm->markRead($r->user(), $r->integer('id') ?: null);

        return response()->json(['ok' => true]);
    }

    public function createPost(Request $r): JsonResponse
    {
        $d = $r->validate(['photo' => ['required', 'file', 'image', 'max:12288'], 'caption' => ['nullable', 'string', 'max:600'], 'tags' => ['nullable', 'array', 'max:5'],
            'tags.*' => ['string', 'max:20'], 'appointment_id' => ['nullable', 'integer'], 'shop_id' => ['nullable', 'integer'], 'member_id' => ['nullable', 'integer']]);
        $p = $this->social->post($r->user(), $r->file('photo'), $d);

        return response()->json(['data' => SocialService::postView($p->load('user', 'shop', 'member'), $r->user(), false)], 201);
    }

    public function deletePost(Request $r, int $id): JsonResponse
    {
        $this->social->deletePost($r->user(), $id);

        return response()->json(['ok' => true]);
    }

    public function like(Request $r, int $id): JsonResponse
    {
        return response()->json(['data' => $this->social->like($r->user(), $id)]);
    }

    public function comment(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['body' => ['required', 'string', 'max:500']]);
        $c = $this->social->comment($r->user(), $id, $d['body']);

        return response()->json(['data' => ['id' => $c->id]], 201);
    }

    public function deleteComment(Request $r, int $id): JsonResponse
    {
        $this->social->deleteComment($r->user(), $id);

        return response()->json(['ok' => true]);
    }

    public function report(Request $r): JsonResponse
    {
        $d = $r->validate(['type' => ['required', 'in:post,comment,review'], 'id' => ['required', 'integer'], 'reason' => ['required', 'string', 'max:20'],
            'details' => ['nullable', 'string', 'max:300']]);
        $this->social->report($r->user(), $d['type'], $d['id'], $d['reason'], $d['details'] ?? null);

        return response()->json(['ok' => true]);
    }
}
