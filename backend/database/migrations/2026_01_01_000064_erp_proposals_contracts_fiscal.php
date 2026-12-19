<?php

use App\Support\Database\ForeignKeyIndexer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP Fase 5B (ADR-079): proposta comercial com link público protegido e aceite registrado (versão, hora, identidade,
 * hash do conteúdo), cronograma de pagamento por etapa, contratos a partir de modelos editáveis sujeitos à revisão
 * jurídica, e arquitetura fiscal (NF-e/NFC-e/NFS-e) preparada e desligada — regras só por parametrização do contador.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mc_quotes', function (Blueprint $t) {
            $t->foreignId('customer_id')->nullable()->constrained('mc_customers')->nullOnDelete();
            $t->unsignedSmallInteger('delivery_days')->nullable();
            $t->string('warranty_text', 500)->nullable();
            $t->string('payment_terms', 500)->nullable();
            $t->text('conditions')->nullable();
            $t->json('payment_methods')->nullable();
            $t->json('payment_schedule')->nullable();          // [{label, bp, trigger, due_days}]
            $t->string('content_hash', 64)->nullable();         // sha256 do conteúdo enviado (preço e especificação congelados)
            $t->timestamp('decided_at')->nullable();
        });

        Schema::create('mc_quote_links', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('quote_id')->constrained('mc_quotes')->cascadeOnDelete();
            $t->string('token_hash', 64)->unique();             // só o hash; o token aparece uma vez para a marcenaria
            $t->timestamp('expires_at');
            $t->timestamp('revoked_at')->nullable();
            $t->unsignedInteger('views')->default(0);
            $t->timestamp('last_viewed_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        // decisão do cliente: imutável
        Schema::create('mc_quote_decisions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('quote_id')->constrained('mc_quotes')->cascadeOnDelete();
            $t->unsignedSmallInteger('version');
            $t->string('decision', 18);                         // approved | changes_requested | rejected
            $t->string('signer_name', 120);
            $t->string('signer_document_masked', 20)->nullable();
            $t->string('signer_document_hash', 64)->nullable();
            $t->text('signer_email')->nullable();               // criptografado
            $t->string('message', 2000)->nullable();
            $t->string('content_hash', 64);
            $t->string('via', 8);                               // link | account
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('ip', 45)->nullable();
            $t->string('user_agent', 200)->nullable();
            $t->timestamp('created_at');
            $t->index(['quote_id', 'created_at']);
        });

        Schema::create('mc_order_payment_stages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('order_id')->constrained('mc_orders')->cascadeOnDelete();
            $t->unsignedSmallInteger('position');
            $t->string('label', 80);
            $t->string('trigger', 12);                          // approval | production | delivery | completion | date
            $t->date('due_on')->nullable();                     // trigger = date
            $t->unsignedSmallInteger('due_days')->default(0);   // prazo depois do gatilho
            $t->unsignedBigInteger('amount_cents');
            $t->string('status', 8)->default('pending');        // pending | billed | cancelled
            $t->foreignId('transaction_id')->nullable()->constrained('mc_financial_transactions')->nullOnDelete();
            $t->timestamp('billed_at')->nullable();
            $t->timestamps();
            $t->index(['order_id', 'status']);
        });

        Schema::create('mc_contract_templates', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('kind', 16);                             // McCatalog::CONTRACT_KINDS
            $t->string('name', 120);
            $t->text('body');                                   // texto com {{campos}}
            $t->unsignedInteger('version')->default(1);
            $t->string('legal_review', 10)->default('pending'); // pending | reviewed
            $t->string('reviewed_by', 120)->nullable();         // nome do advogado/responsável informado pela marcenaria
            $t->timestamp('reviewed_at')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('mc_contracts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('code', 16)->nullable();                 // CT-000001
            $t->foreignId('template_id')->nullable()->constrained('mc_contract_templates')->nullOnDelete();
            $t->unsignedInteger('template_version');
            $t->foreignId('quote_id')->nullable()->constrained('mc_quotes')->nullOnDelete();
            $t->foreignId('order_id')->nullable()->constrained('mc_orders')->nullOnDelete();
            $t->foreignId('customer_id')->nullable()->constrained('mc_customers')->nullOnDelete();
            $t->string('kind', 16);
            $t->string('title', 160);
            $t->text('body');                                   // texto final congelado
            $t->string('content_hash', 64);
            $t->string('status', 10)->default('draft');         // draft | sent | signed | cancelled
            $t->string('token_hash', 64)->nullable()->unique();
            $t->timestamp('link_expires_at')->nullable();
            $t->string('signer_name', 120)->nullable();
            $t->string('signer_document_masked', 20)->nullable();
            $t->string('signer_ip', 45)->nullable();
            $t->string('signer_user_agent', 200)->nullable();
            $t->string('signature_provider', 20)->nullable();   // simple_link (aceite registrado) | provedor de assinatura quando configurado
            $t->string('provider_envelope_id', 120)->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('signed_at')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->string('cancel_reason', 300)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['workshop_id', 'code']);
        });

        // ---------------------------------------------------------------- fiscal (preparado e desligado)
        Schema::create('mc_fiscal_settings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->unique()->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('regime', 12)->nullable();               // mei | simples | presumido | real
            $t->string('environment', 12)->default('homologacao'); // homologacao | producao
            $t->string('state_registration', 30)->nullable();
            $t->string('municipal_registration', 30)->nullable();
            $t->string('nfse_standard', 30)->nullable();        // padrão da NFS-e do município (nacional, ABRASF…)
            $t->unsignedSmallInteger('nfe_series')->nullable();
            $t->unsignedInteger('nfe_next_number')->nullable();
            $t->unsignedSmallInteger('nfce_series')->nullable();
            $t->unsignedInteger('nfce_next_number')->nullable();
            $t->text('nfce_csc_id')->nullable();                // criptografado
            $t->text('nfce_csc')->nullable();                   // criptografado
            $t->string('certificate_path', 200)->nullable();    // disco privado, conteúdo criptografado
            $t->text('certificate_password')->nullable();       // criptografado
            $t->string('certificate_subject', 200)->nullable();
            $t->string('certificate_document', 20)->nullable();
            $t->timestamp('certificate_valid_until')->nullable();
            $t->string('accountant_name', 120)->nullable();
            $t->text('accountant_contact')->nullable();         // criptografado
            $t->boolean('enabled')->default(false);
            $t->timestamps();
        });

        Schema::create('mc_fiscal_rules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('name', 120);
            $t->string('operation', 20);                        // goods_sale | custom_manufacture | service | return
            $t->string('document_model', 6);                    // 55 | 65 | nfse
            $t->string('cfop', 4)->nullable();
            $t->string('icms_cst', 3)->nullable();
            $t->string('icms_csosn', 3)->nullable();
            $t->json('taxes');                                  // alíquotas e bases informadas pelo contador (ICMS, IPI, PIS, COFINS, ISS, IBS, CBS…)
            $t->string('service_code', 20)->nullable();         // item da lista de serviços (NFS-e)
            $t->unsignedInteger('version')->default(1);
            $t->date('valid_from');
            $t->date('valid_until')->nullable();
            $t->string('approved_by', 120)->nullable();         // contador responsável
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('mc_fiscal_documents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('model', 6);                             // 55 | 65 | nfse
            $t->string('status', 16)->default('draft');         // draft | invalid | ready | (authorized, rejected, cancelled… quando a emissão existir)
            $t->string('environment', 12);
            $t->foreignId('rule_id')->nullable()->constrained('mc_fiscal_rules')->nullOnDelete();
            $t->unsignedInteger('rule_version')->nullable();
            $t->foreignId('pos_sale_id')->nullable()->constrained('mc_pos_sales')->nullOnDelete();
            $t->foreignId('order_id')->nullable()->constrained('mc_orders')->nullOnDelete();
            $t->unsignedBigInteger('total_cents');
            $t->json('payload');                                // pré-nota montada (itens, NCM, CFOP, valores)
            $t->json('issues')->nullable();                     // o que falta para emitir
            $t->unsignedInteger('number')->nullable();
            $t->unsignedSmallInteger('series')->nullable();
            $t->string('access_key', 44)->nullable();
            $t->string('xml_path', 200)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['workshop_id', 'status']);
        });

        ForeignKeyIndexer::run(['mc_quotes', 'mc_quote_links', 'mc_quote_decisions', 'mc_order_payment_stages', 'mc_contract_templates', 'mc_contracts',
            'mc_fiscal_settings', 'mc_fiscal_rules', 'mc_fiscal_documents']);
    }

    public function down(): void
    {
        foreach (['mc_fiscal_documents', 'mc_fiscal_rules', 'mc_fiscal_settings', 'mc_contracts', 'mc_contract_templates', 'mc_order_payment_stages', 'mc_quote_decisions', 'mc_quote_links'] as $tb) {
            Schema::dropIfExists($tb);
        }
        Schema::table('mc_quotes', function (Blueprint $t) {
            $t->dropConstrainedForeignId('customer_id');
            $t->dropColumn(['delivery_days', 'warranty_text', 'payment_terms', 'conditions', 'payment_methods', 'payment_schedule', 'content_hash', 'decided_at']);
        });
    }
};
