<?php

namespace Tests\Feature;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Models\FinancialTransaction;
use App\Domains\Marcenaria\Models\Inventory;
use App\Domains\Marcenaria\Models\Material;
use App\Domains\Marcenaria\Models\Offcut;
use App\Domains\Marcenaria\Models\Project;
use App\Domains\Marcenaria\Models\Sheet;
use App\Domains\Marcenaria\Models\Workshop;
use Database\Seeders\MarcenariaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** ERP Fase 3 (ADR-076): chapas, sobras, inventário e compras. Rodar no servidor: php artisan test --filter=ErpStockPurchasing */
class ErpStockPurchasingTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Workshop $w;

    private string $s;

    private string $c;

    private Material $mdf;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->seed(MarcenariaSeeder::class);
        $city = Municipality::query()->firstOrFail()->id;
        $this->owner = User::factory()->create();
        Sanctum::actingAs($this->owner);
        $this->w = Workshop::findOrFail($this->postJson('/api/v1/marceneiro/vitrines', ['kind' => 'empresa', 'trade_name' => 'Oficina 3', 'municipality_id' => $city])->assertCreated()->json('data.id'));
        $this->s = "/api/v1/marceneiro/painel/{$this->w->id}/estoque-erp";
        $this->c = "/api/v1/marceneiro/painel/{$this->w->id}/compras";
        $this->mdf = Material::where('sku', 'GEN-MDF18')->firstOrFail();
    }

    private function project(string $title): Project
    {
        return Project::create(['code' => 'P'.random_int(100000, 999999), 'customer_user_id' => $this->owner->id, 'workshop_id' => $this->w->id, 'title' => $title, 'status' => 'draft']);
    }

    private function qty(string $type, int $id): float
    {
        return (float) Inventory::where('workshop_id', $this->w->id)->where('item_type', $type)->where('item_id', $id)->value('quantity');
    }

    public function test_sheets_reserve_exclusively_and_losses_leave_stock(): void
    {
        $ids = $this->postJson("{$this->s}/chapas", ['material_id' => $this->mdf->id, 'quantity' => 5, 'cost_cents' => 28990, 'lot' => 'L-77'])->assertCreated()->json('data.ids');
        $this->assertSame(5.0, $this->qty('material', $this->mdf->id));
        $this->assertSame('CH-'.str_pad((string) $ids[0], 6, '0', STR_PAD_LEFT), Sheet::find($ids[0])->code);
        $a = $this->project('Cozinha A');
        $b = $this->project('Armário B');
        $this->postJson("{$this->s}/chapas/reservar", ['project_id' => $a->id, 'sheet_ids' => [$ids[0], $ids[1]]])->assertOk();
        $this->postJson("{$this->s}/chapas/reservar", ['project_id' => $b->id, 'sheet_ids' => [$ids[1]]])->assertStatus(409); // já é do projeto A
        $this->postJson("{$this->s}/chapas/reservar", ['project_id' => $b->id, 'material_id' => $this->mdf->id, 'quantity' => 4])->assertStatus(422); // só 3 livres
        $this->postJson("{$this->s}/chapas/reservar", ['project_id' => $b->id, 'material_id' => $this->mdf->id, 'quantity' => 3])->assertOk();
        $this->postJson("{$this->s}/chapas/{$ids[0]}/liberar")->assertOk();
        $this->postJson("{$this->s}/chapas/{$ids[0]}/situacao", ['status' => 'damaged', 'note' => 'quina quebrada'])->assertOk();
        $this->assertSame(4.0, $this->qty('material', $this->mdf->id));
        $this->postJson("{$this->s}/chapas/{$ids[0]}/situacao", ['status' => 'available', 'note' => 'lixada e recuperada'])->assertOk();
        $this->assertSame(5.0, $this->qty('material', $this->mdf->id));
        $this->assertCount(5, $this->getJson("{$this->s}/historico/chapa/{$ids[0]}")->assertOk()->json('data'));
        Sanctum::actingAs(User::factory()->create());
        $this->getJson("{$this->s}/chapas")->assertForbidden();
    }

    public function test_offcuts_listing_and_inventory_count_adjusts(): void
    {
        $o = Offcut::create(['workshop_id' => $this->w->id, 'material_id' => $this->mdf->id, 'length_mm' => 900, 'width_mm' => 600, 'thickness_mm' => 18, 'status' => 'available', 'cost_cents' => 1500]);
        $this->putJson("{$this->s}/sobras/{$o->id}", ['marketplace_listed' => true])->assertStatus(422); // sem preço
        $this->putJson("{$this->s}/sobras/{$o->id}", ['marketplace_listed' => true, 'price_cents' => 3500])->assertOk();
        $this->getJson('/api/v1/marceneiro/profissionais/'.$this->w->slug.'/sobras')->assertStatus($this->w->status === 'active' ? 200 : 404);
        $this->postJson("{$this->s}/sobras/{$o->id}/descartar", ['reason' => 'mofo'])->assertOk();
        $this->assertSame('discarded', $o->fresh()->status);
        // inventário: esperado 5, contado 4 → ajuste
        $this->postJson("{$this->s}/chapas", ['material_id' => $this->mdf->id, 'quantity' => 5])->assertCreated();
        $count = $this->postJson("{$this->s}/inventarios", [])->assertCreated();
        $row = collect($count->json('data.items'))->firstWhere('name', $this->mdf->name);
        $this->putJson("{$this->s}/inventarios/{$count->json('data.id')}", ['items' => [['id' => $row['id'], 'counted' => 4]]])->assertOk();
        $this->postJson("{$this->s}/inventarios/{$count->json('data.id')}/fechar")->assertOk()->assertJsonPath('data.adjusted', 1);
        $this->assertSame(4.0, $this->qty('material', $this->mdf->id));
    }

    public function test_purchase_order_approval_partial_receipt_payables_and_return(): void
    {
        $v = $this->postJson("{$this->c}/fornecedores", ['name' => 'Madeireira Exemplo', 'document' => '11.222.333/0001-81'])->assertCreated()->json('data.id');
        $this->postJson("{$this->c}/fornecedores", ['name' => 'Outra', 'document' => '11222333000181'])->assertStatus(422); // mesmo CNPJ
        $po = $this->postJson("{$this->c}/pedidos", ['vendor_id' => $v, 'installments' => 2, 'items' => [['item_type' => 'material', 'item_id' => $this->mdf->id, 'quantity' => 10, 'unit_cost_cents' => 28990]]])
            ->assertCreated()->assertJsonPath('data.total_cents', 289900)->json('data');
        $this->postJson("{$this->c}/recebimentos", ['vendor_id' => $v, 'purchase_order_id' => $po['id'], 'items' => [['item_type' => 'material', 'item_id' => $this->mdf->id, 'quantity' => 1, 'unit_cost_cents' => 1]]])
            ->assertStatus(422); // rascunho não recebe
        $this->postJson("{$this->c}/pedidos/{$po['id']}/enviar-aprovacao")->assertOk()->assertJsonPath('data.status', 'approved'); // dono aprova
        // chegam 6, 1 recusada (riscada): entram 5 chapas individuais
        $this->postJson("{$this->c}/recebimentos", ['vendor_id' => $v, 'purchase_order_id' => $po['id'], 'rating_delivery' => 4, 'rating_quality' => 5, 'items' => [[
            'po_item_id' => $po['items'][0]['id'], 'item_type' => 'material', 'item_id' => $this->mdf->id, 'quantity' => 6, 'rejected_quantity' => 1, 'unit_cost_cents' => 28990, 'lot' => 'NF-77', 'create_sheets' => true]]])
            ->assertCreated()->assertJsonPath('data.total_cents', 144950);
        $this->assertSame(5.0, $this->qty('material', $this->mdf->id));
        $this->assertSame(5, Sheet::where('workshop_id', $this->w->id)->where('lot', 'NF-77')->count());
        $this->assertSame('partial', $this->getJson("{$this->c}/pedidos/{$po['id']}")->json('data.status'));
        $this->assertSame([72475, 72475], FinancialTransaction::where('workshop_id', $this->w->id)->where('kind', 'payable')->where('category', 'compra')->orderBy('installment_number')->pluck('amount_cents')->map(fn ($x) => (int) $x)->all());
        $rec = $this->getJson("{$this->c}/recebimentos")->json('data.0');
        $this->postJson("{$this->c}/recebimentos/{$rec['id']}/devolver", ['items' => [['receipt_item_id' => $rec['items'][0]['id'], 'quantity' => 6]], 'reason' => 'demais'])->assertStatus(422); // só 5 aceitas
        $this->postJson("{$this->c}/recebimentos/{$rec['id']}/devolver", ['items' => [['receipt_item_id' => $rec['items'][0]['id'], 'quantity' => 1]], 'reason' => 'empenada'])->assertCreated();
        $this->assertSame(4.0, $this->qty('material', $this->mdf->id));
        $this->assertSame(4.5, $this->getJson("{$this->c}/fornecedores")->json('data.0.rating'));
        $this->assertSame(28990, $this->getJson("{$this->c}/precos?item_type=material&item_id={$this->mdf->id}")->json('data.history.0.unit_cost_cents'));
    }

    public function test_nfe_import_once_and_suggestions(): void
    {
        $key = '53261211222333000181550010000012341123456782';
        $xml = file_get_contents(base_path('tests/Marcenaria/erp_stock_cases.php'));
        preg_match('/<<<XML\n(.*?)\nXML;/s', $xml, $mm);
        $nfe = str_replace('{$key}', $key, $mm[1]);
        $prev = $this->postJson("{$this->c}/nfe", ['file' => UploadedFile::fake()->createWithContent('nota.xml', $nfe)])->assertOk()->json('data');
        $this->assertNull($prev['vendor']);
        $this->assertSame('11222333000181', $prev['vendor_suggestion']['document']);
        $v = $this->postJson("{$this->c}/fornecedores", ['name' => 'Madeireira Exemplo', 'document' => '11222333000181'])->assertCreated()->json('data.id');
        $body = ['vendor_id' => $v, 'nfe' => ['key' => $key, 'number' => '1234', 'duplicates' => [['number' => '001', 'due_on' => '2027-01-10', 'cents' => 144950], ['number' => '002', 'due_on' => '2027-02-10', 'cents' => 144950]]],
            'items' => [['item_type' => 'material', 'item_id' => $this->mdf->id, 'quantity' => 10, 'unit_cost_cents' => 28990, 'vendor_code' => 'MDF18BR']]];
        $this->postJson("{$this->c}/recebimentos", $body)->assertCreated();
        $this->postJson("{$this->c}/recebimentos", $body)->assertStatus(409); // mesma nota
        $this->assertSame(['2027-01-10', '2027-02-10'], FinancialTransaction::where('workshop_id', $this->w->id)->where('category', 'compra')->orderBy('due_on')->pluck('due_on')->map(fn ($d) => $d->toDateString())->all());
        $again = $this->postJson("{$this->c}/nfe", ['file' => UploadedFile::fake()->createWithContent('nota.xml', $nfe)])->json('data');
        $this->assertSame($this->mdf->id, $again['nfe']['items'][0]['match']['item_id']); // aprendeu o código do fornecedor
        $this->assertContains('Esta nota já foi recebida.', $again['warnings']);
        // sugestão: mínimo 15 com 10 em estoque → pedir 5, do último fornecedor
        Inventory::where('workshop_id', $this->w->id)->where('item_type', 'material')->update(['min_quantity' => 15]);
        $sug = collect($this->getJson("{$this->c}/sugestoes")->assertOk()->json('data'))->firstWhere('item_id', $this->mdf->id);
        $this->assertSame(5.0, (float) $sug['suggested']);
        $this->assertSame($v, $sug['vendor_id']);
        $ids = $this->postJson("{$this->c}/sugestoes/pedidos", ['rows' => [['vendor_id' => $v, 'item_type' => 'material', 'item_id' => $this->mdf->id, 'quantity' => 5, 'unit_cost_cents' => 28990]]])->assertCreated()->json('data.ids');
        $this->assertCount(1, $ids);
    }
}
