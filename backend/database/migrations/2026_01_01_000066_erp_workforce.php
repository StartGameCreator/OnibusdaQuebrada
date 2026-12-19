<?php

use App\Support\Database\ForeignKeyIndexer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP Fase 6B (ADR-081): funcionários e colaboradores (próprios e terceirizados), apontamento de horas por projeto e
 * etapa com aprovação, bonificações, despesas e reembolsos (viram contas a pagar), documentos e treinamentos com
 * validade, e referência para a futura integração com departamento pessoal/folha (nada é enviado a sistema externo).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mc_employees', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();   // acesso ao painel (vínculo em mc_workshop_members)
            $t->string('code', 16)->nullable();                     // CL-000001
            $t->string('name', 120);
            $t->string('kind', 12)->default('staff');               // staff | outsourced
            $t->string('job_role', 20);                             // McCatalog::JOB_ROLES
            $t->text('document')->nullable();                       // CPF/CNPJ criptografado
            $t->string('document_masked', 20)->nullable();
            $t->text('phone')->nullable();                          // criptografado
            $t->string('email', 160)->nullable();
            $t->date('hired_on')->nullable();
            $t->date('terminated_on')->nullable();
            $t->string('status', 10)->default('active');            // active | inactive
            $t->unsignedInteger('hourly_cost_cents')->nullable();   // informado pela marcenaria (vazio = não informado)
            $t->string('payroll_ref', 40)->nullable();              // matrícula/id no sistema de folha (integração futura)
            $t->string('notes', 1000)->nullable();
            $t->timestamps();
            $t->unique(['workshop_id', 'user_id']);
            $t->unique(['workshop_id', 'code']);
        });

        Schema::create('mc_time_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained('mc_employees')->cascadeOnDelete();
            $t->foreignId('project_id')->nullable()->constrained('mc_projects')->nullOnDelete();
            $t->foreignId('production_order_id')->nullable()->constrained('mc_production_orders')->nullOnDelete();
            $t->string('stage', 16);                                // McCatalog::WORK_STAGES
            $t->date('work_date');
            $t->time('started_at')->nullable();
            $t->time('ended_at')->nullable();
            $t->unsignedSmallInteger('minutes');
            $t->string('note', 300)->nullable();
            $t->string('status', 10)->default('pending');           // pending | approved | rejected
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->string('decision_note', 300)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['workshop_id', 'work_date']);
        });

        Schema::create('mc_employee_bonuses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained('mc_employees')->cascadeOnDelete();
            $t->string('kind', 12)->default('bonus');               // bonus | commission
            $t->string('description', 200);
            $t->unsignedInteger('amount_cents');
            $t->string('month', 7);                                 // AAAA-MM de referência
            $t->string('status', 10)->default('pending');           // pending | approved | posted | cancelled
            $t->foreignId('transaction_id')->nullable()->constrained('mc_financial_transactions')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('mc_expense_claims', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained('mc_employees')->cascadeOnDelete();
            $t->foreignId('project_id')->nullable()->constrained('mc_projects')->nullOnDelete();
            $t->string('category', 16);                             // McCatalog::EXPENSE_CATEGORIES
            $t->string('description', 200);
            $t->unsignedInteger('amount_cents');
            $t->date('spent_on');
            $t->string('receipt_disk', 20)->nullable();
            $t->string('receipt_path', 200)->nullable();            // comprovante em disco privado (PrivateFiles)
            $t->string('status', 10)->default('submitted');         // submitted | approved | rejected | posted
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->string('decision_note', 300)->nullable();
            $t->foreignId('transaction_id')->nullable()->constrained('mc_financial_transactions')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('mc_employee_documents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained('mc_employees')->cascadeOnDelete();
            $t->string('kind', 16);                                 // contract | id | aso | certificate | other
            $t->string('name', 120);
            $t->string('disk', 20);
            $t->string('path', 200);                                // disco privado (PrivateFiles)
            $t->string('mime', 60);
            $t->unsignedInteger('bytes');
            $t->date('expires_on')->nullable();
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at');
        });

        Schema::create('mc_trainings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('employee_id')->constrained('mc_employees')->cascadeOnDelete();
            $t->string('title', 120);                               // ex.: NR-12 seccionadora
            $t->string('provider', 120)->nullable();
            $t->date('completed_on');
            $t->date('expires_on')->nullable();
            $t->unsignedSmallInteger('hours')->nullable();
            $t->string('notes', 300)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        ForeignKeyIndexer::run(['mc_employees', 'mc_time_entries', 'mc_employee_bonuses', 'mc_expense_claims', 'mc_employee_documents', 'mc_trainings']);
    }

    public function down(): void
    {
        foreach (['mc_trainings', 'mc_employee_documents', 'mc_expense_claims', 'mc_employee_bonuses', 'mc_time_entries', 'mc_employees'] as $tb) {
            Schema::dropIfExists($tb);
        }
    }
};
