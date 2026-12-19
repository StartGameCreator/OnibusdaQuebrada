<?php

namespace App\Domains\Marcenaria\Erp;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Marcenaria\Engine\EngineError;
use App\Domains\Marcenaria\Engine\Proposal;
use App\Domains\Marcenaria\Engine\Workforce;
use App\Domains\Marcenaria\Models\Crew;
use App\Domains\Marcenaria\Models\Delivery;
use App\Domains\Marcenaria\Models\Employee;
use App\Domains\Marcenaria\Models\EmployeeBonus;
use App\Domains\Marcenaria\Models\EmployeeDocument;
use App\Domains\Marcenaria\Models\ExpenseClaim;
use App\Domains\Marcenaria\Models\ProductionOperation;
use App\Domains\Marcenaria\Models\ProductionOrder;
use App\Domains\Marcenaria\Models\Project;
use App\Domains\Marcenaria\Models\ServiceTicket;
use App\Domains\Marcenaria\Models\TimeEntry;
use App\Domains\Marcenaria\Models\Training;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Domains\Marcenaria\Support\PrivateFiles;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Funcionários e colaboradores (ADR-081, seção 28). O acesso continua no vínculo do painel (`mc_workshop_members`, papéis e
 * perfis); aqui fica o cadastro de pessoas — inclusive terceirizados sem acesso —, horas por projeto e etapa (com aprovação),
 * produtividade, bonificações, despesas/reembolsos (lançados como contas a pagar pelo `FinanceService`), documentos e
 * treinamentos com validade, histórico de serviços e a conferência mensal para a folha. Custo/hora só aparece para quem
 * tem `costs.view` e nunca é inventado.
 */
class WorkforceService
{
    public function __construct(private readonly AuditLogger $audit) {}

    private const FROM_MEMBER_ROLE = ['owner' => 'admin', 'manager' => 'admin', 'designer' => 'designer', 'cutting_operator' => 'machine_operator', 'assembler' => 'assembler',
        'collaborator' => 'helper', 'salesperson' => 'salesperson', 'cashier' => 'cashier', 'finance' => 'admin', 'purchasing' => 'admin', 'driver' => 'driver'];

    private function fail(EngineError $e): never
    {
        throw new TrackingException($e->key, $e->getMessage(), 422);
    }

    public function find(int $ws, int $id): Employee
    {
        return Employee::where('workshop_id', $ws)->findOrFail($id);
    }

    /** Colaborador ligado a quem está logado (para apontar as próprias horas e despesas). */
    public function mine(WorkshopMember $m): ?Employee
    {
        return Employee::where('workshop_id', $m->workshop_id)->where('user_id', $m->user_id)->where('status', 'active')->first();
    }

    private function row(Employee $e, bool $costs, array $names = []): array
    {
        return ['id' => $e->id, 'code' => $e->code, 'name' => $e->name, 'kind' => $e->kind, 'job_role' => $e->job_role, 'job_role_label' => McCatalog::JOB_ROLES[$e->job_role] ?? $e->job_role,
            'user_id' => $e->user_id, 'user' => $names[$e->user_id] ?? null, 'document_masked' => $e->document_masked, 'email' => $e->email, 'phone' => $e->phone,
            'hired_on' => $e->hired_on?->toDateString(), 'terminated_on' => $e->terminated_on?->toDateString(), 'status' => $e->status, 'payroll_ref' => $e->payroll_ref, 'notes' => $e->notes]
            + ($costs ? ['hourly_cost_cents' => $e->hourly_cost_cents] : []);
    }

    private function names(int $ws): array
    {
        return WorkshopMember::where('workshop_id', $ws)->with('user:id,name')->get()->mapWithKeys(fn ($x) => [$x->user_id => $x->user?->name])->all();
    }

    public function list(WorkshopMember $m, array $f): array
    {
        $costs = $m->can('costs.view');
        $names = $this->names($m->workshop_id);
        $list = Employee::where('workshop_id', $m->workshop_id)->when($f['status'] ?? 'active', fn ($q, $s) => $s === 'all' ? $q : $q->where('status', $s))->orderBy('name')->get();
        $today = today()->toDateString();
        $soon = today()->addDays(30)->toDateString();
        $docs = EmployeeDocument::whereIn('employee_id', $list->pluck('id'))->whereNotNull('expires_on')->where('expires_on', '<=', $soon)->selectRaw('employee_id, min(expires_on) as e')->groupBy('employee_id')->pluck('e', 'employee_id');
        $trs = Training::whereIn('employee_id', $list->pluck('id'))->whereNotNull('expires_on')->where('expires_on', '<=', $soon)->selectRaw('employee_id, min(expires_on) as e')->groupBy('employee_id')->pluck('e', 'employee_id');
        $pending = TimeEntry::whereIn('employee_id', $list->pluck('id'))->where('status', 'pending')->selectRaw('employee_id, count(*) as n')->groupBy('employee_id')->pluck('n', 'employee_id');
        $unlinked = WorkshopMember::where('workshop_id', $m->workshop_id)->where('status', 'active')->whereNotIn('user_id', Employee::where('workshop_id', $m->workshop_id)->whereNotNull('user_id')->pluck('user_id'))->count();

        return ['employees' => $list->map(function ($e) use ($costs, $names, $docs, $trs, $pending, $today) {
            $exp = collect([$docs[$e->id] ?? null, $trs[$e->id] ?? null])->filter()->min();

            return $this->row($e, $costs, $names) + ['pending_hours' => (int) ($pending[$e->id] ?? 0), 'attention' => $exp ? Workforce::validity(substr((string) $exp, 0, 10), $today) : 'none'];
        })->values()->all(), 'members_without_record' => $unlinked];
    }

    public function save(WorkshopMember $m, ?int $id, array $d): Employee
    {
        $e = $id ? $this->find($m->workshop_id, $id) : new Employee(['workshop_id' => $m->workshop_id]);
        if (! empty($d['user_id'])) {
            if (! WorkshopMember::where('workshop_id', $m->workshop_id)->where('user_id', $d['user_id'])->exists()) {
                throw new TrackingException('not_member', 'Essa pessoa não tem acesso a esta marcenaria. Convide em Equipe primeiro.', 422);
            }
            if (Employee::where('workshop_id', $m->workshop_id)->where('user_id', $d['user_id'])->when($e->id, fn ($q) => $q->where('id', '!=', $e->id))->exists()) {
                throw new TrackingException('duplicate_user', 'Essa pessoa já tem cadastro de colaborador.', 422);
            }
        }
        if (array_key_exists('document', $d)) {
            $digits = preg_replace('/\D/', '', (string) $d['document']);
            if ($digits !== '' && ! ($masked = Proposal::maskDocument($digits))) {
                throw new TrackingException('bad_document', 'CPF ou CNPJ inválido.', 422);
            }
            $d['document'] = $digits ?: null;
            $d['document_masked'] = $digits ? $masked : null;
        }
        if (! $m->can('costs.view')) {
            unset($d['hourly_cost_cents']); // custo/hora é informação de custo
        }
        if (($d['status'] ?? null) === 'inactive' && empty($d['terminated_on']) && ! $e->terminated_on) {
            $d['terminated_on'] = today()->toDateString();
        }
        $e->fill(array_intersect_key($d, array_flip(['user_id', 'name', 'kind', 'job_role', 'document', 'document_masked', 'phone', 'email', 'hired_on', 'terminated_on', 'status',
            'hourly_cost_cents', 'payroll_ref', 'notes'])))->save();
        $this->audit->log('marcenaria.employee_saved', $e, array_values(array_diff(array_keys($d), ['document', 'phone'])), $m->user_id);

        return $e;
    }

    /** Cria cadastro para quem já tem acesso ao painel e ainda não tem ficha. */
    public function importMembers(WorkshopMember $m): int
    {
        $have = Employee::where('workshop_id', $m->workshop_id)->whereNotNull('user_id')->pluck('user_id');
        $n = 0;
        foreach (WorkshopMember::where('workshop_id', $m->workshop_id)->where('status', 'active')->whereNotIn('user_id', $have)->with('user:id,name,email')->get() as $x) {
            Employee::create(['workshop_id' => $m->workshop_id, 'user_id' => $x->user_id, 'name' => $x->user?->name ?? "Usuário {$x->user_id}", 'email' => $x->user?->email,
                'kind' => 'staff', 'job_role' => self::FROM_MEMBER_ROLE[$x->role] ?? 'helper', 'status' => 'active']);
            $n++;
        }
        $this->audit->log('marcenaria.employees_imported', null, ['count' => $n], $m->user_id);

        return $n;
    }

    // ------------------------------------------------------------------ horas

    public function logTime(WorkshopMember $m, array $d): TimeEntry
    {
        $manage = $m->can('people.manage');
        $e = ! empty($d['employee_id']) ? $this->find($m->workshop_id, (int) $d['employee_id']) : ($this->mine($m) ?? throw new TrackingException('no_employee', 'Você ainda não tem ficha de colaborador. Peça à gestão.', 422));
        if ($e->user_id !== $m->user_id && ! $manage) {
            throw new TrackingException('forbidden', 'Só a gestão aponta horas de outra pessoa.', 403);
        }
        if ($e->status !== 'active') {
            throw new TrackingException('inactive', 'Colaborador inativo.', 422);
        }
        if ($d['work_date'] > today()->toDateString()) {
            throw new TrackingException('future_date', 'Não dá para apontar horas de um dia que ainda não chegou.', 422);
        }
        if (! $manage && $d['work_date'] < today()->subDays(7)->toDateString()) {
            throw new TrackingException('too_old', 'Apontamento com mais de 7 dias: peça à gestão.', 422);
        }
        if (! empty($d['project_id'])) {
            Project::where('workshop_id', $m->workshop_id)->findOrFail($d['project_id']);
        }
        if (! empty($d['production_order_id'])) {
            $po = ProductionOrder::where('workshop_id', $m->workshop_id)->findOrFail($d['production_order_id']);
            $d['project_id'] ??= $po->project_id;
        }
        try {
            if (! empty($d['started_at']) && ! empty($d['ended_at'])) {
                $d['minutes'] = Workforce::minutes($d['started_at'], $d['ended_at']);
                $same = TimeEntry::where('employee_id', $e->id)->whereDate('work_date', $d['work_date'])->where('status', '!=', 'rejected')->get()
                    ->map(fn ($t) => ['id' => $t->id, 'start' => $t->started_at, 'end' => $t->ended_at])->all();
                if (Workforce::overlaps($d['started_at'], $d['ended_at'], $same)) {
                    throw new TrackingException('overlap', 'Esse horário cruza com outro apontamento do mesmo dia.', 422);
                }
            }
        } catch (EngineError $x) {
            $this->fail($x);
        }
        if (empty($d['minutes']) || $d['minutes'] < 1 || $d['minutes'] > 960) {
            throw new TrackingException('bad_minutes', 'Informe início e fim, ou a duração (até 16 h).', 422);
        }
        $t = TimeEntry::create(['workshop_id' => $m->workshop_id, 'employee_id' => $e->id, 'project_id' => $d['project_id'] ?? null, 'production_order_id' => $d['production_order_id'] ?? null,
            'stage' => $d['stage'], 'work_date' => $d['work_date'], 'started_at' => $d['started_at'] ?? null, 'ended_at' => $d['ended_at'] ?? null, 'minutes' => (int) $d['minutes'],
            'note' => isset($d['note']) ? mb_substr($d['note'], 0, 300) : null, 'created_by' => $m->user_id]
            + ($manage && $e->user_id !== $m->user_id ? ['status' => 'approved', 'decided_by' => $m->user_id, 'decided_at' => now(), 'decision_note' => 'Lançado pela gestão'] : ['status' => 'pending']));
        $this->audit->log('marcenaria.time_logged', $t, ['employee' => $e->id, 'minutes' => $t->minutes, 'stage' => $t->stage], $m->user_id);

        return $t;
    }

    public function entries(WorkshopMember $m, array $f, bool $onlyMine = false): array
    {
        $mine = $onlyMine ? $this->mine($m) : null;
        if ($onlyMine && ! $mine) {
            return [];
        }
        $q = TimeEntry::where('workshop_id', $m->workshop_id)->when($mine, fn ($q) => $q->where('employee_id', $mine->id))
            ->when($f['employee_id'] ?? null, fn ($q, $v) => $q->where('employee_id', $v))->when($f['project_id'] ?? null, fn ($q, $v) => $q->where('project_id', $v))
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))->when($f['from'] ?? null, fn ($q, $v) => $q->whereDate('work_date', '>=', $v))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->whereDate('work_date', '<=', $v));
        $list = $q->orderByDesc('work_date')->orderByDesc('id')->limit(500)->get();
        $emps = Employee::whereIn('id', $list->pluck('employee_id'))->pluck('name', 'id');
        $projects = Project::whereIn('id', $list->pluck('project_id')->filter())->pluck('title', 'id');

        return $list->map(fn ($t) => ['id' => $t->id, 'employee_id' => $t->employee_id, 'employee' => $emps[$t->employee_id] ?? null, 'project_id' => $t->project_id, 'project' => $projects[$t->project_id] ?? null,
            'stage' => $t->stage, 'stage_label' => McCatalog::WORK_STAGES[$t->stage] ?? $t->stage, 'work_date' => $t->work_date?->toDateString(), 'started_at' => $t->started_at ? substr($t->started_at, 0, 5) : null,
            'ended_at' => $t->ended_at ? substr($t->ended_at, 0, 5) : null, 'minutes' => $t->minutes, 'note' => $t->note, 'status' => $t->status, 'decision_note' => $t->decision_note])->values()->all();
    }

    public function decide(WorkshopMember $m, array $ids, bool $approve, ?string $note): int
    {
        if (! $approve && trim((string) $note) === '') {
            throw new TrackingException('reason_required', 'Diga por que o apontamento foi recusado.', 422);
        }
        $mine = $this->mine($m);
        $q = TimeEntry::where('workshop_id', $m->workshop_id)->whereIn('id', $ids)->where('status', 'pending')->when($mine, fn ($q) => $q->where('employee_id', '!=', $mine->id)); // ninguém aprova as próprias horas
        $n = $q->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $m->user_id, 'decided_at' => now(), 'decision_note' => $note ? mb_substr($note, 0, 300) : null]);
        $this->audit->log('marcenaria.time_decided', null, ['ids' => $ids, 'approve' => $approve, 'count' => $n], $m->user_id);

        return $n;
    }

    public function deleteEntry(WorkshopMember $m, int $id): void
    {
        $t = TimeEntry::where('workshop_id', $m->workshop_id)->findOrFail($id);
        $own = ($mine = $this->mine($m)) && $mine->id === $t->employee_id;
        if ($t->status !== 'pending' || (! $own && ! $m->can('people.manage'))) {
            throw new TrackingException('locked', 'Só dá para apagar apontamento pendente (o seu, ou pela gestão).', 409);
        }
        $t->delete();
        $this->audit->log('marcenaria.time_deleted', null, ['id' => $id], $m->user_id);
    }

    // ------------------------------------------------------------------ produtividade e histórico

    /** Horas aprovadas, etapas do PCP concluídas, entregas, chamados e vendas por pessoa no período. Sem ranking automático. */
    public function productivity(WorkshopMember $m, string $from, string $to): array
    {
        $ws = $m->workshop_id;
        $cfg = app(PcpService::class)->settings($ws);
        $available = Workforce::available($from, $to, array_map('intval', $cfg['workdays']), (int) $cfg['day_minutes']);
        $emps = Employee::where('workshop_id', $ws)->where('status', 'active')->orderBy('name')->get();
        $mins = TimeEntry::where('workshop_id', $ws)->where('status', 'approved')->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)->selectRaw('employee_id, stage, sum(minutes) as m')->groupBy('employee_id', 'stage')->get()->groupBy('employee_id');
        $ops = ProductionOperation::where('workshop_id', $ws)->where('status', 'done')->whereBetween('finished_at', [$from, $to.' 23:59:59'])->whereNotNull('assigned_user_id')
            ->selectRaw('assigned_user_id as u, count(*) as n, sum(actual_minutes) as m')->groupBy('assigned_user_id')->get()->keyBy('u');
        $crews = Crew::where('workshop_id', $ws)->get();
        $deliv = Delivery::where('workshop_id', $ws)->where('status', 'completed')->whereBetween('completed_at', [$from, $to.' 23:59:59'])->get(['id', 'crew_id', 'driver_user_id']);
        $tickets = ServiceTicket::where('workshop_id', $ws)->whereNotNull('resolved_at')->whereBetween('resolved_at', [$from, $to.' 23:59:59'])->whereNotNull('assigned_user_id')
            ->selectRaw('assigned_user_id as u, count(*) as n')->groupBy('assigned_user_id')->pluck('n', 'u');
        $sales = collect(app(FinanceService::class)->commissions($ws, $from, $to))->keyBy('user_id');
        $costs = $m->can('costs.view');

        $rows = $emps->map(function ($e) use ($mins, $ops, $crews, $deliv, $tickets, $sales, $available, $costs) {
            $by = collect($mins[$e->id] ?? [])->mapWithKeys(fn ($r) => [$r->stage => (int) $r->m]);
            $logged = (int) $by->sum();
            $u = $e->user_id;
            $myCrews = $u ? $crews->filter(fn ($c) => $c->leader_user_id === $u || in_array($u, $c->member_ids ?? [], true))->pluck('id')->all() : [];
            $s = $u ? ($sales[$u] ?? null) : null;

            return ['employee_id' => $e->id, 'name' => $e->name, 'job_role_label' => McCatalog::JOB_ROLES[$e->job_role] ?? $e->job_role, 'logged_minutes' => $logged,
                'by_stage' => $by->map(fn ($v, $k) => ['stage' => $k, 'label' => McCatalog::WORK_STAGES[$k] ?? $k, 'minutes' => $v])->values()->all(),
                'utilization_bp' => $e->kind === 'staff' ? Workforce::utilizationBp($logged, $available) : null,
                'pcp_operations' => $u ? (int) ($ops[$u]->n ?? 0) : 0, 'pcp_minutes' => $u ? (int) ($ops[$u]->m ?? 0) : 0,
                'deliveries' => $u ? $deliv->filter(fn ($d) => $d->driver_user_id === $u || in_array($d->crew_id, $myCrews, true))->count() : 0,
                'tickets_resolved' => $u ? (int) ($tickets[$u] ?? 0) : 0,
                'sales_count' => $s ? $s['pos_count'] + $s['orders_count'] : 0, 'sales_cents' => $s ? $s['pos_cents'] + $s['orders_cents'] : 0]
                + ($costs ? ['labor_cost_cents' => Workforce::laborCost($logged, $e->hourly_cost_cents)] : []);
        })->values()->all();

        return ['from' => $from, 'to' => $to, 'available_minutes' => $available, 'rows' => $rows,
            'note' => 'Horas = apontamentos aprovados. Etapas do PCP contam o tempo apontado na fábrica. Ocupação = horas apontadas ÷ jornada da marcenaria (só para quem é da casa).'];
    }

    public function show(WorkshopMember $m, int $id): array
    {
        $e = $this->find($m->workshop_id, $id);
        $costs = $m->can('costs.view');
        $today = today()->toDateString();
        $u = $e->user_id;
        $crewIds = $u ? Crew::where('workshop_id', $m->workshop_id)->get()->filter(fn ($c) => $c->leader_user_id === $u || in_array($u, $c->member_ids ?? [], true))->pluck('id') : collect();
        $upcoming = $u ? Delivery::where('workshop_id', $m->workshop_id)->whereIn('status', ['scheduled', 'loading', 'in_transit', 'on_site'])
            ->where(fn ($q) => $q->where('driver_user_id', $u)->orWhereIn('crew_id', $crewIds))->orderBy('scheduled_start')->limit(20)->get(['id', 'code', 'kind', 'status', 'scheduled_start']) : collect();
        $history = collect();
        if ($u) {
            $history = $history->merge(ProductionOperation::where('workshop_id', $m->workshop_id)->where('assigned_user_id', $u)->where('status', 'done')->orderByDesc('finished_at')->limit(20)
                ->get(['id', 'name', 'production_order_id', 'finished_at', 'actual_minutes'])->map(fn ($o) => ['kind' => 'pcp', 'label' => $o->name, 'ref' => ProductionOrder::whereKey($o->production_order_id)->value('code'),
                    'at' => $o->finished_at?->toIso8601String(), 'minutes' => $o->actual_minutes]))
                ->merge(Delivery::where('workshop_id', $m->workshop_id)->where('status', 'completed')->where(fn ($q) => $q->where('driver_user_id', $u)->orWhereIn('crew_id', $crewIds))
                    ->orderByDesc('completed_at')->limit(20)->get()->map(fn ($d) => ['kind' => 'delivery', 'label' => McCatalog::DELIVERY_KINDS[$d->kind] ?? $d->kind, 'ref' => $d->code, 'at' => $d->completed_at?->toIso8601String(), 'minutes' => $d->labor_minutes]))
                ->merge(ServiceTicket::where('workshop_id', $m->workshop_id)->where('assigned_user_id', $u)->whereNotNull('resolved_at')->orderByDesc('resolved_at')->limit(20)
                    ->get()->map(fn ($t) => ['kind' => 'ticket', 'label' => McCatalog::SERVICE_CATEGORIES[$t->category] ?? $t->category, 'ref' => $t->code, 'at' => $t->resolved_at?->toIso8601String(), 'minutes' => $t->labor_minutes]));
        }

        return $this->row($e, $costs, $this->names($m->workshop_id)) + [
            'entries' => $this->entries($m, ['employee_id' => $e->id, 'from' => today()->subDays(60)->toDateString()]),
            'bonuses' => EmployeeBonus::where('employee_id', $e->id)->orderByDesc('month')->orderByDesc('id')->get()->map(fn ($b) => $b->only(['id', 'kind', 'description', 'amount_cents', 'month', 'status', 'transaction_id']))->all(),
            'claims' => $this->claimsOf($m->workshop_id, ['employee_id' => $e->id]),
            'documents' => EmployeeDocument::where('employee_id', $e->id)->orderByDesc('id')->get()->map(fn ($d) => ['id' => $d->id, 'kind' => $d->kind, 'name' => $d->name, 'expires_on' => $d->expires_on?->toDateString(),
                'validity' => Workforce::validity($d->expires_on?->toDateString(), $today)])->all(),
            'trainings' => Training::where('employee_id', $e->id)->orderByDesc('completed_on')->get()->map(fn ($t) => ['id' => $t->id, 'title' => $t->title, 'provider' => $t->provider, 'completed_on' => $t->completed_on?->toDateString(),
                'expires_on' => $t->expires_on?->toDateString(), 'hours' => $t->hours, 'validity' => Workforce::validity($t->expires_on?->toDateString(), $today)])->all(),
            'agenda' => $upcoming->map(fn ($d) => ['id' => $d->id, 'code' => $d->code, 'kind_label' => McCatalog::DELIVERY_KINDS[$d->kind] ?? $d->kind, 'status' => $d->status, 'at' => $d->scheduled_start?->toIso8601String()])->values()->all(),
            'history' => $history->sortByDesc('at')->take(30)->values()->all()];
    }

    // ------------------------------------------------------------------ bonificações

    public function addBonus(WorkshopMember $m, int $id, array $d): EmployeeBonus
    {
        $e = $this->find($m->workshop_id, $id);
        $b = EmployeeBonus::create(['workshop_id' => $m->workshop_id, 'employee_id' => $e->id, 'kind' => $d['kind'] ?? 'bonus', 'description' => mb_substr($d['description'], 0, 200),
            'amount_cents' => (int) $d['amount_cents'], 'month' => $d['month'], 'status' => 'approved', 'created_by' => $m->user_id, 'approved_by' => $m->user_id]);
        $this->audit->log('marcenaria.bonus_created', $b, ['employee' => $e->id, 'amount' => $b->amount_cents], $m->user_id);

        return $b;
    }

    /** Lança como conta a pagar (financeiro). Quem lança precisa de finance.manage (checado no controller). */
    public function postBonus(WorkshopMember $m, int $bonusId, string $dueOn): EmployeeBonus
    {
        return DB::transaction(function () use ($m, $bonusId, $dueOn) {
            $b = EmployeeBonus::where('workshop_id', $m->workshop_id)->lockForUpdate()->findOrFail($bonusId);
            if ($b->status !== 'approved') {
                throw new TrackingException('bad_status', 'Só bonificação aprovada e ainda não lançada.', 409);
            }
            $e = Employee::findOrFail($b->employee_id);
            $ids = app(FinanceService::class)->create($m, ['kind' => 'payable', 'description' => mb_substr(($b->kind === 'commission' ? 'Comissão' : 'Bonificação')." {$b->month} — {$e->name}: {$b->description}", 0, 200),
                'amount_cents' => $b->amount_cents, 'due_on' => $dueOn, 'counterparty' => $e->name, 'competence_on' => $b->month.'-01', 'installments' => 1]);
            $b->update(['status' => 'posted', 'transaction_id' => $ids[0]]);
            $this->audit->log('marcenaria.bonus_posted', $b, ['tx' => $ids[0]], $m->user_id);

            return $b;
        });
    }

    public function cancelBonus(WorkshopMember $m, int $bonusId): void
    {
        $b = EmployeeBonus::where('workshop_id', $m->workshop_id)->findOrFail($bonusId);
        if ($b->status === 'posted') {
            throw new TrackingException('posted', 'Já lançada no financeiro: estorne/cancele o título lá.', 409);
        }
        $b->update(['status' => 'cancelled']);
        $this->audit->log('marcenaria.bonus_cancelled', $b, [], $m->user_id);
    }

    // ------------------------------------------------------------------ despesas e reembolsos

    public function claimsOf(int $ws, array $f): array
    {
        $list = ExpenseClaim::where('workshop_id', $ws)->when($f['employee_id'] ?? null, fn ($q, $v) => $q->where('employee_id', $v))->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->orderByDesc('spent_on')->orderByDesc('id')->limit(300)->get();
        $emps = Employee::whereIn('id', $list->pluck('employee_id'))->pluck('name', 'id');
        $projects = Project::whereIn('id', $list->pluck('project_id')->filter())->pluck('title', 'id');

        return $list->map(fn ($c) => ['id' => $c->id, 'employee_id' => $c->employee_id, 'employee' => $emps[$c->employee_id] ?? null, 'category' => $c->category, 'category_label' => McCatalog::EXPENSE_CATEGORIES[$c->category] ?? $c->category,
            'description' => $c->description, 'amount_cents' => $c->amount_cents, 'spent_on' => $c->spent_on?->toDateString(), 'project' => $projects[$c->project_id] ?? null, 'has_receipt' => (bool) $c->receipt_path,
            'status' => $c->status, 'decision_note' => $c->decision_note, 'transaction_id' => $c->transaction_id])->values()->all();
    }

    public function submitClaim(WorkshopMember $m, array $d, ?UploadedFile $receipt): ExpenseClaim
    {
        $e = ! empty($d['employee_id']) ? $this->find($m->workshop_id, (int) $d['employee_id']) : ($this->mine($m) ?? throw new TrackingException('no_employee', 'Você ainda não tem ficha de colaborador. Peça à gestão.', 422));
        if ($e->user_id !== $m->user_id && ! $m->can('people.manage')) {
            throw new TrackingException('forbidden', 'Só a gestão lança despesa de outra pessoa.', 403);
        }
        if ($d['spent_on'] > today()->toDateString()) {
            throw new TrackingException('future_date', 'Data da despesa no futuro.', 422);
        }
        if (! empty($d['project_id'])) {
            Project::where('workshop_id', $m->workshop_id)->findOrFail($d['project_id']);
        }
        $file = $receipt ? PrivateFiles::put($receipt, "marcenaria-pessoas/{$m->workshop_id}/recibos", Str::uuid().'.'.strtolower($receipt->getClientOriginalExtension() ?: 'bin')) : null;
        $c = ExpenseClaim::create(['workshop_id' => $m->workshop_id, 'employee_id' => $e->id, 'project_id' => $d['project_id'] ?? null, 'category' => $d['category'], 'description' => mb_substr($d['description'], 0, 200),
            'amount_cents' => (int) $d['amount_cents'], 'spent_on' => $d['spent_on'], 'receipt_disk' => $file['disk'] ?? null, 'receipt_path' => $file['path'] ?? null, 'created_by' => $m->user_id]);
        $this->audit->log('marcenaria.expense_submitted', $c, ['amount' => $c->amount_cents], $m->user_id);

        return $c;
    }

    public function decideClaim(WorkshopMember $m, int $id, bool $approve, ?string $note): ExpenseClaim
    {
        $c = ExpenseClaim::where('workshop_id', $m->workshop_id)->findOrFail($id);
        if ($c->status !== 'submitted') {
            throw new TrackingException('bad_status', 'Despesa já analisada.', 409);
        }
        if (($mine = $this->mine($m)) && $mine->id === $c->employee_id) {
            throw new TrackingException('own_claim', 'Ninguém aprova a própria despesa.', 403);
        }
        if (! $approve && trim((string) $note) === '') {
            throw new TrackingException('reason_required', 'Diga por que a despesa foi recusada.', 422);
        }
        $c->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $m->user_id, 'decided_at' => now(), 'decision_note' => $note ? mb_substr($note, 0, 300) : null]);
        $this->audit->log('marcenaria.expense_decided', $c, ['approve' => $approve], $m->user_id);

        return $c;
    }

    public function postClaim(WorkshopMember $m, int $id, string $dueOn): ExpenseClaim
    {
        return DB::transaction(function () use ($m, $id, $dueOn) {
            $c = ExpenseClaim::where('workshop_id', $m->workshop_id)->lockForUpdate()->findOrFail($id);
            if ($c->status !== 'approved') {
                throw new TrackingException('bad_status', 'Só despesa aprovada e ainda não lançada.', 409);
            }
            $e = Employee::findOrFail($c->employee_id);
            $ids = app(FinanceService::class)->create($m, ['kind' => 'payable', 'description' => mb_substr("Reembolso — {$e->name}: {$c->description}", 0, 200), 'amount_cents' => $c->amount_cents,
                'due_on' => $dueOn, 'counterparty' => $e->name, 'competence_on' => $c->spent_on->toDateString(), 'project_id' => $c->project_id, 'installments' => 1]);
            $c->update(['status' => 'posted', 'transaction_id' => $ids[0]]);
            $this->audit->log('marcenaria.expense_posted', $c, ['tx' => $ids[0]], $m->user_id);

            return $c;
        });
    }

    public function claimReceipt(WorkshopMember $m, int $id): ExpenseClaim
    {
        $c = ExpenseClaim::where('workshop_id', $m->workshop_id)->findOrFail($id);
        $own = ($mine = $this->mine($m)) && $mine->id === $c->employee_id;
        if (! $own && ! $m->can('people.view')) {
            throw new TrackingException('forbidden', 'Sem permissão.', 403);
        }
        if (! $c->receipt_path) {
            throw new TrackingException('no_receipt', 'Sem comprovante.', 404);
        }

        return $c;
    }

    // ------------------------------------------------------------------ documentos e treinamentos

    public function addDocument(WorkshopMember $m, int $id, array $d, UploadedFile $file): EmployeeDocument
    {
        $e = $this->find($m->workshop_id, $id);
        $ext = strtolower($file->getClientOriginalExtension() ?: 'bin');
        $f = PrivateFiles::put($file, "marcenaria-pessoas/{$m->workshop_id}/{$e->id}", Str::uuid().'.'.$ext);
        $doc = EmployeeDocument::create(['workshop_id' => $m->workshop_id, 'employee_id' => $e->id, 'kind' => $d['kind'], 'name' => mb_substr($d['name'] ?? $file->getClientOriginalName(), 0, 120),
            'disk' => $f['disk'], 'path' => $f['path'], 'mime' => mb_substr((string) $file->getMimeType(), 0, 60), 'bytes' => (int) $file->getSize(), 'expires_on' => $d['expires_on'] ?? null,
            'uploaded_by' => $m->user_id, 'created_at' => now()]);
        $this->audit->log('marcenaria.employee_document', $doc, ['employee' => $e->id, 'kind' => $doc->kind], $m->user_id);

        return $doc;
    }

    public function deleteDocument(WorkshopMember $m, int $docId): void
    {
        $d = EmployeeDocument::where('workshop_id', $m->workshop_id)->findOrFail($docId);
        PrivateFiles::delete($d->disk, $d->path);
        $d->delete();
        $this->audit->log('marcenaria.employee_document_deleted', null, ['id' => $docId, 'employee' => $d->employee_id], $m->user_id);
    }

    public function addTraining(WorkshopMember $m, int $id, array $d): Training
    {
        $e = $this->find($m->workshop_id, $id);
        $t = Training::create(['workshop_id' => $m->workshop_id, 'employee_id' => $e->id, 'created_by' => $m->user_id] + array_intersect_key($d, array_flip(['title', 'provider', 'completed_on', 'expires_on', 'hours', 'notes'])));
        $this->audit->log('marcenaria.training_added', $t, ['employee' => $e->id], $m->user_id);

        return $t;
    }

    public function deleteTraining(WorkshopMember $m, int $tid): void
    {
        Training::where('workshop_id', $m->workshop_id)->findOrFail($tid)->delete();
        $this->audit->log('marcenaria.training_deleted', null, ['id' => $tid], $m->user_id);
    }

    // ------------------------------------------------------------------ folha (conferência; integração futura)

    public function payroll(WorkshopMember $m, string $month): array
    {
        $from = $month.'-01';
        $to = date('Y-m-t', strtotime($from));
        $emps = Employee::where('workshop_id', $m->workshop_id)->where(fn ($q) => $q->where('status', 'active')->orWhere('terminated_on', '>=', $from))->orderBy('name')->get();
        $mins = TimeEntry::where('workshop_id', $m->workshop_id)->where('status', 'approved')->whereBetween('work_date', [$from, $to])->selectRaw('employee_id, sum(minutes) as m')->groupBy('employee_id')->pluck('m', 'employee_id');
        $bon = EmployeeBonus::where('workshop_id', $m->workshop_id)->where('month', $month)->whereIn('status', ['approved', 'posted'])->selectRaw('employee_id, sum(amount_cents) as s')->groupBy('employee_id')->pluck('s', 'employee_id');
        $reimb = ExpenseClaim::where('workshop_id', $m->workshop_id)->whereIn('status', ['approved', 'posted'])->whereBetween('spent_on', [$from, $to])->selectRaw('employee_id, sum(amount_cents) as s')->groupBy('employee_id')->pluck('s', 'employee_id');
        $pending = TimeEntry::where('workshop_id', $m->workshop_id)->where('status', 'pending')->whereBetween('work_date', [$from, $to])->count();
        $rows = $emps->map(fn ($e) => ['employee_id' => $e->id, 'name' => $e->name, 'kind' => $e->kind, 'payroll_ref' => $e->payroll_ref, 'document_masked' => $e->document_masked,
            'minutes' => (int) ($mins[$e->id] ?? 0), 'bonus_cents' => (int) ($bon[$e->id] ?? 0), 'reimbursement_cents' => (int) ($reimb[$e->id] ?? 0)])->values()->all();

        return ['month' => $month, 'rows' => $rows, 'pending_entries' => $pending, 'csv' => Workforce::payrollCsv($month, $rows),
            'note' => 'Conferência para o contador ou o sistema de folha. Nada é enviado automaticamente; salário, encargos e descontos são calculados pela folha.'];
    }
}
