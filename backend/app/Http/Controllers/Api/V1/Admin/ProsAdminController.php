<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Pros\Models\ProCategory;
use App\Domains\Pros\Models\ProCredential;
use App\Domains\Pros\Models\ProCreditEntry;
use App\Domains\Pros\Models\ProCreditPackage;
use App\Domains\Pros\Models\ProLicense;
use App\Domains\Pros\Models\ProMessage;
use App\Domains\Pros\Models\ProOrder;
use App\Domains\Pros\Models\ProPlan;
use App\Domains\Pros\Models\ProProfile;
use App\Domains\Pros\Models\ProQuote;
use App\Domains\Pros\Models\ProReport;
use App\Domains\Pros\Models\ProRequest;
use App\Domains\Pros\Models\ProReview;
use App\Domains\Pros\Models\ProSetting;
use App\Domains\Pros\Models\ProSponsorship;
use App\Domains\Pros\Models\ProSubscription;
use App\Domains\Pros\Models\ProVerificationFile;
use App\Domains\Pros\Services\ProAvailabilityService;
use App\Domains\Pros\Services\ProBillingService;
use App\Domains\Pros\Services\ProOnlineMapService;
use App\Domains\Pros\Services\ProProfileService;
use App\Domains\Pros\Services\ProRequestService;
use App\Domains\Pros\Services\ProReviewService;
use App\Domains\Pros\Support\ProCatalog;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Painel do Profissionais da Quebrada.
 * Moderação e verificação: Moderador e Superadmin. Cobrança, planos, créditos e destaque: Gerente comercial e Superadmin.
 */
class ProsAdminController extends Controller
{
    public function __construct(private readonly AuditLogger $audit, private readonly ProBillingService $billing) {}

    private function mod(Request $r): void
    {
        abort_unless($r->user()->hasRole(RoleSlug::Moderator, RoleSlug::SuperAdmin), 403);
    }

    private function money(Request $r): void
    {
        abort_unless($r->user()->hasRole(RoleSlug::CommercialManager, RoleSlug::SuperAdmin), 403);
    }

    /** GET /admin/profissionais/overview */
    public function overview(Request $r): JsonResponse
    {
        abort_unless($r->user()->hasRole(RoleSlug::Moderator, RoleSlug::CommercialManager, RoleSlug::SuperAdmin), 403);
        $since = now()->subDays(30);

        return response()->json(['data' => [
            'pros' => ProProfile::count(), 'active' => ProProfile::where('status', 'active')->count(), 'verified' => ProProfile::where('document_status', 'verified')->count(),
            'pending_documents' => ProProfile::where('document_status', 'pending')->count(), 'pending_licenses' => ProLicense::where('status', 'pending')->count(),
            'open_reports' => ProReport::where('status', 'open')->count(),
            'requests_30d' => ProRequest::where('created_at', '>=', $since)->count(), 'quotes_30d' => ProQuote::where('created_at', '>=', $since)->count(),
            'orders_30d' => ProOrder::where('created_at', '>=', $since)->count(), 'done_30d' => ProOrder::where('status', 'done')->where('client_done_at', '>=', $since)->count(),
            'requests_without_quote' => ProRequest::where('created_at', '>=', $since)->where('quotes_count', 0)->whereIn('status', ['expired', 'open'])->count(),
            'top_categories' => ProRequest::where('created_at', '>=', $since)->selectRaw('pro_category_id, count(*) as n')->groupBy('pro_category_id')->orderByDesc('n')->limit(10)->get()
                ->map(fn ($x) => ['category' => ProCategory::find($x->pro_category_id)?->name, 'requests' => (int) $x->n]),
            'billing_enabled' => $this->billing->enabled(), 'active_subscriptions' => ProSubscription::where('status', 'active')->count(),
            'running_sponsorships' => ProSponsorship::running()->count(),
        ]]);
    }

    // ── Denúncias e moderação ────────────────────────────────────────────

    public function reports(Request $r): JsonResponse
    {
        $this->mod($r);
        $rows = ProReport::where('status', $r->query('status', 'open'))->latest('id')->limit(100)->get();

        return response()->json(['data' => $rows->map(fn ($x) => [...$x->only(['id', 'target_type', 'target_id', 'reason', 'details', 'snapshot', 'status', 'resolution']),
            'reason_label' => ProCatalog::REPORT_REASONS[$x->reason] ?? $x->reason, 'created_at' => $x->created_at?->toIso8601String()])->values()]);
    }

    /** POST /admin/profissionais/reports/{id}/resolve {action: dismiss|hide|suspend, note} */
    public function resolve(Request $r, int $id, ProRequestService $requests, ProReviewService $reviews): JsonResponse
    {
        $this->mod($r);
        $d = $r->validate(['action' => ['required', Rule::in(['dismiss', 'hide', 'suspend'])], 'note' => ['nullable', 'string', 'max:200']]);
        $rep = ProReport::findOrFail($id);
        if ($d['action'] !== 'dismiss') {
            match ($rep->target_type) {
                'profile' => $this->setStatus(ProProfile::find($rep->target_id), 'suspended', $d['note'] ?? 'Denúncia procedente'),
                'request' => ($q = ProRequest::find($rep->target_id)) ? tap($q)->update(['status' => 'removed', 'closed_at' => now()]) && $requests->refundUnviewed($q, true) : null,
                'quote' => ($q = ProQuote::find($rep->target_id)) ? $q->update(['status' => 'withdrawn']) : null,
                'review' => ($v = ProReview::with('order.profile')->find($rep->target_id)) ? tap($v)->update(['status' => 'hidden', 'hidden_reason' => $d['note'] ?? 'Denúncia procedente']) && $reviews->recompute($v->order->profile) : null,
                'message' => ($m = ProMessage::find($rep->target_id)) ? $m->update(['body' => '[mensagem removida pela moderação]', 'kind' => 'system']) : null,
                default => null,
            };
            if ($d['action'] === 'suspend' && ($uid = $rep->snapshot['user_id'] ?? null) && ($p = ProProfile::where('user_id', $uid)->first())) {
                $this->setStatus($p, 'suspended', $d['note'] ?? 'Denúncia procedente');
            }
        }
        $rep->update(['status' => 'resolved', 'resolved_by' => $r->user()->id, 'resolution' => $d['action'].($d['note'] ?? '' ? ': '.$d['note'] : '')]);
        $this->audit->log('pros.report_resolved', $rep, $d, $r->user()->id);

        return response()->json(['data' => ['ok' => true]]);
    }

    private function setStatus(?ProProfile $p, string $status, ?string $reason): void
    {
        $p?->update(['status' => $status, 'suspended_reason' => $status === 'suspended' ? $reason : null]);
        if ($p && $status === 'suspended' && $p->is_available) {
            app(ProAvailabilityService::class)->stop($p, 'suspended');
        }
        Cache::forget('pros:catalog');
    }

    /** GET /admin/profissionais/profiles?q=&status= */
    public function profiles(Request $r): JsonResponse
    {
        abort_unless($r->user()->hasRole(RoleSlug::Moderator, RoleSlug::CommercialManager, RoleSlug::SuperAdmin), 403);
        $q = trim((string) $r->query('q', ''));
        $rows = ProProfile::with(['mainCategory', 'municipality:id,name,uf', 'plan', 'licenses', 'user:id,email'])
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->whereLikeText('name', '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%')->orWhereLikeText('slug', '%'.Str::slug($q).'%')))
            ->when($r->query('status'), fn ($w, $s) => $w->where('status', $s))->latest('id')->limit(100)->get();

        return response()->json(['data' => $rows->map(fn ($p) => [...$p->card(), 'status' => $p->status, 'document_status' => $p->document_status, 'credits' => $p->credits,
            'plan' => $p->currentPlan()?->name, 'plan_expires_at' => $p->plan_expires_at?->toIso8601String(), 'user_id' => $p->user_id, 'email' => $p->user?->email,
            'suspended_reason' => $p->suspended_reason])->values()]);
    }

    /** POST /admin/profissionais/profiles/{id}/status {status: active|suspended, reason} */
    public function profileStatus(Request $r, int $id): JsonResponse
    {
        $this->mod($r);
        $d = $r->validate(['status' => ['required', Rule::in(['active', 'suspended'])], 'reason' => ['nullable', 'string', 'max:200']]);
        $p = ProProfile::findOrFail($id);
        $this->setStatus($p, $d['status'], $d['reason'] ?? null);
        $this->audit->log('pros.profile_'.$d['status'], $p, $d, $r->user()->id);

        return response()->json(['data' => ['status' => $p->status]]);
    }

    /** POST /admin/profissionais/reviews/{id}/visibility {hidden, reason} */
    public function reviewVisibility(Request $r, int $id, ProReviewService $reviews): JsonResponse
    {
        $this->mod($r);
        $d = $r->validate(['hidden' => ['required', 'boolean'], 'reason' => ['nullable', 'string', 'max:200']]);
        $v = ProReview::with('order.profile')->findOrFail($id);
        $v->update(['status' => $d['hidden'] ? 'hidden' : 'visible', 'hidden_reason' => $d['hidden'] ? ($d['reason'] ?? null) : null]);
        $reviews->recompute($v->order->profile);
        $this->audit->log('pros.review_'.($d['hidden'] ? 'hidden' : 'restored'), $v, $d, $r->user()->id);

        return response()->json(['data' => ['status' => $v->status]]);
    }

    // ── Verificação (documento e registro profissional) ──────────────────

    /** GET /admin/profissionais/verifications */
    public function verifications(Request $r): JsonResponse
    {
        $this->mod($r);
        $docs = ProProfile::with('user:id,name')->where('document_status', 'pending')->oldest('updated_at')->limit(100)->get()->map(fn ($p) => [
            'kind' => 'document', 'profile_id' => $p->id, 'name' => $p->name, 'slug' => $p->slug, 'account_name' => $p->user?->name, 'type' => $p->document_type, 'last' => $p->document_last,
            'file_id' => ProVerificationFile::where('pro_profile_id', $p->id)->where('purpose', 'document')->value('id'), 'since' => $p->updated_at?->toIso8601String()]);
        $lic = ProLicense::with('profile:id,name,slug')->where('status', 'pending')->oldest('id')->limit(100)->get()->map(fn ($l) => [
            'kind' => 'license', 'license_id' => $l->id, 'profile_id' => $l->pro_profile_id, 'name' => $l->profile?->name, 'slug' => $l->profile?->slug,
            'council' => $l->council, 'council_label' => ProCatalog::COUNCILS[$l->council] ?? $l->council, 'number' => $l->number, 'uf' => $l->uf,
            'file_id' => ProVerificationFile::where('license_id', $l->id)->value('id'), 'since' => $l->created_at?->toIso8601String()]);

        return response()->json(['data' => [...$docs, ...$lic]]);
    }

    /** GET /admin/profissionais/verification-files/{id} — só a moderação vê; cada acesso fica na auditoria. */
    public function verificationFile(Request $r, int $id): StreamedResponse
    {
        $this->mod($r);
        $f = ProVerificationFile::findOrFail($id);
        $this->audit->log('pros.verification_file_viewed', null, ['file_id' => $f->id, 'profile_id' => $f->pro_profile_id, 'purpose' => $f->purpose], $r->user()->id);

        return Storage::disk('local')->response($f->path, 'documento', ['Content-Type' => $f->mime, 'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff', 'Content-Disposition' => 'inline']);
    }

    /** POST /admin/profissionais/verifications {kind, id, approve, note} — decide e apaga a foto. */
    public function decide(Request $r, ProProfileService $profiles): JsonResponse
    {
        $this->mod($r);
        $d = $r->validate(['kind' => ['required', Rule::in(['document', 'license'])], 'id' => ['required', 'integer'], 'approve' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:200', 'required_if:approve,false']],
            ['note.required_if' => 'Diga ao profissional o motivo da recusa.']);
        if ($d['kind'] === 'document') {
            $p = ProProfile::findOrFail($d['id']);
            $p->update(['document_status' => $d['approve'] ? 'verified' : 'rejected', 'document_note' => $d['note'] ?? null,
                'document_verified_at' => $d['approve'] ? now() : null, 'document_verified_by' => $d['approve'] ? $r->user()->id : null]);
            ProVerificationFile::where('pro_profile_id', $p->id)->where('purpose', 'document')->get()->each(fn ($f) => $profiles->dropFile($f));
            $target = $p;
        } else {
            $l = ProLicense::findOrFail($d['id']);
            $l->update(['status' => $d['approve'] ? 'verified' : 'rejected', 'note' => $d['note'] ?? null, 'verified_at' => $d['approve'] ? now() : null, 'verified_by' => $d['approve'] ? $r->user()->id : null]);
            ProVerificationFile::where('license_id', $l->id)->get()->each(fn ($f) => $profiles->dropFile($f));
            $target = $l;
        }
        $this->audit->log('pros.'.$d['kind'].'_'.($d['approve'] ? 'verified' : 'rejected'), $target, ['note' => $d['note'] ?? null], $r->user()->id);

        return response()->json(['data' => ['ok' => true]]);
    }

    // ── Categorias ───────────────────────────────────────────────────────

    public function categories(Request $r): JsonResponse
    {
        abort_unless($r->user()->hasRole(RoleSlug::Moderator, RoleSlug::CommercialManager, RoleSlug::SuperAdmin), 403);

        return response()->json(['data' => ProCategory::orderByRaw('COALESCE(parent_id, id)')->orderByRaw('parent_id IS NOT NULL')->orderBy('sort')->get()
            ->map(fn ($c) => $c->only(['id', 'parent_id', 'slug', 'name', 'icon', 'council', 'quote_credits', 'sort', 'is_active']))->values(), 'meta' => ['councils' => ProCatalog::COUNCILS]]);
    }

    public function saveCategory(Request $r, ?int $id = null): JsonResponse
    {
        $this->mod($r);
        $c = $id ? ProCategory::findOrFail($id) : new ProCategory;
        $d = $r->validate(['name' => ['required', 'string', 'max:80'], 'parent_id' => ['nullable', 'integer', 'exists:pro_categories,id'], 'icon' => ['nullable', 'string', 'max:40'],
            'council' => ['nullable', Rule::in(array_keys(ProCatalog::COUNCILS))], 'quote_credits' => ['nullable', 'integer', 'min:0', 'max:100'], 'sort' => ['nullable', 'integer'], 'is_active' => ['nullable', 'boolean']]);
        if (! $c->exists) {
            $base = Str::slug($d['name']);
            $slug = $base;
            for ($i = 2; ProCategory::where('slug', $slug)->exists(); $i++) {
                $slug = "{$base}-{$i}";
            }
            $c->slug = $slug;
        }
        $c->fill(['name' => $d['name'], 'parent_id' => $d['parent_id'] ?? null, 'icon' => $d['icon'] ?? $c->icon, 'council' => $d['council'] ?? null,
            'quote_credits' => $d['quote_credits'] ?? ($c->quote_credits ?? 1), 'sort' => $d['sort'] ?? ($c->sort ?? 0), 'is_active' => $d['is_active'] ?? true])->save();
        Cache::forget('pros:catalog');
        $this->audit->log('pros.category_saved', $c, $d, $r->user()->id);

        return response()->json(['data' => $c], $id ? 200 : 201);
    }

    // ── Cobrança: configurações, planos, pacotes, assinaturas, créditos e destaque ──

    public function settings(Request $r): JsonResponse
    {
        $this->money($r);

        return response()->json(['data' => ProSetting::allValues()]);
    }

    public function saveSettings(Request $r): JsonResponse
    {
        $this->money($r);
        $d = $r->validate(['billing_enabled' => ['sometimes', 'boolean'], 'max_quotes' => ['sometimes', 'integer', 'min:1', 'max:20'], 'request_days' => ['sometimes', 'integer', 'min:1', 'max:60'],
            'sponsored_slots' => ['sometimes', 'integer', 'min:0', 'max:5'], 'refund_unviewed' => ['sometimes', 'boolean'], 'support_contact' => ['sometimes', 'nullable', 'string', 'max:200']]);
        foreach ($d as $k => $v) {
            ProSetting::put($k, $v);
        }
        $this->audit->log('pros.settings_changed', null, $d, $r->user()->id);

        return response()->json(['data' => ProSetting::allValues()]);
    }

    public function plans(Request $r): JsonResponse
    {
        $this->money($r);

        return response()->json(['data' => ProPlan::orderBy('sort')->orderBy('price_cents')->get(), 'packages' => ProCreditPackage::orderBy('sort')->get()]);
    }

    public function savePlan(Request $r, ?int $id = null): JsonResponse
    {
        $this->money($r);
        $p = $id ? ProPlan::findOrFail($id) : new ProPlan;
        $d = $r->validate(['name' => ['required', 'string', 'max:60'], 'price_cents' => ['required', 'integer', 'min:0', 'max:10000000'], 'period_days' => ['required', 'integer', 'min:1', 'max:366'],
            'monthly_quotes' => ['nullable', 'integer', 'min:0', 'max:10000'], 'credits_included' => ['nullable', 'integer', 'min:0', 'max:10000'], 'max_services' => ['required', 'integer', 'min:0', 'max:100'],
            'max_portfolio' => ['required', 'integer', 'min:0', 'max:200'], 'search_boost' => ['nullable', 'boolean'], 'badge' => ['nullable', 'string', 'max:30'], 'description' => ['nullable', 'string', 'max:300'],
            'is_default' => ['nullable', 'boolean'], 'is_active' => ['nullable', 'boolean'], 'sort' => ['nullable', 'integer']]);
        if (! $p->exists) {
            $p->slug = Str::slug($d['name']).'-'.Str::lower(Str::random(4));
        }
        if (! empty($d['is_default'])) {
            ProPlan::where('is_default', true)->whereKeyNot($p->id ?? 0)->update(['is_default' => false]);
        }
        $p->fill([...$d, 'credits_included' => $d['credits_included'] ?? 0, 'search_boost' => (bool) ($d['search_boost'] ?? false), 'is_default' => (bool) ($d['is_default'] ?? false), 'is_active' => $d['is_active'] ?? true])->save();
        $this->audit->log('pros.plan_saved', $p, $d, $r->user()->id);

        return response()->json(['data' => $p], $id ? 200 : 201);
    }

    public function savePackage(Request $r, ?int $id = null): JsonResponse
    {
        $this->money($r);
        $p = $id ? ProCreditPackage::findOrFail($id) : new ProCreditPackage;
        $d = $r->validate(['name' => ['required', 'string', 'max:60'], 'credits' => ['required', 'integer', 'min:1', 'max:100000'], 'price_cents' => ['required', 'integer', 'min:0', 'max:10000000'],
            'is_active' => ['nullable', 'boolean'], 'sort' => ['nullable', 'integer']]);
        $p->fill([...$d, 'is_active' => $d['is_active'] ?? true])->save();
        $this->audit->log('pros.package_saved', $p, $d, $r->user()->id);

        return response()->json(['data' => $p], $id ? 200 : 201);
    }

    /** POST /admin/profissionais/profiles/{id}/plan {plan_id, days?, price_cents?, note} — pagamento recebido fora (não há pagamento online). */
    public function activatePlan(Request $r, int $id): JsonResponse
    {
        $this->money($r);
        $d = $r->validate(['plan_id' => ['required', 'integer', 'exists:pro_plans,id'], 'days' => ['nullable', 'integer', 'min:1', 'max:730'], 'price_cents' => ['nullable', 'integer', 'min:0'], 'note' => ['required', 'string', 'max:200']],
            ['note.required' => 'Registre como foi pago (ex.: Pix recebido em 10/12, comprovante nº…).']);
        $p = ProProfile::findOrFail($id);
        $s = $this->billing->activatePlan($p, ProPlan::findOrFail($d['plan_id']), $d['days'] ?? null, $d['price_cents'] ?? null, $d['note'], $r->user()->id);
        $this->audit->log('pros.plan_activated', $p, [...$d, 'subscription_id' => $s->id], $r->user()->id);

        return response()->json(['data' => ['plan_expires_at' => $p->fresh()->plan_expires_at?->toIso8601String()]]);
    }

    public function cancelPlan(Request $r, int $id): JsonResponse
    {
        $this->money($r);
        $note = $r->validate(['note' => ['required', 'string', 'max:200']])['note'];
        $p = ProProfile::findOrFail($id);
        $this->billing->cancelPlan($p, $note, $r->user()->id);
        $this->audit->log('pros.plan_cancelled', $p, ['note' => $note], $r->user()->id);

        return response()->json(['data' => ['ok' => true]]);
    }

    /** POST /admin/profissionais/profiles/{id}/credits {delta, reason: purchase|grant|adjust, note} */
    public function credits(Request $r, int $id): JsonResponse
    {
        $this->money($r);
        $d = $r->validate(['delta' => ['required', 'integer', 'not_in:0', 'between:-100000,100000'], 'reason' => ['required', Rule::in(['purchase', 'grant', 'adjust'])], 'note' => ['required', 'string', 'max:200']]);
        $p = ProProfile::findOrFail($id);
        $e = $this->billing->move($p, $d['delta'], $d['reason'], 'admin', $d['note'], $r->user()->id);
        $this->audit->log('pros.credits_moved', $p, $d, $r->user()->id);

        return response()->json(['data' => ['balance' => $e->balance_after]]);
    }

    public function ledger(Request $r, int $id): JsonResponse
    {
        $this->money($r);

        return response()->json(['data' => ProCreditEntry::where('pro_profile_id', $id)->latest('id')->limit(200)->get(),
            'subscriptions' => ProSubscription::with('plan:id,name')->where('pro_profile_id', $id)->latest('id')->get()]);
    }

    public function sponsorships(Request $r): JsonResponse
    {
        $this->money($r);

        return response()->json(['data' => ProSponsorship::with('profile:id,name,slug')->latest('id')->limit(200)->get()->map(fn ($s) => [...$s->toArray(),
            'category' => $s->pro_category_id ? ProCategory::find($s->pro_category_id)?->name : null, 'running' => $s->status === 'active' && $s->starts_at->isPast() && $s->ends_at->isFuture()])]);
    }

    public function saveSponsorship(Request $r, ?int $id = null): JsonResponse
    {
        $this->money($r);
        $s = $id ? ProSponsorship::findOrFail($id) : new ProSponsorship(['created_by' => $r->user()->id]);
        $d = $r->validate(['pro_profile_id' => ['required', 'integer', 'exists:pro_profiles,id'], 'pro_category_id' => ['nullable', 'integer', 'exists:pro_categories,id'],
            'municipality_id' => ['nullable', 'integer', 'exists:municipalities,id'], 'starts_at' => ['required', 'date'], 'ends_at' => ['required', 'date', 'after:starts_at'],
            'price_cents' => ['required', 'integer', 'min:0'], 'status' => ['nullable', Rule::in(['active', 'cancelled'])], 'note' => ['nullable', 'string', 'max:200']]);
        $tz = config('onibus.pros.timezone');
        $s->fill([...$d, 'starts_at' => Carbon::parse($d['starts_at'], $tz)->utc(), 'ends_at' => Carbon::parse($d['ends_at'], $tz)->utc(), 'status' => $d['status'] ?? 'active'])->save();
        $this->audit->log('pros.sponsorship_saved', $s, $d, $r->user()->id);

        return response()->json(['data' => $s], $id ? 200 : 201);
    }

    /** GET /admin/profissionais/online — mapa do painel: quem está disponível agora (ponto ao vivo ~110 m). Auditado. */
    public function online(Request $r, ProOnlineMapService $map): JsonResponse
    {
        abort_unless($r->user()->hasRole(RoleSlug::Moderator, RoleSlug::RegionalAdmin, RoleSlug::CommercialManager, RoleSlug::SuperAdmin), 403);
        $f = $r->validate([
            'category' => ['nullable', 'string', 'max:80'], 'uf' => ['nullable', 'string', 'size:2'], 'municipality_id' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:80'], 'verified' => ['nullable', 'boolean'],
        ]);
        $rows = $map->online($f);
        // Uma linha de auditoria por pessoa a cada 10 min (o mapa se atualiza sozinho a cada 20 s)
        if (Cache::add('pros:online-map:audit:'.$r->user()->id, 1, 600)) {
            $this->audit->log('pros.online_map.view', null, ['filters' => array_filter($f), 'count' => $rows->count()], $r->user()->id);
        }

        return response()->json(['data' => ['points' => $rows->map(fn ($p) => $map->adminPoint($p))->values(), 'stats' => $map->stats($rows)], 'meta' => ['refresh_seconds' => 20]]);
    }

    /** GET /admin/profissionais/credentials?pending=1 — certificados enviados (com foto) para conferir. */
    public function credentials(Request $r): JsonResponse
    {
        $this->mod($r);
        $q = ProCredential::with(['media', 'profile:id,slug,name'])
            ->when($r->boolean('pending', true), fn ($q) => $q->whereNull('verified_at'))->latest('id');

        return response()->json(['data' => $q->limit(100)->get()->map(fn ($c) => [...$c->card(true), 'profile' => $c->profile?->only(['id', 'slug', 'name']), 'created_at' => $c->created_at?->toIso8601String()])->values()]);
    }

    /** POST /admin/profissionais/credentials/{id}/verify {verified} — marca como conferido (auditado). */
    public function verifyCredential(Request $r, int $id): JsonResponse
    {
        $this->mod($r);
        $c = ProCredential::findOrFail($id);
        $ok = $r->validate(['verified' => ['required', 'boolean']])['verified'];
        $c->update(['verified_at' => $ok ? now() : null, 'verified_by' => $ok ? $r->user()->id : null]);
        $this->audit->log($ok ? 'pros.credential.verified' : 'pros.credential.unverified', $c, ['profile_id' => $c->pro_profile_id], $r->user()->id);

        return response()->json(['data' => $c->card(true)]);
    }
}
