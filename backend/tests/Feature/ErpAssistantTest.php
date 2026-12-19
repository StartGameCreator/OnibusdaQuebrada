<?php

namespace Tests\Feature;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Erp\AutomationService;
use App\Domains\Marcenaria\Models\AssistantLog;
use App\Domains\Marcenaria\Models\AutomationLog;
use App\Domains\Marcenaria\Models\Notice;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\ProductionOrder;
use App\Domains\Marcenaria\Models\Project;
use App\Domains\Marcenaria\Models\ProjectVersion;
use App\Domains\Marcenaria\Models\Quote;
use App\Domains\Marcenaria\Models\Warranty;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Marcenaria\Models\WorkshopMember;
use Database\Seeders\MarcenariaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** ERP Fase 7A (ADR-082): assistente com ferramentas fechadas e avisos automáticos. Rodar no servidor: php artisan test --filter=ErpAssistant */
class ErpAssistantTest extends TestCase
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
        $this->w = Workshop::findOrFail($this->postJson('/api/v1/marceneiro/vitrines', ['kind' => 'empresa', 'trade_name' => 'Oficina 7', 'municipality_id' => $city])->assertCreated()->json('data.id'));
        $this->p = "/api/v1/marceneiro/painel/{$this->w->id}/assistente";
    }

    public function test_rules_mode_answers_from_system_data_and_logs(): void
    {
        ProductionOrder::create(['workshop_id' => $this->w->id, 'code' => 'OP-LATE01', 'stage' => 'cutting', 'due_on' => today()->subDays(3)->toDateString()]);
        ProductionOrder::create(['workshop_id' => $this->w->id, 'code' => 'OP-OK0001', 'stage' => 'cutting', 'due_on' => today()->addDays(3)->toDateString()]);
        $r = $this->postJson($this->p, ['question' => 'Quais projetos estão atrasados?'])->assertOk();
        $this->assertSame('late_projects', $r->json('data.tool'));
        $this->assertCount(1, $r->json('data.table.rows'));
        $this->assertSame('OP-LATE01', $r->json('data.table.rows.0.0'));

        $this->postJson($this->p, ['question' => 'Quanto faturei neste mês?'])->assertOk()->assertJsonPath('data.tool', 'revenue')->assertJsonPath('data.period.from', today()->startOfMonth()->toDateString());
        $this->postJson($this->p, ['question' => 'bom dia'])->assertOk()->assertJsonPath('data.tool', null);
        $this->assertSame(['ok', 'ok', 'no_tool'], AssistantLog::orderBy('id')->pluck('status')->all());
        $this->assertCount(3, $this->getJson($this->p)->assertOk()->json('data.history'));
    }

    public function test_permission_is_checked_per_tool_and_ai_needs_connection(): void
    {
        $u = User::factory()->create();
        WorkshopMember::create(['workshop_id' => $this->w->id, 'user_id' => $u->id, 'role' => 'cashier', 'status' => 'active']);
        Sanctum::actingAs($u);
        $tools = collect($this->getJson($this->p)->assertOk()->json('data.tools'))->pluck('tool');
        $this->assertFalse($tools->contains('overdue_customers'));
        $this->postJson($this->p, ['question' => 'Quais clientes possuem parcelas vencidas?'])->assertOk()->assertJsonPath('data.tool', 'overdue_customers')
            ->assertJsonMissingPath('data.table');
        $this->assertSame('forbidden', AssistantLog::latest('id')->value('status'));
        $this->postJson($this->p, ['question' => 'Quanto faturei?', 'mode' => 'ai'])->assertStatus(409)->assertJsonPath('error', 'gemini_not_connected');
    }

    public function test_automations_notify_once_and_respect_settings(): void
    {
        $customer = User::factory()->create();
        $o = Order::create(['code' => 'MC-'.random_int(100000, 999999), 'workshop_id' => $this->w->id, 'customer_user_id' => $customer->id, 'kind' => 'custom',
            'status' => 'paid', 'subtotal_cents' => 1000, 'total_cents' => 1000]);
        $auto = app(AutomationService::class);
        $auto->onOrderStatus($o, 'in_production');
        $auto->onOrderStatus($o, 'in_production'); // repetido: não avisa de novo
        $this->assertSame(1, Notice::where('user_id', $customer->id)->where('event', 'production_started')->count());

        $this->putJson("/api/v1/marceneiro/painel/{$this->w->id}/automacoes", ['enabled' => ['production_finished' => false], 'warranty_days' => 20])->assertOk();
        $auto->onOrderStatus($o, 'ready');
        $this->assertSame(0, Notice::where('event', 'production_finished')->count());

        Warranty::create(['workshop_id' => $this->w->id, 'order_id' => $o->id, 'starts_on' => today()->subDays(70)->toDateString(), 'ends_on' => today()->addDays(15)->toDateString(), 'status' => 'active']);
        $this->assertSame(1, $auto->dailyFor($this->w->id, today()->toDateString())['warranty_expiring']);
        $this->assertSame(0, $auto->dailyFor($this->w->id, today()->toDateString())['warranty_expiring']);
        $this->assertSame(1, AutomationLog::where('key', 'warranty_expiring')->count());

        Sanctum::actingAs($customer);
        $box = $this->getJson('/api/v1/marceneiro/avisos')->assertOk();
        $this->assertSame(2, $box->json('data.unread'));
        $this->postJson('/api/v1/marceneiro/avisos/lidos')->assertOk()->assertJsonPath('data.updated', 2);
        $this->assertSame(0, $this->getJson('/api/v1/marceneiro/avisos')->json('data.unread'));
    }

    public function test_quote_sent_reaches_customer_inbox(): void
    {
        $customer = User::factory()->create();
        $pr = Project::create(['code' => 'P'.random_int(100000, 999999), 'customer_user_id' => $customer->id, 'workshop_id' => $this->w->id, 'title' => 'Painel de TV', 'status' => 'quoted']);
        $v = ProjectVersion::create(['project_id' => $pr->id, 'number' => 1, 'source' => 'editor', 'snapshot' => ['result' => []]]);
        $q = Quote::create(['workshop_id' => $this->w->id, 'project_id' => $pr->id, 'project_version_id' => $v->id, 'number' => 'ORC-T1', 'version' => 1, 'commercial_mode' => 'full', 'valid_until' => now()->addDays(15)->toDateString(), 'price_snapshot' => [], 'status' => 'sent', 'subtotal_cents' => 1000, 'total_cents' => 1000]);
        app(AutomationService::class)->onQuoteSent($q);
        $this->assertSame('/orcamentos/'.$q->id, Notice::where('user_id', $customer->id)->value('link'));
    }
}
