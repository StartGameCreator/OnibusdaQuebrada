<?php

use App\Support\Database\ForeignKeyIndexer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP Fase 5A (ADR-078): financeiro completo sobre `mc_financial_transactions` (sem tabela paralela) — plano de contas,
 * centros de custo, contas bancárias e carteiras, movimentos imutáveis (baixa parcial, estorno), transferências,
 * recorrências, renegociação, extratos OFX/CSV/Mercado Pago com conciliação. Custeio por projeto é calculado na hora.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mc_chart_accounts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('code', 12);
            $t->string('name', 80);
            $t->string('dre_group', 16);                          // revenue | deductions | cost | expense | financial | off (fora do DRE)
            $t->string('legacy_category', 30)->nullable();        // categoria antiga que cai nesta conta
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['workshop_id', 'code']);
        });

        Schema::create('mc_cost_centers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('code', 12);
            $t->string('name', 80);
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['workshop_id', 'code']);
        });

        Schema::create('mc_fin_accounts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('kind', 12);                               // bank | cash | wallet | mercadopago | card
            $t->string('name', 80);
            $t->string('bank_code', 8)->nullable();
            $t->string('number_masked', 20)->nullable();          // só os últimos dígitos; nada de conta completa
            $t->bigInteger('opening_balance_cents')->default(0);
            $t->date('opening_on')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['workshop_id', 'name']);
        });

        Schema::create('mc_fin_recurrences', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('kind', 10);                               // receivable | payable
            $t->string('description', 200);
            $t->unsignedBigInteger('amount_cents');
            $t->foreignId('chart_account_id')->nullable()->constrained('mc_chart_accounts')->nullOnDelete();
            $t->foreignId('cost_center_id')->nullable()->constrained('mc_cost_centers')->nullOnDelete();
            $t->string('counterparty', 120)->nullable();
            $t->string('frequency', 8);                           // weekly | monthly | yearly
            $t->date('next_on');
            $t->date('ends_on')->nullable();
            $t->boolean('active')->default(true);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('mc_fin_renegotiations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('counterparty', 120)->nullable();
            $t->json('original_ids');
            $t->unsignedBigInteger('original_cents');
            $t->unsignedBigInteger('new_total_cents');
            $t->unsignedSmallInteger('installments');
            $t->string('note', 500)->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at');
        });

        Schema::table('mc_financial_transactions', function (Blueprint $t) {
            $t->foreignId('chart_account_id')->nullable()->constrained('mc_chart_accounts')->nullOnDelete();
            $t->foreignId('cost_center_id')->nullable()->constrained('mc_cost_centers')->nullOnDelete();
            $t->foreignId('account_id')->nullable()->constrained('mc_fin_accounts')->nullOnDelete();    // conta prevista para pagar/receber
            $t->foreignId('project_id')->nullable()->constrained('mc_projects')->nullOnDelete();         // custeio por projeto
            $t->foreignId('recurrence_id')->nullable()->constrained('mc_fin_recurrences')->nullOnDelete();
            $t->foreignId('renegotiation_id')->nullable()->constrained('mc_fin_renegotiations')->nullOnDelete();
            $t->date('competence_on')->nullable();               // regime de competência (vazio = vencimento)
            $t->unsignedBigInteger('paid_principal_cents')->default(0);
            $t->string('document', 40)->nullable();
            $t->string('notes', 500)->nullable();
            $t->timestamp('reversed_at')->nullable();
            $t->string('reversal_reason', 300)->nullable();
            $t->unique(['recurrence_id', 'due_on']);
            $t->index(['workshop_id', 'project_id']);
        });

        // movimento de caixa/banco: imutável; estorno = movimento oposto
        Schema::create('mc_fin_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('account_id')->constrained('mc_fin_accounts');
            $t->foreignId('transaction_id')->nullable()->constrained('mc_financial_transactions')->nullOnDelete();
            $t->unsignedBigInteger('transfer_group')->nullable();
            $t->string('direction', 3);                           // in | out
            $t->unsignedBigInteger('amount_cents');               // o que entrou/saiu na conta
            $t->unsignedBigInteger('principal_cents')->default(0); // quanto abateu do título
            $t->unsignedBigInteger('interest_cents')->default(0);
            $t->unsignedBigInteger('discount_cents')->default(0);
            $t->date('on');
            $t->string('description', 200);
            $t->foreignId('reversal_of_id')->nullable()->constrained('mc_fin_movements')->nullOnDelete();
            $t->boolean('reversed')->default(false);
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at');
            $t->index(['account_id', 'on']);
        });

        Schema::create('mc_bank_statements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('account_id')->constrained('mc_fin_accounts')->cascadeOnDelete();
            $t->string('source', 12);                             // ofx | csv | mercadopago
            $t->string('filename', 160);
            $t->date('from_on')->nullable();
            $t->date('to_on')->nullable();
            $t->unsignedInteger('lines')->default(0);
            $t->unsignedInteger('duplicates')->default(0);
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at');
        });

        Schema::create('mc_bank_statement_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('statement_id')->constrained('mc_bank_statements')->cascadeOnDelete();
            $t->foreignId('account_id')->constrained('mc_fin_accounts')->cascadeOnDelete();
            $t->string('fitid', 120);                             // id da linha no banco (OFX) ou chave montada; evita importar duas vezes
            $t->date('posted_on');
            $t->bigInteger('amount_cents');                       // com sinal: + entrada, − saída
            $t->bigInteger('fee_cents')->default(0);              // tarifa informada (Mercado Pago)
            $t->string('description', 200);
            $t->string('reference', 120)->nullable();             // SOURCE_ID / EXTERNAL_REFERENCE do Mercado Pago
            $t->string('status', 10)->default('unmatched');       // unmatched | matched | ignored
            $t->foreignId('movement_id')->nullable()->constrained('mc_fin_movements')->nullOnDelete();
            $t->foreignId('transaction_id')->nullable()->constrained('mc_financial_transactions')->nullOnDelete();
            $t->timestamps();
            $t->unique(['account_id', 'fitid']);
            $t->index(['account_id', 'status']);
        });

        ForeignKeyIndexer::run(['mc_chart_accounts', 'mc_cost_centers', 'mc_fin_accounts', 'mc_fin_recurrences', 'mc_fin_renegotiations', 'mc_financial_transactions',
            'mc_fin_movements', 'mc_bank_statements', 'mc_bank_statement_lines']);
    }

    public function down(): void
    {
        Schema::dropIfExists('mc_bank_statement_lines');
        Schema::dropIfExists('mc_bank_statements');
        Schema::dropIfExists('mc_fin_movements');
        Schema::table('mc_financial_transactions', function (Blueprint $t) {
            $t->dropUnique(['recurrence_id', 'due_on']);
            $t->dropIndex(['workshop_id', 'project_id']);
            foreach (['chart_account_id', 'cost_center_id', 'account_id', 'project_id', 'recurrence_id', 'renegotiation_id'] as $c) {
                $t->dropConstrainedForeignId($c);
            }
            $t->dropColumn(['competence_on', 'paid_principal_cents', 'document', 'notes', 'reversed_at', 'reversal_reason']);
        });
        foreach (['mc_fin_renegotiations', 'mc_fin_recurrences', 'mc_fin_accounts', 'mc_cost_centers', 'mc_chart_accounts'] as $tb) {
            Schema::dropIfExists($tb);
        }
    }
};
