<?php

namespace Tests\Feature;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Models\ChartAccount;
use App\Domains\Marcenaria\Models\FinAccount;
use App\Domains\Marcenaria\Models\FinancialTransaction;
use App\Domains\Marcenaria\Models\FinMovement;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\Project;
use App\Domains\Marcenaria\Models\Workshop;
use Database\Seeders\MarcenariaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** ERP Fase 5A (ADR-078): financeiro, conciliação e custeio. Rodar no servidor: php artisan test --filter=ErpFinance */
class ErpFinanceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Workshop $w;

    private string $f;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->seed(MarcenariaSeeder::class);
        $city = Municipality::query()->firstOrFail()->id;
        $this->owner = User::factory()->create();
        Sanctum::actingAs($this->owner);
        $this->w = Workshop::findOrFail($this->postJson('/api/v1/marceneiro/vitrines', ['kind' => 'empresa', 'trade_name' => 'Oficina 5', 'municipality_id' => $city])->assertCreated()->json('data.id'));
        $this->f = "/api/v1/marceneiro/painel/{$this->w->id}/financeiro-erp";
    }

    private function chart(string $code): int
    {
        return ChartAccount::where('workshop_id', $this->w->id)->where('code', $code)->value('id');
    }

    private function account(string $name, int $opening = 0, string $kind = 'bank'): int
    {
        return $this->postJson("{$this->f}/contas", ['kind' => $kind, 'name' => $name, 'opening_balance_cents' => $opening, 'number_masked' => '0001-23456789'])->assertCreated()->json('data.id');
    }

    public function test_installments_partial_settlement_reversal_and_balances(): void
    {
        $this->getJson("{$this->f}/cadastros")->assertOk()->assertJsonPath('data.chart.0.code', '1.01');
        $bank = $this->account('Banco', 100000);
        $this->assertSame('…6789', FinAccount::find($bank)->number_masked); // nunca a conta inteira
        $ids = $this->postJson("{$this->f}/titulos", ['kind' => 'receivable', 'description' => 'Cozinha Carla', 'amount_cents' => 100000, 'installments' => 3, 'due_on' => today()->toDateString(),
            'chart_account_id' => $this->chart('1.01'), 'counterparty' => 'Carla'])->assertCreated()->json('data.ids');
        $this->assertSame([33334, 33333, 33333], FinancialTransaction::whereIn('id', $ids)->orderBy('id')->pluck('amount_cents')->map(fn ($v) => (int) $v)->all());
        $this->postJson("{$this->f}/titulos/{$ids[0]}/baixar", ['account_id' => $bank, 'cash_cents' => 40000])->assertStatus(422); // passa do saldo
        $this->postJson("{$this->f}/titulos/{$ids[0]}/baixar", ['account_id' => $bank, 'cash_cents' => 20000])->assertOk()->assertJsonPath('data.status', 'partial');
        $this->putJson("{$this->f}/titulos/{$ids[0]}", ['amount_cents' => 50000])->assertStatus(422); // com baixa não muda valor
        $this->postJson("{$this->f}/titulos/{$ids[0]}/baixar", ['account_id' => $bank, 'cash_cents' => 13534, 'interest_cents' => 200])->assertOk()->assertJsonPath('data.status', 'paid');
        $acc = collect($this->getJson("{$this->f}/cadastros")->json('data.accounts'))->firstWhere('id', $bank);
        $this->assertSame(100000 + 20000 + 13534, $acc['balance_cents']);
        $this->postJson("{$this->f}/titulos/{$ids[0]}/estornar", ['reason' => 'cheque devolvido'])->assertOk()->assertJsonPath('data.status', 'reversed');
        $this->assertSame(4, FinMovement::where('transaction_id', $ids[0])->count()); // 2 baixas + 2 estornos, nada apagado
        $acc = collect($this->getJson("{$this->f}/cadastros")->json('data.accounts'))->firstWhere('id', $bank);
        $this->assertSame(100000, $acc['balance_cents']);
        $this->postJson("{$this->f}/titulos/{$ids[1]}/cancelar", ['reason' => 'pedido desfeito'])->assertOk();
        $this->postJson("{$this->f}/titulos/{$ids[1]}/estornar", ['reason' => 'tentativa'])->assertStatus(409);
        $cash = $this->account('Caixa', 0, 'cash');
        $this->postJson("{$this->f}/transferencias", ['from_account_id' => $bank, 'to_account_id' => $cash, 'amount_cents' => 5000])->assertCreated();
        $accs = collect($this->getJson("{$this->f}/cadastros")->json('data.accounts'))->keyBy('id');
        $this->assertSame([95000, 5000], [$accs[$bank]['balance_cents'], $accs[$cash]['balance_cents']]);
        Sanctum::actingAs(User::factory()->create());
        $this->getJson("{$this->f}/titulos")->assertForbidden();
    }

    public function test_dre_recurrence_renegotiation_and_delinquency(): void
    {
        $this->getJson("{$this->f}/cadastros")->assertOk();
        $bank = $this->account('Banco');
        $day = today()->toDateString();
        $sale = $this->postJson("{$this->f}/titulos", ['kind' => 'receivable', 'description' => 'Venda', 'amount_cents' => 100000, 'due_on' => $day, 'chart_account_id' => $this->chart('1.01')])->json('data.ids.0');
        $this->postJson("{$this->f}/titulos", ['kind' => 'payable', 'description' => 'Chapas', 'amount_cents' => 40000, 'due_on' => $day, 'chart_account_id' => $this->chart('3.01')])->assertCreated();
        $this->postJson("{$this->f}/titulos", ['kind' => 'payable', 'description' => 'Aluguel', 'amount_cents' => 20000, 'due_on' => $day, 'chart_account_id' => $this->chart('4.01')])->assertCreated();
        $this->postJson("{$this->f}/titulos", ['kind' => 'receivable', 'description' => 'Sinal', 'amount_cents' => 50000, 'due_on' => $day, 'chart_account_id' => $this->chart('6.01')])->assertCreated();
        $q = '?from='.today()->startOfMonth()->toDateString().'&to='.today()->endOfMonth()->toDateString();
        $comp = $this->getJson("{$this->f}/dre{$q}&basis=competence")->assertOk()->json('data.result');
        $this->assertSame([100000, 40000, 60000, 40000], [$comp['net_revenue'], $comp['cost'], $comp['gross_profit'], $comp['result']]); // adiantamento fora do DRE
        $this->assertSame(0, $this->getJson("{$this->f}/dre{$q}&basis=cash")->json('data.result.net_revenue')); // nada recebido ainda
        $this->postJson("{$this->f}/titulos/{$sale}/baixar", ['account_id' => $bank, 'cash_cents' => 100000, 'on' => today()->toDateString()])->assertOk();
        $this->assertSame(100000, $this->getJson("{$this->f}/dre{$q}&basis=cash")->json('data.result.net_revenue'));
        $this->postJson("{$this->f}/recorrencias", ['kind' => 'payable', 'description' => 'Internet', 'amount_cents' => 9990, 'frequency' => 'monthly', 'next_on' => today()->toDateString(),
            'chart_account_id' => $this->chart('4.99')])->assertCreated();
        $n = FinancialTransaction::where('workshop_id', $this->w->id)->where('description', 'Internet')->count();
        $this->assertGreaterThanOrEqual(2, $n);
        $this->getJson("{$this->f}/cadastros")->assertOk(); // gerar de novo não duplica
        $this->assertSame($n, FinancialTransaction::where('workshop_id', $this->w->id)->where('description', 'Internet')->count());
        $late = [];
        foreach ([40, 70] as $d) {
            $late[] = $this->postJson("{$this->f}/titulos", ['kind' => 'receivable', 'description' => "Parcela {$d}", 'amount_cents' => 30000, 'due_on' => today()->subDays($d)->toDateString(), 'counterparty' => 'Pedro'])->json('data.ids.0');
        }
        $del = $this->getJson("{$this->f}/inadimplencia")->assertOk();
        $this->assertSame(['1_30' => 0, '31_60' => 30000, '61_90' => 30000, '90_plus' => 0], $del->json('data.aging.cents'));
        $r = $this->postJson("{$this->f}/renegociacoes", ['ids' => $late, 'installments' => 2, 'first_due_on' => today()->addDays(10)->toDateString(), 'new_total_cents' => 63000])->assertCreated();
        $this->assertSame(60000, $r->json('data.original_cents'));
        $this->assertSame(['renegotiated', 'renegotiated'], FinancialTransaction::whereIn('id', $late)->pluck('status')->all());
        $this->assertSame(0, $this->getJson("{$this->f}/inadimplencia")->json('data.aging.total_cents'));
    }

    public function test_ofx_and_mercadopago_import_reconcile_without_duplicates(): void
    {
        $this->getJson("{$this->f}/cadastros")->assertOk();
        $bank = $this->account('Banco');
        $pay = $this->postJson("{$this->f}/titulos", ['kind' => 'payable', 'description' => 'Madeireira boleto', 'amount_cents' => 15000, 'due_on' => '2026-12-15', 'counterparty' => 'Madeireira'])->json('data.ids.0');
        $ofx = '<OFX><BANKTRANLIST><STMTTRN><DTPOSTED>20261215<TRNAMT>-150.00<FITID>A1<NAME>MADEIREIRA</STMTTRN><STMTTRN><DTPOSTED>20261216<TRNAMT>-12.90<FITID>A2<MEMO>Tarifa pacote</STMTTRN></BANKTRANLIST></OFX>';
        $up = fn () => UploadedFile::fake()->createWithContent('extrato.ofx', $ofx);
        $this->post("{$this->f}/conciliacao/importar", ['account_id' => $bank, 'source' => 'ofx', 'file' => $up()], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.lines', 2);
        $this->post("{$this->f}/conciliacao/importar", ['account_id' => $bank, 'source' => 'ofx', 'file' => $up()], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.duplicates', 2);
        $lines = $this->getJson("{$this->f}/contas/{$bank}/conciliacao")->assertOk()->json('data');
        $this->assertSame($pay, $lines[0]['suggestions'][0]['id']);
        $this->postJson("{$this->f}/conciliacao/linhas/{$lines[0]['id']}", ['action' => 'match', 'transaction_id' => $pay])->assertOk();
        $this->assertSame('paid', FinancialTransaction::find($pay)->status);
        $this->postJson("{$this->f}/conciliacao/linhas/{$lines[1]['id']}", ['action' => 'create', 'chart_account_id' => $this->chart('5.02')])->assertOk();
        $this->postJson("{$this->f}/conciliacao/linhas/{$lines[1]['id']}", ['action' => 'ignore'])->assertStatus(409);
        $acc = collect($this->getJson("{$this->f}/cadastros")->json('data.accounts'))->firstWhere('id', $bank);
        $this->assertSame(-16290, $acc['balance_cents']);
        // Mercado Pago: título de venda bruto 100,00 conciliado pelo líquido 96,01 + tarifa 3,99
        $mp = $this->account('Mercado Pago', 0, 'mercadopago');
        $sale = $this->postJson("{$this->f}/titulos", ['kind' => 'receivable', 'description' => 'Venda Pix', 'amount_cents' => 10000, 'due_on' => '2026-12-15'])->json('data.ids.0');
        $csv = "DATE,SOURCE_ID,EXTERNAL_REFERENCE,RECORD_TYPE,DESCRIPTION,NET_CREDIT_AMOUNT,NET_DEBIT_AMOUNT,GROSS_AMOUNT,MP_FEE_AMOUNT\n2026-12-15T10:00:00-03:00,999,x,release,payment,96.01,0.00,100.00,-3.99\n";
        $this->post("{$this->f}/conciliacao/importar", ['account_id' => $mp, 'source' => 'mercadopago', 'file' => UploadedFile::fake()->createWithContent('mp.csv', $csv)], ['Accept' => 'application/json'])->assertCreated();
        $line = $this->getJson("{$this->f}/contas/{$mp}/conciliacao")->json('data.0');
        $this->postJson("{$this->f}/conciliacao/linhas/{$line['id']}", ['action' => 'match', 'transaction_id' => $sale])->assertOk();
        $this->assertSame('paid', FinancialTransaction::find($sale)->status);
        $this->assertSame(399, (int) FinancialTransaction::where('workshop_id', $this->w->id)->where('category', 'tarifas')->value('amount_cents'));
        $this->assertSame(9601, collect($this->getJson("{$this->f}/cadastros")->json('data.accounts'))->firstWhere('id', $mp)['balance_cents']);
    }

    public function test_project_costing_separates_margin_from_markup(): void
    {
        $p = Project::create(['code' => 'P'.random_int(100000, 999999), 'customer_user_id' => $this->owner->id, 'workshop_id' => $this->w->id, 'title' => 'Armário', 'status' => 'in_production']);
        Order::create(['code' => 'MC-'.random_int(100000, 999999), 'workshop_id' => $this->w->id, 'customer_user_id' => $this->owner->id, 'project_id' => $p->id, 'kind' => 'custom',
            'status' => 'paid', 'subtotal_cents' => 100000, 'total_cents' => 100000, 'paid_at' => now()]);
        $this->getJson("{$this->f}/cadastros")->assertOk();
        $this->postJson("{$this->f}/titulos", ['kind' => 'payable', 'description' => 'Frete', 'amount_cents' => 5000, 'due_on' => today()->toDateString(), 'chart_account_id' => $this->chart('3.06'), 'project_id' => $p->id])->assertCreated();
        $c = $this->getJson("{$this->f}/custeio/projetos/{$p->id}")->assertOk()->json('data');
        $this->assertSame(100000, $c['price']);
        $this->assertSame(5000, collect($c['rows'])->firstWhere('key', 'transport')['actual']);
        $this->assertEquals(95.0, $c['actual']['margin_pct']);
        $this->assertEquals(1900.0, $c['actual']['markup_pct']);
        $this->putJson("{$this->f}/custeio/configuracoes", ['overhead_bp' => 1000])->assertOk();
        $this->assertSame(500, collect($this->getJson("{$this->f}/custeio/projetos/{$p->id}")->json('data.rows'))->firstWhere('key', 'overhead')['actual']);
    }
}
