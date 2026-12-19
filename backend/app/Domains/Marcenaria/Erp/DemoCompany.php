<?php

namespace App\Domains\Marcenaria\Erp;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Models\Commission;
use App\Domains\Marcenaria\Models\Customer;
use App\Domains\Marcenaria\Models\Delivery;
use App\Domains\Marcenaria\Models\Employee;
use App\Domains\Marcenaria\Models\HardwareItem;
use App\Domains\Marcenaria\Models\Material;
use App\Domains\Marcenaria\Models\MaterialPrice;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\Payment;
use App\Domains\Marcenaria\Models\PosPayment;
use App\Domains\Marcenaria\Models\PosSale;
use App\Domains\Marcenaria\Models\PosSaleItem;
use App\Domains\Marcenaria\Models\Product;
use App\Domains\Marcenaria\Models\ProductionOperation;
use App\Domains\Marcenaria\Models\ProductionOrder;
use App\Domains\Marcenaria\Models\Project;
use App\Domains\Marcenaria\Models\ServiceTicket;
use App\Domains\Marcenaria\Models\TimeEntry;
use App\Domains\Marcenaria\Models\WorkCenter;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Services\CommerceService;
use App\Domains\Marcenaria\Services\OperationsService;
use App\Domains\Marcenaria\Services\ProductionService;
use App\Domains\Marcenaria\Services\ProjectService;
use App\Domains\Marcenaria\Services\WorkshopService;
use App\Domains\Marcenaria\Support\McCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Empresa demonstrativa fictícia (ADR-084, seção 46): "Marcenaria Exemplo (demo)", com equipe, clientes, catálogo,
 * projetos gerados pelo motor de verdade, orçamentos, pedidos em várias etapas, produção, balcão, financeiro, entregas,
 * assistência e pessoas — tudo pelos serviços do sistema, para treinar e testar.
 *
 * Regras: nomes, e-mails (@demo.daquebrada.local, que não recebe e-mail) e valores claramente fictícios; nenhum
 * pagamento real (pedidos "pagos" sem Payment, venda de balcão em dinheiro de demonstração); nenhum documento fiscal;
 * vitrine fica em rascunho (não aparece no marketplace). As pessoas fictícias NÃO têm senha (o login do ecossistema é
 * pela conta única): para entrar, ligue contas reais com --member=email:papel e --customer=email.
 * Cada etapa é isolada: se uma falhar, as outras seguem e a falha aparece no relatório.
 */
class DemoCompany
{
    public const SLUG_PREFIX = 'marcenaria-exemplo-demo';

    public const DOMAIN = 'demo.daquebrada.local';

    private array $warnings = [];

    private array $created = [];

    private Workshop $w;

    private User $owner;

    private WorkshopMember $om;

    /** @var array<string, User> */
    private array $team = [];

    /** @var array<int, User> */
    private array $clients = [];

    public function find(): ?Workshop
    {
        return Workshop::where('slug', 'like', self::SLUG_PREFIX.'%')->first();
    }

    /**
     * Apaga a empresa demo e as pessoas fictícias. Pedidos, pagamentos e comissões têm chave restritiva de propósito
     * (dados reais não somem por engano), então a demo apaga nessa ordem; o resto o banco cascateia pela marcenaria.
     */
    public function remove(): array
    {
        $n = 0;
        foreach (Workshop::where('slug', 'like', self::SLUG_PREFIX.'%')->get() as $w) {
            DB::transaction(function () use ($w) {
                Commission::where('workshop_id', $w->id)->delete();
                Payment::where('workshop_id', $w->id)->delete();
                Order::where('workshop_id', $w->id)->delete();
                Project::where('workshop_id', $w->id)->delete();
                WorkshopMember::where('workshop_id', $w->id)->delete(); // ninguém (nem conta real ligada à demo) fica com acesso
                $w->delete();
            });
            $n++;
        }
        $u = 0;
        foreach (User::where('email', 'like', '%@'.self::DOMAIN)->get() as $user) {
            try {
                DB::transaction(fn () => $user->delete());
                $u++;
            } catch (Throwable) {
                // ainda ligada a algo fora da demo: fica
            }
        }

        return ['workshops' => $n, 'users' => $u];
    }

    private function step(string $name, callable $fn): void
    {
        try {
            DB::transaction(fn () => $fn());
            $this->created[] = $name;
        } catch (Throwable $e) {
            $this->warnings[] = "{$name}: ".mb_substr($e->getMessage(), 0, 300);
        }
    }

    private function user(string $key, string $name, array &$people): User
    {
        $u = User::firstOrCreate(['email' => "{$key}@".self::DOMAIN], ['name' => $name, 'status' => 'active']);
        $people[] = ['name' => $name, 'email' => $u->email];

        return $u;
    }

    /** Liga contas REAIS (já cadastradas no ecossistema) à empresa demo, para entrar e testar cada papel. */
    public function attach(int $ws, array $members, ?string $customerEmail): array
    {
        $out = [];
        foreach ($members as $email => $role) {
            $u = User::where('email', $email)->first();
            if (! $u) {
                $out[] = "{$email}: conta não encontrada (entre uma vez no ecossistema antes)";

                continue;
            }
            if (! isset(McCatalog::MEMBER_ROLES[$role])) {
                $out[] = "{$email}: papel desconhecido \"{$role}\"";

                continue;
            }
            WorkshopMember::updateOrCreate(['workshop_id' => $ws, 'user_id' => $u->id], ['role' => $role, 'status' => 'active']);
            $out[] = "{$email}: entra como ".(McCatalog::MEMBER_ROLES[$role] ?? $role);
        }
        if ($customerEmail) {
            $u = User::where('email', $customerEmail)->first();
            $fake = User::where('email', 'cliente1@'.self::DOMAIN)->first();
            if (! $u || ! $fake) {
                $out[] = "{$customerEmail}: conta não encontrada";
            } else { // a conta real passa a ser a cliente "Carla" da demo: vê projetos, pedidos, contrato, portal e assistência
                foreach ([Project::class, Order::class] as $cls) {
                    $cls::where('workshop_id', $ws)->where('customer_user_id', $fake->id)->update(['customer_user_id' => $u->id]);
                }
                ServiceTicket::where('workshop_id', $ws)->where('customer_user_id', $fake->id)->update(['customer_user_id' => $u->id]);
                Customer::where('workshop_id', $ws)->where('user_id', $fake->id)->update(['user_id' => $u->id]);
                $out[] = "{$customerEmail}: é a cliente da cozinha (portal do cliente)";
            }
        }

        return $out;
    }

    /** @return array{workshop_id:int, people:array, created:array, warnings:array} */
    public function build(bool $publish = false): array
    {
        mt_srand(2026);
        $creds = [];
        $city = Municipality::where('name', 'Brasília')->first() ?? Municipality::query()->firstOrFail();
        $this->owner = $this->user('dono', 'Dono Exemplo (demo)', $creds);
        $this->w = app(WorkshopService::class)->create($this->owner, ['kind' => 'empresa', 'trade_name' => 'Marcenaria Exemplo (demo)', 'municipality_id' => $city->id]);
        $this->w->update(['tagline' => '[DEMONSTRAÇÃO] Móveis planejados sob medida', 'about' => '[DEMONSTRAÇÃO] Empresa fictícia para treinamento e testes. Nenhum dado é real.',
            'neighborhood' => 'Ceilândia', 'avg_production_days' => 25, 'status' => $publish ? 'active' : 'draft', 'accepting_orders' => false,
            'lat' => $this->w->lat ?? $city->center_lat, 'lng' => $this->w->lng ?? $city->center_lng]);
        $this->om = WorkshopMember::where('workshop_id', $this->w->id)->where('user_id', $this->owner->id)->firstOrFail();
        $this->om->setRelation('workshop', $this->w);
        $ws = $this->w->id;

        $this->step('Equipe (8 pessoas com papéis)', function () use (&$creds, $ws) {
            foreach ([['gerente', 'Gerente Exemplo', 'manager'], ['vendas', 'Vendedora Exemplo', 'salesperson'], ['caixa', 'Caixa Exemplo', 'cashier'], ['corte', 'Operador de Corte Exemplo', 'cutting_operator'],
                ['montador1', 'Montador Exemplo Um', 'assembler'], ['montador2', 'Montador Exemplo Dois', 'assembler'], ['motorista', 'Motorista Exemplo', 'driver'], ['financeiro', 'Financeiro Exemplo', 'finance']] as [$k, $n, $role]) {
                $u = $this->user($k, $n, $creds);
                WorkshopMember::updateOrCreate(['workshop_id' => $ws, 'user_id' => $u->id], ['role' => $role, 'status' => 'active']);
                $this->team[$k] = $u;
            }
        });

        $this->step('Clientes (5 com conta + 3 só no cadastro)', function () use (&$creds, $ws, $city) {
            foreach ([['cliente1', 'Carla Exemplo'], ['cliente2', 'Rafael Exemplo'], ['cliente3', 'Joana Exemplo'], ['cliente4', 'Marcos Exemplo'], ['cliente5', 'Lúcia Exemplo']] as $i => [$k, $n]) {
                $u = $this->user($k, $n, $creds);
                $this->clients[$i] = $u;
                Customer::create(['workshop_id' => $ws, 'user_id' => $u->id, 'name' => $n, 'email' => $u->email, 'municipality_id' => $city->id, 'neighborhood' => ['Ceilândia', 'Taguatinga', 'Samambaia', 'Águas Claras', 'Guará'][$i],
                    'source' => ['marketplace', 'instagram', 'indicacao', 'whatsapp', 'loja'][$i] ?? 'outro', 'person_type' => 'pf', 'notes' => '[DEMONSTRAÇÃO] cliente fictício']);
            }
            foreach (['Construtora Exemplo Ltda (demo)', 'Arquiteta Exemplo (demo)', 'Condomínio Exemplo (demo)'] as $n) {
                Customer::create(['workshop_id' => $ws, 'name' => $n, 'municipality_id' => $city->id, 'source' => 'indicacao', 'person_type' => str_contains($n, 'Ltda') ? 'pj' : 'pf', 'notes' => '[DEMONSTRAÇÃO] sem conta']);
            }
        });

        $this->step('Preços de chapas, fitas e ferragens (fictícios)', function () use ($ws) {
            foreach (['GEN-MDF18' => ['price_sheet_cents' => 28990], 'GEN-MDF15' => ['price_sheet_cents' => 25490], 'GEN-HDF6' => ['price_sheet_cents' => 9890],
                'GEN-FITA045' => ['price_m_cents' => 120], 'GEN-FITA1' => ['price_m_cents' => 190]] as $sku => $p) {
                $m = Material::whereNull('workshop_id')->where('sku', $sku)->first();
                if ($m) {
                    MaterialPrice::updateOrCreate(['material_id' => $m->id, 'workshop_id' => $ws], $p + ['available' => true, 'price_updated_at' => now()]);
                }
            }
            $prices = ['dobradica_35' => 1290, 'corredica_telescopica' => 3890, 'minifix' => 95, 'cavilha_8x30' => 8, 'suporte_prateleira' => 12, 'pe_nivelador' => 450, 'suporte_aereo' => 690,
                'tubo_cabideiro' => 2190, 'suporte_cabideiro' => 290, 'parafuso_35x14' => 3, 'parafuso_4x40' => 6, 'puxador' => 1490];
            foreach (HardwareItem::whereNull('workshop_id')->whereNotNull('engine_key')->get() as $h) {
                HardwareItem::updateOrCreate(['workshop_id' => $ws, 'sku' => 'DEMO-'.strtoupper((string) $h->engine_key)], ['name' => str_replace(' (genérica)', '', $h->name).' (demo)',
                    'category' => $h->category, 'engine_key' => $h->engine_key, 'unit_price_cents' => $prices[$h->engine_key] ?? 500, 'active' => true]);
            }
        });

        $this->step('Máquinas e postos (com custo/hora fictício)', function () use ($ws) {
            foreach ([['Seccionadora Exemplo', 'machine', 'beam_saw', 9500, 20], ['Coladeira de borda Exemplo', 'machine', 'edge_bander', 7200, 12], ['Furadeira múltipla Exemplo', 'machine', 'drill', 5400, null],
                ['Bancada de montagem', 'station', 'bench', 4500, null]] as [$n, $k, $t, $h, $kw]) {
                WorkCenter::create(['workshop_id' => $ws, 'kind' => $k, 'type' => isset(McCatalog::MACHINE_TYPES[$t]) ? $t : array_key_first(McCatalog::MACHINE_TYPES), 'name' => $n,
                    'hourly_cost_cents' => $h, 'power_kw' => $kw, 'daily_minutes' => 480, 'status' => 'active', 'preventive_every_hours' => $k === 'machine' ? 200 : null]);
            }
        });

        $this->step('Produtos do balcão e estoque', function () use ($ws) {
            $ops = app(OperationsService::class);
            foreach ([['Chapa MDF branco 18 mm (demo)', 'un', 34990, 28990, 'GEN-MDF18', 12, 4], ['Fita de borda branca 22 mm — metro (demo)', 'm', 250, 120, null, 300, 100],
                ['Dobradiça 35 mm com amortecedor (demo)', 'un', 1890, 1290, null, 60, 30], ['Corrediça telescópica 450 mm — par (demo)', 'un', 5490, 3890, null, 8, 10],
                ['Puxador alumínio 128 mm (demo)', 'un', 1990, 1490, null, 40, 15], ['Parafuso 4 × 40 — caixa 100 un (demo)', 'un', 1890, 990, null, 25, 5]] as $i => [$n, $unit, $price, $cost, $sku, $qty, $min]) {
                $p = Product::create(['workshop_id' => $ws, 'sku' => 'DEMO-P'.($i + 1), 'barcode' => '7890000'.str_pad((string) ($i + 1), 6, '0', STR_PAD_LEFT), 'kind' => 'product', 'name' => $n, 'unit' => $unit,
                    'cost_cents' => $cost, 'avg_cost_cents' => $cost, 'price_cents' => $price, 'min_stock' => $min, 'track_stock' => true, 'pos_visible' => true, 'active' => true,
                    'material_id' => $sku ? Material::whereNull('workshop_id')->where('sku', $sku)->value('id') : null]);
                $inv = $ops->move($ws, 'product', $p->id, 'in', $qty, 'Estoque inicial (demonstração)', $this->owner->id);
                $inv->update(['min_quantity' => $min, 'avg_cost_cents' => $cost]);
            }
        });

        $this->step('Conta bancária e despesas fixas (fictícias)', function () use ($ws) {
            $fin = app(FinanceService::class);
            $fin->setup($ws);
            $acc = $fin->saveAccount($this->om, null, ['kind' => 'bank', 'name' => 'Conta corrente (demo)', 'opening_balance_cents' => 1500000, 'opening_on' => today()->subMonths(3)->startOfMonth()->toDateString()]);
            foreach ([['Aluguel do galpão (demo)', 380000, 5], ['Energia elétrica (demo)', 92000, 12], ['Internet e telefone (demo)', 21000, 15]] as [$d, $v, $day]) {
                foreach ([2, 1, 0] as $back) {
                    $due = today()->subMonths($back)->day(min($day, 28))->toDateString();
                    $ids = $fin->create($this->om, ['kind' => 'payable', 'description' => $d, 'amount_cents' => $v, 'due_on' => $due, 'counterparty' => 'Fornecedor Exemplo (demo)', 'installments' => 1]);
                    if ($due < today()->toDateString()) {
                        $fin->settle($this->om, $ids[0], ['account_id' => $acc->id, 'cash_cents' => $v, 'on' => $due]);
                    }
                }
            }
        });

        // projetos de verdade pelo motor paramétrico
        $projects = [
            [0, 'Cozinha planejada — apto da Carla (demo)', 'cozinha', [['template' => 'base_cabinet', 'params' => ['width' => 800, 'height' => 720, 'depth' => 560, 'doors' => 2, 'shelves' => 1]],
                ['template' => 'base_cabinet', 'params' => ['width' => 600, 'height' => 720, 'depth' => 560, 'doors' => 1, 'shelves' => 1]], ['template' => 'wall_cabinet', 'params' => ['width' => 1200, 'height' => 700, 'depth' => 350, 'doors' => 2, 'shelves' => 1]]], 'completed'],
            [1, 'Guarda-roupa casal — Rafael (demo)', 'guarda_roupa', [['template' => 'wardrobe', 'params' => ['width' => 1800, 'height' => 2400, 'depth' => 580, 'bays' => 3]]], 'in_production'],
            [2, 'Estante do escritório — Joana (demo)', 'escritorio', [['template' => 'bookcase', 'params' => ['width' => 1200, 'height' => 1800, 'depth' => 350, 'columns' => 2]]], 'ready'],
            [3, 'Armário de lavanderia — Marcos (demo)', 'lavanderia', [['template' => 'wall_cabinet', 'params' => ['width' => 800, 'height' => 700, 'depth' => 350, 'doors' => 2, 'shelves' => 1]]], 'awaiting_payment'],
            [4, 'Painel e rack de TV — Lúcia (demo)', 'sala', [['template' => 'base_cabinet', 'params' => ['width' => 1000, 'height' => 500, 'depth' => 450, 'doors' => 2, 'shelves' => 0]]], 'quote'],
        ];
        $orders = [];
        foreach ($projects as [$ci, $title, $cat, $modules, $target]) {
            $this->step("Projeto, orçamento e pedido: {$title}", function () use ($ci, $title, $cat, $modules, $target, &$orders) {
                $client = $this->clients[$ci] ?? throw new \RuntimeException('cliente não criado');
                $ps = app(ProjectService::class);
                $prod = app(ProductionService::class);
                $p = $ps->create($this->w, $this->owner, ['title' => $title, 'category' => $cat, 'narrative' => '[DEMONSTRAÇÃO] projeto fictício']);
                $p->update(['customer_user_id' => $client->id, 'commercial_mode' => 'full']);
                $g = $ps->generate($p->fresh(), $this->owner, $modules);
                if (! ($g['result']['ok'] ?? false)) {
                    throw new \RuntimeException('motor recusou o projeto: '.json_encode($g['result']['errors'] ?? []));
                }
                $p = $p->fresh();
                $need = $prod->needs($p->currentVersion->snapshot['result']);
                $mat = fn (string $sku) => Material::whereNull('workshop_id')->where('sku', $sku)->value('id');
                $choices = ['edge' => []];
                foreach ($need['sheets'] as $usage) {
                    $th = (int) substr($usage, strrpos($usage, '_') + 1);
                    $choices[$usage] = $mat($th >= 17 ? 'GEN-MDF18' : ($th >= 12 ? 'GEN-MDF15' : 'GEN-HDF6'));
                }
                foreach ($need['edges'] as $th) {
                    $choices['edge'][$th] = $mat((float) $th < 0.7 ? 'GEN-FITA045' : 'GEN-FITA1');
                }
                $prod->setMaterials($p, $this->owner, $choices);
                $prod->plan($p->fresh(), $this->owner, []);
                $p = $p->fresh();
                $ps->validate($p, $this->owner, array_fill_keys(array_keys(McCatalog::VALIDATION_CHECKLIST), true));
                $commerce = app(CommerceService::class);
                $q = $commerce->createQuote($p->fresh(), $this->owner, ['commercial_mode' => 'full', 'margin_bp' => 3500, 'overhead_bp' => 1000, 'tax_bp' => 600,
                    'services' => [['kind' => 'labor', 'description' => 'Produção (demo)', 'quantity' => 1, 'unit' => 'serv', 'unit_price_cents' => 90000],
                        ['kind' => 'assembly', 'description' => 'Montagem no local (demo)', 'quantity' => 1, 'unit' => 'serv', 'unit_price_cents' => 45000],
                        ['kind' => 'transport', 'description' => 'Frete (demo)', 'quantity' => 1, 'unit' => 'serv', 'unit_price_cents' => 15000]],
                    'notes' => '[DEMONSTRAÇÃO] valores fictícios']);
                $commerce->sendQuote($q, $this->owner);
                if ($target === 'quote') {
                    return;
                }
                $o = $commerce->orderFromQuote($q->fresh(), $client->id, 'Endereço fictício de demonstração, 100', $this->owner->id);
                $o->update(['seller_user_id' => ($this->team['vendas'] ?? $this->owner)->id, 'channel' => ['marketplace', 'instagram', 'whatsapp', 'phone'][$ci % 4]]);
                if ($target !== 'awaiting_payment') {
                    // pagamento de DEMONSTRAÇÃO: sem Payment, sem Mercado Pago — só a etapa do pedido, com nota
                    foreach (array_slice(['paid', 'in_production', 'finishing', 'ready', 'in_transit', 'assembling', 'completed'], 0, array_search($target, ['paid', 'in_production', 'finishing', 'ready', 'in_transit', 'assembling', 'completed'], true) + 1) as $st) {
                        $commerce->moveOrder($o->fresh(), $st, $this->owner);
                    }
                    $daysAgo = ['completed' => 50, 'ready' => 25, 'in_production' => 12][$target] ?? 10;
                    Order::whereKey($o->id)->update(['paid_at' => now()->subDays($daysAgo)]); // [DEMONSTRAÇÃO] pagamento fictício — não houve cobrança real
                }
                $orders[$target] = $o->fresh();
            });
        }

        $this->step('Produção: etapas geradas e apontamentos', function () use ($ws) {
            $pcp = app(PcpService::class);
            $centers = WorkCenter::where('workshop_id', $ws)->pluck('id')->all();
            foreach (ProductionOrder::where('workshop_id', $ws)->get() as $po) {
                try {
                    $pcp->generate($this->om, $po->id, null);
                } catch (Throwable $e) {
                    $this->warnings[] = "Etapas da {$po->code}: ".$e->getMessage();

                    continue;
                }
                $ops = ProductionOperation::where('production_order_id', $po->id)->orderBy('position')->get();
                $done = $po->stage === 'ready' || $po->stage === 'delivered' ? $ops->count() : intdiv($ops->count(), 2);
                foreach ($ops->take($done) as $i => $op) {
                    $est = (int) ($op->estimated_minutes ?: 30);
                    $op->update(['status' => 'done', 'started_at' => now()->subDays(10 - min(9, $i))->setTime(8, 0), 'finished_at' => now()->subDays(10 - min(9, $i))->setTime(9, 0),
                        'actual_minutes' => max(5, (int) round($est * (0.85 + mt_rand(0, 40) / 100))), 'work_center_id' => $op->work_center_id ?? ($centers[$i % max(1, count($centers))] ?? null),
                        'assigned_user_id' => ($this->team['corte'] ?? $this->owner)->id]);
                }
                if (! $po->due_on) {
                    $po->update(['due_on' => today()->addDays($po->stage === 'ready' ? -1 : 6)->toDateString()]);
                }
            }
        });

        $this->step('Vendas de balcão (últimos 60 dias, em dinheiro de demonstração)', function () use ($ws) {
            $products = Product::where('workshop_id', $ws)->get();
            $def = ErpSetup::defaults($ws);
            for ($i = 0; $i < 24; $i++) {
                $when = now()->subDays(mt_rand(0, 59))->setTime(mt_rand(8, 17), mt_rand(0, 59));
                $items = $products->random(mt_rand(1, 3));
                $total = 0;
                $cost = 0;
                $lines = [];
                foreach ($items->values() as $pos => $p) {
                    $q = $p->unit === 'm' ? mt_rand(5, 30) : mt_rand(1, 4);
                    $lines[] = ['product_id' => $p->id, 'kind' => 'product', 'description' => $p->name, 'unit' => $p->unit, 'quantity' => $q, 'unit_price_cents' => $p->price_cents,
                        'gross_cents' => $p->price_cents * $q, 'discount_cents' => 0, 'total_cents' => $p->price_cents * $q, 'cost_cents' => $p->cost_cents * $q, 'position' => $pos];
                    $total += $p->price_cents * $q;
                    $cost += $p->cost_cents * $q;
                }
                $sale = PosSale::create(['workshop_id' => $ws, 'code' => 'VD-DEMO'.str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT), 'client_uuid' => (string) Str::uuid(), 'branch_id' => $def['branch']->id,
                    'seller_user_id' => ($this->team['vendas'] ?? $this->owner)->id, 'operator_user_id' => ($this->team['caixa'] ?? $this->owner)->id, 'status' => 'completed',
                    'gross_cents' => $total, 'subtotal_cents' => $total, 'discount_cents' => 0, 'surcharge_cents' => 0, 'total_cents' => $total, 'paid_cents' => $total, 'change_cents' => 0, 'receivable_cents' => 0,
                    'cost_cents' => $cost, 'notes' => '[DEMONSTRAÇÃO] venda fictícia', 'completed_at' => $when]);
                foreach ($lines as $l) {
                    PosSaleItem::create($l + ['sale_id' => $sale->id]);
                }
                PosPayment::create(['workshop_id' => $ws, 'sale_id' => $sale->id, 'method' => 'cash', 'amount_cents' => $total, 'status' => 'confirmed', 'confirmation' => 'operator', 'confirmed_at' => $when, 'confirmed_by' => $this->owner->id]);
                PosSale::whereKey($sale->id)->update(['created_at' => $when, 'updated_at' => $when]);
            }
        });

        $this->step('Entrega concluída, montagem agendada e chamado de assistência', function () use ($ws) {
            $log = app(LogisticsService::class);
            $crew = $log->saveCrew($this->om, null, ['name' => 'Equipe Exemplo', 'kind' => 'both', 'leader_user_id' => ($this->team['montador1'] ?? $this->owner)->id,
                'member_ids' => array_values(array_filter([($this->team['montador2'] ?? null)?->id])), 'external_members' => 'Ajudante terceirizado (demo)']);
            $veh = $log->saveVehicle($this->om, null, ['name' => 'Furgão Exemplo (demo)', 'plate' => 'DEM0A00', 'capacity_kg' => 800]);
            $done = Order::where('workshop_id', $ws)->where('status', 'completed')->first();
            if ($done) {
                $x = $log->schedule($this->om, ['order_id' => $done->id, 'kind' => 'both', 'scheduled_start' => now()->subDays(20)->setTime(8, 30)->toDateTimeString(), 'crew_id' => $crew->id, 'vehicle_id' => $veh->id]);
                Delivery::whereKey($x->id)->update(['status' => 'completed', 'departed_at' => now()->subDays(20)->setTime(8, 0), 'arrived_at' => now()->subDays(20)->setTime(9, 0),
                    'completed_at' => now()->subDays(20)->setTime(13, 0), 'received_by_name' => 'Carla Exemplo', 'customer_rating' => 5, 'labor_minutes' => 240,
                    'completion_term' => '[DEMONSTRAÇÃO] Termo de conclusão fictício.', 'completion_hash' => hash('sha256', 'demo-'.$x->id)]);
                app(ServiceDeskService::class)->openByCustomer($done->customer_user_id, $done->id, ['category' => 'hinge', 'description' => '[DEMONSTRAÇÃO] Porta do aéreo desregulou depois de uma semana.']);
            }
            $ready = Order::where('workshop_id', $ws)->where('status', 'ready')->first();
            if ($ready) {
                $log->schedule($this->om, ['order_id' => $ready->id, 'kind' => 'both', 'scheduled_start' => now()->addDays(2)->setTime(8, 30)->toDateTimeString(),
                    'scheduled_end' => now()->addDays(2)->setTime(12, 0)->toDateTimeString(), 'crew_id' => $crew->id, 'vehicle_id' => $veh->id, 'volumes' => [['description' => 'Caixas (demo)'], ['description' => 'Portas e frentes (demo)']]]);
            }
        });

        $this->step('Pessoas: fichas, custo/hora e horas da semana', function () use ($ws) {
            $wf = app(WorkforceService::class);
            $wf->importMembers($this->om);
            Employee::create(['workshop_id' => $ws, 'name' => 'Ajudante terceirizado (demo)', 'kind' => 'outsourced', 'job_role' => 'outsourced', 'status' => 'active', 'hourly_cost_cents' => 2500]);
            Employee::where('workshop_id', $ws)->whereNull('hourly_cost_cents')->get()->each(fn ($e) => $e->update(['hourly_cost_cents' => ['admin' => 6000, 'salesperson' => 3500, 'assembler' => 3200, 'machine_operator' => 3000, 'driver' => 2800, 'cashier' => 2600][$e->job_role] ?? 3000]));
            $proj = Project::where('workshop_id', $ws)->whereNotNull('current_version_id')->pluck('id')->all();
            foreach (Employee::where('workshop_id', $ws)->whereIn('job_role', ['assembler', 'driver', 'admin'])->get() as $e) {
                for ($d = 1; $d <= 5; $d++) {
                    TimeEntry::create(['workshop_id' => $ws, 'employee_id' => $e->id, 'project_id' => $proj ? $proj[$d % count($proj)] : null, 'stage' => $e->job_role === 'admin' ? 'design' : ($e->job_role === 'driver' ? 'delivery' : 'assembly'),
                        'work_date' => today()->subDays($d)->toDateString(), 'started_at' => '08:00', 'ended_at' => '12:00', 'minutes' => 240, 'status' => $d > 1 ? 'approved' : 'pending',
                        'decided_by' => $d > 1 ? $this->owner->id : null, 'decided_at' => $d > 1 ? now() : null, 'note' => '[DEMONSTRAÇÃO]', 'created_by' => $e->user_id ?? $this->owner->id]);
                }
            }
        });

        return ['workshop_id' => $ws, 'people' => $creds, 'created' => $this->created, 'warnings' => $this->warnings];
    }
}
