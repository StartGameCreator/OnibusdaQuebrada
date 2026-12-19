<?php

namespace App\Http\Controllers\Api\V1\Marceneiro;

use App\Domains\Marcenaria\Models\DigitalProduct;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Marcenaria\Services\DigitalService;
use App\Domains\Marcenaria\Services\PlanService;
use App\Domains\Marcenaria\Services\WorkshopAccess;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** ADR-068: loja de projetos digitais (vitrine pública, compra, acesso do comprador, gestão da marcenaria) e plano da marcenaria. */
class MarceneiroDigitalController extends Controller
{
    public function __construct(private readonly DigitalService $digital, private readonly WorkshopAccess $access) {}

    // ------------------------------------------------------------------ público

    public function catalog(Request $r): JsonResponse
    {
        $q = trim((string) $r->query('q', ''));
        $list = DigitalProduct::where('status', 'published')->whereHas('workshop', fn ($w) => $w->where('status', 'active'))->with('workshop')
            ->when($q !== '', fn ($x) => $x->where(fn ($y) => $y->whereLikeText('title', '%'.addcslashes(mb_substr($q, 0, 80), '%_\\').'%')->orWhereLikeText('description', '%'.addcslashes(mb_substr($q, 0, 80), '%_\\').'%')))
            ->when($r->query('marcenaria'), fn ($x, $slug) => $x->whereHas('workshop', fn ($w) => $w->where('slug', $slug)))
            ->orderByDesc('sales_count')->orderByDesc('id')->paginate(24);

        return response()->json(['data' => collect($list->items())->map->toPublicArray(), 'meta' => ['total' => $list->total(), 'page' => $list->currentPage(), 'last_page' => $list->lastPage()]]);
    }

    public function show(string $slug): JsonResponse
    {
        $dp = DigitalProduct::where('slug', $slug)->where('status', 'published')->with('workshop')->firstOrFail();
        abort_unless($dp->workshop?->status === 'active', 404);
        $pkg = $dp->package ?? [];

        // prévia: só a geometria do 3D (sem plano, sem lista de corte, sem manual)
        return response()->json(['data' => $dp->toPublicArray() + ['preview' => isset($pkg['result']) ? ['overall' => $pkg['result']['overall'] ?? null, 'components' => array_map(
            fn ($c) => array_intersect_key($c, array_flip(['code', 'name', 'usage', 'length_mm', 'width_mm', 'thickness_mm', 'placements'])), $pkg['result']['components'] ?? [])] : null]]);
    }

    // ------------------------------------------------------------------ comprador

    public function buy(Request $r, string $slug): JsonResponse
    {
        $dp = DigitalProduct::where('slug', $slug)->firstOrFail();

        return response()->json(['data' => $this->digital->buy($dp, $r->user())->toApiArray(false)], 201);
    }

    public function mine(Request $r): JsonResponse
    {
        $list = Order::where('customer_user_id', $r->user()->id)->where('kind', 'digital')->with('digitalProduct.workshop')->orderByDesc('id')->limit(100)->get();

        return response()->json(['data' => $list->map(fn ($o) => $o->toApiArray(false) + ['available' => in_array($o->status, ['paid', 'completed'], true)])]);
    }

    public function content(Request $r, int $orderId): JsonResponse
    {
        return response()->json(['data' => $this->digital->content($r->user(), $orderId)]);
    }

    public function link(Request $r, int $orderId, string $fileId): JsonResponse
    {
        return response()->json(['data' => $this->digital->link($r->user(), $orderId, $fileId)]);
    }

    /** Download pelo link assinado (sem token: a assinatura com validade é a credencial). */
    public function download(Request $r, int $order, string $file): \Symfony\Component\HttpFoundation\Response
    {
        $f = $this->digital->resolveDownload($order, $file, (int) $r->query('u'));

        return \App\Domains\Marcenaria\Support\PrivateFiles::respond($f['disk'], $f['path'], $f['name'], null, false);
    }

    // ------------------------------------------------------------------ marcenaria

    private function product(Request $r, int $w, int $id): DigitalProduct
    {
        $m = $this->access->member($r->user(), $w, 'quotes.manage');

        return DigitalProduct::where('workshop_id', $m->workshop_id)->findOrFail($id);
    }

    private function panelArray(DigitalProduct $dp): array
    {
        return $dp->toPublicArray() + ['project_id' => $dp->project_id, 'files' => $this->digital->filesView($dp), 'package_version' => $dp->package['version'] ?? null,
            'sales' => Order::where('digital_product_id', $dp->id)->whereIn('status', ['paid', 'completed'])->count(),
            'revenue_cents' => (int) Order::where('digital_product_id', $dp->id)->whereIn('status', ['paid', 'completed'])->sum('total_cents')];
    }

    public function panelIndex(Request $r, int $workshop): JsonResponse
    {
        $m = $this->access->member($r->user(), $workshop, 'quotes.manage');

        return response()->json(['data' => DigitalProduct::where('workshop_id', $m->workshop_id)->with('workshop')->orderByDesc('id')->get()->map(fn ($d) => $this->panelArray($d))]);
    }

    public function panelStore(Request $r, int $workshop): JsonResponse
    {
        $m = $this->access->member($r->user(), $workshop, 'quotes.manage');
        $d = $r->validate(['project_id' => ['required', 'integer'], 'title' => ['required', 'string', 'min:3', 'max:120'], 'description' => ['nullable', 'string', 'max:4000'],
            'price_cents' => ['required', 'integer', 'min:100', 'max:100000000'], 'license' => ['required', 'in:pessoal,comercial'], 'license_terms' => ['nullable', 'string', 'max:2000'],
            'customizable' => ['nullable', 'boolean'], 'rights_confirmed' => ['accepted']]);
        $dp = $this->digital->save(Workshop::findOrFail($m->workshop_id), $r->user(), $d);

        return response()->json(['data' => $this->panelArray($dp->load('workshop'))], 201);
    }

    public function panelUpdate(Request $r, int $workshop, int $id): JsonResponse
    {
        $dp = $this->product($r, $workshop, $id);
        $d = $r->validate(['title' => ['sometimes', 'string', 'min:3', 'max:120'], 'description' => ['nullable', 'string', 'max:4000'], 'price_cents' => ['sometimes', 'integer', 'min:100', 'max:100000000'],
            'license' => ['sometimes', 'in:pessoal,comercial'], 'license_terms' => ['nullable', 'string', 'max:2000'], 'customizable' => ['nullable', 'boolean'], 'refresh_package' => ['nullable', 'boolean']]);

        return response()->json(['data' => $this->panelArray($this->digital->save($dp->workshop, $r->user(), $d, $dp)->load('workshop'))]);
    }

    public function panelFile(Request $r, int $workshop, int $id): JsonResponse
    {
        $dp = $this->product($r, $workshop, $id);
        $r->validate(['file' => ['required', 'file', 'max:51200']]);

        return response()->json(['data' => $this->digital->addFile($dp, $r->file('file'), $r->user())], 201);
    }

    public function panelFileDelete(Request $r, int $workshop, int $id, string $fileId): JsonResponse
    {
        return response()->json(['data' => $this->digital->removeFile($this->product($r, $workshop, $id), $fileId, $r->user())]);
    }

    public function panelCover(Request $r, int $workshop, int $id): JsonResponse
    {
        $dp = $this->product($r, $workshop, $id);
        $r->validate(['image' => ['required', 'image', 'mimes:jpeg,png,webp', 'max:8192']]);

        return response()->json(['data' => $this->panelArray($this->digital->setCover($dp, $r->file('image'))->load('workshop'))]);
    }

    public function panelPublish(Request $r, int $workshop, int $id): JsonResponse
    {
        $dp = $this->product($r, $workshop, $id);
        $d = $r->validate(['published' => ['required', 'boolean']]);

        return response()->json(['data' => $this->panelArray($this->digital->publish($dp->load('workshop'), (bool) $d['published'], $r->user()))]);
    }

    // ------------------------------------------------------------------ plano da marcenaria

    public function plan(Request $r, int $workshop, PlanService $plans): JsonResponse
    {
        $m = $this->access->member($r->user(), $workshop, 'workshop.edit');

        return response()->json(['data' => $plans->summary(Workshop::findOrFail($m->workshop_id))]);
    }

    public function requestPlan(Request $r, int $workshop, PlanService $plans): JsonResponse
    {
        $m = $this->access->member($r->user(), $workshop, 'workshop.edit');
        $d = $r->validate(['plan_slug' => ['nullable', 'string', 'max:40']]);
        $w = $plans->request(Workshop::findOrFail($m->workshop_id), $r->user(), $d['plan_slug'] ?? null);

        return response()->json(['data' => $plans->summary($w)]);
    }

    /** GET /painel/{w}/consumo — serviços de segundo nível usados no mês e carteira (ADR-070). */
    public function usage(Request $r, int $workshop, \App\Domains\Marcenaria\Services\ChargeService $c): JsonResponse
    {
        $m = $this->access->member($r->user(), $workshop, 'workshop.edit');

        return response()->json(['data' => $c->workshopSummary(Workshop::findOrFail($m->workshop_id))]);
    }

    /** GET /marceneiro/carteira — saldo do cliente (só é usado se a equipe ligar cobrança do cliente). */
    public function myWallet(Request $r, \App\Domains\Marcenaria\Services\ChargeService $c): JsonResponse
    {
        return response()->json(['data' => $c->walletView('user', $r->user()->id)]);
    }

    // ------------------------------------------------------------------ pagamento à plataforma pelo site (ADR-071)

    public function topUpWorkshop(Request $r, int $workshop, \App\Domains\Marcenaria\Payments\PlatformCheckout $pc): JsonResponse
    {
        $m = $this->access->member($r->user(), $workshop, 'workshop.edit');
        $d = $r->validate(['amount_cents' => ['required', 'integer', 'min:100', 'max:10000000']]);

        return response()->json(['data' => $pc->topUp('workshop', (int) $m->workshop_id, (int) $d['amount_cents'], $r->user(), "/painel/{$m->workshop_id}/plano")]);
    }

    public function payPlan(Request $r, int $workshop, \App\Domains\Marcenaria\Payments\PlatformCheckout $pc): JsonResponse
    {
        $m = $this->access->member($r->user(), $workshop, 'workshop.edit');
        $d = $r->validate(['plan_slug' => ['required', 'string', 'max:40']]);
        $plan = \App\Domains\Marcenaria\Models\Plan::where('slug', $d['plan_slug'])->firstOrFail();

        return response()->json(['data' => $pc->buyPlan(Workshop::findOrFail($m->workshop_id), $plan, $r->user(), "/painel/{$m->workshop_id}/plano")]);
    }

    public function topUpMine(Request $r, \App\Domains\Marcenaria\Payments\PlatformCheckout $pc): JsonResponse
    {
        $d = $r->validate(['amount_cents' => ['required', 'integer', 'min:100', 'max:10000000']]);

        return response()->json(['data' => $pc->topUp('user', $r->user()->id, (int) $d['amount_cents'], $r->user(), '/minhas-compras')]);
    }
}
