<?php

namespace Tests\Feature;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Erp\ProposalService;
use App\Domains\Marcenaria\Models\Contract;
use App\Domains\Marcenaria\Models\FinancialTransaction;
use App\Domains\Marcenaria\Models\FiscalRule;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\OrderItem;
use App\Domains\Marcenaria\Models\OrderPaymentStage;
use App\Domains\Marcenaria\Models\Project;
use App\Domains\Marcenaria\Models\ProjectVersion;
use App\Domains\Marcenaria\Models\Quote;
use App\Domains\Marcenaria\Models\QuoteDecision;
use App\Domains\Marcenaria\Models\QuoteItem;
use App\Domains\Marcenaria\Models\Workshop;
use Database\Seeders\MarcenariaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** ERP Fase 5B (ADR-079): proposta pelo link, cronograma, contratos e fiscal desligado. Rodar no servidor: php artisan test --filter=ErpProposal */
class ErpProposalTest extends TestCase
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
        $this->w = Workshop::findOrFail($this->postJson('/api/v1/marceneiro/vitrines', ['kind' => 'empresa', 'trade_name' => 'Oficina 6', 'municipality_id' => $city])->assertCreated()->json('data.id'));
        $this->p = "/api/v1/marceneiro/painel/{$this->w->id}";
    }

    private function quote(string $status = 'draft'): Quote
    {
        $pr = Project::create(['code' => 'P'.random_int(100000, 999999), 'customer_user_id' => $this->owner->id, 'workshop_id' => $this->w->id, 'title' => 'Cozinha', 'status' => 'quote_sent',
            'is_preliminary' => false, 'technical_validated_at' => now()]);
        $v = ProjectVersion::create(['project_id' => $pr->id, 'number' => 1, 'source' => 'editor', 'snapshot' => ['result' => ['ok' => true, 'modules' => [['template' => 'kitchen', 'params' => ['width' => 2400, 'height' => 900, 'depth' => 600]]]]]]);
        $pr->update(['current_version_id' => $v->id]);
        $q = Quote::create(['workshop_id' => $this->w->id, 'project_id' => $pr->id, 'project_version_id' => $v->id, 'number' => 'ORC-'.random_int(1000, 9999), 'version' => 1, 'commercial_mode' => 'full',
            'status' => 'draft', 'valid_until' => now()->addDays(15)->toDateString(), 'subtotal_cents' => 100000, 'total_cents' => 100000, 'commission_cents' => 0,
            'price_snapshot' => ['bom' => [['type' => 'sheet', 'name' => 'MDF Branco 18', 'quantity' => 3, 'unit' => 'chapa']], 'engine_hash' => 'x']]);
        QuoteItem::create(['quote_id' => $q->id, 'kind' => 'labor', 'description' => 'Fabricação e montagem', 'quantity' => 1, 'unit' => 'un', 'unit_price_cents' => 100000, 'total_cents' => 100000, 'position' => 1]);
        if ($status === 'sent') {
            $this->send($q);
        }

        return $q;
    }

    private function send(Quote $q): void
    {
        $q->update(['status' => 'sent', 'sent_at' => now()]);
        $q->update(['content_hash' => app(ProposalService::class)->contentHash($q->refresh())]);
    }

    private function token(string $url): string
    {
        return substr($url, strrpos($url, '/') + 1);
    }

    public function test_public_link_approval_records_identity_and_bills_schedule(): void
    {
        $q = $this->quote();
        $sched = [['label' => 'Sinal', 'bp' => 3000, 'trigger' => 'approval'], ['label' => 'Início da produção', 'bp' => 4000, 'trigger' => 'production', 'due_days' => 5], ['label' => 'Entrega', 'bp' => 3000, 'trigger' => 'delivery']];
        $this->putJson("{$this->p}/propostas/{$q->id}/condicoes", ['payment_schedule' => [['label' => 'Tudo', 'bp' => 5000, 'trigger' => 'approval']]])->assertStatus(422);
        $this->putJson("{$this->p}/propostas/{$q->id}/condicoes", ['payment_schedule' => $sched, 'delivery_days' => 30, 'warranty_text' => '1 ano', 'payment_methods' => ['Pix', 'Cartão']])->assertOk();
        $this->postJson("{$this->p}/propostas/{$q->id}/link")->assertStatus(422); // rascunho não tem link
        $this->send($q);
        $this->putJson("{$this->p}/propostas/{$q->id}/condicoes", ['delivery_days' => 10])->assertStatus(409); // enviada não muda
        $url = $this->postJson("{$this->p}/propostas/{$q->id}/link")->assertCreated()->json('data.url');
        $t = $this->token($url);
        Sanctum::actingAs(User::factory()->create()); // qualquer pessoa com o link (sem ser da marcenaria)
        $v = $this->getJson("/api/v1/marceneiro/proposta/{$t}")->assertOk();
        $v->assertJsonPath('data.quote.total_cents', 100000)->assertJsonPath('data.quote.commission_cents', null)->assertJsonPath('data.terms.schedule.0.amount_cents', 30000)->assertJsonPath('data.can_decide', true);
        $this->postJson("/api/v1/marceneiro/proposta/{$t}/decisao", ['decision' => 'approved', 'name' => 'Carla Souza', 'accept' => true])->assertStatus(422); // sem documento
        $this->postJson("/api/v1/marceneiro/proposta/{$t}/decisao", ['decision' => 'approved', 'name' => 'Carla Souza', 'document' => '123.456.789-09', 'accept' => true])->assertOk()->assertJsonPath('data.decision', 'approved');
        $this->postJson("/api/v1/marceneiro/proposta/{$t}/decisao", ['decision' => 'approved', 'name' => 'Carla', 'document' => '12345678909', 'accept' => true])->assertStatus(409);
        $d = QuoteDecision::where('quote_id', $q->id)->firstOrFail();
        $this->assertSame(['link', '***.456.789-**', $q->refresh()->content_hash], [$d->via, $d->signer_document_masked, $d->content_hash]);
        $this->assertNotNull($d->ip);
        $o = Order::where('quote_id', $q->id)->firstOrFail();
        $this->assertSame(3, OrderPaymentStage::where('order_id', $o->id)->count());
        $this->assertSame([30000], FinancialTransaction::where('order_id', $o->id)->pluck('amount_cents')->map(fn ($x) => (int) $x)->all()); // só o sinal
        app(ProposalService::class)->billStages($o, 'in_production');
        $this->assertSame([30000, 40000], FinancialTransaction::where('order_id', $o->id)->orderBy('id')->pluck('amount_cents')->map(fn ($x) => (int) $x)->all());
        Sanctum::actingAs($this->owner);
        $this->postJson("{$this->p}/propostas/{$q->id}/converter/ordem-de-producao")->assertOk()->assertJsonPath('data.created', true);
        $this->getJson("{$this->p}/propostas/{$q->id}")->assertOk()->assertJsonCount(1, 'data.decisions')->assertJsonPath('data.quote.hash_ok', true);
    }

    public function test_changed_content_link_revocation_and_changes_request(): void
    {
        $q = $this->quote('sent');
        $t = $this->token($this->postJson("{$this->p}/propostas/{$q->id}/link")->json('data.url'));
        QuoteItem::where('quote_id', $q->id)->update(['total_cents' => 90000]); // mexeram no conteúdo por fora
        $this->postJson("/api/v1/marceneiro/proposta/{$t}/decisao", ['decision' => 'approved', 'name' => 'Carla', 'document' => '12345678909', 'accept' => true])->assertStatus(409)->assertJsonPath('error', 'content_changed');
        QuoteItem::where('quote_id', $q->id)->update(['total_cents' => 100000]);
        $this->postJson("/api/v1/marceneiro/proposta/{$t}/decisao", ['decision' => 'changes_requested', 'name' => 'Carla', 'message' => 'Trocar puxador'])->assertOk();
        $this->assertSame('changes_requested', $q->refresh()->status);
        $q2 = $this->quote('sent');
        $l = $this->postJson("{$this->p}/propostas/{$q2->id}/link")->json('data');
        $this->postJson("{$this->p}/propostas/links/{$l['id']}/revogar")->assertOk();
        $this->getJson('/api/v1/marceneiro/proposta/'.$this->token($l['url']))->assertNotFound();
        $this->getJson('/api/v1/marceneiro/proposta/'.str_repeat('a', 48))->assertNotFound();
    }

    public function test_contract_from_template_needs_fields_and_records_signature(): void
    {
        $q = $this->quote('sent');
        $this->postJson("{$this->p}/propostas/{$q->id}/converter/aceite-presencial", ['signer_name' => 'Carla Souza', 'signer_document' => '12345678909'])->assertOk();
        $tpl = collect($this->getJson("{$this->p}/contratos/modelos")->assertOk()->assertJsonCount(7, 'data')->json('data'))->firstWhere('kind', 'manufacture');
        $this->assertStringContainsString('REVISÃO JURÍDICA', $tpl['body']);
        $c = $this->postJson("{$this->p}/contratos", ['template_id' => $tpl['id'], 'quote_id' => $q->id])->assertCreated();
        $this->assertContains('empresa_documento', $c->json('data.missing'));
        $id = $c->json('data.id');
        $this->postJson("{$this->p}/contratos/{$id}/enviar")->assertStatus(422)->assertJsonPath('error', 'contract_incomplete');
        $body = preg_replace('/\[\[[a-z0-9_.]+ — preencher\]\]/', 'conforme combinado', Contract::find($id)->body);
        $this->putJson("{$this->p}/contratos/{$id}", ['body' => $body])->assertOk();
        $t = $this->token($this->postJson("{$this->p}/contratos/{$id}/enviar")->assertOk()->json('data.url'));
        $this->putJson("{$this->p}/contratos/{$id}", ['body' => $body.' extra'])->assertStatus(409); // enviado não muda
        $this->getJson("/api/v1/marceneiro/contrato/{$t}")->assertOk()->assertJsonPath('data.status', 'sent');
        $this->postJson("/api/v1/marceneiro/contrato/{$t}/assinar", ['name' => 'Carla Souza', 'document' => '123', 'accept' => true])->assertStatus(422);
        $this->postJson("/api/v1/marceneiro/contrato/{$t}/assinar", ['name' => 'Carla Souza', 'document' => '123.456.789-09', 'accept' => true])->assertOk()->assertJsonPath('data.status', 'signed');
        $this->postJson("/api/v1/marceneiro/contrato/{$t}/assinar", ['name' => 'Carla Souza', 'document' => '123.456.789-09', 'accept' => true])->assertStatus(409);
        $k = Contract::find($id);
        $this->assertSame(['***.456.789-**', hash('sha256', $k->body)], [$k->signer_document_masked, $k->content_hash]);
        $this->putJson("{$this->p}/contratos/modelos/{$tpl['id']}", ['body' => $tpl['body']."\nCláusula nova acrescentada pelo advogado da marcenaria."])->assertOk()->assertJsonPath('data.version', 2);
        $this->postJson("{$this->p}/contratos/modelos/{$tpl['id']}/revisado", ['reviewed_by' => 'Dra. Ana (OAB fictícia)'])->assertOk();
    }

    public function test_fiscal_stays_off_and_never_fakes_authorization(): void
    {
        $f = $this->getJson("{$this->p}/fiscal")->assertOk();
        $f->assertJsonPath('data.settings.availability.enabled', false);
        $this->putJson("{$this->p}/fiscal/configuracoes", ['enabled' => true])->assertStatus(422);
        $this->putJson("{$this->p}/fiscal/configuracoes", ['environment' => 'producao'])->assertStatus(422);
        $this->putJson("{$this->p}/fiscal/configuracoes", ['regime' => 'simples', 'nfe_series' => 1, 'nfe_next_number' => 1, 'nfce_csc' => 'segredo-csc'])->assertOk();
        $this->assertStringNotContainsString('segredo-csc', $this->getJson("{$this->p}/fiscal")->getContent());
        Storage::fake('local'); // o certificado de teste não vai para o disco real
        // certificado A1 de teste gerado na hora (autoassinado)
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        $csr = openssl_csr_new(['commonName' => 'EMPRESA TESTE:11222333000181'], $key);
        $crt = openssl_csr_sign($csr, null, $key, 365);
        openssl_pkcs12_export($crt, $pfx, $key, 'senha-teste');
        $file = fn () => UploadedFile::fake()->createWithContent('cert.pfx', $pfx);
        $this->post("{$this->p}/fiscal/certificado", ['file' => $file(), 'password' => 'errada'], ['Accept' => 'application/json'])->assertStatus(422);
        $this->post("{$this->p}/fiscal/certificado", ['file' => $file(), 'password' => 'senha-teste'], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.document', '11222333000181');
        $r1 = $this->postJson("{$this->p}/fiscal/regras", ['name' => 'Venda sob encomenda', 'operation' => 'custom_manufacture', 'document_model' => '55', 'cfop' => '5101', 'icms_csosn' => '102',
            'taxes' => ['icms_bp' => 0], 'valid_from' => today()->toDateString(), 'approved_by' => 'Contador responsável'])->assertCreated()->json('data.id');
        $r2 = $this->postJson("{$this->p}/fiscal/regras/{$r1}", ['name' => 'Venda sob encomenda', 'operation' => 'custom_manufacture', 'document_model' => '55', 'cfop' => '5101', 'icms_csosn' => '102',
            'valid_from' => today()->toDateString(), 'approved_by' => 'Contador responsável'])->assertCreated()->json('data.id');
        $this->assertSame([false, 2], [FiscalRule::find($r1)->active, FiscalRule::find($r2)->version]);
        $o = Order::create(['code' => 'MC-'.random_int(100000, 999999), 'workshop_id' => $this->w->id, 'customer_user_id' => $this->owner->id, 'kind' => 'custom', 'status' => 'paid', 'subtotal_cents' => 50000, 'total_cents' => 50000]);
        OrderItem::create(['order_id' => $o->id, 'kind' => 'labor', 'description' => 'Armário', 'quantity' => 1, 'unit_price_cents' => 50000, 'total_cents' => 50000]);
        $pre = $this->postJson("{$this->p}/fiscal/pre-notas", ['model' => '55', 'order_id' => $o->id])->assertCreated();
        $pre->assertJsonPath('data.status', 'invalid');
        $this->assertStringContainsString('NCM', implode(' ', $pre->json('data.issues')));
        $this->postJson("{$this->p}/fiscal/pre-notas/{$pre->json('data.id')}/emitir")->assertStatus(503)->assertJsonPath('error', 'fiscal_disabled');
    }
}
