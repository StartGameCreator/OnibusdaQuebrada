<?php

namespace Tests\Feature;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Erp\ReportService;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\OrderItem;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Marcenaria\Models\WorkshopMember;
use Database\Seeders\MarcenariaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** ERP Fase 7B (ADR-083): relatórios gerenciais e exportação. Rodar no servidor: php artisan test --filter=ErpReports */
class ErpReportsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Workshop $w;

    private string $p;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->seed(MarcenariaSeeder::class);
        $city = Municipality::query()->firstOrFail()->id;
        $this->owner = User::factory()->create();
        Sanctum::actingAs($this->owner);
        $this->w = Workshop::findOrFail($this->postJson('/api/v1/marceneiro/vitrines', ['kind' => 'empresa', 'trade_name' => 'Oficina 7B', 'municipality_id' => $city])->assertCreated()->json('data.id'));
        $this->p = "/api/v1/marceneiro/painel/{$this->w->id}/relatorios-erp";
    }

    private function sale(int $cents, string $desc, string $channel = 'whatsapp'): Order
    {
        $o = Order::create(['code' => 'MC-'.random_int(100000, 999999), 'workshop_id' => $this->w->id, 'customer_user_id' => User::factory()->create(['name' => 'Cliente '.$desc])->id, 'kind' => 'custom',
            'status' => 'paid', 'subtotal_cents' => $cents, 'total_cents' => $cents, 'paid_at' => now(), 'channel' => $channel]);
        OrderItem::create(['order_id' => $o->id, 'kind' => 'custom', 'description' => $desc, 'quantity' => 1, 'unit_price_cents' => $cents, 'total_cents' => $cents]);

        return $o;
    }

    public function test_every_report_runs_for_the_owner(): void
    {
        $this->assertCount(count(ReportService::REPORTS), $this->getJson($this->p)->assertOk()->json('data'));
        $q = '?from='.today()->startOfMonth()->toDateString().'&to='.today()->toDateString();
        foreach (array_keys(ReportService::REPORTS) as $key) {
            $r = $this->getJson("{$this->p}/{$key}{$q}");
            $r->assertOk();
            $this->assertNotEmpty($r->json('data.columns'), $key);
        }
        $this->getJson("{$this->p}/nao_existe{$q}")->assertNotFound();
    }

    public function test_sales_abc_and_exports(): void
    {
        $this->sale(70000, 'Guarda-roupa');
        $this->sale(20000, 'Painel de TV', 'instagram');
        $this->sale(10000, 'Prateleira');
        $q = '?from='.today()->toDateString().'&to='.today()->toDateString();
        $abc = $this->getJson("{$this->p}/abc{$q}")->assertOk();
        $this->assertSame(['A', 'A', 'B'], array_column($abc->json('data.rows'), 'class'));
        $ch = $this->getJson("{$this->p}/sales_channel{$q}")->assertOk();
        $this->assertSame(100000, $ch->json('data.totals.total_cents'));
        $csv = $this->get("{$this->p}/sales_period{$q}&format=csv")->assertOk();
        $this->assertStringContainsString('1000,00', $csv->getContent());
        $x = $this->get("{$this->p}/sales_customer{$q}&format=xlsx")->assertOk();
        $this->assertSame('PK', substr($x->getContent(), 0, 2)); // arquivo zip (xlsx)
        $this->assertDatabaseHas('audit_logs', ['action' => 'marcenaria.report_export']);
        $this->getJson("{$this->p}/sales_period?from=2020-01-01&to=".today()->toDateString())->assertStatus(422)->assertJsonPath('error', 'period_too_long');
    }

    public function test_permissions_and_cost_columns(): void
    {
        $seller = User::factory()->create();
        WorkshopMember::create(['workshop_id' => $this->w->id, 'user_id' => $seller->id, 'role' => 'salesperson', 'status' => 'active']);
        Sanctum::actingAs($seller);
        $keys = collect($this->getJson($this->p)->assertOk()->json('data'))->pluck('key');
        $this->assertTrue($keys->contains('sales_product'));
        $this->assertFalse($keys->contains('profitability'));
        $q = '?from='.today()->toDateString().'&to='.today()->toDateString();
        $this->getJson("{$this->p}/profitability{$q}")->assertStatus(403);
        $cols = collect($this->getJson("{$this->p}/sales_product{$q}")->assertOk()->json('data.columns'))->pluck('key');
        $this->assertFalse($cols->contains('cost_cents'));
        $this->assertFalse($cols->contains('margin_pct'));
    }
}
