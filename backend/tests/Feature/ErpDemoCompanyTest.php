<?php

namespace Tests\Feature;

use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Erp\DemoCompany;
use App\Domains\Marcenaria\Erp\ReportService;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\Payment;
use App\Domains\Marcenaria\Models\PosSale;
use App\Domains\Marcenaria\Models\Project;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Marcenaria\Models\WorkshopMember;
use Database\Seeders\MarcenariaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * ERP Fase 8 (ADR-084): a empresa demonstrativa passa por quase todos os serviços do ERP (projeto pelo motor, plano de
 * corte, validação, orçamento, pedido, PCP, balcão, financeiro, entregas, assistência, pessoas) — é o teste de ponta a ponta.
 * Rodar no servidor: php artisan test --filter=ErpDemoCompany
 */
class ErpDemoCompanyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->seed(MarcenariaSeeder::class);
    }

    public function test_demo_company_builds_end_to_end_and_reports_run(): void
    {
        $demo = app(DemoCompany::class);
        $r = $demo->build();
        $this->assertSame([], $r['warnings'], implode("\n", $r['warnings']));
        $w = Workshop::findOrFail($r['workshop_id']);
        $this->assertSame('draft', $w->status); // fora do marketplace
        $this->assertSame(5, Project::where('workshop_id', $w->id)->whereNotNull('current_version_id')->count());
        $this->assertSame(['awaiting_payment', 'completed', 'in_production', 'ready'], Order::where('workshop_id', $w->id)->orderBy('status')->pluck('status')->all());
        $this->assertSame(0, Payment::where('workshop_id', $w->id)->count()); // nenhum pagamento simulado como real
        $this->assertSame(24, PosSale::where('workshop_id', $w->id)->count());

        $me = User::factory()->create(['email' => 'teste-real@example.com']);
        $out = $demo->attach($w->id, ['teste-real@example.com' => 'owner'], null);
        $this->assertStringContainsString('Dono', $out[0]);
        Sanctum::actingAs($me);
        $from = today()->subDays(90)->toDateString();
        $to = today()->toDateString();
        foreach (array_keys(ReportService::REPORTS) as $key) {
            $this->getJson("/api/v1/marceneiro/painel/{$w->id}/relatorios-erp/{$key}?from={$from}&to={$to}")->assertOk();
        }
        $sales = $this->getJson("/api/v1/marceneiro/painel/{$w->id}/relatorios-erp/sales_channel?from={$from}&to={$to}")->json('data.totals.total_cents');
        $this->assertGreaterThan(0, $sales);
        $this->postJson("/api/v1/marceneiro/painel/{$w->id}/assistente", ['question' => 'Quais orçamentos ainda não foram aprovados?'])->assertOk()->assertJsonPath('data.tool', 'pending_quotes');

        $gone = $demo->remove();
        $this->assertSame(1, $gone['workshops']);
        $this->assertNull(Workshop::find($w->id));
        $this->assertSame(0, User::where('email', 'like', '%@'.DemoCompany::DOMAIN)->count());
        $this->assertTrue(User::whereKey($me->id)->exists()); // conta real não é apagada
        $this->assertFalse(WorkshopMember::where('user_id', $me->id)->exists());
    }

    public function test_command_refuses_duplicate_and_removes(): void
    {
        $this->artisan('marceneiro:demo')->assertExitCode(0);
        $this->artisan('marceneiro:demo')->assertExitCode(1);
        $this->artisan('marceneiro:demo --remove')->assertExitCode(0);
        $this->assertNull(app(DemoCompany::class)->find());
    }
}
