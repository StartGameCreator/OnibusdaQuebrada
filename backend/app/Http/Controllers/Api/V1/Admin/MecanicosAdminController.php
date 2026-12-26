<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Models\AuditLog;
use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Identity\Models\Role;
use App\Domains\Identity\Models\User;
use App\Domains\Mecanica\Models\Booking;
use App\Domains\Mecanica\Models\Category;
use App\Domains\Mecanica\Models\City;
use App\Domains\Mecanica\Models\GoogleConnection;
use App\Domains\Mecanica\Models\Member;
use App\Domains\Mecanica\Models\Photo;
use App\Domains\Mecanica\Models\Report;
use App\Domains\Mecanica\Models\Review;
use App\Domains\Mecanica\Models\Service;
use App\Domains\Mecanica\Models\Video;
use App\Domains\Mecanica\Models\Workshop;
use App\Domains\Mecanica\Services\GoogleAgenda;
use App\Domains\Mecanica\Services\MeAccess;
use App\Domains\Mecanica\Services\MeMetrics;
use App\Domains\Mecanica\Services\MeNotifier;
use App\Domains\Mecanica\Services\MeView;
use App\Domains\Mecanica\Services\ReviewService;
use App\Domains\Mecanica\Services\WorkshopService;
use App\Domains\Mecanica\Support\MeCatalog;
use App\Http\Controllers\Controller;
use App\Integrations\Google\PlacesClient;
use App\Integrations\WhatsApp\WhatsAppGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Administração do Mecânicos (ADR-102): oficinas, moderação, especialidades, cidades, agendamentos, integrações e auditoria. */
class MecanicosAdminController extends Controller
{
    public function __construct(private readonly AuditLogger $audit, private readonly WorkshopService $workshops) {}

    private function guard(Request $r, string $perm): void
    {
        abort_unless(MeAccess::staff($r->user(), $perm), 403);
    }

    private function log(Request $r, string $action, $subject = null, array $ctx = []): void
    {
        $this->audit->log("mecanicos.{$action}", $subject, $ctx, $r->user()->id);
        WorkshopService::forgetCache();
    }

    private static function like(string $t): string
    {
        return '%'.addcslashes(trim($t), '%_').'%';
    }

    private static function page(LengthAwarePaginator $p, callable $map): JsonResponse
    {
        return response()->json(['data' => collect($p->items())->map($map)->values(), 'meta' => ['total' => $p->total(), 'page' => $p->currentPage(), 'last' => $p->lastPage()]]);
    }

    /** GET /admin/mecanicos — indicadores, permissões da pessoa e listas dos formulários. */
    public function overview(Request $r): JsonResponse
    {
        $perms = MeAccess::perms($r->user());
        abort_if($perms === [], 403);
        $m = DB::table('me_metrics')->where('day', '>=', now()->subDays(30)->format('Y-m-d'))->selectRaw(implode(', ', array_map(fn ($f) => "coalesce(sum({$f}),0) as {$f}", MeMetrics::FIELDS)))->first();

        return response()->json(['data' => ['perms' => $perms, 'workshops' => Workshop::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'), 'mechanics' => Member::where('status', 'active')->distinct()->count('user_id'),
            'clients' => Booking::whereNotNull('customer_user_id')->distinct()->count('customer_user_id'), 'bookings' => Booking::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'reviews' => Review::where('status', 'visible')->count(), 'photos' => Photo::count(), 'videos' => Video::count(), 'open_reports' => Report::where('status', 'open')->count(), 'metrics_30d' => array_map(intval(...), (array) $m),
            'lists' => ['status' => MeCatalog::STATUS, 'booking_status' => MeCatalog::BOOKING_STATUS, 'icons' => MeCatalog::ICONS, 'reasons' => MeCatalog::REPORT_REASONS, 'google_states' => MeCatalog::GOOGLE_STATES]]]);
    }

    // ------------------------------------------------------------------ oficinas

    public function workshops(Request $r): JsonResponse
    {
        abort_unless(MeAccess::staff($r->user(), 'workshops') || MeAccess::staff($r->user(), 'highlights'), 403);
        $f = $r->validate(['status' => ['nullable', Rule::in(array_keys(MeCatalog::STATUS))], 'municipality_id' => ['nullable', 'integer'], 'category_id' => ['nullable', 'integer'], 'q' => ['nullable', 'string', 'max:80']]);
        $q = Workshop::with([...MeView::CARD_WITH, 'owner:id,name'])->when($f['status'] ?? null, fn ($x, $s) => $x->where('status', $s))->when($f['municipality_id'] ?? null, fn ($x, $m) => $x->where('municipality_id', $m))
            ->when($f['category_id'] ?? null, fn ($x, $c) => $x->whereHas('categories', fn ($y) => $y->where('me_categories.id', $c)))
            ->when($f['q'] ?? null, fn ($x, $t) => $x->where(fn ($w) => $w->whereLikeText('name', self::like($t))->orWhereLikeText('neighborhood', self::like($t))))
            ->orderByRaw("CASE status WHEN 'pending' THEN 0 WHEN 'reviewing' THEN 1 ELSE 2 END")->orderByDesc('id');

        return self::page($q->paginate(30), fn (Workshop $w) => MeView::card($w) + ['status' => $w->status, 'status_label' => MeCatalog::STATUS[$w->status], 'paused' => $w->paused, 'owner' => $w->owner?->name, 'submitted_at' => $w->submitted_at?->toIso8601String(),
            'google_state' => $w->google_state, 'featured_until' => $w->featured_until?->format('Y-m-d')]);
    }

    /** POST /admin/mecanicos/oficinas — cadastro feito pela equipe em nome de uma conta que já entrou na Daquebrada. */
    public function createWorkshop(Request $r): JsonResponse
    {
        $this->guard($r, 'workshops');
        $d = $r->validate(['name' => ['required', 'string', 'min:2', 'max:120'], 'owner_email' => ['required', 'email', 'max:190']]);
        $owner = User::whereRaw('lower(email) = ?', [mb_strtolower($d['owner_email'])])->first();
        abort_unless((bool) $owner, 422, 'O responsável precisa entrar uma vez na Daquebrada com este e-mail antes do cadastro.');
        $w = $this->workshops->create($owner, ['name' => $d['name']]);
        $this->log($r, 'workshop_created_by_staff', $w);

        return response()->json(['data' => ['id' => $w->id]], 201);
    }

    public function workshop(Request $r, int $id): JsonResponse
    {
        $this->guard($r, 'workshops');
        $w = Workshop::with([...MeView::CARD_WITH, 'services.category:id,name', 'videos', 'resources', 'owner:id,name,email'])->findOrFail($id);
        $this->audit->log('mecanicos.workshop_viewed', $w, [], $r->user()->id);      // a tela mostra dados do responsável

        return response()->json(['data' => MeView::manage($w, $this->workshops->missing($w), ['profile', 'content']) + ['owner' => $w->owner?->only('name', 'email'), 'lookalikes' => $this->workshops->lookalikes($w),
            'panel_url' => MeView::site("/painel/{$w->id}"), 'google_verified_by' => $w->google_verified_by]]);
    }

    public function decide(Request $r, int $id): JsonResponse
    {
        $this->guard($r, 'workshops');
        $d = $r->validate(['decision' => ['required', 'in:review,approve,reject,suspend'], 'note' => ['nullable', 'string', 'max:400']]);
        $w = $this->workshops->decide(Workshop::findOrFail($id), $d['decision'], $d['note'] ?? null, $r->user()->id);

        return response()->json(['data' => ['status' => $w->status, 'status_label' => MeCatalog::STATUS[$w->status]]]);
    }

    /** POST /admin/mecanicos/oficinas/{id}/propriedade — a equipe conferiu um documento que prova a propriedade (ou desfaz). */
    public function ownership(Request $r, int $id): JsonResponse
    {
        $this->guard($r, 'workshops');
        $d = $r->validate(['verified' => ['required', 'boolean'], 'evidence' => ['required', 'string', 'min:10', 'max:400']], ['evidence.required' => 'Descreva o que foi conferido. Isso fica na auditoria.', 'evidence.min' => 'Descreva o que foi conferido. Isso fica na auditoria.']);
        $w = Workshop::findOrFail($id);
        abort_if($d['verified'] && ! $w->google_place_id, 422, 'A oficina ainda não escolheu o próprio lugar no Google.');
        $w->update($d['verified'] ? ['google_state' => 'verified', 'google_verified_at' => now(), 'google_verified_by' => 'staff'] : ['google_state' => $w->google_place_id ? 'found' : 'none', 'google_verified_at' => null, 'google_verified_by' => null]);
        $this->log($r, 'ownership_decided', $w, $d);

        return response()->json(['data' => ['google_state' => $w->google_state]]);
    }

    public function deleteWorkshop(Request $r, int $id): JsonResponse
    {
        $this->guard($r, 'workshops');
        $this->workshops->delete(Workshop::findOrFail($id), $r->user()->id);

        return response()->json(['ok' => true]);
    }

    /** POST /admin/mecanicos/oficinas/{id}/destaque — a equipe liga depois de combinar e receber; nada é cobrado aqui. */
    public function feature(Request $r, int $id): JsonResponse
    {
        $this->guard($r, 'highlights');
        $until = $r->validate(['until' => ['present', 'nullable', 'date_format:Y-m-d', 'after:today']])['until'];
        $w = Workshop::findOrFail($id);
        $w->update(['featured_until' => $until ? "{$until} 23:59:59" : null]);
        $this->log($r, 'featured', $w, ['until' => $until]);

        return response()->json(['data' => ['featured_until' => $w->featured_until?->format('Y-m-d')]]);
    }

    // ------------------------------------------------------------------ especialidades e cidades

    public function categories(Request $r): JsonResponse
    {
        $this->guard($r, 'catalog');

        return response()->json(['data' => Category::withCount('workshops')->orderBy('position')->orderBy('name')->get()]);
    }

    public function saveCategory(Request $r, ?int $id = null): JsonResponse
    {
        $this->guard($r, 'catalog');
        $d = $r->validate(['name' => ['required', 'string', 'min:2', 'max:60'], 'icon' => ['required', Rule::in(MeCatalog::ICONS)], 'active' => ['nullable', 'boolean']]);
        $c = $id ? Category::findOrFail($id) : new Category(['position' => (int) Category::max('position') + 1]);
        $c->fill(['name' => MeCatalog::clean($d['name'], 60), 'icon' => $d['icon'], 'active' => $d['active'] ?? true]);
        if (! $id) {
            $base = MeCatalog::slug($d['name'], null);
            $c->slug = $base;
            for ($i = 2; Category::where('slug', $c->slug)->exists(); $i++) {
                $c->slug = substr($base, 0, 56)."-{$i}";
            }
        }
        $c->save();
        $this->log($r, 'category_saved', $c);

        return $this->categories($r)->setStatusCode($id ? 200 : 201);
    }

    public function orderCategories(Request $r): JsonResponse
    {
        $this->guard($r, 'catalog');
        $ids = $r->validate(['ids' => ['required', 'array', 'max:200'], 'ids.*' => ['integer']])['ids'];
        // Quem não veio na lista mantém a ordem atual, depois das que vieram
        $rest = Category::whereNotIn('id', $ids)->orderBy('position')->orderBy('name')->pluck('id')->all();
        foreach ([...$ids, ...$rest] as $i => $id) {
            Category::whereKey($id)->update(['position' => $i + 1]);
        }
        $this->log($r, 'categories_ordered');

        return $this->categories($r);
    }

    public function deleteCategory(Request $r, int $id): JsonResponse
    {
        $this->guard($r, 'catalog');
        $c = Category::findOrFail($id);
        abort_if($c->workshops()->exists() || Service::where('category_id', $id)->exists(), 409, 'Há oficinas ou serviços nesta especialidade. Desative em vez de apagar.');
        $this->log($r, 'category_deleted', $c, ['name' => $c->name]);
        $c->delete();

        return $this->categories($r);
    }

    public function cities(Request $r): JsonResponse
    {
        $this->guard($r, 'catalog');
        $n = Workshop::live()->selectRaw('municipality_id, count(*) as n')->groupBy('municipality_id')->pluck('n', 'municipality_id');

        return response()->json(['data' => City::with('municipality:id,name,uf,slug')->orderBy('position')->orderBy('id')->get()->map(fn ($c) => $c->only('id', 'municipality_id', 'intro', 'active', 'position') + ['name' => $c->municipality?->name, 'uf' => $c->municipality?->uf, 'slug' => $c->municipality?->slug, 'workshops' => (int) ($n[$c->municipality_id] ?? 0)])]);
    }

    public function saveCity(Request $r, ?int $id = null): JsonResponse
    {
        $this->guard($r, 'catalog');
        $d = $r->validate(['municipality_id' => [$id ? 'prohibited' : 'required', 'integer', 'exists:municipalities,id', Rule::unique('me_cities', 'municipality_id')], 'intro' => ['nullable', 'string', 'max:600'], 'active' => ['required', 'boolean'], 'position' => ['nullable', 'integer', 'between:0,999']],
            ['municipality_id.unique' => 'Esta cidade já está na lista.']);
        $c = $id ? City::findOrFail($id) : new City(['municipality_id' => $d['municipality_id']]);
        $c->fill(['intro' => MeCatalog::clean($d['intro'] ?? null, 600), 'active' => $d['active'], 'position' => $d['position'] ?? $c->position ?? (int) City::max('position') + 1])->save();
        $this->log($r, 'city_saved', $c);

        return $this->cities($r)->setStatusCode($id ? 200 : 201);
    }

    // ------------------------------------------------------------------ moderação

    /** GET /admin/mecanicos/conteudo/{fotos|videos|servicos|avaliacoes} — o mais novo primeiro. */
    public function content(Request $r, string $type): JsonResponse
    {
        $this->guard($r, 'moderation');
        $f = $r->validate(['q' => ['nullable', 'string', 'max:80'], 'hidden' => ['nullable', 'boolean']]);
        $model = ['fotos' => Photo::class, 'videos' => Video::class, 'servicos' => Service::class, 'avaliacoes' => Review::class][$type];
        $q = $model::query()->with($type === 'avaliacoes' ? ['workshop:id,name,slug', 'user:id,name'] : ($type === 'servicos' ? ['workshop:id,name,slug', 'category:id,name'] : ['workshop:id,name,slug']))->whereHas('workshop')
            ->when($f['q'] ?? null, fn ($x, $t) => $x->whereHas('workshop', fn ($w) => $w->whereLikeText('name', self::like($t))));
        if (! empty($f['hidden'])) {
            $type === 'avaliacoes' ? $q->where('status', 'hidden') : $q->where('hidden', true);
        }

        return self::page($q->orderByDesc('id')->paginate(24), fn ($x) => (match ($type) {
            'fotos' => MeView::photo($x) + ['kind_label' => MeCatalog::PHOTO_KINDS[$x->kind] ?? ''], 'videos' => MeView::video($x), 'servicos' => MeView::service($x), 'avaliacoes' => MeView::review($x) + ['hidden' => $x->status === 'hidden']
        }) + ['workshop' => $x->workshop->only('id', 'name', 'slug')]);
    }

    public function hide(Request $r, string $type, int $id, ReviewService $reviews): JsonResponse
    {
        $this->guard($r, 'moderation');
        $on = $r->validate(['on' => ['required', 'boolean']])['on'];
        if ($type === 'avaliacoes') {
            $x = Review::findOrFail($id);
            $x->update(['status' => $on ? 'hidden' : 'visible']);
            $reviews->recompute($x->workshop_id);
        } else {
            $x = ['fotos' => Photo::class, 'videos' => Video::class, 'servicos' => Service::class][$type]::findOrFail($id);
            $x->update(['hidden' => $on]);
        }
        $this->log($r, $on ? 'content_hidden' : 'content_shown', $x, ['type' => $type, 'workshop_id' => $x->workshop_id]);

        return response()->json(['data' => ['hidden' => $on]]);
    }

    public function reports(Request $r): JsonResponse
    {
        $this->guard($r, 'moderation');
        $s = $r->validate(['status' => ['nullable', 'in:open,accepted,dismissed']])['status'] ?? 'open';

        return self::page(Report::with('workshop:id,name,slug')->where('status', $s)->orderBy('id')->paginate(30), fn (Report $x) => $x->only('id', 'target', 'target_id', 'note', 'snapshot', 'status') + ['reason' => MeCatalog::REPORT_REASONS[$x->reason] ?? $x->reason,
            'workshop' => $x->workshop?->only('id', 'name', 'slug'), 'created_at' => $x->created_at?->toIso8601String()]);
    }

    public function decideReport(Request $r, int $id, ReviewService $reviews): JsonResponse
    {
        $this->guard($r, 'moderation');
        $reviews->decide(Report::where('status', 'open')->findOrFail($id), $r->validate(['accept' => ['required', 'boolean']])['accept'], $r->user()->id);

        return response()->json(['ok' => true]);
    }

    // ------------------------------------------------------------------ agendamentos e pessoas

    /** Sem nome, telefone, placa ou descrição: a equipe acompanha a operação, não o cliente. */
    public function bookings(Request $r): JsonResponse
    {
        $this->guard($r, 'bookings');
        $f = $r->validate(['status' => ['nullable', Rule::in(array_keys(MeCatalog::BOOKING_STATUS))], 'q' => ['nullable', 'string', 'max:80']]);
        $q = Booking::with('workshop:id,name,slug,timezone')->when($f['status'] ?? null, fn ($x, $s) => $x->where('status', $s))
            ->when($f['q'] ?? null, fn ($x, $t) => $x->where(fn ($w) => $w->where('code', strtoupper(trim($t)))->orWhereHas('workshop', fn ($y) => $y->whereLikeText('name', self::like($t)))));

        return self::page($q->orderByDesc('starts_at')->orderByDesc('id')->paginate(30), fn (Booking $b) => ['id' => $b->id, 'code' => $b->code, 'workshop' => $b->workshop?->only('id', 'name', 'slug'), 'service' => $b->service_name, 'status' => $b->status, 'status_label' => MeCatalog::BOOKING_STATUS[$b->status],
            'starts_at' => $b->starts_at->copy()->tz($b->workshop?->timezone ?? 'America/Sao_Paulo')->format('Y-m-d H:i'), 'source' => $b->source, 'sync_status' => $b->sync_status, 'closed_by' => $b->closed_by]);
    }

    /** GET /admin/mecanicos/usuarios?tipo=mecanicos|clientes|administradores */
    public function people(Request $r): JsonResponse
    {
        $this->guard($r, 'people');
        $f = $r->validate(['tipo' => ['nullable', 'in:mecanicos,clientes,administradores'], 'q' => ['nullable', 'string', 'max:80']]);
        $type = $f['tipo'] ?? 'mecanicos';
        $q = User::query()->when($f['q'] ?? null, fn ($x, $t) => $x->where(fn ($w) => $w->whereLikeText('name', self::like($t))->orWhereLikeText('email', self::like($t))));
        match ($type) {
            'mecanicos' => $q->whereIn('id', Member::where('status', 'active')->whereNotNull('user_id')->select('user_id')),
            'clientes' => $q->where(fn ($x) => $x->whereIn('id', Booking::whereNotNull('customer_user_id')->select('customer_user_id'))->orWhereIn('id', Review::select('user_id'))),
            'administradores' => $q->whereHas('roles', fn ($x) => $x->where('slug', RoleSlug::MechanicAdmin->value)),
        };
        $p = $q->orderBy('name')->orderBy('id')->paginate(30);
        $ids = collect($p->items())->pluck('id');
        $shops = $type === 'mecanicos' ? Member::with('workshop:id,name')->whereIn('user_id', $ids)->where('status', 'active')->get()->groupBy('user_id') : collect();
        $count = fn ($m, $col) => $type === 'clientes' ? $m::whereIn($col, $ids)->selectRaw("{$col} as u, count(*) as n")->groupBy($col)->pluck('n', 'u') : collect();
        [$bookings, $reviews] = [$count(Booking::class, 'customer_user_id'), $count(Review::class, 'user_id')];

        return self::page($p, fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'since' => $u->created_at?->format('Y-m-d'), 'bookings' => (int) ($bookings[$u->id] ?? 0), 'reviews' => (int) ($reviews[$u->id] ?? 0),
            'workshops' => ($shops[$u->id] ?? collect())->filter(fn ($m) => $m->workshop)->map(fn ($m) => ['id' => $m->workshop_id, 'name' => $m->workshop->name, 'role' => MeCatalog::MEMBER_ROLES[$m->role]])->values()]);
    }

    /** Só o superadministrador nomeia ou retira administradores do Mecânicos. */
    public function addAdmin(Request $r): JsonResponse
    {
        abort_unless($r->user()->isSuperAdmin(), 403);
        $email = mb_strtolower($r->validate(['email' => ['required', 'email', 'max:190']])['email']);
        $u = User::whereRaw('lower(email) = ?', [$email])->first();
        abort_unless((bool) $u, 422, 'Esta pessoa precisa entrar uma vez na Daquebrada com este e-mail.');
        $u->roles()->syncWithoutDetaching([Role::where('slug', RoleSlug::MechanicAdmin->value)->firstOrFail()->id]);
        $this->log($r, 'admin_added', $u);

        return response()->json(['ok' => true], 201);
    }

    public function removeAdmin(Request $r, int $id): JsonResponse
    {
        abort_unless($r->user()->isSuperAdmin(), 403);
        $u = User::findOrFail($id);
        $u->roles()->detach(Role::where('slug', RoleSlug::MechanicAdmin->value)->value('id'));
        $this->log($r, 'admin_removed', $u);

        return response()->json(['ok' => true]);
    }

    // ------------------------------------------------------------------ integrações, relatório e auditoria

    /** Situação das integrações, sem nenhuma chave nem conta. */
    public function integrations(Request $r, PlacesClient $places, GoogleAgenda $agenda, MeNotifier $notifier, WhatsAppGateway $whatsapp): JsonResponse
    {
        $this->guard($r, 'integrations');
        $since = now()->subDays(7);

        return response()->json(['data' => [
            'items' => [
                ['key' => 'login', 'name' => 'Login com Google', 'on' => (bool) config('services.google.client_id'), 'help' => 'Cliente OAuth em Chaves do Google.'],
                ['key' => 'map', 'name' => 'Mapa do Google', 'on' => (bool) config('services.google_maps.browser_key'), 'help' => 'Sem a chave de navegador, o site usa o OpenStreetMap e não mostra a nota do Google.'],
                ['key' => 'places', 'name' => 'Busca e nota do Google (Places API)', 'on' => $places->searchEnabled(), 'help' => 'Consultas cobradas pelo Google. O teto diário fica em MECANICOS_GOOGLE_DAILY_LIMIT.'],
                ['key' => 'calendar', 'name' => 'Google Agenda', 'on' => $agenda->enabled('calendar'), 'help' => 'Ative a Google Calendar API e inclua os escopos na tela de consentimento.'],
                ['key' => 'business', 'name' => 'Perfil da Empresa no Google', 'on' => $agenda->enabled('business'), 'help' => 'O Google precisa aprovar o acesso às APIs antes de ligar MECANICOS_BUSINESS_PROFILE_ENABLED.'],
                ['key' => 'email', 'name' => 'E-mail dos avisos', 'on' => $notifier->mailReady(), 'help' => 'Servidor de e-mail nas variáveis MAIL_ do servidor.'],
                ['key' => 'whatsapp', 'name' => 'WhatsApp automático', 'on' => $whatsapp->configured(), 'help' => 'Precisa de provedor oficial com modelos aprovados. O botão de conversa funciona sem isso.'],
            ],
            'places' => ['used_today' => $places->usedToday(), 'limit' => $places->limit()],
            'calendar' => ['connected' => GoogleConnection::where('purpose', 'calendar')->count(), 'reconnect' => GoogleConnection::where('purpose', 'calendar')->where('status', 'reconnect')->count(), 'pending' => Booking::where('sync_status', 'pending')->count(),
                'errors' => Booking::where('sync_status', 'error')->count(), 'conflicts' => Booking::where('sync_status', 'conflict')->count(), 'failures_7d' => DB::table('me_sync_logs')->where('ok', false)->where('created_at', '>=', $since)->count()],
            'notices_7d' => DB::table('me_notifications')->where('created_at', '>=', $since)->selectRaw('channel, status, count(*) as n')->groupBy('channel', 'status')->orderBy('channel')->get(),
        ]]);
    }

    /** GET /admin/mecanicos/relatorio.csv — oficinas com números dos últimos 30 dias. */
    public function report(Request $r): Response
    {
        $this->guard($r, 'reports');
        $from = now()->subDays(30);
        $m = DB::table('me_metrics')->where('day', '>=', $from->format('Y-m-d'))->selectRaw('workshop_id, sum(views) as views, sum(whatsapp) as whatsapp, sum(calls) as calls, sum(maps) as maps')->groupBy('workshop_id')->get()->keyBy('workshop_id');
        $b = Booking::where('created_at', '>=', $from)->selectRaw("workshop_id, count(*) as n, sum(case when status = 'done' then 1 else 0 end) as done")->groupBy('workshop_id')->get()->keyBy('workshop_id');
        // Célula que começa com sinal de fórmula é neutralizada
        $cell = fn ($v) => '"'.str_replace('"', '""', preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'{$v}" : (string) $v).'"';
        $lines = [implode(';', array_map($cell, ['Oficina', 'Cidade', 'UF', 'Bairro', 'Situação', 'Média interna', 'Avaliações', 'Visitas', 'WhatsApp', 'Ligações', 'Google Maps', 'Agendamentos', 'Concluídos']))];
        foreach (Workshop::with('municipality:id,name,uf')->orderBy('name')->lazy() as $w) {
            $x = $m[$w->id] ?? null;
            $lines[] = implode(';', array_map($cell, [$w->name, $w->municipality?->name, $w->municipality?->uf, $w->neighborhood, MeCatalog::STATUS[$w->status], $w->rating_avg === null ? '' : number_format($w->rating_avg / 100, 1, ',', ''), $w->rating_count,
                (int) ($x->views ?? 0), (int) ($x->whatsapp ?? 0), (int) ($x->calls ?? 0), (int) ($x->maps ?? 0), (int) ($b[$w->id]->n ?? 0), (int) ($b[$w->id]->done ?? 0)]));
        }
        $this->audit->log('mecanicos.report_exported', null, [], $r->user()->id);

        return response("\u{FEFF}".implode("\r\n", $lines), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="mecanicos-30-dias.csv"']);
    }

    public function audit(Request $r): JsonResponse
    {
        $this->guard($r, 'audit');
        $p = AuditLog::where('action', 'like', 'mecanicos.%')->orderByDesc('id')->paginate(40);
        $names = User::withTrashed()->whereIn('id', collect($p->items())->pluck('user_id')->filter())->pluck('name', 'id');

        return self::page($p, fn ($x) => ['id' => $x->id, 'action' => substr($x->action, 10), 'user' => $names[$x->user_id] ?? 'Sistema', 'subject_id' => $x->auditable_id, 'context' => $x->context, 'at' => $x->created_at?->toIso8601String()]);
    }
}
