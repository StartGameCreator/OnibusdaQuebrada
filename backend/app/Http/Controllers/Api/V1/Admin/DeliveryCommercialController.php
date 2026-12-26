<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Botecos\Services\BtMedia;
use App\Domains\Delivery\Models\Banner;
use App\Domains\Delivery\Models\Category;
use App\Domains\Delivery\Models\CommissionRule;
use App\Domains\Delivery\Models\Coupon;
use App\Domains\Delivery\Models\LedgerEntry;
use App\Domains\Delivery\Models\Payment;
use App\Domains\Delivery\Models\PaymentAccount;
use App\Domains\Delivery\Models\PaymentEvent;
use App\Domains\Delivery\Models\Plan;
use App\Domains\Delivery\Models\Store;
use App\Domains\Delivery\Payments\DlMercadoPago;
use App\Domains\Delivery\Services\CommercialService;
use App\Domains\Delivery\Services\DlNotifier;
use App\Domains\Delivery\Services\DlView;
use App\Domains\Delivery\Services\PaymentService;
use App\Domains\Delivery\Services\PromoService;
use App\Domains\Delivery\Services\ReportService;
use App\Domains\Delivery\Support\DlCatalog;
use App\Domains\Delivery\Support\DlSettings;
use App\Http\Controllers\Api\V1\Delivery\DeliveryPanelController;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Parte comercial e técnica do Delivery Food (ADR-107): pagamentos, comissão, planos, acerto, cupons, banners, configurações e relatórios. */
class DeliveryCommercialController extends Controller
{
    public function __construct(private readonly AuditLogger $audit, private readonly CommercialService $commercial) {}

    private function guard(Request $r, string $perm): void
    {
        DeliveryAdminController::guard($r, $perm);
    }

    // ------------------------------------------------------------------ pagamentos

    public function payments(Request $r): JsonResponse
    {
        $this->guard($r, 'payments');
        $f = $r->validate(['status' => ['nullable', Rule::in(array_keys(DlCatalog::PAYMENT_STATUS))], 'store_id' => ['nullable', 'integer'], 'problema' => ['nullable', 'boolean']]);
        $q = Payment::with(['order:id,code', 'store:id,name'])->when($f['status'] ?? null, fn ($x, $s) => $x->where('status', $s))->when($f['store_id'] ?? null, fn ($x, $s) => $x->where('store_id', $s))->when(! empty($f['problema']), fn ($x) => $x->where(fn ($w) => $w->whereNotNull('last_error')->orWhereIn('status', ['refunding', 'chargeback'])));

        return DeliveryAdminController::page($q->orderByDesc('id')->paginate(30), fn (Payment $p) => DlView::payment($p) + ['store' => $p->store?->only('id', 'name')]);
    }

    /** POST — pergunta de novo ao Mercado Pago (aviso perdido ou devolução parada). */
    public function recheck(Request $r, int $id, PaymentService $payments): JsonResponse
    {
        $this->guard($r, 'payments');
        $p = Payment::findOrFail($id);
        $p->status === 'refunding' ? $payments->refund($p->order, $p->refund_reason ?? 'nova tentativa') : $payments->check($p);
        $this->audit->log('delivery.payment_rechecked', $p, [], $r->user()->id);

        return response()->json(['data' => DlView::payment($p->refresh()->load('order:id,code'))]);
    }

    /** Situação das integrações, sem nenhuma chave. */
    public function integrations(Request $r, DlMercadoPago $mp, DlNotifier $notifier): JsonResponse
    {
        $this->guard($r, 'payments');
        $ch = $notifier->channels();
        $since = now()->subDays(7);

        return response()->json(['data' => ['items' => [
            ['key' => 'login', 'name' => 'Login com Google', 'on' => (bool) config('services.google.client_id'), 'help' => 'Cliente OAuth em Chaves do Google.'],
            ['key' => 'mp', 'name' => 'Mercado Pago: ligação das lojas', 'on' => $mp->configured(), 'help' => 'Aplicação de marketplace com MERCADOPAGO_CLIENT_ID, MERCADOPAGO_CLIENT_SECRET e DELIVERY_MP_REDIRECT_URI.'],
            ['key' => 'checkout', 'name' => 'Pagamento pelo site', 'on' => $mp->checkoutEnabled(), 'help' => 'DELIVERY_CHECKOUT_ENABLED só depois do teste com contas de teste. Precisa também do MERCADOPAGO_WEBHOOK_SECRET.'],
            ['key' => 'split', 'name' => 'Comissão separada no pagamento', 'on' => DlSettings::commissionMode() === 'split', 'help' => 'O Mercado Pago exige conta elegível para split. Sem isso, a comissão fica no acerto da loja.'],
            ['key' => 'email', 'name' => 'E-mail dos avisos', 'on' => $ch['email'], 'help' => 'Servidor de e-mail nas variáveis MAIL_ do servidor.'],
            ['key' => 'push', 'name' => 'Avisos no aparelho', 'on' => $ch['push'], 'help' => 'Chaves WEBPUSH_VAPID no servidor.'],
            ['key' => 'whatsapp', 'name' => 'WhatsApp automático', 'on' => $ch['whatsapp'], 'help' => 'Precisa de provedor oficial com modelos aprovados. O botão de conversa funciona sem isso.'],
            ['key' => 'uber', 'name' => 'Uber Direct e outros operadores', 'on' => false, 'help' => 'Sem contrato nem credencial. A loja pode registrar o serviço que chamou e o link de rastreio.'],
        ], 'accounts' => PaymentAccount::selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status'), 'events_7d' => PaymentEvent::where('created_at', '>=', $since)->selectRaw('source, result, COUNT(*) AS n')->groupBy('source', 'result')->orderBy('source')->get(),
            'notices_7d' => DB::table('dl_notices')->where('created_at', '>=', $since)->selectRaw('channel, status, COUNT(*) AS n')->groupBy('channel', 'status')->orderBy('channel')->get()]]);
    }

    // ------------------------------------------------------------------ comissão, planos e acerto

    public function commercial(Request $r): JsonResponse
    {
        $this->guard($r, 'commercial');
        $names = fn (string $scope, ?int $id) => match ($scope) {
            'store' => Store::withTrashed()->whereKey($id)->value('name'), 'plan' => Plan::whereKey($id)->value('name'), 'category' => Category::whereKey($id)->value('name'), default => null
        };

        return response()->json(['data' => ['mode' => DlSettings::commissionMode(), 'modes' => DlSettings::COMMISSION_MODES, 'rules' => CommissionRule::orderByDesc('id')->get()->map(fn ($x) => $x->toArray() + ['target' => $names($x->scope, $x->scope_id)]), 'plans' => Plan::orderBy('position')->orderBy('id')->get(),
            'balances' => LedgerEntry::where('status', 'open')->selectRaw('store_id, SUM(amount_cents) AS cents, COUNT(*) AS n')->groupBy('store_id')->with('store:id,name')->get()->map(fn ($x) => ['store_id' => $x->store_id, 'store' => $x->store?->name ?? 'Loja apagada', 'cents' => (int) $x->cents, 'entries' => (int) $x->n])->sortByDesc('cents')->values()]]);
    }

    public function saveRule(Request $r, ?int $id = null): JsonResponse
    {
        $this->guard($r, 'commercial');
        $this->commercial->saveRule($r->validate(['scope' => ['required', 'in:global,category,plan,store'], 'scope_id' => ['nullable', 'integer'], 'name' => ['required', 'string', 'max:100'], 'percent_bp' => ['nullable', 'integer', 'between:0,10000'], 'fixed_cents' => ['nullable', 'integer', 'between:0,1000000'], 'promo' => ['nullable', 'boolean'], 'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'], 'active' => ['nullable', 'boolean']]), $id, $r->user()->id);

        return $this->commercial($r)->setStatusCode($id ? 200 : 201);
    }

    /** Regra nunca é apagada: pedidos antigos citam o número dela. Desligar tira de uso. */
    public function savePlan(Request $r, ?int $id = null): JsonResponse
    {
        $this->guard($r, 'commercial');
        $d = $r->validate(['name' => ['required', 'string', 'max:80'], 'description' => ['nullable', 'string', 'max:600'], 'monthly_cents' => ['required', 'integer', 'between:0,10000000'], 'active' => ['nullable', 'boolean']]);
        $p = Plan::updateOrCreate(['id' => $id ? Plan::findOrFail($id)->id : null], ['name' => DlCatalog::clean($d['name'], 80), 'description' => DlCatalog::clean($d['description'] ?? null, 600), 'monthly_cents' => $d['monthly_cents'], 'active' => $d['active'] ?? true]);
        $this->audit->log('delivery.plan_saved', $p, $p->only(['name', 'monthly_cents', 'active']), $r->user()->id);

        return $this->commercial($r)->setStatusCode($id ? 200 : 201);
    }

    public function ledger(Request $r, int $store): JsonResponse
    {
        $this->guard($r, 'commercial');

        return response()->json(['data' => CommercialService::balance(Store::withTrashed()->findOrFail($store)->id, 300)]);
    }

    /** POST /admin/delivery/lojas/{id}/acerto — {what: plan|entry|settle} */
    public function ledgerAct(Request $r, int $store): JsonResponse
    {
        $this->guard($r, 'commercial');
        $s = Store::withTrashed()->findOrFail($store);
        $d = $r->validate(['what' => ['required', 'in:plan,entry,settle'], 'plan_id' => ['required_if:what,plan', 'nullable', 'integer'], 'months' => ['required_if:what,plan', 'nullable', 'integer', 'between:1,24'], 'cents' => ['required_if:what,entry', 'nullable', 'integer', 'between:-10000000,10000000'], 'note' => ['required_if:what,entry', 'nullable', 'string', 'max:200']]);
        match ($d['what']) {
            'plan' => $this->commercial->subscribe($s, Plan::where('active', true)->findOrFail($d['plan_id']), (int) $d['months'], $d['note'] ?? null, $r->user()->id),
            'entry' => $this->commercial->addEntry($s, (int) $d['cents'], $d['note'], $r->user()->id),
            'settle' => $this->commercial->settle($s, $r->user()->id),
        };

        return $this->ledger($r, $store);
    }

    // ------------------------------------------------------------------ cupons da plataforma e banners

    public function coupons(Request $r): JsonResponse
    {
        $this->guard($r, 'marketing');

        return DeliveryAdminController::page(Coupon::with(['store:id,name,slug', 'category:id,name'])->when($r->boolean('todos'), fn ($q) => $q, fn ($q) => $q->whereNull('store_id'))->orderByDesc('id')->paginate(30), fn (Coupon $c) => DlView::manageCoupon($c));
    }

    public function saveCoupon(Request $r, PromoService $promos, ?int $id = null): JsonResponse
    {
        $this->guard($r, 'marketing');
        $d = $r->validate(DeliveryPanelController::couponRules() + ['category_id' => ['nullable', 'integer', 'exists:dl_categories,id'], 'user_email' => ['nullable', 'email', 'max:190'], 'platform_share_bp' => ['nullable', 'integer', 'between:0,10000']]);
        $promos->saveCoupon(null, $d, $id, $r->user()->id, true);

        return $this->coupons($r)->setStatusCode($id ? 200 : 201);
    }

    /** Desligar cupom de loja também é possível daqui (abuso); editar, só a loja. */
    public function deleteCoupon(Request $r, int $id, PromoService $promos): JsonResponse
    {
        $this->guard($r, 'marketing');
        $c = Coupon::findOrFail($id);
        if ($c->store_id) {
            $c->update(['active' => false]);
            $this->audit->log('delivery.coupon_disabled_by_staff', $c, ['code' => $c->code], $r->user()->id);
        } else {
            $promos->deleteCoupon(null, $id, $r->user()->id);
        }

        return $this->coupons($r);
    }

    public function banners(Request $r): JsonResponse
    {
        $this->guard($r, 'marketing');

        return response()->json(['data' => Banner::with(['store:id,name', 'municipality:id,name,uf'])->orderBy('position')->orderBy('id')->get()->map(fn ($b) => $b->only('id', 'title', 'text', 'link', 'sponsored', 'active', 'position', 'store_id', 'municipality_id') + ['image' => DlView::img($b->image_path), 'store' => $b->store?->name, 'city' => $b->municipality?->name, 'starts_at' => DlView::iso($b->starts_at), 'ends_at' => DlView::iso($b->ends_at)])]);
    }

    public function saveBanner(Request $r, BtMedia $media, ?int $id = null): JsonResponse
    {
        $this->guard($r, 'marketing');
        $d = $r->validate(['title' => ['required', 'string', 'max:80'], 'text' => ['nullable', 'string', 'max:140'], 'link' => ['nullable', 'string', 'max:200', 'regex:#^/(?!/)#'], 'store_id' => ['nullable', 'integer', 'exists:dl_stores,id'], 'municipality_id' => ['nullable', 'integer', 'exists:municipalities,id'], 'sponsored' => ['nullable', 'boolean'], 'active' => ['nullable', 'boolean'],
            'position' => ['nullable', 'integer', 'between:0,999'], 'starts_at' => ['nullable', 'date'], 'ends_at' => ['nullable', 'date'], 'photo' => ['nullable', 'file', 'image', 'max:12288']], ['link.regex' => 'Use um caminho do próprio site, começando com /.']);
        $b = $id ? Banner::findOrFail($id) : new Banner;
        $b->fill(['title' => DlCatalog::clean($d['title'], 80), 'text' => DlCatalog::clean($d['text'] ?? null, 140), 'sponsored' => (bool) ($d['sponsored'] ?? false), 'active' => (bool) ($d['active'] ?? true), 'position' => $d['position'] ?? $b->position ?? 0] + array_intersect_key($d, array_flip(['link', 'store_id', 'municipality_id', 'starts_at', 'ends_at'])));
        if ($r->hasFile('photo')) {
            $path = $media->single($r->file('photo'), 'delivery/banners', 1280, 480);
            BtMedia::delete($b->image_path);
            $b->image_path = $path;
        }
        $b->save();
        $this->audit->log('delivery.banner_saved', $b, $b->only(['title', 'sponsored', 'active']), $r->user()->id);

        return $this->banners($r)->setStatusCode($id ? 200 : 201);
    }

    public function deleteBanner(Request $r, int $id): JsonResponse
    {
        $this->guard($r, 'marketing');
        $b = Banner::findOrFail($id);
        BtMedia::delete($b->image_path);
        $b->delete();
        $this->audit->log('delivery.banner_deleted', $b, ['title' => $b->title], $r->user()->id);

        return $this->banners($r);
    }

    // ------------------------------------------------------------------ configurações e relatórios

    public function settings(Request $r): JsonResponse
    {
        $this->guard($r, 'settings');

        return response()->json(['data' => ['values' => DlSettings::values(), 'numbers' => array_map(fn ($n) => ['label' => $n[0], 'default' => $n[1], 'min' => $n[2], 'max' => $n[3], 'unit' => $n[4]], DlSettings::NUMBERS), 'modes' => DlSettings::COMMISSION_MODES]]);
    }

    public function saveSettings(Request $r): JsonResponse
    {
        $this->guard($r, 'settings');
        $rules = ['commission_mode' => ['sometimes', Rule::in(array_keys(DlSettings::COMMISSION_MODES))]];
        foreach (DlSettings::NUMBERS as $k => [, , $min, $max]) {
            $rules[$k] = ['sometimes', 'integer', "between:{$min},{$max}"];
        }
        $d = $r->validate($rules);
        $before = DlSettings::values();
        foreach ($d as $k => $v) {
            DlSettings::set($k, $v);
        }
        $this->audit->log('delivery.settings_saved', null, ['from' => array_intersect_key($before, $d), 'to' => $d], $r->user()->id);

        return $this->settings($r);
    }

    public function report(Request $r, ReportService $reports): JsonResponse
    {
        $this->guard($r, 'reports');
        $f = $r->validate(['period' => ['nullable', Rule::in(array_keys(ReportService::PERIODS))], 'store_id' => ['nullable', 'integer']]);

        return response()->json(['data' => $reports->summary(! empty($f['store_id']) ? Store::withTrashed()->findOrFail($f['store_id']) : null, $f['period'] ?? 'month')]);
    }

    public function export(Request $r, string $what, ReportService $reports): Response
    {
        $this->guard($r, 'reports');
        $period = $r->validate(['period' => ['nullable', Rule::in(array_keys(ReportService::PERIODS))]])['period'] ?? 'month';
        $this->audit->log('delivery.report_exported', null, ['what' => $what, 'period' => $period], $r->user()->id);

        return response($reports->csv(null, $what, $period), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => "attachment; filename=\"delivery-{$what}.csv\"", 'Cache-Control' => 'no-store']);
    }
}
