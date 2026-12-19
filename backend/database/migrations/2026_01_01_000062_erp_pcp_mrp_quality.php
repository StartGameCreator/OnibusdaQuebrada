<?php

use App\Support\Database\ForeignKeyIndexer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP Fase 4 (ADR-077): PCP com etapas configuráveis, máquinas e manutenção, controle de qualidade,
 * não conformidades com retrabalho e rastreio por peça (QR). O MRP não tem tabela própria: é calculado na hora.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mc_work_centers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('branch_id')->nullable()->constrained('mc_branches')->nullOnDelete();
            $t->string('kind', 8)->default('machine');           // machine | station
            $t->string('type', 24);                               // McCatalog::MACHINE_TYPES
            $t->string('name', 80);
            $t->string('manufacturer', 60)->nullable();
            $t->string('model', 60)->nullable();
            $t->string('serial', 60)->nullable();
            $t->string('capacity_note', 200)->nullable();
            $t->string('restrictions', 500)->nullable();
            $t->unsignedInteger('hourly_cost_cents')->nullable();
            $t->decimal('power_kw', 8, 2)->nullable();
            $t->unsignedSmallInteger('daily_minutes')->default(480);
            $t->string('status', 12)->default('active');           // active | maintenance | inactive
            $t->unsignedInteger('preventive_every_hours')->nullable();
            $t->string('integration_note', 300)->nullable();       // formato/protocolo oficial previsto; nenhum comando é enviado
            $t->timestamps();
            $t->unique(['workshop_id', 'name']);
        });

        Schema::create('mc_maintenances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('work_center_id')->constrained('mc_work_centers')->cascadeOnDelete();
            $t->string('kind', 12);                                // preventive | corrective
            $t->string('status', 10)->default('scheduled');        // scheduled | done | cancelled
            $t->date('due_on')->nullable();
            $t->timestamp('done_at')->nullable();
            $t->string('description', 500);
            $t->unsignedBigInteger('cost_cents')->nullable();
            $t->unsignedInteger('downtime_minutes')->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['workshop_id', 'status']);
        });

        Schema::create('mc_operation_types', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('key', 24);
            $t->string('name', 60);
            $t->string('stage', 16)->nullable();                   // etapa do Kanban antigo (PRODUCTION_STAGES)
            $t->string('piece_step', 12)->nullable();              // passo de rastreio da peça (McCatalog::PIECE_STEPS)
            $t->unsignedSmallInteger('position')->default(0);
            $t->unsignedInteger('default_minutes')->nullable();    // vazio = a marcenaria ainda não informou
            $t->foreignId('default_work_center_id')->nullable()->constrained('mc_work_centers')->nullOnDelete();
            $t->json('checklist')->nullable();
            $t->string('quality_kind', 16)->nullable();            // exige inspeção aprovada para concluir
            $t->boolean('default_on')->default(true);
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['workshop_id', 'key']);
        });

        Schema::table('mc_production_orders', function (Blueprint $t) {
            $t->unsignedTinyInteger('priority')->default(3);       // 1 urgente … 5 baixa
            $t->date('planned_start')->nullable();
            $t->date('planned_end')->nullable();
            $t->timestamp('released_at')->nullable();
            $t->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('mc_production_operations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('production_order_id')->constrained('mc_production_orders')->cascadeOnDelete();
            $t->foreignId('operation_type_id')->nullable()->constrained('mc_operation_types')->nullOnDelete();
            $t->string('name', 60);
            $t->string('stage', 16)->nullable();
            $t->string('piece_step', 12)->nullable();
            $t->unsignedSmallInteger('position')->default(0);
            $t->string('status', 12)->default('pending');          // pending | in_progress | paused | done | skipped
            $t->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('work_center_id')->nullable()->constrained('mc_work_centers')->nullOnDelete();
            $t->timestamp('planned_start')->nullable();
            $t->timestamp('planned_end')->nullable();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->unsignedInteger('estimated_minutes')->nullable();
            $t->unsignedInteger('actual_minutes')->default(0);
            $t->json('checklist')->nullable();                     // [{label, done, by, at}]
            $t->json('depends_on')->nullable();                    // ids de operações desta ordem
            $t->json('materials')->nullable();                     // registro do que foi usado (a baixa de estoque é pelo plano de corte/pedido)
            $t->text('notes')->nullable();
            $t->string('quality_kind', 16)->nullable();
            $t->boolean('is_rework')->default(false);
            $t->unsignedBigInteger('nonconformity_id')->nullable();
            $t->timestamps();
            $t->index(['workshop_id', 'status']);
            $t->index(['workshop_id', 'planned_start']);
        });

        Schema::create('mc_operation_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('operation_id')->constrained('mc_production_operations')->cascadeOnDelete();
            $t->string('kind', 10);                                // start | pause | resume | finish | reopen | skip
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('note', 300)->nullable();
            $t->timestamp('at');
        });

        Schema::create('mc_production_pieces', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('production_order_id')->constrained('mc_production_orders')->cascadeOnDelete();
            $t->foreignId('cutting_piece_id')->nullable()->constrained('mc_cutting_pieces')->nullOnDelete();
            $t->string('uid', 16)->nullable();                     // PC-0000001 (preenchido após criar)
            $t->string('component_code', 16);
            $t->string('name', 80);
            $t->unsignedInteger('length_mm');
            $t->unsignedInteger('width_mm');
            $t->unsignedSmallInteger('thickness_mm')->nullable();
            $t->foreignId('material_id')->nullable()->constrained('mc_materials')->nullOnDelete();
            $t->foreignId('sheet_id')->nullable()->constrained('mc_sheets')->nullOnDelete();
            $t->unsignedSmallInteger('plan_sheet_index')->nullable();
            $t->string('last_step', 12)->nullable();
            $t->string('status', 14)->default('ok');               // ok | nonconforming | scrapped
            $t->timestamps();
            $t->unique(['workshop_id', 'uid']);
            $t->unique(['production_order_id', 'cutting_piece_id']);
        });

        Schema::create('mc_piece_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('piece_id')->constrained('mc_production_pieces')->cascadeOnDelete();
            $t->string('step', 12);
            $t->foreignId('operation_id')->nullable()->constrained('mc_production_operations')->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('note', 300)->nullable();
            $t->timestamp('at');
            $t->unique(['piece_id', 'step']);                       // cada passo uma vez (leitura repetida não duplica)
        });

        Schema::create('mc_quality_checklists', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('kind', 16);                                // McCatalog::QUALITY_KINDS
            $t->string('name', 80);
            $t->json('items');
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['workshop_id', 'kind']);
        });

        Schema::create('mc_quality_inspections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('production_order_id')->constrained('mc_production_orders')->cascadeOnDelete();
            $t->foreignId('operation_id')->nullable()->constrained('mc_production_operations')->nullOnDelete();
            $t->foreignId('piece_id')->nullable()->constrained('mc_production_pieces')->nullOnDelete();
            $t->string('kind', 16);
            $t->json('results');                                   // [{label, ok, note}]
            $t->boolean('passed');
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at');
        });

        Schema::create('mc_nonconformities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('code', 16)->nullable();                    // NC-000001
            $t->foreignId('production_order_id')->constrained('mc_production_orders')->cascadeOnDelete();
            $t->foreignId('operation_id')->nullable()->constrained('mc_production_operations')->nullOnDelete();
            $t->foreignId('inspection_id')->nullable()->constrained('mc_quality_inspections')->nullOnDelete();
            $t->foreignId('piece_id')->nullable()->constrained('mc_production_pieces')->nullOnDelete();
            $t->string('cause', 20);                               // McCatalog::NC_CAUSES
            $t->string('severity', 8)->default('medium');          // low | medium | high
            $t->string('description', 1000);
            $t->string('status', 10)->default('open');             // open | rework | closed
            $t->boolean('scrap_piece')->default(false);
            $t->unsignedBigInteger('material_cost_cents')->default(0);
            $t->unsignedInteger('labor_minutes')->default(0);
            $t->unsignedBigInteger('labor_cost_cents')->default(0);
            $t->unsignedBigInteger('extra_cost_cents')->default(0);
            $t->unsignedBigInteger('total_cost_cents')->default(0);
            $t->boolean('cost_complete')->default(true);           // falso = faltou preço do material ou custo/hora da máquina
            $t->foreignId('rework_operation_id')->nullable()->constrained('mc_production_operations')->nullOnDelete();
            $t->string('resolution', 1000)->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('closed_at')->nullable();
            $t->timestamps();
            $t->unique(['workshop_id', 'code']);
            $t->index(['workshop_id', 'status']);
            $t->index(['workshop_id', 'cause']);
        });

        Schema::create('mc_production_photos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('operation_id')->nullable()->constrained('mc_production_operations')->cascadeOnDelete();
            $t->foreignId('nonconformity_id')->nullable()->constrained('mc_nonconformities')->cascadeOnDelete();
            $t->string('path', 200);                               // disco privado; só sai pelo painel autenticado
            $t->unsignedInteger('bytes');
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at');
        });

        ForeignKeyIndexer::run(['mc_work_centers', 'mc_maintenances', 'mc_operation_types', 'mc_production_orders', 'mc_production_operations', 'mc_operation_events',
            'mc_production_pieces', 'mc_piece_events', 'mc_quality_checklists', 'mc_quality_inspections', 'mc_nonconformities', 'mc_production_photos']);
    }

    public function down(): void
    {
        foreach (['mc_production_photos', 'mc_nonconformities', 'mc_quality_inspections', 'mc_quality_checklists', 'mc_piece_events', 'mc_production_pieces',
            'mc_operation_events', 'mc_production_operations'] as $tb) {
            Schema::dropIfExists($tb);
        }
        Schema::table('mc_production_orders', function (Blueprint $t) {
            $t->dropConstrainedForeignId('released_by');
            $t->dropColumn(['priority', 'planned_start', 'planned_end', 'released_at']);
        });
        foreach (['mc_operation_types', 'mc_maintenances', 'mc_work_centers'] as $tb) {
            Schema::dropIfExists($tb);
        }
    }
};
