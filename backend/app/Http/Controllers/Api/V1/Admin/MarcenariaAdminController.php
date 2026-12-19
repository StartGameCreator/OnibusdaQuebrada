<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Marcenaria\Models\Conversation;
use App\Domains\Marcenaria\Models\DigitalProduct;
use App\Domains\Marcenaria\Models\Subscription;
use App\Domains\Marcenaria\Models\Supplier;
use App\Domains\Marcenaria\Services\PlanService;
use App\Domains\Marcenaria\Models\Plan;
use App\Domains\Marcenaria\Models\QuoteRequest;
use App\Domains\Marcenaria\Models\Review;
use App\Domains\Marcenaria\Models\Specialty;
use App\Domains\Marcenaria\Models\Visit;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Marcenaria\Services\McNotifier;
use App\Domains\Marcenaria\Services\PlatformSettings;
use App\Domains\Marcenaria\Services\WorkshopAccess;
use App\Domains\Marcenaria\Services\WorkshopService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Painel central do Marceneiros (seção 27): superadmin e administrador do Marceneiros. */
class MarcenariaAdminController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    private function guard(Request $r): void
    {
        abort_unless($r->user()->hasRole(RoleSlug::SuperAdmin, RoleSlug::WoodworkAdmin), 403);
    }

    /** GET /admin/marcenaria — indicadores. Projetos, pedidos, volume e comissões aparecem com as fases 2–4. */
    public function overview(Request $r): JsonResponse
    {
        $this->guard($r);

        return response()->json(['data' => [
            'workshops' => Workshop::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'workshops_by_kind' => Workshop::where('status', 'active')->selectRaw('kind, count(*) as n')->groupBy('kind')->pluck('n', 'kind'),
            'customers' => QuoteRequest::distinct()->count('customer_user_id'),
            'quote_requests' => ['total' => QuoteRequest::count(), 'last_30d' => QuoteRequest::where('created_at', '>=', now()->subDays(30))->count(),
                'won' => QuoteRequest::where('status', 'won')->count()],
            'conversion_rate' => ($t = QuoteRequest::whereNotIn('status', ['new', 'contacted', 'visit_scheduled', 'quoted'])->count()) ? round(QuoteRequest::where('status', 'won')->count() / $t * 100, 1) : null,
            'visits' => Visit::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'conversations' => Conversation::count(),
            'reviews' => ['count' => Review::count(), 'avg' => round((float) Review::avg('rating'), 2)],
            'projects' => DB::table('mc_projects')->count(), 'orders' => DB::table('mc_orders')->count(),
            'volume_cents' => (int) DB::table('mc_payments')->where('status', 'approved')->sum('amount_cents'),
            'commission_cents' => (int) DB::table('mc_commissions')->where('status', '!=', 'refunded')->sum('amount_cents'),
            'subscriptions' => DB::table('mc_subscriptions')->where('status', 'active')->count(),
            'ai_cost_micros' => (int) DB::table('mc_ai_requests')->where('created_at', '>=', now()->startOfMonth())->sum('cost_micros'),
            'suppliers' => DB::table('mc_suppliers')->count(),
            'geo' => Workshop::where('mc_workshops.status', 'active')->join('municipalities', 'municipalities.id', '=', 'mc_workshops.municipality_id')
                ->selectRaw('municipalities.uf as uf, count(*) as n')->groupBy('municipalities.uf')->orderByDesc('n')->pluck('n', 'uf'),
        ]]);
    }

    /** GET /admin/marcenaria/vitrines?status=&q= */
    public function workshops(Request $r): JsonResponse
    {
        $this->guard($r);
        $p = Workshop::with(['municipality', 'owner:id,name,email', 'logo'])
            ->when($r->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($r->query('q'), fn ($q, $t) => $q->whereLikeText('trade_name', '%'.str_replace(['%', '_'], ['\\%', '\\_'], $t).'%'))
            ->orderByDesc('updated_at')->paginate(30);

        return response()->json(['data' => collect($p->items())->map(fn ($w) => $w->card() + ['status' => $w->status, 'review_note' => $w->review_note,
            'owner' => ['name' => $w->owner?->name, 'email' => $w->owner?->email], 'document_masked' => $w->document_masked, 'document_type' => $w->document_type,
            'plan_slug' => $w->plan_slug, 'featured_until' => $w->featured_until?->toIso8601String(), 'created_at' => $w->created_at?->toIso8601String()]),
            'meta' => ['page' => $p->currentPage(), 'last' => $p->lastPage(), 'total' => $p->total()]]);
    }

    /** GET /admin/marcenaria/vitrines/{id} — detalhe para conferir antes de aprovar */
    public function workshop(Request $r, int $id, WorkshopService $workshops): JsonResponse
    {
        $this->guard($r);
        $w = Workshop::with('owner:id,name,email')->findOrFail($id);
        $this->audit->log('marcenaria.admin_viewed', $w, [], $r->user()->id);

        return response()->json(['data' => $workshops->panelView($w) + ['owner' => ['name' => $w->owner?->name, 'email' => $w->owner?->email]]]);
    }

    /** POST /admin/marcenaria/vitrines/{id}/decidir {status: active|suspended|draft, note, verified, featured_until, plan_slug} */
    public function decide(Request $r, int $id, McNotifier $notify, WorkshopAccess $access): JsonResponse
    {
        $this->guard($r);
        $d = $r->validate(['status' => ['nullable', Rule::in(['active', 'suspended', 'draft'])], 'note' => ['nullable', 'string', 'max:300'], 'verified' => ['nullable', 'boolean'],
            'featured_until' => ['nullable', 'date'], 'plan_slug' => ['nullable', 'string', 'exists:mc_plans,slug']]);
        if (in_array($d['status'] ?? null, ['suspended', 'draft'], true) && empty($d['note'])) {
            return response()->json(['message' => 'Diga o motivo para o profissional.'], 422);
        }
        $w = Workshop::findOrFail($id);
        $upd = array_filter(['status' => $d['status'] ?? null, 'review_note' => $d['note'] ?? null, 'plan_slug' => $d['plan_slug'] ?? null], fn ($v) => $v !== null);
        if (array_key_exists('verified', $d)) {
            $upd['verified_at'] = $d['verified'] ? ($w->verified_at ?? now()) : null;
        }
        if (array_key_exists('featured_until', $d)) {
            $upd['featured_until'] = $d['featured_until'];
        }
        $w->update($upd);
        Cache::forget('mc:highlights');
        $this->audit->log('marcenaria.admin_decided', $w, array_keys($upd), $r->user()->id);
        $notify->send('mc.workshop_status', ['workshop_id' => $w->id, 'status' => $w->status, 'note' => $w->review_note], $access->notifyIds($w->id, 'workshop.edit'));

        return response()->json(['data' => ['ok' => true, 'status' => $w->status]]);
    }

    /** GET /admin/marcenaria/regras  PUT /admin/marcenaria/regras {values: {chave: valor}} */
    public function settings(Request $r, PlatformSettings $settings): JsonResponse
    {
        $this->guard($r);

        return response()->json(['data' => $settings->describe()]);
    }

    public function saveSettings(Request $r, PlatformSettings $settings): JsonResponse
    {
        $this->guard($r);
        $d = $r->validate(['values' => ['required', 'array']]);

        return response()->json(['data' => $settings->set($d['values'], $r->user()->id)]);
    }

    /** GET/POST/PUT /admin/marcenaria/planos */
    public function plans(Request $r): JsonResponse
    {
        $this->guard($r);

        return response()->json(['data' => Plan::orderBy('position')->get(), 'meta' => ['erp_modules' => \App\Domains\Marcenaria\Support\McCatalog::ERP_MODULES]]);
    }

    public function savePlan(Request $r, ?int $id = null): JsonResponse
    {
        $this->guard($r);
        $d = $r->validate(['slug' => ['required', 'alpha_dash', 'max:40', Rule::unique('mc_plans', 'slug')->ignore($id)], 'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:400'], 'price_cents' => ['required', 'integer', 'min:0', 'max:100000000'], 'interval' => ['required', 'in:month,year'],
            'features' => ['nullable', 'array', 'max:20'], 'features.*' => ['string', 'max:120'], 'limits' => ['nullable', 'array'], 'limits.*' => ['nullable', 'integer', 'min:0'],
            'active' => ['nullable', 'boolean'], 'position' => ['nullable', 'integer', 'min:0', 'max:99'],
            'modules' => ['nullable', 'array'], 'modules.*' => [Rule::in(array_keys(\App\Domains\Marcenaria\Support\McCatalog::ERP_MODULES))]]);
        $p = $id ? tap(Plan::findOrFail($id))->update($d) : Plan::create($d);
        Cache::forget('mc:catalog');
        $this->audit->log('marcenaria.plan_saved', $p, [], $r->user()->id);

        return response()->json(['data' => $p], $id ? 200 : 201);
    }

    /** POST/PUT /admin/marcenaria/especialidades */
    public function saveSpecialty(Request $r, ?int $id = null): JsonResponse
    {
        $this->guard($r);
        $d = $r->validate(['slug' => ['required', 'alpha_dash', 'max:40', Rule::unique('mc_specialties', 'slug')->ignore($id)], 'name' => ['required', 'string', 'max:80'],
            'icon' => ['nullable', 'string', 'max:40'], 'position' => ['nullable', 'integer', 'min:0', 'max:999']]);
        $s = $id ? tap(Specialty::findOrFail($id))->update($d) : Specialty::create($d);
        Cache::forget('mc:catalog');

        return response()->json(['data' => $s], $id ? 200 : 201);
    }

    // ------------------------------------------------------------------ fornecedores (ADR-068)

    /** GET /admin/marcenaria/fornecedores?status= */
    public function suppliers(Request $r): JsonResponse
    {
        $this->guard($r);
        $list = Supplier::with('municipality')->when($r->query('status'), fn ($q, $s) => $q->where('status', $s))->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('id')->limit(300)->get();

        return response()->json(['data' => $list->map(fn ($s) => $s->toApiArray(false, true) + ['created_at' => $s->created_at?->toIso8601String()])]);
    }

    /** POST /admin/marcenaria/fornecedores/{id}/decidir {status: active|suspended|pending, note} */
    public function decideSupplier(Request $r, int $id, McNotifier $notify): JsonResponse
    {
        $this->guard($r);
        $d = $r->validate(['status' => ['required', Rule::in(['active', 'suspended', 'pending'])], 'note' => ['nullable', 'string', 'max:300']]);
        if ($d['status'] !== 'active' && empty($d['note'])) {
            return response()->json(['message' => 'Diga o motivo para o fornecedor.'], 422);
        }
        $s = Supplier::findOrFail($id);
        $s->update(['status' => $d['status'], 'review_note' => $d['note'] ?? null]);
        $this->audit->log('marcenaria.supplier_'.$d['status'], $s, [], $r->user()->id);
        $notify->send('mc.supplier_status', ['status' => $s->status, 'note' => $s->review_note], [$s->owner_user_id]);

        return response()->json(['data' => $s->toApiArray(false, true)]);
    }

    // ------------------------------------------------------------------ projetos digitais

    public function digital(Request $r): JsonResponse
    {
        $this->guard($r);
        $list = DigitalProduct::with('workshop')->whereIn('status', ['published', 'suspended'])->orderByDesc('id')->limit(300)->get();

        return response()->json(['data' => $list->map->toPublicArray()]);
    }

    /** POST /admin/marcenaria/projetos-digitais/{id}/suspender {suspended, note} */
    public function suspendDigital(Request $r, int $id): JsonResponse
    {
        $this->guard($r);
        $d = $r->validate(['suspended' => ['required', 'boolean'], 'note' => ['required_if:suspended,true', 'nullable', 'string', 'max:300']]);
        $dp = DigitalProduct::findOrFail($id);
        $dp->update(['status' => $d['suspended'] ? 'suspended' : 'draft']);
        $this->audit->log('marcenaria.digital_'.($d['suspended'] ? 'suspended' : 'released'), $dp, ['note' => $d['note'] ?? null], $r->user()->id);

        return response()->json(['data' => $dp->toPublicArray()]);
    }

    // ------------------------------------------------------------------ assinaturas

    /** GET /admin/marcenaria/assinaturas — pedidos de plano e assinaturas ativas */
    public function subscriptions(Request $r): JsonResponse
    {
        $this->guard($r);

        return response()->json(['data' => [
            'requests' => Workshop::whereNotNull('plan_requested_slug')->orderBy('updated_at')->get(['id', 'trade_name', 'slug', 'plan_slug', 'plan_expires_at', 'plan_requested_slug']),
            'active' => Subscription::where('status', 'active')->with('plan:id,name,slug')->orderBy('ends_at')->limit(300)->get()
                ->map(fn ($s) => ['id' => $s->id, 'workshop_id' => $s->workshop_id, 'workshop' => Workshop::whereKey($s->workshop_id)->value('trade_name'), 'plan' => $s->plan?->name,
                    'price_cents' => (int) $s->price_cents, 'started_at' => $s->started_at?->toIso8601String(), 'ends_at' => $s->ends_at?->toIso8601String(), 'note' => $s->note]),
        ]]);
    }

    /** POST /admin/marcenaria/vitrines/{id}/plano {plan_slug, periods, price_cents?, note} — depois de receber o pagamento */
    public function activatePlan(Request $r, int $id, PlanService $plans): JsonResponse
    {
        $this->guard($r);
        $d = $r->validate(['plan_slug' => ['required', 'string', 'exists:mc_plans,slug'], 'periods' => ['required', 'integer', 'min:1', 'max:24'],
            'price_cents' => ['nullable', 'integer', 'min:0', 'max:100000000'], 'note' => ['required', 'string', 'max:300']]);
        $s = $plans->activate(Workshop::findOrFail($id), Plan::where('slug', $d['plan_slug'])->firstOrFail(), (int) $d['periods'], $d['price_cents'] ?? null, $d['note'], $r->user());

        return response()->json(['data' => ['id' => $s->id, 'ends_at' => $s->ends_at?->toIso8601String()]], 201);
    }

    public function cancelPlan(Request $r, int $id, PlanService $plans): JsonResponse
    {
        $this->guard($r);
        $d = $r->validate(['note' => ['required', 'string', 'max:300']]);
        $plans->cancel(Workshop::findOrFail($id), $d['note'], $r->user());

        return response()->json(['data' => ['ok' => true]]);
    }

    // ------------------------------------------------------------------ cobranças de segundo nível (ADR-070)

    /** GET /admin/marcenaria/cobrancas — regras (todas liberadas por padrão) e uso dos últimos 30 dias */
    public function charges(Request $r, \App\Domains\Marcenaria\Services\ChargeService $c): JsonResponse
    {
        $this->guard($r);

        return response()->json(['data' => $c->adminOverview()]);
    }

    /** PUT /admin/marcenaria/cobrancas/{feature} {enabled, payer, price_cents, free_quota_month, notes} */
    public function saveCharge(Request $r, string $feature, \App\Domains\Marcenaria\Services\ChargeService $c): JsonResponse
    {
        $this->guard($r);
        $d = $r->validate(['enabled' => ['required', 'boolean'], 'payer' => ['required', 'in:workshop,customer'], 'price_cents' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'free_quota_month' => ['nullable', 'integer', 'min:0', 'max:100000'], 'notes' => ['nullable', 'string', 'max:300']]);
        $c->saveRule($feature, $d, $r->user());

        return response()->json(['data' => $c->adminOverview()]);
    }

    /** POST /admin/marcenaria/carteiras {owner_type: workshop|user, owner: id da vitrine ou e-mail, amount_cents (+/−), reason: topup|adjust, note} — depois de receber */
    public function walletEntry(Request $r, \App\Domains\Marcenaria\Services\ChargeService $c): JsonResponse
    {
        $this->guard($r);
        $d = $r->validate(['owner_type' => ['required', 'in:workshop,user'], 'owner' => ['required', 'string', 'max:160'], 'amount_cents' => ['required', 'integer', 'between:-10000000,10000000', 'not_in:0'],
            'reason' => ['required', 'in:topup,adjust'], 'note' => ['required', 'string', 'max:300']]);
        $id = $d['owner_type'] === 'workshop'
            ? Workshop::where('id', ctype_digit($d['owner']) ? (int) $d['owner'] : 0)->orWhere('slug', $d['owner'])->value('id')
            : \App\Domains\Identity\Models\User::where('email', mb_strtolower(trim($d['owner'])))->value('id');
        if (! $id) {
            return response()->json(['message' => $d['owner_type'] === 'workshop' ? 'Vitrine não encontrada (use o número ou o endereço).' : 'Nenhuma conta com esse e-mail.'], 422);
        }
        $c->topUp($d['owner_type'], (int) $id, (int) $d['amount_cents'], $d['reason'], $d['note'], $r->user());

        return response()->json(['data' => $c->walletView($d['owner_type'], (int) $id)], 201);
    }

    /** GET /admin/marcenaria/prontidao — o que já está configurado e o que falta (ADR-071). Nunca mostra segredo. */
    public function readiness(Request $r, \App\Domains\Marcenaria\Services\ReadinessService $rs): JsonResponse
    {
        $this->guard($r);

        return response()->json(['data' => $rs->check()]);
    }

    /** PUT /admin/marcenaria/vitrines/{id}/modulos {overrides: {pos: true, fiscal: false}} — exceção ao plano (ADR-073). */
    public function workshopModules(Request $r, int $id, \App\Domains\Marcenaria\Services\WorkshopAccess $access): JsonResponse
    {
        $this->guard($r);
        $keys = array_keys(\App\Domains\Marcenaria\Support\McCatalog::ERP_MODULES);
        $d = $r->validate(['overrides' => ['present', 'array'], 'overrides.*' => ['nullable', 'boolean']]);
        $over = array_filter(array_intersect_key($d['overrides'], array_flip($keys)), fn ($v) => $v !== null);
        $w = Workshop::findOrFail($id);
        $w->update(['module_overrides' => $over ?: null]);
        $this->audit->log('marcenaria.erp_modules_override', $w, $over, $r->user()->id);

        return response()->json(['data' => ['overrides' => $w->module_overrides, 'modules' => $access->modules($w), 'labels' => \App\Domains\Marcenaria\Support\McCatalog::ERP_MODULES]]);
    }

    // ------------------------------------------------------------------ uso, segurança e suporte (ADR-085)

    /** GET /admin/marcenaria/uso — contagens por empresa (só metadados; nenhum dado privado das marcenarias). */
    public function usage(Request $r, \App\Domains\Marcenaria\Services\WorkshopAccess $access): JsonResponse
    {
        $this->guard($r);
        $since = now()->subDays(30);
        $count = fn (string $table, ?string $date = null) => DB::table($table)->when($date, fn ($q) => $q->where($date, '>=', $since))->selectRaw('workshop_id, count(*) as n')->groupBy('workshop_id')->pluck('n', 'workshop_id');
        $members = DB::table('mc_workshop_members')->where('status', 'active')->selectRaw('workshop_id, count(*) as n')->groupBy('workshop_id')->pluck('n', 'workshop_id');
        $projects = $count('mc_projects');
        $orders30 = $count('mc_orders', 'created_at');
        $pos30 = DB::table('mc_pos_sales')->where('status', 'completed')->where('completed_at', '>=', $since)->selectRaw('workshop_id, count(*) as n')->groupBy('workshop_id')->pluck('n', 'workshop_id');
        $ai30 = DB::table('mc_ai_requests')->where('created_at', '>=', $since)->whereNotNull('workshop_id')->selectRaw('workshop_id, count(*) as n')->groupBy('workshop_id')->pluck('n', 'workshop_id');
        $bytes = [];
        foreach (['mc_production_photos', 'mc_logistics_photos', 'mc_employee_documents'] as $tb) {
            foreach (DB::table($tb)->selectRaw('workshop_id, sum(bytes) as b')->groupBy('workshop_id')->pluck('b', 'workshop_id') as $w => $b) {
                $bytes[$w] = ($bytes[$w] ?? 0) + (int) $b;
            }
        }
        $last = DB::table('audit_logs')->where('action', 'like', 'marcenaria.%')->where('auditable_type', Workshop::class)->selectRaw('auditable_id, max(created_at) as t')->groupBy('auditable_id')->pluck('t', 'auditable_id');
        $support = DB::table('mc_support_tickets')->whereIn('status', ['open', 'waiting'])->selectRaw('workshop_id, count(*) as n')->groupBy('workshop_id')->pluck('n', 'workshop_id');
        $ws = Workshop::orderBy('trade_name')->limit(500)->get(['id', 'trade_name', 'status', 'plan_slug', 'module_overrides']);

        return response()->json(['data' => $ws->map(fn ($w) => ['id' => $w->id, 'name' => $w->trade_name, 'status' => $w->status, 'plan' => $w->plan_slug, 'modules' => count($access->modules($w)),
            'users' => (int) ($members[$w->id] ?? 0), 'projects' => (int) ($projects[$w->id] ?? 0), 'orders_30d' => (int) ($orders30[$w->id] ?? 0), 'pos_sales_30d' => (int) ($pos30[$w->id] ?? 0),
            'ai_requests_30d' => (int) ($ai30[$w->id] ?? 0), 'private_storage_bytes' => (int) ($bytes[$w->id] ?? 0), 'open_support' => (int) ($support[$w->id] ?? 0),
            'last_activity' => isset($last[$w->id]) ? \Carbon\Carbon::parse($last[$w->id])->toIso8601String() : null])->values()->all(),
            'note' => 'Armazenamento = fotos e documentos privados do ERP (produção, entregas, pessoas). Fotos públicas da vitrine ficam na mídia do ecossistema.']);
    }

    /** Ações sensíveis acompanhadas no log de segurança. */
    private const SECURITY_ACTIONS = ['marcenaria.member%', 'marcenaria.profile%', 'marcenaria.erp_modules_override', 'marcenaria.report_export', 'marcenaria.customers_export%',
        'marcenaria.payment_offline', 'marcenaria.fin_reversed', 'marcenaria.fin_cancel%', 'marcenaria.pos_cancel%', 'marcenaria.pos_discount%', 'marcenaria.cash_close%', 'marcenaria.refund%',
        'marcenaria.contract_signed', 'marcenaria.proposal_decision%', 'marcenaria.price%', 'marcenaria.workshop_decided', 'marcenaria.employee_saved', 'marcenaria.expense_posted', 'marcenaria.bonus_posted'];

    /** GET /admin/marcenaria/seguranca?acao=&de=&ate= — trilha de ações sensíveis (quem, quando, de onde; sem conteúdo privado). */
    public function security(Request $r): JsonResponse
    {
        $this->guard($r);
        $d = $r->validate(['acao' => ['nullable', 'string', 'max:80'], 'de' => ['nullable', 'date'], 'ate' => ['nullable', 'date']]);
        $q = DB::table('audit_logs')->leftJoin('users', 'users.id', '=', 'audit_logs.user_id')
            ->where(function ($w) use ($d) {
                if (! empty($d['acao'])) {
                    $w->where('audit_logs.action', 'like', str_replace(['%', '_'], ['\\%', '\\_'], $d['acao']).'%');
                } else {
                    foreach (self::SECURITY_ACTIONS as $a) {
                        $w->orWhere('audit_logs.action', 'like', $a);
                    }
                }
            })
            ->when($d['de'] ?? null, fn ($q, $v) => $q->where('audit_logs.created_at', '>=', $v))->when($d['ate'] ?? null, fn ($q, $v) => $q->where('audit_logs.created_at', '<=', $v.' 23:59:59'))
            ->orderByDesc('audit_logs.id')->limit(300)
            ->get(['audit_logs.id', 'audit_logs.action', 'audit_logs.auditable_type', 'audit_logs.auditable_id', 'audit_logs.ip_address', 'audit_logs.created_at', 'users.name as user', 'users.email as email']);
        $this->audit->log('admin.marcenaria_security_viewed', null, ['filter' => $d], $r->user()->id);

        return response()->json(['data' => $q->map(fn ($x) => ['id' => $x->id, 'action' => $x->action, 'target' => $x->auditable_type ? class_basename($x->auditable_type).' #'.$x->auditable_id : null,
            'user' => $x->user, 'email' => $x->email, 'ip' => $x->ip_address, 'at' => \Carbon\Carbon::parse($x->created_at)->toIso8601String()])->all()]);
    }

    /** GET /admin/marcenaria/suporte?status= */
    public function support(Request $r): JsonResponse
    {
        $this->guard($r);
        $st = $r->query('status', 'open,waiting');
        $list = \App\Domains\Marcenaria\Models\SupportTicket::when($st !== 'all', fn ($q) => $q->whereIn('status', explode(',', (string) $st)))->orderByDesc('last_message_at')->limit(200)->get();
        $names = Workshop::whereIn('id', $list->pluck('workshop_id'))->pluck('trade_name', 'id');

        return response()->json(['data' => $list->map(fn ($t) => \App\Http\Controllers\Api\V1\Marceneiro\MarceneiroSupportController::view($t, false) + ['workshop' => $names[$t->workshop_id] ?? null])->all()]);
    }

    public function supportShow(Request $r, int $id): JsonResponse
    {
        $this->guard($r);
        $t = \App\Domains\Marcenaria\Models\SupportTicket::findOrFail($id);

        return response()->json(['data' => \App\Http\Controllers\Api\V1\Marceneiro\MarceneiroSupportController::view($t, true) + ['workshop' => Workshop::whereKey($t->workshop_id)->value('trade_name')]]);
    }

    /** POST /admin/marcenaria/suporte/{id} {body?, status?, priority?} — resposta da plataforma (avisa quem abriu). */
    public function supportReply(Request $r, int $id, McNotifier $notify): JsonResponse
    {
        $this->guard($r);
        $t = \App\Domains\Marcenaria\Models\SupportTicket::findOrFail($id);
        $d = $r->validate(['body' => ['nullable', 'string', 'min:2', 'max:4000'], 'status' => ['nullable', 'in:open,answered,waiting,closed'], 'priority' => ['nullable', 'in:low,normal,high']]);
        if (! empty($d['body'])) {
            \App\Domains\Marcenaria\Models\SupportMessage::create(['ticket_id' => $t->id, 'user_id' => $r->user()->id, 'from_platform' => true, 'body' => $d['body'], 'created_at' => now()]);
            $t->update(['status' => $d['status'] ?? 'answered', 'last_message_at' => now()]);
            if ($t->user_id) {
                try {
                    $notify->send('mc.notice', ['workshop_id' => $t->workshop_id, 'event' => 'support', 'title' => "Suporte respondeu {$t->code}", 'link' => "/painel/{$t->workshop_id}/suporte"], [$t->user_id]);
                } catch (\Throwable) {
                }
            }
        } else {
            $t->update(array_filter(['status' => $d['status'] ?? null, 'priority' => $d['priority'] ?? null]));
        }
        $this->audit->log('admin.marcenaria_support_reply', $t, array_keys(array_filter($d)), $r->user()->id);

        return response()->json(['data' => \App\Http\Controllers\Api\V1\Marceneiro\MarceneiroSupportController::view($t->fresh(), true)]);
    }
}
