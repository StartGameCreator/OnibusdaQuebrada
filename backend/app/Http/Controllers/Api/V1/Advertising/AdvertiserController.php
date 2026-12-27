<?php

namespace App\Http\Controllers\Api\V1\Advertising;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Advertising\Models\Advertiser;
use App\Domains\Advertising\Models\AdvertisingCampaign;
use App\Domains\Advertising\Models\AdvertisingCreative;
use App\Domains\Advertising\Models\AdvertisingPlan;
use App\Domains\Billing\Models\Invoice;
use App\Domains\Billing\Services\BillingService;
use App\Domains\Carangos\Support\CarCatalog;
use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Painel do anunciante (lojista): cadastro, campanhas, peças, pagamento, relatórios e renovação. */
class AdvertiserController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    private function me(Request $request): Advertiser
    {
        return Advertiser::where('user_id', $request->user()->id)->first()
            ?? abort(404, 'Complete o cadastro de anunciante.');
    }

    private function own(Request $request, AdvertisingCampaign $campaign): void
    {
        abort_unless($campaign->advertiser_id === $this->me($request)->id, 404);
    }

    /** GET /api/v1/advertiser/profile */
    public function profile(Request $request): JsonResponse
    {
        return response()->json(['data' => Advertiser::where('user_id', $request->user()->id)->first(), 'categories' => Advertiser::CATEGORIES,
            // Botão "Falar com a equipe comercial": a pessoa escreve primeiro e a conversa cai no WhatsApp CRM (ADR-086)
            'sales_whatsapp' => config('onibus.whatsapp_crm.public_number')]);
    }

    /** PUT /api/v1/advertiser/profile — cadastro/atualização (aprovação pelo comercial) */
    public function saveProfile(Request $request): JsonResponse
    {
        $request->merge(['document' => preg_replace('/\D/', '', (string) $request->input('document'))]);
        $data = $request->validate([
            'business_name' => ['required', 'string', 'max:160'],
            'document' => ['required', 'regex:/^(\d{11}|\d{14})$/', function (string $attr, mixed $v, \Closure $fail) {
                // Dígitos verificadores conferidos (mesma regra do navegador)
                if (! (strlen($v) === 11 ? CarCatalog::validCpf($v) : CarCatalog::validCnpj($v))) {
                    $fail(strlen($v) === 11 ? 'CPF inválido. Confira os números.' : 'CNPJ inválido. Confira os números.');
                }
            }],
            'category' => ['required', Rule::in(Advertiser::CATEGORIES)],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email'],
            'address' => ['nullable', 'string', 'max:255'],
            'municipality_id' => ['nullable', 'integer', 'exists:municipalities,id'],
        ], ['document.regex' => 'Informe um CPF (11 dígitos) ou CNPJ (14 dígitos).']);

        $adv = Advertiser::updateOrCreate(['user_id' => $request->user()->id], $data);
        if ($adv->wasRecentlyCreated) {
            $this->audit->log('advertiser.registered', $adv);
        }

        return response()->json(['data' => $adv], $adv->wasRecentlyCreated ? 201 : 200);
    }

    /** GET /api/v1/advertiser/plans — planos ativos (valores definidos no painel comercial) */
    public function plans(): JsonResponse
    {
        return response()->json(['data' => AdvertisingPlan::where('is_active', true)->orderBy('price_cents')->get()]);
    }

    /** GET /api/v1/advertiser/campaigns */
    public function campaigns(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->me($request)->campaigns()->with(['plan:id,name,tier', 'creatives'])->latest()->get()
            ->map(fn (AdvertisingCampaign $c) => $this->present($c))]);
    }

    /** POST /api/v1/advertiser/campaigns */
    public function storeCampaign(Request $request): JsonResponse
    {
        $adv = $this->me($request);
        $plan = AdvertisingPlan::where('is_active', true)->findOrFail($request->integer('advertising_plan_id'));
        $data = $request->validate([
            'advertising_plan_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:120'],
            'starts_on' => ['required', 'date', 'after_or_equal:today'],
            'municipality_ids' => ['nullable', 'array', 'max:'.$plan->max_regions],
            'municipality_ids.*' => ['integer', 'exists:municipalities,id'],
            'line_ids' => ['nullable', 'array', 'max:20'],
            'line_ids.*' => ['integer', 'exists:transit_lines,id'],
            'placements' => ['required', 'array', 'min:1'],
            'placements.*' => [Rule::in($plan->placements)],
        ]);

        $campaign = $adv->campaigns()->create([
            ...$data,
            'ends_on' => Carbon::parse($data['starts_on'])->addDays($plan->duration_days - 1)->toDateString(),
            'status' => 'draft',
        ]);

        return response()->json(['data' => $this->present($campaign->load('plan', 'creatives'))], 201);
    }

    /** POST /api/v1/advertiser/campaigns/{campaign}/creatives (multipart) */
    public function storeCreative(Request $request, AdvertisingCampaign $campaign): JsonResponse
    {
        $this->own($request, $campaign);
        abort_unless(in_array($campaign->status, ['draft', 'pending_payment', 'rejected'], true), 409, 'Peças só podem ser enviadas antes da aprovação.');
        $data = $request->validate([
            'format' => ['required', Rule::in(AdvertisingCreative::FORMATS)],
            'title' => ['required', 'string', 'max:80'],
            'body' => ['nullable', 'string', 'max:280'],
            'link_url' => ['nullable', 'url', 'starts_with:https://,http://', 'max:500'],
            'coupon_code' => ['nullable', 'required_if:format,coupon', 'alpha_dash', 'max:30'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=2400,max_height=2400'],
        ]);

        $path = $request->hasFile('image') ? $request->file('image')->store('ads', 'public') : null;
        $creative = $campaign->creatives()->create([...collect($data)->except('image')->all(), 'image_path' => $path, 'review_status' => 'pending']);
        if ($campaign->status === 'rejected') {
            $campaign->update(['status' => 'draft']);
        }

        return response()->json(['data' => [...$creative->toArray(), 'image_url' => $creative->imageUrl()]], 201);
    }

    /** DELETE /api/v1/advertiser/creatives/{creative} */
    public function destroyCreative(Request $request, AdvertisingCreative $creative): Response
    {
        $this->own($request, $creative->campaign);
        abort_unless($creative->review_status !== 'approved', 409, 'Peças aprovadas não podem ser removidas; pause a campanha.');
        if ($creative->image_path) {
            Storage::disk('public')->delete($creative->image_path);
        }
        $creative->delete();

        return response()->noContent();
    }

    /** POST /api/v1/advertiser/campaigns/{campaign}/checkout {method: pix|boleto|card} */
    public function checkout(Request $request, AdvertisingCampaign $campaign, BillingService $billing): JsonResponse
    {
        $this->own($request, $campaign);
        $method = $request->validate(['method' => ['required', Rule::in(['pix', 'boleto', 'card'])]])['method'];
        $payment = $billing->checkout($campaign, $method);

        return response()->json(['data' => $payment->only(['id', 'provider', 'method', 'status', 'amount_cents', 'pix_copy_paste', 'pix_qr_base64', 'boleto_url', 'boleto_barcode', 'checkout_url'])], 201);
    }

    /** PATCH /api/v1/advertiser/campaigns/{campaign}/pause {paused} */
    public function pause(Request $request, AdvertisingCampaign $campaign): JsonResponse
    {
        $this->own($request, $campaign);
        abort_unless(in_array($campaign->status, ['active', 'paused'], true), 409);
        $campaign->update(['status' => $request->boolean('paused') ? 'paused' : 'active']);

        return response()->json(['data' => $this->present($campaign)]);
    }

    /** POST /api/v1/advertiser/campaigns/{campaign}/renew — copia a campanha para o período seguinte */
    public function renew(Request $request, AdvertisingCampaign $campaign): JsonResponse
    {
        $this->own($request, $campaign);
        $plan = $campaign->plan;
        $start = $campaign->ends_on->copy()->addDay();
        if ($start->lt(now()->startOfDay())) {
            $start = now()->startOfDay();
        }

        $copy = DB::transaction(function () use ($campaign, $plan, $start) {
            $copy = $campaign->replicate(['status', 'review_note', 'reviewed_by']);
            $copy->fill([
                'name' => $campaign->name.' (renovação)', 'status' => 'draft', 'renewed_from_id' => $campaign->id,
                'starts_on' => $start->toDateString(), 'ends_on' => $start->copy()->addDays($plan->duration_days - 1)->toDateString(),
            ])->save();
            foreach ($campaign->creatives as $c) {
                $copy->creatives()->create([...$c->only(['format', 'title', 'body', 'image_path', 'link_url', 'coupon_code']), 'review_status' => 'pending']);
            }

            return $copy;
        });

        return response()->json(['data' => $this->present($copy->load('plan', 'creatives'))], 201);
    }

    /** GET /api/v1/advertiser/campaigns/{campaign}/report — impressões, cliques e CTR por dia */
    public function report(Request $request, AdvertisingCampaign $campaign): JsonResponse
    {
        $this->own($request, $campaign);
        $imp = DB::table('advertising_impressions')->where('advertising_campaign_id', $campaign->id)->selectRaw('day, SUM(total) as total')->groupBy('day')->pluck('total', 'day');
        $clk = DB::table('advertising_clicks')->where('advertising_campaign_id', $campaign->id)->selectRaw('day, SUM(total) as total')->groupBy('day')->pluck('total', 'day');
        $days = $imp->keys()->merge($clk->keys())->unique()->sort()->values();

        $rows = $days->map(fn ($d) => [
            'day' => $d, 'impressions' => (int) ($imp[$d] ?? 0), 'clicks' => (int) ($clk[$d] ?? 0),
            'ctr' => ($imp[$d] ?? 0) ? round(($clk[$d] ?? 0) / $imp[$d] * 100, 2) : 0.0,
        ]);
        $ti = (int) $imp->sum();
        $tc = (int) $clk->sum();

        return response()->json(['data' => $rows, 'totals' => ['impressions' => $ti, 'clicks' => $tc, 'ctr' => $ti ? round($tc / $ti * 100, 2) : 0.0]]);
    }

    /** GET /api/v1/advertiser/invoices — histórico financeiro */
    public function invoices(Request $request): JsonResponse
    {
        return response()->json(['data' => Invoice::where('advertiser_id', $this->me($request)->id)->with('payments:id,invoice_id,method,status,provider,confirmed_at')->latest()->get()]);
    }

    private function present(AdvertisingCampaign $c): array
    {
        return [
            ...$c->only(['id', 'name', 'status', 'municipality_ids', 'line_ids', 'placements', 'review_note', 'renewed_from_id']),
            'starts_on' => $c->starts_on->toDateString(),
            'ends_on' => $c->ends_on->toDateString(),
            'plan' => $c->plan?->only(['id', 'name', 'tier', 'price_cents', 'duration_days']),
            'creatives' => $c->creatives->map(fn ($cr) => [...$cr->only(['id', 'format', 'title', 'body', 'link_url', 'coupon_code', 'review_status']), 'image_url' => $cr->imageUrl()]),
        ];
    }
}
