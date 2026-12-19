<?php

namespace App\Http\Controllers\Api\V1\Advertising;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Advertising\Models\Advertiser;
use App\Domains\Advertising\Models\AdvertisingCampaign;
use App\Domains\Advertising\Models\AdvertisingPlacement;
use App\Domains\Advertising\Models\AdvertisingPlan;
use App\Domains\Billing\Models\Invoice;
use App\Domains\Billing\Models\Payment;
use App\Domains\Billing\Services\BillingService;
use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Identity\Models\Role;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Painel comercial: planos, espaços (incl. AdSense), anunciantes, revisão de campanhas e receita. */
class CommercialAdminController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    private function guard(Request $request): void
    {
        abort_unless($request->user()->hasPermission('commercial.manage'), 403);
    }

    /** GET /api/v1/admin/commercial/summary */
    public function summary(Request $request): JsonResponse
    {
        $this->guard($request);
        $month = now()->startOfMonth();

        return response()->json(['data' => [
            'revenue_month_cents' => (int) Invoice::where('status', 'paid')->where('paid_at', '>=', $month)->sum('amount_cents'),
            'revenue_total_cents' => (int) Invoice::where('status', 'paid')->sum('amount_cents'),
            'open_invoices' => Invoice::where('status', 'open')->count(),
            'advertisers_active' => Advertiser::where('status', 'approved')->count(),
            'advertisers_pending' => Advertiser::where('status', 'pending')->count(),
            'campaigns_active' => AdvertisingCampaign::where('status', 'active')->count(),
            'campaigns_pending_review' => AdvertisingCampaign::where('status', 'pending_review')->count(),
            'impressions_30d' => (int) DB::table('advertising_impressions')->where('day', '>=', now()->subDays(30)->toDateString())->sum('total'),
            'clicks_30d' => (int) DB::table('advertising_clicks')->where('day', '>=', now()->subDays(30)->toDateString())->sum('total'),
        ]]);
    }

    /** GET /api/v1/admin/commercial/plans */
    public function plans(Request $request): JsonResponse
    {
        $this->guard($request);

        return response()->json(['data' => AdvertisingPlan::orderBy('price_cents')->get(), 'tiers' => AdvertisingPlan::TIERS, 'placements' => AdvertisingPlacement::orderBy('id')->get()]);
    }

    /** POST /api/v1/admin/commercial/plans | PUT .../plans/{plan} */
    public function savePlan(Request $request, ?int $planId = null): JsonResponse
    {
        $this->guard($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'tier' => ['required', Rule::in(AdvertisingPlan::TIERS)],
            'price_cents' => ['required', 'integer', 'min:100'],
            'duration_days' => ['required', 'integer', 'between:1,366'],
            'max_regions' => ['required', 'integer', 'between:1,50'],
            'priority' => ['required', 'integer', 'between:1,10'],
            'placements' => ['required', 'array', 'min:1'],
            'placements.*' => ['exists:advertising_placements,key'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $plan = $planId ? tap(AdvertisingPlan::findOrFail($planId))->update($data) : AdvertisingPlan::create($data);
        $this->audit->log('commercial.plan.saved', $plan);

        return response()->json(['data' => $plan], $planId ? 200 : 201);
    }

    /** PUT /api/v1/admin/commercial/placements/{key} — ativar/desativar espaço, AdSense e frequência */
    public function savePlacement(Request $request, string $key): JsonResponse
    {
        $this->guard($request);
        $placement = AdvertisingPlacement::where('key', $key)->firstOrFail();
        $placement->update($request->validate([
            'is_enabled' => ['sometimes', 'boolean'],
            'programmatic_enabled' => ['sometimes', 'boolean'],
            'adsense_slot_id' => ['nullable', 'regex:/^\d{6,20}$/'],
            'frequency_cap_per_hour' => ['sometimes', 'integer', 'between:1,60'],
        ]));

        return response()->json(['data' => $placement]);
    }

    /** GET /api/v1/admin/commercial/advertisers?status= */
    public function advertisers(Request $request): JsonResponse
    {
        $this->guard($request);

        return response()->json(['data' => Advertiser::with('user:id,name,email')
            ->when($request->filled('status'), fn ($q) => $q->where('status', (string) $request->input('status')))
            ->latest()->limit(200)->get()]);
    }

    /** PATCH /api/v1/admin/commercial/advertisers/{advertiser} {status} — aprova e concede o papel de anunciante */
    public function reviewAdvertiser(Request $request, Advertiser $advertiser): JsonResponse
    {
        $this->guard($request);
        $status = $request->validate(['status' => ['required', Rule::in(['approved', 'rejected', 'suspended'])]])['status'];
        $advertiser->update(['status' => $status]);

        $role = Role::where('slug', RoleSlug::Advertiser->value)->value('id');
        $status === 'approved' ? $advertiser->user->roles()->syncWithoutDetaching([$role]) : $advertiser->user->roles()->detach($role);
        if ($status === 'suspended') {
            $advertiser->campaigns()->where('status', 'active')->update(['status' => 'paused']);
        }
        $this->audit->log('commercial.advertiser.'.$status, $advertiser);

        return response()->json(['data' => $advertiser]);
    }

    /** GET /api/v1/admin/commercial/campaigns?status=pending_review */
    public function campaigns(Request $request): JsonResponse
    {
        $this->guard($request);

        return response()->json(['data' => AdvertisingCampaign::with(['advertiser:id,business_name', 'plan:id,name', 'creatives'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', (string) $request->input('status')))
            ->latest()->limit(200)->get()
            ->map(fn ($c) => [...$c->toArray(), 'creatives' => $c->creatives->map(fn ($cr) => [...$cr->toArray(), 'image_url' => $cr->imageUrl()])])]);
    }

    /** PATCH /api/v1/admin/commercial/campaigns/{campaign} {decision: approve|reject, note?} */
    public function reviewCampaign(Request $request, AdvertisingCampaign $campaign): JsonResponse
    {
        $this->guard($request);
        abort_unless($campaign->status === 'pending_review', 409, 'A campanha não está aguardando revisão.');
        $data = $request->validate(['decision' => ['required', Rule::in(['approve', 'reject'])], 'note' => ['nullable', 'string', 'max:500']]);

        DB::transaction(function () use ($campaign, $data, $request) {
            $approve = $data['decision'] === 'approve';
            $campaign->creatives()->where('review_status', 'pending')->update(['review_status' => $approve ? 'approved' : 'rejected']);
            $campaign->update([
                'status' => $approve ? ($campaign->starts_on->isFuture() ? 'scheduled' : 'active') : 'rejected',
                'review_note' => $data['note'] ?? null,
                'reviewed_by' => $request->user()->id,
            ]);
        });
        $this->audit->log('commercial.campaign.'.$data['decision'], $campaign);

        return response()->json(['data' => $campaign->fresh()]);
    }

    /** POST /api/v1/admin/commercial/payments/{payment}/simulate — SOMENTE sandbox fora de produção */
    public function simulatePayment(Request $request, Payment $payment, BillingService $billing): JsonResponse
    {
        $this->guard($request);
        abort_if(app()->isProduction() || $payment->provider !== 'sandbox', 403, 'Simulação disponível apenas no ambiente de testes.');
        $billing->applyStatus($payment, 'confirmed');

        return response()->json(['data' => $payment->fresh()]);
    }

    /** GET /api/v1/admin/commercial/invoices */
    public function invoices(Request $request): JsonResponse
    {
        $this->guard($request);

        return response()->json(['data' => Invoice::with(['advertiser:id,business_name', 'payments:id,invoice_id,provider,method,status,confirmed_at'])->latest()->limit(200)->get()]);
    }
}
